@extends('layouts.supervisor')
@section('title', 'Schedule Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen">
    <div class="space-y-5">

        {{-- Top Header Bar --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-800 tracking-tight">Schedule Sub Assy</h1>
                <p class="text-xs font-medium text-slate-400 mt-0.5">Production Plan &middot; QTY Per Item</p>
            </div>

            <form method="GET" action="{{ route('sub_assy.schedule') }}" id="subAssySchedDateForm" class="relative">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div class="flex items-center bg-white border border-slate-200 rounded-xl px-3.5 py-2 shadow-sm hover:border-slate-300 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-500 mr-2 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <input type="date" name="date" value="{{ $selectedDate }}"
                        onchange="document.getElementById('subAssySchedDateForm').submit()"
                        class="text-xs font-semibold text-slate-700 bg-transparent border-0 focus:ring-0 focus:outline-none p-0 cursor-pointer">
                </div>
            </form>
        </div>

        {{-- Summary Cards --}}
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

        {{-- Auto Line Balancing Control Bar --}}
        @if (session('success'))
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-semibold">
                {{ session('success') }}
            </div>
        @endif
        <form method="POST" action="{{ route('sub_assy.schedule.generate') }}"
              class="bg-white rounded-2xl border border-slate-200 shadow-sm px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            @csrf
            <input type="hidden" name="tanggal" value="{{ $selectedDate }}">
            @if(str_starts_with($activeTab, 'line_'))
                <input type="hidden" name="line_raw" value="{{ str_replace('line_', '', $activeTab) }}">
            @endif
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <span class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 font-extrabold uppercase text-[10px] tracking-wider">Auto Line Balancing</span>
                <div class="flex items-center gap-1.5">
                    <span class="font-bold text-slate-600">Shift:</span>
                    <select name="shift" class="px-2.5 py-1 rounded-lg border border-slate-200 text-xs font-bold text-slate-700">
                        <option value="1" {{ ($ganttShift ?? 1) === 1 ? 'selected' : '' }}>Shift 1</option>
                        <option value="2" {{ ($ganttShift ?? 1) === 2 ? 'selected' : '' }}>Shift 2</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <span class="font-bold text-slate-600">Grup MP:</span>
                    @foreach(['A', 'B', 'C'] as $g)
                        <label class="inline-flex items-center gap-1 cursor-pointer font-semibold text-slate-700">
                            <input type="checkbox" name="groups[]" value="{{ $g }}" {{ $g === 'A' ? 'checked' : '' }} class="rounded border-slate-300 text-indigo-600">
                            <span>Grup {{ $g }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700 shadow-sm">
                ⚡ Generate Schedule dari Qty PPC {{ str_starts_with($activeTab, 'line_') ? '(Line ' . str_replace('line_', '', $activeTab) . ')' : '(Semua Line)' }}
            </button>
        </form>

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
            $shiftTabs = [
                ['key' => 'shift_1', 'label' => 'Shift 1', 'count' => $totalShift1],
                ['key' => 'shift_2', 'label' => 'Shift 2', 'count' => $totalShift2],
            ];
            $isLineTab = str_starts_with($activeTab, 'line_');
            $activeLineNo = $isLineTab ? str_replace('line_', '', $activeTab) : null;
        @endphp
        <div>
            <div class="sa-tabs-wrap select-none">
                <div class="sa-tabs-shift-card">
                    <div class="sa-tabs-shift-title">
                        <span>QTY PPC</span>
                    </div>
                    <div class="sa-tabs-group">
                        @foreach($shiftTabs as $tab)
                            @php $isActive = ($activeTab === $tab['key']); @endphp
                            <a href="{{ route('sub_assy.schedule', ['date' => $selectedDate, 'tab' => $tab['key']]) }}"
                               class="sa-tab is-shift {{ $isActive ? 'is-active' : '' }}">
                                <span>{{ $tab['label'] }}</span>
                                <span class="sa-badge">{{ number_format($tab['count'], 0, ',', '.') }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="sa-tabs-line-card">
                    <div class="sa-tabs-line-title">
                        <span>Schedule Sub Assy (Line 1, 1-CO – 14)</span>
                    </div>
                    <div class="sa-tabs-group">
                        @foreach($lineCounts as $lineNo => $cnt)
                            @php
                                $tabKey = 'line_' . $lineNo;
                                $isActive = ($activeTab === $tabKey);
                            @endphp
                            <a href="{{ route('sub_assy.schedule', ['date' => $selectedDate, 'tab' => $tabKey]) }}"
                               class="sa-tab is-line {{ $isActive ? 'is-active' : '' }}">
                                <span>L{{ $lineNo }}</span>
                                <span class="sa-badge">{{ number_format($cnt, 0, ',', '.') }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-b-2xl rounded-tr-2xl border {{ $isLineTab ? 'border-indigo-200' : 'border-slate-200' }} shadow-sm overflow-hidden relative z-0" style="border-top-left-radius:0">
                @if($isLineTab)
                <div class="px-4 py-2.5 bg-indigo-50/70 border-b border-indigo-100 flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md bg-indigo-600 text-white text-[10px] font-black uppercase tracking-wider">Line {{ $activeLineNo }}</span>
                        <span class="text-xs font-extrabold text-indigo-900">Schedule Line Sub Assy</span>
                        <div class="ml-2 inline-flex rounded-lg border border-indigo-200 bg-white p-0.5 text-[10px] font-bold">
                            <a href="{{ route('sub_assy.schedule', ['date' => $selectedDate, 'tab' => $activeTab, 'gantt_shift' => 1]) }}"
                               class="px-2 py-0.5 rounded-md {{ ($ganttShift ?? 1) === 1 ? 'bg-indigo-600 text-white' : 'text-indigo-700' }}">Shift 1</a>
                            <a href="{{ route('sub_assy.schedule', ['date' => $selectedDate, 'tab' => $activeTab, 'gantt_shift' => 2]) }}"
                               class="px-2 py-0.5 rounded-md {{ ($ganttShift ?? 1) === 2 ? 'bg-indigo-600 text-white' : 'text-indigo-700' }}">Shift 2</a>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 text-[11px] font-bold text-indigo-700">
                        @if(isset($generatedSchedules) && $generatedSchedules->isNotEmpty())
                            <span>Operasi: <strong>{{ $generatedSchedules->count() }}</strong></span>
                            <span class="text-indigo-300">&bull;</span>
                            <span>Total Qty Unik: <strong>{{ number_format($ganttTotalItemQty ?? 0, 0, ',', '.') }} pcs</strong></span>
                        @else
                            <span>Item PPC: <strong>{{ $items->total() }}</strong></span>
                            <span class="text-indigo-300">&bull;</span>
                            <span>Total Plan: <strong>{{ number_format($lineCounts[$activeLineNo] ?? 0, 0, ',', '.') }} pcs</strong></span>
                        @endif
                    </div>
                </div>
                @endif
                <div class="overflow-x-auto">
                    @if($isLineTab)
                    {{-- Table Line 1 - 14 --}}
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
                            @if(isset($generatedSchedules) && $generatedSchedules->isNotEmpty())
                                @foreach($generatedSchedules as $idx => $sched)
                                    @php
                                        $tptMin = round(($sched->duration_seconds ?? 0) / 60, 1);
                                        $tptHour = round(($sched->duration_seconds ?? 0) / 3600, 2);
                                    @endphp
                                    <tr class="hover:bg-slate-50/70 transition-colors">
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-400">{{ $idx + 1 }}</td>
                                        <td class="px-3 py-2.5 text-xs font-bold text-slate-800 whitespace-nowrap">
                                            {{ $sched->item->nama_item ?? '-' }}
                                            @if($sched->source_type !== 'ppc')
                                                <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-extrabold uppercase">{{ $sched->source_type }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-center text-xs font-extrabold text-slate-800 bg-red-50/40">{{ number_format($sched->quantity, 0, ',', '.') }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-semibold text-indigo-700 whitespace-nowrap">{{ $sched->machine->nama_mesin ?? '-' }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $sched->operation->spot ?? 0 }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">0</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-semibold text-slate-700">{{ $sched->cycle_time }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $sched->operation->add_proses ?? 0 }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-semibold text-slate-700">{{ $tptMin }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-semibold text-slate-700">{{ $tptHour }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-bold text-emerald-700 whitespace-nowrap">{{ $sched->employee->nama_pegawai ?? '-' }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-mono font-bold text-indigo-700">{{ $sched->start_time ? $sched->start_time->format('H:i') : '-' }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-mono font-bold text-indigo-700">{{ $sched->end_time ? $sched->end_time->format('H:i') : '-' }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                    </tr>
                                @endforeach
                            @else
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
                                        <div class="flex flex-col items-center justify-center gap-2">
                                            <p class="text-sm font-bold text-slate-500">Belum ada data untuk Line ini</p>
                                            <p class="text-xs text-slate-400">Schedule Line akan tampil di sini setelah disusun / di-import.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                            @endif
                        </tbody>
                    </table>
                    @else
                    {{-- Table Shift 1 & Shift 2 (NO, ITEM, LINE, QTY PPC, QTY PROD, DIFF) --}}
                    <table class="w-full border-collapse" style="table-layout: fixed;">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/70">
                                <th class="px-3 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider" style="width: 56px;">NO</th>
                                <th class="px-4 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider" style="width: 170px;">ITEM</th>
                                <th class="px-3 py-3 text-left text-[10px] font-bold text-slate-500 uppercase tracking-wider" style="width: 160px;">
                                    @php $nextSort = ($sort ?? 'excel') === 'line' ? 'excel' : 'line'; @endphp
                                    <a href="{{ route('sub_assy.schedule', array_merge(request()->except('page'), ['sort' => $nextSort])) }}"
                                       class="inline-flex items-center gap-1 hover:text-red-600 transition-colors"
                                       title="{{ ($sort ?? 'excel') === 'line' ? 'Urut Line 1–14 (klik untuk Urutan Excel)' : 'Urutan Excel (klik untuk Urut Line 1–14)' }}">
                                        <span>LINE</span>
                                        <span class="text-[9px] font-extrabold {{ ($sort ?? 'excel') === 'line' ? 'text-red-600' : 'text-slate-400' }}">
                                            {{ ($sort ?? 'excel') === 'line' ? '1–14 ↑' : 'Excel' }}
                                        </span>
                                    </a>
                                </th>
                                <th class="px-4 py-3 text-center text-[10px] font-bold text-red-600 uppercase tracking-wider bg-red-50/60">QTY PPC</th>
                                <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider">QTY PROD</th>
                                <th class="px-4 py-3 text-center text-[10px] font-bold text-slate-500 uppercase tracking-wider">DIFF</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @if(isset($generatedSchedules) && $generatedSchedules->isNotEmpty())
                                @foreach($generatedSchedules as $idx => $sched)
                                    @php
                                        $tptMin = round(($sched->duration_seconds ?? 0) / 60, 1);
                                        $tptHour = round(($sched->duration_seconds ?? 0) / 3600, 2);
                                    @endphp
                                    <tr class="hover:bg-slate-50/70 transition-colors">
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-400">{{ $idx + 1 }}</td>
                                        <td class="px-3 py-2.5 text-xs font-bold text-slate-800 whitespace-nowrap">
                                            {{ $sched->item->nama_item ?? '-' }}
                                            @if($sched->source_type !== 'ppc')
                                                <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-extrabold uppercase">{{ $sched->source_type }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-center text-xs font-extrabold text-slate-800 bg-red-50/40">{{ number_format($sched->quantity, 0, ',', '.') }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-semibold text-indigo-700 whitespace-nowrap">{{ $sched->machine->nama_mesin ?? '-' }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $sched->operation->spot ?? 0 }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">0</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-semibold text-slate-700">{{ $sched->cycle_time }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-600">{{ $sched->operation->add_proses ?? 0 }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-semibold text-slate-700">{{ $tptMin }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-semibold text-slate-700">{{ $tptHour }}</td>
                                        <td class="px-3 py-2.5 text-center text-xs font-bold text-emerald-700 whitespace-nowrap">{{ $sched->employee->nama_pegawai ?? '-' }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-mono font-bold text-indigo-700">{{ $sched->start_time ? $sched->start_time->format('H:i') : '-' }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-mono font-bold text-indigo-700">{{ $sched->end_time ? $sched->end_time->format('H:i') : '-' }}</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                        <td class="px-2.5 py-2.5 text-center text-xs font-medium text-slate-400">-</td>
                                    </tr>
                                @endforeach
                            @else
                            @forelse($items as $idx => $row)
                                @php
                                    $qtyPpc = (int) ($row->qty_ppc ?? 0);
                                    $qtyProd = (int) ($row->qty_prod ?? 0);
                                    $diff = $qtyProd - $qtyPpc;
                                    $diffCls = $diff < 0 ? 'text-red-600 font-extrabold' : ($diff > 0 ? 'text-emerald-600 font-extrabold' : 'text-slate-500 font-medium');
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="px-3 py-2.5 text-center text-xs font-medium text-slate-400">{{ ($items->firstItem() ?? 1) + $idx }}</td>
                                    <td class="px-4 py-2.5 text-xs font-semibold text-slate-700 whitespace-nowrap">{{ $row->job_no_delivery ?? '-' }}</td>
                                    <td class="px-3 py-2.5 text-left whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-bold">{{ $row->line_raw ?? '-' }}</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-center text-xs font-bold text-slate-800 bg-red-50/40">{{ number_format($qtyPpc, 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-center text-xs font-semibold text-slate-700">{{ number_format($qtyProd, 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-center text-xs {{ $diffCls }}">{{ number_format($diff, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-16 text-center">
                                        <div class="flex flex-col items-center justify-center gap-2">
                                            <p class="text-sm font-bold text-slate-500">Belum ada data QTY PPC Sub Assy</p>
                                            <p class="text-xs text-slate-400">Data akan muncul di sini setelah PPC meng-import QTY Sub Assy pada tanggal {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                            @endif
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
</div>
@endsection
