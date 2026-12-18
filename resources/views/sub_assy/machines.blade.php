@extends('layouts.supervisor')
@section('title', 'Master Data Mesin - Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen space-y-5">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-red-50 text-red-600 text-[10px] font-black uppercase tracking-widest">Sub Assy • Master Data</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-1">Master Data Mesin &amp; Kapabilitas (Line 1, 1-CO – 14)</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Kelola daftar mesin per Line serta kapabilitas item yang dapat diproses oleh masing-masing mesin.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('sub_assy.items.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold hover:bg-slate-50">
                Master Item
            </a>
            <button type="button" onclick="openAddMachineModal()" class="px-4 py-2 rounded-xl bg-red-600 text-white text-xs font-bold hover:bg-red-700 shadow-sm">
                + Tambah Mesin
            </button>
        </div>
    </div>

    {{-- Alerts --}}
    @if (session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-semibold">
            {{ session('success') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-xs">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Folder Tabs Bar --}}
    <style>
        .sa-tabs-wrap{display:flex;align-items:flex-end;gap:.5rem;overflow-x:auto;scrollbar-width:thin;scrollbar-color:#cbd5e1 transparent;position:relative;z-index:1;padding-bottom:2px}
        .sa-tabs-wrap::-webkit-scrollbar{height:6px}
        .sa-tabs-wrap::-webkit-scrollbar-track{background:transparent}
        .sa-tabs-wrap::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:9999px}
        .sa-tabs-wrap::-webkit-scrollbar-thumb:hover{background:#94a3b8}
        .sa-tabs-group{display:flex;align-items:flex-end;flex-shrink:0}
        .sa-tabs-shift-card{display:flex;flex-direction:column;flex-shrink:0;background:#fef2f2;border:1px solid #fecaca;border-bottom:0;border-top-left-radius:1rem;border-top-right-radius:1rem;padding:.3rem .35rem 0}
        .sa-tabs-shift-title{font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#dc2626;padding:0 .5rem .25rem}
        .sa-tabs-line-card{display:flex;flex-direction:column;flex-shrink:0;background:#eef2ff;border:1px solid #c7d2fe;border-bottom:0;border-top-left-radius:1rem;border-top-right-radius:1rem;padding:.3rem .35rem 0}
        .sa-tabs-line-title{font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#4f46e5;padding:0 .5rem .25rem}
        .sa-tab{position:relative;display:flex;align-items:center;gap:.45rem;white-space:nowrap;padding:.45rem .85rem;font-size:.75rem;font-weight:600;color:#64748b;background:rgba(255,255,255,.7);border:1px solid #e2e8f0;border-left-width:0;border-bottom:0;transition:all .15s ease;cursor:pointer;text-decoration:none}
        .sa-tabs-group .sa-tab:first-child{border-left-width:1px;border-top-left-radius:.75rem}
        .sa-tabs-group .sa-tab:last-child{border-top-right-radius:.75rem}
        .sa-tab:hover{color:#0f172a;background:#fff}
        .sa-tab .sa-badge{min-width:1.4rem;text-align:center;padding:.1rem .4rem;border-radius:9999px;font-size:.625rem;font-weight:700;background:#fff;color:#94a3b8;border:1px solid #e2e8f0}
        .sa-tab.is-shift{min-width:6.25rem;justify-content:center;border-color:#fecaca}
        .sa-tab.is-shift.is-active{background:#fff;color:#dc2626;font-weight:800;padding-top:.55rem;padding-bottom:.55rem;margin-bottom:-1px;z-index:2;box-shadow:inset 0 3px 0 #dc2626}
        .sa-tab.is-shift.is-active .sa-badge{background:#fef2f2;color:#dc2626;border-color:#fecaca}
        .sa-tab.is-line{min-width:3.5rem;justify-content:center;padding:.45rem .65rem;border-color:#c7d2fe}
        .sa-tab.is-line.is-active{background:#fff;color:#4f46e5;font-weight:800;margin-bottom:-1px;z-index:2;box-shadow:inset 0 3px 0 #4f46e5;padding-top:.55rem;padding-bottom:.55rem}
        .sa-tab.is-line.is-active .sa-badge{background:#eef2ff;color:#4f46e5;border-color:#c7d2fe}
    </style>

    @php
        $isLineSelected = ($selectedLine !== 'all' && in_array($selectedLine, $lineOptions, true));
    @endphp

    <div>
        <div class="sa-tabs-wrap select-none">
            <div class="sa-tabs-shift-card">
                <div class="sa-tabs-shift-title"><span>Master Mesin</span></div>
                <div class="sa-tabs-group">
                    <a href="{{ route('sub_assy.machines.index', ['line' => 'all', 'q' => $search]) }}"
                       class="sa-tab is-shift {{ !$isLineSelected ? 'is-active' : '' }}">
                        <span>Semua</span>
                        <span class="sa-badge">{{ number_format($totalAll, 0, ',', '.') }}</span>
                    </a>
                </div>
            </div>

            <div class="sa-tabs-line-card">
                <div class="sa-tabs-line-title"><span>Master Mesin Sub Assy (Line 1, 1-CO – 14)</span></div>
                <div class="sa-tabs-group">
                    @foreach ($lineOptions as $opt)
                        @php $isActive = ((string)$selectedLine === (string)$opt); @endphp
                        <a href="{{ route('sub_assy.machines.index', ['line' => $opt, 'q' => $search]) }}"
                           class="sa-tab is-line {{ $isActive ? 'is-active' : '' }}">
                            <span>L{{ $opt }}</span>
                            <span class="sa-badge">{{ number_format($lineCounts[$opt] ?? 0, 0, ',', '.') }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="bg-white rounded-b-2xl rounded-tr-2xl border {{ $isLineSelected ? 'border-indigo-200' : 'border-slate-200' }} shadow-sm overflow-hidden relative z-0" style="border-top-left-radius:0">
            <form method="GET" action="{{ route('sub_assy.machines.index') }}" class="px-5 py-3 border-b border-slate-100 flex flex-wrap items-center gap-2 bg-white">
                <input type="hidden" name="line" value="{{ $selectedLine }}">
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama mesin..."
                       class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs w-56 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold hover:bg-slate-900">Filter</button>
                @if ($search !== '')
                    <a href="{{ route('sub_assy.machines.index', ['line' => $selectedLine]) }}" class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200">Reset</a>
                @endif
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                            <th class="px-4 py-3 w-14 text-center">No</th>
                            <th class="px-4 py-3 w-24">Line</th>
                            <th class="px-4 py-3 w-52">Nama Mesin</th>
                            <th class="px-4 py-3">Kapabilitas Item</th>
                            <th class="px-4 py-3 w-48 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($machines as $idx => $machine)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-4 py-2.5 text-center text-slate-400 font-semibold">{{ $idx + 1 }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-bold text-[11px]">
                                        Line {{ $machine->line_raw ?: ($machine->line_number ?? '-') }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 font-bold text-slate-800">{{ $machine->nama_mesin }}</td>
                                <td class="px-4 py-2.5">
                                    @if ($machine->items->isEmpty())
                                        <span class="text-slate-400 italic">Belum ada kapabilitas item</span>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($machine->items->take(6) as $it)
                                                <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[11px] font-semibold">{{ $it->nama_item }}</span>
                                            @endforeach
                                            @if ($machine->items->count() > 6)
                                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-bold">+{{ $machine->items->count() - 6 }} lainnya</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                onclick='openCapModal(@json($machine), @json($machine->items->pluck("id")))'
                                                class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-semibold text-[11px]">
                                            Kapabilitas ({{ $machine->items->count() }})
                                        </button>
                                        <button type="button"
                                                onclick='openEditMachineModal(@json($machine))'
                                                class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 font-semibold text-[11px]">
                                            Edit
                                        </button>
                                        <button type="button"
                                                onclick="deleteMachine({{ $machine->id }}, @json($machine->nama_mesin))"
                                                class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-[11px]">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-slate-400 text-xs">
                                    Belum ada data mesin untuk filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Hidden Delete Form --}}
<form id="deleteMachineForm" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

{{-- Add / Edit Machine Modal --}}
<div id="machineModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="machineModalTitle" class="text-sm font-extrabold text-slate-800">Tambah Mesin</h3>
            <button type="button" onclick="closeMachineModal()" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form id="machineForm" method="POST" action="{{ route('sub_assy.machines.store') }}" class="p-5 space-y-3.5 text-xs">
            @csrf
            <input type="hidden" name="_method" id="machineFormMethod" value="POST">

            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Mesin</label>
                <input type="text" name="nama_mesin" id="modalNamaMesin" required maxlength="100"
                       class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Line</label>
                <select name="line_raw" id="modalMachineLine" required
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                    @foreach ($lineOptions as $opt)
                        <option value="{{ $opt }}" {{ (string)$selectedLine === (string)$opt ? 'selected' : '' }}>Line {{ $opt }}</option>
                    @endforeach
                </select>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeMachineModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Capabilities Modal --}}
<div id="capModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="capModalTitle" class="text-sm font-extrabold text-slate-800">Atur Kapabilitas Item</h3>
            <button type="button" onclick="closeCapModal()" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form id="capForm" method="POST" class="p-5 space-y-3 text-xs">
            @csrf
            <div id="capChecklist" class="max-h-72 overflow-y-auto border border-slate-200 rounded-xl p-3 space-y-1.5"></div>
            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeCapModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-bold hover:bg-indigo-700">Simpan Kapabilitas</button>
            </div>
        </form>
    </div>
</div>

<script>
const itemsByLine = @json($allItemsByLine);

function openAddMachineModal() {
    document.getElementById('machineModalTitle').textContent = 'Tambah Mesin Sub Assy';
    document.getElementById('machineForm').action = "{{ route('sub_assy.machines.store') }}";
    document.getElementById('machineFormMethod').value = 'POST';
    document.getElementById('modalNamaMesin').value = '';
    document.getElementById('machineModal').classList.remove('hidden');
}

function openEditMachineModal(m) {
    document.getElementById('machineModalTitle').textContent = 'Edit Mesin Sub Assy';
    document.getElementById('machineForm').action = "{{ url('/sub-assy/machines') }}/" + m.id;
    document.getElementById('machineFormMethod').value = 'PUT';
    document.getElementById('modalNamaMesin').value = m.nama_mesin;
    document.getElementById('modalMachineLine').value = m.line_raw || '1';
    document.getElementById('machineModal').classList.remove('hidden');
}

function closeMachineModal() {
    document.getElementById('machineModal').classList.add('hidden');
}

function deleteMachine(id, nama) {
    if (!confirm(`Hapus mesin "${nama}"?`)) return;
    const form = document.getElementById('deleteMachineForm');
    form.action = "{{ url('/sub-assy/machines') }}/" + id;
    form.submit();
}

function openCapModal(machine, selectedIds) {
    document.getElementById('capModalTitle').textContent = `Kapabilitas Item — ${machine.nama_mesin} (Line ${machine.line_raw || '-'})`;
    document.getElementById('capForm').action = "{{ url('/sub-assy/machines') }}/" + machine.id + "/capabilities";
    const list = itemsByLine[machine.line_raw] || [];
    const container = document.getElementById('capChecklist');
    if (list.length === 0) {
        container.innerHTML = '<p class="text-slate-400 italic">Tidak ada item terdaftar di Line ini.</p>';
    } else {
        container.innerHTML = list.map(it => {
            const checked = selectedIds.includes(it.id) ? 'checked' : '';
            return `<label class="flex items-center gap-2 p-1.5 rounded-lg hover:bg-slate-50 cursor-pointer">
                <input type="checkbox" name="item_ids[]" value="${it.id}" ${checked} class="rounded border-slate-300 text-indigo-600">
                <span class="font-semibold text-slate-700">${it.nama_item}</span>
            </label>`;
        }).join('');
    }
    document.getElementById('capModal').classList.remove('hidden');
}

function closeCapModal() {
    document.getElementById('capModal').classList.add('hidden');
}
</script>
@endsection
