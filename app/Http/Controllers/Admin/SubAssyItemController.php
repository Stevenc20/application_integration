<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubAssyItemController extends Controller
{
    public function index(Request $request)
    {
        $selectedLine = $request->get('line', 'all');
        $search = trim((string) $request->get('q', ''));
        $tipeFilter = $request->get('tipe', 'all');

        $lineCounts = [];
        $countsRaw = SubAssyItem::select('line_number', DB::raw('COUNT(*) as total'))
            ->groupBy('line_number')
            ->pluck('total', 'line_number')
            ->toArray();

        for ($i = 1; $i <= 14; $i++) {
            $lineCounts[$i] = (int) ($countsRaw[$i] ?? 0);
        }
        $totalAll = SubAssyItem::count();

        $query = SubAssyItem::query();

        if ($selectedLine !== 'all' && is_numeric($selectedLine)) {
            $query->where('line_number', (int) $selectedLine);
        }

        if ($tipeFilter === 'sequential' || $tipeFilter === 'independent') {
            $query->where('tipe_urutan', $tipeFilter);
        }

        if ($search !== '') {
            $query->where('nama_item', 'like', "%{$search}%");
        }

        $items = $query
            ->orderByRaw('COALESCE(line_number, 999) ASC')
            ->orderBy('production_order', 'ASC')
            ->orderBy('nama_item', 'ASC')
            ->get();

        return view('sub_assy.items', compact(
            'items',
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
            'line_number' => 'required|integer|min:1|max:14',
            'production_order' => 'nullable|integer|min:0',
            'tipe_urutan' => 'required|in:sequential,independent',
            'palette' => 'nullable|integer|min:0',
        ]);

        $namaItem = trim($validated['nama_item']);
        $tipeUrutan = $validated['tipe_urutan'];
        $productionOrder = $tipeUrutan === 'independent'
            ? 999
            : (int) ($validated['production_order'] ?? 999);

        SubAssyItem::create([
            'nama_item' => $namaItem,
            'line_number' => (int) $validated['line_number'],
            'line_raw' => (string) $validated['line_number'],
            'production_order' => $productionOrder,
            'tipe_urutan' => $tipeUrutan,
            'palette' => (int) ($validated['palette'] ?? 0),
            'is_wip' => str_contains(strtoupper($namaItem), 'WIP'),
        ]);

        return redirect()
            ->route('sub_assy.items.index', ['line' => $validated['line_number']])
            ->with('success', "Item '{$namaItem}' berhasil ditambahkan ke Line {$validated['line_number']}.");
    }

    public function update(Request $request, SubAssyItem $item)
    {
        $validated = $request->validate([
            'nama_item' => 'required|string|max:100',
            'line_number' => 'required|integer|min:1|max:14',
            'production_order' => 'nullable|integer|min:0',
            'tipe_urutan' => 'required|in:sequential,independent',
            'palette' => 'nullable|integer|min:0',
        ]);

        $namaItem = trim($validated['nama_item']);
        $tipeUrutan = $validated['tipe_urutan'];
        $productionOrder = $tipeUrutan === 'independent'
            ? 999
            : (int) ($validated['production_order'] ?? 999);

        $item->update([
            'nama_item' => $namaItem,
            'line_number' => (int) $validated['line_number'],
            'line_raw' => (string) $validated['line_number'],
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
