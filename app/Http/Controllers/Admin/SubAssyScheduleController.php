<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class SubAssyScheduleController extends Controller
{
    public function index(Request $request)
    {
        $selectedDate = $request->get('date', Carbon::now()->toDateString());
        $activeTab = $request->get('tab', 'shift_1');

        $allRows = SubAssyPlan::whereDate('plan_date', $selectedDate)
            ->orderBy('row_no')
            ->orderBy('id')
            ->get();

        $totalShift1 = (int) $allRows->sum('shift_1_qty');
        $totalShift2 = (int) $allRows->sum('shift_2_qty');
        $totalCombined = $totalShift1 + $totalShift2;

        $lineCounts = [];
        for ($i = 1; $i <= 14; $i++) {
            $lineCounts[$i] = (int) $allRows->where('line_number', $i)->sum('total');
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
                ->sortBy(function ($r) {
                    $num = 999;
                    if ($r->line_number !== null) {
                        $num = (int) $r->line_number;
                    } elseif (preg_match('/(\d+)/', (string) ($r->line_raw ?? ''), $lm)) {
                        $num = (int) $lm[1];
                    }
                    return [$num, (int) ($r->row_no ?? 999999), (int) $r->id];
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
                ->sortBy(function ($r) {
                    $num = 999;
                    if ($r->line_number !== null) {
                        $num = (int) $r->line_number;
                    } elseif (preg_match('/(\d+)/', (string) ($r->line_raw ?? ''), $lm)) {
                        $num = (int) $lm[1];
                    }
                    return [$num, (int) ($r->row_no ?? 999999), (int) $r->id];
                })
                ->values();
        } elseif (preg_match('/^line_(\d+)$/', $activeTab, $m)) {
            $lineNo = (int) $m[1];
            $filtered = $allRows->where('line_number', $lineNo)->values();
        } else {
            $filtered = $allRows->values();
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

        return view('sub_assy.schedule', compact(
            'selectedDate',
            'activeTab',
            'totalShift1',
            'totalShift2',
            'totalCombined',
            'lineCounts',
            'items'
        ));
    }
}
