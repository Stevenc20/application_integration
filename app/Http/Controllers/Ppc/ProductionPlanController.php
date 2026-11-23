<?php

namespace App\Http\Controllers\Ppc;

use App\Events\ProductionPlanUpdated;
use App\Http\Controllers\Controller;
use App\Models\JobMaster;
use App\Models\LineMaster;
use App\Models\MasterStamping;
use App\Models\ProductionPlan;
use App\Models\RecoveryItem;
use App\Services\ExcelScheduleParser;
use App\Services\ProductionMetricsService;
use App\Services\TimelineGenerationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProductionPlanController extends Controller
{
    public function index(Request $request)
    {
        // 1. DATA CONTEXT: Cari data terbaru hanya untuk default awal
        $maxDateRecord = ProductionPlan::activePpcRevision()->orderBy('plan_date', 'desc')->first();
        $maxDate = $maxDateRecord ? $maxDateRecord->plan_date->toDateString() : now()->toDateString();

        $latestImport = ProductionPlan::activePpcRevision()->orderBy('created_at', 'desc')->first();
        $lastImportAt = $latestImport ? $latestImport->created_at->format('d M Y H:i') : '—';

        $rawDate = $request->get('date');
        $date = $rawDate ?: now()->toDateString();

        // Sync LKH / Input Harian quantities to ProductionPlan for display
        try {
            $plansForDate = ProductionPlan::whereDate('plan_date', $date)->get();
            $mergeService = app(\App\Services\PpcScheduleMergeService::class);

            // Process per root schedule identity (ONE SCHEDULE = ONE JOB IDENTITY)
            // Never fall back to JobMaster::where('job_number', 'LIKE', "{$jn}-%"), which would
            // cross-contaminate independent schedules that share the same job_no!
            $rootPlans = $plansForDate->filter(fn (ProductionPlan $p) => ($p->row_type ?? 'job') === 'job' && !$p->isChildSlice());

            foreach ($rootPlans as $rootPlan) {
                $jn = trim($rootPlan->job_no ?? '');
                $jm = trim($rootPlan->job_master ?? '');
                if (blank($jn) && blank($jm)) {
                    continue;
                }

                $groupSlices = $rootPlan->getScheduleGroupPlans($plansForDate);
                $groupPlanIds = $groupSlices->pluck('id')->map(fn ($id) => (int) $id)->all();

                $targetJobIds = [];
                foreach ($groupPlanIds as $pid) {
                    $linkedJob = $mergeService->findLinkedJobMaster($pid);
                    if ($linkedJob) {
                        $targetJobIds[] = (int) $linkedJob->id;
                    }
                }
                $targetJobIds = array_values(array_unique($targetJobIds));

                if (! empty($targetJobIds)) {
                    $dailyRecords = \App\Models\DailyProduction::whereIn('job_master_id', $targetJobIds)
                        ->whereDate('work_date', $date)
                        ->get();

                    if ($dailyRecords->isNotEmpty()) {
                        $ok = $dailyRecords->sum(fn ($d) => $d->actual_ok ?? $d->actual_qty ?? 0);
                        $repair = $dailyRecords->sum(fn ($d) => $d->actual_repair ?? $d->repair_qty ?? 0);
                        $reject = $dailyRecords->sum(fn ($d) => $d->actual_reject ?? $d->reject_qty ?? 0);
                    } else {
                        [$winStart, $winEnd] = \App\Services\ProductionMetricsService::shiftWindow($date, $rootPlan->shift_name ?? 'Shift Pagi');
                        $ok = \App\Models\ProductionLog::whereIn('job_master_id', $targetJobIds)
                            ->where('created_at', '>=', $winStart)
                            ->where('created_at', '<', $winEnd)
                            ->sum('ok_qty');
                        $repair = \App\Models\ProductionLog::whereIn('job_master_id', $targetJobIds)
                            ->where('created_at', '>=', $winStart)
                            ->where('created_at', '<', $winEnd)
                            ->sum('repair_qty');
                        $reject = \App\Models\ProductionLog::whereIn('job_master_id', $targetJobIds)
                            ->where('created_at', '>=', $winStart)
                            ->where('created_at', '<', $winEnd)
                            ->sum('reject_qty');
                    }

                    // Store the schedule identity's actuals on the root plan, and zero out child slices'
                    // ok/repair/reject so that summing $jobPlans->sum('ok') in TOTAL FINISH never double-counts!
                    $rootPlan->update([
                        'ok' => (float) $ok,
                        'repair' => (float) $repair,
                        'reject' => (float) $reject,
                    ]);

                    if ($groupSlices->count() > 1) {
                        $childIds = $groupSlices->filter(fn (ProductionPlan $s) => (int) $s->id !== (int) $rootPlan->id)
                            ->pluck('id')
                            ->all();
                        if (! empty($childIds)) {
                            ProductionPlan::whereIn('id', $childIds)->update([
                                'ok' => 0,
                                'repair' => 0,
                                'reject' => 0,
                            ]);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('Failed to auto-sync PPC quantities: '.$e->getMessage());
        }

        $currentPress = strtoupper($request->get('press', 'PRESS A'));
        $hasExplicitShift = $request->has('shift');
        $currentShift = $request->get('shift', 'Pagi');

        // 3. GET DATA CONTEXT
        $allAvailableForDate = ProductionPlan::whereDate('plan_date', $date)->get();
        $hasDataOnDate = $allAvailableForDate->count() > 0;

        // Smart Fallback Press & Shift
        if ($hasDataOnDate) {
            $existingPresses = $allAvailableForDate->pluck('press_name')->unique()->toArray();
            $matchFound = false;
            foreach ($existingPresses as $ep) {
                if (stripos($ep, $currentPress) !== false) {
                    $currentPress = $ep;
                    $matchFound = true;
                    break;
                }
            }
            if (! $matchFound && $currentPress !== 'ALL') {
                $currentPress = $existingPresses[0];
            }

            // Re-fetch shifts for the new currentPress
            $availableShifts = $allAvailableForDate
                ->when($currentPress !== 'ALL', fn ($q) => $q->where('press_name', $currentPress))
                ->pluck('shift_name')
                ->unique()
                ->toArray();

            // Fuzzy match shift: cari nama shift di DB yang mengandung keyword (Pagi→Shift Pagi)
            if (! in_array($currentShift, $availableShifts) && count($availableShifts) > 0) {
                foreach ($availableShifts as $s) {
                    if (stripos($s, $currentShift) !== false) {
                        $currentShift = $s;
                        break;
                    }
                }
                // Jangan fallback ke shift lain jika user eksplisit klik shift tertentu
                if (! in_array($currentShift, $availableShifts) && ! $hasExplicitShift) {
                    $currentShift = $availableShifts[0];
                }
            }
        } else {
            $availableShifts = [];
        }

        // 4. PACKAGING METADATA
        $activeFilters = [
            'date' => $date,
            'press' => $currentPress,
            'shift' => $currentShift,
            'has_data' => $hasDataOnDate,
            'max_date' => $maxDate,
            'last_import' => $lastImportAt,
        ];

        // =====================================
        // QUERY 1: ALL ROWS (for totals calculation)
        // No extra filters — includes total_finish, note, etc.
        // =====================================
        $allPlans = ProductionPlan::with('line')
            ->activePpcRevision()
            ->whereDate('plan_date', $date);

        if ($currentPress !== 'ALL') {
            $allPlans->where('press_name', $currentPress);
        }
        if ($currentShift !== 'ALL') {
            $allPlans->where('shift_name', $currentShift);
        }
        if ($request->filled('status') && $request->status !== '') {
            $allPlans->where(DB::raw('LOWER(status)'), strtolower($request->status));
        }
        $allPlans = $allPlans->orderBy('row_no', 'asc')
            ->get();

        // =====================================
        // QUERY 2: DISPLAY ROWS (for table, with drag-drop)
        // Exclude total_finish, note, summary, and ghost rows
        // =====================================
        $plans = ProductionPlan::with('line')
            ->activePpcRevision()
            ->whereDate('plan_date', $date);

        if ($currentPress !== 'ALL') {
            $plans->where('press_name', $currentPress);
        }
        if ($currentShift !== 'ALL') {
            $plans->where('shift_name', $currentShift);
        }
        if ($request->filled('status') && $request->status !== '') {
            $plans->where(DB::raw('LOWER(status)'), strtolower($request->status));
        }
        $plans = $plans->orderBy('row_no', 'asc')
            ->where(function ($q) {
                $q->where('row_type', '!=', 'total_finish')
                    ->where('row_type', '!=', 'note')
                    ->where(function ($q2) {
                        $q2->whereNull('job_master')
                            ->orWhere('job_master', 'NOT LIKE', '%TOTAL FINISH%');
                    })
                    ->where(function ($q2) {
                        $q2->whereNull('job_no')
                            ->orWhere('job_no', 'NOT LIKE', '%TOTAL FINISH%');
                    });
            })
            ->get();

        // Dynamically populate actual downtime minutes from Downtime table so PPC reflects leader's abnormality entries
        $allJobPlanIds = $allPlans->pluck('id')->all();
        if (!empty($allJobPlanIds)) {
            $matchingJobMasters = \App\Models\JobMaster::where(function ($q) use ($allJobPlanIds) {
                foreach ($allJobPlanIds as $pid) {
                    $q->orWhere('job_number', 'LIKE', "%-{$pid}");
                }
            })->with('downtimes')->get();

            $now = \Carbon\Carbon::now();
            $planActualDt = [];

            foreach ($matchingJobMasters as $jm) {
                $pid = $jm->extractPlanId();
                if (!$pid) continue;

                $dtSecs = 0;
                foreach ($jm->downtimes as $dt) {
                    $type = strtoupper($dt->jenis_downtime ?? '');
                    if (\App\Services\ProductionMetricsService::isExcludedDowntimeType($type)) {
                        continue;
                    }
                    if (!empty($dt->duration_seconds)) {
                        $dtSecs += (float) $dt->duration_seconds;
                    } elseif ($dt->finish_time) {
                        $dtSecs += (float) abs(\Carbon\Carbon::parse($dt->finish_time)->diffInSeconds(\Carbon\Carbon::parse($dt->start_time)));
                    } elseif ($dt->start_time) {
                        $dtSecs += (float) abs($now->diffInSeconds(\Carbon\Carbon::parse($dt->start_time)));
                    }
                }

                if ($dtSecs > 0) {
                    $planActualDt[$pid] = ($planActualDt[$pid] ?? 0) + round($dtSecs / 60.0);
                }
            }

            foreach ($allPlans as $planRow) {
                if (isset($planActualDt[$planRow->id]) && $planActualDt[$planRow->id] > 0) {
                    $planRow->dt_menit = $planActualDt[$planRow->id];
                }
            }

            foreach ($plans as $dispPlan) {
                if (isset($planActualDt[$dispPlan->id]) && $planActualDt[$dispPlan->id] > 0) {
                    $dispPlan->dt_menit = $planActualDt[$dispPlan->id];
                }
            }
        }

        // =====================================
        // TOTAL FINISH ROW (from filtered line & shift data, so sums are accurate)
        // =====================================
        $jobPlans = $allPlans->where('row_type', 'job');

        $totalFinishRow = $allPlans->filter(function ($row) {
            $jm = strtoupper($row->job_master ?? '');
            $jn = strtoupper($row->job_no ?? '');
            $combined = $jm.' '.$jn;

            return ($row->row_type === 'total_finish') || str_contains($combined, 'TOTAL FINISH') || str_contains($combined, 'TOTAL FNISH') || str_contains($combined, 'FINISH');
        })->first();

        // FALLBACK: Generate automatic summary if explicit row is missing
        if (! $totalFinishRow && $allPlans->count() > 0) {
            $totalFinishRow = (object) [
                'id' => 0,
                'plan' => $jobPlans->sum('plan'),
                'ok' => $jobPlans->sum('ok'),
                'repair' => $jobPlans->sum('repair'),
                'reject' => $jobPlans->sum('reject'),
                'total_mesin' => $jobPlans->sum('total_mesin'),
                'ct_detik' => round($jobPlans->where('ct_detik', '>', 0)->avg('ct_detik'), 1),
                'tpt' => $jobPlans->sum('tpt'),
                'process_time' => round($jobPlans->sum('process_time'), 1),
                'reg_active' => $jobPlans->sum('reg_active'),
                'dct' => $jobPlans->sum('dct'),
                'mct' => $jobPlans->sum('mct'),
                'plan_dct' => $jobPlans->sum('plan_dct'),
                'gsph_item' => ProductionMetricsService::gsph(
                    (int) $jobPlans->sum('plan'),
                    (float) $jobPlans->sum('tpt')
                ),
                'start_time' => $allPlans->first()->start_time ?? '—',
                'finish_time' => $allPlans->last()->finish_time ?? '—',
                'row_type' => 'total_finish',
                'a1' => $jobPlans->sum('a1'),
                'a2' => $jobPlans->sum('a2'),
                'a3' => $jobPlans->sum('a3'),
                'a4' => $jobPlans->sum('a4'),
                'dt_menit' => $jobPlans->sum('dt_menit'),
                'job_master' => 'TOTAL FINISH',
                'job_no' => 'TOTAL FINISH',
                'keterangan' => '',
            ];
        } elseif ($totalFinishRow && $jobPlans->isNotEmpty()) {
            // Selalu update nilai aktual ok, repair, reject dari agregasi job plan aktif line ini
            // agar data aktual card tidak beku di nilai Excel (0 atau parameter lama)
            $totalFinishRow->ok = (float) $jobPlans->sum('ok');
            $totalFinishRow->repair = (float) $jobPlans->sum('repair');
            $totalFinishRow->reject = (float) $jobPlans->sum('reject');
            $totalFinishRow->dt_menit = (float) $jobPlans->sum('dt_menit');
        }

        // Card summaries from all data
        $cardSummaries = $allPlans->filter(function ($row) use ($totalFinishRow) {
            if ($totalFinishRow && $row->id === $totalFinishRow->id) {
                return false;
            }
            $combined = strtoupper(($row->job_master ?? '').' '.($row->job_no ?? ''));

            return str_contains($combined, 'PLAN') || str_contains($combined, 'STROKE') ||
                   str_contains($combined, 'TPT') || str_contains($combined, 'GSPH') ||
                   str_contains($combined, 'TOTAL PCS');
        });

        $totalJobs = $allPlans->where('row_type', 'job')
            ->filter(function ($p) {
                if (! empty($p->parent_job_id)) {
                    return false;
                }
                return (! empty($p->job_no) && $p->job_no !== '—') || (! empty($p->job_master) && $p->job_master !== '—');
            })
            ->whereNotIn('job_no', ['TOTAL FINISH', 'TOTAL FNISH', 'FINISH'])
            ->count();

        $lines = LineMaster::where('status', 'active')->orderBy('line_name')->get();

        $pendingRecoveries = \App\Models\RecoverySchedule::with('items')
            ->where('status', 'waiting_approval')
            ->orderBy('created_at', 'desc')
            ->get();

        $pendingRecoveryItems = RecoveryItem::pending()
            ->with('schedule')
            ->orderByRaw('COALESCE(source_date, original_date) desc')
            ->orderBy('press_name')
            ->orderBy('job_master')
            ->get();

        // QUERY OVERFLOW: items that went through timeline engine but couldn't fit
        $overflowQuery = ProductionPlan::whereDate('plan_date', $date)
            ->activePpcRevision()
            ->where('row_type', 'job')
            ->whereNull('start_time')
            ->whereNull('finish_time')
            ->where('source_type', 'ppc')
            ->whereNotNull('job_no')
            ->where('job_no', '!=', '')
            ->whereNotIn('job_no', ['TOTAL FINISH', 'TOTAL FNISH', 'FINISH']);

        if ($currentPress !== 'ALL') {
            $overflowQuery->where('press_name', $currentPress);
        }
        if ($currentShift !== 'ALL') {
            $overflowQuery->where('shift_name', $currentShift);
        }

        $overflowItems = $overflowQuery->get();
        $overflowByPress = $overflowItems->groupBy('press_name');
        $overflowCount = $overflowItems->count();

        // Press config for production boundaries (extended shift, jebol alert)
        $pressMeta = null;
        if ($currentPress !== 'ALL') {
            $pressMeta = \App\Models\LineMaster::where(DB::raw('REPLACE(REPLACE(UPPER(line_name), " ", ""), "-", "")'), 'LIKE', '%'.str_replace([' ', '-', 'LINE'], '', $currentPress).'%')
                ->select('line_name', 'production_start', 'production_end')
                ->first();
        }

        // Boundary overflow: items with finish_time past press production_end
        $boundaryOverflowIds = [];
        if ($pressMeta && $pressMeta->production_end) {
            $endMins = \App\Models\MasterBreakTime::timeToMinutes($pressMeta->production_end);
            $boundaryOverflow = $plans->filter(function ($plan) use ($endMins) {
                if (($plan->row_type ?? 'job') !== 'job') {
                    return false;
                }
                if (! $plan->finish_time) {
                    return false;
                }
                if (($plan->source_type ?? 'ppc') === 'recovery') {
                    return false;
                }

                return \App\Models\MasterBreakTime::timeToMinutes($plan->finish_time) >= $endMins;
            })->values();
            $boundaryOverflowIds = $boundaryOverflow->pluck('id')->toArray();

            $existingIds = $overflowItems->pluck('id')->toArray();
            $newOverflow = $boundaryOverflow->whereNotIn('id', $existingIds);
            if ($newOverflow->isNotEmpty()) {
                $overflowItems = $overflowItems->concat($newOverflow);
                $overflowByPress = $overflowItems->groupBy('press_name');
                $overflowCount = $overflowItems->count();
            }
        }

        return view(
            'ppc.planning.production_plan',
            compact('plans', 'lines', 'date', 'currentPress', 'totalFinishRow', 'cardSummaries', 'currentShift', 'availableShifts', 'totalJobs', 'activeFilters', 'pendingRecoveries', 'pendingRecoveryItems', 'overflowItems', 'overflowByPress', 'overflowCount', 'pressMeta', 'boundaryOverflowIds')
        );
    }

    public function import(Request $request)
    {
        Log::info('--- PRODUCTION PLAN IMPORT STARTED ---');
        $request->validate([
            'excel_file' => 'required|file|max:51200|extensions:xlsx,xls,xlsm',
        ]);

        try {
            $file = $request->file('excel_file');
            $originalName = $file->getClientOriginalName();
            $extension = strtolower($file->getClientOriginalExtension());
            $uploadDir = storage_path('app/uploads');
            $dataPath = $uploadDir.'/prod_plan_temp.'.$extension;

            if (! is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $file->move($uploadDir, 'prod_plan_temp.'.$extension);

            $result = null;
            $parserSource = null;

            // ATTEMPT 1: Python engine
            $python = $this->findPython();
            if ($python) {
                $scriptPath = base_path('scripts/read_schedule_stamping.py');
                if (file_exists($scriptPath)) {
                    $output = $this->runPythonScript($python, $scriptPath, $dataPath, $originalName);
                    if ($output) {
                        $output = trim($output);
                        $jsonStart = strpos($output, '{');
                        if ($jsonStart !== false) {
                            $output = substr($output, $jsonStart);
                        }
                        $parsed = json_decode($output, true);
                        if ($parsed && ! isset($parsed['error'])) {
                            $result = $parsed;
                            $parserSource = 'python';
                            Log::info('[IMPORT] Python engine succeeded.');
                        } else {
                            Log::warning('Python engine failed, falling back to PHP: '.($parsed['error'] ?? 'Invalid JSON'));
                        }
                    } else {
                        Log::warning('Python engine produced no output, falling back to PHP.');
                    }
                }
            } else {
                Log::info('[IMPORT] Python not found, using PHP fallback.');
            }

            // ATTEMPT 2: PHP PhpSpreadsheet fallback
            if (! $result) {
                try {
                    $parser = app(ExcelScheduleParser::class);
                    $result = $parser->parse($dataPath, $originalName);
                    $parserSource = 'php';
                    if (isset($result['error'])) {
                        Log::error('PHP Excel Parser Error: '.$result['error']);
                        @unlink($dataPath);

                        return back()->with('error', 'Error Parsing Excel: '.$result['error']);
                    }
                    Log::info('[IMPORT] PHP ExcelParser succeeded.');
                } catch (\Throwable $e) {
                    Log::error('PHP ExcelParser crashed: '.$e->getMessage());
                    @unlink($dataPath);

                    return back()->with('error', 'Gagal membaca Excel: '.$e->getMessage());
                }
            }

            if (! $result) {
                @unlink($dataPath);

                return back()->with('error', 'Gagal mendapatkan output dari engine Python maupun PHP fallback.');
            }

            // [TRACE JSON] Dump parser output to storage for UAT
            file_put_contents(storage_path('logs/import_dump.json'), json_encode([
                'source' => $parserSource,
                'data' => $result,
            ], JSON_PRETTY_PRINT));

            // PRIORITIZE MANUALLY SELECTED DATE FROM MODAL
            $manualDate = $request->get('date');
            if ($manualDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $manualDate)) {
                $parsedDate = $manualDate;
            } else {
                // Fallback to python extracted date
                $uploadDateStr = $result['upload_date'];
                $parsedDate = $this->parseIndoDate($uploadDateStr)->format('Y-m-d');
            }

            $imported = 0;

            // APPLY SHIFT FILTER FROM MODAL (case-insensitive & normalized)
            $rawShiftFilter = trim((string) $request->get('shift_filter', 'all'));
            $shiftFilter = strtolower($rawShiftFilter);
            $mergeService = app(\App\Services\PpcScheduleMergeService::class);
            $mergeService->assertRevisionSchemaReady();

            $sheets = array_values($result['sheets'] ?? []);
            if ($shiftFilter !== '' && $shiftFilter !== 'all') {
                $targetShiftKey = $mergeService->cleanShift($rawShiftFilter);
                $sheets = array_values(array_filter($sheets, function ($s) use ($mergeService, $targetShiftKey, $shiftFilter) {
                    $sheetShiftName = (string) ($s['shift_name'] ?? '');
                    if ($mergeService->cleanShift($sheetShiftName) === $targetShiftKey) {
                        return true;
                    }

                    return str_contains(strtolower($sheetShiftName), $shiftFilter);
                }));
            }
            $result['sheets'] = $sheets;

            $mergeResult = $mergeService
                ->merge($result['sheets'] ?? [], $parsedDate, Auth::id(), [
                    'source_filename' => $originalName,
                    'shift_scope' => $shiftFilter ?: 'all',
                ]);
            $imported = $mergeResult['counts']['rows_imported'] ?? 0;
            $importPreview = $mergeResult['preview'] ?? null;

            Log::info('[IMPORT] Merge result', [
                'date' => $parsedDate,
                'counts' => $mergeResult['counts'] ?? [],
            ]);
            if (isset($result['log'])) {
                Log::info('[IMPORT] Python parser stats', $result['log']);
            }

            @unlink($dataPath);

            Log::info('[IMPORT] Baseline saved — no timeline regeneration (per SRS Step 1)', [
                'date' => $parsedDate,
                'imported' => $imported,
            ]);

            // OTOMATIS SYNC KE QA: Setiap kali PPC upload jadwal baru, langsung sync ke QA schedules
            try {
                \Illuminate\Support\Facades\Artisan::call('qa:sync-schedule', ['date' => $parsedDate]);
                Log::info("Auto-sync QA schedules triggered for date: {$parsedDate}");
            } catch (\Throwable $e) {
                Log::warning('Auto-sync QA schedule failed: '.$e->getMessage());
            }

            // Auto-redirect to the first parsed sheet for convenience
            if (! empty($result['sheets'])) {
                $firstKey = array_key_first($result['sheets']);
                $firstSheet = $result['sheets'][$firstKey];
                $redirectShift = isset($firstSheet['shift_name'])
                    ? $mergeService->displayShift($firstSheet['shift_name'])
                    : null;

                return redirect()->route('ppc.planning.production_plan', [
                    'date' => $parsedDate,
                    'press' => $firstSheet['press_name'] ?? null,
                    'shift' => $redirectShift,
                ])->with('success', "Import Berhasil! {$imported} data diproses.")
                    ->with('import_preview', $importPreview);
            }

            return back()->with('success', "Import Berhasil! {$imported} data diproses.")
                ->with('import_preview', $importPreview);

        } catch (\Throwable $e) {
            Log::error('Python Import Error: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal import: '.$e->getMessage());
        }
    }

    public function clearDataForm()
    {
        return view('ppc.planning.clear_data');
    }

    public function clearData(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'shift' => 'nullable|in:Pagi,Malam,',
        ]);

        $date = $request->input('date');
        $shift = $request->input('shift');

        $query = ProductionPlan::whereDate('plan_date', $date);

        if ($shift) {
            $query->where('shift_name', 'like', "Shift $shift%");
        }

        app(\App\Services\ScheduleBackupService::class)->captureSnapshot($date, 'pre_clear', Auth::id(), [
            'shift_scope' => $shift ?: 'all',
            'label' => 'Pre-Clear Snapshot ('.$date.($shift ? " - Shift {$shift}" : '').')',
        ]);

        $mergeService = app(\App\Services\PpcScheduleMergeService::class);
        $plans = (clone $query)->get(['id', 'job_no', 'shift_name', 'press_name', 'ok', 'repair', 'reject', 'status', 'act_start']);
        $protectedPlans = $plans->filter(fn ($plan) => $mergeService->planHasProductionActivity($plan));
        $deletableIds = $plans->pluck('id')->diff($protectedPlans->pluck('id'))->values();

        if ($deletableIds->isNotEmpty()) {
            \App\Models\RecoveryItem::whereIn('production_plan_id', $deletableIds)
                ->delete();
        }

        $count = ProductionPlan::whereIn('id', $deletableIds)->delete();
        $skipped = $protectedPlans->count();

        $message = "Clear Data Selesai! $count record untuk tanggal $date".($shift ? " (Shift $shift)" : '').' telah dihapus.';
        if ($skipped > 0) {
            $message .= " $skipped plan dilewati karena sudah memiliki aktivitas produksi.";
        }

        return redirect()->route('ppc.planning.production_plan', ['date' => $date])
            ->with('success', $message);
    }

    public function cancelApproval(Request $request)
    {
        $itemIds = $request->input('item_ids', []);

        if (empty($itemIds)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada item yang dipilih.']);
        }

        $processedCount = 0;
        $failedCount = 0;
        $targets = [];

        DB::transaction(function () use ($itemIds, &$processedCount, &$failedCount, &$targets) {
            $items = RecoveryItem::whereIn('id', $itemIds)
                ->where('status', 'approved')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                $plan = ProductionPlan::where('recovery_id', $item->id)->first();

                if ($plan) {
                    // Strict cancelation check based on operational reality
                    $hasStarted = ($plan->ok > 0 || $plan->repair > 0 || $plan->reject > 0 || $plan->status === 'running');

                    if ($hasStarted) {
                        $failedCount++;

                        continue;
                    }

                    // Save target context to recalculate the timeline later
                    $key = $plan->plan_date.'||'.$plan->press_name;
                    $targets[$key] = [
                        'date' => $plan->plan_date,
                        'shift' => $plan->shift_name,
                        'press' => $plan->press_name,
                    ];

                    $plan->delete();
                }

                $item->update([
                    'status' => 'waiting_approval',
                    'updated_at' => now(),
                ]);

                // Safety net: reset any surviving ProductionPlan rows linked to this RecoveryItem
                \App\Models\ProductionPlan::where('recovery_id', $item->id)
                    ->where('source_type', 'recovery')
                    ->update(['source_type' => 'ppc', 'recovery_id' => null]);

                $processedCount++;
            }
        });

        // Regenerate sections using the target contexts
        if ($processedCount > 0) {
            try {
                $timelineGenerator = app(TimelineGenerationService::class);
                foreach ($targets as $target) {
                    $timelineGenerator->regenerateSection($target['date'], $target['shift'], $target['press']);
                }
            } catch (\Throwable $e) {
                Log::warning('Resimulation after cancel failed: '.$e->getMessage());
            }
        }

        if ($processedCount === 0) {
            return response()->json(['success' => false, 'message' => 'Semua item ditolak untuk cancel karena sudah diproduksi atau tidak ditemukan.']);
        }

        $msg = $processedCount.' item berhasil di-cancel.';
        if ($failedCount > 0) {
            $msg .= ' ('.$failedCount.' item ditolak karena sudah mulai diproduksi).';
        }

        return response()->json(['success' => true, 'message' => $msg]);
    }

    public function approveRecovery(int|string $id)
    {
        $schedule = \App\Models\RecoverySchedule::with('items')->findOrFail($id);

        if ($schedule->status !== 'waiting_approval') {
            return response()->json(['success' => false, 'message' => 'Status recovery sudah diproses.']);
        }

        $schedule->update([
            'status' => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Recovery approved.']);
    }

    public function rejectRecovery(int|string $id)
    {
        $schedule = \App\Models\RecoverySchedule::with('items')->findOrFail($id);

        if ($schedule->status !== 'waiting_approval') {
            return response()->json(['success' => false, 'message' => 'Status recovery sudah diproses.']);
        }

        $schedule->update([
            'status' => 'rejected',
            'rejected_by' => Auth::id(),
            'rejected_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Recovery rejected.']);
    }

    public function approveItems(Request $request)
    {
        $itemIds = $request->input('item_ids', []);
        $targetDate = $request->input('target_date');
        $targetShift = $request->input('target_shift');
        $targetPress = $request->input('target_press');

        if (empty($itemIds)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada item yang dipilih.']);
        }

        $processedCount = 0;
        $affectedSections = [];

        DB::transaction(function () use ($itemIds, $targetDate, $targetShift, $targetPress, &$processedCount, &$affectedSections) {
            // Fetch and lock items to prevent race conditions (Duplicate protection)
            $items = RecoveryItem::whereIn('id', $itemIds)
                ->where('status', 'waiting_approval')
                ->lockForUpdate()
                ->orderBy('source_date', 'asc')
                ->orderBy('source_shift', 'asc')
                ->orderBy('original_row_no', 'asc')
                ->get();

            if ($items->isEmpty()) {
                return;
            }

            $lineMap = LineMaster::pluck('id', 'line_name')->toArray();

            foreach ($items as $item) {
                // Tentukan Press/Line target: Selalu di Line yang sama dengan asalnya
                $effectivePress = $item->press_name ?: ($targetPress ?: 'PRESS A');

                // Tentukan Shift & Date target:
                // Jika request mengirim targetDate/targetShift spesifik (misal dari modal context), utamakan itu;
                // Jika tidak, gunakan logic shift berikutnya (Pagi -> Malam tgl sama, Malam -> Pagi H+1)
                $srcDate = $item->source_date ? $item->source_date->format('Y-m-d') : ($item->original_date ? Carbon::parse($item->original_date)->format('Y-m-d') : ($targetDate ?: now()->toDateString()));
                $srcShift = $item->source_shift ?: ($item->original_shift_name ?: ($targetShift ?: 'Shift Pagi'));

                if (! empty($targetDate) && ! empty($targetShift)) {
                    $itemTargetShift = $targetShift;
                    $itemTargetDate = $targetDate;
                } elseif (stripos($srcShift, 'malam') !== false) {
                    $itemTargetShift = 'Shift Pagi';
                    $itemTargetDate = Carbon::parse($srcDate)->addDay()->toDateString();
                } else {
                    $itemTargetShift = 'Shift Malam';
                    $itemTargetDate = $srcDate;
                }

                // Dapatkan line_master_id dari nama press
                $lineMasterId = null;
                foreach ($lineMap as $name => $id) {
                    if (strcasecmp($name, $effectivePress) === 0 || stripos($name, $effectivePress) !== false || stripos($effectivePress, $name) !== false) {
                        $lineMasterId = $id;
                        break;
                    }
                }
                if (! $lineMasterId) {
                    $existingPlan = ProductionPlan::whereDate('plan_date', $itemTargetDate)
                        ->where('press_name', $effectivePress)
                        ->first();
                    $lineMasterId = $existingPlan ? $existingPlan->line_master_id : 1;
                }

                $hari = Carbon::parse($itemTargetDate)->locale('id')->isoFormat('dddd');
                $recoveryQty = $item->recovery_qty > 0 ? (float) $item->recovery_qty : (float) ($item->plan_qty ?? 0);
                $processTime = (int) ceil(((float) ($item->ct_detik ?? 0) * $recoveryQty) / 60.0);

                ProductionPlan::create([
                    'plan_date' => $itemTargetDate,
                    'shift_name' => $itemTargetShift,
                    'press_name' => $effectivePress,
                    'line_master_id' => $lineMasterId,
                    'hari' => $hari,
                    'row_type' => 'job',
                    'row_no' => 0,
                    'job_no' => $item->job_no,
                    'job_master' => $item->job_master,
                    'plan' => $recoveryQty,
                    'original_plan' => $item->plan_qty,
                    'remaining_plan' => $recoveryQty,
                    'ct_detik' => $item->ct_detik,
                    'dct' => $item->dct,
                    'total_mesin' => (int) ($item->total_mesin ?? 1),
                    'process_time' => $processTime,
                    'recovery_id' => $item->id,
                    'source_type' => 'recovery',
                    'status' => 'pending',
                ]);

                $item->update([
                    'status' => 'scheduled',
                    'updated_at' => now(),
                ]);

                $processedCount++;

                $secKey = "{$itemTargetDate}||{$itemTargetShift}||{$effectivePress}";
                $affectedSections[$secKey] = [
                    'date' => $itemTargetDate,
                    'shift' => $itemTargetShift,
                    'press' => $effectivePress,
                ];
            }
        });

        if ($processedCount === 0) {
            return response()->json(['success' => false, 'message' => 'Item tidak ditemukan atau sudah diproses oleh user lain.']);
        }

        // Regenerate sections yang terdampak agar urutan jam (start/finish) terhitung otomatis
        try {
            $timelineGenerator = app(TimelineGenerationService::class);
            foreach ($affectedSections as $sec) {
                $timelineGenerator->regenerateSection($sec['date'], $sec['shift'], $sec['press']);
            }
        } catch (\Throwable $e) {
            Log::warning('Resimulation after approve failed: '.$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => $processedCount.' item berhasil di-approve ke next shift di line yang sama.',
        ]);
    }

    private function findPython(): ?string
    {
        $candidates = [
            'C:\\Users\\StevC\\AppData\\Local\\Programs\\Python\\Python310\\python.exe',
            'python', 'python3', 'py', 'C:\\Python312\\python.exe', 'C:\\Python311\\python.exe',
        ];
        foreach ($candidates as $cmd) {
            $process = @proc_open([$cmd, '--version'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($process)) {
                $out = stream_get_contents($pipes[1]);
                proc_close($process);
                if (str_contains($out, 'Python 3')) {
                    return $cmd;
                }
            }
        }

        return null;
    }

    private function runPythonScript(string $python, string $script, string $file, string $orig)
    {
        $cmd = [$python, $script, $file, $orig];
        $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return null;
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($process);

        return $out ?: $err;
    }

    private function safeVal(mixed $val, mixed $default = null)
    {
        if (is_null($val) || $val === '') {
            return $default;
        }

        return $val;
    }

    private function parseIndoDate(?string $dateStr)
    {
        if (! $dateStr) {
            return now();
        }

        $dateStr = strtoupper($dateStr);
        $months = [
            'JANUARI' => '01', 'FEBRUARI' => '02', 'MARET' => '03', 'APRIL' => '04',
            'MEI' => '05', 'MAY' => '05', 'JUNI' => '06', 'JULI' => '07', 'AGUSTUS' => '08',
            'SEPTEMBER' => '09', 'OKTOBER' => '10', 'NOVEMBER' => '11', 'DESEMBER' => '12',
            'JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04', 'JUN' => '06',
            'JUL' => '07', 'AGU' => '08', 'SEP' => '09', 'OKT' => '10', 'NOV' => '11', 'DES' => '12',
        ];

        foreach ($months as $name => $num) {
            if (str_contains($dateStr, $name)) {
                $dateStr = str_replace($name, $num, $dateStr);
                break;
            }
        }

        try {
            // Match DD MM YYYY or DD-MM-YYYY or DD/MM/YYYY
            if (preg_match('/(\d{1,2})[\s\-\/](\d{1,2})[\s\-\/](\d{4})/', $dateStr, $m)) {
                return Carbon::createFromDate($m[3], $m[2], $m[1]);
            }

            $clean = preg_replace('/[^0-9\- ]/', '', $dateStr);
            $clean = trim(preg_replace('/\s+/', '-', $clean));

            return Carbon::parse($clean);
        } catch (\Exception $e) {
            return now();
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'line_master_id' => 'required|exists:line_masters,id',
            'target_qty' => 'required|integer|min:1',
            'plan_date' => 'required|date',
            'status' => 'required|in:pending,approved,completed',
            'notes' => 'nullable|string',
        ]);

        $plan = ProductionPlan::create($data);
        $this->syncToJobMaster($plan);

        return response()->json([
            'success' => true,
            'message' => 'Plan berhasil ditambahkan',
        ]);
    }

    public function show(int|string $id)
    {
        $plan = ProductionPlan::findOrFail($id);

        return response()->json([
            'success' => true,
            'plan' => $plan,
        ]);
    }

    public function update(Request $request, int|string $id)
    {
        $plan = ProductionPlan::findOrFail($id);

        $data = $request->validate([
            'line_master_id' => 'required|exists:line_masters,id',
            'target_qty' => 'required|integer|min:1',
            'plan_date' => 'required|date',
            'status' => 'required|in:pending,approved,completed',
            'notes' => 'nullable|string',
        ]);

        $plan->update($data);
        $this->syncToJobMaster($plan);

        return response()->json([
            'success' => true,
            'message' => 'Plan berhasil diupdate',
        ]);
    }

    public function destroy(int|string $id)
    {
        $plan = ProductionPlan::findOrFail($id);
        $mergeService = app(\App\Services\PpcScheduleMergeService::class);

        if ($mergeService->planHasProductionActivity($plan)) {
            return response()->json([
                'success' => false,
                'message' => 'Plan tidak bisa dihapus karena sudah memiliki aktivitas produksi. Hapus hanya jadwal yang belum berjalan.',
            ], 422);
        }

        $date = $plan->plan_date ? Carbon::parse($plan->plan_date)->toDateString() : null;
        $shift = $plan->shift_name;
        $press = $plan->press_name;

        // Hapus linked unstarted JobMaster agar tidak tertinggal di antrean operasional
        $linkedJob = $mergeService->findLinkedJobMaster((int) $plan->id);
        if ($linkedJob && ! $mergeService->jobHasActivity($linkedJob)) {
            $linkedJob->delete();
        }

        // Hapus RecoveryItem terkait jika ada dan belum diproses
        \App\Models\RecoveryItem::where('production_plan_id', $plan->id)
            ->whereIn('status', ['waiting_approval', 'pending'])
            ->delete();

        $plan->delete();

        // Regenerasi timeline section agar jam start_time dan finish_time item berikutnya menyesuaikan
        if ($date && $shift && $press) {
            try {
                app(\App\Services\TimelineGenerationService::class)->regenerateSection($date, $shift, $press);
            } catch (\Throwable $e) {
                Log::warning('Timeline regeneration after plan destroy failed: '.$e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Plan berhasil dihapus',
        ]);
    }

    public function updateInline(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:production_plans,id',
            'field' => 'required|string',
            'value' => 'required',
        ]);

        $plan = ProductionPlan::findOrFail($request->id);
        $field = $request->field;

        if ($field === 'ct_detik' && ! $request->boolean('manual_override')) {
            return response()->json([
                'success' => false,
                'message' => 'CT hanya bisa diubah lewat mode manual override.',
            ], 422);
        }

        // Simpan field yang diinput user
        $plan->$field = $request->value;
        $plan->save();

        // AUTO-RECALCULATE: Jika field yang diubah mempengaruhi metrics turunan,
        // hitung ulang process_time, tpt, dan gsph_item secara otomatis.
        $metricsFields = ['ct_detik', 'plan', 'reg_active', 'dct', 'mct'];
        if (in_array($field, $metricsFields)) {
            $plan->refresh(); // Ambil data terbaru dari DB setelah save di atas
            $planQty = (int) ($plan->plan ?? 0);
            $ct = (float) ($plan->ct_detik ?? 0);

            $plan->process_time = ProductionMetricsService::calculateProcessTime($ct, $planQty);
            $plan->tpt = ProductionMetricsService::planTptMinutes($plan);
            $plan->gsph_item = ProductionMetricsService::gsph($planQty, $plan->tpt);
            $plan->save();

            // Regenerate timeline agar start_time / finish_time ikut terupdate
            try {
                $timelineGenerator = app(TimelineGenerationService::class);
                $timelineGenerator->regenerateForPlan($plan);
            } catch (\Throwable $e) {
                Log::warning('Timeline regeneration skipped after updateInline: '.$e->getMessage());
            }
        }

        ProductionPlanUpdated::dispatch($plan->fresh(), $field);

        // Sync to job master if it's already approved
        if ($plan->status === 'approved') {
            $this->syncToJobMaster($plan->fresh());
        }

        $plan = $plan->fresh();

        return response()->json([
            'success' => true,
            'message' => 'Data berhasil diperbarui',
            'plan' => $plan,
            'process_time' => $plan->process_time,
            'tpt' => $plan->tpt,
            'gsph' => $plan->gsph_item,
            'start_time' => $plan->start_time,
            'finish_time' => $plan->finish_time,
        ]);
    }

    public function reorder(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:production_plans,id',
        ]);

        $ids = $request->ids;

        // AUDIT 1: Pastikan array $ids dari Javascript benar-benar masuk
        Log::info('[REORDER IDS]', [
            'ids' => $ids,
        ]);

        DB::transaction(function () use ($ids) {
            foreach ($ids as $index => $id) {
                ProductionPlan::where('id', $id)->update(['row_no' => $index + 1]);
            }

            $recoveryPlans = ProductionPlan::whereIn('id', $ids)
                ->whereNotNull('recovery_id')
                ->select('id', 'recovery_id')
                ->get()
                ->keyBy('id');

            $recoveryOrder = 0;
            $recoveryIds = [];
            foreach ($ids as $id) {
                if (isset($recoveryPlans[$id])) {
                    $recoveryIds[] = $recoveryPlans[$id]->recovery_id;
                    RecoveryItem::where('id', $recoveryPlans[$id]->recovery_id)
                        ->update(['sort_order' => ++$recoveryOrder]);
                }
            }

            Log::info('[REORDER] RecoveryItem sort_order updated', [
                'count' => count($recoveryIds),
                'orders' => RecoveryItem::whereIn('id', $recoveryIds)
                    ->pluck('sort_order', 'id')
                    ->toArray(),
            ]);
        });

        $firstPlan = ProductionPlan::find($ids[0] ?? null);

        if ($firstPlan) {
            // AUDIT 2: Buktikan database row_no benar-benar berubah sebelum masuk ke Timeline
            $rows = ProductionPlan::whereDate('plan_date', $firstPlan->plan_date)
                ->where('shift_name', $firstPlan->shift_name)
                ->where('press_name', $firstPlan->press_name)
                ->orderBy('row_no')
                ->pluck('id', 'row_no');

            Log::info('[REORDER AFTER UPDATE]', $rows->toArray());

            try {
                $timelineGenerator = app(TimelineGenerationService::class);
                $timelineGenerator->regenerateForPlan($firstPlan);

                $dispatchPlan = ProductionPlan::whereDate('plan_date', $firstPlan->plan_date)
                    ->where('shift_name', $firstPlan->shift_name)
                    ->where('press_name', $firstPlan->press_name)
                    ->where('row_type', 'job')
                    ->orderBy('id')
                    ->first();
                if ($dispatchPlan) {
                    ProductionPlanUpdated::dispatch($dispatchPlan, 'row_no');
                }
            } catch (\Throwable $e) {
                Log::warning('Timeline regeneration after reorder: '.$e->getMessage());
            }
        }

        return response()->json(['success' => true]);
    }

    public function recalculate(int|string $id)
    {
        $plan = ProductionPlan::findOrFail($id);

        // Recalculate derived fields
        $planQty = (int) ($plan->plan ?? 0);
        $ct = (float) ($plan->ct_detik ?? 0);

        $plan->process_time = ProductionMetricsService::calculateProcessTime($ct, $planQty);
        $plan->tpt = ProductionMetricsService::planTptMinutes($plan);
        $plan->gsph_item = ProductionMetricsService::gsph($planQty, $plan->tpt);
        $plan->save();

        // Trigger timeline generation
        $timelineGenerator = app(TimelineGenerationService::class);
        $timelineGenerator->regenerateForPlan($plan);

        $plan = $plan->fresh();

        return response()->json([
            'success' => true,
            'process_time' => $plan->process_time,
            'tpt' => $plan->tpt,
            'gsph' => $plan->gsph_item,
            'start_time' => $plan->start_time,
            'finish_time' => $plan->finish_time,
        ]);
    }

    public function addJob(Request $request)
    {
        $request->validate([
            'plan_date' => 'required|date',
            'shift_name' => 'required|string|max:50',
            'press_name' => 'required|string|max:50',
            'job_no' => 'required|string|max:100',
            'plan' => 'nullable|numeric|min:0',
            'ct_detik' => 'nullable|numeric|min:0',
            'dct' => 'nullable|numeric|min:0',
            'reg_active' => 'nullable|numeric|min:0',
            'keterangan' => 'nullable|string|max:255',
            'machines' => 'nullable|array',
            'machines.*' => 'integer|in:1,2,3,4',
        ]);

        $date = $request->plan_date;
        $shift = $request->shift_name;
        $press = $request->press_name;
        $jobNo = trim($request->job_no);

        // Lookup master data stamping for auto-fill
        $master = MasterStamping::where('job_no', $jobNo)->first();

        $jobMaster = $master ? $master->job_master : $jobNo;
        $typePlt = $master ? $master->type_pallet : null;
        $qtyPlt = $master ? (float) $master->qty_pallet : 0;
        $ctDetik = $request->ct_detik !== null ? (float) $request->ct_detik : ($master ? (float) $master->ct_detik : 0);
        $dct = $request->dct !== null ? (float) $request->dct : ($master ? (float) $master->dct : 0);
        $regActive = $request->reg_active !== null ? (float) $request->reg_active : ($master ? (float) $master->reg_active : 0);

        $selectedMachines = $request->input('machines', []);
        if (empty($selectedMachines)) {
            $selectedMachines = [1, 2, 3, 4];
        }
        $totalMesin = count($selectedMachines);
        $keterangan = $request->keterangan ? trim($request->keterangan) : ($master ? $master->remarks : '');

        // Fuzzy match line_master_id from press_name
        $lineId = null;
        $lineMap = LineMaster::where('status', 'active')->pluck('id', 'line_name')->toArray();
        $pressKey = strtoupper(str_replace([' ', '-', 'LINE'], '', $press));
        foreach ($lineMap as $name => $id) {
            $cleanName = strtoupper(str_replace([' ', '-', 'LINE'], '', $name));
            if ($cleanName === $pressKey || str_contains($pressKey, $cleanName) || str_contains($cleanName, $pressKey)) {
                $lineId = $id;
                break;
            }
        }
        if (! $lineId) {
            $lineId = reset($lineMap) ?: 1;
        }

        // Determine next row_no for this section
        $maxRowNo = ProductionPlan::whereDate('plan_date', $date)
            ->where('shift_name', $shift)
            ->where('press_name', $press)
            ->whereIn('row_type', ['job', 'break'])
            ->max('row_no') ?? 0;
        $newRowNo = $maxRowNo + 1;

        // Calculate process time (simple formula)
        $planQty = $request->plan !== null ? (int) $request->plan : 0;
        $processTime = ProductionMetricsService::calculateProcessTime($ctDetik, $planQty);

        // Map machines to p1-p4 booleans
        $p1 = in_array(1, $selectedMachines);
        $p2 = in_array(2, $selectedMachines);
        $p3 = in_array(3, $selectedMachines);
        $p4 = in_array(4, $selectedMachines);

        // Determine last finish_time for start_time
        $lastJob = ProductionPlan::whereDate('plan_date', $date)
            ->where('shift_name', $shift)
            ->where('press_name', $press)
            ->where('row_type', 'job')
            ->orderBy('row_no', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($lastJob && $lastJob->finish_time) {
            $startTime = $lastJob->finish_time;
        } else {
            $startTime = str_contains(strtoupper($shift), 'MALAM') ? '21:00' : '07:30';
        }

        $plan = ProductionPlan::create([
            'line_master_id' => $lineId,
            'plan_date' => $date,
            'shift_name' => $shift,
            'press_name' => $press,
            'row_no' => $newRowNo,
            'row_type' => 'job',
            'job_master' => $jobMaster,
            'type_plt' => $typePlt,
            'qty_plt' => $qtyPlt,
            'total_plt' => $qtyPlt > 0 && $planQty > 0 ? ceil($planQty / $qtyPlt) : 0,
            'job_no' => $jobNo,
            'plan' => $planQty,
            'total_mesin' => $totalMesin,
            'p1' => $p1,
            'p2' => $p2,
            'p3' => $p3,
            'p4' => $p4,
            'ct_detik' => $ctDetik,
            'process_time' => $processTime,
            'reg_active' => $regActive,
            'dct' => $dct,
            'start_time' => $startTime,
            'keterangan' => $keterangan,
            'status' => 'pending',
        ]);

        // Recalculate derived metrics using the now-persisted model
        $plan->process_time = ProductionMetricsService::calculateProcessTime($plan->ct_detik, $plan->plan);
        $plan->tpt = ProductionMetricsService::planTptMinutes($plan);
        $plan->gsph_item = ProductionMetricsService::gsph((int) $plan->plan, $plan->tpt);
        $plan->a1 = $plan->p1 ? $plan->tpt : 0;
        $plan->a2 = $plan->p2 ? $plan->tpt : 0;
        $plan->a3 = $plan->p3 ? $plan->tpt : 0;
        $plan->a4 = $plan->p4 ? $plan->tpt : 0;
        $plan->save();

        // Regenerate timeline agar seluruh baris di section (termasuk baris setelahnya) terkalkulasi & cascade secara berurutan
        try {
            $timelineGenerator = app(TimelineGenerationService::class);
            $timelineGenerator->regenerateForPlan($plan);
        } catch (\Throwable $e) {
            Log::warning('Timeline regeneration after addJob: '.$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Job berhasil ditambahkan',
            'plan' => $plan->fresh(),
        ]);
    }

    private function syncToJobMaster(ProductionPlan $plan)
    {
        // Hanya sinkronkan jika status adalah 'approved'
        if ($plan->status !== 'approved') {
            return;
        }

        // ONE SCHEDULE = ONE JOB IDENTITY:
        // Always resolve the root schedule plan and use canonicalJobNumber() ("{job_no}-{root_id}")
        // so separate schedules with the same job_no never collide, and child slices update the root JobMaster.
        $rootPlan = $plan->resolveRootPlan();
        $jobNumber = $rootPlan->canonicalJobNumber();

        // Map data plan ke JobMaster
        JobMaster::updateOrCreate(
            ['job_number' => $jobNumber],
            [
                'job_name' => $rootPlan->job_master ?? ('Plan: '.($rootPlan->press_name ?? 'Line')),
                'line' => $rootPlan->press_name ?? ($rootPlan->line ? $rootPlan->line->line_name : null),
                'capacity' => $rootPlan->qty_plt ?? 0,
                'status' => 'active',
                'sequence_no' => $rootPlan->row_no ?? 1,
                'plan_start' => $rootPlan->start_time,
                'plan_end' => $rootPlan->effectiveFinishTime(),
                'target_qty' => $rootPlan->effectiveTargetQty(),
            ]
        );
    }

    /**
     * Move one or more recovery items to a different shift, date, or press.
     * §4 SRS: Recovery harus dapat dipindahkan ke Shift/Hari lain.
     */
    public function movePlanItem(Request $request)
    {
        $request->validate([
            'plan_ids' => 'required|array|min:1',
            'plan_ids.*' => 'exists:production_plans,id',
            'target_date' => 'required|date',
            'target_shift' => 'required|string|max:50',
            'target_press' => 'required|string|max:50',
        ]);

        $plans = ProductionPlan::whereIn('id', $request->plan_ids)->get();

        // Only allow moving recovery items
        foreach ($plans as $plan) {
            if ($plan->source_type !== 'recovery') {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya item Recovery yang dapat dipindahkan ke shift/hari lain.',
                ], 422);
            }
        }

        // Track source sections for regeneration (deduplicate)
        $sourceSections = [];
        foreach ($plans as $plan) {
            $key = $plan->plan_date->format('Y-m-d').'||'.$plan->shift_name.'||'.$plan->press_name;
            $sourceSections[$key] = [
                'date' => $plan->plan_date->format('Y-m-d'),
                'shift' => $plan->shift_name,
                'press' => $plan->press_name,
            ];
        }

        $targetDate = $request->target_date;
        $targetShift = $request->target_shift;
        $targetPress = $request->target_press;

        $hari = Carbon::parse($targetDate)->locale('id')->isoFormat('dddd');

        // Get line_master_id for the target press
        $lineMap = LineMaster::pluck('id', 'line_name')->toArray();
        $lineId = null;
        $pressKey = strtoupper(str_replace([' ', '-', 'LINE'], '', $targetPress));
        foreach ($lineMap as $name => $id) {
            $cleanName = strtoupper(str_replace([' ', '-', 'LINE'], '', $name));
            if ($cleanName === $pressKey || str_contains($pressKey, $cleanName) || str_contains($cleanName, $pressKey)) {
                $lineId = $id;
                break;
            }
        }

        DB::transaction(function () use ($plans, $targetDate, $targetShift, $targetPress, $hari, $lineId) {
            foreach ($plans as $plan) {
                $plan->update([
                    'plan_date' => $targetDate,
                    'shift_name' => $targetShift,
                    'press_name' => $targetPress,
                    'line_master_id' => $lineId ?? $plan->line_master_id,
                    'hari' => $hari,
                    'row_no' => 0,
                    'start_time' => null,
                    'finish_time' => null,
                ]);

                // Disassociate any recovery item so it stays in the queue
                if ($plan->recovery_id) {
                    \App\Models\RecoveryItem::where('id', $plan->recovery_id)
                        ->where('production_plan_id', $plan->id)
                        ->update(['production_plan_id' => null]);
                }
            }
        });

        // Regenerate all source sections and target section
        $timelineGenerator = app(TimelineGenerationService::class);
        foreach ($sourceSections as $section) {
            try {
                $timelineGenerator->regenerateSection($section['date'], $section['shift'], $section['press']);
            } catch (\Throwable $e) {
                Log::warning('Resimulation after move (source): '.$e->getMessage());
            }
        }
        try {
            $timelineGenerator->regenerateSection($targetDate, $targetShift, $targetPress);
        } catch (\Throwable $e) {
            Log::warning('Resimulation after move (target): '.$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => count($plans).' item berhasil dipindahkan.',
        ]);
    }

    public function forceOverflow(Request $request)
    {
        $planIds = $request->input('plan_ids', []);
        $action = $request->input('action'); // 'force_timeline' | 'to_recovery'

        if (empty($planIds)) {
            return response()->json(['success' => false, 'message' => 'Tidak ada item dipilih.']);
        }

        $plans = ProductionPlan::whereIn('id', $planIds)->get();

        if ($action === 'force_timeline') {
            // Tetap di timeline: hapus flag cutoff, timing diatur ulang
            foreach ($plans as $plan) {
                $plan->update([
                    'start_time' => null,
                    'finish_time' => null,
                ]);
            }
            // Trigger regenerate agar item di-schedule ulang
            $first = $plans->first();
            if ($first) {
                $timelineGenerator = app(TimelineGenerationService::class);
                $timelineGenerator->regenerateSection(
                    $first->plan_date,
                    $first->shift_name,
                    $first->press_name
                );
            }

            return response()->json([
                'success' => true,
                'message' => count($plans).' item tetap di timeline.',
            ]);
        }

        if ($action === 'to_recovery') {
            // Pindah ke recovery queue: ubah source_type
            foreach ($plans as $plan) {
                $plan->update([
                    'source_type' => 'recovery',
                    'start_time' => null,
                    'finish_time' => null,
                    'row_no' => null,
                ]);
            }
            $first = $plans->first();
            if ($first) {
                $timelineGenerator = app(TimelineGenerationService::class);
                $timelineGenerator->regenerateSection(
                    $first->plan_date,
                    $first->shift_name,
                    $first->press_name
                );
            }

            return response()->json([
                'success' => true,
                'message' => count($plans).' item dipindah ke recovery queue.',
            ]);
        }

        return response()->json(['success' => false, 'message' => 'Action tidak dikenali.']);
    }

    /**
     * Hapus item cut off yang dipilih oleh PPC.
     * Item yang sudah memiliki aktivitas produksi atau relasi terlindungi akan ditolak.
     */
    public function destroyCutOff(Request $request)
    {
        $planIds = $request->input('plan_ids', []);

        if (empty($planIds) || ! is_array($planIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada item cut off yang dipilih.',
            ], 422);
        }

        $plans = ProductionPlan::whereIn('id', $planIds)->get();

        if ($plans->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Item yang dipilih tidak ditemukan.',
            ], 404);
        }

        $mergeService = app(\App\Services\PpcScheduleMergeService::class);
        $duplicateService = app(\App\Services\ProductionPlanDuplicateService::class);
        $timelineGenerator = app(TimelineGenerationService::class);

        $blocked = [];
        $deletablePlans = [];

        foreach ($plans as $plan) {
            $reason = null;

            // 1. Cek aktivitas produksi langsung atau aktual
            if ($mergeService->planHasProductionActivity($plan)) {
                $reason = 'Item sudah memiliki aktivitas atau progres aktual produksi.';
            } else {
                // 2. Cek relasi operasional melalui referenceBlockers duplicateService
                $detail = $duplicateService->detail((int) $plan->id);
                if ($detail && ! empty($detail['analysis']['blockers'])) {
                    // Filter blocker agar tidak melarang hanya karena source_type recovery jika belum ada aktivitas
                    $customBlockers = array_filter($detail['analysis']['blockers'], function ($b) {
                        return ! str_contains($b, 'bukan pending');
                    });
                    if (! empty($customBlockers)) {
                        $reason = implode(' ', $customBlockers);
                    }
                }
            }

            if ($reason !== null) {
                $blocked[] = [
                    'id' => $plan->id,
                    'job_no' => $plan->job_no ?: '—',
                    'job_master' => $plan->job_master ?: '—',
                    'reason' => $reason,
                ];
            } else {
                $deletablePlans[] = $plan;
            }
        }

        // Jika ada item yang diblokir, batalkan dan jelaskan kepada user
        if (! empty($blocked)) {
            $blockedDescriptions = array_map(function ($b) {
                return "Job {$b['job_no']} ({$b['job_master']}): {$b['reason']}";
            }, $blocked);

            return response()->json([
                'success' => false,
                'message' => 'Beberapa item tidak dapat dihapus karena memiliki aktivitas produksi atau relasi aktif: '.implode('; ', $blockedDescriptions),
                'blocked' => $blocked,
            ], 422);
        }

        $sectionsToRegenerate = [];
        $deletedIds = [];

        DB::transaction(function () use ($deletablePlans, &$deletedIds, &$sectionsToRegenerate) {
            foreach ($deletablePlans as $plan) {
                $planId = $plan->id;
                $deletedIds[] = $planId;

                // Catat section yang terdampak untuk regenerasi timeline
                $secKey = $plan->plan_date.'|'.$plan->shift_name.'|'.$plan->press_name;
                $sectionsToRegenerate[$secKey] = [
                    'date' => $plan->plan_date ? Carbon::parse($plan->plan_date)->toDateString() : null,
                    'shift' => $plan->shift_name,
                    'press' => $plan->press_name,
                ];

                // Hapus RecoveryItem terkait jika belum diproses
                RecoveryItem::where('production_plan_id', $planId)
                    ->whereIn('status', ['waiting_approval', 'pending'])
                    ->delete();

                // Hapus JobMaster jika linked dan belum ada aktivitas
                $mergeService = app(\App\Services\PpcScheduleMergeService::class);
                $linkedJob = $mergeService->findLinkedJobMaster($planId);
                if ($linkedJob && ! $mergeService->jobHasActivity($linkedJob)) {
                    $linkedJob->delete();
                }

                $plan->delete();
            }
        });

        // Regenerasi timeline section yang terpengaruh
        foreach ($sectionsToRegenerate as $sec) {
            if ($sec['date'] && $sec['shift'] && $sec['press']) {
                try {
                    $timelineGenerator->regenerateSection($sec['date'], $sec['shift'], $sec['press']);
                } catch (\Throwable $e) {
                    Log::warning('Cut-off delete timeline regeneration failed: '.$e->getMessage());
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => count($deletedIds).' item cut off berhasil dihapus.',
            'deleted_ids' => $deletedIds,
        ]);
    }
}
