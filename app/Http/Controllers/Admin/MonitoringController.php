<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Machine;
use App\Models\MachineLog;
use App\Models\Downtime;
use App\Models\LineMaster;
use Carbon\Carbon;

class MonitoringController extends Controller
{

    public function line()
    {
        $lines = LineMaster::where('status', 'active')
            ->select('line_name')->distinct()->pluck('line_name')->toArray();
        $selectedDate = request('date', now()->toDateString());
        $selectedShift = (int) request('shift', 1);
        $lineKpi = $this->buildLineKpi($selectedDate, $selectedShift);
        return view('monitoring.line', compact('lines', 'selectedDate', 'selectedShift', 'lineKpi'));
    }

    public function lineApiData()
    {
        $date  = request('date', now()->toDateString());
        $shift = (int) request('shift', 1);

        return response()->json(['line_kpi' => $this->buildLineKpi($date, $shift)]);
    }

    private function buildLineKpi(string $date, int $shift): array
    {
        $lines = LineMaster::where('status', 'active')
            ->select('line_name')->distinct()->pluck('line_name')->toArray();

        $dashService = app(\App\Services\DashboardRealtimeService::class);
        $statuses = \App\Services\LineStatusService::getStatuses($shift, $date);

        $lineKpi = [];
        foreach ($lines as $lineName) {
            $metrics = $dashService->getLineMetrics($lineName, $date, $shift);

            $kpiRows = $metrics['kpi'] ?? [];
            $meta = $metrics['meta'] ?? [];
            $detail = $metrics['detailData'] ?? [];

            $st = $statuses[$lineName] ?? ['label' => 'NOT RUNNING', 'color' => 'gray', 'pulse' => false];

            // Build jobs from QTY detail rows
            $jobs = [];
            $qtyDetail = $detail['QTY'][$lineName] ?? [];
            foreach ($qtyDetail['rows'] ?? [] as $r) {
                $jobs[] = [
                    'job_number'   => $r['item'] ?? '-',
                    'job_name'     => $r['item'] ?? '-',
                    'actual_ok'    => $r['ok'] ?? 0,
                    'actual_repair'=> $r['repair'] ?? 0,
                    'actual_reject'=> $r['reject'] ?? 0,
                    'target_qty'   => (int) ($r['target_qty'] ?? 0),
                    'actual_qty'   => ($r['ok'] ?? 0) + ($r['repair'] ?? 0) + ($r['reject'] ?? 0),
                    'status'       => $r['status'] ?? 'pending',
                    'segments'     => [],
                ];
            }

            // Build downtimeByType from TOTAL_DT detail rows
            $downtimeByType = [];
            $dtDetail = $detail['TOTAL_DT'][$lineName] ?? [];
            foreach ($dtDetail['rows'] ?? [] as $dt) {
                $jenis = $dt['jenis'] ?? 'other';
                if (!isset($downtimeByType[$jenis])) {
                    $downtimeByType[$jenis] = 0;
                }
                $downtimeByType[$jenis] += ($dt['durasi'] ?? 0) * 60;
            }

            $lineKpi[$lineName] = [
                'rows'           => $kpiRows,
                'status'         => $st,
                'running'        => $st['label'] === 'PRODUCTION',
                'jobs'           => $jobs,
                'downtimeByType' => $downtimeByType,
            ];
        }

        return $lineKpi;
    }

    public function tv()
    {
        $alerts = collect([
            (object)['line' => 'A','message' => 'Reject Rate High'],
            (object)['line' => 'B','message' => 'Machine Stop'],
            (object)['line' => 'C','message' => 'Material Jam']
        ]);

        $lines = collect([
            (object)['name' => 'A', 'status' => 'running'],
            (object)['name' => 'B', 'status' => 'downtime'],
            (object)['name' => 'C', 'status' => 'slow'],
            (object)['name' => 'D', 'status' => 'running'],
        ]);

        $totalProduction = 24850;
        $averageSpeed = 480;
        $activeLines = 3;

        return view('monitoring.tv', compact(
            'alerts',
            'lines',
            'totalProduction',
            'averageSpeed',
            'activeLines'
        ));
    }

    // MACHINE STATUS
    public function machine_status(Request $request)
    {
        $date = $request->date ?? now()->toDateString();

        $machines = Machine::with(['logs' => function($q) use ($date){
            $q->whereDate('created_at', $date)
              ->latest();
        }])->get();

        $machines = $machines->map(function($machine){

            $latestLog = $machine->logs->first();
            $status = $latestLog->status ?? 'unknown';

            $downtime = '-';

            if($status === 'downtime' && $latestLog?->downtime_start){
                $start = Carbon::parse($latestLog->downtime_start);
                $end = $latestLog->downtime_end 
                    ? Carbon::parse($latestLog->downtime_end)
                    : now();

                $downtime = $start->diffInMinutes($end) . ' min';
            }

            return (object)[
                'name' => $machine->name,
                'line' => $machine->line,
                'status' => $status,
                'downtime' => $downtime
            ];
        });

        return view('monitoring.machine_status', compact('machines'));
    }

    public function index()
    {
        return redirect()->route('monitoring.line');
    }

    public function history(string $type, Request $request)
    {
        $validTypes = ['downtime', 'break'];
        if (!in_array($type, $validTypes)) {
            abort(404);
        }

        $selectedDate = $request->date ?? now()->toDateString();
        $selectedLine = $request->line ?? '';
        $selectedShift = (int) $request->get('shift', 0);
        $planId = $request->plan_id;
        $jobId = $request->job_id;

        $query = Downtime::with('jobMaster')
            ->whereDate('start_time', $selectedDate);

        // Filter by specific job if provided
        if ($jobId) {
            $query->where('job_master_id', $jobId);
        }

        // Filter by specific plan if provided (from LKH DT link)
        if ($planId) {
            $plan = \App\Models\ProductionPlan::find($planId);
            if ($plan && trim($plan->job_no ?? '')) {
                $jobNumber = trim($plan->job_no);
                $query->whereHas('jobMaster', function($q) use ($jobNumber) {
                    $q->where('job_number', 'like', $jobNumber . '%');
                });
            }
        }

        // Filter by specific jenis_downtime if provided (from analytics links)
        $cleanJenis = null;
        if ($jenis = $request->jenis) {
            $cleanJenis = strtolower(trim(str_replace('+', ' ', $jenis)));
            $query->whereRaw('LOWER(TRIM(jenis_downtime)) = ?', [$cleanJenis]);
        }

        if ($type === 'downtime') {
            if (!$cleanJenis || !in_array($cleanJenis, ['try out', 'tryout', 'repair', 'reject', 'quality', 'qcheck', 'q check'])) {
                $query->whereNotIn('jenis_downtime', ['break time', 'break', 'dandori', 'idle', 'idle time', 'qcheck', 'q check', 'quality', 'try out', 'tryout', 'repair', 'reject']);
            }
        } elseif ($type === 'break') {
            $query->whereIn('jenis_downtime', ['break time', 'break']);
        }

        if ($selectedLine) {
            $query->whereHas('jobMaster', function($q) use ($selectedLine) {
                $q->where('line', $selectedLine);
            });
        }

        if ($selectedShift === 1) {
            $query->whereTime('start_time', '>=', '07:30:00')
                  ->whereTime('start_time', '<', '21:00:00');
        } elseif ($selectedShift === 2) {
            $query->where(function($q) {
                $q->whereTime('start_time', '>=', '21:00:00')
                  ->orWhereTime('start_time', '<', '07:30:00');
            });
        }

        $records = $query->with(['hambatanJalur.leaderSigner'])->orderBy('start_time', 'desc')->paginate(50);

        // Ringkasan rentang tanggal & 7 tanggal terbaru (di-cache 5 menit agar ringan)
        $summaryData = \Illuminate\Support\Facades\Cache::remember("monitoring_history_dates_{$type}", 300, function () use ($type) {
            $summaryQuery = Downtime::whereNotNull('start_time');
            if ($type === 'downtime') {
                $summaryQuery->whereNotIn('jenis_downtime', ['break time', 'break', 'dandori', 'idle', 'idle time', 'qcheck', 'q check', 'quality', 'try out', 'tryout', 'repair', 'reject']);
            } elseif ($type === 'break') {
                $summaryQuery->whereIn('jenis_downtime', ['break time', 'break']);
            }
            $dateSummary = $summaryQuery
                ->selectRaw('DATE(start_time) as dt_date, COUNT(*) as total')
                ->groupBy(\Illuminate\Support\Facades\DB::raw('DATE(start_time)'))
                ->orderByDesc('dt_date')
                ->get();

            return [
                'max' => $dateSummary->first()?->dt_date,
                'min' => $dateSummary->last()?->dt_date,
                'total' => (int) $dateSummary->sum('total'),
                'recent' => $dateSummary->take(7)->values(),
            ];
        });

        $availableMaxDate = $summaryData['max'];
        $availableMinDate = $summaryData['min'];
        $availableTotalCount = $summaryData['total'];
        $recentAvailableDates = $summaryData['recent'];

        // Peta Leader yang bertugas per Line + Shift (Pagi=1, Malam=2) agar tidak tertimpa antar shift
        $lineLeaders = [];
        foreach (\App\Models\LineAssignment::with('leaderUser')->get() as $la) {
            $leaderName = $la->leaderUser?->name;
            if (! $leaderName) continue;
            $norm = strtoupper(trim((string) $la->line_name));
            $short = preg_replace('/^(PRESS|LINE)\s+/', '', $norm);
            $shiftRaw = strtolower(trim((string) ($la->shift_name ?? '')));
            $shiftKey = (str_contains($shiftRaw, 'malam') || str_contains($shiftRaw, '2')) ? '2' : '1';
            $lineLeaders[$norm . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$short . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$norm] = $lineLeaders[$norm] ?? $leaderName;
            $lineLeaders[$short] = $lineLeaders[$short] ?? $leaderName;
        }

        $downtimeList = $records->map(function($d) {
            return [
                'id' => $d->id,
                'jenis' => $d->jenis_downtime,
                'problem' => $d->problem,
                'penyebab' => $d->penyebab,
                'action' => $d->action,
                'pic' => $d->pic,
            ];
        });

        $uneditedCount = Downtime::whereDate('start_time', $selectedDate)
            ->where(function($q) {
                $q->whereNull('problem')
                  ->orWhere('problem', '')
                  ->orWhere('problem', '-');
            })
            ->count();

        $lines = LineMaster::where('status', 'active')
            ->orderBy('line_name')
            ->pluck('line_name');

        return view('monitoring.history', compact(
            'type', 'selectedDate', 'selectedLine', 'selectedShift',
            'records', 'downtimeList', 'uneditedCount', 'lines',
            'availableMinDate', 'availableMaxDate', 'availableTotalCount',
            'recentAvailableDates', 'lineLeaders'
        ));
    }

    public function downtimeList(Request $request)
    {
        $selectedDate = $request->date ?? now()->toDateString();
        $selectedLine = $request->line ?? '';
        $selectedShift = (int) $request->get('shift', 0);

        $excluded = ['break time', 'dandori', 'idle', 'idle time', 'qcheck', 'q check', 'quality', 'try out', 'tryout', 'repair', 'reject'];

        // Ringkasan rentang tanggal & 7 tanggal terbaru (di-cache 5 menit agar ringan)
        $summaryData = \Illuminate\Support\Facades\Cache::remember('monitoring_downtime_list_dates', 300, function () use ($excluded) {
            $dateSummary = Downtime::whereNotIn('jenis_downtime', $excluded)
                ->whereNotNull('start_time')
                ->selectRaw('DATE(start_time) as dt_date, COUNT(*) as total')
                ->groupBy(\Illuminate\Support\Facades\DB::raw('DATE(start_time)'))
                ->orderByDesc('dt_date')
                ->get();

            return [
                'max' => $dateSummary->first()?->dt_date,
                'min' => $dateSummary->last()?->dt_date,
                'total' => (int) $dateSummary->sum('total'),
                'recent' => $dateSummary->take(7)->values(),
            ];
        });

        $availableMaxDate = $summaryData['max'];
        $availableMinDate = $summaryData['min'];
        $availableTotalCount = $summaryData['total'];
        $recentAvailableDates = $summaryData['recent'];

        // Peta Leader yang bertugas per Line + Shift (Pagi=1, Malam=2)
        $lineLeaders = [];
        foreach (\App\Models\LineAssignment::with('leaderUser')->get() as $la) {
            $leaderName = $la->leaderUser?->name;
            if (! $leaderName) continue;
            $norm = strtoupper(trim((string) $la->line_name));
            $short = preg_replace('/^(PRESS|LINE)\s+/', '', $norm);
            $shiftRaw = strtolower(trim((string) ($la->shift_name ?? '')));
            $shiftKey = (str_contains($shiftRaw, 'malam') || str_contains($shiftRaw, '2')) ? '2' : '1';
            $lineLeaders[$norm . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$short . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$norm] = $lineLeaders[$norm] ?? $leaderName;
            $lineLeaders[$short] = $lineLeaders[$short] ?? $leaderName;
        }

        $query = Downtime::with(['jobMaster', 'hambatanJalur.leaderSigner'])
            ->whereDate('start_time', $selectedDate)
            ->whereNotIn('jenis_downtime', $excluded);

        if ($selectedLine) {
            $query->whereHas('jobMaster', function($q) use ($selectedLine) {
                $q->where('line', $selectedLine);
            });
        }

        if ($selectedShift === 1) {
            $query->whereTime('start_time', '>=', '07:30:00')
                  ->whereTime('start_time', '<', '21:00:00');
        } elseif ($selectedShift === 2) {
            $query->where(function($q) {
                $q->whereTime('start_time', '>=', '21:00:00')
                  ->orWhereTime('start_time', '<', '07:30:00');
            });
        }

        $records = $query->with(['hambatanJalur.leaderSigner'])->orderBy('start_time', 'desc')->paginate(50);

        // Ringkasan rentang tanggal & 7 tanggal terbaru (di-cache 5 menit agar ringan)
        $summaryData = \Illuminate\Support\Facades\Cache::remember("monitoring_history_dates_{$type}", 300, function () use ($type) {
            $summaryQuery = Downtime::whereNotNull('start_time');
            if ($type === 'downtime') {
                $summaryQuery->whereNotIn('jenis_downtime', ['break time', 'break', 'dandori', 'idle', 'idle time', 'qcheck', 'q check', 'quality', 'try out', 'tryout', 'repair', 'reject']);
            } elseif ($type === 'break') {
                $summaryQuery->whereIn('jenis_downtime', ['break time', 'break']);
            }
            $dateSummary = $summaryQuery
                ->selectRaw('DATE(start_time) as dt_date, COUNT(*) as total')
                ->groupBy(\Illuminate\Support\Facades\DB::raw('DATE(start_time)'))
                ->orderByDesc('dt_date')
                ->get();

            return [
                'max' => $dateSummary->first()?->dt_date,
                'min' => $dateSummary->last()?->dt_date,
                'total' => (int) $dateSummary->sum('total'),
                'recent' => $dateSummary->take(7)->values(),
            ];
        });

        $availableMaxDate = $summaryData['max'];
        $availableMinDate = $summaryData['min'];
        $availableTotalCount = $summaryData['total'];
        $recentAvailableDates = $summaryData['recent'];

        // Peta Leader yang bertugas per Line + Shift (Pagi=1, Malam=2) agar tidak tertimpa antar shift
        $lineLeaders = [];
        foreach (\App\Models\LineAssignment::with('leaderUser')->get() as $la) {
            $leaderName = $la->leaderUser?->name;
            if (! $leaderName) continue;
            $norm = strtoupper(trim((string) $la->line_name));
            $short = preg_replace('/^(PRESS|LINE)\s+/', '', $norm);
            $shiftRaw = strtolower(trim((string) ($la->shift_name ?? '')));
            $shiftKey = (str_contains($shiftRaw, 'malam') || str_contains($shiftRaw, '2')) ? '2' : '1';
            $lineLeaders[$norm . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$short . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$norm] = $lineLeaders[$norm] ?? $leaderName;
            $lineLeaders[$short] = $lineLeaders[$short] ?? $leaderName;
        }

        $downtimeList = $records->map(function($d) {
            return [
                'id' => $d->id,
                'jenis' => $d->jenis_downtime,
                'problem' => $d->problem,
                'penyebab' => $d->penyebab,
                'action' => $d->action,
                'pic' => $d->pic,
            ];
        });

        $uneditedCount = Downtime::whereDate('start_time', $selectedDate)
            ->whereNotIn('jenis_downtime', $excluded)
            ->where(function($q) {
                $q->whereNull('problem')
                  ->orWhere('problem', '')
                  ->orWhere('problem', '-');
            })
            ->count();

        $lines = LineMaster::where('status', 'active')
            ->orderBy('line_name')
            ->pluck('line_name');

        return view('monitoring.downtime_list', compact(
            'selectedDate', 'selectedLine', 'selectedShift',
            'records', 'downtimeList', 'uneditedCount', 'lines',
            'availableMinDate', 'availableMaxDate', 'availableTotalCount',
            'recentAvailableDates', 'lineLeaders'
        ));
    }

    public function tryout(Request $request)
    {
        $selectedDate = $request->date ?? now()->toDateString();
        $selectedLine = $request->line ?? '';
        $selectedShift = (int) $request->get('shift', 0);

        $query = Downtime::with('jobMaster')
            ->whereDate('start_time', $selectedDate)
            ->whereIn('jenis_downtime', ['try out', 'tryout']);

        if ($selectedLine) {
            $query->whereHas('jobMaster', function($q) use ($selectedLine) {
                $q->where('line', $selectedLine);
            });
        }

        if ($selectedShift === 1) {
            $query->whereTime('start_time', '>=', '07:30:00')
                  ->whereTime('start_time', '<', '21:00:00');
        } elseif ($selectedShift === 2) {
            $query->where(function($q) {
                $q->whereTime('start_time', '>=', '21:00:00')
                  ->orWhereTime('start_time', '<', '07:30:00');
            });
        }

        $records = $query->with(['hambatanJalur.leaderSigner'])->orderBy('start_time', 'desc')->paginate(50);

        // Ringkasan rentang tanggal & 7 tanggal terbaru (di-cache 5 menit agar ringan)
        $summaryData = \Illuminate\Support\Facades\Cache::remember("monitoring_history_dates_{$type}", 300, function () use ($type) {
            $summaryQuery = Downtime::whereNotNull('start_time');
            if ($type === 'downtime') {
                $summaryQuery->whereNotIn('jenis_downtime', ['break time', 'break', 'dandori', 'idle', 'idle time', 'qcheck', 'q check', 'quality', 'try out', 'tryout', 'repair', 'reject']);
            } elseif ($type === 'break') {
                $summaryQuery->whereIn('jenis_downtime', ['break time', 'break']);
            }
            $dateSummary = $summaryQuery
                ->selectRaw('DATE(start_time) as dt_date, COUNT(*) as total')
                ->groupBy(\Illuminate\Support\Facades\DB::raw('DATE(start_time)'))
                ->orderByDesc('dt_date')
                ->get();

            return [
                'max' => $dateSummary->first()?->dt_date,
                'min' => $dateSummary->last()?->dt_date,
                'total' => (int) $dateSummary->sum('total'),
                'recent' => $dateSummary->take(7)->values(),
            ];
        });

        $availableMaxDate = $summaryData['max'];
        $availableMinDate = $summaryData['min'];
        $availableTotalCount = $summaryData['total'];
        $recentAvailableDates = $summaryData['recent'];

        // Peta Leader yang bertugas per Line + Shift (Pagi=1, Malam=2) agar tidak tertimpa antar shift
        $lineLeaders = [];
        foreach (\App\Models\LineAssignment::with('leaderUser')->get() as $la) {
            $leaderName = $la->leaderUser?->name;
            if (! $leaderName) continue;
            $norm = strtoupper(trim((string) $la->line_name));
            $short = preg_replace('/^(PRESS|LINE)\s+/', '', $norm);
            $shiftRaw = strtolower(trim((string) ($la->shift_name ?? '')));
            $shiftKey = (str_contains($shiftRaw, 'malam') || str_contains($shiftRaw, '2')) ? '2' : '1';
            $lineLeaders[$norm . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$short . '|' . $shiftKey] = $leaderName;
            $lineLeaders[$norm] = $lineLeaders[$norm] ?? $leaderName;
            $lineLeaders[$short] = $lineLeaders[$short] ?? $leaderName;
        }

        $downtimeList = $records->map(function($d) {
            return [
                'id' => $d->id,
                'jenis' => $d->jenis_downtime,
                'problem' => $d->problem,
                'penyebab' => $d->penyebab,
                'action' => $d->action,
                'pic' => $d->pic,
            ];
        });

        $uneditedCount = Downtime::whereDate('start_time', $selectedDate)
            ->whereIn('jenis_downtime', ['try out', 'tryout'])
            ->where(function($q) {
                $q->whereNull('problem')
                  ->orWhere('problem', '')
                  ->orWhere('problem', '-');
            })
            ->count();

        $lines = LineMaster::where('status', 'active')
            ->orderBy('line_name')
            ->pluck('line_name');

        return view('monitoring.tryout', compact(
            'selectedDate', 'selectedLine', 'selectedShift',
            'records', 'downtimeList', 'uneditedCount', 'lines'
        ));
    }

    public function uneditedCount(Request $request)
    {
        $date = $request->date ?? now()->toDateString();

        $count = Downtime::whereDate('start_time', $date)
            ->where(function($q) {
                $q->whereNull('problem')
                  ->orWhere('problem', '')
                  ->orWhere('problem', '-');
            })
            ->count();

        return response()->json(['count' => $count]);
    }
}