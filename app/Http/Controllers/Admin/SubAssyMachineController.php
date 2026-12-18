<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyItem;
use App\Models\SubAssyMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubAssyMachineController extends Controller
{
    public const LINE_OPTIONS = ['1', '1-CO', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14'];

    public function index(Request $request)
    {
        $lineOptions = self::LINE_OPTIONS;
        $selectedLine = (string) $request->get('line', 'all');
        $search = trim((string) $request->get('q', ''));

        $countsRaw = SubAssyMachine::select('line_raw', DB::raw('COUNT(*) as total'))
            ->groupBy('line_raw')
            ->pluck('total', 'line_raw')
            ->toArray();

        $lineCounts = [];
        foreach ($lineOptions as $opt) {
            $lineCounts[$opt] = (int) ($countsRaw[$opt] ?? 0);
        }
        $totalAll = SubAssyMachine::count();

        $query = SubAssyMachine::with(['items' => function ($q) {
            $q->orderBy('nama_item');
        }]);

        if ($selectedLine !== 'all' && in_array($selectedLine, $lineOptions, true)) {
            $query->where('line_raw', $selectedLine);
        }

        if ($search !== '') {
            $query->where('nama_mesin', 'like', "%{$search}%");
        }

        $machines = $query
            ->orderByRaw('COALESCE(line_number, 999) ASC')
            ->orderBy('line_raw', 'ASC')
            ->orderBy('nama_mesin', 'ASC')
            ->get();

        $allItemsByLine = SubAssyItem::orderBy('nama_item')
            ->get(['id', 'nama_item', 'line_raw'])
            ->groupBy('line_raw');

        return view('sub_assy.machines', compact(
            'machines',
            'lineOptions',
            'selectedLine',
            'search',
            'lineCounts',
            'totalAll',
            'allItemsByLine'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_mesin' => 'required|string|max:100',
            'line_raw' => 'required|in:' . implode(',', self::LINE_OPTIONS),
        ]);

        $namaMesin = trim($validated['nama_mesin']);
        $lineRaw = $validated['line_raw'];
        $lineNumber = preg_match('/(\d+)/', $lineRaw, $m) ? (int) $m[1] : null;

        SubAssyMachine::create([
            'nama_mesin' => $namaMesin,
            'line_raw' => $lineRaw,
            'line_number' => $lineNumber,
        ]);

        return redirect()
            ->route('sub_assy.machines.index', ['line' => $lineRaw])
            ->with('success', "Mesin '{$namaMesin}' berhasil ditambahkan ke Line {$lineRaw}.");
    }

    public function update(Request $request, SubAssyMachine $machine)
    {
        $validated = $request->validate([
            'nama_mesin' => 'required|string|max:100',
            'line_raw' => 'required|in:' . implode(',', self::LINE_OPTIONS),
        ]);

        $namaMesin = trim($validated['nama_mesin']);
        $lineRaw = $validated['line_raw'];
        $lineNumber = preg_match('/(\d+)/', $lineRaw, $m) ? (int) $m[1] : null;

        $machine->update([
            'nama_mesin' => $namaMesin,
            'line_raw' => $lineRaw,
            'line_number' => $lineNumber,
        ]);

        return back()->with('success', "Mesin '{$namaMesin}' berhasil diperbarui.");
    }

    public function destroy(SubAssyMachine $machine)
    {
        $nama = $machine->nama_mesin;
        $machine->delete();

        return back()->with('success', "Mesin '{$nama}' berhasil dihapus.");
    }

    public function syncCapabilities(Request $request, SubAssyMachine $machine)
    {
        $validated = $request->validate([
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer|exists:sub_assy_items,id',
        ]);

        $machine->items()->sync($validated['item_ids'] ?? []);

        return back()->with('success', "Kapabilitas item untuk mesin '{$machine->nama_mesin}' berhasil disimpan.");
    }
}
