<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyItem;
use App\Models\SubAssyMachine;
use App\Models\SubAssyOperation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubAssyOperationController extends Controller
{
    public const LINE_OPTIONS = ['1', '1-CO', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14'];
    public const TIPE_OPERASI_OPTIONS = ['manual', 'robot_stud', 'robot_spot', 'robot_co', 'robot_line_10'];
    public const PAIRING_TYPE_OPTIONS = ['standard', 'sync', 'wip', 'continuous', 'match'];

    public function index(Request $request)
    {
        $lineOptions = self::LINE_OPTIONS;
        $tipeOperasiOptions = self::TIPE_OPERASI_OPTIONS;
        $pairingTypeOptions = self::PAIRING_TYPE_OPTIONS;

        $selectedLine = (string) $request->get('line', 'all');
        $search = trim((string) $request->get('q', ''));
        $tipeFilter = (string) $request->get('tipe_operasi', 'all');

        $countsRaw = SubAssyOperation::select('line_raw', DB::raw('COUNT(*) as total'))
            ->groupBy('line_raw')
            ->pluck('total', 'line_raw')
            ->toArray();

        $lineCounts = [];
        foreach ($lineOptions as $opt) {
            $lineCounts[$opt] = (int) ($countsRaw[$opt] ?? 0);
        }
        $totalAll = SubAssyOperation::count();

        $query = SubAssyOperation::with(['item', 'machine']);

        if ($selectedLine !== 'all' && in_array($selectedLine, $lineOptions, true)) {
            $query->where('line_raw', $selectedLine);
        }

        if ($tipeFilter !== 'all' && in_array($tipeFilter, $tipeOperasiOptions, true)) {
            $query->where('tipe_operasi', $tipeFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_operasi', 'like', "%{$search}%")
                    ->orWhereHas('item', fn ($iq) => $iq->where('nama_item', 'like', "%{$search}%"))
                    ->orWhereHas('machine', fn ($mq) => $mq->where('nama_mesin', 'like', "%{$search}%"));
            });
        }

        $operations = $query
            ->orderByRaw('COALESCE(line_number, 999) ASC')
            ->orderBy('line_raw', 'ASC')
            ->orderBy('sub_assy_item_id', 'ASC')
            ->orderBy('urutan_op', 'ASC')
            ->get();

        $items = SubAssyItem::orderBy('line_raw')->orderBy('nama_item')->get(['id', 'nama_item', 'line_raw']);
        $machines = SubAssyMachine::orderBy('line_raw')->orderBy('nama_mesin')->get(['id', 'nama_mesin', 'line_raw']);

        return view('sub_assy.operations', compact(
            'operations',
            'items',
            'machines',
            'lineOptions',
            'tipeOperasiOptions',
            'pairingTypeOptions',
            'selectedLine',
            'search',
            'tipeFilter',
            'lineCounts',
            'totalAll'
        ));
    }

    public function store(Request $request)
    {
        $validated = $this->validateOperation($request);
        $lineRaw = $validated['line_raw'];
        $validated['line_number'] = preg_match('/(\d+)/', $lineRaw, $m) ? (int) $m[1] : null;
        $validated['is_dua_jalur'] = $request->boolean('is_dua_jalur');

        SubAssyOperation::create($validated);

        return redirect()
            ->route('sub_assy.operations.index', ['line' => $lineRaw])
            ->with('success', 'Operasi berhasil ditambahkan.');
    }

    public function update(Request $request, SubAssyOperation $operation)
    {
        $validated = $this->validateOperation($request);
        $lineRaw = $validated['line_raw'];
        $validated['line_number'] = preg_match('/(\d+)/', $lineRaw, $m) ? (int) $m[1] : null;
        $validated['is_dua_jalur'] = $request->boolean('is_dua_jalur');

        $operation->update($validated);

        return back()->with('success', 'Operasi berhasil diperbarui.');
    }

    public function destroy(SubAssyOperation $operation)
    {
        $operation->delete();
        return back()->with('success', 'Operasi berhasil dihapus.');
    }

    private function validateOperation(Request $request): array
    {
        return $request->validate([
            'line_raw' => 'required|in:' . implode(',', self::LINE_OPTIONS),
            'sub_assy_item_id' => 'required|exists:sub_assy_items,id',
            'sub_assy_machine_id' => 'nullable|exists:sub_assy_machines,id',
            'tipe_operasi' => 'required|in:' . implode(',', self::TIPE_OPERASI_OPTIONS),
            'nama_operasi' => 'nullable|string|max:255',
            'urutan_op' => 'required|integer|min:0',
            'cycle_time' => 'required|numeric|min:0',
            'add_proses' => 'nullable|numeric|min:0',
            'tipe_penggabungan_master' => 'required|in:' . implode(',', self::PAIRING_TYPE_OPTIONS),
            'pairing_wip' => 'nullable|string|max:50',
            'pairing_match' => 'nullable|string|max:50',
            'pairing_sync' => 'nullable|string|max:50',
            'pairing_continuous' => 'nullable|string|max:50',
        ]);
    }
}
