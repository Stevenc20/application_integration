<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyItem;
use App\Models\SubAssyPlan;
use App\Models\SubAssySchedule;
use App\Models\SubAssyShiftSetting;
use App\Services\SubAssyAutoBalancingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class SubAssyScheduleController extends Controller
{
    public function index(Request $request)
    {
        $selectedDate = $request->get('date', Carbon::now()->toDateString());
        $activeTab = $request->get('tab', 'shift_1');
        $sort = $request->get('sort', 'excel'); // 'excel' (default) or 'line' (1-14)

        $allRows = SubAssyPlan::whereDate('plan_date', $selectedDate)
            ->orderBy('row_no')
            ->orderBy('id')
            ->get();

        $totalShift1 = (int) $allRows->sum('shift_1_qty');
        $totalShift2 = (int) $allRows->sum('shift_2_qty');
        $totalCombined = $totalShift1 + $totalShift2;

        $lineKeys = ['1-CO', '12', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '13', '14'];
        $resolveLineKey = function ($r): string {
            $raw = strtoupper(trim((string) ($r->line_raw ?? '')));
            if (preg_match('/1\s*-?\s*CO/', $raw)) {
                return '1-CO';
            }
            if ($r->line_number !== null) {
                return (string) (int) $r->line_number;
            }
            if (preg_match('/(\d+)/', $raw, $lm)) {
                return (string) (int) $lm[1];
            }
            return '';
        };

        $lineCounts = [];
        foreach ($lineKeys as $lk) {
            $lineCounts[$lk] = (int) $allRows->filter(fn ($r) => $resolveLineKey($r) === $lk)
                ->sum(function ($r) {
                    $prodTotal = (int) ($r->shift_1_qty_prod ?? 0) + (int) ($r->shift_2_qty_prod ?? 0);
                    return $prodTotal > 0 ? $prodTotal : (int) ($r->total ?? 0);
                });
        }

        if ($activeTab === 'shift_1') {
            $filtered = $allRows->filter(fn ($r) => (int) $r->shift_1_qty > 0 || (int) ($r->shift_1_qty_prod ?? 0) > 0)
                ->map(function ($r) {
                    $clone = clone $r;
                    $clone->qty_ppc = (int) $r->shift_1_qty;
                    $clone->qty_prod = (int) ($r->shift_1_qty_prod ?? 0);
                    $clone->diff = $clone->qty_prod - $clone->qty_ppc;
                    return $clone;
                })
                ->values();
        } elseif ($activeTab === 'shift_2') {
            $filtered = $allRows->filter(fn ($r) => (int) $r->shift_2_qty > 0 || (int) ($r->shift_2_qty_prod ?? 0) > 0)
                ->map(function ($r) {
                    $clone = clone $r;
                    $clone->qty_ppc = (int) $r->shift_2_qty;
                    $clone->qty_prod = (int) ($r->shift_2_qty_prod ?? 0);
                    $clone->diff = $clone->qty_prod - $clone->qty_ppc;
                    return $clone;
                })
                ->values();
        } elseif (preg_match('/^line_(.+)$/', $activeTab, $m)) {
            $lineKey = $m[1];
            $ganttShiftPreview = (int) $request->get('gantt_shift', 1);
            $itemOrderMap = SubAssyItem::where('line_raw', $lineKey)
                ->get(['nama_item', 'production_order'])
                ->mapWithKeys(fn ($it) => [strtoupper(trim($it->nama_item)) => (int) ($it->production_order ?? 9999)])
                ->toArray();

            $filtered = $allRows->filter(fn ($r) => $resolveLineKey($r) === $lineKey)
                ->map(function ($r) use ($ganttShiftPreview) {
                    $clone = clone $r;
                    $prodQty = $ganttShiftPreview === 2
                        ? (int) ($r->shift_2_qty_prod ?? 0)
                        : (int) ($r->shift_1_qty_prod ?? 0);
                    $ppcQty = $ganttShiftPreview === 2
                        ? (int) ($r->shift_2_qty ?? 0)
                        : (int) ($r->shift_1_qty ?? 0);
                    $clone->total = $prodQty > 0 ? $prodQty : $ppcQty;
                    return $clone;
                })
                ->sortBy(function ($r) use ($itemOrderMap) {
                    $key = strtoupper(trim((string) ($r->job_no_delivery ?? '')));
                    return [$itemOrderMap[$key] ?? 9999, (int) ($r->row_no ?? 999999), (int) $r->id];
                })
                ->values();
        } else {
            $filtered = $allRows->values();
        }

        if (($activeTab === 'shift_1' || $activeTab === 'shift_2') && $sort === 'line') {
            $filtered = $filtered->sortBy(function ($r) {
                $num = 999;
                if ($r->line_number !== null) {
                    $num = (int) $r->line_number;
                } elseif (preg_match('/(\d+)/', (string) ($r->line_raw ?? ''), $lm)) {
                    $num = (int) $lm[1];
                }
                return [$num, (int) ($r->row_no ?? 999999), (int) $r->id];
            })->values();
        }

        $perPage = 20;
        $page = max(1, (int) $request->get('page', 1));
        $items = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $ganttShift = (int) $request->get('gantt_shift', 1);
        $generatedSchedules = collect();
        $ganttTotalItemQty = 0;
        $ganttSlots = [];

        if (preg_match('/^line_(.+)$/', $activeTab, $gm)) {
            $activeLineKey = $gm[1];
            $generatedSchedules = SubAssySchedule::with(['item', 'operation', 'machine', 'employee'])
                ->whereDate('tanggal', $selectedDate)
                ->where('shift', $ganttShift)
                ->where('line_raw', $activeLineKey)
                ->orderBy('id')
                ->get();

            // Perbaikan bug lama: total kuantitas dihitung per item unik, bukan dikali jumlah mesin
            $ganttTotalItemQty = (int) $generatedSchedules
                ->unique('sub_assy_item_id')
                ->sum('quantity');

            // Bangun slot timeline Gantt Chart per 5 menit dari sub_assy_shift_settings
            $dayOfWeek = (int) Carbon::parse($selectedDate)->dayOfWeekIso;
            $shiftSettings = SubAssyShiftSetting::where('day_of_week', $dayOfWeek)
                ->where('shift', $ganttShift)
                ->get();
            $startRec = $shiftSettings->firstWhere('setting_type', 'start_time');
            $startTimeStr = $startRec?->start_time ?? ($ganttShift === 2 ? '21:00:00' : '07:40:00');
            $endTimeStr = $startRec?->end_time ?? ($ganttShift === 2 ? '07:30:00' : '20:00:00');

            $slotStart = Carbon::parse($selectedDate . ' ' . $startTimeStr);
            $slotEnd = Carbon::parse($selectedDate . ' ' . $endTimeStr);
            if ($slotEnd->lessThanOrEqualTo($slotStart)) {
                $slotEnd->addDay();
            }

            $breaks = [];
            foreach ($shiftSettings->where('setting_type', 'break') as $b) {
                if (!$b->start_time || !$b->end_time) continue;
                $bs = Carbon::parse($selectedDate . ' ' . $b->start_time);
                $be = Carbon::parse($selectedDate . ' ' . $b->end_time);
                if ($ganttShift === 2 && $bs->lessThan($slotStart)) {
                    $bs->addDay();
                    $be->addDay();
                }
                if ($be->lessThanOrEqualTo($bs)) $be->addDay();
                $breaks[] = ['start' => $bs->timestamp, 'end' => $be->timestamp, 'label' => $b->keterangan ?? 'Istirahat'];
            }

            $cur = $slotStart->copy();
            $maxSlots = 160; // pengaman maks ~13 jam
            while ($cur->lessThan($slotEnd) && count($ganttSlots) < $maxSlots) {
                $next = $cur->copy()->addMinutes(5);
                $isBreak = false;
                foreach ($breaks as $br) {
                    if ($cur->timestamp >= $br['start'] && $cur->timestamp < $br['end']) {
                        $isBreak = true;
                        break;
                    }
                }
                $ganttSlots[] = [
                    'label' => $cur->format('H:i'),
                    'start_ts' => $cur->timestamp,
                    'end_ts' => $next->timestamp,
                    'is_break' => $isBreak,
                ];
                $cur = $next;
            }
        }

        return view('sub_assy.schedule', compact(
            'selectedDate',
            'activeTab',
            'sort',
            'totalShift1',
            'totalShift2',
            'totalCombined',
            'lineCounts',
            'items',
            'ganttShift',
            'generatedSchedules',
            'ganttTotalItemQty',
            'ganttSlots'
        ));
    }

    public function generate(Request $request, SubAssyAutoBalancingService $service)
    {
        $validated = $request->validate([
            'tanggal' => 'required|date',
            'shift' => 'required|integer|in:1,2',
            'groups' => 'required|array|min:1',
            'groups.*' => 'in:A,B,C',
            'line_raw' => 'nullable|string|max:50',
        ]);

        $lineRaw = !empty($validated['line_raw']) ? $validated['line_raw'] : null;
        $result = $service->generateFromPpc(
            $validated['tanggal'],
            (int) $validated['shift'],
            $validated['groups'],
            $lineRaw
        );

        $msg = "Auto Line Balancing selesai! {$result['created']} jadwal operasi berhasil dibuat untuk Shift {$validated['shift']}.";
        if (!empty($result['unmatched_items'])) {
            $sample = implode(', ', array_slice($result['unmatched_items'], 0, 5));
            $msg .= " (Catatan: " . count($result['unmatched_items']) . " item PPC belum ada di Master Item: {$sample})";
        }

        return back()->with('success', $msg);
    }

    public function manPower()
    {
        return view('sub_assy.man_power');
    }
}
