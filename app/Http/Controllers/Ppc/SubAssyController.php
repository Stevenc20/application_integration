<?php

namespace App\Http\Controllers\Ppc;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SubAssyController extends Controller
{
    public function index(Request $request)
    {
        $selectedDate = $request->get('date', Carbon::now()->toDateString());
        $activeTab = $request->get('tab', 'shift_1');

        // Posisi awal belum ada data (akan terisi setelah fitur Import Excel Sub Assy diaktifkan)
        $totalShift1 = 0;
        $totalShift2 = 0;
        $totalCombined = $totalShift1 + $totalShift2;

        $lineCounts = [];
        for ($i = 1; $i <= 11; $i++) {
            $lineCounts[$i] = 0;
        }

        $items = collect([]);

        return view('ppc.planning.sub_assy', compact(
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
