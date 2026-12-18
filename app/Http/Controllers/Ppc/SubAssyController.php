<?php

namespace App\Http\Controllers\Ppc;

use App\Http\Controllers\Controller;
use App\Models\SubAssyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SubAssyController extends Controller
{
    public function index(Request $request)
    {
        $selectedDate = $request->get('date', Carbon::now()->toDateString());
        $activeTab = $request->get('tab', 'shift_1');
        $sort = $request->get('sort', 'excel'); // 'excel' (default: urutan asli Excel) or 'line' (urut Line 1-14)

        $allRows = SubAssyPlan::whereDate('plan_date', $selectedDate)
            ->orderBy('row_no')
            ->orderBy('id')
            ->get();

        $totalShift1 = (int) $allRows->sum('shift_1_qty');
        $totalShift2 = (int) $allRows->sum('shift_2_qty');
        $totalCombined = $totalShift1 + $totalShift2;

        $lineKeys = ['1', '1-CO', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14'];
        $resolveLineKey = function ($r): string {
            $raw = strtoupper(trim((string) ($r->line_raw ?? '')));
            if (preg_match('/1\s*-?\s*CO/', $raw)) {
                return '1-CO';
            }
            if ($r->line_number !== null) {
                return (string) (int) $r->line_number;
            }
            if (preg_match('/(\d+)/', $raw, $lm)) {
                return (string) (int) $lm[1];
            }
            return '';
        };

        $lineCounts = [];
        foreach ($lineKeys as $lk) {
            $lineCounts[$lk] = (int) $allRows->filter(fn ($r) => $resolveLineKey($r) === $lk)->sum('total');
        }

        if ($activeTab === 'shift_1') {
            $filtered = $allRows->filter(fn ($r) => (int) $r->shift_1_qty > 0)
                ->map(function ($r) {
                    $clone = clone $r;
                    $clone->total = (int) $r->shift_1_qty;
                    return $clone;
                })
                ->values();
        } elseif ($activeTab === 'shift_2') {
            $filtered = $allRows->filter(fn ($r) => (int) $r->shift_2_qty > 0)
                ->map(function ($r) {
                    $clone = clone $r;
                    $clone->total = (int) $r->shift_2_qty;
                    return $clone;
                })
                ->values();
        } elseif (preg_match('/^line_(.+)$/', $activeTab, $m)) {
            $lineKey = $m[1];
            $filtered = $allRows->filter(fn ($r) => $resolveLineKey($r) === $lineKey)->values();
        } else {
            $filtered = $allRows->values();
        }

        if ($activeTab === 'shift_1' || $activeTab === 'shift_2') {
            if ($sort === 'line') {
                $filtered = $filtered->sortBy(function ($r) {
                    $num = 999;
                    if ($r->line_number !== null) {
                        $num = (int) $r->line_number;
                    } elseif (preg_match('/(\d+)/', (string) ($r->line_raw ?? ''), $lm)) {
                        $num = (int) $lm[1];
                    }
                    return [$num, (int) ($r->row_no ?? 999999), (int) $r->id];
                })->values();
            }
        }

        $perPage = 20;
        $page = max(1, (int) $request->get('page', 1));
        $items = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('ppc.planning.sub_assy', compact(
            'selectedDate',
            'activeTab',
            'sort',
            'totalShift1',
            'totalShift2',
            'totalCombined',
            'lineCounts',
            'items'
        ));
    }

    public function update(Request $request, int $id)
    {
        $request->validate([
            'tab' => 'required|in:shift_1,shift_2',
            'total' => 'nullable|integer|min:0',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        $plan = SubAssyPlan::findOrFail($id);
        $tab = $request->input('tab');

        if ($request->has('total')) {
            $val = (int) $request->input('total', 0);
            if ($tab === 'shift_1') {
                $plan->shift_1_qty = $val;
            } else {
                $plan->shift_2_qty = $val;
            }
            $plan->total = (int) $plan->shift_1_qty + (int) $plan->shift_2_qty;
        }

        if ($request->has('keterangan')) {
            $ket = trim((string) $request->input('keterangan', ''));
            $plan->keterangan = $ket !== '' ? $ket : null;
        }

        $plan->save();

        $dateStr = $plan->plan_date instanceof Carbon ? $plan->plan_date->toDateString() : (string) $plan->plan_date;
        $totals = SubAssyPlan::whereDate('plan_date', $dateStr)
            ->selectRaw('COALESCE(SUM(shift_1_qty), 0) as s1, COALESCE(SUM(shift_2_qty), 0) as s2')
            ->first();

        $s1 = (int) ($totals->s1 ?? 0);
        $s2 = (int) ($totals->s2 ?? 0);

        return response()->json([
            'ok' => true,
            'total_shift_1' => $s1,
            'total_shift_2' => $s2,
            'total_combined' => $s1 + $s2,
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
            'plan_date' => 'required|date',
            'import_mode' => 'nullable|in:qty_only,all',
        ]);

        $planDate = Carbon::parse($request->input('plan_date'))->toDateString();
        $importMode = $request->input('import_mode', 'qty_only');

        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        try {
            $filePath = $request->file('file')->getRealPath();
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);

            // Hanya muat sheet "QTY PPC" saja agar hemat RAM & tidak timeout
            $targetSheetName = null;
            if (method_exists($reader, 'listWorksheetNames')) {
                $sheetNames = $reader->listWorksheetNames($filePath);
                foreach ($sheetNames as $name) {
                    if (strtoupper(trim((string) $name)) === 'QTY PPC') {
                        $targetSheetName = $name;
                        break;
                    }
                }
                if ($targetSheetName !== null && method_exists($reader, 'setLoadSheetsOnly')) {
                    $reader->setLoadSheetsOnly([$targetSheetName]);
                } elseif (!empty($sheetNames) && method_exists($reader, 'setLoadSheetsOnly')) {
                    $reader->setLoadSheetsOnly([$sheetNames[0]]);
                }
            }

            $spreadsheet = $reader->load($filePath);
            $sheet = $targetSheetName !== null
                ? ($spreadsheet->getSheetByName($targetSheetName) ?? $spreadsheet->getActiveSheet())
                : $spreadsheet->getActiveSheet();

            // Baca nilai sel menggunakan cached formula value (getOldCalculatedValue) agar tidak hitung ulang formula lintas sheet
            $rows = [];
            $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            $highestColIndex = min($highestColIndex, 30); // Cukup baca maks 30 kolom pertama
            $highestRow = $sheet->getHighestDataRow();

            for ($rIdx = 1; $rIdx <= $highestRow; $rIdx++) {
                $rowVals = [];
                for ($cIdx = 1; $cIdx <= $highestColIndex; $cIdx++) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx);
                    $cell = $sheet->getCell($colLetter . $rIdx);
                    $val = $cell->getValue();
                    if (is_string($val) && str_starts_with($val, '=')) {
                        $cached = $cell->getOldCalculatedValue();
                        $val = ($cached !== null) ? $cached : $val;
                    }
                    $rowVals[] = $val;
                }
                $rows[] = $rowVals;
            }
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            // Deteksi baris header (cari kolom JOB NO DELIVERY, LINE, SIF 1, SIF 2)
            $headerIdx = null;
            $colMap = [];
            $maxScan = min(20, count($rows));

            for ($i = 0; $i < $maxScan; $i++) {
                $row = $rows[$i] ?? [];
                $normalized = array_map(fn ($v) => strtoupper(preg_replace('/\s+/', ' ', trim((string) $v))), $row);

                $jobCol = null;
                $lineCol = null;
                $sif1Col = null;
                $sif2Col = null;

                foreach ($normalized as $colIdx => $val) {
                    if ($val === '') continue;
                    if (str_contains($val, 'JOB NO')) $jobCol = $colIdx;
                    elseif ($val === 'LINE') $lineCol = $colIdx;
                    elseif (preg_match('/^(SIF|SHIFT)\s*1$/', $val)) $sif1Col = $colIdx;
                    elseif (preg_match('/^(SIF|SHIFT)\s*2$/', $val)) $sif2Col = $colIdx;
                }

                if ($jobCol !== null && $lineCol !== null && ($sif1Col !== null || $sif2Col !== null)) {
                    $headerIdx = $i;
                    $colMap = [
                        'no' => null,
                        'job' => $jobCol,
                        'line' => $lineCol,
                        'sif1' => $sif1Col,
                        'sif2' => $sif2Col,
                        'total' => null,
                        'qty_plt' => null,
                        'customer' => null,
                        'stock' => null,
                        'qty_day' => null,
                        'strange_stock' => null,
                        'ket' => null,
                    ];

                    foreach ($normalized as $colIdx => $val) {
                        if ($val === 'NO') $colMap['no'] = $colIdx;
                        elseif ($val === 'TOTAL') $colMap['total'] = $colIdx;
                        elseif (str_contains($val, 'QTY') && str_contains($val, 'PLT')) $colMap['qty_plt'] = $colIdx;
                        elseif ($val === 'CUSTOMER') $colMap['customer'] = $colIdx;
                        elseif ($val === 'STOCK') $colMap['stock'] = $colIdx;
                        elseif (str_contains($val, 'QTY') && str_contains($val, 'DAY')) $colMap['qty_day'] = $colIdx;
                        elseif (str_contains($val, 'STRANGE')) $colMap['strange_stock'] = $colIdx;
                        elseif ($val === 'KET' || str_contains($val, 'KETERANGAN')) $colMap['ket'] = $colIdx;
                    }
                    break;
                }
            }

            if ($headerIdx === null) {
                return back()->with('error', 'Header kolom Excel (JOB NO DELIVERY, LINE, SIF 1, SIF 2) tidak ditemukan pada sheet QTY PPC.');
            }

            $parseInt = static function ($val): int {
                if ($val === null || $val === '') return 0;
                $str = trim((string) $val);
                if ($str === '' || str_starts_with($str, '#')) return 0;
                $str = str_replace([',', ' '], '', $str);
                return is_numeric($str) ? (int) round((float) $str) : 0;
            };

            $parseFloat = static function ($val): ?float {
                if ($val === null || $val === '') return null;
                $str = trim((string) $val);
                if ($str === '' || str_starts_with($str, '#')) return null;
                $str = str_replace(',', '.', $str);
                return is_numeric($str) ? round((float) $str, 2) : null;
            };

            $records = [];
            $now = now();
            $userId = Auth::id();
            $seq = 0;

            for ($r = $headerIdx + 1; $r < count($rows); $r++) {
                $row = $rows[$r] ?? [];
                $jobNo = trim((string) ($row[$colMap['job']] ?? ''));
                if ($jobNo === '' || str_starts_with($jobNo, '#')) {
                    continue;
                }

                $lineRaw = strtoupper(trim((string) ($row[$colMap['line']] ?? '')));
                // Fokus Line 1-14: ekstrak angka line, skip LINE00 / 0 / non-1..14
                $lineNumber = null;
                if (preg_match('/(\d+)/', $lineRaw, $lm)) {
                    $num = (int) $lm[1];
                    if ($num >= 1 && $num <= 14) {
                        $lineNumber = $num;
                    }
                }
                if ($lineNumber === null) {
                    continue;
                }

                $sif1 = $colMap['sif1'] !== null ? $parseInt($row[$colMap['sif1']] ?? 0) : 0;
                $sif2 = $colMap['sif2'] !== null ? $parseInt($row[$colMap['sif2']] ?? 0) : 0;
                if ($sif1 <= 0 && $sif2 <= 0) {
                    continue;
                }

                $total = $sif1 + $sif2;
                $seq++;
                $rowNo = $colMap['no'] !== null ? ($parseInt($row[$colMap['no']] ?? 0) ?: $seq) : $seq;

                $records[] = [
                    'plan_date' => $planDate,
                    'row_no' => $rowNo,
                    'job_no_delivery' => $jobNo,
                    'line_raw' => $lineRaw,
                    'line_number' => $importMode === 'all' ? $lineNumber : null,
                    'shift_1_qty' => $sif1,
                    'shift_2_qty' => $sif2,
                    'total' => $total,
                    'qty_plt' => $colMap['qty_plt'] !== null ? $parseInt($row[$colMap['qty_plt']] ?? 0) : 0,
                    'customer' => $colMap['customer'] !== null ? trim((string) ($row[$colMap['customer']] ?? '')) ?: null : null,
                    'stock' => $colMap['stock'] !== null ? $parseInt($row[$colMap['stock']] ?? 0) : 0,
                    'qty_day' => $colMap['qty_day'] !== null ? $parseInt($row[$colMap['qty_day']] ?? 0) : 0,
                    'strange_stock' => $colMap['strange_stock'] !== null ? $parseFloat($row[$colMap['strange_stock']] ?? null) : null,
                    'keterangan' => $colMap['ket'] !== null ? trim((string) ($row[$colMap['ket']] ?? '')) ?: null : null,
                    'imported_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (empty($records)) {
                return back()->with('error', 'Tidak ada baris valid (Line 1–14 dengan SIF 1 atau SIF 2 > 0) yang ditemukan di file Excel.');
            }

            DB::transaction(function () use ($planDate, $records) {
                SubAssyPlan::whereDate('plan_date', $planDate)->delete();
                foreach (array_chunk($records, 200) as $chunk) {
                    SubAssyPlan::insert($chunk);
                }
            });

            return redirect()
                ->route('ppc.planning.sub_assy', ['date' => $planDate, 'tab' => 'shift_1'])
                ->with('success', 'Berhasil mengimport ' . count($records) . ' item Sub Assy (Line 1–14) untuk tanggal ' . Carbon::parse($planDate)->format('d/m/Y') . '.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca file Excel: ' . $e->getMessage());
        }
    }
}
