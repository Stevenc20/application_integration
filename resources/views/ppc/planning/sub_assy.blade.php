@extends('layouts.ppc')
@section('title', 'Sub Assy - Production Plan')

@section('content')
<div class="space-y-5">

    {{-- Top Header Bar --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-800 tracking-tight">Sub Assy</h1>
            <p class="text-xs font-medium text-slate-400 mt-0.5">Production Plan &middot; QTY Per Item</p>
        </div>

        <div class="flex items-center gap-2.5">
            {{-- Date Selector --}}
            <form method="GET" action="{{ route('ppc.planning.sub_assy') }}" id="subAssyDateForm" class="relative">
                <input type="hidden" name="tab" id="dateFormTab" value="{{ $activeTab }}">
                <div class="flex items-center bg-white border border-slate-200 rounded-xl px-3.5 py-2 shadow-sm hover:border-slate-300 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-500 mr-2 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <input type="date" name="date" value="{{ $selectedDate }}"
                        onchange="document.getElementById('subAssyDateForm').submit()"
                        class="text-xs font-semibold text-slate-700 bg-transparent border-0 focus:ring-0 focus:outline-none p-0 cursor-pointer">
                </div>
            </form>

            {{-- Import Button --}}
            <button type="button" onclick="openSubAssyImportModal()"
                class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold shadow-sm shadow-red-200 transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                <span>Import</span>
            </button>
        </div>
    </div>

    {{-- Summary Cards (3 Cards) --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 max-w-2xl">
        <div class="bg-white rounded-2xl border border-slate-200/80 px-5 py-4 shadow-sm">
            <p class="text-[11px] font-semibold text-slate-500">Total Shift 1</p>
            <div class="mt-1.5 flex items-baseline gap-1.5">
                <span class="text-2xl font-black text-slate-800 tracking-tight">{{ number_format($totalShift1, 0, ',', '.') }}</span>
                <span class="text-xs font-semibold text-slate-400">pcs</span>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 px-5 py-4 shadow-sm">
            <p class="text-[11px] font-semibold text-slate-500">Total Shift 2</p>
            <div class="mt-1.5 flex items-baseline gap-1.5">
                <span class="text-2xl font-black text-slate-800 tracking-tight">{{ number_format($totalShift2, 0, ',', '.') }}</span>
                <span class="text-xs font-semibold text-slate-400">pcs</span>
            </div>
        </div>

        <div class="bg-red-50/70 rounded-2xl border border-red-200 px-5 py-4 shadow-sm">
            <p class="text-[11px] font-semibold text-red-600">Total (Shift 1 + Shift 2)</p>
            <div class="mt-1.5 flex items-baseline gap-1.5">
                <span class="text-2xl font-black text-red-600 tracking-tight">{{ number_format($totalCombined, 0, ',', '.') }}</span>
                <span class="text-xs font-semibold text-red-400">pcs</span>
            </div>
        </div>
    </div>

    {{-- Attached Folder Tabs + Table Wrapper --}}
    <div>
        {{-- Folder Tabs Bar (Active tab rises & merges with table, inactive tabs sit lower) --}}
        <div class="flex items-end gap-1.5 overflow-x-auto pt-1 px-0.5 select-none" id="subAssyTabs">
            @php
                $tabs = [
                    ['key' => 'shift_1', 'label' => 'Shift 1', 'count' => $totalShift1],
                    ['key' => 'shift_2', 'label' => 'Shift 2', 'count' => $totalShift2],
                ];
                foreach ($lineCounts as $lineNo => $cnt) {
                    $tabs[] = ['key' => 'line_' . $lineNo, 'label' => (string) $lineNo, 'count' => $cnt];
                }
            @endphp

            @foreach($tabs as $tab)
                @php $isActive = ($activeTab === $tab['key']); @endphp
                <button type="button"
                    data-tab="{{ $tab['key'] }}"
                    onclick="selectSubAssyTab('{{ $tab['key'] }}')"
                    class="sub-assy-tab flex items-center gap-2 whitespace-nowrap transition-all duration-150 focus:outline-none {{ $isActive
                        ? 'bg-white text-red-600 font-bold rounded-t-2xl border-t border-x border-slate-200 px-4 pt-3 pb-3 -mb-px z-10 shadow-[0_-2px_8px_rgba(15,23,42,0.04)]'
                        : 'bg-slate-200/80 text-slate-600 font-semibold rounded-t-xl border border-b-0 border-slate-200/90 px-3.5 py-2 mt-2 hover:bg-slate-200 hover:text-slate-800' }}">
                    <span class="text-xs">{{ $tab['label'] }}</span>
                    <span class="tab-badge px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isActive ? 'bg-red-50 text-red-600' : 'bg-white/90 text-slate-500' }}">
                        {{ number_format($tab['count'], 0, ',', '.') }}
                    </span>
                </button>
            @endforeach
        </div>

        {{-- Table Card (Directly attached under active tab) --}}
        <div class="bg-white rounded-b-2xl rounded-tr-2xl border border-slate-200 shadow-sm overflow-hidden relative z-0">
            <div class="overflow-x-auto">
                <table class="min-w-full border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50/70">
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-12">NO</th>
                            <th class="px-4 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider">JOB NO DELIVERY</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-red-600 uppercase tracking-wider bg-red-50/60 w-28">Total</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-24">QTY/PLT</th>
                            <th class="px-4 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider">CUSTOMER</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-24">STOCK</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-24">QTY/DAY</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-32">STRANGE STOCK</th>
                            <th class="px-4 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider">KETERANGAN</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($items as $idx => $row)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-400">{{ $idx + 1 }}</td>
                                <td class="px-4 py-2.5 text-xs font-semibold text-slate-700">{{ $row->job_no_delivery ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-extrabold text-slate-800 bg-red-50/40">{{ $row->total ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->qty_plt ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-xs font-medium text-slate-600">{{ $row->customer ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->stock ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->qty_day ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->strange_stock ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-xs font-medium text-slate-500">{{ $row->keterangan ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-6 py-16 text-center">
                                    <div class="flex flex-col items-center justify-center gap-2.5">
                                        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                        </div>
                                        <p class="text-sm font-bold text-slate-500">Belum ada data Sub Assy</p>
                                        <p class="text-xs text-slate-400">Data akan muncul di sini setelah file Excel di-import melalui tombol <span class="font-semibold text-red-600">Import</span>.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Table Footer --}}
            <div class="px-5 py-3 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between text-xs text-slate-400">
                <span>Menampilkan {{ $items->count() }} item</span>
                <div class="flex items-center gap-1.5 font-semibold">
                    <span class="px-2 py-1 rounded text-slate-300">&lsaquo;</span>
                    <span class="px-2.5 py-1 rounded bg-white border border-slate-200 text-slate-700">1</span>
                    <span class="px-2 py-1 rounded text-slate-300">&rsaquo;</span>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Placeholder Modal Import (akan disambungkan ke logika Excel pada tahap berikutnya) --}}
<div id="subAssyImportModal" class="fixed inset-0 z-[99999] hidden items-center justify-center p-4">
    <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="closeSubAssyImportModal()"></div>
    <div class="relative w-full max-w-md mx-auto bg-white rounded-3xl shadow-2xl border border-slate-100 overflow-hidden">
        <div class="px-6 py-5 flex items-center justify-between border-b border-slate-100">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Import Excel Sub Assy</h2>
                <p class="text-[11px] font-semibold text-slate-400 mt-0.5">Upload jadwal Sub Assy berdasarkan format Excel</p>
            </div>
            <button type="button" onclick="closeSubAssyImportModal()" class="w-8 h-8 rounded-xl border border-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-6 text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 flex items-center justify-center mx-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
            </div>
            <p class="text-sm font-bold text-slate-700">Siap dihubungkan ke Import Excel</p>
            <p class="text-xs text-slate-400">Struktur kolom & mapping Excel Sub Assy akan diaktifkan pada tahap berikutnya.</p>
            <div class="pt-2">
                <button type="button" onclick="closeSubAssyImportModal()" class="w-full px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition-colors">
                    Tutup
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
function selectSubAssyTab(tabKey) {
    const activeClasses = ['bg-white', 'text-red-600', 'font-bold', 'rounded-t-2xl', 'border-t', 'border-x', 'border-slate-200', 'px-4', 'pt-3', 'pb-3', '-mb-px', 'z-10', 'shadow-[0_-2px_8px_rgba(15,23,42,0.04)]'];
    const inactiveClasses = ['bg-slate-200/80', 'text-slate-600', 'font-semibold', 'rounded-t-xl', 'border', 'border-b-0', 'border-slate-200/90', 'px-3.5', 'py-2', 'mt-2', 'hover:bg-slate-200', 'hover:text-slate-800'];

    document.querySelectorAll('.sub-assy-tab').forEach(btn => {
        const badge = btn.querySelector('.tab-badge');
        const isTarget = btn.dataset.tab === tabKey;

        btn.classList.remove(...activeClasses, ...inactiveClasses);
        if (isTarget) {
            btn.classList.add(...activeClasses);
            if (badge) {
                badge.classList.remove('bg-white/90', 'text-slate-500');
                badge.classList.add('bg-red-50', 'text-red-600');
            }
        } else {
            btn.classList.add(...inactiveClasses);
            if (badge) {
                badge.classList.remove('bg-red-50', 'text-red-600');
                badge.classList.add('bg-white/90', 'text-slate-500');
            }
        }
    });

    const tabInput = document.getElementById('dateFormTab');
    if (tabInput) tabInput.value = tabKey;

    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabKey);
    window.history.replaceState({}, '', url);
}

function openSubAssyImportModal() {
    const m = document.getElementById('subAssyImportModal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
}
function closeSubAssyImportModal() {
    const m = document.getElementById('subAssyImportModal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
}
</script>
@endsection
