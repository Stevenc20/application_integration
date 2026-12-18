<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAssyEmployee;
use App\Models\SubAssyItem;
use App\Models\SubAssyShiftSetting;
use Illuminate\Http\Request;

class SubAssyManPowerController extends Controller
{
    public const GROUP_OPTIONS = ['A', 'B', 'C', 'Belum diatur'];

    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'employees'); // 'employees' or 'shifts'
        $groupFilter = $request->get('grup', 'all');
        $search = trim((string) $request->get('q', ''));

        $groupCounts = [];
        foreach (self::GROUP_OPTIONS as $g) {
            $groupCounts[$g] = SubAssyEmployee::where('grup', $g)->count();
        }
        $totalAll = SubAssyEmployee::count();

        $query = SubAssyEmployee::with(['skills' => fn ($q) => $q->orderBy('line_raw')->orderBy('nama_item')]);

        if ($groupFilter !== 'all' && in_array($groupFilter, self::GROUP_OPTIONS, true)) {
            $query->where('grup', $groupFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_pegawai', 'like', "%{$search}%")
                    ->orWhere('nrp', 'like', "%{$search}%");
            });
        }

        $employees = $query->orderBy('grup')->orderBy('nama_pegawai')->get();
        $allItems = SubAssyItem::orderByRaw('COALESCE(line_number, 999) ASC')
            ->orderBy('line_raw')
            ->orderBy('nama_item')
            ->get(['id', 'nama_item', 'line_raw']);

        $shiftSettings = SubAssyShiftSetting::orderBy('day_of_week')
            ->orderBy('shift')
            ->orderByRaw("CASE WHEN setting_type = 'start_time' THEN 0 ELSE 1 END")
            ->orderBy('start_time')
            ->get();

        $dayNames = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        return view('sub_assy.man_power', [
            'activeTab' => $activeTab,
            'groupOptions' => self::GROUP_OPTIONS,
            'groupFilter' => $groupFilter,
            'groupCounts' => $groupCounts,
            'totalAll' => $totalAll,
            'search' => $search,
            'employees' => $employees,
            'allItems' => $allItems,
            'shiftSettings' => $shiftSettings,
            'dayNames' => $dayNames,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nrp' => 'nullable|string|max:50',
            'nama_pegawai' => 'required|string|max:100',
            'grup' => 'required|in:' . implode(',', self::GROUP_OPTIONS),
        ]);

        SubAssyEmployee::create([
            'nrp' => $validated['nrp'] ? trim($validated['nrp']) : null,
            'nama_pegawai' => trim($validated['nama_pegawai']),
            'grup' => $validated['grup'],
        ]);

        return back()->with('success', 'Pegawai berhasil ditambahkan.');
    }

    public function update(Request $request, SubAssyEmployee $employee)
    {
        $validated = $request->validate([
            'nrp' => 'nullable|string|max:50',
            'nama_pegawai' => 'required|string|max:100',
            'grup' => 'required|in:' . implode(',', self::GROUP_OPTIONS),
        ]);

        $employee->update([
            'nrp' => $validated['nrp'] ? trim($validated['nrp']) : null,
            'nama_pegawai' => trim($validated['nama_pegawai']),
            'grup' => $validated['grup'],
        ]);

        return back()->with('success', 'Data pegawai berhasil diperbarui.');
    }

    public function destroy(SubAssyEmployee $employee)
    {
        $employee->delete();
        return back()->with('success', 'Pegawai berhasil dihapus.');
    }

    public function syncSkills(Request $request, SubAssyEmployee $employee)
    {
        $validated = $request->validate([
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer|exists:sub_assy_items,id',
        ]);

        $employee->skills()->sync($validated['item_ids'] ?? []);

        return back()->with('success', "Keahlian item untuk '{$employee->nama_pegawai}' berhasil disimpan.");
    }

    public function storeShift(Request $request)
    {
        $validated = $request->validate([
            'day_of_week' => 'required|integer|min:1|max:7',
            'shift' => 'required|integer|in:1,2',
            'setting_type' => 'required|in:start_time,break',
            'start_time' => 'required',
            'end_time' => 'required',
            'keterangan' => 'nullable|string|max:255',
        ]);

        SubAssyShiftSetting::create($validated);

        return redirect()
            ->route('sub_assy.man_power', ['tab' => 'shifts'])
            ->with('success', 'Pengaturan shift berhasil ditambahkan.');
    }

    public function destroyShift(SubAssyShiftSetting $shiftSetting)
    {
        $shiftSetting->delete();
        return redirect()
            ->route('sub_assy.man_power', ['tab' => 'shifts'])
            ->with('success', 'Pengaturan shift berhasil dihapus.');
    }
}
