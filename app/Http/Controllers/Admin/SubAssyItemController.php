<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubAssyItemController extends Controller
{
    public const LINE_OPTIONS = ['1', '1-CO', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14'];

    public function index(Request $request)
    {
        $lineOptions = self::LINE_OPTIONS;
        $selectedLine = (string) $request->get('line', 'all');
        $search = trim((string) $request->get('q', ''));
        $tipeFilter = $request->get('tipe', 'all');

        $lineCounts = [];
        $countsRaw = SubAssyItem::select('line_raw', DB::raw('COUNT(*) as total'))
            ->groupBy('line_raw')
            ->pluck('total', 'line_raw')
            ->toArray();

        foreach ($lineOptions as $opt) {
            $lineCounts[$opt] = (int) ($countsRaw[$opt] ?? 0);
        }
        $totalAll = SubAssyItem::count();

        $query = SubAssyItem::query();

        if ($selectedLine !== 'all' && in_array($selectedLine, $lineOptions, true)) {
            $query->where('line_raw', $selectedLine);
        }

        if ($tipeFilter === 'sequential' || $tipeFilter === 'independent') {
            $query->where('tipe_urutan', $tipeFilter);
        }

        if ($search !== '') {
            $query->where('nama_item', 'like', "%{$search}%");
        }

        $items = $query
            ->orderByRaw('COALESCE(line_number, 999) ASC')
            ->orderBy('line_raw', 'ASC')
            ->orderBy('production_order', 'ASC')
            ->orderBy('nama_item', 'ASC')
            ->get();

        return view('sub_assy.items', compact(
            'items',
            'lineOptions',
            'selectedLine',
            'search',
            'tipeFilter',
            'lineCounts',
            'totalAll'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_item' => 'required|string|max:100',
            'line_raw' => 'required|in:' . implode(',', self::LINE_OPTIONS),
            'production_order' => 'nullable|integer|min:0',
            'tipe_urutan' => 'required|in:sequential,independent',
            'palette' => 'nullable|integer|min:0',
        ]);

        $namaItem = trim($validated['nama_item']);
        $lineRaw = $validated['line_raw'];
        $lineNumber = preg_match('/(\d+)/', $lineRaw, $m) ? (int) $m[1] : null;
        $tipeUrutan = $validated['tipe_urutan'];
        $productionOrder = $tipeUrutan === 'independent'
            ? 999
            : (int) ($validated['production_order'] ?? 999);

        SubAssyItem::create([
            'nama_item' => $namaItem,
            'line_number' => $lineNumber,
            'line_raw' => $lineRaw,
            'production_order' => $productionOrder,
            'tipe_urutan' => $tipeUrutan,
            'palette' => (int) ($validated['palette'] ?? 0),
            'is_wip' => str_contains(strtoupper($namaItem), 'WIP'),
        ]);

        return redirect()
            ->route('sub_assy.items.index', ['line' => $lineRaw])
            ->with('success', "Item '{$namaItem}' berhasil ditambahkan ke Line {$lineRaw}.");
    }

    public function update(Request $request, SubAssyItem $item)
    {
        $validated = $request->validate([
            'nama_item' => 'required|string|max:100',
            'line_raw' => 'required|in:' . implode(',', self::LINE_OPTIONS),
            'production_order' => 'nullable|integer|min:0',
            'tipe_urutan' => 'required|in:sequential,independent',
            'palette' => 'nullable|integer|min:0',
        ]);

        $namaItem = trim($validated['nama_item']);
        $lineRaw = $validated['line_raw'];
        $lineNumber = preg_match('/(\d+)/', $lineRaw, $m) ? (int) $m[1] : null;
        $tipeUrutan = $validated['tipe_urutan'];
        $productionOrder = $tipeUrutan === 'independent'
            ? 999
            : (int) ($validated['production_order'] ?? 999);

        $item->update([
            'nama_item' => $namaItem,
            'line_number' => $lineNumber,
            'line_raw' => $lineRaw,
            'production_order' => $productionOrder,
            'tipe_urutan' => $tipeUrutan,
            'palette' => (int) ($validated['palette'] ?? 0),
            'is_wip' => str_contains(strtoupper($namaItem), 'WIP'),
        ]);

        return back()->with('success', "Item '{$namaItem}' berhasil diperbarui.");
    }

    public function destroy(SubAssyItem $item)
    {
        $nama = $item->nama_item;
        $item->delete();

        return back()->with('success', "Item '{$nama}' berhasil dihapus.");
    }

    public function saveSequence(Request $request)
    {
        $validated = $request->validate([
            'orders' => 'nullable|array',
            'types' => 'required|array',
            'palettes' => 'nullable|array',
        ]);

        $orders = $validated['orders'] ?? [];
        $types = $validated['types'] ?? [];
        $palettes = $validated['palettes'] ?? [];

        DB::transaction(function () use ($orders, $types, $palettes) {
            foreach ($types as $id => $tipe) {
                if (!in_array($tipe, ['sequential', 'independent'], true)) {
                    $tipe = 'sequential';
                }
                $ord = ($tipe === 'independent')
                    ? 999
                    : (isset($orders[$id]) && is_numeric($orders[$id]) ? (int) $orders[$id] : 999);

                $updateData = [
                    'production_order' => $ord,
                    'tipe_urutan' => $tipe,
                ];

                if (isset($palettes[$id]) && is_numeric($palettes[$id])) {
                    $updateData['palette'] = max(0, (int) $palettes[$id]);
                }

                SubAssyItem::where('id', (int) $id)->update($updateData);
            }
        });

        return back()->with('success', 'Urutan produksi & tipe urutan berhasil disimpan.');
    }
}
