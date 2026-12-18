@extends('layouts.supervisor')
@section('title', 'Master Data Operasi - Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen space-y-5">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-red-50 text-red-600 text-[10px] font-black uppercase tracking-widest">Sub Assy • Master Data</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-1">Master Data Operasi, Cycle Time &amp; Pairing (Line 1, 1-CO – 14)</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Kelola urutan operasi, mesin, <strong>Cycle Time (detik)</strong>, serta aturan pairing (<strong>Match, WIP, Sync, Continuous</strong>).
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('sub_assy.machines.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold hover:bg-slate-50">
                Master Mesin
            </a>
            <button type="button" onclick="openAddOpModal()" class="px-4 py-2 rounded-xl bg-red-600 text-white text-xs font-bold hover:bg-red-700 shadow-sm">
                + Tambah Operasi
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
                <div class="sa-tabs-shift-title"><span>Master Operasi</span></div>
                <div class="sa-tabs-group">
                    <a href="{{ route('sub_assy.operations.index', ['line' => 'all', 'q' => $search, 'tipe_operasi' => $tipeFilter]) }}"
                       class="sa-tab is-shift {{ !$isLineSelected ? 'is-active' : '' }}">
                        <span>Semua</span>
                        <span class="sa-badge">{{ number_format($totalAll, 0, ',', '.') }}</span>
                    </a>
                </div>
            </div>

            <div class="sa-tabs-line-card">
                <div class="sa-tabs-line-title"><span>Master Operasi Sub Assy (Line 1, 1-CO – 14)</span></div>
                <div class="sa-tabs-group">
                    @foreach ($lineOptions as $opt)
                        @php $isActive = ((string)$selectedLine === (string)$opt); @endphp
                        <a href="{{ route('sub_assy.operations.index', ['line' => $opt, 'q' => $search, 'tipe_operasi' => $tipeFilter]) }}"
                           class="sa-tab is-line {{ $isActive ? 'is-active' : '' }}">
                            <span>L{{ $opt }}</span>
                            <span class="sa-badge">{{ number_format($lineCounts[$opt] ?? 0, 0, ',', '.') }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="bg-white rounded-b-2xl rounded-tr-2xl border {{ $isLineSelected ? 'border-indigo-200' : 'border-slate-200' }} shadow-sm overflow-hidden relative z-0" style="border-top-left-radius:0">
            <form method="GET" action="{{ route('sub_assy.operations.index') }}" class="px-5 py-3 border-b border-slate-100 flex flex-wrap items-center gap-2 bg-white">
                <input type="hidden" name="line" value="{{ $selectedLine }}">
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari item / mesin / operasi..."
                       class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs w-60 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <select name="tipe_operasi" class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="all" {{ $tipeFilter === 'all' ? 'selected' : '' }}>Semua Tipe Operasi</option>
                    @foreach ($tipeOperasiOptions as $to)
                        <option value="{{ $to }}" {{ $tipeFilter === $to ? 'selected' : '' }}>{{ strtoupper($to) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold hover:bg-slate-900">Filter</button>
                @if ($search !== '' || $tipeFilter !== 'all')
                    <a href="{{ route('sub_assy.operations.index', ['line' => $selectedLine]) }}" class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200">Reset</a>
                @endif
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                            <th class="px-4 py-3 w-12 text-center">No</th>
                            <th class="px-4 py-3 w-20">Line</th>
                            <th class="px-4 py-3">Item</th>
                            <th class="px-4 py-3">Mesin</th>
                            <th class="px-4 py-3 w-28">Tipe</th>
                            <th class="px-4 py-3 w-20 text-center">Urutan</th>
                            <th class="px-4 py-3 w-24 text-center">CT (dtk)</th>
                            <th class="px-4 py-3 w-44">Pairing / Gabungan</th>
                            <th class="px-4 py-3 w-32 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($operations as $idx => $op)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-4 py-2.5 text-center text-slate-400 font-semibold">{{ $idx + 1 }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-bold text-[11px]">
                                        L{{ $op->line_raw ?: ($op->line_number ?? '-') }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 font-bold text-slate-800">
                                    {{ $op->item->nama_item ?? '-' }}
                                    @if ($op->nama_operasi)
                                        <div class="text-[11px] font-normal text-slate-400">{{ $op->nama_operasi }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 font-semibold text-slate-700">{{ $op->machine->nama_mesin ?? '-' }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase {{ $op->tipe_operasi === 'manual' ? 'bg-slate-100 text-slate-700' : 'bg-purple-100 text-purple-700' }}">
                                        {{ $op->tipe_operasi }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-center font-bold text-slate-700">{{ $op->urutan_op }}</td>
                                <td class="px-4 py-2.5 text-center font-bold text-indigo-700">{{ rtrim(rtrim(number_format($op->cycle_time, 2, '.', ''), '0'), '.') }}</td>
                                <td class="px-4 py-2.5">
                                    <div class="flex flex-wrap gap-1">
                                        @if ($op->tipe_penggabungan_master !== 'standard')
                                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold uppercase">{{ $op->tipe_penggabungan_master }}</span>
                                        @endif
                                        @if ($op->pairing_wip)
                                            <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">WIP</span>
                                        @endif
                                        @if ($op->pairing_match)
                                            <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-bold">MATCH</span>
                                        @endif
                                        @if ($op->pairing_sync)
                                            <span class="px-1.5 py-0.5 rounded bg-cyan-100 text-cyan-800 text-[10px] font-bold">SYNC</span>
                                        @endif
                                        @if ($op->pairing_continuous)
                                            <span class="px-1.5 py-0.5 rounded bg-pink-100 text-pink-800 text-[10px] font-bold">CONT</span>
                                        @endif
                                        @if ($op->tipe_penggabungan_master === 'standard' && !$op->pairing_wip && !$op->pairing_match && !$op->pairing_sync && !$op->pairing_continuous)
                                            <span class="text-slate-400">Standard</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                onclick='openEditOpModal(@json($op))'
                                                class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 font-semibold text-[11px]">
                                            Edit
                                        </button>
                                        <button type="button"
                                                onclick="deleteOp({{ $op->id }})"
                                                class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-[11px]">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-10 text-center text-slate-400 text-xs">
                                    Belum ada data operasi untuk filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<form id="deleteOpForm" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

{{-- Add / Edit Operation Modal --}}
<div id="opModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="opModalTitle" class="text-sm font-extrabold text-slate-800">Tambah Operasi</h3>
            <button type="button" onclick="closeOpModal()" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form id="opForm" method="POST" action="{{ route('sub_assy.operations.store') }}" class="p-5 space-y-3 text-xs max-h-[80vh] overflow-y-auto">
            @csrf
            <input type="hidden" name="_method" id="opFormMethod" value="POST">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Line</label>
                    <select name="line_raw" id="opLine" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        @foreach ($lineOptions as $opt)
                            <option value="{{ $opt }}" {{ (string)$selectedLine === (string)$opt ? 'selected' : '' }}>Line {{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tipe Operasi</label>
                    <select name="tipe_operasi" id="opTipe" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        @foreach ($tipeOperasiOptions as $to)
                            <option value="{{ $to }}">{{ strtoupper($to) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Item</label>
                    <select name="sub_assy_item_id" id="opItem" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        @foreach ($items as $it)
                            <option value="{{ $it->id }}">[L{{ $it->line_raw ?: '-' }}] {{ $it->nama_item }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Mesin</label>
                    <select name="sub_assy_machine_id" id="opMachine" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        <option value="">-- Tanpa Mesin --</option>
                        @foreach ($machines as $m)
                            <option value="{{ $m->id }}">[L{{ $m->line_raw ?: '-' }}] {{ $m->nama_mesin }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Urutan Op</label>
                    <input type="number" name="urutan_op" id="opUrutan" value="10" min="0" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Cycle Time (dtk)</label>
                    <input type="number" step="0.01" name="cycle_time" id="opCt" value="0" min="0" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Add Proses</label>
                    <input type="number" step="0.01" name="add_proses" id="opAdd" value="480" min="0" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Tipe Penggabungan Master</label>
                <select name="tipe_penggabungan_master" id="opTipeGabung" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    @foreach ($pairingTypeOptions as $pt)
                        <option value="{{ $pt }}">{{ strtoupper($pt) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Pairing WIP</label>
                    <input type="text" name="pairing_wip" id="opWip" maxlength="50" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Pairing Match</label>
                    <input type="text" name="pairing_match" id="opMatch" maxlength="50" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Pairing Sync</label>
                    <input type="text" name="pairing_sync" id="opSync" maxlength="50" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Pairing Continuous</label>
                    <input type="text" name="pairing_continuous" id="opCont" maxlength="50" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeOpModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddOpModal() {
    document.getElementById('opModalTitle').textContent = 'Tambah Operasi Sub Assy';
    document.getElementById('opForm').action = "{{ route('sub_assy.operations.store') }}";
    document.getElementById('opFormMethod').value = 'POST';
    document.getElementById('opUrutan').value = 10;
    document.getElementById('opCt').value = 0;
    document.getElementById('opAdd').value = 480;
    document.getElementById('opTipeGabung').value = 'standard';
    document.getElementById('opWip').value = '';
    document.getElementById('opMatch').value = '';
    document.getElementById('opSync').value = '';
    document.getElementById('opCont').value = '';
    document.getElementById('opModal').classList.remove('hidden');
}

function openEditOpModal(op) {
    document.getElementById('opModalTitle').textContent = 'Edit Operasi Sub Assy';
    document.getElementById('opForm').action = "{{ url('/sub-assy/operations') }}/" + op.id;
    document.getElementById('opFormMethod').value = 'PUT';
    document.getElementById('opLine').value = op.line_raw || '1';
    document.getElementById('opTipe').value = op.tipe_operasi || 'manual';
    document.getElementById('opItem').value = op.sub_assy_item_id || '';
    document.getElementById('opMachine').value = op.sub_assy_machine_id || '';
    document.getElementById('opUrutan').value = op.urutan_op ?? 10;
    document.getElementById('opCt').value = op.cycle_time ?? 0;
    document.getElementById('opAdd').value = op.add_proses ?? 0;
    document.getElementById('opTipeGabung').value = op.tipe_penggabungan_master || 'standard';
    document.getElementById('opWip').value = op.pairing_wip || '';
    document.getElementById('opMatch').value = op.pairing_match || '';
    document.getElementById('opSync').value = op.pairing_sync || '';
    document.getElementById('opCont').value = op.pairing_continuous || '';
    document.getElementById('opModal').classList.remove('hidden');
}

function closeOpModal() {
    document.getElementById('opModal').classList.add('hidden');
}

function deleteOp(id) {
    if (!confirm('Hapus operasi ini?')) return;
    const form = document.getElementById('deleteOpForm');
    form.action = "{{ url('/sub-assy/operations') }}/" + id;
    form.submit();
}
</script>
@endsection
