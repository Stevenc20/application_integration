@if($activeJob && in_array(strtolower($activeJob->status), ['running', 'paused']))
    @if($isLocked ?? false)
    {{-- LOCKED SUMMARY CARD --}}
    <div id="active-job-card" class="bg-slate-900 rounded-3xl p-6 shadow-2xl border-2 border-slate-800/50 text-white relative overflow-hidden">
        <div class="absolute top-0 left-0 w-1/2 h-0.5 bg-gradient-to-r from-red-500 via-red-500 to-transparent"></div>
        <div class="flex flex-col sm:flex-row items-center sm:items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-red-500/20 flex items-center justify-center shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
            </div>
            <div class="text-center sm:text-left">
                <h2 class="text-sm font-black text-red-400 uppercase tracking-widest">Shift Terkunci — Read Only</h2>
                <p class="text-xs text-slate-400 font-bold mt-1">Data produksi untuk shift ini sudah difinalisasi.</p>
            </div>
            <div class="sm:ml-auto flex items-center justify-center gap-6 mt-4 sm:mt-0 w-full sm:w-auto border-t sm:border-t-0 border-slate-700/50 pt-4 sm:pt-0">
                <div class="text-right">
                    <span class="text-[10px] text-slate-500 font-black uppercase tracking-wider">OK</span>
                    <p class="text-2xl font-black text-emerald-400 tabular-nums">{{ $activeJob->dailyProduction->actual_ok ?? 0 }}</p>
                </div>
                <div class="text-right">
                    <span class="text-[10px] text-slate-500 font-black uppercase tracking-wider">Repair</span>
                    <p class="text-2xl font-black text-orange-400 tabular-nums">{{ $activeJob->dailyProduction->actual_repair ?? 0 }}</p>
                </div>
                <div class="text-right">
                    <span class="text-[10px] text-slate-500 font-black uppercase tracking-wider">Reject</span>
                    <p class="text-2xl font-black text-red-400 tabular-nums">{{ $activeJob->dailyProduction->actual_reject ?? 0 }}</p>
                </div>
            </div>
        </div>
    </div>
    @else
    {{-- REALTIME PRODUCTION CONTROL BOARD --}}
    @if($isOrphanActiveJob ?? false)
    <div class="mb-4 bg-amber-50 border-2 border-amber-300 rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 shadow-md">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
            </div>
            <div>
                <span class="text-amber-800 font-black text-xs uppercase tracking-wider block">Job Berjalan dari Shift / Jadwal Lain</span>
                <p class="text-amber-900 text-xs font-semibold mt-0.5">Item <strong class="font-black">{{ $activeJob->job_number }}</strong> ({{ $activeJob->job_name }}) sedang aktif di line ini namun tidak ada di jadwal shift aktif. Anda dapat langsung menghentikannya jika sudah tidak berjalan.</p>
            </div>
        </div>
        <button type="button" onclick="stopActiveJobDirectly({{ $activeJob->id }}, '{{ $activeJob->job_number }}')" class="shrink-0 px-4 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-black uppercase tracking-wider shadow-sm transition-all flex items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
            </svg>
            <span>Hentikan Job Ini</span>
        </button>
    </div>
    @endif
    <div id="active-job-card" data-active-job-id="{{ $activeJob->id }}" data-active-job-number="{{ $activeJob->job_number }}" data-active-job-name="{{ $activeJob->job_name }}" class="bg-slate-50 rounded-3xl p-6 shadow-lg shadow-red-900/5 border border-slate-200 text-slate-800 relative overflow-hidden">
        <!-- Visual Accents -->
        <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-red-500 via-red-400 to-transparent"></div>
        <div class="absolute top-0 right-0 w-1/3 h-full bg-gradient-to-l from-red-500/3 to-transparent"></div>
        
        @php 
            $activeShiftName = request('shift', $currentShift ?? 'Shift Pagi');
            [$curShiftStart, $curShiftEnd] = \App\Services\ProductionMetricsService::shiftWindow($date, $activeShiftName);

            // Fetch currently applicable break schedule for the current time and shift (with PPC schedule override priority)
            $currTimeStr = now()->format('H:i');
            $currTimeSecStr = now()->format('H:i:s');
            $currMinutesNow = (int)now()->format('H') * 60 + (int)now()->format('i');
            $applicableBreaks = \App\Models\MasterBreakTime::getBreaksWithPpcOverride($date, $activeShiftName, $activeJob->line ?? request('line', $lineFilter ?? 'Line A'));
            $currentBreakSchedule = $applicableBreaks->first(function($b) use ($currMinutesNow) {
                if ($b->startMin > $b->endMin) {
                    return $currMinutesNow >= $b->startMin || $currMinutesNow < $b->endMin;
                }
                return $currMinutesNow >= $b->startMin && $currMinutesNow < $b->endMin;
            });

            // Auto-close any stale break downtime whose scheduled window has already passed
            $activeBreakDt = \App\Models\Downtime::where('job_master_id', $activeJob->id)
                ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(jenis_downtime))'), ['break time', 'break'])
                ->whereNull('finish_time')
                ->first();

            if ($activeBreakDt && !$currentBreakSchedule) {
                $activeBreakDt->update(['finish_time' => now()]);
                $activeBreakDt = null;
                $activeJob->unsetRelation('downtimes');
            }

            $activeDowntime = \App\Models\Downtime::where('job_master_id', $activeJob->id)
                ->whereNull('finish_time')
                ->where('start_time', '>=', $curShiftStart)
                ->where('start_time', '<', $curShiftEnd)
                ->orderByDesc('start_time')
                ->first();
            $hasActiveNonDandoriDt = $activeDowntime && !in_array(strtolower($activeDowntime->jenis_downtime), ['dandori']);

            $openFirstCheck = \App\Models\Dandori::where('next_job_id', $activeJob->id)
                ->whereNull('finish_time')
                ->where(function($q) {
                    $q->where('jenis_dandori', '1st_check')
                      ->orWhere('activity', '1ST CHECK');
                })
                ->orderByDesc('start_time')
                ->first();
            $openDandori = \App\Models\Downtime::where('job_master_id', $activeJob->id)->where('jenis_downtime', 'dandori')->whereNull('finish_time')->first()
                ?? \App\Models\Dandori::where('next_job_id', $activeJob->id)
                    ->whereNull('finish_time')
                    ->where(function ($q) {
                        $q->whereNull('jenis_dandori')
                          ->orWhere('jenis_dandori', '!=', '1st_check');
                    })
                    ->where(function ($q) {
                        $q->whereNull('activity')
                          ->orWhere('activity', '!=', '1ST CHECK');
                    })
                    ->orderByDesc('start_time')
                    ->first();
            $wasInFirstCheck = \Illuminate\Support\Facades\Cache::has('was_in_first_check_' . $activeJob->id);
            $sessionStartTime = \App\Models\ProductionSession::where('job_master_id', $activeJob->id)->whereDate('work_date', $date)->value('start_time');
            $effectiveStartedAt = $activeJob->started_at ?? $sessionStartTime;

            // Cek apakah job sudah punya progres produksi aktual (part OK/Repair/Reject)
            $actualProdTotal = (($activeJob->dailyProduction->actual_ok ?? 0) + ($activeJob->dailyProduction->actual_repair ?? 0) + ($activeJob->dailyProduction->actual_reject ?? 0));
            $isRunningStatus = in_array(strtolower($activeJob->status), ['running', 'paused']);
            $hasProduced = ($actualProdTotal > 0) || !empty($activeJob->started_at) || $isRunningStatus;

            // $isDandori = true HANYA jika open dandori atau open 1st check benar-benar masih aktif
            $isDandori = ($openDandori !== null) || ($openFirstCheck !== null);

            if (!$isDandori && !$effectiveStartedAt && $hasActiveNonDandoriDt) {
                // If never started and has non-dandori DT, only treat as dandori if job is still pending
                $isDandori = strtolower($activeJob->status) === 'pending' && !$hasProduced;
            }
            $firstDandori = $activeJob->downtimes->filter(fn($d) => strtolower($d->jenis_downtime) === 'dandori')->sortBy('start_time')->first();
            $trueSessionStart = $firstDandori ? $firstDandori->start_time : ($effectiveStartedAt ?? ($isRunningStatus ? now() : null));

            $prodPlan = $activeJob->production_plan;
            $rootProdPlan = $prodPlan ? $prodPlan->resolveRootPlan() : null;
            $effectiveProdPlan = $rootProdPlan ?: $prodPlan;

            $schedStart = $effectiveProdPlan ? $effectiveProdPlan->start_time : ($activeJob->plan_start ? \Carbon\Carbon::parse($activeJob->plan_start)->format('H:i') : '07:40');
            $schedFinish = $effectiveProdPlan ? ($effectiveProdPlan->effectiveFinishTime() ?: $effectiveProdPlan->finish_time) : ($activeJob->plan_end ? \Carbon\Carbon::parse($activeJob->plan_end)->format('H:i') : '10:40');
            $actStartVal = $trueSessionStart
                ? \Carbon\Carbon::parse($trueSessionStart)->format('H:i')
                : ($effectiveProdPlan && $effectiveProdPlan->act_start ? $effectiveProdPlan->act_start : ($activeJob->started_at ? \Carbon\Carbon::parse($activeJob->started_at)->format('H:i') : null));
            $actFinishVal = $effectiveProdPlan && $effectiveProdPlan->act_finish ? $effectiveProdPlan->act_finish : ($activeJob->finished_at ? \Carbon\Carbon::parse($activeJob->finished_at)->format('H:i') : null);

            $actEndEstimate = null;
            if ($actStartVal && $schedStart && $schedFinish) {
                $ppcStartCalc = \Carbon\Carbon::parse($date . ' ' . $schedStart);
                $ppcEndCalc = \Carbon\Carbon::parse($date . ' ' . $schedFinish);
                // Durasi jadwal PPC (termasuk istirahat jika ada di jadwal): schedFinish - schedStart
                $schedDurationMinutes = abs($ppcEndCalc->diffInMinutes($ppcStartCalc));
                $effectiveTpt = $schedDurationMinutes > 0
                    ? $schedDurationMinutes
                    : ($effectiveProdPlan ? $effectiveProdPlan->effectiveTptMinutes() : (float)($effectiveProdPlan->tpt ?? 0));
                $actualStartCalc = \Carbon\Carbon::parse($date . ' ' . $actStartVal);
                $actEndEstimate = $actStartVal ? $actualStartCalc->copy()->addMinutes($effectiveTpt)->format('H:i') : null;
            }

            $isBreakDowntime = $activeDowntime && in_array(strtolower(trim($activeDowntime->jenis_downtime ?? '')), ['break time', 'break']);
            $isOnBreak = $isBreakDowntime && ($currentBreakSchedule !== null);
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 relative z-10 items-start">
            
            {{-- ROW 1: Progress Timeline (Left, 9 cols) & Running Session (Right, 3 cols) --}}
            
            <!-- Progress Timeline (Left Area) -->
            <div class="lg:col-span-9 h-full">
                <div class="p-4 bg-white border border-slate-200 rounded-2xl min-h-[140px] flex flex-col gap-3 h-full">

                    <!-- Scheduling -->
                    <div class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] sm:text-xs font-black text-slate-400 uppercase tracking-widest leading-none">Scheduling</span>
                            <span class="w-px h-4 bg-slate-300"></span>
                            <span class="text-lg sm:text-xl font-black font-mono text-slate-800 leading-none">{{ $schedStart }}</span>
                            <span class="text-slate-300 font-bold text-sm leading-none">—</span>
                            <span class="text-lg sm:text-xl font-black font-mono text-slate-800 leading-none">{{ $schedFinish }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-px h-4 bg-slate-300 hidden md:block"></span>
                            <span class="text-[10px] sm:text-xs font-black text-slate-400 uppercase tracking-widest leading-none">Act</span>
                            <span class="text-sm sm:text-base font-black font-mono text-emerald-600 leading-none">{{ $actStartVal ?: '--:--' }}</span>
                            <span class="text-slate-300 font-bold text-xs leading-none">—</span>
                            <span class="text-sm sm:text-base font-black font-mono text-emerald-600 leading-none">{{ $actEndEstimate ?: '--:--' }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-px h-4 bg-slate-300"></span>
                            <span class="text-[10px] sm:text-xs font-black text-slate-400 uppercase tracking-widest leading-none">Actual</span>
                            @php
                                $totalActBar = ($activeJob->dailyProduction->actual_ok ?? 0)
                                            + ($activeJob->dailyProduction->actual_repair ?? 0)
                                            + ($activeJob->dailyProduction->actual_reject ?? 0);
                                $actualPct = $activeJob->target_qty > 0
                                           ? round($totalActBar / $activeJob->target_qty * 100)
                                           : 0;
                            @endphp
                            <p id="timeline-time-label" class="text-xl sm:text-2xl font-black font-mono {{ $actualPct > 100 ? 'text-red-500 animate-pulse' : 'text-blue-600' }} leading-none bg-{{ $actualPct > 100 ? 'red' : 'blue' }}-50 px-2.5 py-0.5 rounded-lg">{{ $actualPct }}%</p>
                        </div>
                    </div>

                    <!-- Production Progress Label + Planned Bar -->
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] sm:text-xs text-slate-500 font-black uppercase tracking-widest leading-none">Production Progress (OK / Repair / Reject)</span>
                    </div>
                    <div class="h-4 w-full bg-slate-100 rounded-full border border-slate-200 overflow-hidden relative cursor-pointer flex"
                         onmouseenter="window.showActiveTargetTooltip(event)"
                         onmouseleave="window.hideTimelineTooltip()">
                        @php
                            $barTarget = max(1, $activeJob->target_qty ?? 1);
                            $okBarPct = min(100, ($activeJob->dailyProduction->actual_ok ?? 0) / $barTarget * 100);
                            $repairBarPct = min(100, ($activeJob->dailyProduction->actual_repair ?? 0) / $barTarget * 100);
                            $rejectBarPct = min(100, ($activeJob->dailyProduction->actual_reject ?? 0) / $barTarget * 100);
                        @endphp
                        <div id="timeline-bar-ok" class="h-full bg-emerald-500 transition-all duration-300" style="width: {{ $okBarPct }}%"></div>
                        <div id="timeline-bar-repair" class="h-full bg-amber-500 transition-all duration-300" style="width: {{ $repairBarPct }}%"></div>
                        <div id="timeline-bar-reject" class="h-full bg-rose-500 transition-all duration-300" style="width: {{ $rejectBarPct }}%"></div>
                    </div>

                    <!-- ACTUAL TIMES MARKERS ABOVE ACTUAL PROGRESS BAR -->
                    <div class="flex items-center justify-between text-[11px] sm:text-xs font-black uppercase tracking-wider mt-1 mb-1">
                        <span id="execution-started-at" class="text-slate-700 font-mono">
                            Started: {{ $actStartVal ?: '--:--' }}
                        </span>
                        <span id="timeline-current-time" class="text-slate-700 font-mono">
                            End: {{ $actFinishVal ?: ($actEndEstimate ?: '--:--') }}
                        </span>
                    </div>

                    <!-- DYNAMIC SEGMENTS CONTAINER BAR -->
                    <div class="relative h-10 w-full group">
                        <div class="absolute inset-0 bg-slate-100 rounded-xl border border-slate-200 shadow-inner overflow-hidden">
                            <div id="timeline-actual-container" class="absolute inset-0 rounded-xl">
                                <!-- SEGMENTS RENDERED VIA JS -->
                            </div>
                        </div>
                        
                        <div id="timeline-actual-labels" class="absolute inset-0 pointer-events-none z-50"></div>

                        <!-- Current Time Marker Line -->
                        @php
                            $ppcStart = $effectiveProdPlan?->start_time ? \Carbon\Carbon::parse($date . ' ' . $effectiveProdPlan->start_time) : null;
                            $ppcEnd = $effectiveProdPlan?->effectiveFinishTime() ? \Carbon\Carbon::parse($date . ' ' . $effectiveProdPlan->effectiveFinishTime()) : ($effectiveProdPlan?->finish_time ? \Carbon\Carbon::parse($date . ' ' . $effectiveProdPlan->finish_time) : null);
                            $planStart = $ppcStart ?? \Carbon\Carbon::parse($activeJob->plan_start ?? now()->startOfDay()->addHours(7)->addMinutes(40));
                            $planEnd = $ppcEnd ?? \Carbon\Carbon::parse($activeJob->plan_end ?? now()->startOfDay()->addHours(10)->addMinutes(40));
                            $totalDur = max(1, $planEnd->diffInSeconds($planStart));
                            $elapsed = max(0, now()->diffInSeconds($planStart, false));
                            $markerPerc = min(100, max(0, ($elapsed / $totalDur) * 100));
                        @endphp
                        <div id="timeline-marker" class="absolute top-0 h-full w-[2px] bg-yellow-400 shadow-[0_0_8px_rgba(250,204,21,1)] z-40 pointer-events-none" style="left: {{ $markerPerc }}%">
                            <div class="absolute -top-0.5 -left-0.5 w-1.5 h-1.5 bg-yellow-400 rounded-full animate-ping"></div>
                        </div>
                    </div>

                    <!-- Legend & Target/Capacity details -->
                    <div class="flex items-center justify-between text-[10px] sm:text-xs text-slate-500 font-bold uppercase pt-2 border-t border-slate-200">
                        <div class="flex items-center gap-2">
                            <span class="text-slate-500">Target PPC: {{ $activeJob->target_qty ?? 0 }} Pcs</span>
                            <span class="text-slate-300">|</span>
                            <span class="text-slate-500">Qty/Plt: {{ $activeJob->capacity ?? 0 }} Pcs</span>
                            <span class="text-slate-300">|</span>
                            <span class="text-slate-500">Cycle: {{ $activeJob->cycle_time ?? 0 }}s</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-amber-400"></div><span>Dandori</span></div>
                            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-purple-500"></div><span>1st Check</span></div>
                            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-blue-500"></div><span>Prod</span></div>
                            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-red-500"></div><span>Down</span></div>
                            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-orange-500"></div><span>TryOut</span></div>
                            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-slate-400"></div><span>Break</span></div>
                        </div>
                    </div>
                </div>
            </div>            <!-- Running Session Card (Right Area) -->
            <div class="lg:col-span-3">
                @php
                    $statusLabel = 'PRODUKSI';
                    $statusBg = 'bg-emerald-500/10 border-emerald-500/20';
                    $statusText = 'text-emerald-400';
                    $statusPulseColor = 'bg-emerald-500';

                    if ($hasActiveNonDandoriDt) {
                        $dtType = strtolower($activeDowntime->jenis_downtime);
                        if ($dtType === 'break time') {
                            $statusLabel = 'BREAK';
                            $statusBg = 'bg-slate-500/10 border-slate-500/20';
                            $statusText = 'text-slate-400';
                            $statusPulseColor = 'bg-slate-500';
                        } elseif ($dtType === 'try out') {
                            $statusLabel = 'TRY OUT';
                            $statusBg = 'bg-orange-500/10 border-orange-500/20';
                            $statusText = 'text-orange-400';
                            $statusPulseColor = 'bg-orange-500';
                        } else {
                            $statusLabel = 'DOWNTIME';
                            $statusBg = 'bg-rose-500/10 border-rose-500/20';
                            $statusText = 'text-rose-400';
                            $statusPulseColor = 'bg-rose-500';
                        }
                    } elseif ($openFirstCheck) {
                        $statusLabel = '1ST CHECK';
                        $statusBg = 'bg-purple-500/10 border-purple-500/20';
                        $statusText = 'text-purple-400';
                        $statusPulseColor = 'bg-purple-500';
                    } elseif ($openDandori) {
                        $statusLabel = 'DANDORI';
                        $statusBg = 'bg-amber-500/10 border-amber-500/20';
                        $statusText = 'text-amber-400';
                        $statusPulseColor = 'bg-amber-500';
                    } elseif (!$effectiveStartedAt) {
                        $statusLabel = 'PENDING';
                        $statusBg = 'bg-slate-100 border-slate-200';
                        $statusText = 'text-slate-500';
                        $statusPulseColor = 'bg-slate-400';
                    }
                @endphp
                <div class="p-5 bg-white border border-slate-200 rounded-3xl h-full flex flex-col justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-2xl bg-red-50 border border-red-200 flex items-center justify-center shadow-lg shadow-red-900/5 flex-shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] sm:text-xs font-black text-red-500 uppercase tracking-widest block leading-none">Running Session</span>
                                    <button type="button" onclick="stopActiveJobDirectly({{ $activeJob->id }}, '{{ $activeJob->job_number }}')" class="px-2 py-1 rounded-lg bg-red-100 hover:bg-red-600 text-red-600 hover:text-white text-[9px] font-black uppercase tracking-wider transition-all flex items-center gap-1 cursor-pointer" title="Hentikan sesi berjalan ini">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                                        </svg>
                                        <span>Stop</span>
                                    </button>
                                </div>
                                <h2 class="text-lg sm:text-xl font-black text-slate-800 tracking-tighter truncate leading-none mt-1.5" title="{{ $activeJob->job_number }}">
                                    {{ strpos($activeJob->job_number, '-') !== false ? substr($activeJob->job_number, 0, strrpos($activeJob->job_number, '-')) : $activeJob->job_number }}
                                </h2>
                                @if(!empty($activeJob->job_name) && $activeJob->job_name !== $activeJob->job_number)
                                <p class="text-xs font-bold text-slate-500 truncate mt-1 leading-tight" title="{{ $activeJob->job_name }}">
                                    {{ $activeJob->job_name }}
                                </p>
                                @endif
                            </div>
                        </div>

                        <!-- Realtime Status Alert Label -->
                        <div id="realtime-status-container" class="px-4 py-3 mt-3.5 rounded-2xl border {{ $statusBg }} flex items-center justify-between transition-all duration-300">
                            <div class="flex items-center gap-2">
                                <span class="relative flex h-2 w-2">
                                    <span id="realtime-status-ping" class="animate-ping absolute inline-flex h-full w-full rounded-full {{ $statusPulseColor }} opacity-75"></span>
                                    <span id="realtime-status-dot" class="relative inline-flex rounded-full h-2 w-2 {{ $statusPulseColor }}"></span>
                                </span>
                                <span class="text-[9px] font-black text-slate-500 uppercase tracking-wider">Status:</span>
                            </div>
                            <span id="realtime-status-text" class="text-sm font-black {{ $statusText }} uppercase tracking-widest">
                                {{ $statusLabel }}
                            </span>
                        </div>
                    </div>
                    @php
                        $nextJob = null;
                        if (isset($activeJob) && isset($pendingJobs)) {
                            // Only skip segments that belong to the exact same break-split job
                            $foundActive = false;
                            foreach ($pendingJobs as $pj) {
                                if ($pj->id == $activeJob->id) {
                                    $foundActive = true;
                                    continue;
                                }
                                if ($foundActive && strtolower($pj->status) === 'pending') {
                                    $nextJob = $pj;
                                    break;
                                }
                            }
                            if (!$nextJob) {
                                foreach ($pendingJobs as $pj) {
                                    if ($pj->id != $activeJob->id && strtolower($pj->status) === 'pending') {
                                        $nextJob = $pj;
                                        break;
                                    }
                                }
                            }
                        }
                    @endphp

                    <div class="space-y-1">
                        <p class="text-[9px] sm:text-xs text-slate-400 font-black uppercase tracking-wider leading-none">Next Item</p>
                        <p class="text-xs sm:text-sm font-black truncate leading-tight text-slate-700" title="{{ $nextJob ? $nextJob->job_number : 'No pending items' }}">
                            @if($nextJob)
                                {{ strpos($nextJob->job_number, '-') !== false ? substr($nextJob->job_number, 0, strrpos($nextJob->job_number, '-')) : $nextJob->job_number }}
                            @else
                                <span class="text-slate-500 italic">None</span>
                            @endif
                        </p>
                    </div>
                    
                    <div class="flex items-center justify-between border-t border-slate-200 pt-3 text-[9px] sm:text-xs mt-1">
                        <div>
                            <span class="text-slate-400 font-black uppercase leading-none block">Line</span>
                            <span class="text-xs sm:text-sm font-black text-red-500 leading-none block mt-1.5">{{ $activeJob->line }}</span>
                        </div>
                        <div class="w-[1px] h-6 bg-slate-200"></div>
                        <div class="text-right">
                            <span class="text-slate-400 font-black uppercase leading-none block">Work Date</span>
                            <span class="text-xs sm:text-sm font-black text-slate-700 leading-none block mt-1.5">{{ now()->format('d/m/Y') }}</span>
                        </div>
                    </div>

                    @php
                        $operatorName = $activeJob->started_by_name ?? null;
                        $operatorRole = $activeJob->started_by_role ?? null;
                        if (!$operatorName && isset($activeSession)) {
                            $operatorName = $activeSession->started_by_name ?? null;
                            $operatorRole = $activeSession->started_by_role ?? null;
                        }
                    @endphp
                    <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2.5 text-[10px]">
                        <span class="text-slate-400 font-bold uppercase tracking-wider shrink-0">Leader</span>
                        <div class="flex items-center gap-1.5 min-w-0 justify-end">
                            @if($operatorName)
                                <span class="font-bold text-slate-700 truncate" title="{{ $operatorName }}{{ $operatorRole ? ' (' . $operatorRole . ')' : '' }}">{{ $operatorName }}</span>
                                @if($operatorRole)
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[9px] font-black uppercase tracking-wider shrink-0">{{ $operatorRole }}</span>
                                @endif
                            @else
                                <span class="text-slate-400 font-semibold">-</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>


            {{-- BREAK OVERLAY (hidden by default, shown during auto-break) --}}
            <div id="break-overlay" class="lg:col-span-12 {{ $isOnBreak ? '' : 'hidden' }}">
                <div class="flex flex-col items-center justify-center py-16 rounded-3xl bg-white border-2 border-slate-200">
                    <div class="w-20 h-20 rounded-full bg-slate-100 flex items-center justify-center mb-6 border border-slate-200">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-10 h-10 text-slate-400 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <p id="break-overlay-label" class="text-3xl sm:text-4xl font-black text-slate-700 uppercase tracking-widest mb-2">{{ $activeDowntime->problem ?? 'BREAK TIME' }}</p>
                    <p class="text-sm font-black text-slate-500 uppercase tracking-widest">Istirahat — Timer dijeda</p>
                    <p id="break-overlay-timer" class="text-5xl sm:text-6xl font-black text-slate-800 mt-6 tabular-nums">
                        @if($isOnBreak && $currentBreakSchedule)
                            @php
                                $breakRemaining = max(0, \Carbon\Carbon::parse(now()->toDateString() . ' ' . $currentBreakSchedule->waktu_selesai)->diffInSeconds(now()));
                            @endphp
                            {{ sprintf('%02d:%02d:%02d', intdiv($breakRemaining, 3600), intdiv($breakRemaining % 3600, 60), $breakRemaining % 60) }}
                        @else
                            00:00:00
                        @endif
                    </p>
                    <div class="mt-6 px-6 py-3 rounded-2xl bg-amber-50 border border-amber-200 flex items-center gap-3 max-w-md">
                        <div class="w-8 h-8 rounded-full bg-amber-100 flex items-center justify-center flex-shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        </div>
                        <p class="text-xs font-black text-amber-700 leading-relaxed">Item sedang dalam jeda istirahat. Mohon tunggu sebentar — produksi akan otomatis dilanjutkan setelah waktu istirahat selesai.</p>
                    </div>

                    {{-- Manual Resume / Akhiri Istirahat Sekarang --}}
                    <div class="mt-4">
                        <button type="button" onclick="resumeActiveJobFromBreak({{ $activeJob->id }})" class="px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-black text-xs uppercase tracking-wider shadow-sm transition-all flex items-center gap-2 active:scale-95">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Akhiri Istirahat & Lanjutkan Produksi Sekarang</span>
                        </button>
                    </div>
                </div>
            </div>

            {{-- ROW 2: Performance Console (Left, 9 cols) & Operator Console (Right, 3 cols) --}}
            <div id="active-work-area" class="lg:col-span-12 {{ $isOnBreak ? 'hidden' : '' }}">

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Performance Console (Left Area) -->
            <div class="lg:col-span-9">
                <!-- Quick Entry & Performance Console (min-h-[220px]) -->
                @if(($effectiveStartedAt || $isRunningStatus) && !$isDandori)
                <div class="p-5 bg-red-50/50 border border-red-200 rounded-3xl min-h-[220px] flex flex-col gap-4 h-full">
                    <!-- Header -->
                    <div class="flex items-center justify-between border-b border-red-200 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="text-xs sm:text-sm font-black text-red-500 uppercase tracking-widest">Performance & Entry Console</span>
                            <span class="text-[9px] sm:text-[10px] font-black text-red-600 uppercase tracking-wider bg-red-100 px-2 py-0.5 rounded">Live Sync</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="w-1.5 h-1.5 rounded-full bg-red-500 animate-pulse"></div>
                            <span class="text-[9px] sm:text-[10px] text-red-500 font-bold uppercase tracking-wider">Realtime Ingestion</span>
                        </div>
                    </div>
                    
                    <!-- Achievement + Lost Time (Left) | OK/Repair/Reject (Right) -->
                    <div class="flex gap-4 border-b border-slate-200 pb-4">
                        <!-- Left: Achievement + Lost Time (stacked) -->
                        <div class="w-[180px] shrink-0 flex flex-col gap-3">
                            @php
                                $totalActual = $activeJob->dailyProduction->actual_ok ?? 0;
                                $targetQty = $activeJob->target_qty ?? 0;
                                $achievementPct = $targetQty > 0 ? min(100, round(($totalActual / $targetQty) * 100)) : 0;
                                $lostSeconds = $activeJob->downtimes
                                    ->filter(fn($dt) => !in_array(strtolower(trim($dt->jenis_downtime ?? '')), ['dandori', 'break', 'break time']))
                                    ->sum('duration_seconds');
                                $lostMins = intdiv($lostSeconds, 60);
                                $lostSecs = $lostSeconds % 60;
                            @endphp
                            <!-- Achievement -->
                            <div class="bg-white border border-slate-200 p-3 rounded-2xl flex items-center justify-between">
                                <div class="flex flex-col">
                                    <span class="text-[9px] sm:text-[10px] text-slate-500 font-black uppercase tracking-wider">Achievement</span>
                                    <span id="active-achievement-display" class="text-2xl sm:text-3xl font-black tracking-tighter tabular-nums leading-none mt-1 {{ $achievementPct >= 100 ? 'text-green-400' : 'text-yellow-400' }}">{{ $achievementPct }}%</span>
                                    <span id="active-achievement-pcs" class="text-[9px] sm:text-[10px] font-bold text-slate-400 tracking-tight tabular-nums mt-0.5">({{ $totalActual }} / {{ $targetQty }} PCS)</span>
                                </div>
                                <div class="w-2 h-2 rounded-full {{ $achievementPct >= 100 ? 'bg-green-400 animate-pulse' : 'bg-yellow-400' }}"></div>
                            </div>
                            <!-- Lost Time -->
                            <div class="bg-white border border-slate-200 p-3 rounded-2xl flex items-center justify-between">
                                <div class="flex flex-col">
                                    <span class="text-[9px] sm:text-[10px] text-slate-500 font-black uppercase tracking-wider">Lost Time</span>
                                    <span id="active-lost-time-display" class="text-2xl sm:text-3xl font-black tracking-tighter text-red-500 leading-none tabular-nums mt-1">
                                        @if($lostMins > 0){{ $lostMins }}<span class="text-[10px] sm:text-xs font-black text-slate-500">m </span>@endif{{ $lostSecs }}<span class="text-[10px] sm:text-xs font-black text-slate-500">s</span>
                                    </span>
                                </div>
                                <div class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></div>
                            </div>
                        </div>

                        <!-- Right: OK / Repair / Reject (side by side) -->
                        <div class="flex-1 flex flex-wrap gap-3">
                            <!-- OK Counter -->
                            <div class="flex-1 min-w-[200px] bg-white p-3 rounded-2xl border border-slate-200 flex flex-col justify-between">
                                <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                                    <span class="text-[10px] sm:text-xs font-black text-slate-500 uppercase tracking-wider">OK</span>
                                    <span class="text-3xl sm:text-4xl font-black text-slate-800 leading-none tabular-nums animate-pulse" id="active-actual-display">{{ $activeJob->dailyProduction->actual_ok ?? 0 }}</span>
                                </div>
                                <input type="hidden" id="active-actual-{{ $activeJob->id }}" value="0">
                                <div class="flex flex-col gap-2 mt-2">
                                    <div class="flex gap-1.5">
                                        @if(($activeJob->capacity ?? 0) > 0)
                                        <button onclick="stepInput('active-actual-{{ $activeJob->id }}', {{ $activeJob->capacity ?? 0 }}, {{ $activeJob->id }})" class="flex-1 py-2 px-1 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs sm:text-sm transition-all active:scale-95 shadow-sm shadow-emerald-200 flex flex-col items-center justify-center gap-0.5">
                                            <span class="flex items-center gap-1"><svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 fill-current" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>PLT</span>
                                            <span class="text-[9px] opacity-90 leading-none">({{ $activeJob->capacity ?? 0 }})</span>
                                        </button>
                                        @endif
                                        <button onclick="stepInput('active-actual-{{ $activeJob->id }}', 1, {{ $activeJob->id }})" class="flex-1 py-2 rounded-xl bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/20 text-emerald-400 font-black text-xs sm:text-sm transition-all active:scale-95 flex items-center justify-center gap-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>+1
                                        </button>
                                        <button onclick="stepInput('active-actual-{{ $activeJob->id }}', -1, {{ $activeJob->id }})" class="flex-1 py-2 rounded-xl bg-red-500/10 hover:bg-red-500/20 border border-red-500/20 text-red-400 font-black text-xs sm:text-sm transition-all active:scale-95 flex items-center justify-center gap-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M5 11h14v2H5z"/></svg>-1
                                        </button>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <input type="number" id="manual-ok-{{ $activeJob->id }}" min="1" step="1" placeholder="0" class="min-w-0 flex-1 bg-white border border-slate-300 rounded-lg px-2.5 py-2 text-sm text-slate-800 font-bold outline-none focus:border-emerald-500 transition" onkeydown="if(event.key==='Enter'){event.preventDefault();manualStep('active-actual-{{ $activeJob->id }}','manual-ok-{{ $activeJob->id }}',{{ $activeJob->id }})}">
                                        <button type="button" onclick="manualStep('active-actual-{{ $activeJob->id }}','manual-ok-{{ $activeJob->id }}',{{ $activeJob->id }})" class="px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition-all active:scale-95 shadow-sm shadow-emerald-200">OK</button>
                                    </div>
                                </div>
                            </div>

                            <!-- REPAIR Counter -->
                            <div class="flex-1 min-w-[150px] bg-white p-3 rounded-2xl border border-slate-200 flex flex-col justify-between">
                                <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                                    <span class="text-[10px] sm:text-xs font-black text-slate-500 uppercase tracking-wider">Repair</span>
                                    <span class="text-3xl sm:text-4xl font-black text-orange-500 leading-none tabular-nums" id="active-repair-display">{{ $activeJob->dailyProduction->actual_repair ?? 0 }}</span>
                                </div>
                                <div class="flex flex-col gap-2 mt-2">
                                    <button onclick="stepInput('active-repair-{{ $activeJob->id }}', 1, {{ $activeJob->id }})" class="w-full py-2 rounded-xl bg-orange-500/10 border border-orange-500/20 text-orange-400 font-black text-xs sm:text-sm hover:bg-orange-500 hover:text-white transition-all active:scale-95 flex items-center justify-center gap-1">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>+1
                                    </button>
                                    <div class="flex items-center gap-1.5">
                                        <input type="number" id="manual-repair-{{ $activeJob->id }}" placeholder="0" class="min-w-0 flex-1 bg-white border border-slate-300 rounded-lg px-2.5 py-2 text-sm text-slate-800 font-bold outline-none focus:border-orange-500 transition" onkeydown="if(event.key==='Enter'){manualStep('active-repair-{{ $activeJob->id }}','manual-repair-{{ $activeJob->id }}',{{ $activeJob->id }})}">
                                        <button onclick="manualStep('active-repair-{{ $activeJob->id }}','manual-repair-{{ $activeJob->id }}',{{ $activeJob->id }})" class="px-3 py-2 rounded-lg bg-orange-500 hover:bg-orange-400 text-white font-black text-xs transition-all active:scale-95">Go</button>
                                    </div>
                                </div>
                            </div>

                            <!-- REJECT Counter -->
                            <div class="flex-1 min-w-[150px] bg-white p-3 rounded-2xl border border-slate-200 flex flex-col justify-between">
                                <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                                    <span class="text-[10px] sm:text-xs font-black text-slate-500 uppercase tracking-wider">Reject</span>
                                    <span class="text-3xl sm:text-4xl font-black text-red-500 leading-none tabular-nums" id="active-reject-display">{{ $activeJob->dailyProduction->actual_reject ?? 0 }}</span>
                                </div>
                                <div class="flex flex-col gap-2 mt-2">
                                    <button onclick="stepInput('active-reject-{{ $activeJob->id }}', 1, {{ $activeJob->id }})" class="w-full py-2 rounded-xl bg-red-500/10 border border-red-500/20 text-red-400 font-black text-xs sm:text-sm hover:bg-red-500 hover:text-white transition-all active:scale-95 flex items-center justify-center gap-1">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>+1
                                    </button>
                                    <div class="flex items-center gap-1.5">
                                        <input type="number" id="manual-reject-{{ $activeJob->id }}" placeholder="0" class="min-w-0 flex-1 bg-white border border-slate-300 rounded-lg px-2.5 py-2 text-sm text-slate-800 font-bold outline-none focus:border-red-500 transition" onkeydown="if(event.key==='Enter'){manualStep('active-reject-{{ $activeJob->id }}','manual-reject-{{ $activeJob->id }}',{{ $activeJob->id }})}">
                                        <button onclick="manualStep('active-reject-{{ $activeJob->id }}','manual-reject-{{ $activeJob->id }}',{{ $activeJob->id }})" class="px-3 py-2 rounded-lg bg-red-500 hover:bg-red-400 text-white font-black text-xs transition-all active:scale-95">Go</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                @else
                <!-- Dandori State Placeholder -->
                <div class="p-5 bg-white border border-slate-200 rounded-3xl h-full flex items-center justify-center min-h-[220px]">
                    <div class="text-center">
                        <div class="w-12 h-12 rounded-full bg-amber-500/10 flex items-center justify-center mx-auto mb-3 text-amber-500 border border-amber-500/20">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                        </div>
                        <p class="text-sm font-black text-amber-500 uppercase tracking-widest">Dandori Setup Active</p>
                        <p class="text-xs sm:text-sm text-slate-500 font-bold mt-1.5 max-w-sm mx-auto leading-relaxed">Selesaikan persiapan (Dandori) untuk mengaktifkan Performance & Entry Console produksi.</p>
                    </div>
                </div>
                @endif
                
                {{-- Hidden inputs for active job (repair/reject fallback) --}}
                <div class="hidden">
                    <input type="number" id="active-repair-{{ $activeJob->id }}" value="">
                    <input type="number" id="active-reject-{{ $activeJob->id }}" value="">
                </div>
            </div>

            <!-- Operator Console (Right Area) -->
            <div class="lg:col-span-3">
                @php
                    $activeDowntime = $activeJob->downtimes->whereNull('finish_time')
                        ->filter(fn($dt) => $dt->start_time >= $curShiftStart && $dt->start_time < $curShiftEnd)
                        ->sortByDesc('start_time')->first();
                    $dtType = $activeDowntime ? strtolower($activeDowntime->jenis_downtime) : '';
                    $alertBg = 'bg-red-500/10 border-red-500/30';
                    $alertText = 'text-red-500';
                    $alertTitle = 'DOWNTIME';
                    $alertDesc = 'DOWNTIME';
                    if ($openFirstCheck) {
                        $alertBg = 'bg-purple-500/10 border-purple-500/30';
                        $alertText = 'text-purple-600';
                        $alertTitle = '1st Check';
                        $alertDesc = 'PROSES FIRST CHECK (SETTING DIES)';
                    } elseif ($dtType === 'dandori' || $openDandori) {
                        $alertBg = 'bg-amber-500/10 border-amber-500/30';
                        $alertText = 'text-amber-500';
                        $alertTitle = 'Dandori (Persiapan)';
                        $alertDesc = 'PROSES DANDORI & SETTING DIES';
                    } elseif ($dtType === 'break time') {
                        $alertBg = 'bg-indigo-500/10 border-indigo-500/30';
                        $alertText = 'text-indigo-400';
                        $alertTitle = 'Break Time';
                        $alertDesc = 'WAKTU ISTIRAHAT OPERATOR';
                    } elseif ($dtType === 'try out') {
                        $alertBg = 'bg-orange-500/10 border-orange-500/30';
                        $alertText = 'text-orange-400';
                        $alertTitle = 'Try Out';
                        $alertDesc = 'TRY OUT MESIN / DIES';
                    } elseif ($activeDowntime) {
                        $alertTitle = 'DOWNTIME - ' . strtoupper($activeDowntime->jenis_downtime);
                        if (!empty($activeDowntime->problem) && !in_array($activeDowntime->problem, ['-', 'MENUNGGU PROSES MULAI (IDLE TIME)'])) {
                            $alertDesc = strtoupper($activeDowntime->problem);
                        } else {
                            $alertDesc = 'DOWNTIME ' . strtoupper($activeDowntime->jenis_downtime);
                        }
                    }
                @endphp

                @if(!$effectiveStartedAt && !$isRunningStatus && !$isDandori && !$firstDandori && (strtolower($activeJob->status) === 'pending'))
                <div class="p-4 bg-white border border-slate-200 rounded-3xl min-h-[260px] flex flex-col h-full">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
                        <span class="text-xs sm:text-sm font-black text-slate-500 uppercase tracking-widest">Operator Console</span>
                        <span class="text-[9px] sm:text-[10px] text-amber-500 font-bold uppercase tracking-wider">Pending</span>
                    </div>
                    <button onclick="jsStartDandori({{ $activeJob->id }})" class="w-full mt-auto py-4 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white font-black text-base shadow-md transition-all flex items-center justify-center gap-2.5 group active:translate-y-0.5">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 fill-current" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 14.5v-9l6 4.5-6 4.5z"/></svg>
                        Mulai Dandori
                    </button>
                </div>

                @elseif($isDandori)
                <div class="p-4 bg-white border border-slate-200 rounded-3xl min-h-[260px] flex flex-col h-full">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
                        <span class="text-xs sm:text-sm font-black text-slate-500 uppercase tracking-widest">Operator Console</span>
                        <div class="flex items-center gap-2">
                            @if($hasActiveNonDandoriDt)
                                <div class="w-1.5 h-1.5 rounded-full bg-red-500 animate-pulse"></div>
                                <span class="text-[9px] sm:text-[10px] text-red-500 font-bold uppercase tracking-wider">Downtime</span>
                            @elseif($openFirstCheck)
                                <div class="w-1.5 h-1.5 rounded-full bg-purple-500 animate-pulse"></div>
                                <span class="text-[9px] sm:text-[10px] text-purple-500 font-bold uppercase tracking-wider">1st Check</span>
                            @else
                                <div class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></div>
                                <span class="text-[9px] sm:text-[10px] text-amber-500 font-bold uppercase tracking-wider">Dandori</span>
                            @endif
                        </div>
                    </div>

                    @php
                        $alertTimerStart = null;
                        if ($openFirstCheck && $openFirstCheck->start_time) {
                            $alertTimerStart = $openFirstCheck->start_time;
                        } elseif ($activeDowntime && $activeDowntime->start_time) {
                            $alertTimerStart = $activeDowntime->start_time;
                        } elseif ($openDandori && $openDandori->start_time) {
                            $alertTimerStart = $openDandori->start_time;
                        }
                        $dtElapsed1 = $alertTimerStart ? max(0, \Carbon\Carbon::parse($alertTimerStart)->diffInSeconds(now())) : 0;
                        $hasActiveAlert = ($activeDowntime !== null) || ($openFirstCheck !== null) || ($openDandori !== null);
                    @endphp
                    <div id="active-downtime-alert-box" class="{{ $hasActiveAlert ? '' : 'hidden' }} {{ $alertBg }} border-2 rounded-2xl p-4 text-center mb-6 transition-all duration-300">
                        <p id="active-downtime-title" class="text-[10px] sm:text-xs font-black {{ $alertText }} uppercase tracking-widest mb-1">{{ $alertTitle }}</p>
                        <p id="active-downtime-timer-{{ $activeJob->id }}" class="text-2xl font-black text-slate-800 tracking-tighter tabular-nums leading-none">{{ sprintf('%02d:%02d:%02d', intdiv($dtElapsed1, 3600), intdiv($dtElapsed1 % 3600, 60), $dtElapsed1 % 60) }}</p>
                    </div>

                    @php
                        $hasCompletedFirstCheck = \App\Models\Dandori::where('next_job_id', $activeJob->id)
                            ->where(function($q) {
                                $q->where('jenis_dandori', '1st_check')
                                  ->orWhere('activity', '1ST CHECK');
                            })
                            ->whereNotNull('finish_time')
                            ->exists();
                    @endphp

                    <div id="control-board-actions" class="mt-3 flex flex-col gap-3">
                        @if($openFirstCheck || $hasCompletedFirstCheck)
                            {{-- Jika 1st Check sudah dimulai atau selesai: LANGSUNG satu tombol: Stop & Lanjut Produksi --}}
                            <div class="flex items-center gap-2">
                                <button type="button" id="stop-dandori-btn-{{ $activeJob->id }}" onclick="jsStopDandori({{ $activeJob->id }})" class="flex-1 py-3.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-black text-sm shadow-md transition-all flex items-center justify-center gap-2 active:translate-y-0.5 cursor-pointer">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M6 6h12v12H6z"/></svg>
                                    Stop &amp; Lanjut Produksi
                                </button>
                                <button type="button" onclick="jsCancelDandori({{ $activeJob->id }})" class="px-3.5 py-3.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-600 font-black text-xs transition-all active:scale-95" title="Batal Mulai Dandori / Reset Status">
                                    Batal
                                </button>
                            </div>
                        @else
                            {{-- Sebelum 1st Check dimulai: tombol Mulai 1st Check --}}
                            <div class="flex items-center gap-2">
                                <button type="button" id="firstcheck-btn-{{ $activeJob->id }}" onclick="jsStartFirstCheck({{ $activeJob->id }})" class="flex-1 py-3.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-black text-sm shadow-md transition-all flex items-center justify-center gap-2 active:translate-y-0.5 cursor-pointer">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 14.5v-9l6 4.5-6 4.5z"/></svg>
                                    Mulai 1st Check
                                </button>
                                <button type="button" onclick="jsCancelDandori({{ $activeJob->id }})" class="px-3.5 py-3.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-600 font-black text-xs transition-all active:scale-95" title="Batal Mulai Dandori / Reset Status">
                                    Batal
                                </button>
                            </div>
                        @endif

                        {{-- Tombol Downtime (Full width) --}}
                        @if($hasActiveNonDandoriDt)
                            <button type="button" id="dandori_dt-btn-{{ $activeJob->id }}" onclick="handleDandoriDowntime({{ $activeJob->id }})" class="w-full py-3.5 rounded-xl bg-red-600 border border-red-700 text-white font-black text-sm uppercase tracking-wider flex items-center justify-center gap-2 shadow-lg shadow-red-900/20 hover:bg-red-700 transition-all active:translate-y-0.5 cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-current" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                Selesai Downtime
                            </button>
                        @else
                            <button type="button" id="dandori_dt-btn-{{ $activeJob->id }}" onclick="handleDandoriDowntime({{ $activeJob->id }})" class="w-full py-3 rounded-xl bg-red-500/10 border border-red-500/30 text-red-500 font-black text-sm uppercase tracking-wider flex items-center justify-center gap-2 hover:bg-red-500 hover:text-white transition-all active:translate-y-0.5 cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                Downtime
                            </button>
                        @endif
                    </div>

                    {{-- Seed JS state dari server saat page load --}}
                    @if($hasActiveNonDandoriDt && $activeDowntime)
                    <script>
                        (function() {
                            if (!window.runningDowntimes) window.runningDowntimes = {};
                            const key = '{{ $activeJob->id }}_dandori_dt';
                            if (!window.runningDowntimes[key]) {
                                window.runningDowntimes[key] = {
                                    id: {{ $activeDowntime->id }},
                                    start: new Date('{{ \Carbon\Carbon::parse($activeDowntime->start_time)->toIso8601String() }}'),
                                    jobId: {{ $activeJob->id }},
                                    btnType: 'dandori_dt',
                                    dtType: '{{ strtolower($activeDowntime->jenis_downtime) }}'
                                };
                            }
                        })();
                    </script>
                    @endif
                </div>

                @else
                <div class="p-4 bg-white border border-slate-200 rounded-3xl min-h-[260px] flex flex-col h-full">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
                        <span class="text-xs sm:text-sm font-black text-slate-500 uppercase tracking-widest">Operator Console</span>
                        <div class="flex items-center gap-2">
                            <div class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></div>
                            <span class="text-[9px] sm:text-[10px] text-emerald-500 font-bold uppercase tracking-wider">Produksi</span>
                        </div>
                    </div>

                    <div id="active-downtime-alert-box" class="{{ $activeDowntime ? '' : 'hidden' }} {{ $alertBg }} border-2 rounded-2xl p-4 text-center mb-6 transition-all duration-300">
                        <p id="active-downtime-title" class="text-[10px] sm:text-xs font-black {{ $alertText }} uppercase tracking-widest mb-1">{{ $alertTitle }}</p>
                        @php
                            $dtElapsed2 = 0;
                            if ($activeDowntime && $activeDowntime->start_time) {
                                $dtElapsed2 = max(0, \Carbon\Carbon::parse($activeDowntime->start_time)->diffInSeconds(now()));
                            }
                        @endphp
                        <p id="active-downtime-timer-{{ $activeJob->id }}" class="text-2xl font-black text-slate-800 tracking-tighter tabular-nums leading-none">{{ sprintf('%02d:%02d:%02d', intdiv($dtElapsed2, 3600), intdiv($dtElapsed2 % 3600, 60), $dtElapsed2 % 60) }}</p>
                    </div>

                    <div id="control-board-actions" class="flex flex-col gap-3 mt-3">
                        <button onclick="openDowntimeReport({{ $activeJob->id }}, null)" class="w-full py-3 rounded-xl bg-white border border-slate-300 text-slate-600 font-black text-sm uppercase tracking-wider transition-all flex items-center justify-center gap-2 hover:bg-slate-50 hover:border-slate-400 active:translate-y-0.5 group cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                            Cek List Downtime
                            <svg xmlns="http://http://www.w3.org/2000/svg" class="w-3.5 h-3.5 opacity-0 -translate-x-1 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-200 fill-current" viewBox="0 0 24 24"><path d="M18 13h-5v5c0 .55-.45 1-1 1s-1-.45-1-1v-5H6c-.55 0-1-.45-1-1s.45-1 1-1h5V6c0-.55.45-1 1-1s1 .45 1 1v5h5c.55 0 1 .45 1 1s-.45 1-1 1z"/></svg>
                        </button>
                        @php
                            $targetQtyVal = ($prodPlan?->plan ?? $activeJob->target_qty) ?? 0;
                        @endphp
                        <button onclick="finishJob({{ $activeJob->id }}, '{{ $activeJob->job_number }}', '{{ addslashes($activeJob->job_name) }}', {{ $targetQtyVal }})" class="w-full py-3 rounded-xl bg-red-600/10 border border-red-500/50 text-red-500 font-black text-sm uppercase tracking-wider transition-all flex items-center justify-center gap-2 group hover:bg-red-600 hover:text-white active:translate-y-0.5 cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"/></svg>
                            Selesaikan Job
                            <svg xmlns="http://http://www.w3.org/2000/svg" class="w-3.5 h-3.5 opacity-0 -translate-x-1 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-200 fill-current" viewBox="0 0 24 24"><path d="M18 13h-5v5c0 .55-.45 1-1 1s-1-.45-1-1v-5H6c-.55 0-1-.45-1-1s.45-1 1-1h5V6c0-.55.45-1 1-1s1 .45 1 1v5h5c.55 0 1 .45 1 1s-.45 1-1 1z"/></svg>
                        </button>
                    </div>

                    <div class="mt-auto pt-4 border-t border-slate-200">
                        <div class="grid grid-cols-2 gap-3">
                            <button type="button" id="downtime-btn-{{ $activeJob->id }}" onclick="handleQuickDowntime({{ $activeJob->id }}, 'downtime', 'downtime')" class="dt-btn relative w-full py-2.5 rounded-xl bg-red-500/10 border border-red-500/30 text-red-400 text-xs font-black uppercase flex items-center justify-center hover:bg-red-500 hover:text-white transition-all active:translate-y-0.5 group cursor-pointer">Downtime
                                <svg xmlns="http://www.w3.org/2000/svg" class="absolute right-3 top-1/2 -translate-y-1/2 -translate-x-1 w-3 h-3 opacity-0 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-200 fill-current" viewBox="0 0 24 24"><path d="M18 13h-5v5c0 .55-.45 1-1 1s-1-.45-1-1v-5H6c-.55 0-1-.45-1-1s.45-1 1-1h5V6c0-.55.45-1 1-1s1 .45 1 1v5h5c.55 0 1 .45 1 1s-.45 1-1 1z"/></svg>
                            </button>
                            <button type="button" id="tryout-btn-{{ $activeJob->id }}" onclick="handleQuickDowntime({{ $activeJob->id }}, 'tryout', 'try out')" class="to-btn relative w-full py-2.5 rounded-xl bg-orange-500/10 border border-orange-500/30 text-orange-400 text-xs font-black uppercase flex items-center justify-center hover:bg-orange-500 hover:text-white transition-all active:translate-y-0.5 group cursor-pointer">Try Out
                                <svg xmlns="http://www.w3.org/2000/svg" class="absolute right-3 top-1/2 -translate-y-1/2 -translate-x-1 w-3 h-3 opacity-0 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-200 fill-current" viewBox="0 0 24 24"><path d="M18 13h-5v5c0 .55-.45 1-1 1s-1-.45-1-1v-5H6c-.55 0-1-.45-1-1s.45-1 1-1h5V6c0-.55.45-1 1-1s1 .45 1 1v5h5c.55 0 1 .45 1 1s-.45 1-1 1z"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
                @endif
            </div>

            </div> {{-- end #active-work-area --}}
            
            {{-- REPAIR & REJECT INCIDENT LIST (per active job, loaded inline) --}}
            @if($effectiveStartedAt)
            <div class="lg:col-span-12 mt-4 pt-4 border-t border-slate-200">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 rounded bg-orange-100 flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-orange-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        </div>
                        <h3 class="text-xs font-black uppercase tracking-widest text-slate-500">Catatan Repair & Reject — Job Ini</h3>
                        <span id="rr-count-badge-{{ $activeJob->id }}" class="hidden text-[9px] font-black px-2 py-0.5 rounded-full bg-orange-100 text-orange-500 border border-orange-200">0</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="{{ route('operational.repair_reject.index', ['job_id' => $activeJob->id, 'line' => $activeJob->line, 'date' => $date ?? now()->toDateString()]) }}" class="text-[9px] font-black text-red-500 hover:text-red-600 uppercase tracking-widest flex items-center gap-1 group">
                            Lihat History R&R
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 transform group-hover:translate-x-1 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </a>
                        <span class="text-slate-300">|</span>
                        <button onclick="loadRRList({{ $activeJob->id }})" class="text-[9px] font-black text-slate-400 hover:text-slate-600 uppercase tracking-widest flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            Refresh
                        </button>
                    </div>
                </div>
                <div id="rr-list-container-{{ $activeJob->id }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 lg:grid-cols-6 gap-2">
                    <div class="col-span-full text-center py-4 text-xs text-slate-400 font-bold">Loading...</div>
                </div>
            </div>
            @endif

            </div> {{-- end #active-work-area --}}

            {{-- REKAM JEJAK --}}
            @if(isset($productionLogs) && $productionLogs->isNotEmpty() && isset($activeJob))
            <div class="lg:col-span-12 mt-8 pt-8 border-t border-slate-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 rounded bg-slate-100 flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <h3 class="text-xs font-black uppercase tracking-widest text-slate-500">Rekam Jejak Produksi</h3>
                    </div>
                    <div class="flex items-center gap-4">
                        <a href="{{ route('operational.job.logs.detail', $activeJob->id) }}" class="text-[9px] font-black text-red-500 hover:text-red-600 uppercase tracking-widest flex items-center gap-1 group">
                            Lihat Semua History
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 transform group-hover:translate-x-1 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </a>
                    </div>
                </div>
                <div id="rekam-jejak-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 lg:grid-cols-5 gap-3">
                    @foreach($productionLogs as $log)
                    <div class="bg-white border border-slate-200 p-3 rounded-xl flex items-center justify-between group hover:border-red-300 transition-all">
                        <div>
                            <p class="text-[8px] font-black text-slate-400 uppercase leading-none mb-1">{{ $log->created_at->format('H:i:s') }}</p>
                            <p class="text-xs font-black text-slate-800 leading-none">OK: {{ $log->ok_qty }} <span class="text-slate-400">|</span> <span class="text-orange-500">R: {{ $log->repair_qty ?? 0 }}</span> <span class="text-slate-400">|</span> <span class="text-red-500">X: {{ $log->reject_qty }}</span></p>
                        </div>
                        <div class="w-2 h-2 rounded-full bg-red-100 group-hover:bg-red-500 transition-colors"></div>
                    </div>
                    @endforeach
                    @if($productionLogs->count() >= 20)
                    <a href="{{ route('operational.job.logs.detail', $activeJob->id) }}" class="bg-slate-50 border border-dashed border-slate-300 p-3 rounded-xl flex items-center justify-center hover:border-red-300 transition-all cursor-pointer">
                        <span class="text-[10px] font-black text-red-500 uppercase tracking-widest">+ Lebih Banyak History</span>
                    </a>
                    @endif
                </div>
            </div>
            @endif
        </div>
    </div>
    @endif
@else
    {{-- STANDBY CARD --}}
    @php
        $firstJob = $pendingJobs->first();
    @endphp
    <div class="bg-slate-50 rounded-3xl p-6 md:p-12 shadow-lg shadow-red-900/5 border border-slate-200 text-slate-800 flex flex-col items-center justify-center text-center relative overflow-hidden min-h-[300px]">
        <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-red-500 via-red-400 to-transparent"></div>
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(239,68,68,0.03)_0%,transparent_70%)]"></div>
        <div class="relative z-10 flex flex-col items-center">
            <div class="w-20 h-20 rounded-3xl bg-red-50 border border-red-200 flex items-center justify-center mb-6 shadow-lg shadow-red-900/5">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-10 h-10 text-red-500 fill-current" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
            </div>
            <h2 class="text-2xl font-black text-slate-800 uppercase tracking-widest mb-2">Menunggu Dandori</h2>
            <p class="text-slate-500 text-sm max-w-md font-medium mb-8">Pilih job dari antrean PPC, lalu mulai proses dandori untuk item pertama.</p>

            <div class="w-full max-w-2xl">
                <div class="flex items-center gap-2 mb-3 ml-1">
                    <div class="w-1.5 h-4 bg-red-500 rounded-full"></div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Job Berikutnya</label>
                </div>
                <div class="flex flex-col sm:flex-row items-stretch gap-3 bg-white p-3 rounded-[2rem] border border-slate-200 shadow-sm">
                    <div class="flex-1 relative" id="custom-select-container">
                        <input type="hidden" id="standby-job-select" value="{{ $firstJob ? $firstJob->id : '' }}">
                        <button type="button" onclick="toggleCustomSelect()" id="custom-select-trigger" class="w-full h-14 bg-slate-50 hover:bg-slate-100 border border-slate-300 rounded-2xl px-6 flex items-center justify-between text-sm text-slate-900 hover:border-red-400 transition-all outline-none shadow-sm group/select font-bold">
                            <span id="custom-select-label" class="truncate text-slate-800 font-extrabold">
                                @if($firstJob)
                                    {{ $firstJob->job_name ?: (strpos($firstJob->job_number, '-') !== false ? substr($firstJob->job_number, 0, strrpos($firstJob->job_number, '-')) : $firstJob->job_number) }} ({{ strpos($firstJob->job_number, '-') !== false ? substr($firstJob->job_number, 0, strrpos($firstJob->job_number, '-')) : $firstJob->job_number }})
                                @else
                                    <span class="text-slate-400 font-medium">Tidak ada antrean job</span>
                                @endif
                            </span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-slate-500 group-hover/select:text-red-500 transition-transform duration-300 shrink-0 ml-2" id="custom-select-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>

                        <div id="custom-select-menu" class="hidden absolute bottom-full mb-3 left-0 right-0 bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden z-[110] max-h-60 overflow-y-auto">
                            <div class="px-4 py-3 border-b border-slate-200 bg-slate-100 flex items-center justify-between">
                                <span class="text-[9px] font-black text-slate-500 uppercase tracking-widest">Urutan Antrean Jadwal PPC</span>
                                <span class="text-[8px] font-black text-red-600 px-2 py-0.5 rounded-full bg-red-100 border border-red-200">Sesuai Urutan</span>
                            </div>
                            <div class="p-2 space-y-1">
                                @forelse($pendingJobs as $index => $pj)
                                @php
                                    $pjCleanNo = strpos($pj->job_number, '-') !== false ? substr($pj->job_number, 0, strrpos($pj->job_number, '-')) : $pj->job_number;
                                    $pjDisplayName = ($pj->job_name ?: $pjCleanNo) . ' (' . $pjCleanNo . ')';
                                @endphp
                                <div class="flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-50 hover:bg-red-50 border border-transparent hover:border-red-200 transition-all group/item cursor-pointer" onclick="selectCustomItem({{ $pj->id }}, '{{ addslashes($pjDisplayName) }}')">
                                    <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 flex items-center justify-center text-[10px] font-black text-slate-700 group-hover/item:bg-red-600 group-hover/item:text-white group-hover/item:border-red-600 transition-all shadow-sm">
                                        {{ $index + 1 }}
                                    </div>
                                    <div class="flex-1 min-w-0 text-left">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-[10px] font-black text-slate-500 uppercase leading-none mb-1 group-hover/item:text-red-600">{{ $pjCleanNo }}</p>
                                            @if($index === 0)
                                                <span class="text-[8px] font-black text-red-600 uppercase bg-red-100 px-1.5 py-0.5 rounded">Item Pertama (Aktif)</span>
                                            @endif
                                        </div>
                                        <p class="text-xs font-black text-slate-800 group-hover/item:text-slate-900 truncate">{{ $pj->job_name ?: $pjCleanNo }}</p>
                                    </div>
                                </div>
                                @empty
                                <div class="px-4 py-8 text-center">
                                    <p class="text-xs text-slate-400 font-bold uppercase tracking-widest">Tidak ada antrean job</p>
                                </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    <button onclick="enqueueJob(document.getElementById('standby-job-select').value)" class="h-14 px-4 md:px-8 rounded-2xl bg-red-600 hover:bg-red-500 text-white font-black text-[10px] md:text-xs shadow-lg shadow-red-600/25 transition-all uppercase tracking-widest flex items-center justify-center gap-3 group/btn w-full md:w-auto md:min-w-[200px]">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 fill-current" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        <span>MULAI DANDORI</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif
