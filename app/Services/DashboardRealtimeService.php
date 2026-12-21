<?php

namespace App\Services;

use App\Models\DailyProduction;
use App\Models\Dandori;
use App\Models\Downtime;
use App\Models\JobMaster;
use App\Models\LineMaster;
use App\Models\ProductionPlan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DashboardRealtimeService
{
    const SHIFT_MAP = [
        1 => 'Shift Pagi',
        2 => 'Shift Malam',
    ];

    const SHIFT_PLAN_MAP = [
        1 => 'Shift Pagi',
        2 => 'Shift Malam',
    ];

    public function getLineMetrics(string $lineName, string $date, int $shift): array
    {
        $shortJob = fn ($name) => strtoupper(trim(explode(' ', $name ?? '-')[0])) ?: '-';
        $planShiftText = self::SHIFT_PLAN_MAP[$shift] ?? 'Shift Pagi';

        $shiftStartDt = $shift === 1
            ? Carbon::parse($date)->setTime(7, 30)
            : Carbon::parse($date)->setTime(21, 0);
        $shiftEndDt = $shift === 1
            ? Carbon::parse($date)->setTime(21, 0)
            : Carbon::parse($date)->addDay()->setTime(7, 30);

        $workDate = $date;

        $isMorning = ($shift === 1);
        $plans = $this->getPlansForDateAndShift($date, $isMorning)
            ->filter(fn ($p) => $this->pressMatches($p, $lineName))
            ->values();

        if ($plans->isEmpty()) {
            return $this->emptyMetrics($lineName);
        }

        // Scope to the latest shift revision for this press if multiple revisions exist
        $shiftNames = $plans->pluck('shift_name')->filter()->unique();
        if ($shiftNames->count() > 1) {
            $latestShiftName = $plans->sortByDesc(fn ($p) => [
                $p->updated_at ? $p->updated_at->timestamp : 0,
                (int) $p->id,
            ])->first()?->shift_name;
            if ($latestShiftName) {
                $plans = $plans->filter(fn ($p) => $p->shift_name === $latestShiftName)->values();
            }
        }

        $jobNumbers = $plans->flatMap(function ($p) use ($plans) {
            $jn = trim($p->job_no ?? '');
            $jm = trim($p->job_master ?? '');
            $legacy = $jn ? ($jn.'-'.$p->id) : ('AUTO-'.\Illuminate\Support\Str::slug($jm).'-'.$p->id);
            $canonical = $p->canonicalJobNumber($plans);

            return array_values(array_unique(array_filter([$legacy, $canonical])));
        })->unique()->values()->toArray();

        $plansByIdentifier = [];
        foreach ($plans as $p) {
            $jn = trim($p->job_no ?? '');
            $jm = trim($p->job_master ?? '');
            $identifier = $jn ? ($jn.'-'.$p->id) : ('AUTO-'.\Illuminate\Support\Str::slug($jm).'-'.$p->id);
            $plansByIdentifier[$identifier] = $p;
            $plansByIdentifier[$p->canonicalJobNumber($plans)] = $p;
        }

        $jobMasters = JobMaster::whereIn('job_number', $jobNumbers)
            ->get()
            ->keyBy('job_number');

        // ONE SCHEDULE = ONE JOB IDENTITY:
        // Only auto-create JobMasters for ROOT schedules (!isChildSlice()).
        // Child slices must NEVER spawn separate JobMaster records when Dashboard/TV opens before Input Harian.
        $insertJobs = [];
        foreach ($plans as $p) {
            if ($p->isChildSlice()) {
                continue;
            }
            $identifier = $p->canonicalJobNumber($plans);
            $effectiveFinish = $p->effectiveFinishTime($plans) ?: $p->finish_time;

            if (! $jobMasters->has($identifier)) {
                $jobName = $p->job_master ?: ($p->job_no ?: 'UNKNOWN JOB');
                $insertJobs[] = [
                    'job_number' => $identifier,
                    'job_name' => $jobName,
                    'line' => $p->press_name ?? $lineName,
                    'target_qty' => $p->effectiveTargetQty($plans),
                    'sequence_no' => $p->row_no ?? 1,
                    'status' => 'pending',
                    'plan_start' => $p->start_time ? Carbon::parse($date.' '.$p->start_time)->startOfMinute() : null,
                    'plan_end' => $effectiveFinish ? Carbon::parse($date.' '.$effectiveFinish)->startOfMinute() : null,
                    'capacity' => (int) ($p->qty_plt ?? 0),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if (! empty($insertJobs)) {
            JobMaster::insertOrIgnore($insertJobs);
            $jobMasters = JobMaster::whereIn('job_number', $jobNumbers)
                ->get()
                ->keyBy('job_number');
        }

        $jobIds = $jobMasters->pluck('id');
        $nextDayStr = Carbon::parse($workDate)->addDay()->toDateString();

        // Load actual DailyProduction records (for Shift Malam, also include D+1 if a post-midnight session created it)
        $rawDailies = DailyProduction::with('jobMaster')
            ->whereIn('job_master_id', $jobIds)
            ->where(function ($q) use ($workDate, $nextDayStr, $shift) {
                if ($shift === 2) {
                    $q->whereIn('work_date', [$workDate, $nextDayStr]);
                } else {
                    $q->where('work_date', $workDate);
                }
            })
            ->get();

        $dailiesByJobId = $rawDailies->groupBy('job_master_id');

        $logsByJobId = collect();
        $dtSecsByJobId = collect();
        if ($jobIds->isNotEmpty()) {
            $logsByJobId = \App\Models\ProductionLog::whereIn('job_master_id', $jobIds)
                ->where('created_at', '>=', $shiftStartDt)
                ->where('created_at', '<', $shiftEndDt)
                ->groupBy('job_master_id')
                ->selectRaw('job_master_id, COALESCE(SUM(ok_qty),0) as total_ok, COALESCE(SUM(repair_qty),0) as total_repair, COALESCE(SUM(reject_qty),0) as total_reject')
                ->get()
                ->keyBy('job_master_id');

            $dtSecsByJobId = Downtime::whereIn('job_master_id', $jobIds)
                ->where('start_time', '>=', $shiftStartDt)
                ->where('start_time', '<', $shiftEndDt)
                ->where('jenis_downtime', '!=', 'dandori')
                ->groupBy('job_master_id')
                ->selectRaw('job_master_id, COALESCE(SUM(duration_seconds),0) as total_dt')
                ->pluck('total_dt', 'job_master_id');
        }

        $sessionsMap = \App\Models\ProductionSession::whereIn('job_master_id', $jobIds)
            ->where(function ($q) use ($workDate, $nextDayStr, $shift) {
                if ($shift === 2) {
                    $q->whereIn('work_date', [$workDate, $nextDayStr]);
                } else {
                    $q->where('work_date', $workDate);
                }
            })
            ->get()
            ->keyBy('job_master_id');

        // Helper to resolve runtime for a single JobMaster & its DailyProduction
        $resolveSingleRuntime = function (?JobMaster $jm, ?DailyProduction $dp) use ($sessionsMap): float {
            $sec = $dp ? (float) ($dp->runtime_seconds ?? 0) : 0.0;
            if ($sec > 0 || ! $jm) {
                return max(0.0, $sec);
            }
            $st = strtolower((string) $jm->status);
            $sess = $sessionsMap->get($jm->id);
            if ($st === 'running') {
                if ($sess && $sess->start_time) {
                    $sec = (float) ($sess->total_seconds ?? 0);
                    if ($sess->status === 'running') {
                        $sec += abs(Carbon::now()->diffInSeconds(Carbon::parse($sess->start_time)));
                    }
                } elseif ($jm->started_at) {
                    $sec = abs(Carbon::now()->diffInSeconds(Carbon::parse($jm->started_at)));
                }
            } elseif ($st === 'paused') {
                $sec = (float) ($sess->total_seconds ?? 0);
            } elseif ($jm->started_at) {
                $endAt = $jm->finished_at ?: Carbon::now();
                $sec = abs(Carbon::parse($endAt)->diffInSeconds(Carbon::parse($jm->started_at)));
            }

            return max(0.0, $sec);
        };

        // Group plans by root schedule identity so each root schedule produces AT MOST ONE consolidated DailyProduction entry
        $rootPlans = $plans->filter(fn ($p) => ! $p->isChildSlice())->values();
        $dailyRecords = collect();
        $rootToGroupJobIds = [];

        foreach ($rootPlans as $rootPlan) {
            $groupSlices = $plans->filter(function ($p) use ($rootPlan) {
                if ((int) $p->id === (int) $rootPlan->id) {
                    return true;
                }
                if (! empty($p->parent_job_id) && (int) $p->parent_job_id === (int) $rootPlan->id) {
                    return true;
                }
                if (! empty($rootPlan->split_group) && $p->split_group === $rootPlan->split_group) {
                    return true;
                }

                return false;
            })->values();

            $rootIdent = $rootPlan->canonicalJobNumber($plans);
            $rootJm = $jobMasters->get($rootIdent);

            $groupJms = collect();
            foreach ($groupSlices as $slice) {
                $sjn = trim($slice->job_no ?? '');
                $sjm = trim($slice->job_master ?? '');
                $sIdent = $sjn ? ($sjn.'-'.$slice->id) : ('AUTO-'.\Illuminate\Support\Str::slug($sjm).'-'.$slice->id);
                $foundJm = $jobMasters->get($sIdent);
                if ($foundJm && ! $groupJms->contains('id', $foundJm->id)) {
                    $groupJms->push($foundJm);
                }
            }

            if (! $rootJm && $groupJms->isNotEmpty()) {
                $rootJm = clone $groupJms->first();
            }
            if (! $rootJm) {
                continue;
            }

            $rootJm->target_qty = $rootPlan->effectiveTargetQty($plans);

            $groupOk = 0;
            $groupRepair = 0;
            $groupReject = 0;
            $groupRuntime = 0.0;
            $groupDtSecs = 0;
            $hasAnyDailyOrLog = false;
            $groupStatus = strtolower((string) $rootJm->status);
            $earliestStart = $rootJm->started_at ? Carbon::parse($rootJm->started_at) : null;
            $latestFinish = $rootJm->finished_at ? Carbon::parse($rootJm->finished_at) : null;

            foreach ($groupJms as $gJm) {
                $jmDailies = $dailiesByJobId->get($gJm->id, collect());
                $logAgg = $logsByJobId->get($gJm->id);
                $dtSecs = (int) ($dtSecsByJobId->get($gJm->id) ?? 0);

                if ($jmDailies->isNotEmpty()) {
                    $hasAnyDailyOrLog = true;
                    $dOk = (int) $jmDailies->sum('actual_ok');
                    $dRep = (int) $jmDailies->sum('actual_repair');
                    $dRej = (int) $jmDailies->sum('actual_reject');
                    $dDt = (int) $jmDailies->sum('downtime_seconds');
                    $groupOk += $dOk;
                    $groupRepair += $dRep;
                    $groupReject += $dRej;
                    $groupDtSecs += max($dDt, $dtSecs);
                    $groupRuntime += $resolveSingleRuntime($gJm, $jmDailies->first());
                } elseif ($logAgg) {
                    $hasAnyDailyOrLog = true;
                    $groupOk += (int) $logAgg->total_ok;
                    $groupRepair += (int) $logAgg->total_repair;
                    $groupReject += (int) $logAgg->total_reject;
                    $groupDtSecs += $dtSecs;
                    $groupRuntime += $resolveSingleRuntime($gJm, null);
                } else {
                    $groupDtSecs += $dtSecs;
                    $groupRuntime += $resolveSingleRuntime($gJm, null);
                }

                $gSt = strtolower((string) $gJm->status);
                if (in_array($gSt, ['running', 'paused'], true) && ! in_array($groupStatus, ['running', 'paused'], true)) {
                    $groupStatus = $gJm->status;
                } elseif (in_array($gSt, ['complete', 'completed', 'finished', 'closed', 'done'], true) && $groupStatus === 'pending') {
                    $groupStatus = $gJm->status;
                }

                if ($gJm->started_at) {
                    $sAt = Carbon::parse($gJm->started_at);
                    if (! $earliestStart || $sAt->lt($earliestStart)) {
                        $earliestStart = $sAt;
                    }
                }
                if ($gJm->finished_at) {
                    $fAt = Carbon::parse($gJm->finished_at);
                    if (! $latestFinish || $fAt->gt($latestFinish)) {
                        $latestFinish = $fAt;
                    }
                }
            }

            if (! $hasAnyDailyOrLog) {
                // Fallback to plan ok/repair/reject only if no DailyProduction or ProductionLog exists for the group
                foreach ($groupSlices as $slice) {
                    $groupOk += (int) ($slice->ok ?? 0);
                    $groupRepair += (int) ($slice->repair ?? 0);
                    $groupReject += (int) ($slice->reject ?? 0);
                }
            }

            $consolidatedJm = clone $rootJm;
            $consolidatedJm->status = $groupStatus;
            $consolidatedJm->started_at = $earliestStart;
            $consolidatedJm->finished_at = $latestFinish;
            $consolidatedJm->target_qty = $rootPlan->effectiveTargetQty($plans);

            $consolidatedDp = new DailyProduction([
                'job_master_id' => $consolidatedJm->id,
                'work_date' => $workDate,
                'actual_ok' => $groupOk,
                'actual_qty' => $groupOk,
                'actual_repair' => $groupRepair,
                'actual_reject' => $groupReject,
                'runtime_seconds' => (int) round($groupRuntime),
                'downtime_seconds' => $groupDtSecs,
                'line' => $lineName,
                'shift' => self::SHIFT_MAP[$shift] ?? 'Shift Pagi',
            ]);
            $consolidatedDp->setRelation('jobMaster', $consolidatedJm);
            $dailyRecords->push($consolidatedDp);

            $rootToGroupJobIds[$consolidatedJm->id] = $groupJms->pluck('id')->all();
        }

        if ($dailyRecords->isEmpty()) {
            return $this->emptyMetrics($lineName);
        }

        $groupToRootJobId = [];
        $jobKeyToRootJobKey = [];
        foreach ($dailyRecords as $dp) {
            $rootJobId = (int) $dp->job_master_id;
            $rootJobKey = $dp->jobMaster?->job_number ?? '-';
            foreach ($rootToGroupJobIds[$rootJobId] ?? [$rootJobId] as $gId) {
                $groupToRootJobId[(int) $gId] = $rootJobId;
            }
            foreach ($jobMasters as $jmItem) {
                if (in_array((int) $jmItem->id, $rootToGroupJobIds[$rootJobId] ?? [$rootJobId], true)) {
                    $jobKeyToRootJobKey[$jmItem->job_number ?? '-'] = $rootJobKey;
                }
            }
        }

        $ok = (int) $dailyRecords->sum('actual_ok');
        $repair = (int) $dailyRecords->sum('actual_repair');
        $reject = (int) $dailyRecords->sum('actual_reject');

        $runningRecord = $dailyRecords->first(function ($dp) {
            return $dp->jobMaster && in_array(strtolower((string) $dp->jobMaster->status), ['running', 'paused'], true);
        });

        if (! $runningRecord) {
            $runningRecord = $dailyRecords->filter(function ($dp) {
                return $dp->jobMaster && $dp->jobMaster->started_at !== null;
            })->sortByDesc(function ($dp) {
                return $dp->jobMaster->started_at;
            })->first();
        }

        if (! $runningRecord && $dailyRecords->isNotEmpty()) {
            $runningRecord = $dailyRecords->sortBy(function ($dp) {
                return $dp->jobMaster->sequence_no ?? 9999;
            })->first();
        }

        $hasRunning = $runningRecord !== null
            && $runningRecord->jobMaster
            && in_array(strtolower((string) $runningRecord->jobMaster->status), ['running', 'paused'], true);
        $currOk = $hasRunning ? (int) $runningRecord->actual_ok : 0;
        $currRepair = $hasRunning ? (int) $runningRecord->actual_repair : 0;
        $currReject = $hasRunning ? (int) $runningRecord->actual_reject : 0;

        $runtime = 0;
        $currRuntime = 0;
        foreach ($dailyRecords as $dp) {
            $dpRuntime = (float) $dp->runtime_seconds;
            if ($dpRuntime <= 0 && $dp->jobMaster) {
                $jmStatus = strtolower((string) $dp->jobMaster->status);
                if ($jmStatus === 'running') {
                    $session = $sessionsMap->get($dp->job_master_id);
                    if ($session && $session->start_time) {
                        $dpRuntime = (float) $session->total_seconds;
                        if ($session->status === 'running') {
                            $dpRuntime += abs(\Carbon\Carbon::now()->diffInSeconds(\Carbon\Carbon::parse($session->start_time)));
                        }
                    } elseif ($dp->jobMaster->started_at) {
                        $dpRuntime = abs(\Carbon\Carbon::now()->diffInSeconds(\Carbon\Carbon::parse($dp->jobMaster->started_at)));
                    }
                } elseif ($jmStatus === 'paused') {
                    $session = $sessionsMap->get($dp->job_master_id);
                    $dpRuntime = (float) ($session->total_seconds ?? 0);
                } elseif ($dp->jobMaster->started_at) {
                    $endAt = $dp->jobMaster->finished_at ?: \Carbon\Carbon::now();
                    $dpRuntime = abs(\Carbon\Carbon::parse($endAt)->diffInSeconds(\Carbon\Carbon::parse($dp->jobMaster->started_at)));
                }
            }
            $runtime += $dpRuntime;
            if ($runningRecord && $dp->job_master_id === $runningRecord->job_master_id) {
                $currRuntime = $dpRuntime;
            }
        }
        $dtSecs = (int) $dailyRecords->sum('downtime_seconds');

        $planQty = (int) $rootPlans->sum(fn ($p) => $p->effectiveTargetQty($plans));

        if ($planQty <= 0) {
            $planQty = (int) $dailyRecords->sum(fn ($dp) => (int) ($dp->jobMaster?->target_qty ?? 0));
        }

        $allDowntimes = Downtime::with(['jobMaster', 'hambatanJalur'])->whereIn('job_master_id', $jobIds)
            ->where('start_time', '>=', $shiftStartDt)
            ->where('start_time', '<', $shiftEndDt)
            ->get();

        $runtimeMinutes = round($runtime / 60, 1);

        // Fallback: estimate elapsed shift minutes if runtime not yet tracked
        if ($runtimeMinutes <= 0) {
            $now = Carbon::now();
            $shiftHour = $shift === 1 ? 7 : 21;
            $shiftStart = $now->copy()->setTime($shiftHour, 30);
            $elapsed = max(1, $shiftStart->diffInMinutes($now));
            $runtimeMinutes = round($elapsed);
        }

        $dtTotalMinutes = 0;
        foreach ($allDowntimes as $dt) {
            $type = strtoupper(trim($dt->jenis_downtime ?? ''));
            if (ProductionMetricsService::isExcludedDowntimeType($type)) {
                continue;
            }
            $dtTotalMinutes += $this->downtimeDurationSeconds($dt) / 60;
        }
        $dtTotalMinutes = round($dtTotalMinutes, 1);

        $breakdown = ProductionMetricsService::downtimeBreakdown($allDowntimes);

        $dtMachMinutes = $breakdown['machine'];
        $dtMatMinutes = $breakdown['material'];
        $dtLogMinutes = $breakdown['logistic'];
        $dtProdMinutes = $breakdown['production'];
        $dtDiesMinutes = $breakdown['dies'];
        $dtTotalCategorized = $breakdown['total'];

        $currDtTotal = 0;
        $currDtMach = 0;
        $currDtDies = 0;
        $currDtMat = 0;
        $currDtLog = 0;
        $currDtProd = 0;
        $currItemAllDtMinutes = 0.0;
        if ($runningRecord) {
            $runningJobId = $runningRecord->job_master_id;
            $runningGroupJobIds = $rootToGroupJobIds[$runningJobId] ?? [$runningJobId];
            $runningDt = $allDowntimes->whereIn('job_master_id', $runningGroupJobIds);
            foreach ($runningDt as $dt) {
                $type = strtoupper(trim($dt->jenis_downtime ?? ''));
                if (ProductionMetricsService::isExcludedDowntimeType($type)) {
                    continue;
                }
                $dur = $this->downtimeDurationSeconds($dt) / 60;
                $currItemAllDtMinutes += $dur;

                // Kolom CURR downtime hanya menampilkan downtime yang SEDANG AKTIF (belum finish_time).
                // Begitu downtime dihentikan (status kembali PRODUCTION), CURR otomatis reset ke 0 m,
                // sementara total riwayatnya tetap tercatat di kolom ACTUAL & $currItemAllDtMinutes (untuk GSPH).
                $isActiveDowntime = empty($dt->finish_time) && ! empty($dt->start_time);
                if (! $isActiveDowntime) {
                    continue;
                }

                $currDtTotal += $dur;
                if (str_contains($type, 'MACHINE') || str_contains($type, 'MACH') || str_contains($type, 'MESIN')) {
                    $currDtMach += $dur;
                } elseif (str_contains($type, 'DIES')) {
                    $currDtDies += $dur;
                } elseif (str_contains($type, 'MATERIAL') || str_contains($type, 'MAT')) {
                    $currDtMat += $dur;
                } elseif (str_contains($type, 'LOGISTIC') || str_contains($type, 'LOG')) {
                    $currDtLog += $dur;
                } elseif (str_contains($type, 'PRODUCTION') || str_contains($type, 'PROD')) {
                    $currDtProd += $dur;
                }
            }
            $currDtTotal = round($currDtTotal, 1);
            $currDtMach = round($currDtMach, 1);
            $currDtDies = round($currDtDies, 1);
            $currDtMat = round($currDtMat, 1);
            $currDtLog = round($currDtLog, 1);
            $currDtProd = round($currDtProd, 1);
            $currItemAllDtMinutes = round($currItemAllDtMinutes, 1);
        }

        $dtRows = [];
        $machRows = [];
        $diesRows = [];
        $matRows = [];
        $logRows = [];
        $prodRows = [];
        $repairRows = [];
        $rejectRows = [];

        foreach ($allDowntimes as $dt) {
            $type = strtoupper(trim($dt->jenis_downtime ?? ''));
            if (ProductionMetricsService::isExcludedDowntimeType($type)) {
                continue;
            }
            $dur = round($this->downtimeDurationSeconds($dt) / 60, 1);
            $rawJob = $dt->jobMaster?->job_name ?? '-';
            $jobName = $shortJob($rawJob);
            $imageUrl = $dt->image_url;
            $row = [
                'id' => $dt->id,
                'no' => count($dtRows) + 1,
                'jenis' => $dt->jenis_downtime,
                'job' => $jobName,
                'item' => $dt->problem ?? '-',
                'problem' => $dt->problem ?? '-',
                'penyebab' => $dt->penyebab ?? '-',
                'action' => $dt->action ?? ($dt->tindakan ?? '-'),
                'tindakan' => $dt->tindakan ?? ($dt->action ?? '-'),
                'pic' => $dt->pic ?? '-',
                'image_url' => $imageUrl,
                'image_url_part' => $dt->image_url_part,
                'image_url_tooling' => $dt->image_url_tooling,
                'image_path_part' => $dt->image_path_part,
                'image_path_tooling' => $dt->image_path_tooling,
                'image_path' => $dt->image_path,
                'durasi' => $dur,
                'start_time' => $dt->start_time ? \Carbon\Carbon::parse($dt->start_time)->format('H:i') : '-',
                'finish_time' => $dt->finish_time ? \Carbon\Carbon::parse($dt->finish_time)->format('H:i') : 'Sekarang',
                'lhj_id' => $dt->hambatanJalur?->id,
                'lhj_status' => $dt->hambatanJalur?->status,
            ];
            $dtRows[] = $row;

            if (str_contains($type, 'MACHINE') || str_contains($type, 'MACH') || str_contains($type, 'MESIN')) {
                $machRows[] = $row;
            } elseif (str_contains($type, 'DIES')) {
                $diesRows[] = $row;
            } elseif (str_contains($type, 'MATERIAL') || str_contains($type, 'MAT')) {
                $matRows[] = $row;
            } elseif (str_contains($type, 'LOGISTIC') || str_contains($type, 'LOG')) {
                $logRows[] = $row;
            } elseif (str_contains($type, 'PRODUCTION') || str_contains($type, 'PROD')) {
                $prodRows[] = $row;
            }
        }

        $allTargetJobIds = $jobIds->toArray();
        if (! empty($allTargetJobIds)) {
            $productionService = app(\App\Services\ProductionService::class);
            $targetJobs = JobMaster::whereIn('id', $allTargetJobIds)->get();
            $siblingJobIds = $productionService->getSiblingJobMasterIdsForJobs($targetJobs, $plans);
            $allTargetJobIds = array_values(array_unique(array_merge($allTargetJobIds, $siblingJobIds)));
        }

        $repairRejectLogs = \App\Models\RepairRejectLog::with(['creator', 'jobMaster', 'images'])
            ->whereIn('job_master_id', $allTargetJobIds)
            ->where('created_at', '>=', $shiftStartDt)
            ->where('created_at', '<', $shiftEndDt)
            ->get();

        foreach ($repairRejectLogs as $rr) {
            $logType = strtolower(trim($rr->type ?? ''));
            $picName = $rr->creator?->name;
            if (! $picName && ! empty($rr->created_by)) {
                $userRec = \App\Models\User::find($rr->created_by);
                $picName = $userRec?->name;
            }
            if (! $picName) {
                $picName = '-';
            }
            $timeFormatted = $rr->created_at ? \Carbon\Carbon::parse($rr->created_at)->format('H:i') : '-';
            $job = $rr->jobMaster;
            $rawJobKey = $job?->job_number ?? '-';
            $canonicalJobKey = $jobKeyToRootJobKey[$rawJobKey] ?? $rawJobKey;
            $itemData = [
                'no' => 0,
                'type' => strtoupper($logType),
                'item' => $shortJob($job?->job_name),
                'job' => $canonicalJobKey,
                'defect_name' => $rr->defect_name ?: '-',
                'problem' => $rr->defect_name ?: '-',
                'qty' => (int) ($rr->qty_a ?: 1),
                'repair_category' => $rr->repair_category ?: '-',
                'area_problem' => $rr->area_problem ?: '-',
                'root_cause' => $rr->root_cause ?: '-',
                'countermeasure' => $rr->countermeasure ?: '-',
                'pic' => $picName,
                'time' => $timeFormatted,
                'images' => $rr->images->map(fn ($i) => $i->url ?: ('/uploads/' . ltrim($i->image_path, '/')))->values()->all(),
            ];

            if ($logType === 'repair') {
                $itemData['no'] = count($repairRows) + 1;
                $repairRows[] = $itemData;
            } elseif ($logType === 'reject') {
                $itemData['no'] = count($rejectRows) + 1;
                $rejectRows[] = $itemData;
            }
        }

        // Fallback jika belum semua Repair/Reject tercatat di RepairRejectLog tapi ada di dailyRecords
        $loggedRepairMap = collect($repairRows)->groupBy('job')->map(fn ($rows) => $rows->sum('qty'));
        $loggedRejectMap = collect($rejectRows)->groupBy('job')->map(fn ($rows) => $rows->sum('qty'));

        foreach ($dailyRecords as $dp) {
            $job = $dp->jobMaster;
            $jobKey = $job?->job_number ?? '-';

            $totalLoggedRepair = $loggedRepairMap->get($jobKey, 0);
            if ($dp->actual_repair > $totalLoggedRepair) {
                $unloggedQty = (int) ($dp->actual_repair - $totalLoggedRepair);
                $repairRows[] = [
                    'no' => count($repairRows) + 1,
                    'type' => 'REPAIR',
                    'item' => $shortJob($job?->job_name),
                    'job' => $jobKey,
                    'defect_name' => 'Repair (Sisa Agregat)',
                    'problem' => 'Repair (Sisa Agregat)',
                    'qty' => $unloggedQty,
                    'repair_category' => '-',
                    'area_problem' => '-',
                    'root_cause' => '-',
                    'countermeasure' => '-',
                    'pic' => '-',
                    'time' => '-',
                    'images' => [],
                    'is_aggregate' => true,
                ];
            }

            $totalLoggedReject = $loggedRejectMap->get($jobKey, 0);
            if ($dp->actual_reject > $totalLoggedReject) {
                $unloggedQty = (int) ($dp->actual_reject - $totalLoggedReject);
                $rejectRows[] = [
                    'no' => count($rejectRows) + 1,
                    'type' => 'REJECT',
                    'item' => $shortJob($job?->job_name),
                    'job' => $jobKey,
                    'defect_name' => 'Reject (Sisa Agregat)',
                    'problem' => 'Reject (Sisa Agregat)',
                    'qty' => $unloggedQty,
                    'repair_category' => '-',
                    'area_problem' => '-',
                    'root_cause' => '-',
                    'countermeasure' => '-',
                    'pic' => '-',
                    'time' => '-',
                    'images' => [],
                    'is_aggregate' => true,
                ];
            }
        }

        $qtyRows = [];
        $runtimeRows = [];
        foreach ($dailyRecords as $dp) {
            $job = $dp->jobMaster;
            $rawStatus = strtolower((string) ($job?->status ?? 'pending'));
            $normStatus = match (true) {
                $rawStatus === 'running' => 'running',
                $rawStatus === 'paused' => 'paused',
                in_array($rawStatus, ['complete', 'completed', 'finished', 'closed', 'done'], true) => 'done',
                default => 'pending',
            };
            $qtyRows[] = [
                'no' => count($qtyRows) + 1,
                'item' => $shortJob($job?->job_name),
                'ok' => (int) $dp->actual_ok,
                'repair' => (int) $dp->actual_repair,
                'reject' => (int) $dp->actual_reject,
                'target_qty' => (int) ($dp->target_qty ?: ($job?->target_qty ?? 0)),
                'status' => $normStatus,
            ];
            $jobRuntimeSeconds = (float) $dp->runtime_seconds;
            if ($jobRuntimeSeconds <= 0 && $job) {
                if ($job->status === 'running') {
                    $session = \App\Models\ProductionSession::where('job_master_id', $job->id)
                        ->where('work_date', $workDate)
                        ->first();
                    if ($session && $session->start_time) {
                        $jobRuntimeSeconds = (float) $session->total_seconds;
                        if ($session->status === 'running') {
                            $jobRuntimeSeconds += abs(\Carbon\Carbon::now()->diffInSeconds(\Carbon\Carbon::parse($session->start_time)));
                        }
                    } elseif ($job->started_at) {
                        $jobRuntimeSeconds = abs(\Carbon\Carbon::now()->diffInSeconds(\Carbon\Carbon::parse($job->started_at)));
                    }
                } elseif ($job->status === 'paused') {
                    $pSession = \App\Models\ProductionSession::where('job_master_id', $job->id)
                        ->where('work_date', $workDate)
                        ->first();
                    $jobRuntimeSeconds = (float) ($pSession->total_seconds ?? 0);
                } elseif ($job->started_at) {
                    $endAt = $job->finished_at ?: \Carbon\Carbon::now();
                    $jobRuntimeSeconds = abs(\Carbon\Carbon::parse($endAt)->diffInSeconds(\Carbon\Carbon::parse($job->started_at)));
                }
            }
            $jobRuntime = round($jobRuntimeSeconds / 60, 1);
            $runtimeRows[] = [
                'no' => count($runtimeRows) + 1,
                'item' => $shortJob($job?->job_name),
                'durasi' => $jobRuntime.' m',
            ];
        }

        $runtimeMinutes = round(array_sum(array_map(fn ($r) => (float) str_replace(' m', '', $r['durasi']), $runtimeRows)) ?: $runtime / 60, 1);

        // Ambil data Dandori (Dies/Variant changeover & 1st-Q check)
        $dandoriModels = Dandori::whereIn('next_job_id', $jobIds)
            ->where(function ($q) use ($shiftStartDt, $shiftEndDt, $workDate) {
                $q->whereBetween('start_time', [$shiftStartDt, $shiftEndDt])
                    ->orWhere('work_date', $workDate);
            })
            ->get();

        $runningGroupJobIds = ($runningRecord && $runningRecord->job_master_id)
            ? ($rootToGroupJobIds[$runningRecord->job_master_id] ?? [$runningRecord->job_master_id])
            : [];

        $jobMastersById = $jobMasters->keyBy('id');
        $dailyRecordsByJobId = $dailyRecords->keyBy('job_master_id');

        // Segment-based collection for Dandori and 1st Check matching Input Harian
        $realtimeDandoriSegsByJob = [];

        foreach ($dandoriModels as $d) {
            $jId = (int) $d->next_job_id;
            $start = $d->start_time ? Carbon::parse($d->start_time) : null;
            if (! $start) {
                continue;
            }

            if ($d->finish_time) {
                $end = Carbon::parse($d->finish_time);
            } else {
                $relJob = $jobMastersById->get($d->next_job_id);
                $hasOutput = false;
                if ($dailyRecordsByJobId->has($d->next_job_id)) {
                    $hasOutput = ((int) $dailyRecordsByJobId->get($d->next_job_id)->actual_ok) > 0;
                }
                $isFinished = $relJob && in_array(strtolower((string) $relJob->status), ['completed', 'complete', 'finished', 'closed', 'done'], true);
                $isRunning = $relJob && (strtolower((string) $relJob->status) === 'running' || $hasOutput);

                if ($isFinished && ($relJob->finished_at || $relJob->started_at)) {
                    $end = Carbon::parse($relJob->started_at ?: $relJob->finished_at);
                } elseif ($isRunning && $relJob?->started_at && Carbon::parse($relJob->started_at)->gte($start)) {
                    $end = Carbon::parse($relJob->started_at);
                } elseif ($isRunning && $relJob?->started_at) {
                    $end = Carbon::parse($relJob->started_at);
                } else {
                    $end = now();
                }
            }

            if ($end->lt($start)) {
                $end = clone $start;
            }
            $durSec = (float) abs($end->diffInSeconds($start));
            if ($durSec <= 0 && ! empty($d->duration_minutes)) {
                $durSec = (float) $d->duration_minutes * 60;
                $end = (clone $start)->addSeconds((int) $durSec);
            }

            $realtimeDandoriSegsByJob[$jId][] = [
                'start' => $start->timestamp,
                'end'   => $end->timestamp,
                'dur_sec' => $durSec,
            ];
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('q_checks')) {
            $qcheckModels = \App\Models\QCheck::whereIn('job_master_id', $jobIds)
                ->whereNotNull('start_time')
                ->whereNotNull('finish_time')
                ->get();
            foreach ($qcheckModels as $qc) {
                $qStart = Carbon::parse($qc->start_time);
                $qEnd = Carbon::parse($qc->finish_time);
                $durSec = (float) abs($qEnd->diffInSeconds($qStart));
                if ($durSec <= 0 && ! empty($qc->duration)) {
                    $durSec = (float) $qc->duration * 60;
                    $qEnd = (clone $qStart)->addSeconds((int) $durSec);
                }
                $realtimeDandoriSegsByJob[(int) $qc->job_master_id][] = [
                    'start' => $qStart->timestamp,
                    'end'   => $qEnd->timestamp,
                    'dur_sec' => $durSec,
                ];
            }
        }

        // Incorporate dandori & 1st check segments from downtimes table without duplication
        foreach ($allDowntimes as $dt) {
            $typeUpper = strtoupper(trim($dt->jenis_downtime ?? ''));
            $isDanType = str_contains($typeUpper, 'DANDORI') || str_contains($typeUpper, 'SETUP')
                || str_contains($typeUpper, '1ST_CHECK') || str_contains($typeUpper, '1ST CHECK')
                || str_contains($typeUpper, 'FIRST_CHECK') || str_contains($typeUpper, 'QCHECK')
                || str_contains($typeUpper, 'Q CHECK') || str_contains($typeUpper, 'QUALITY');

            if (! $isDanType) {
                continue;
            }

            $dtStart = $dt->start_time ? Carbon::parse($dt->start_time) : null;
            if (! $dtStart) {
                continue;
            }

            $durSeconds = 0.0;
            $dtEnd = null;
            if (! empty($dt->duration_seconds)) {
                $durSeconds = (float) $dt->duration_seconds;
                $dtEnd = (clone $dtStart)->addSeconds((int) $durSeconds);
            } elseif ($dt->finish_time) {
                $dtEnd = Carbon::parse($dt->finish_time);
                $durSeconds = (float) abs($dtEnd->diffInSeconds($dtStart));
            } else {
                $relJob = $jobMastersById->get($dt->job_master_id);
                $hasOutput = false;
                if ($dailyRecordsByJobId->has($dt->job_master_id)) {
                    $hasOutput = ((int) $dailyRecordsByJobId->get($dt->job_master_id)->actual_ok) > 0;
                }
                $isFinished = $relJob && in_array(strtolower((string) $relJob->status), ['completed', 'complete', 'finished', 'closed', 'done'], true);
                $isRunning = $relJob && (strtolower((string) $relJob->status) === 'running' || $hasOutput);

                if ($isFinished && ($relJob->finished_at || $relJob->started_at)) {
                    $dtEnd = Carbon::parse($relJob->started_at ?: $relJob->finished_at);
                    $durSeconds = (float) abs($dtEnd->diffInSeconds($dtStart));
                } elseif ($isRunning && $relJob?->started_at) {
                    $dtEnd = Carbon::parse($relJob->started_at);
                    $durSeconds = (float) abs($dtEnd->diffInSeconds($dtStart));
                } else {
                    $dtEnd = Carbon::now();
                    $durSeconds = (float) abs($dtEnd->diffInSeconds($dtStart));
                }
            }

            if ($durSeconds <= 0) {
                continue;
            }

            $startTs = $dtStart->timestamp;
            $endTs = $dtEnd ? $dtEnd->timestamp : ($startTs + (int) $durSeconds);
            $dtJobId = (int) $dt->job_master_id;

            $alreadyExists = false;
            if (isset($realtimeDandoriSegsByJob[$dtJobId])) {
                foreach ($realtimeDandoriSegsByJob[$dtJobId] as $seg) {
                    $overlap = min($endTs, $seg['end']) - max($startTs, $seg['start']);
                    if ($overlap > 10) {
                        $alreadyExists = true;
                        break;
                    }
                }
            }

            if (! $alreadyExists) {
                $realtimeDandoriSegsByJob[$dtJobId][] = [
                    'start' => $startTs,
                    'end'   => $endTs,
                    'dur_sec' => $durSeconds,
                ];
            }
        }

        $dandoriTotalMinutes = 0.0;
        $currDandoriMinutes = 0.0;
        foreach ($realtimeDandoriSegsByJob as $jId => $segs) {
            $jobDur = array_sum(array_column($segs, 'dur_sec')) / 60.0;
            $dandoriTotalMinutes += $jobDur;
            if ($runningRecord && in_array((int) $jId, $runningGroupJobIds, true)) {
                $currDandoriMinutes += $jobDur;
            }
        }
        $dandoriTotalMinutes = round($dandoriTotalMinutes, 1);
        $currDandoriMinutes = round($currDandoriMinutes, 1);

        // GSPH ACTUAL: Hanya memasukkan item/job yang sudah selesai diproduksi (status completed/finished/closed/done)
        // Item yang sedang berjalan (running/paused) atau belum mulai (pending) tidak dihitung ke GSPH ACTUAL.
        $finishedStatuses = ['completed', 'complete', 'finished', 'closed', 'done'];
        $includedJobIds = [];
        $runningJobId = null;
        if ($runningRecord && $runningRecord->jobMaster) {
            $runningJobId = $runningRecord->job_master_id;
        }

        foreach ($dailyRecords as $dp) {
            $jm = $dp->jobMaster;
            if (! $jm) {
                continue;
            }
            $jmStatus = strtolower((string) $jm->status);
            // Sesuai requirement: Item yang sedang berjalan jangan dihitung dahulu. Setelah selesai, baru masukkan hasilnya.
            if (in_array($jmStatus, $finishedStatuses, true)) {
                $includedJobIds[] = $dp->job_master_id;
            }
        }

        $expandedIncludedJobIds = [];
        foreach ($includedJobIds as $incId) {
            foreach ($rootToGroupJobIds[$incId] ?? [$incId] as $gId) {
                $expandedIncludedJobIds[] = (int) $gId;
            }
        }
        $expandedIncludedJobIds = array_values(array_unique($expandedIncludedJobIds));

        // Sum qty for included jobs (use actual_ok as output qty)
        $okCum = 0;
        foreach ($dailyRecords as $dp) {
            if (in_array($dp->job_master_id, $includedJobIds)) {
                $okCum += (int) $dp->actual_ok;
            }
        }

        // Compute durations for included jobs only
        $runtimeCumSeconds = 0;
        foreach ($dailyRecords as $dp) {
            if (! in_array($dp->job_master_id, $includedJobIds)) {
                continue;
            }
            $dpRuntime = (float) $dp->runtime_seconds;
            if ($dpRuntime <= 0 && $dp->jobMaster) {
                $jmStatus = strtolower((string) $dp->jobMaster->status);
                if ($jmStatus === 'running') {
                    $session = $sessionsMap->get($dp->job_master_id);
                    if ($session && $session->start_time) {
                        $dpRuntime = (float) $session->total_seconds;
                        if ($session->status === 'running') {
                            $dpRuntime += abs(\Carbon\Carbon::now()->diffInSeconds(\Carbon\Carbon::parse($session->start_time)));
                        }
                    } elseif ($dp->jobMaster->started_at) {
                        $dpRuntime = abs(\Carbon\Carbon::now()->diffInSeconds(\Carbon\Carbon::parse($dp->jobMaster->started_at)));
                    }
                } elseif ($jmStatus === 'paused') {
                    $session = $sessionsMap->get($dp->job_master_id);
                    $dpRuntime = (float) ($session->total_seconds ?? 0);
                } elseif ($dp->jobMaster->started_at) {
                    $endAt = $dp->jobMaster->finished_at ?: \Carbon\Carbon::now();
                    $dpRuntime = abs(\Carbon\Carbon::parse($endAt)->diffInSeconds(\Carbon\Carbon::parse($dp->jobMaster->started_at)));
                }
            }
            if ($dpRuntime < 0) {
                $dpRuntime = 0;
            }
            $runtimeCumSeconds += $dpRuntime;
        }
        $runtimeCumMinutes = round($runtimeCumSeconds / 60, 1);
        if ($runtimeCumMinutes < 0) {
            $runtimeCumMinutes = 0;
        }

        // Dandori + 1st check for included jobs
        $dandoriCumMinutes = 0.0;
        foreach ($realtimeDandoriSegsByJob as $jId => $segs) {
            if (in_array((int) $jId, $expandedIncludedJobIds, true)) {
                $jobDur = array_sum(array_column($segs, 'dur_sec')) / 60.0;
                $dandoriCumMinutes += $jobDur;
            }
        }
        $dandoriCumMinutes = round($dandoriCumMinutes, 1);

        // Downtime for included jobs
        $dtCumMinutes = 0.0;
        foreach ($allDowntimes as $dt) {
            if ($dt->job_master_id && in_array((int) $dt->job_master_id, $expandedIncludedJobIds, true)) {
                $type = strtoupper(trim($dt->jenis_downtime ?? ''));
                if (ProductionMetricsService::isExcludedDowntimeType($type)) {
                    continue;
                }
                $dur = $this->downtimeDurationSeconds($dt) / 60;
                if ($dur > 0) {
                    $dtCumMinutes += $dur;
                }
            }
        }
        $dtCumMinutes = round($dtCumMinutes, 1);

        // TPT Aktual = Press Time + Dandori + 1st Check + Downtime (akumulatif sampai item berjalan)
        $actualTptMinutes = round($runtimeCumMinutes + $dandoriCumMinutes + $dtCumMinutes, 1);
        if ($actualTptMinutes < 0) {
            $actualTptMinutes = 0;
        }

        // GSPH ACTUAL = (Total Qty seluruh item yang sudah diproses sampai item berjalan / Total TPT) × 60
        $gsph = ($okCum > 0 && $actualTptMinutes > 0 && is_finite($actualTptMinutes))
            ? (int) round(($okCum / $actualTptMinutes) * 60)
            : 0;

        $jobName = '-';
        $currItemTargetGsph = 0;
        if ($hasRunning && $runningRecord?->jobMaster) {
            $jmObj = $runningRecord->jobMaster;
            $matchedPlan = $plansByIdentifier[$jmObj->job_number ?? ''] ?? null;
            if (! $matchedPlan) {
                // Cari dari canonical atau rootPlan
                foreach ($plans as $pCandidate) {
                    if ($pCandidate->canonicalJobNumber($plans) === ($jmObj->job_number ?? '')) {
                        $matchedPlan = $pCandidate;
                        break;
                    }
                }
            }
            if ($matchedPlan && ! empty(trim($matchedPlan->job_no ?? ''))) {
                $jobName = trim($matchedPlan->job_no);
            } else {
                $raw = $jmObj->job_name ?? $jmObj->job_number ?? '';
                $jobName = $shortJob($raw);
            }
            if ($matchedPlan) {
                $currItemTargetGsph = (int) round((float) ($matchedPlan->gsph_item ?? 0));
            }
        }

        // GSPH CURRENT:
        // Berdasarkan akumulasi input GOOD dari leader di Input Harian (actual_ok).
        // Tidak terus berubah/turun hanya karena waktu berjalan jika tidak ada penambahan progress.
        // Jika belum ada output sama sekali (currOk = 0), CURR = 0 atau '-' jika tidak ada running.
        // Standar pembanding CURR adalah GSPH/ITEM (CT) PPC dari item yang sedang berjalan.
        $currRuntimeMinutes = round($currRuntime / 60, 1);
        $currGsph = 0;
        if ($hasRunning && $runningRecord && $runningRecord->jobMaster) {
            $currQtyRunning = (int) $currOk;
            $currPressTime = (float) $currRuntimeMinutes;
            $currDandori = (float) $currDandoriMinutes;
            $currDowntime = (float) ($currItemAllDtMinutes ?? $currDtTotal);
            $currDenom = $currPressTime + $currDandori + $currDowntime;
            if ($currQtyRunning > 0 && $currDenom > 0 && is_finite($currDenom)) {
                $currGsph = (int) round(($currQtyRunning / $currDenom) * 60);
            } else {
                $currGsph = 0;
            }
        }

        // TARGET GSPH PPC:
        // Ambil target GSPH shift/press dari total plan qty / (total plan tpt / 60)
        // atau fallback max gsph_item dari plans
        $totalPlanTptMinutes = (float) $rootPlans->sum(fn ($p) => $p->effectiveTptMinutes($plans));
        if ($planQty > 0 && $totalPlanTptMinutes > 0) {
            $gsphPlan = ProductionMetricsService::shiftPlanGsph($planQty, $totalPlanTptMinutes);
        } else {
            $planGsphItem = (int) round($plans->max('gsph_item') ?: 0);
            $gsphPlan = $planGsphItem > 0 ? $planGsphItem : ProductionMetricsService::gsph($planQty, max($runtimeMinutes, 30));
        }

        $dtProdLabel = round($dtProdMinutes, 1).' m';
        $dtTotalLabel = round($dtTotalMinutes, 1).' m';
        $dtMachLabel = round($dtMachMinutes, 1).' m';
        $dtDiesLabel = round($dtDiesMinutes, 1).' m';
        $dtMatLabel = round($dtMatMinutes, 1).' m';
        $dtLogLabel = round($dtLogMinutes, 1).' m';

        $kpi = [
            ['desc' => 'QTY',      'plan' => (string) $planQty,           'actual' => (string) $ok,         'actualLink' => true, 'current' => $hasRunning ? (string) $currOk : '-'],
            ['desc' => 'GSPH',     'plan' => (string) $gsphPlan,          'actual' => (string) $gsph,       'current' => $hasRunning ? (string) $currGsph : '-', 'currTarget' => $hasRunning ? (string) $currItemTargetGsph : '0'],
            ['desc' => 'PROD_T',   'plan' => '0 m',                      'actual' => $dtProdLabel,        'current' => $hasRunning ? $currDtProd.' m' : '-', 'popup' => true],
            ['desc' => 'TOTAL_DT', 'plan' => '0 m',                      'actual' => $dtTotalLabel,       'current' => $hasRunning ? $currDtTotal.' m' : '-', 'popup' => true, 'danger' => $dtTotalMinutes > 0],
            ['desc' => 'MACH_T',   'plan' => '0 m',                      'actual' => $dtMachLabel,        'current' => $hasRunning ? $currDtMach.' m' : '-', 'popup' => true],
            ['desc' => 'DIES_T',   'plan' => '0 m',                      'actual' => $dtDiesLabel,        'current' => $hasRunning ? $currDtDies.' m' : '-', 'popup' => true],
            ['desc' => 'MAT_T',    'plan' => '0 m',                      'actual' => $dtMatLabel,         'current' => $hasRunning ? $currDtMat.' m' : '-', 'popup' => true],
            ['desc' => 'LOG_T',    'plan' => '0 m',                      'actual' => $dtLogLabel,         'current' => $hasRunning ? $currDtLog.' m' : '-', 'popup' => true],

            ['desc' => 'OVERTIME', 'plan' => '0 m',                      'actual' => '0 m',               'current' => $hasRunning ? '0 m' : '-'],
            ['desc' => 'REPAIR',   'plan' => '0 pcs',                    'actual' => $repair.' pcs',      'actualPct' => ($ok > 0 ? round(($repair / $ok) * 100, 1) : 0).'%', 'current' => $hasRunning ? $currRepair.' pcs' : '-', 'popup' => true],
            ['desc' => 'REJECT',   'plan' => '0 pcs',                    'actual' => $reject.' pcs',      'actualPct' => ($ok > 0 ? round(($reject / $ok) * 100, 1) : 0).'%', 'current' => $hasRunning ? $currReject.' pcs' : '-', 'popup' => true],
        ];

        $detailData = [
            'QTY' => ['type' => 'production', $lineName => ['rows' => $qtyRows, 'total' => (string) $ok]],
            'TOTAL_DT' => ['type' => 'dt_summary', $lineName => ['rows' => $dtRows, 'total' => (string) round($dtTotalMinutes, 1)]],
            'MACH_T' => ['type' => 'dt_detail',  $lineName => ['rows' => $machRows, 'total' => (string) round($dtMachMinutes, 1)]],
            'DIES_T' => ['type' => 'dt_detail',  $lineName => ['rows' => $diesRows, 'total' => (string) round($dtDiesMinutes, 1)]],
            'MAT_T' => ['type' => 'dt_detail',  $lineName => ['rows' => $matRows, 'total' => (string) round($dtMatMinutes, 1)]],
            'LOG_T' => ['type' => 'dt_detail',  $lineName => ['rows' => $logRows, 'total' => (string) round($dtLogMinutes, 1)]],
            'PROD_T' => ['type' => 'dt_detail',  $lineName => ['rows' => $prodRows, 'total' => (string) round($dtProdMinutes, 1)]],
            'REPAIR' => ['type' => 'quality',    $lineName => ['rows' => $repairRows, 'total' => (string) $repair]],
            'REJECT' => ['type' => 'quality',    $lineName => ['rows' => $rejectRows, 'total' => (string) $reject]],
        ];

        $uniqueBasePlans = $plans->filter(fn ($p) => empty($p->parent_job_id));
        $totalJobs = $uniqueBasePlans->count();

        // Finished jobs: count unique base plans that are actually completed
        // (Status completed/complete/finished/closed/done, act_finish terisi, atau finished_at terisi,
        //  dan TIDAK sedang aktif running / paused)
        $finishedStatuses = ['finished', 'complete', 'completed', 'closed', 'done'];
        $finishedBaseCount = 0;
        foreach ($uniqueBasePlans as $bp) {
            $rootIdent = $bp->canonicalJobNumber($plans);
            $bJob = $jobMasters->get($rootIdent);
            if (! $bJob) {
                $bjn = trim($bp->job_no ?? '');
                $bjm = trim($bp->job_master ?? '');
                $legacyIdent = $bjn ? ($bjn.'-'.$bp->id) : ('AUTO-'.\Illuminate\Support\Str::slug($bjm).'-'.$bp->id);
                $bJob = $jobMasters->get($legacyIdent);
            }

            // Status dari JobMaster atau ProductionPlan
            $jmStatus = strtolower((string) ($bJob?->status ?? $bp->status ?? ''));
            $rootFinished = in_array($jmStatus, $finishedStatuses, true)
                || ! empty($bJob?->finished_at)
                || ! empty($bp->act_finish);

            // Child slices check
            $childPlans = $plans->filter(fn ($cp) => ! empty($cp->parent_job_id) && (int) $cp->parent_job_id === (int) $bp->id);
            $hasChildRunning = false;
            $hasChildFinished = false;
            foreach ($childPlans as $cp) {
                $cIdent = $cp->canonicalJobNumber($plans);
                $cJob = $jobMasters->get($cIdent);
                if (! $cJob) {
                    $cjn = trim($cp->job_no ?? '');
                    $cjm = trim($cp->job_master ?? '');
                    $cLegacyIdent = $cjn ? ($cjn.'-'.$cp->id) : ('AUTO-'.\Illuminate\Support\Str::slug($cjm).'-'.$cp->id);
                    $cJob = $jobMasters->get($cLegacyIdent);
                }
                $cStatus = strtolower((string) ($cJob?->status ?? $cp->status ?? ''));
                if (in_array($cStatus, ['running', 'paused'], true)) {
                    $hasChildRunning = true;
                }
                if (in_array($cStatus, $finishedStatuses, true) || ! empty($cJob?->finished_at) || ! empty($cp->act_finish)) {
                    $hasChildFinished = true;
                }
            }

            // Jangan hitung sebagai finished jika root atau child-nya sedang aktif running / paused
            $isActive = in_array($jmStatus, ['running', 'paused'], true) || $hasChildRunning;
            $isFinished = ! $isActive && ($rootFinished || $hasChildFinished);

            if ($isFinished) {
                $finishedBaseCount++;
            }
        }
        $finishedJobs = $finishedBaseCount;
        if ($totalJobs > 0 && $finishedJobs > $totalJobs) {
            $finishedJobs = $totalJobs;
        }
        $jobActual = $finishedJobs.'/'.$totalJobs;

        // Hitung pemakaian mesin per plan/item (cocokkan kolom Excel A-1 sampai A-4 atau fallback total_mesin)
        $resolveMachineCount = function ($planItem): int {
            if (! $planItem) {
                return 1;
            }
            $activeFromCols = 0;
            foreach (['a1', 'a2', 'a3', 'a4'] as $col) {
                if (isset($planItem->{$col}) && (float) $planItem->{$col} > 0) {
                    $activeFromCols++;
                }
            }
            if ($activeFromCols > 0) {
                return $activeFromCols;
            }
            $tm = (int) ($planItem->total_mesin ?? 0);

            return $tm > 0 ? $tm : 1;
        };

        // Plan Stroke kumulatif = Total Qty Plan * jumlah mesin yang dipakai tiap item
        $planStrokeTotal = 0;
        foreach ($uniqueBasePlans as $bp) {
            $mCount = $resolveMachineCount($bp);
            $planStrokeTotal += $bp->effectiveTargetQty($plans) * $mCount;
        }

        // Actual Stroke = Total Qty (ok + repair + reject) * jumlah mesin yang dipakai
        $totalStroke = 0;
        foreach ($dailyRecords as $dp) {
            $matchedPlan = null;
            if ($dp->jobMaster) {
                $matchedPlan = $plansByIdentifier[$dp->jobMaster->job_number ?? ''] ?? null;
            }
            $mCount = $resolveMachineCount($matchedPlan);
            $itemTotalQty = (int) $dp->actual_ok + (int) $dp->actual_repair + (int) $dp->actual_reject;
            $totalStroke += ($itemTotalQty * $mCount);
        }

        // Current Stroke untuk item berjalan
        $currStroke = '-';
        if ($hasRunning && $runningRecord) {
            $matchedPlan = null;
            if ($runningRecord->jobMaster) {
                $matchedPlan = $plansByIdentifier[$runningRecord->jobMaster->job_number ?? ''] ?? null;
            }
            $currMCount = $resolveMachineCount($matchedPlan);
            $currTotalQty = (int) $currOk + (int) $currRepair + (int) $currReject;
            $currStroke = (string) ($currTotalQty * $currMCount);
        }

        $meta = [
            'job' => $jobName,
            'jobPlan' => (string) $totalJobs,
            'jobActual' => $jobActual,
            'strokePlan' => (string) $planStrokeTotal,
            'stroke' => (string) $totalStroke,
            'currStroke' => (string) $currStroke,
        ];

        return compact('kpi', 'detailData', 'meta');
    }

    public static function signalUpdate(string $line): void
    {
        if ($line) {
            Cache::put("dash_update_{$line}", now()->timestamp, 60);
        }
    }

    public static function getUpdatedLines(): array
    {
        $lines = [];
        $prefix = 'dash_update_';
        $prefixLen = strlen($prefix);
        foreach (Cache::getMultiple([]) as $key => $val) {
            // all keys not possible with file cache; fallback handled in stream endpoint
        }

        return $lines;
    }

    public static function hasUpdate(string $line): bool
    {
        return Cache::has("dash_update_{$line}");
    }

    public static function consumeUpdate(string $line): ?int
    {
        $ts = Cache::get("dash_update_{$line}");
        if ($ts) {
            Cache::forget("dash_update_{$line}");

            return $ts;
        }

        return null;
    }

    private function downtimeDurationSeconds(Downtime $dt): float
    {
        if (! empty($dt->duration_seconds)) {
            return (float) $dt->duration_seconds;
        }
        if ($dt->finish_time) {
            return (float) abs(Carbon::parse($dt->finish_time)->diffInSeconds(Carbon::parse($dt->start_time)));
        }
        if ($dt->start_time) {
            return (float) abs(Carbon::now()->diffInSeconds(Carbon::parse($dt->start_time)));
        }

        return 0.0;
    }

    private function normalizePressName(?string $value): string
    {
        $normalized = strtoupper(trim((string) $value));
        $normalized = preg_replace('/^(PRESS|LINE)\s+/', '', $normalized);

        return preg_replace('/[\s\-_.]+/', '', $normalized);
    }

    protected static array $plansCache = [];

    protected static ?Collection $allLineMasters = null;

    protected static array $resolvedDates = [];

    public static function flushCache(): void
    {
        self::$plansCache = [];
        self::$allLineMasters = null;
        self::$resolvedDates = [];
    }

    /**
     * Tanggal schedule yang benar-benar punya data. Kalau tanggal yang diminta kosong,
     * mundur ke tanggal schedule terakhir yang punya job supaya dashboard tidak blank.
     */
    private function resolvePlanDate(string $date): string
    {
        if (isset(self::$resolvedDates[$date])) {
            return self::$resolvedDates[$date];
        }

        $dayStart = Carbon::parse($date)->startOfDay()->toDateString();
        $dayEnd = Carbon::parse($date)->startOfDay()->addDay()->toDateString();

        $hasJobs = ProductionPlan::where('plan_date', '>=', $dayStart)
            ->where('plan_date', '<', $dayEnd)
            ->activePpcRevision()
            ->where('row_type', 'job')
            ->exists();

        if ($hasJobs) {
            self::$resolvedDates[$date] = $date;

            return $date;
        }

        $latest = ProductionPlan::activePpcRevision()->where('row_type', 'job')->max('plan_date');
        $resolved = $latest ? Carbon::parse($latest)->toDateString() : $date;
        self::$resolvedDates[$date] = $resolved;

        return $resolved;
    }

    /**
     * Baris job untuk tanggal + shift tertentu.
     */
    private function getPlansForDateAndShift(string $date, bool $isMorning)
    {
        $cacheKey = $date.'_'.($isMorning ? '1' : '2');
        if (isset(self::$plansCache[$cacheKey])) {
            return self::$plansCache[$cacheKey];
        }

        $dayStart = Carbon::parse($date)->startOfDay()->toDateString();
        $dayEnd = Carbon::parse($date)->startOfDay()->addDay()->toDateString();

        $plans = ProductionPlan::where('plan_date', '>=', $dayStart)
            ->where('plan_date', '<', $dayEnd)
            ->activePpcRevision()
            ->where(function ($q) use ($isMorning) {
                if ($isMorning) {
                    $q->where('shift_name', 'like', '%Pagi%')
                        ->orWhere(function ($sq) {
                            $sq->where('shift_name', 'like', '%1%')
                                ->where('shift_name', 'not like', '%Malam%');
                        });
                } else {
                    $q->where('shift_name', 'like', '%Malam%')
                        ->orWhere(function ($sq) {
                            $sq->where('shift_name', 'like', '%2%')
                                ->where('shift_name', 'not like', '%Pagi%');
                        });
                }
            })
            ->where('row_type', 'job')
            ->where(function ($q) {
                $q->whereNotIn('job_no', ['TOTAL FINISH', 'TOTAL FNISH', 'FINISH'])
                    ->orWhereNull('job_no');
            })
            ->orderBy('row_no')
            ->get();

        self::$plansCache[$cacheKey] = $plans;

        return $plans;
    }

    private function pressMatches(ProductionPlan $plan, string $lineName): bool
    {
        $target = $this->normalizePressName($lineName);
        if ($target === '') {
            return false;
        }

        $pressRaw = trim((string) ($plan->press_name ?? ''));
        if ($pressRaw !== '' && $this->normalizePressName($pressRaw) === $target) {
            return true;
        }

        if (self::$allLineMasters === null) {
            self::$allLineMasters = LineMaster::all();
        }

        // press_name kadang tersimpan sebagai line_code (mis. "PA"), bukan "PRESS A"
        if ($pressRaw !== '') {
            $master = self::$allLineMasters->firstWhere('line_name', $lineName);
            if ($master && $this->normalizePressName($master->line_code ?? '') === $this->normalizePressName($pressRaw)) {
                return true;
            }
        }

        $lineMasterId = $plan->line_master_id ?? null;
        if ($lineMasterId) {
            $master = self::$allLineMasters->firstWhere('line_name', $lineName);
            if ($master && (string) $lineMasterId === (string) $master->id) {
                return true;
            }
        }

        return false;
    }

    private function emptyMetrics(string $lineName): array
    {
        $kpi = [
            ['desc' => 'QTY',      'plan' => '0',     'actual' => '0',     'actualLink' => true, 'current' => '-'],
            ['desc' => 'GSPH',     'plan' => '0',     'actual' => '0',     'current' => '-'],
            ['desc' => 'PROD_T',   'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],
            ['desc' => 'TOTAL_DT', 'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],
            ['desc' => 'MACH_T',   'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],
            ['desc' => 'DIES_T',   'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],
            ['desc' => 'MAT_T',    'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],
            ['desc' => 'LOG_T',    'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],

            ['desc' => 'OVERTIME', 'plan' => '0 m',   'actual' => '0 m',   'current' => '-'],
            ['desc' => 'REPAIR',   'plan' => '0 pcs', 'actual' => '0 pcs', 'actualPct' => '0%',   'current' => '0 pcs'],
            ['desc' => 'REJECT',   'plan' => '0 pcs', 'actual' => '0 pcs', 'actualPct' => '0%',   'current' => '0 pcs'],
        ];
        $detailData = [
            'QTY' => ['type' => 'production', $lineName => ['rows' => [], 'total' => '0']],
            'TOTAL_DT' => ['type' => 'dt_summary', $lineName => ['rows' => [], 'total' => '0']],
            'MACH_T' => ['type' => 'dt_detail',  $lineName => ['rows' => [], 'total' => '0']],
            'DIES_T' => ['type' => 'dt_detail',  $lineName => ['rows' => [], 'total' => '0']],
            'MAT_T' => ['type' => 'dt_detail',  $lineName => ['rows' => [], 'total' => '0']],
            'LOG_T' => ['type' => 'dt_detail',  $lineName => ['rows' => [], 'total' => '0']],
            'PROD_T' => ['type' => 'dt_detail',  $lineName => ['rows' => [], 'total' => '0']],
            'REPAIR' => ['type' => 'quality',    $lineName => ['rows' => [], 'total' => '0']],
            'REJECT' => ['type' => 'quality',    $lineName => ['rows' => [], 'total' => '0']],
        ];
        $meta = [
            'job' => '-',
            'jobPlan' => '0',
            'jobActual' => '0/0',
            'stroke' => '0',
        ];

        return compact('kpi', 'detailData', 'meta');
    }
}
