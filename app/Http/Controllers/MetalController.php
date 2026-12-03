<?php

namespace App\Http\Controllers;

use App\Models\Metal;
use App\Models\Operator;
use App\Models\List_form;
use App\Models\Plant;
use App\Models\Produksi;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use TCPDF;
use App\Exports\MetalExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;

class MetalController extends Controller
{
    private const LAPORAN_METAL = 'Pemeriksaan Metal Detector';

    public function index(Request $request)
    {
        if (Auth::user()->isAuditView()) {
            return redirect()->route('metal.audit');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $userPlant = Auth::user()->plant;

        $data = Metal::query()
            ->where('plant', $userPlant)
            ->where('is_audit', false)
            ->with('auditVersion')
            ->when($search, function ($query) use ($search) {
                $query->where('username', 'like', "%{$search}%");
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->paginate(10)
            ->appends($request->all());

        return view('form.metal.index', compact(
            'data',
            'search',
            'date'
        ));
    }

    public function auditIndex(Request $request)
    {
        if (!Auth::user()->isAuditView()) {
            return redirect()->route('metal.index');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $userPlant = Auth::user()->plant;

        $auditedSourceUuids = Metal::query()
            ->where('plant', $userPlant)
            ->where('is_audit', true)
            ->whereNotNull('source_uuid')
            ->pluck('source_uuid')
            ->toArray();

        $data = Metal::query()
            ->where('plant', $userPlant)
            ->with('auditVersion')
            ->where(function ($query) use ($auditedSourceUuids) {
                $query->where('is_audit', true)
                    ->orWhere(function ($subQuery) use ($auditedSourceUuids) {
                        $subQuery->where('is_audit', false);

                        if (!empty($auditedSourceUuids)) {
                            $subQuery->whereNotIn('uuid', $auditedSourceUuids);
                        }
                    });
            })
            ->when($search, function ($query) use ($search) {
                $query->where('username', 'like', "%{$search}%");
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->orderByDesc('date')
            ->orderByDesc('pukul')
            ->paginate(10)
            ->appends($request->all());

        return view('form.metal.index_audit', compact(
            'data',
            'search',
            'date'
        ));
    }

    public function duplicateToAudit(string $uuid)
    {
        $metal = Metal::query()
            ->where('uuid', $uuid)
            ->where('is_audit', false)
            ->firstOrFail();

        if ($existing = $metal->auditVersion) {
            return redirect()->route('metal.edit.form', $existing->uuid);
        }

        $clone = $this->createCorrectedAudit($metal);

        return redirect()
            ->route('metal.edit.form', $clone->uuid)
            ->with(
                'info',
                'Salinan data audit berhasil dibuat. Silakan lakukan penyesuaian.'
            );
    }

    private function createCorrectedAudit(Metal $metal): Metal
    {
        return DB::transaction(function () use ($metal) {
            $clone = $metal->copyToAudit();

            $this->autoCorrectFromMaster(
                $clone,
                self::LAPORAN_METAL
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

        $master = List_form::query()
            ->where('plant', $plant)
            ->where('laporan', self::LAPORAN_METAL)
            ->first();

        abort_if(
            empty($master?->standar_ref),
            422,
            'Master auto correct belum diterapkan untuk plant ini.'
        );

        $base = Metal::query()
            ->where('plant', $plant)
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
            return redirect()->route('metal.index')
                ->with('warning', 'Tidak ada entry di tanggal ini.');
        }

        $targets = (clone $base)
            ->whereDoesntHave('auditVersion')
            ->get();

        $skipped = $total - $targets->count();
        $created = 0;
        $failed = 0;

        foreach ($targets as $metal) {
            try {
                $this->createCorrectedAudit($metal);
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                report($e);
            }
        }

        if ($created === 0 && $failed === 0) {
            return redirect()->route('metal.index')
                ->with(
                    'info',
                    "0 data baru. {$skipped} data dilewati karena sudah ada audit."
                );
        }

        $message = "{$created} data diduplikasi dan disesuaikan sesuai master. {$skipped} dilewati karena sudah ada.";

        if ($failed > 0) {
            $message .= " {$failed} gagal diproses (cek log).";
        }

        return redirect()
            ->route('metal.index')
            ->with($failed ? 'warning' : 'success', $message);
    }

    private function autoCorrectFromMaster($model, string $laporan): void
    {
        $master = List_form::query()
            ->where('plant', $model->plant)
            ->where('laporan', $laporan)
            ->first();

        $standar = $master?->standar_ref;

        if (!is_array($standar) || empty($standar)) {
            return;
        }

        foreach ($standar as $column => $value) {
            if (!array_key_exists($column, $model->getAttributes())) {
                continue;
            }

            if (is_string($value)) {
                $model->$column = $value;
            }
        }

        $model->save();
    }

    public function create()
    {
        $userPlant = Auth::user()->plant;

        $engineers = Operator::where('plant', $userPlant)
            ->where('bagian', 'Engineer')
            ->orderBy('nama_karyawan')
            ->get();

        $produksi = Produksi::where('plant', $userPlant)
            ->orderBy('nama_karyawan')
            ->get();

        return view('form.metal.create', compact('engineers', 'produksi'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'date'    => 'required|date',
            'pukul'   => 'required|date_format:H:i',
            'catatan' => 'nullable|string',
            'nama_engineer' => 'required|string',
        ]);

        $username  = Auth::user()->username ?? 'None';
        $userPlant = Auth::user()->plant;
        $nama_produksi = \App\Models\Produksi::where(
            'uuid',
            $request->selected_produksi
        )->value('nama_karyawan') ?? 'Produksi RTT';

        $data = [
            'date'  => $request->date,
            'pukul' => $request->pukul,
            'fe'    => $request->fe,
            'nfe'   => $request->nfe,
            'sus'   => $request->sus,
            'catatan' => $request->catatan,
            'nama_engineer'       => $request->nama_engineer,
            'status_engineer'     => "1",
            'nama_produksi'       => $nama_produksi,
            'status_produksi'     => "1",
            'tgl_update_produksi' => now()->addHour(),
            'username'            => $username,
            'plant'               => $userPlant,
            'status_spv'          => "0",
        ];

        Metal::create($data);

        return redirect()->route('metal.index')
        ->with('success', 'Pengecekan Metal Detector berhasil disimpan');
    }

    public function update(string $uuid)
    {
        $metal = Metal::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $engineers = Operator::where('plant', $userPlant)
            ->where('bagian', 'Engineer')
            ->orderBy('nama_karyawan')
            ->get();

        $produksi = Produksi::where('plant', $userPlant)
            ->orderBy('nama_karyawan')
            ->get();

        return view('form.metal.update', compact('metal', 'engineers', 'produksi'));
    }

    public function update_qc(Request $request, string $uuid)
    {
        $metal = Metal::where('uuid', $uuid)->firstOrFail();

        $request->merge([
            'pukul' => substr($request->pukul, 0, 5)
        ]);

        $request->validate([
            'date'    => 'required|date',
            'pukul'   => 'required|date_format:H:i',
            'catatan' => 'nullable|string|max:500',
            'nama_engineer' => 'required|string',
        ]);

        $username_updated = Auth::user()->username ?? 'None';
        $nama_produksi = Produksi::where(
            'uuid',
            $request->selected_produksi
        )->value('nama_karyawan') ?? 'Produksi RTT';

        $updateData = [
            'date'  => $request->date,
            'pukul' => $request->pukul,
            'fe'    => $request->fe,
            'nfe'   => $request->nfe,
            'sus'   => $request->sus,
            'catatan'          => $request->catatan,
            'username_updated' => $username_updated,
            'nama_engineer'       => $request->nama_engineer,
            'nama_produksi'    => $nama_produksi,
            'tgl_update_produksi' => now()->addHour(),
            'nama_produksi' => $nama_produksi,
        ];

        $metal->update($updateData);

        return redirect()->route('metal.index')
        ->with('success', 'Pengecekan Metal Detector berhasil diperbarui');
    }

    public function edit(string $uuid)
    {
        $metal = Metal::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $engineers = Operator::where('plant', $userPlant)
            ->where('bagian', 'Engineer')
            ->orderBy('nama_karyawan')
            ->get();

        $produksi = Produksi::where('plant', $userPlant)
            ->orderBy('nama_karyawan')
            ->get();

        return view('form.metal.edit', compact('metal', 'engineers', 'produksi'));
    }

    public function edit_spv(Request $request, string $uuid)
    {
        $metal = Metal::where('uuid', $uuid)->firstOrFail();

        $request->merge([
            'pukul' => substr($request->pukul, 0, 5)
        ]);

        $request->validate([
            'date'    => 'required|date',
            'pukul'   => 'required|date_format:H:i',
            'catatan' => 'nullable|string|max:500',
            'nama_engineer' => 'required|string',
        ]);

        $nama_produksi = Produksi::where(
            'uuid',
            $request->selected_produksi
        )->value('nama_karyawan') ?? 'Produksi RTT';


        $updateData = [
            'date'  => $request->date,
            'pukul' => $request->pukul,
            'fe'    => $request->fe,
            'nfe'   => $request->nfe,
            'sus'   => $request->sus,
            'catatan'          => $request->catatan,
            'nama_engineer'       => $request->nama_engineer,
            'nama_produksi' => $nama_produksi,
        ];

        $metal->update($updateData);

        return redirect()->route('metal.index')
        ->with('success', 'Pengecekan Metal Detector berhasil diperbarui');
    }

    public function verification(Request $request)
    {
        $search     = $request->input('search');
        $date = $request->input('date');
        $userPlant  = Auth::user()->plant;

        $data = Metal::query()
        ->where('plant', $userPlant)
        ->when($search, function ($query) use ($search) {
            $query->where('username', 'like', "%{$search}%");
        })
        ->when($date, function ($query) use ($date) {
            $query->whereDate('date', $date);
        })
        ->orderBy('date', 'desc')
        ->orderBy('created_at', 'desc')
        ->paginate(10)
        ->appends($request->all());

        return view('form.metal.index', compact('data', 'search', 'date'));
    }

    public function updateVerification(Request $request, $uuid)
    {
        $request->validate([
            'status_spv'  => 'required|in:1,2',
            'catatan_spv' => 'nullable|string|max:255',
        ]);

        $metal = Metal::where('uuid', $uuid)->firstOrFail();

        $metal->update([
            'status_spv' => $request->status_spv,
            'catatan_spv' => $request->catatan_spv,
            'nama_spv' => Auth::user()->username,
            'tgl_update_spv' => now(),
        ]);

        return redirect()->route('metal.verification', [
            'page' => $request->input('page', 1),
            'search' => $request->input('search'),
            'date' => $request->input('date'),
        ])->with('success', 'Status Verifikasi Pengecekan Metal Detector berhasil diperbarui.');
    }

    public function multiVerification(Request $request)
    {
        $request->validate([
            'startdate' => 'required|date',
            'enddate'   => 'required|date|after_or_equal:startdate',
        ]);

        Metal::where('is_audit', 0)
            ->where('plant', Auth::user()->plant_active ?? Auth::user()->plant)
            ->whereBetween('date', [
                $request->startdate,
                $request->enddate,
            ])
            ->update([
                'status_spv'     => 1,
                'catatan_spv'    => null,
                'nama_spv'       => Auth::user()->username,
                'tgl_update_spv' => now(),
            ]);

        return redirect()->route('metal.verification')
            ->with('success', 'Multi Verification Metal Detector berhasil diperbarui.');
    }

    public function destroy($uuid)
    {
        $metal = Metal::where('uuid', $uuid)->firstOrFail();
        $metal->delete();
        return redirect()->route('metal.index')->with('success', 'Metal Detector berhasil dihapus');
    }

    public function recyclebin()
    {
        $metal = Metal::onlyTrashed()
        ->orderBy('deleted_at', 'desc')
        ->paginate(10);

        return view('form.metal.recyclebin', compact('metal'));
    }
    public function restore($uuid)
    {
        $metal = Metal::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $metal->restore();

        return redirect()->route('metal.recyclebin')
        ->with('success', 'Data berhasil direstore.');
    }
    public function deletePermanent($uuid)
    {
        $metal = Metal::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $metal->forceDelete();

        return redirect()->route('metal.recyclebin')
        ->with('success', 'Data berhasil dihapus permanen.');
    }

    public function exportPdf(Request $request)
    {
       $date      = $request->input('date');
        $search    = $request->input('search');
        $userPlant = Auth::user()->plant;
        $isAudit   = $request->input('is_audit', 0);

        $metals = Metal::where('plant', $userPlant)
            ->where('is_audit', $isAudit)
            ->when($search, function ($query) use ($search) {
                $query->where('username', 'like', "%{$search}%");
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->orderBy('pukul')
            ->get();

        if ($request->boolean('check')) {
            if ($metals->isEmpty()) {
                session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }
            return response()->json(['exists' => $metals->isNotEmpty()]);
        }

        if ($metals->isEmpty()) {
            return redirect()->back()
                ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
        }

        $plantName = Plant::where('uuid', $userPlant)->value('plant');

        $noDokumen = List_form::where('plant', $userPlant)
            ->where('laporan', 'Pemeriksaan Metal Detector')
            ->value('no_dokumen');

        $dateFilter = $date
            ? \Carbon\Carbon::parse($date)->format('d-m-Y')
            : 'All Dates';

        $susText = $plantName == 'Berbek' ? '2.5' : '2.0';

        $rows = [];
        foreach ($metals as $item) {
            $rows[(int) \Carbon\Carbon::parse($item->pukul)->format('H')] = $item;
        }

        $catatan = $metals->pluck('catatan')->filter()->unique()->implode(', ');

        $first        = $metals->first();
        $pemeriksa    = trim((string) ($first->username ?? ''));
        $tglPemeriksa = $first->created_at
            ? \Carbon\Carbon::parse($first->created_at)->format('d-m-Y')
            : '';

        $spvRow = $metals->first(fn($m) => !empty($m->nama_spv));
        $spv    = $spvRow ? trim((string) $spvRow->nama_spv) : '';
        $tglSpv = ($spvRow && $spvRow->tgl_update_spv)
            ? \Carbon\Carbon::parse($spvRow->tgl_update_spv)->format('d-m-Y')
            : '';

        if (ob_get_length()) {
            ob_end_clean();
        }

        $pdf = new \TCPDF('L', PDF_UNIT, 'A4', true, 'UTF-8', false);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetTitle('Pengecekan Metal Detector');

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 5);

        $pdf->SetFont('helvetica', '', 6);
        $pdf->AddPage();

        $html = view('reports.metal-detector', compact(
            'rows',
            'dateFilter',
            'susText',
            'catatan',
            'noDokumen',
            'pemeriksa',
            'tglPemeriksa',
            'spv',
            'tglSpv'
        ))->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $filename = 'Pengecekan_Metal_Detector_' .
            ($date ? \Carbon\Carbon::parse($date)->format('d-m-Y') : now()->format('d-m-Y')) .
            '.pdf';

        $pdf->Output($filename, 'I');

        exit();
    }

    public function exportExcel(Request $request)
    {
        try {
            $date      = $request->input('date');
            $search    = $request->input('search');
            $userPlant = Auth::user()->plant;
            $isAudit   = $request->input('is_audit', 0);

            $metals = Metal::where('plant', $userPlant)
                ->where('is_audit', $isAudit)
                ->when($search, function ($query) use ($search) {
                    $query->where('username', 'like', "%{$search}%");
                })
                ->when($date, function ($query) use ($date) {
                    $query->whereDate('date', $date);
                })
                ->orderBy('pukul')
                ->get();

            if ($request->boolean('check')) {
                if ($metals->isEmpty()) {
                    session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
                }
                return response()->json(['exists' => $metals->isNotEmpty()]);
            }

            if ($metals->isEmpty()) {
                return redirect()->back()
                    ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }
                        
            $template = base_path('form retort/FM QT 26 Pemeriksaan Metal Detector.xlsx');

            $spreadsheet = IOFactory::load($template);
            $sheet = $spreadsheet->getActiveSheet();

            $plantName = Plant::where('uuid', $userPlant)
                ->value('plant');

            if ($plantName == 'Cikande 2') {
                $sheet->setCellValue('P9', 'SUS 2.0 mm');
            } elseif ($plantName == 'Berbek') {
                $sheet->setCellValue('P9', 'SUS 2.5 mm');
            } else {
                $sheet->setCellValue('P9', 'SUS 2.0 mm');
            }

            $sheet->getStyle($sheet->calculateWorksheetDimension())
                ->getFont()
                ->setName('Times New Roman');

            $sheet->getStyle($sheet->calculateWorksheetDimension())
                ->getAlignment()
                ->setVertical(Alignment::VERTICAL_CENTER);

            if ($date) {
                $sheet->setCellValue(
                    'B7',
                    'Hari / Tanggal : ' . Carbon::parse($date)->format('d-m-Y')
                );
            }

            foreach ($data as $item) {
                $row = 11 + (int) Carbon::parse($item->pukul)->format('H');

                $values = [
                    "B{$row}" => $item->fe === 'Terdeteksi' ? 'V' : '',
                    "I{$row}" => $item->nfe === 'Terdeteksi' ? 'V' : '',
                    "P{$row}" => $item->sus === 'Terdeteksi' ? 'V' : '',
                    "W{$row}" => $item->username ?? '-',
                    "X{$row}" => $item->nama_produksi ?? '-',
                ];

                foreach ($values as $cell => $value) {
                    $sheet->setCellValue($cell, $value);

                    $sheet->getStyle($cell)
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                        ->setVertical(Alignment::VERTICAL_CENTER);
                }
            }

            $namaSpv = $data->pluck('nama_spv')
                ->filter()
                ->unique()
                ->first();

            $sheet->setCellValue('U41', '(' . ($namaSpv ?? '-') . ')');

            $sheet->getStyle('U41')
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle('U41')
                ->getFont()
                ->setUnderline(true);

            $noDokumen = List_form::where('plant', $userPlant)
                ->where('laporan', 'Pemeriksaan Metal Detector')
                ->value('no_dokumen');

            $sheet->setCellValue('X35', $noDokumen ?? '-');

            $sheet->getStyle('X35')
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                ->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle('X35')
                ->getFont()
                ->setItalic(true);

            $catatan = $data->pluck('catatan')
                ->filter()
                ->unique()
                ->implode(', ');

            $sheet->setCellValue('B40', $catatan ?: ': -');

            $sheet->getStyle('B40')
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_TOP)
                ->setWrapText(true);

            if (!empty($catatan)) {
                $sheet->getStyle('B40')
                    ->getFont()
                    ->setUnderline(true);
            }


            $filename = 'Pengecekan_Metal_Detector_' .
                ($date ? Carbon::parse($date)->format('d-m-Y') : now()->format('d-m-Y')) .
                '.xlsx';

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
}
