@extends('layouts.ppc')
@section('title', 'Sub Assy - Production Plan')

@section('content')
<div class="space-y-5">

    @if(session('success'))
    <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold flex items-center justify-between">
        <span>{{ session('success') }}</span>
    </div>
    @endif
    @if(session('error'))
    <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-bold flex items-center justify-between">
        <span>{{ session('error') }}</span>
    </div>
    @endif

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
                <span id="summaryTotalShift1" class="text-2xl font-black text-slate-800 tracking-tight">{{ number_format($totalShift1, 0, ',', '.') }}</span>
                <span class="text-xs font-semibold text-slate-400">pcs</span>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 px-5 py-4 shadow-sm">
            <p class="text-[11px] font-semibold text-slate-500">Total Shift 2</p>
            <div class="mt-1.5 flex items-baseline gap-1.5">
                <span id="summaryTotalShift2" class="text-2xl font-black text-slate-800 tracking-tight">{{ number_format($totalShift2, 0, ',', '.') }}</span>
                <span class="text-xs font-semibold text-slate-400">pcs</span>
            </div>
        </div>

        <div class="bg-red-50/70 rounded-2xl border border-red-200 px-5 py-4 shadow-sm">
            <p class="text-[11px] font-semibold text-red-600">Total (Shift 1 + Shift 2)</p>
            <div class="mt-1.5 flex items-baseline gap-1.5">
                <span id="summaryTotalCombined" class="text-2xl font-black text-red-600 tracking-tight">{{ number_format($totalCombined, 0, ',', '.') }}</span>
                <span class="text-xs font-semibold text-red-400">pcs</span>
            </div>
        </div>
    </div>

    {{-- Attached Folder Tabs + Table Wrapper --}}
    <div>
        {{-- Folder Tabs Bar (Attached style maintained, with card highlight on Line 1-14) --}}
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
            .sa-tab{position:relative;display:flex;align-items:center;gap:.45rem;white-space:nowrap;padding:.45rem .85rem;font-size:.75rem;font-weight:600;color:#64748b;background:rgba(255,255,255,.7);border:1px solid #e2e8f0;border-left-width:0;border-bottom:0;transition:all .15s ease;cursor:pointer}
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
            $shiftTabs = [
                ['key' => 'shift_1', 'label' => 'Shift 1', 'count' => $totalShift1],
                ['key' => 'shift_2', 'label' => 'Shift 2', 'count' => $totalShift2],
            ];
            $isLineTab = str_starts_with($activeTab, 'line_');
            $activeLineNo = $isLineTab ? str_replace('line_', '', $activeTab) : null;
        @endphp
        <div class="sa-tabs-wrap select-none" id="subAssyTabs">
            <div class="sa-tabs-shift-card">
                <div class="sa-tabs-shift-title">
                    <span>QTY PPC</span>
                </div>
                <div class="sa-tabs-group">
                    @foreach($shiftTabs as $tab)
                        @php $isActive = ($activeTab === $tab['key']); @endphp
                        <button type="button"
                            data-tab="{{ $tab['key'] }}"
                            onclick="selectSubAssyTab('{{ $tab['key'] }}')"
                            class="sub-assy-tab sa-tab is-shift focus:outline-none {{ $isActive ? 'is-active' : '' }}">
                            <span>{{ $tab['label'] }}</span>
                            <span class="sa-badge" id="tabBadge-{{ $tab['key'] }}">{{ number_format($tab['count'], 0, ',', '.') }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="sa-tabs-line-card">
                <div class="sa-tabs-line-title">
                    <span>Resume Plan &amp; Produksi (Line 1, 1-CO – 14)</span>
                </div>
                <div class="sa-tabs-group">
                    @foreach($lineCounts as $lineNo => $cnt)
                        @php
                            $tabKey = 'line_' . $lineNo;
                            $isActive = ($activeTab === $tabKey);
                        @endphp
                        <button type="button"
                            data-tab="{{ $tabKey }}"
                            onclick="selectSubAssyTab('{{ $tabKey }}')"
                            class="sub-assy-tab sa-tab is-line focus:outline-none {{ $isActive ? 'is-active' : '' }}">
                            <span>L{{ $lineNo }}</span>
                            <span class="sa-badge" id="tabBadge-{{ $tabKey }}">{{ number_format($cnt, 0, ',', '.') }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Table Card (Directly attached under active tab) --}}
        <div class="bg-white rounded-b-2xl rounded-tr-2xl border {{ $isLineTab ? 'border-indigo-200' : 'border-slate-200' }} shadow-sm overflow-hidden relative z-0" style="border-top-left-radius:0">
            @if($isLineTab)
            <div class="px-4 py-2.5 bg-indigo-50/70 border-b border-indigo-100 flex items-center justify-between flex-wrap gap-2">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md bg-indigo-600 text-white text-[10px] font-black uppercase tracking-wider">Line {{ $activeLineNo }}</span>
                    <span class="text-xs font-extrabold text-indigo-900">Resume Plan &amp; Actual Produksi</span>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-bold text-indigo-700">
                    <span>Item: <strong>{{ $items->total() }}</strong></span>
                    <span class="text-indigo-300">&bull;</span>
                    <span>Total Plan: <strong>{{ number_format($lineCounts[$activeLineNo] ?? 0, 0, ',', '.') }} pcs</strong></span>
                </div>
            </div>
            @endif
            <div class="overflow-x-auto">
                @if($isLineTab)
                <table class="min-w-full border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50/70">
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-10">NO</th>
                            <th rowspan="2" class="px-3 py-2.5 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">ITEM</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-red-600 uppercase tracking-wider bg-red-50/60 whitespace-nowrap">QTY DAY</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">MC</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">TOTAL SPOT</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider leading-tight">ACTUAL SPOT<br>COUNTER MESIN</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">CT SEC</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">ADD PROCESS</th>
                            <th colspan="2" class="px-3 py-1.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">TPT</th>
                            <th rowspan="2" class="px-3 py-2.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">MP</th>
                            <th colspan="2" class="px-3 py-1.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">PLAN</th>
                            <th colspan="4" class="px-3 py-1.5 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">ACTUAL</th>
                        </tr>
                        <tr class="border-b border-slate-200 bg-slate-50/70">
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">MNT</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">JAM</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">START</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">FINISH</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">START</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">FINISH</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">TPT</th>
                            <th class="px-2.5 py-1.5 text-center text-[9px] font-bold text-slate-400 uppercase tracking-wider">QTY</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($items as $idx => $row)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-400">{{ ($items->firstItem() ?? 1) + $idx }}</td>
                                <td class="px-3 py-2.5 text-xs font-semibold text-slate-700 whitespace-nowrap">{{ $row->job_no_delivery ?? '-' }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-extrabold text-slate-800 bg-red-50/40">{{ number_format($row->total ?? $row->qty_day ?? 0, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->mc ?? '-' }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600 whitespace-nowrap">{{ $row->total_spot ?? $row->customer ?? '-' }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->actual_spot ?? 0 }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->ct_sec ?? '-' }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->add_process ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->tpt_mnt ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->tpt_jam ?? '-' }}</td>
                                <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->mp ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->plan_start ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->plan_finish ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->actual_start ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->actual_finish ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->actual_tpt ?? '-' }}</td>
                                <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-500">{{ $row->actual_qty ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="17" class="px-6 py-16 text-center">
                                    <div class="flex flex-col items-center justify-center gap-2.5">
                                        <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                        </div>
                                        <p class="text-sm font-bold text-slate-500">Menunggu schedule dari Admin Sub Assy</p>
                                        <p class="text-xs text-slate-400">Data Line 1–14 akan tampil otomatis setelah <span class="font-semibold text-slate-600">Admin Sub Assy</span> menyusun atau meng-import schedule.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                @else
                <table class="min-w-full border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50/70">
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-12">NO</th>
                            <th class="px-4 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider">JOB NO DELIVERY</th>
                            <th class="px-3 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-28">
                                @php $nextSort = ($sort ?? 'excel') === 'line' ? 'excel' : 'line'; @endphp
                                <a href="{{ route('ppc.planning.sub_assy', array_merge(request()->except('page'), ['sort' => $nextSort])) }}"
                                   class="inline-flex items-center gap-1 hover:text-red-600 transition-colors"
                                   title="{{ ($sort ?? 'excel') === 'line' ? 'Urut Line 1–14 (klik untuk Urutan Excel)' : 'Urutan Excel (klik untuk Urut Line 1–14)' }}">
                                    <span>LINE</span>
                                    <span class="text-[9px] font-extrabold {{ ($sort ?? 'excel') === 'line' ? 'text-red-600' : 'text-slate-400' }}">
                                        {{ ($sort ?? 'excel') === 'line' ? '1–14 ↑' : 'Excel' }}
                                    </span>
                                </a>
                            </th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-red-600 uppercase tracking-wider bg-red-50/80 w-32" title="Klik angka untuk mengedit Total">
                                <span class="inline-flex items-center gap-1">
                                    <span>Total</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 13l6.586-6.586a2 2 0 112.828 2.828L11.828 15.828a2 2 0 01-1.414.586H8v-2.414a2 2 0 01.586-1.414z"/></svg>
                                </span>
                            </th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-24">QTY/PLT</th>
                            <th class="px-4 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider">CUSTOMER</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-24">STOCK</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-24">QTY/DAY</th>
                            <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider w-32">STRANGE STOCK</th>
                            <th class="px-4 py-3 text-left text-[10px] font-bold text-amber-700 uppercase tracking-wider bg-amber-50/70 min-w-[180px]" title="Klik untuk mengedit Keterangan">
                                <span class="inline-flex items-center gap-1">
                                    <span>KETERANGAN</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 13l6.586-6.586a2 2 0 112.828 2.828L11.828 15.828a2 2 0 01-1.414.586H8v-2.414a2 2 0 01.586-1.414z"/></svg>
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($items as $idx => $row)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-400">{{ ($items->firstItem() ?? 1) + $idx }}</td>
                                <td class="px-4 py-2.5 text-xs font-semibold text-slate-700">{{ $row->job_no_delivery ?? '-' }}</td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-bold">{{ $row->line_raw ?? '-' }}</span>
                                </td>
                                <td class="px-2 py-1.5 text-center bg-red-50/40">
                                    <input type="number" min="0" value="{{ (int) ($row->total ?? 0) }}"
                                        data-id="{{ $row->id }}" data-field="total" data-orig="{{ (int) ($row->total ?? 0) }}"
                                        onblur="saveSubAssyInline(this)"
                                        onkeydown="if(event.key==='Enter'){this.blur();}"
                                        class="w-24 text-center text-xs font-extrabold text-slate-800 bg-white/80 hover:bg-white focus:bg-white border border-dashed border-red-300 focus:border-red-500 rounded-lg px-2 py-1 outline-none transition-all">
                                </td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->qty_plt ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-xs font-medium text-slate-600">{{ $row->customer ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->stock ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->qty_day ?? 0 }}</td>
                                <td class="px-4 py-2.5 text-center text-xs font-medium text-slate-600">{{ $row->strange_stock ?? '-' }}</td>
                                <td class="px-2 py-1.5 bg-amber-50/30">
                                    <input type="text" value="{{ $row->keterangan ?? '' }}" placeholder="Tambah keterangan..."
                                        data-id="{{ $row->id }}" data-field="keterangan" data-orig="{{ $row->keterangan ?? '' }}"
                                        onblur="saveSubAssyInline(this)"
                                        onkeydown="if(event.key==='Enter'){this.blur();}"
                                        class="w-full text-xs font-medium text-slate-700 placeholder:text-slate-300 bg-white/80 hover:bg-white focus:bg-white border border-dashed border-amber-300 focus:border-amber-500 rounded-lg px-2.5 py-1 outline-none transition-all">
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-6 py-16 text-center">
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
                @endif
            </div>

            {{-- Table Footer --}}
            <div class="px-5 py-3 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between text-xs text-slate-400">
                <span>Menampilkan {{ $items->count() }} dari {{ $items->total() }} item</span>
                @if($items->total() > 20)
                <div class="flex items-center gap-1 font-semibold">
                    @if($items->onFirstPage())
                        <span class="px-2 py-1 rounded text-slate-300 cursor-not-allowed">&lsaquo;</span>
                    @else
                        <a href="{{ $items->previousPageUrl() }}" class="px-2 py-1 rounded bg-white border border-slate-200 text-slate-600 hover:bg-slate-100">&lsaquo;</a>
                    @endif

                    @for($p = 1; $p <= $items->lastPage(); $p++)
                        @if($p === $items->currentPage())
                            <span class="px-2.5 py-1 rounded bg-red-600 text-white font-bold">{{ $p }}</span>
                        @else
                            <a href="{{ $items->url($p) }}" class="px-2.5 py-1 rounded bg-white border border-slate-200 text-slate-600 hover:bg-slate-100">{{ $p }}</a>
                        @endif
                    @endfor

                    @if($items->hasMorePages())
                        <a href="{{ $items->nextPageUrl() }}" class="px-2 py-1 rounded bg-white border border-slate-200 text-slate-600 hover:bg-slate-100">&rsaquo;</a>
                    @else
                        <span class="px-2 py-1 rounded text-slate-300 cursor-not-allowed">&rsaquo;</span>
                    @endif
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Modal Import Excel Sub Assy --}}
<div id="subAssyImportModal" class="fixed inset-0 z-[99999] hidden items-center justify-center p-4">
    <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="closeSubAssyImportModal()"></div>
    <div class="relative w-full max-w-md mx-auto bg-white rounded-3xl shadow-2xl border border-slate-100 overflow-hidden">
        <div class="px-6 py-5 flex items-center justify-between border-b border-slate-100">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Import Excel QTY Sub Assy</h2>
                <p class="text-[11px] font-semibold text-slate-400 mt-0.5">Sheet QTY PPC &middot; Acuan Shift 1 &amp; Shift 2</p>
            </div>
            <button type="button" id="subAssyImportCloseBtn" onclick="closeSubAssyImportModal()" class="w-8 h-8 rounded-xl border border-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form id="subAssyImportForm" action="{{ route('ppc.planning.sub_assy.import') }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="import_mode" value="qty_only">
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Tanggal Plan</label>
                <input type="date" name="plan_date" value="{{ $selectedDate }}" required
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">File Excel (.xlsx / .xls / .csv)</label>
                <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-red-50 file:text-red-600 hover:file:bg-red-100 cursor-pointer">
                <p class="text-[10px] text-slate-400 mt-1.5">Otomatis membaca sheet <strong>QTY PPC</strong> untuk acuan Shift 1 &amp; Shift 2.</p>
            </div>
            <div class="flex items-center gap-2.5 pt-2">
                <button type="button" id="subAssyImportCancelBtn" onclick="closeSubAssyImportModal()" class="flex-1 px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Batal
                </button>
                <button type="submit" id="subAssyImportSubmitBtn" class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold shadow-sm shadow-red-200 transition-colors disabled:opacity-60 disabled:cursor-not-allowed">
                    <span>Import Sekarang</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
function selectSubAssyTab(tabKey) {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabKey);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

async function saveSubAssyInline(input) {
    const val = input.value;
    if (val === input.dataset.orig) return;

    const id = input.dataset.id;
    const field = input.dataset.field;
    const activeTab = @json($activeTab);
    const url = @json(url('/ppc/planning/sub-assy')) + '/' + id;

    const payload = { tab: activeTab };
    payload[field] = field === 'total' ? Math.max(0, parseInt(val || '0', 10)) : val;

    input.disabled = true;
    try {
        const res = await fetch(url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify(payload),
        });
        if (!res.ok) throw new Error('Gagal menyimpan');
        const data = await res.json();
        input.dataset.orig = String(payload[field]);

        // Flash border hijau tanda tersimpan
        input.classList.add('!border-emerald-500', '!bg-emerald-50');
        setTimeout(() => input.classList.remove('!border-emerald-500', '!bg-emerald-50'), 900);

        const fmt = n => Number(n || 0).toLocaleString('id-ID');
        const s1El = document.getElementById('summaryTotalShift1');
        const s2El = document.getElementById('summaryTotalShift2');
        const scEl = document.getElementById('summaryTotalCombined');
        const b1El = document.getElementById('tabBadge-shift_1');
        const b2El = document.getElementById('tabBadge-shift_2');
        if (s1El) s1El.textContent = fmt(data.total_shift_1);
        if (s2El) s2El.textContent = fmt(data.total_shift_2);
        if (scEl) scEl.textContent = fmt(data.total_combined);
        if (b1El) b1El.textContent = fmt(data.total_shift_1);
        if (b2El) b2El.textContent = fmt(data.total_shift_2);
    } catch (e) {
        input.value = input.dataset.orig;
        alert('Gagal menyimpan perubahan: ' + e.message);
    } finally {
        input.disabled = false;
    }
}

function openSubAssyImportModal() {
    const m = document.getElementById('subAssyImportModal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
}
function closeSubAssyImportModal() {
    if (window.subAssyImporting) return;
    const m = document.getElementById('subAssyImportModal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
}

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('subAssyImportForm');
    if (!form) return;
    form.addEventListener('submit', function (e) {
        if (window.subAssyImporting) {
            e.preventDefault();
            return;
        }
        window.subAssyImporting = true;
        const submitBtn = document.getElementById('subAssyImportSubmitBtn');
        const cancelBtn = document.getElementById('subAssyImportCancelBtn');
        const closeBtn = document.getElementById('subAssyImportCloseBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<svg class="animate-spin w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg><span>Mengimport...</span>';
        }
        if (cancelBtn) cancelBtn.disabled = true;
        if (closeBtn) closeBtn.disabled = true;
    });
});
</script>
@endsection
