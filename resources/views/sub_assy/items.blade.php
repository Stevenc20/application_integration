@extends('layouts.supervisor')
@section('title', 'Master Data Item - Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen space-y-5">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-red-50 text-red-600 text-[10px] font-black uppercase tracking-widest">Sub Assy • Master Data</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-1">Master Data Item & Urutan Produksi (Line 1–14)</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Atur daftar item, tipe urutan (<strong>Sequential / Independent</strong>), dan kapasitas <strong>Palette</strong> per Line. Geser baris (drag &amp; drop) pada tab Line untuk mengatur urutan produksi.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('sub_assy.schedule') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold hover:bg-slate-50">
                ← Kembali ke Schedule
            </a>
            <button type="button" onclick="openAddModal()" class="px-4 py-2 rounded-xl bg-red-600 text-white text-xs font-bold hover:bg-red-700 shadow-sm">
                + Tambah Item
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

    {{-- Folder Tabs Bar (Sama seperti Schedule Sub Assy) --}}
    <style>
        .sa-tabs-wrap{display:flex;align-items:flex-end;gap:.5rem;overflow-x:auto;scrollbar-width:thin;scrollbar-color:#cbd5e1 transparent;position:relative;z-index:1;padding-bottom:2px}
        .sa-tabs-wrap::-webkit-scrollbar{height:6px}
        .sa-tabs-wrap::-webkit-scrollbar-track{background:transparent}
        .sa-tabs-wrap::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:9999px}
        .sa-tabs-wrap::-webkit-scrollbar-thumb:hover{background:#94a3b8}
        .sa-tabs-group{display:flex;align-items:flex-end;flex-shrink:0}
        .sa-tabs-shift-card{display:flex;flex-direction:column;flex-shrink:0;background:#fef2f2;border:1px solid #fecaca;border-bottom:0;border-top-left-radius:1rem;border-top-right-radius:1rem;padding:.3rem .35rem 0}
        .sa-tabs-shift-title{font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#dc2626;padding:0 .5rem .25rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
        .sa-tabs-line-card{display:flex;flex-direction:column;flex-shrink:0;background:#eef2ff;border:1px solid #c7d2fe;border-bottom:0;border-top-left-radius:1rem;border-top-right-radius:1rem;padding:.3rem .35rem 0}
        .sa-tabs-line-title{font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#4f46e5;padding:0 .5rem .25rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem}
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
                <div class="sa-tabs-shift-title">
                    <span>Master Item</span>
                </div>
                <div class="sa-tabs-group">
                    <a href="{{ route('sub_assy.items.index', ['line' => 'all', 'q' => $search, 'tipe' => $tipeFilter]) }}"
                       class="sa-tab is-shift {{ !$isLineSelected ? 'is-active' : '' }}">
                        <span>Semua</span>
                        <span class="sa-badge">{{ number_format($totalAll, 0, ',', '.') }}</span>
                    </a>
                </div>
            </div>

            <div class="sa-tabs-line-card">
                <div class="sa-tabs-line-title">
                    <span>Master Item Sub Assy (Line 1, 1-CO – 14)</span>
                </div>
                <div class="sa-tabs-group">
                    @foreach ($lineOptions as $opt)
                        @php $isActive = ((string)$selectedLine === (string)$opt); @endphp
                        <a href="{{ route('sub_assy.items.index', ['line' => $opt, 'q' => $search, 'tipe' => $tipeFilter]) }}"
                           class="sa-tab is-line {{ $isActive ? 'is-active' : '' }}">
                            <span>L{{ $opt }}</span>
                            <span class="sa-badge">{{ number_format($lineCounts[$opt] ?? 0, 0, ',', '.') }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Attached Card: Search + Inline Sequence Editor --}}
        <div class="bg-white rounded-b-2xl rounded-tr-2xl border {{ $isLineSelected ? 'border-indigo-200' : 'border-slate-200' }} shadow-sm overflow-hidden relative z-0" style="border-top-left-radius:0">
            @if($isLineSelected)
            <div class="px-4 py-2.5 bg-indigo-50/70 border-b border-indigo-100 flex items-center justify-between flex-wrap gap-2">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md bg-indigo-600 text-white text-[10px] font-black uppercase tracking-wider">Line {{ $selectedLine }}</span>
                    <span class="text-xs font-extrabold text-indigo-900">Master Item Line Sub Assy</span>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-bold text-indigo-700">
                    <span>Total Item: <strong>{{ $items->count() }}</strong></span>
                </div>
            </div>
            @endif

            {{-- Search & Filter --}}
            <form method="GET" action="{{ route('sub_assy.items.index') }}" class="px-5 py-3 border-b border-slate-100 flex flex-wrap items-center gap-2 bg-white">
                <input type="hidden" name="line" value="{{ $selectedLine }}">
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama item..."
                       class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs w-56 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <select name="tipe" class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="all" {{ $tipeFilter === 'all' ? 'selected' : '' }}>Semua Tipe Urutan</option>
                    <option value="sequential" {{ $tipeFilter === 'sequential' ? 'selected' : '' }}>Sequential</option>
                    <option value="independent" {{ $tipeFilter === 'independent' ? 'selected' : '' }}>Independent</option>
                </select>
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold hover:bg-slate-900">Filter</button>
                @if ($search !== '' || $tipeFilter !== 'all')
                    <a href="{{ route('sub_assy.items.index', ['line' => $selectedLine]) }}" class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200">Reset</a>
                @endif
            </form>

            {{-- Table + Inline Sequence Editor --}}
            <form method="POST" action="{{ route('sub_assy.items.sequence') }}">
                @csrf
                <div class="px-5 py-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 bg-slate-50/70">
                    <div class="text-xs text-slate-600 font-semibold flex items-center gap-2">
                        <span>Menampilkan <strong class="text-slate-900">{{ $items->count() }}</strong> item
                        @if ($isLineSelected)
                            di <strong class="text-indigo-600">Line {{ $selectedLine }}</strong>
                        @endif
                        </span>
                        @if ($isLineSelected && $items->count() > 1)
                            <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                ↕ Drag &amp; drop baris untuk ubah urutan
                            </span>
                        @endif
                        <span id="reorderToast" class="hidden px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                            ✓ Urutan tersimpan
                        </span>
                    </div>
                    @if ($items->count() > 0)
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 shadow-sm">
                            Simpan Tipe &amp; Palette
                        </button>
                    @endif
                </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                        @if ($isLineSelected)
                            <th class="px-2 py-3 w-10 text-center"></th>
                        @endif
                        <th class="px-4 py-3 w-14 text-center">No</th>
                        <th class="px-4 py-3 w-24">Line</th>
                        <th class="px-4 py-3">Nama Item</th>
                        <th class="px-4 py-3 w-40">Tipe Urutan</th>
                        <th class="px-4 py-3 w-28 text-center">Palette</th>
                        <th class="px-4 py-3 w-32 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="subAssyItemsTbody" class="divide-y divide-slate-100 text-xs">
                    @forelse ($items as $idx => $item)
                        <tr class="hover:bg-slate-50/80" data-id="{{ $item->id }}">
                            @if ($isLineSelected)
                                <td class="px-2 py-2.5 text-center text-slate-400 cursor-grab active:cursor-grabbing drag-handle select-none" title="Geser untuk ubah urutan">
                                    ⋮⋮
                                </td>
                            @endif
                            <td class="px-4 py-2.5 text-center text-slate-400 font-semibold row-no-cell">{{ $idx + 1 }}</td>
                            <td class="px-4 py-2.5">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-bold text-[11px]">
                                    Line {{ $item->line_raw ?: ($item->line_number ?? '-') }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 font-bold text-slate-800">
                                {{ $item->nama_item }}
                                @if ($item->is_wip)
                                    <span class="ml-1.5 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-extrabold">WIP</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5">
                                <select name="types[{{ $item->id }}]"
                                        class="px-2.5 py-1 rounded-lg border border-slate-200 text-xs font-semibold {{ $item->tipe_urutan === 'independent' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-blue-50 text-blue-800 border-blue-200' }}">
                                    <option value="sequential" {{ $item->tipe_urutan === 'sequential' ? 'selected' : '' }}>Sequential</option>
                                    <option value="independent" {{ $item->tipe_urutan === 'independent' ? 'selected' : '' }}>Independent</option>
                                </select>
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                <input type="number"
                                       name="palettes[{{ $item->id }}]"
                                       value="{{ $item->palette }}"
                                       min="0"
                                       class="w-20 px-2 py-1 text-center rounded-lg border border-slate-200 text-xs font-semibold">
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                            data-id="{{ $item->id }}"
                                            data-nama="{{ $item->nama_item }}"
                                            data-line="{{ $item->line_raw ?: ($item->line_number ?? '1') }}"
                                            data-palette="{{ $item->palette ?? 0 }}"
                                            data-tipe="{{ $item->tipe_urutan ?? 'sequential' }}"
                                            onclick="openEditModalFromBtn(this)"
                                            class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 font-semibold text-[11px] cursor-pointer">
                                        Edit
                                    </button>
                                    <button type="button"
                                            data-id="{{ $item->id }}"
                                            data-nama="{{ $item->nama_item }}"
                                            onclick="deleteItemFromBtn(this)"
                                            class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-[11px] cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isLineSelected ? 7 : 6 }}" class="px-4 py-10 text-center text-slate-400 text-xs">
                                Belum ada data item untuk filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
            </form>
        </div>
    </div>
</div>

{{-- Delete Confirmation Modal --}}
<div id="deleteConfirmModal" style="display: none; z-index: 9999;" onclick="if(event.target === this) closeDeleteModal()" class="fixed inset-0 bg-slate-900/50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-sm overflow-hidden">
        <div class="p-5 text-center space-y-3">
            <div class="w-12 h-12 mx-auto rounded-full bg-red-50 border border-red-200 flex items-center justify-center text-red-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
            </div>
            <div>
                <h3 class="text-sm font-extrabold text-slate-800">Hapus Item?</h3>
                <p class="text-xs text-slate-500 mt-1">
                    Apakah Anda yakin ingin menghapus item <strong id="deleteItemName" class="text-slate-800"></strong>? Tindakan ini tidak dapat dibatalkan.
                </p>
            </div>
            <div class="pt-2 flex justify-center gap-2 text-xs">
                <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200">Batal</button>
                <button type="button" onclick="confirmDeleteItem()" class="px-4 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700 shadow-sm">Ya, Hapus</button>
            </div>
        </div>
    </div>
</div>

{{-- Hidden Delete Form --}}
<form id="deleteItemForm" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

{{-- Add / Edit Modal --}}
<div id="itemModal" style="display: none; z-index: 9999;" onclick="if(event.target === this) closeModal()" class="fixed inset-0 bg-slate-900/50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="modalTitle" class="text-sm font-extrabold text-slate-800">Tambah Item</h3>
            <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form id="itemForm" method="POST" action="{{ route('sub_assy.items.store') }}" class="p-5 space-y-3.5 text-xs">
            @csrf
            <input type="hidden" name="_method" id="formMethod" value="POST">

            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Item</label>
                <input type="text" name="nama_item" id="modalNamaItem" required maxlength="100"
                       class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Line</label>
                    <select name="line_raw" id="modalLineRaw" required
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                        @foreach ($lineOptions as $opt)
                            <option value="{{ $opt }}" {{ (string)$selectedLine === (string)$opt ? 'selected' : '' }}>Line {{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Palette (Qty/Plt)</label>
                    <input type="number" name="palette" id="modalPalette" value="0" min="0"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Tipe Urutan</label>
                <select name="tipe_urutan" id="modalTipeUrutan"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                    <option value="sequential">Sequential</option>
                    <option value="independent">Independent</option>
                </select>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
@if ($isLineSelected)
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('subAssyItemsTbody');
    if (!tbody || typeof Sortable === 'undefined') return;
    Sortable.create(tbody, {
        handle: '.drag-handle',
        animation: 150,
        ghostClass: 'bg-indigo-50',
        onEnd: async function () {
            const rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
            const orderedIds = rows.map((tr, idx) => {
                const noCell = tr.querySelector('.row-no-cell');
                if (noCell) noCell.textContent = idx + 1;
                return parseInt(tr.dataset.id, 10);
            });
            try {
                const res = await fetch("{{ route('sub_assy.items.reorder') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ ordered_ids: orderedIds })
                });
                if (res.ok) {
                    const toast = document.getElementById('reorderToast');
                    if (toast) {
                        toast.classList.remove('hidden');
                        setTimeout(() => toast.classList.add('hidden'), 2000);
                    }
                }
            } catch (e) {
                console.error('Reorder failed:', e);
            }
        }
    });
});
@endif

function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Tambah Item Sub Assy';
    document.getElementById('itemForm').action = "{{ route('sub_assy.items.store') }}";
    document.getElementById('formMethod').value = 'POST';
    document.getElementById('modalNamaItem').value = '';
    document.getElementById('modalPalette').value = 0;
    document.getElementById('modalTipeUrutan').value = 'sequential';
    document.getElementById('itemModal').style.display = 'flex';
}

function openEditModalFromBtn(btn) {
    document.getElementById('modalTitle').textContent = 'Edit Item Sub Assy';
    document.getElementById('itemForm').action = "{{ url('/sub-assy/items') }}/" + btn.dataset.id;
    document.getElementById('formMethod').value = 'PUT';
    document.getElementById('modalNamaItem').value = btn.dataset.nama || '';
    document.getElementById('modalLineRaw').value = btn.dataset.line || '1';
    document.getElementById('modalPalette').value = btn.dataset.palette || 0;
    document.getElementById('modalTipeUrutan').value = btn.dataset.tipe || 'sequential';
    document.getElementById('itemModal').style.display = 'flex';
}

function closeModal() {
    document.getElementById('itemModal').style.display = 'none';
}

let pendingDeleteId = null;

function deleteItemFromBtn(btn) {
    pendingDeleteId = btn.dataset.id;
    document.getElementById('deleteItemName').textContent = btn.dataset.nama || '';
    document.getElementById('deleteConfirmModal').style.display = 'flex';
}

function closeDeleteModal() {
    pendingDeleteId = null;
    document.getElementById('deleteConfirmModal').style.display = 'none';
}

function confirmDeleteItem() {
    if (!pendingDeleteId) return;
    const form = document.getElementById('deleteItemForm');
    form.action = "{{ url('/sub-assy/items') }}/" + pendingDeleteId;
    form.submit();
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeModal();
        closeDeleteModal();
    }
});
</script>
@endsection
