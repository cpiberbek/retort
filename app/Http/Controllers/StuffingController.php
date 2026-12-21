<?php

namespace App\Http\Controllers;

use App\Models\Stuffing;
use App\Models\Mincing;
use App\Models\Produk;
use App\Models\Mesin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use TCPDF;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use App\Models\List_form;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class StuffingController extends Controller
{
    private const LAPORAN_STUFFING = 'Pemeriksaan Stuffing Sosis Retort';

    public function index(Request $request)
    {
        if (auth()->user()->isAuditView()) {
            return redirect()->route('stuffing.audit');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');
        $kodeBatch = $request->input('kode_batch');
        $userPlant = Auth::user()->plant;

        $data = Stuffing::with(['mincing', 'auditVersion'])
            ->where('plant', $userPlant)
            ->where('is_audit', false)
            ->when($search, function ($query) use ($search) {
                $search = strtolower(trim($search));

                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(username) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(nama_produk) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(data_stuffing) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('mincing', function ($m) use ($search) {
                            $m->whereRaw('LOWER(kode_produksi) LIKE ?', ["%{$search}%"]);
                        });
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->when($kodeBatch, function ($query) use ($kodeBatch) {
                $query->whereHas('mincing', function ($q) use ($kodeBatch) {
                    $q->where('kode_produksi', 'like', "%{$kodeBatch}%");
                });
            })
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('form.stuffing.index', compact(
            'data',
            'search',
            'date',
            'shift',
            'kodeBatch'
        ));
    }

    public function auditIndex(Request $request)
    {
        if (!auth()->user()->isAuditView()) {
            return redirect()->route('stuffing.index');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');
        $kodeBatch = $request->input('kode_batch');
        $userPlant = Auth::user()->plant;

        $data = Stuffing::query()
            ->with('mincing')
            ->where('stuffings.plant', $userPlant)
            ->where(function ($query) {
                $query->where('stuffings.is_audit', true)
                    ->orWhere(function ($subQuery) {
                        $subQuery->where('stuffings.is_audit', false)
                            ->whereDoesntHave('auditVersion');
                    });
            })
            ->when($search, function ($query) use ($search) {
                $search = strtolower(trim($search));

                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(stuffings.username) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(stuffings.nama_produk) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(stuffings.data_stuffing) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('mincing', function ($m) use ($search) {
                            $m->whereRaw('LOWER(kode_produksi) LIKE ?', ["%{$search}%"]);
                        });
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('stuffings.date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('stuffings.shift', $shift);
            })
            ->when($kodeBatch, function ($query) use ($kodeBatch) {
                $query->whereHas('mincing', function ($q) use ($kodeBatch) {
                    $q->where('kode_produksi', 'like', "%{$kodeBatch}%");
                });
            })
            ->orderByRaw('COALESCE((SELECT original.date FROM stuffings AS original WHERE original.uuid = stuffings.source_uuid LIMIT 1), stuffings.date) DESC')
            ->orderByRaw('CAST(COALESCE((SELECT original.shift FROM stuffings AS original WHERE original.uuid = stuffings.source_uuid LIMIT 1), stuffings.shift) AS UNSIGNED) DESC')
            ->orderByRaw('COALESCE((SELECT original.created_at FROM stuffings AS original WHERE original.uuid = stuffings.source_uuid LIMIT 1), stuffings.created_at) DESC')
            ->paginate(10)
            ->appends($request->all());

        return view('form.stuffing.index_audit', compact(
            'data',
            'search',
            'date',
            'shift',
            'kodeBatch'
        ));
    }

    public function duplicateToAudit($uuid)
    {
        $stuffing = Stuffing::where('uuid', $uuid)
            ->where('is_audit', false)
            ->firstOrFail();

        if ($existing = $stuffing->auditVersion) {
            return redirect()->route('stuffing.edit.form', $existing->uuid);
        }

        $clone = $this->createCorrectedAudit($stuffing);

        return redirect()->route('stuffing.edit.form', $clone->uuid)
            ->with('info', 'Salinan data audit berhasil dibuat. Silakan lakukan penyesuaian.');
    }

    private function createCorrectedAudit(Stuffing $stuffing): Stuffing
    {
        return DB::transaction(function () use ($stuffing) {
            $clone = $stuffing->copyToAudit();

            $this->autoCorrectFromMaster(
                $clone,
                self::LAPORAN_STUFFING
            );

            return $clone;
        });
    }

    private function bulkBase(Request $request): array
    {
        abort_if(Auth::user()->hasRole('auditor'), 403);

        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $start = Carbon::parse($request->start_date)->startOfDay();
        $end = Carbon::parse($request->end_date)->startOfDay();

        $plant = Auth::user()->plant;

        $master = List_form::where('plant', $plant)
            ->where('laporan', self::LAPORAN_STUFFING)
            ->first();

        abort_if(
            empty($master?->standar_ref),
            422,
            'Master auto correct belum diterapkan untuk plant ini.'
        );

        $base = Stuffing::where('plant', $plant)
            ->where('is_audit', false)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString());

        return [$base];
    }

    public function auditBulkPreview(Request $request)
    {
        [$base] = $this->bulkBase($request);

        $total = (clone $base)->count();
        $sudah = (clone $base)->whereHas('auditVersion')->count();

        return response()->json([
            'total' => $total,
            'sudah_ada' => $sudah,
            'akan_dibuat' => $total - $sudah,
        ]);
    }

    public function auditBulkExecute(Request $request)
    {
        [$base] = $this->bulkBase($request);

        $total = (clone $base)->count();

        if ($total === 0) {
            return redirect()->route('stuffing.index')
                ->with('warning', 'Tidak ada entry di tanggal ini.');
        }

        $targets = (clone $base)->whereDoesntHave('auditVersion')->get();
        $skipped = $total - $targets->count();
        $created = 0;
        $failed = 0;

        foreach ($targets as $stuffing) {
            try {
                $this->createCorrectedAudit($stuffing);
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                report($e);
            }
        }

        if ($created === 0 && $failed === 0) {
            return redirect()->route('stuffing.index')
                ->with('info', "0 data baru. {$skipped} data dilewati karena sudah ada audit.");
        }

        $msg = "{$created} data diduplikasi dan disesuaikan sesuai master. {$skipped} dilewati karena sudah ada.";

        if ($failed) {
            $msg .= " {$failed} gagal diproses (cek log).";
        }

        return redirect()->route('stuffing.index')
            ->with($failed ? 'warning' : 'success', $msg);
    }

    private function autoCorrectFromMaster($model, string $laporan): void
    {
        $master = List_form::where('plant', $model->plant)
            ->where('laporan', $laporan)
            ->first();

        $std = $master?->standar_ref;

        if (is_string($std)) {
            $std = json_decode($std, true);
        }

        if (!is_array($std) || empty($std)) {
            return;
        }

        $current = $model->data_stuffing;

        $rows = is_array($current)
            ? $current
            : (is_string($current) ? json_decode($current, true) : null);

        if (!is_array($rows)) {
            return;
        }

        $rangeFields = [
            'suhu',
            'kecepatan_stuffing',
            'panjang_pcs',
            'berat_pcs',
            'diameter_klip',
            'lebar_cassing',
        ];

        $selectFields = [
            'sensori',
            'kebersihan_seal',
            'kekuatan_seal',
            'print_kode',
        ];

        foreach ($rows as &$row) {
            foreach ($rangeFields as $field) {
                $rule = $std[$field] ?? null;

                if (!$this->acIsRange($rule)) {
                    continue;
                }

                if (($row[$field] ?? null) === null || ($row[$field] ?? '') === '') {
                    continue;
                }

                $value = $this->acRandomize($rule);

                if ($value !== null) {
                    $row[$field] = $value;
                }
            }

            foreach ($selectFields as $field) {
                $value = $std[$field] ?? null;

                if (in_array($value, ['OK', 'Tidak OK'], true)) {
                    $row[$field] = $value;
                }
            }

            $cekVakum = $std['cek_vakum'] ?? null;

            if (in_array($cekVakum, ['Ok', 'Tidak Ok'], true)) {
                $row['cek_vakum'] = $cekVakum;
            }

            $catatan = $std['catatan'] ?? null;

            if ($catatan !== null && trim((string) $catatan) !== '') {
                $row['catatan'] = $catatan;
            }
        }

        unset($row);

        $model->data_stuffing = is_array($current)
            ? $rows
            : json_encode($rows, JSON_UNESCAPED_UNICODE);

        $model->save();
    }

    private function acIsRange($rule): bool
    {
        return is_array($rule)
            && (array_key_exists('min', $rule) || array_key_exists('max', $rule));
    }

    private function acRandomize(array $rule): ?float
    {
        $min = $rule['min'] ?? null;
        $max = $rule['max'] ?? null;

        if ($min === '' || $min === null) {
            $min = null;
        }

        if ($max === '' || $max === null) {
            $max = null;
        }

        if ($min === null && $max === null) {
            return null;
        }

        if ($max !== null) {
            $maxInt = (int) round((float) $max * 100);

            if ($min !== null) {
                $minInt = (int) round((float) $min * 100);

                if ($minInt > $maxInt) {
                    return null;
                }

                return round(mt_rand($minInt, $maxInt) / 100, 2);
            }

            return round(mt_rand($maxInt - 100, $maxInt - 1) / 100, 2);
        }

        $minInt = (int) round((float) $min * 100);

        return round(mt_rand($minInt + 1, $minInt + 100) / 100, 2);
    }
    
    public function exportPdf(Request $request)
    {
        $date      = $request->input('date');
        $shift     = $request->input('shift');
        $kodeBatch = $request->input('kode_batch');
        $userPlant = Auth::user()->plant;
        $isAudit   = $request->input('is_audit', 0);

        $data = Stuffing::with('mincing')
            ->where('plant', $userPlant)
            ->where('is_audit', $isAudit)
            ->when($date, fn($q) => $q->whereDate('date', $date))
            ->when($shift, fn($q) => $q->where('shift', $shift))
            ->when($kodeBatch, function ($q) use ($kodeBatch) {
                $q->whereHas('mincing', function ($q) use ($kodeBatch) {
                    $q->where('kode_produksi', 'like', "%{$kodeBatch}%");
                });
            })
            ->get();

        if ($request->boolean('check')) {
            if ($data->isEmpty()) {
                session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }

            return response()->json([
                'exists' => $data->isNotEmpty()
            ]);
        }

        if ($data->isEmpty()) {
            return redirect()->back()
                ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
        }

        $noDokumen = List_form::where('plant', $userPlant)
            ->where('laporan', 'Pemeriksaan Stuffing Sosis Retort')
            ->value('no_dokumen');

        $tanggal = $date
            ? \Carbon\Carbon::parse($date)->format('d-m-Y')
            : '';

        $usernames = $data
            ->flatMap(fn($d) => [
                $d->username_updated,
                $d->username,
                $d->nama_produksi,
                $d->nama_spv
            ])
            ->filter()
            ->unique()
            ->values();

        $userMap = \App\Models\User::whereIn('username', $usernames)
            ->pluck('name', 'username');

        $namaUser = fn($username) => $username
            ? ($userMap[$username] ?? $username)
            : '';

        $batchCodes = $data->map(function ($item) {
            return optional($item->mincing)->kode_produksi ?? $item->kode_produksi;
        })
            ->filter()
            ->unique()
            ->implode(', ');

        $namaProduk = $data->pluck('nama_produk')
            ->filter()
            ->unique()
            ->implode(', ');

        $expDate = $data->pluck('exp_date')
            ->filter()
            ->map(fn($item) => \Carbon\Carbon::parse($item)->format('d-m-Y'))
            ->unique()
            ->implode(', ');

        $rows = [
            ['type' => 'field', 'label' => 'Kode Mesin', 'key' => 'Kode Mesin'],
            ['type' => 'field', 'label' => 'Jam Mulai', 'key' => 'Jam Mulai'],

            ['type' => 'group', 'label' => 'PARAMETER ADONAN'],
            ['type' => 'field', 'label' => 'Suhu (°C)', 'key' => 'Suhu'],
            ['type' => 'field', 'label' => 'Sensori', 'key' => 'Sensori'],

            ['type' => 'group', 'label' => 'PARAMETER STUFFING'],
            ['type' => 'field', 'label' => 'Kecepatan stuffing (/mnt)', 'key' => 'Kecepatan stuffing (/mnt)'],
            ['type' => 'field', 'label' => 'Panjang per pcs (cm)', 'key' => 'Panjang per pcs (cm)'],
            ['type' => 'field', 'label' => 'Berat per pcs (gr)', 'key' => 'Berat per pcs (gr)'],
            ['type' => 'field', 'label' => 'Cek vakum', 'key' => 'Cek vakum'],
            ['type' => 'field', 'label' => 'Kebersihan ujung seal', 'key' => 'Kebersihan ujung seal'],
            ['type' => 'field', 'label' => 'Kekuatan seal', 'key' => 'Kekuatan seal'],
            ['type' => 'field', 'label' => 'Diameter Klip (mm)', 'key' => 'Diameter Klip (mm)'],
            ['type' => 'field', 'label' => 'Print Kode Prod.', 'key' => 'Print Kode Prod.'],
            ['type' => 'field', 'label' => 'Lebar Cassing (mm)', 'key' => 'Lebar Cassing (mm)'],
            ['type' => 'field', 'label' => 'Catatan', 'key' => 'Catatan'],
            ['type' => 'field', 'label' => 'PARAF QC', 'key' => 'PARAF QC'],
            ['type' => 'field', 'label' => 'PARAF Produksi', 'key' => 'PARAF Produksi'],
        ];

        $columns = [];

        foreach ($data as $stuffing) {
            $items = $stuffing->data_stuffing;

            if (is_string($items)) {
                $items = json_decode($items, true);
            }

            if (!is_array($items)) {
                continue;
            }

            $operator = $namaUser(
                $stuffing->username_updated ?? $stuffing->username
            ) ?: '-';

            $produksi = $namaUser($stuffing->nama_produksi) ?: '-';

            foreach ($items as $item) {
                $columns[] = [
                    'Kode Mesin'                => $item['kode_mesin'] ?? '-',
                    'Jam Mulai'                 => $item['jam_mulai'] ?? '-',
                    'Suhu'                      => $item['suhu'] ?? '-',
                    'Sensori'                   => $item['sensori'] ?? '-',
                    'Kecepatan stuffing (/mnt)' => $item['kecepatan_stuffing'] ?? '-',
                    'Panjang per pcs (cm)'      => $item['panjang_pcs'] ?? '-',
                    'Berat per pcs (gr)'        => $item['berat_pcs'] ?? '-',
                    'Cek vakum'                 => $item['cek_vakum'] ?? '-',
                    'Kebersihan ujung seal'     => $item['kebersihan_seal'] ?? '-',
                    'Kekuatan seal'             => $item['kekuatan_seal'] ?? '-',
                    'Diameter Klip (mm)'        => $item['diameter_klip'] ?? '-',
                    'Print Kode Prod.'          => $item['print_kode'] ?? '-',
                    'Lebar Cassing (mm)'        => $item['lebar_cassing'] ?? '-',
                    'Catatan'                   => $item['catatan'] ?? '-',
                    'PARAF QC'                  => $operator,
                    'PARAF Produksi'            => $produksi,
                ];
            }
        }

        $pages = empty($columns) ? [[]] : array_chunk($columns, 9);

        $first = $data->first();

        $pemeriksa = $namaUser(
            $first->username_updated ?? $first->username
        );

        $tglPemeriksa = $first->created_at
            ? \Carbon\Carbon::parse($first->created_at)->format('d-m-Y')
            : '';

        $spvRow = $data->first(fn($d) => !empty($d->nama_spv));

        $spv = $spvRow
            ? $namaUser(trim((string) $spvRow->nama_spv))
            : '';

        $tglSpv = ($spvRow && $spvRow->tgl_update_spv)
            ? \Carbon\Carbon::parse($spvRow->tgl_update_spv)->format('d-m-Y')
            : '';

        if (ob_get_length()) {
            ob_end_clean();
        }

        $pdf = new \TCPDF('L', PDF_UNIT, 'A4', true, 'UTF-8', false);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetTitle('Laporan Stuffing');

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 5);

        $pdf->SetFont('helvetica', '', 6);
        $pdf->AddPage();

        $html = view('reports.stuffing', compact(
            'tanggal',
            'shift',
            'batchCodes',
            'namaProduk',
            'expDate',
            'noDokumen',
            'rows',
            'pages',
            'pemeriksa',
            'tglPemeriksa',
            'spv',
            'tglSpv'
        ))->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $filename = 'Laporan_Stuffing_' .
            ($date ? \Carbon\Carbon::parse($date)->format('d-m-Y') : now()->format('d-m-Y')) .
            ($shift ? '_Shift' . $shift : '') .
            '.pdf';

        $pdf->Output($filename, 'I');

        exit();
    }

    public function exportExcel(Request $request)
    {
        try {
            $date = $request->input('date');
            $shift = $request->input('shift');
            $kodeBatch = $request->input('kode_batch');
            $userPlant = Auth::user()->plant;
            $isAudit = $request->input('is_audit', 0);

            if (empty($kodeBatch)) {
                return back()->with('error', 'LOL');
            }

            $templatePath = app_path('templates/excel_stuffing_sosis_retort.xlsx');

            $spreadsheet = IOFactory::load($templatePath);
            $sheet = $spreadsheet->getActiveSheet();

            $sheet->getStyle($sheet->calculateWorksheetDimension())
                ->getFont()
                ->setName('Times New Roman');

            foreach (range('D', 'Q') as $col) {
                $sheet->getColumnDimension($col)->setWidth(15);
            }

            $sheet->getStyle('D9:Q26')
                ->getAlignment()
                ->setWrapText(true);

            foreach (range(9, 26) as $row) {
                $sheet->getRowDimension($row)->setRowHeight(-1);
            }

            $sheet->getStyle('B24')
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

            $data = Stuffing::with('mincing')
                ->where('plant', $userPlant)
                ->where('is_audit', $isAudit)
                ->whereDate('date', $date)
                ->where('shift', $shift)
                ->whereHas('mincing', function ($q) use ($kodeBatch) {
                    $q->where('kode_produksi', 'like', "%{$kodeBatch}%");
                })
                ->get();

            if ($request->boolean('check')) {
                if ($data->isEmpty()) {
                    session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
                }
                return response()->json(['exists' => $data->isNotEmpty()]);
            }

            if ($data->isEmpty()) {
                return redirect()->back()
                    ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }

            $batchCodes = $data->map(function ($item) {
                return optional($item->mincing)->kode_produksi ?? $item->kode_produksi;
            })
            ->filter()
            ->unique()
            ->implode(', ');

            $namaProduk = $data->pluck('nama_produk')
                ->filter()
                ->unique()
                ->implode(', ');

            $expDate = $data->pluck('exp_date')
                ->filter()
                ->map(fn($date) => \Carbon\Carbon::parse($date)->format('d-m-Y'))
                ->unique()
                ->implode(', ');

            $namaSpv = $data->pluck('nama_spv')
                ->filter()
                ->unique()
                ->first();

            $sheet->setCellValue('B6', 'Hari/Tgl : ' . \Carbon\Carbon::parse($date)->format('d-m-Y'));
            $sheet->setCellValue('D6', 'Shift : ' . $shift);
            $sheet->setCellValue('G6', 'Nama Produk : ' . $namaProduk);
            $sheet->setCellValue('P6', 'Exp Date : ' . $expDate);

            $sheet->setCellValue('D8', $batchCodes);

            $col = 'D';

            foreach ($data as $stuffing) {
                $items = $stuffing->data_stuffing;

                if (is_string($items)) {
                    $items = json_decode($items, true);
                }

                if (!is_array($items)) {
                    continue;
                }

                foreach ($items as $item) {

                    $values = [
                        9  => $item['kode_mesin'] ?? '-',
                        10 => $item['jam_mulai'] ?? '-',
                        12 => $item['suhu'] ?? '-',
                        13 => $item['sensori'] ?? '-',
                        14 => '-',
                        15 => $item['kecepatan_stuffing'] ?? '-',
                        16 => $item['panjang_pcs'] ?? '-',
                        17 => $item['berat_pcs'] ?? '-',
                        18 => $item['cek_vakum'] ?? '-',
                        19 => $item['kebersihan_seal'] ?? '-',
                        20 => $item['kekuatan_seal'] ?? '-',
                        21 => $item['diameter_klip'] ?? '-',
                        22 => $item['print_kode'] ?? '-',
                        23 => $item['lebar_cassing'] ?? '-',
                        24 => $item['catatan'] ?? '-',
                        25 => $stuffing->username_updated ?? $stuffing->username ?? '-',
                        26 => $stuffing->nama_produksi ?? '-',
                    ];

                    foreach ($values as $row => $value) {
                        $cell = $col . $row;

                        $sheet->setCellValue($cell, $value);

                        $sheet->getStyle($cell)
                            ->getAlignment()
                            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
                    }

                    $col++;
                }
            }

            //nomer dokumen
            $noDokumen = List_form::where('plant', $userPlant)
                ->where('laporan', 'Pemeriksaan Stuffing Sosis Retort')
                ->value('no_dokumen');

            $sheet->setCellValue('Q30', $noDokumen ?? '-');

            $sheet->getStyle('Q30')
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->setCellValue('O36', '(' . ($namaSpv ?? '-') . ')');

            $filename = 'Stuffing_Sosis_Retort_' .
                \Carbon\Carbon::parse($date)->format('d-m-Y') .
                '_Shift' . $shift . '.xlsx';

            while (ob_get_level()) {
                ob_end_clean();
            }

            return response()->streamDownload(function () use ($spreadsheet) {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]);

        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal export: ' . $e->getMessage());
        }
    }

    public function create()
    {
        $userPlant = Auth::user()->plant;
        $batches = Mincing::latest()->take(2)->get();
        $produks = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
        ->where('jenis_mesin', 'Stuffing')
        ->orderBy('nama_mesin')
        ->get(['uuid', 'nama_mesin']);

        return view('form.stuffing.create', compact('produks', 'mesins', 'batches'));
    }

    public function store(Request $request)
    {
        $username  = Auth::user()->username ?? 'User RTM';
        $userPlant = Auth::user()->plant;

        $nama_produksi = 'Produksi RTT';
        if (session()->has('selected_produksi')) {
            $user = \App\Models\User::where('uuid', session('selected_produksi'))->first();
            if ($user) $nama_produksi = $user->name;
        }

        $validated = $request->validate([
            'date'          => 'required|date',
            'shift'         => 'required',
            'nama_produk'   => 'required',
            'kode_produksi' => 'required|exists:mincings,uuid',
            'exp_date'      => 'required|date',

            'stuffing'                      => 'required|array|min:1',
            'stuffing.*.kode_mesin'         => 'required|string',
            'stuffing.*.jam_mulai'          => 'required',
            'stuffing.*.suhu'               => 'nullable|numeric',
            'stuffing.*.sensori'            => 'nullable|string',
            'stuffing.*.kecepatan_stuffing' => 'nullable|numeric',
            'stuffing.*.panjang_pcs'        => 'nullable|numeric',
            'stuffing.*.berat_pcs'          => 'nullable|numeric',
            'stuffing.*.cek_vakum'          => 'nullable|in:Ok,Tidak Ok',
            'stuffing.*.kebersihan_seal'    => 'nullable|string',
            'stuffing.*.kekuatan_seal'      => 'nullable|string',
            'stuffing.*.diameter_klip'      => 'nullable|numeric',
            'stuffing.*.print_kode'         => 'nullable|string',
            'stuffing.*.lebar_cassing'      => 'nullable|numeric',
            'stuffing.*.catatan'            => 'nullable|string',
        ], [
            'stuffing.*.kode_mesin.required' => 'Nama Mesin pada salah satu form belum dipilih.',
            'stuffing.*.jam_mulai.required'  => 'Jam Mulai pada salah satu form belum diisi.',
        ]);

        Stuffing::create([
            'date'                => $request->date,
            'shift'               => $request->shift,
            'nama_produk'         => $request->nama_produk,
            'kode_produksi'       => $request->kode_produksi,
            'exp_date'            => $request->exp_date,
            'data_stuffing'       => $validated['stuffing'],
            'username'            => $username,
            'plant'               => $userPlant,
            'nama_produksi'       => $nama_produksi,
            'status_produksi'     => "1",
            'tgl_update_produksi' => now()->addHour(),
            'status_spv'           => "0",
        ]);

        return redirect()->route('stuffing.index')->with('success', 'Pemeriksaan Stuffing Sosis Retort berhasil disimpan');
    }

    public function update(string $uuid)
    {
        $stuffing = Stuffing::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $produks = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
        ->where('jenis_mesin', 'Stuffing')
        ->orderBy('nama_mesin')
        ->get();

        return view('form.stuffing.update', compact('stuffing', 'produks', 'mesins'));
    }

    public function update_qc(Request $request, string $uuid)
    {
        $stuffingOriginal = Stuffing::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User RTM';

        $request->validate([
            'date'          => 'required|date',
            'shift'         => 'required',
            'nama_produk'   => 'required',
            'kode_produksi' => 'required',
            'exp_date'      => 'required|date',
            
            'stuffing'                      => 'required|array|min:1',
            'stuffing.*.kode_mesin'         => 'required|string',
            'stuffing.*.jam_mulai'          => 'required',
            'stuffing.*.suhu'               => 'nullable|numeric',
            'stuffing.*.sensori'            => 'nullable|string',
            'stuffing.*.kecepatan_stuffing' => 'nullable|numeric',
            'stuffing.*.panjang_pcs'        => 'nullable|numeric',
            'stuffing.*.berat_pcs'          => 'nullable|numeric',
            'stuffing.*.cek_vakum' => 'nullable|in:Ok,Tidak Ok',
            'stuffing.*.kebersihan_seal'    => 'nullable|string',
            'stuffing.*.kekuatan_seal'      => 'nullable|string',
            'stuffing.*.diameter_klip'      => 'nullable|numeric',
            'stuffing.*.print_kode'         => 'nullable|string',
            'stuffing.*.lebar_cassing'      => 'nullable|numeric',
            'stuffing.*.catatan'            => 'nullable|string',
        ], [
            'stuffing.*.kode_mesin.required' => 'Nama Mesin pada salah satu form belum dipilih.',
            'stuffing.*.jam_mulai.required'  => 'Jam Mulai pada salah satu form belum diisi.',
        ]);

        // CUKUP LAKUKAN 1 KALI UPDATE, HAPUS LOGIK FOREACH
        $stuffingOriginal->update([
            'date'               => $request->date,
            'shift'              => $request->shift,
            'nama_produk'        => $request->nama_produk,
            'kode_produksi'      => $request->kode_produksi,
            'exp_date'           => $request->exp_date,
            'data_stuffing'      => $request->stuffing, // Timpa dengan array baru
            'username_updated'   => $username_updated,
        ]);

        return redirect()->route('stuffing.index')->with('success', 'Pemeriksaan Stuffing Sosis Retort berhasil diperbarui');
    }

    public function edit(string $uuid)
    {
        $stuffing = Stuffing::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $produks = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
        ->where('jenis_mesin', 'Stuffing')
        ->orderBy('nama_mesin')
        ->get();

        return view('form.stuffing.edit', compact('stuffing', 'produks', 'mesins'));
    }

    public function edit_spv(Request $request, string $uuid)
    {
        $stuffingOriginal = Stuffing::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User RTM';

        $request->validate([
            'date'          => 'required|date',
            'shift'         => 'required',
            'nama_produk'   => 'required',
            'kode_produksi' => 'required',
            'exp_date'      => 'required|date',
            
            'stuffing'                      => 'required|array|min:1',
            'stuffing.*.kode_mesin'         => 'required|string',
            'stuffing.*.jam_mulai'          => 'required',
            'stuffing.*.suhu'               => 'nullable|numeric',
            'stuffing.*.sensori'            => 'nullable|string',
            'stuffing.*.kecepatan_stuffing' => 'nullable|numeric',
            'stuffing.*.panjang_pcs'        => 'nullable|numeric',
            'stuffing.*.berat_pcs'          => 'nullable|numeric',
            'stuffing.*.cek_vakum'          => 'nullable|in:Ok,Tidak Ok',
            'stuffing.*.kebersihan_seal'    => 'nullable|string',
            'stuffing.*.kekuatan_seal'      => 'nullable|string',
            'stuffing.*.diameter_klip'      => 'nullable|numeric',
            'stuffing.*.print_kode'         => 'nullable|string',
            'stuffing.*.lebar_cassing'      => 'nullable|numeric',
            'stuffing.*.catatan'            => 'nullable|string',
        ], [
            'stuffing.*.kode_mesin.required' => 'Nama Mesin pada salah satu form belum dipilih.',
            'stuffing.*.jam_mulai.required'  => 'Jam Mulai pada salah satu form belum diisi.',
        ]);

        // CUKUP LAKUKAN 1 KALI UPDATE, HAPUS LOGIK FOREACH
        $stuffingOriginal->update([
            'date'               => $request->date,
            'shift'              => $request->shift,
            'nama_produk'        => $request->nama_produk,
            'kode_produksi'      => $request->kode_produksi,
            'exp_date'           => $request->exp_date,
            'data_stuffing'      => $request->stuffing, // Timpa dengan array baru
            'username_updated'   => $username_updated,
        ]);

        return redirect()->route('stuffing.index')->with('success', 'Pemeriksaan Stuffing Sosis Retort berhasil diperbarui oleh SPV');
    }

    public function verification(Request $request)
    {
        $search     = $request->input('search');
        $date       = $request->input('date');
        $userPlant  = Auth::user()->plant;

        $data = Stuffing::query()
        ->where('plant', $userPlant) 
        ->when($search, function ($query) use ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                ->orWhere('nama_produk', 'like', "%{$search}%")
                ->orWhere('kode_produksi', 'like', "%{$search}%")
                ->orWhere('kode_mesin', 'like', "%{$search}%");
            });
        })
        ->when($date, function ($query) use ($date) {
            $query->whereDate('date', $date);
        })
        ->orderBy('date', 'desc')
        ->orderBy('created_at', 'desc')
        ->paginate(10)
        ->appends($request->all());

        return view('form.stuffing.index', compact('data', 'search', 'date'));
    }

    public function updateVerification(Request $request, $uuid)
    {
        $request->validate([
            'status_spv'  => 'required|in:1,2',
            'catatan_spv' => 'nullable|string|max:255',
        ]);

        $stuffing = Stuffing::where('uuid', $uuid)->firstOrFail();

        $username_spv = Auth::user()->username ?? 'SPV';

        if ($stuffing->status_spv != 0) {
            return back()->with('error', 'Data sudah diverifikasi sebelumnya!');
        }

        $stuffing->update([
            'status_spv'     => $request->status_spv,
            'catatan_spv'    => $request->catatan_spv,
            'nama_spv'       => $username_spv,
            'username_spv'   => $username_spv,
            'tgl_update_spv' => now(),
        ]);

        return redirect()->route('stuffing.index', [
            'page'       => $request->input('page', 1),
            'date'       => $request->input('date'),
            'shift'      => $request->input('shift'),
            'kode_batch' => $request->input('kode_batch'),
            'search'     => $request->input('search'),
        ])->with('success', 'Verifikasi berhasil disimpan.');
    }

    public function multiVerification(Request $request)
    {
        $request->validate([
            'startdate' => 'required|date',
            'enddate'   => 'required|date|after_or_equal:startdate',
        ]);

        $plant = Auth::user()->plant_active ?? Auth::user()->plant;

        $updated = Stuffing::where('is_audit', 0)
            ->where('plant', $plant)
            ->where('status_spv', 0)
            ->whereBetween('date', [
                $request->startdate,
                $request->enddate,
            ])
            ->update([
                'status_spv'     => 1,
                'catatan_spv'    => null,
                'nama_spv'       => Auth::user()->username ?? 'SPV',
                'tgl_update_spv' => now(),
            ]);

        return redirect()->route('stuffing.index')
            ->with('success', "Multi Verification Stuffing berhasil. {$updated} data diperbarui.");
    }

    public function destroy($uuid)
    {
        $stuffing = Stuffing::where('uuid', $uuid)->firstOrFail();
        $stuffing->delete();
        return redirect()->route('stuffing.index')->with('success', 'Stuffing berhasil dihapus');
    }

    public function recyclebin()
    {
        $stuffing = Stuffing::onlyTrashed()
        ->with('mincing')
        ->orderBy('deleted_at', 'desc')
        ->paginate(10);

        return view('form.stuffing.recyclebin', compact('stuffing'));
    }

    public function restore($uuid)
    {
        $stuffing = Stuffing::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $stuffing->restore();

        return redirect()->route('stuffing.recyclebin')
        ->with('success', 'Data berhasil direstore.');
    }
    public function deletePermanent($uuid)
    {
        $stuffing = Stuffing::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $stuffing->forceDelete();

        return redirect()->route('stuffing.recyclebin')
        ->with('success', 'Data berhasil dihapus permanen.');
    }
}