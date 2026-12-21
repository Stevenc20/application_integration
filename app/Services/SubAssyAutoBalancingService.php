<?php

namespace App\Services;

use App\Models\SubAssyEmployee;
use App\Models\SubAssyItem;
use App\Models\SubAssyOperation;
use App\Models\SubAssyPlan;
use App\Models\SubAssySchedule;
use App\Models\SubAssyShiftSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SubAssyAutoBalancingService
{
    /**
     * Generate schedule otomatis dari Qty PPC (sub_assy_plans) untuk tanggal & shift tertentu.
     *
     * @param  string       $tanggal  Format Y-m-d
     * @param  int          $shift    1 atau 2
     * @param  array        $groups   Contoh: ['A'], ['A', 'B']
     * @param  string|null  $lineRaw  Null untuk semua line, atau '1', '1-CO', '2'..'14'
     * @return array{created: int, unmatched_items: array<int, string>, lines_processed: array<int, string>}
     */
    public function generateFromPpc(string $tanggal, int $shift, array $groups = ['A'], ?string $lineRaw = null): array
    {
        $qtyProdCol = $shift === 2 ? 'shift_2_qty_prod' : 'shift_1_qty_prod';
        $qtyPpcCol = $shift === 2 ? 'shift_2_qty' : 'shift_1_qty';

        // 1. Ambil rencana Qty dari Excel Q (prioritaskan QTY PROD, fallback ke QTY PPC jika QTY PROD 0)
        $plans = SubAssyPlan::whereDate('plan_date', $tanggal)
            ->where(function ($q) use ($qtyProdCol, $qtyPpcCol) {
                $q->where($qtyProdCol, '>', 0)->orWhere($qtyPpcCol, '>', 0);
            })
            ->get();

        // 2. Load master items & index by normalized name + line
        $allItems = SubAssyItem::all();
        $itemByLineName = [];
        $itemByName = [];
        foreach ($allItems as $it) {
            $normName = strtoupper(trim($it->nama_item));
            $normLine = $this->normalizeLineKey($it->line_raw, $it->line_number);
            if ($normLine !== '') {
                $itemByLineName[$normLine . '|' . $normName] = $it;
            }
            $itemByName[$normName][] = $it;
        }

        // Map item_id => ['qty' => int, 'source' => 'ppc'|'match'|'wip']
        $itemQtyMap = [];
        $unmatched = [];

        foreach ($plans as $plan) {
            $qtyProd = (int) ($plan->{$qtyProdCol} ?? 0);
            $planQty = $qtyProd > 0 ? $qtyProd : (int) ($plan->{$qtyPpcCol} ?? 0);
            if ($planQty <= 0) {
                continue;
            }

            $planName = strtoupper(trim((string) $plan->job_no_delivery));
            $planLine = $this->normalizeLineKey($plan->line_raw, $plan->line_number);

            $matchedItem = $itemByLineName[$planLine . '|' . $planName] ?? null;
            if (!$matchedItem && isset($itemByName[$planName])) {
                $matchedItem = $itemByName[$planName][0];
            }

            if ($matchedItem) {
                $id = $matchedItem->id;
                $itemQtyMap[$id] = [
                    'qty' => ($itemQtyMap[$id]['qty'] ?? 0) + $planQty,
                    'source' => 'ppc',
                ];
            } else {
                if ($lineRaw === null || $planLine === '' || $planLine === $lineRaw) {
                    $unmatched[] = $plan->job_no_delivery . ($planLine ? " (L{$planLine})" : '');
                }
            }
        }

        // 3. Terapkan aturan otomatis MATCH & WIP dari tabel sub_assy_operations
        $allOps = SubAssyOperation::with(['item', 'machine'])
            ->orderBy('urutan_op', 'asc')
            ->get();

        // 3a. Pairing MATCH: samakan qty ke pasangan yang memiliki kode pairing_match sama
        $matchGroups = $allOps->filter(fn ($op) => !empty($op->pairing_match) && $op->sub_assy_item_id)
            ->groupBy('pairing_match');
        foreach ($matchGroups as $ops) {
            $maxQty = 0;
            foreach ($ops as $op) {
                $q = $itemQtyMap[$op->sub_assy_item_id]['qty'] ?? 0;
                if ($q > $maxQty) {
                    $maxQty = $q;
                }
            }
            if ($maxQty > 0) {
                foreach ($ops as $op) {
                    if (!isset($itemQtyMap[$op->sub_assy_item_id])) {
                        $itemQtyMap[$op->sub_assy_item_id] = ['qty' => $maxQty, 'source' => 'match'];
                    }
                }
            }
        }

        // 3b. Auto-Match WIP / item berkurung global untuk seluruh Line (1-14) terlebih dahulu:
        // Bangun peta Qty langsung dari SEMUA baris Excel PPC ($plans) agar tidak ada item sumber yang terlewat
        $ppcQtyByBaseName = [];
        foreach ($plans as $plan) {
            $qProd = (int) ($plan->{$qtyProdCol} ?? 0);
            $qVal = $qProd > 0 ? $qProd : (int) ($plan->{$qtyPpcCol} ?? 0);
            if ($qVal > 0) {
                $base = strtoupper(trim((string) $plan->job_no_delivery));
                $ppcQtyByBaseName[$base] = ($ppcQtyByBaseName[$base] ?? 0) + $qVal;
            }
        }
        foreach ($allItems as $it) {
            if (isset($itemQtyMap[$it->id]) && $itemQtyMap[$it->id]['qty'] > 0) {
                $base = strtoupper(trim($it->nama_item));
                if (!isset($ppcQtyByBaseName[$base])) {
                    $ppcQtyByBaseName[$base] = $itemQtyMap[$it->id]['qty'];
                }
            }
        }
        foreach ($allItems as $it) {
            $existingEntry = $itemQtyMap[$it->id] ?? null;
            if ($existingEntry && $existingEntry['qty'] > 0 && ($existingEntry['source'] ?? '') === 'ppc') {
                continue;
            }
            $currentQty = (int) ($existingEntry['qty'] ?? 0);
            $upper = strtoupper(trim($it->nama_item));

            if (str_contains($upper, 'WIP') && $currentQty <= 0) {
                $stripped = trim(preg_replace('/\bWIP\b/', '', $upper));
                $stripped = trim(preg_replace('/\s+/', ' ', $stripped));
                if (isset($ppcQtyByBaseName[$stripped]) && $ppcQtyByBaseName[$stripped] > 0) {
                    $itemQtyMap[$it->id] = ['qty' => $ppcQtyByBaseName[$stripped], 'source' => 'wip'];
                    continue;
                }
            }

            if (preg_match('/\(([^)]+)\)/', $upper, $pm)) {
                $inner = trim(preg_replace('/\bWIP\b/', '', $pm[1]));
                $inner = trim(preg_replace('/\s+/', ' ', $inner));
                if (isset($ppcQtyByBaseName[$inner]) && $ppcQtyByBaseName[$inner] > $currentQty) {
                    $itemQtyMap[$it->id] = ['qty' => $ppcQtyByBaseName[$inner], 'source' => 'wip'];
                    continue;
                }
                if (str_contains($inner, '/')) {
                    $parts = array_map('trim', explode('/', $inner));
                    $first = $parts[0] ?? '';
                    $sumQty = 0;
                    if ($first !== '' && isset($ppcQtyByBaseName[$first])) {
                        $sumQty += $ppcQtyByBaseName[$first];
                    }
                    for ($p = 1; $p < count($parts); $p++) {
                        $suffix = $parts[$p];
                        if ($suffix === '') continue;
                        $candidate = strlen($suffix) < strlen($first)
                            ? substr($first, 0, strlen($first) - strlen($suffix)) . $suffix
                            : $suffix;
                        if (isset($ppcQtyByBaseName[$candidate])) {
                            $sumQty += $ppcQtyByBaseName[$candidate];
                        }
                    }
                    if ($sumQty > $currentQty) {
                        $itemQtyMap[$it->id] = ['qty' => $sumQty, 'source' => 'wip'];
                    }
                }
            }
        }

        // 3c. Pairing WIP eksplisit dari Master Operasi (pairing_wip):
        // Menjumlahkan semua item sumber dalam grup pairing_wip yang sama (termasuk sumber yang juga WIP seperti SC-0757 WIP + SC-0758 -> AAS-055)
        $wipGroups = $allOps->filter(fn ($op) => !empty($op->pairing_wip) && $op->sub_assy_item_id && $op->item)
            ->groupBy('pairing_wip');
        foreach ($wipGroups as $ops) {
            $groupItems = [];
            foreach ($ops as $op) {
                $groupItems[$op->sub_assy_item_id] = $op->item;
            }
            if (count($groupItems) < 2) {
                continue;
            }
            // Hitung total dari semua item sumber (yang bukan penerima terakhir / yang sudah punya qty dari PPC atau single-item WIP)
            foreach ($groupItems as $targetId => $targetItem) {
                if (!$targetItem->is_wip) {
                    continue;
                }
                $sumOthers = 0;
                foreach ($groupItems as $otherId => $otherItem) {
                    if ($otherId === $targetId) {
                        continue;
                    }
                    $sumOthers += (int) ($itemQtyMap[$otherId]['qty'] ?? 0);
                }
                $currentTargetQty = (int) ($itemQtyMap[$targetId]['qty'] ?? 0);
                if ($sumOthers > $currentTargetQty) {
                    $itemQtyMap[$targetId] = ['qty' => $sumOthers, 'source' => 'wip'];
                }
            }
        }

        // 4. Ambil batas jam shift & istirahat dinamis dari sub_assy_shift_settings
        $dateCarbon = Carbon::parse($tanggal);
        $dayOfWeek = (int) $dateCarbon->dayOfWeekIso; // 1=Senin .. 7=Minggu
        [$shiftStart, $breaks] = $this->resolveShiftTimes($tanggal, $dayOfWeek, $shift);

        // 5. Ambil pool pegawai berdasarkan Grup MP yang dipilih
        $employees = SubAssyEmployee::with('skills')
            ->when(!empty($groups), fn ($q) => $q->whereIn('grup', $groups))
            ->get();

        $employeeFreeAt = [];
        $employeeWorkload = [];
        foreach ($employees as $emp) {
            $employeeFreeAt[$emp->id] = $shiftStart->copy();
            $employeeWorkload[$emp->id] = 0;
        }

        // 6. Ambil SEMUA item Master per Line (termasuk yang Qty = 0 agar urutan 1..N tetap sama setiap hari seperti Excel)
        $itemsToSchedule = $allItems->filter(fn ($it) => $this->normalizeLineKey($it->line_raw, $it->line_number) !== '');
        if ($lineRaw !== null) {
            $itemsToSchedule = $itemsToSchedule->filter(fn ($it) => $this->normalizeLineKey($it->line_raw, $it->line_number) === $lineRaw);
        }

        $opsByItem = $allOps->groupBy('sub_assy_item_id');
        $itemsByLine = $itemsToSchedule->groupBy(fn ($it) => $this->normalizeLineKey($it->line_raw, $it->line_number));

        $createdCount = 0;
        $linesProcessed = [];

        DB::transaction(function () use (
            $tanggal,
            $shift,
            $lineRaw,
            $itemsByLine,
            $opsByItem,
            $itemQtyMap,
            $shiftStart,
            $breaks,
            $employees,
            &$employeeFreeAt,
            &$employeeWorkload,
            &$createdCount,
            &$linesProcessed
        ) {
            // Hapus schedule lama untuk tanggal + shift (+ line jika spesifik)
            $delQuery = SubAssySchedule::whereDate('tanggal', $tanggal)->where('shift', $shift);
            if ($lineRaw !== null) {
                $delQuery->where('line_raw', $lineRaw);
            }
            $delQuery->delete();

            foreach ($itemsByLine as $currLine => $lineItems) {
                if ($currLine === '') {
                    continue;
                }
                $linesProcessed[] = $currLine;

                // Urutkan: sequential sesuai production_order ASC, lalu independent
                $sortedItems = $lineItems->sortBy(function ($it) {
                    $isInd = $it->tipe_urutan === 'independent' ? 1 : 0;
                    return [$isInd, (int) ($it->production_order ?? 999), $it->nama_item];
                });

                $machineFreeAt = [];
                $lineCursor = $shiftStart->copy();
                $isLine8Parallel = ($currLine === '8');

                foreach ($sortedItems as $item) {
                    $qty = (int) ($itemQtyMap[$item->id]['qty'] ?? 0);
                    $source = $itemQtyMap[$item->id]['source'] ?? 'ppc';
                    $itemOps = $opsByItem[$item->id] ?? collect();
                    if ($itemOps->isEmpty()) {
                        continue;
                    }

                    // Jika Qty = 0, tetap buat baris placeholder di urutan tetap (TPT = 0, MP = null, tanpa balok Gantt)
                    if ($qty <= 0) {
                        foreach ($itemOps as $op) {
                            SubAssySchedule::create([
                                'tanggal' => $tanggal,
                                'shift' => $shift,
                                'line_raw' => $currLine,
                                'line_number' => preg_match('/(\d+)/', $currLine, $m) ? (int) $m[1] : null,
                                'sub_assy_item_id' => $item->id,
                                'sub_assy_operation_id' => $op->id,
                                'sub_assy_machine_id' => $op->sub_assy_machine_id,
                                'sub_assy_employee_id' => null,
                                'quantity' => 0,
                                'cycle_time' => (float) $op->cycle_time,
                                'duration_seconds' => 0,
                                'start_time' => $lineCursor->copy(),
                                'end_time' => $lineCursor->copy(),
                                'source_type' => $source,
                                'status' => 'zero',
                            ]);
                            $createdCount++;
                        }
                        continue;
                    }

                    $prevOpEnd = null;

                    foreach ($itemOps as $op) {
                        $ct = (float) $op->cycle_time;
                        $durationSeconds = $this->calculateOperationDurationSeconds($op, $qty);

                        // Tentukan earliest start:
                        // - Independent atau Line 8: tidak menunggu lineCursor item sebelumnya
                        $earliest = ($item->tipe_urutan === 'independent' || $isLine8Parallel)
                            ? $shiftStart->copy()
                            : $lineCursor->copy();

                        if ($prevOpEnd && $prevOpEnd->greaterThan($earliest)) {
                            $earliest = $prevOpEnd->copy();
                        }

                        $machineId = $op->sub_assy_machine_id;
                        if ($machineId && isset($machineFreeAt[$machineId]) && $machineFreeAt[$machineId]->greaterThan($earliest)) {
                            $earliest = $machineFreeAt[$machineId]->copy();
                        }

                        // Pilih operator (MP) yang punya keahlian item ini, paling cepat kosong & beban paling seimbang
                        $chosenEmpId = $this->pickEmployee($employees, $item->id, $employeeFreeAt, $employeeWorkload, $earliest);
                        if ($chosenEmpId !== null && $employeeFreeAt[$chosenEmpId]->greaterThan($earliest)) {
                            $earliest = $employeeFreeAt[$chosenEmpId]->copy();
                        }

                        $startTime = $this->skipBreaks($earliest, $breaks);
                        $endTime = $this->addWorkingSeconds($startTime, $durationSeconds, $breaks);

                        SubAssySchedule::create([
                            'tanggal' => $tanggal,
                            'shift' => $shift,
                            'line_raw' => $currLine,
                            'line_number' => preg_match('/(\d+)/', $currLine, $m) ? (int) $m[1] : null,
                            'sub_assy_item_id' => $item->id,
                            'sub_assy_operation_id' => $op->id,
                            'sub_assy_machine_id' => $machineId,
                            'sub_assy_employee_id' => $chosenEmpId,
                            'quantity' => $qty,
                            'cycle_time' => $ct,
                            'duration_seconds' => $durationSeconds,
                            'start_time' => $startTime,
                            'end_time' => $endTime,
                            'source_type' => $source,
                            'status' => 'planned',
                        ]);

                        $createdCount++;
                        $prevOpEnd = $endTime->copy();
                        if ($machineId) {
                            $machineFreeAt[$machineId] = $endTime->copy();
                        }
                        if ($chosenEmpId !== null) {
                            $employeeFreeAt[$chosenEmpId] = $endTime->copy();
                            $employeeWorkload[$chosenEmpId] = ($employeeWorkload[$chosenEmpId] ?? 0) + $durationSeconds;
                        }
                    }

                    if ($prevOpEnd && $item->tipe_urutan !== 'independent' && !$isLine8Parallel) {
                        $lineCursor = $prevOpEnd->copy();
                    }
                }
            }
        });

        return [
            'created' => $createdCount,
            'unmatched_items' => array_values(array_unique($unmatched)),
            'lines_processed' => $linesProcessed,
        ];
    }

    private function normalizeLineKey(?string $lineRaw, ?int $lineNumber): string
    {
        $raw = strtoupper(trim((string) ($lineRaw ?? '')));
        if (preg_match('/1\s*-?\s*CO/', $raw)) {
            return '1-CO';
        }
        if ($lineNumber !== null) {
            return (string) $lineNumber;
        }
        if (preg_match('/(\d+)/', $raw, $m)) {
            return (string) (int) $m[1];
        }
        return '';
    }

    private function resolveShiftTimes(string $tanggal, int $dayOfWeek, int $shift): array
    {
        $settings = SubAssyShiftSetting::where('day_of_week', $dayOfWeek)
            ->where('shift', $shift)
            ->get();

        $startSetting = $settings->firstWhere('setting_type', 'start_time');
        $startStr = $startSetting?->start_time ?? ($shift === 2 ? '21:00:00' : '07:40:00');
        $shiftStart = Carbon::parse($tanggal . ' ' . $startStr);

        $breaks = [];
        foreach ($settings->where('setting_type', 'break') as $b) {
            if (!$b->start_time || !$b->end_time) {
                continue;
            }
            $bStart = Carbon::parse($tanggal . ' ' . $b->start_time);
            $bEnd = Carbon::parse($tanggal . ' ' . $b->end_time);

            // Handle shift 2 yang melewati tengah malam
            if ($shift === 2 && $bStart->lessThan($shiftStart)) {
                $bStart->addDay();
                $bEnd->addDay();
            }
            if ($bEnd->lessThanOrEqualTo($bStart)) {
                $bEnd->addDay();
            }
            $breaks[] = ['start' => $bStart, 'end' => $bEnd];
        }

        usort($breaks, fn ($a, $b) => $a['start']->timestamp <=> $b['start']->timestamp);

        return [$shiftStart, $breaks];
    }

    private function skipBreaks(Carbon $time, array $breaks): Carbon
    {
        $cur = $time->copy();
        foreach ($breaks as $b) {
            if ($cur->greaterThanOrEqualTo($b['start']) && $cur->lessThan($b['end'])) {
                $cur = $b['end']->copy();
            }
        }
        return $cur;
    }

    private function addWorkingSeconds(Carbon $start, int $seconds, array $breaks): Carbon
    {
        $cur = $this->skipBreaks($start, $breaks);
        $remaining = $seconds;

        foreach ($breaks as $b) {
            if ($b['end']->lessThanOrEqualTo($cur)) {
                continue;
            }
            if ($b['start']->greaterThan($cur)) {
                $avail = $cur->diffInSeconds($b['start']);
                if ($remaining <= $avail) {
                    return $cur->copy()->addSeconds($remaining);
                }
                $remaining -= $avail;
                $cur = $b['end']->copy();
            } else {
                $cur = $b['end']->copy();
            }
        }

        return $cur->copy()->addSeconds($remaining);
    }

    /**
     * Hitung durasi operasi (detik) mengikuti rumus aglonema.php:
     * - Manual: (qty * ct) + add_proses
     * - Robot (robot_stud / robot_spot / robot_co / robot_line_10):
     *   termasuk is_dua_jalur, ct_move, tpm_jig, idle, prep/add_proses, dresser, & tip change.
     */
    private function calculateOperationDurationSeconds(SubAssyOperation $op, int $qty): int
    {
        $ctBase = (float) ($op->cycle_time ?? 0);
        if ($op->is_dua_jalur) {
            $ctBase *= 2;
        }
        $addProses = (float) ($op->add_proses ?? 0);
        $isRobot = str_starts_with(strtolower((string) ($op->tipe_operasi ?? '')), 'robot');

        if (!$isRobot) {
            $sec = (int) round(($qty * $ctBase) + $addProses);
            return $sec > 0 ? $sec : max(60, (int) round($qty * 10));
        }

        // Komponen tambahan khusus Robot (sesuai aglonema.php)
        $ctMove = (float) ($op->ct_move ?? 0);
        $tpmJig = (float) ($op->tpm_jig ?? 0);
        $idle = (float) ($op->idle ?? 0);
        $prepSec = ($op->prep && $op->prep > 0) ? ((float) $op->prep * 60) : $addProses;

        $maintSec = 0.0;
        $totalPoints = $qty * max(1, (int) ($op->spot ?? 0) + (int) ($op->stud ?? 0) + (int) ($op->nut ?? 0));
        if (!empty($op->dres) && !empty($op->proses_dresser) && $op->proses_dresser > 0) {
            $maintSec += floor($totalPoints / (int) $op->proses_dresser) * ((float) $op->dres * 60);
        }
        if (!empty($op->tip) && !empty($op->proses_tip) && $op->proses_tip > 0) {
            $maintSec += floor($totalPoints / (int) $op->proses_tip) * ((float) $op->tip * 60);
        }

        $effectiveCt = $ctBase + $ctMove + $idle;
        $sec = (int) round(($qty * $effectiveCt) + $prepSec + ($tpmJig * 60) + $maintSec);

        return $sec > 0 ? $sec : max(60, (int) round($qty * 10));
    }

    private function pickEmployee($employees, int $itemId, array $employeeFreeAt, array $employeeWorkload, Carbon $earliest): ?int
    {
        $skilled = $employees->filter(fn ($e) => $e->skills->contains('id', $itemId));
        $pool = $skilled->isNotEmpty() ? $skilled : $employees;
        if ($pool->isEmpty()) {
            return null;
        }

        // Auto load balancing: pilih yang paling cepat tersedia (<= earliest diutamakan) dengan beban kerja paling kecil
        $bestId = null;
        $bestScore = null;
        foreach ($pool as $emp) {
            $free = $employeeFreeAt[$emp->id] ?? $earliest;
            $effectiveStartTs = max($free->timestamp, $earliest->timestamp);
            $workload = (int) ($employeeWorkload[$emp->id] ?? 0);
            $score = [$effectiveStartTs, $workload];

            if ($bestScore === null || $score < $bestScore) {
                $bestScore = $score;
                $bestId = $emp->id;
            }
        }

        return $bestId;
    }
}
