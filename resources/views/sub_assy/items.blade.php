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
                Atur daftar item, <strong>Production Order</strong>, tipe urutan (<strong>Sequential / Independent</strong>), dan kapasitas <strong>Palette</strong> per Line.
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

    {{-- Line Tabs (All + Line 1-14) --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 space-y-3">
        <div class="flex flex-wrap gap-1.5">
            <a href="{{ route('sub_assy.items.index', ['line' => 'all', 'q' => $search, 'tipe' => $tipeFilter]) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-bold transition {{ $selectedLine === 'all' ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                Semua ({{ $totalAll }})
            </a>
            @for ($i = 1; $i <= 14; $i++)
                <a href="{{ route('sub_assy.items.index', ['line' => $i, 'q' => $search, 'tipe' => $tipeFilter]) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold transition {{ (string)$selectedLine === (string)$i ? 'bg-red-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    Line {{ $i }} <span class="opacity-75">({{ $lineCounts[$i] ?? 0 }})</span>
                </a>
            @endfor
        </div>

        {{-- Search & Filter --}}
        <form method="GET" action="{{ route('sub_assy.items.index') }}" class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
            <input type="hidden" name="line" value="{{ $selectedLine }}">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama item..."
                   class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs w-56 focus:outline-none focus:ring-2 focus:ring-red-500">
            <select name="tipe" class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-red-500">
                <option value="all" {{ $tipeFilter === 'all' ? 'selected' : '' }}>Semua Tipe Urutan</option>
                <option value="sequential" {{ $tipeFilter === 'sequential' ? 'selected' : '' }}>Sequential</option>
                <option value="independent" {{ $tipeFilter === 'independent' ? 'selected' : '' }}>Independent</option>
            </select>
            <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold hover:bg-slate-900">Filter</button>
            @if ($search !== '' || $tipeFilter !== 'all')
                <a href="{{ route('sub_assy.items.index', ['line' => $selectedLine]) }}" class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Table + Inline Sequence Editor --}}
    <form method="POST" action="{{ route('sub_assy.items.sequence') }}" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        @csrf
        <div class="px-5 py-3.5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 bg-slate-50/70">
            <div class="text-xs text-slate-600 font-semibold">
                Menampilkan <strong class="text-slate-900">{{ $items->count() }}</strong> item
                @if ($selectedLine !== 'all')
                    di <strong class="text-red-600">Line {{ $selectedLine }}</strong>
                @endif
            </div>
            @if ($items->count() > 0)
                <button type="submit" class="px-4 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 shadow-sm">
                    Simpan Perubahan Urutan
                </button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                        <th class="px-4 py-3 w-14 text-center">No</th>
                        <th class="px-4 py-3 w-24">Line</th>
                        <th class="px-4 py-3">Nama Item</th>
                        <th class="px-4 py-3 w-40">Tipe Urutan</th>
                        <th class="px-4 py-3 w-32 text-center">Urutan (Order)</th>
                        <th class="px-4 py-3 w-28 text-center">Palette</th>
                        <th class="px-4 py-3 w-32 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse ($items as $idx => $item)
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-4 py-2.5 text-center text-slate-400 font-semibold">{{ $idx + 1 }}</td>
                            <td class="px-4 py-2.5">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-bold text-[11px]">
                                    Line {{ $item->line_number ?? '-' }}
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
                                        onchange="toggleOrderInput(this, {{ $item->id }})"
                                        class="px-2.5 py-1 rounded-lg border border-slate-200 text-xs font-semibold {{ $item->tipe_urutan === 'independent' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-blue-50 text-blue-800 border-blue-200' }}">
                                    <option value="sequential" {{ $item->tipe_urutan === 'sequential' ? 'selected' : '' }}>Sequential</option>
                                    <option value="independent" {{ $item->tipe_urutan === 'independent' ? 'selected' : '' }}>Independent</option>
                                </select>
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                <input type="number"
                                       id="order-input-{{ $item->id }}"
                                       name="orders[{{ $item->id }}]"
                                       value="{{ $item->production_order }}"
                                       min="0"
                                       {{ $item->tipe_urutan === 'independent' ? 'disabled' : '' }}
                                       class="w-20 px-2 py-1 text-center rounded-lg border border-slate-200 text-xs font-bold disabled:bg-slate-100 disabled:text-slate-400">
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
                                            onclick='openEditModal(@json($item))'
                                            class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 font-semibold text-[11px]">
                                        Edit
                                    </button>
                                    <button type="button"
                                            onclick="deleteItem({{ $item->id }}, @json($item->nama_item))"
                                            class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-[11px]">
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-xs">
                                Belum ada data item untuk filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>

{{-- Hidden Delete Form --}}
<form id="deleteItemForm" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

{{-- Add / Edit Modal --}}
<div id="itemModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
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
                    <select name="line_number" id="modalLineNumber" required
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                        @for ($i = 1; $i <= 14; $i++)
                            <option value="{{ $i }}" {{ (string)$selectedLine === (string)$i ? 'selected' : '' }}>Line {{ $i }}</option>
                        @endfor
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Palette (Qty/Plt)</label>
                    <input type="number" name="palette" id="modalPalette" value="0" min="0"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tipe Urutan</label>
                    <select name="tipe_urutan" id="modalTipeUrutan" onchange="toggleModalOrder()"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500">
                        <option value="sequential">Sequential</option>
                        <option value="independent">Independent</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Urutan Produksi</label>
                    <input type="number" name="production_order" id="modalOrder" value="1" min="0"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500 disabled:bg-slate-100">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleOrderInput(selectEl, id) {
    const input = document.getElementById('order-input-' + id);
    if (!input) return;
    if (selectEl.value === 'independent') {
        input.value = 999;
        input.disabled = true;
    } else {
        input.disabled = false;
    }
}

function toggleModalOrder() {
    const tipe = document.getElementById('modalTipeUrutan').value;
    const ord = document.getElementById('modalOrder');
    if (tipe === 'independent') {
        ord.value = 999;
        ord.disabled = true;
    } else {
        ord.disabled = false;
    }
}

function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Tambah Item Sub Assy';
    document.getElementById('itemForm').action = "{{ route('sub_assy.items.store') }}";
    document.getElementById('formMethod').value = 'POST';
    document.getElementById('modalNamaItem').value = '';
    document.getElementById('modalPalette').value = 0;
    document.getElementById('modalTipeUrutan').value = 'sequential';
    document.getElementById('modalOrder').value = 1;
    toggleModalOrder();
    document.getElementById('itemModal').classList.remove('hidden');
}

function openEditModal(item) {
    document.getElementById('modalTitle').textContent = 'Edit Item Sub Assy';
    document.getElementById('itemForm').action = "{{ url('/sub-assy/items') }}/" + item.id;
    document.getElementById('formMethod').value = 'PUT';
    document.getElementById('modalNamaItem').value = item.nama_item;
    document.getElementById('modalLineNumber').value = item.line_number || 1;
    document.getElementById('modalPalette').value = item.palette || 0;
    document.getElementById('modalTipeUrutan').value = item.tipe_urutan || 'sequential';
    document.getElementById('modalOrder').value = item.production_order ?? 999;
    toggleModalOrder();
    document.getElementById('itemModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('itemModal').classList.add('hidden');
}

function deleteItem(id, nama) {
    if (!confirm(`Hapus item "${nama}"?`)) return;
    const form = document.getElementById('deleteItemForm');
    form.action = "{{ url('/sub-assy/items') }}/" + id;
    form.submit();
}
</script>
@endsection
