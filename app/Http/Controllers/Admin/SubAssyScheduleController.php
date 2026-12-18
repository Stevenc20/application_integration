<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyPlan;
use App\Models\SubAssySchedule;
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

        $lineKeys = ['1', '1-CO', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14'];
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
            $lineCounts[$lk] = (int) $allRows->filter(fn ($r) => $resolveLineKey($r) === $lk)->sum('total');
        }

        if ($activeTab === 'shift_1') {
            $filtered = $allRows->filter(fn ($r) => (int) $r->shift_1_qty > 0)
                ->map(function ($r) {
                    $clone = clone $r;
                    $clone->qty_ppc = (int) $r->shift_1_qty;
                    $clone->qty_prod = (int) ($r->qty_prod ?? 0);
                    $clone->diff = $clone->qty_prod - $clone->qty_ppc;
                    return $clone;
                })
                ->values();
        } elseif ($activeTab === 'shift_2') {
            $filtered = $allRows->filter(fn ($r) => (int) $r->shift_2_qty > 0)
                ->map(function ($r) {
                    $clone = clone $r;
                    $clone->qty_ppc = (int) $r->shift_2_qty;
                    $clone->qty_prod = (int) ($r->qty_prod ?? 0);
                    $clone->diff = $clone->qty_prod - $clone->qty_ppc;
                    return $clone;
                })
                ->values();
        } elseif (preg_match('/^line_(.+)$/', $activeTab, $m)) {
            $lineKey = $m[1];
            $filtered = $allRows->filter(fn ($r) => $resolveLineKey($r) === $lineKey)->values();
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

        if (preg_match('/^line_(.+)$/', $activeTab, $gm)) {
            $activeLineKey = $gm[1];
            $generatedSchedules = SubAssySchedule::with(['item', 'operation', 'machine', 'employee'])
                ->whereDate('tanggal', $selectedDate)
                ->where('shift', $ganttShift)
                ->where('line_raw', $activeLineKey)
                ->orderBy('start_time')
                ->get();

            // Perbaikan bug lama: total kuantitas dihitung per item unik, bukan dikali jumlah mesin
            $ganttTotalItemQty = (int) $generatedSchedules
                ->unique('sub_assy_item_id')
                ->sum('quantity');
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
            'ganttTotalItemQty'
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
