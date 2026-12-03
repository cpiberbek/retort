<?php

namespace App\Http\Controllers;

use App\Models\Wire;
use App\Models\Produk;
use App\Models\Mesin;
use App\Models\Supplier;
use App\Models\List_form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use TCPDF;

class WireController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->user()->isAuditView()) {
            return redirect()->route('wire.audit');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');
        $userPlant = Auth::user()->plant;

        $data = Wire::query()
            ->where('plant', $userPlant)
            ->where('is_audit', false)
            ->with('auditVersion')
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhere('nama_supplier', 'like', "%{$search}%")
                        ->orWhere('data_wire', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view(
            'form.wire.index',
            compact('data', 'search', 'date', 'shift')
        );
    }

    public function auditIndex(Request $request)
    {
        if (!auth()->user()->isAuditView()) {                   
            return redirect()->route('wire.index');
        }
        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');
        $userPlant = Auth::user()->plant;

        $data = Wire::query()
            ->where('plant', $userPlant)
            ->where(function ($query) {
                $query->where('is_audit', true)
                    ->orWhere(function ($subQuery) {
                        $subQuery->where('is_audit', false)
                            ->whereDoesntHave('auditVersion');
                    });
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhere('nama_supplier', 'like', "%{$search}%")
                        ->orWhere('data_wire', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->orderByRaw('COALESCE((SELECT original.date FROM wires AS original WHERE original.uuid = wires.source_uuid LIMIT 1), wires.date) DESC')
            ->orderByRaw('CAST(COALESCE((SELECT original.shift FROM wires AS original WHERE original.uuid = wires.source_uuid LIMIT 1), wires.shift) AS UNSIGNED) DESC')
            ->orderByRaw('COALESCE((SELECT original.created_at FROM wires AS original WHERE original.uuid = wires.source_uuid LIMIT 1), wires.created_at) DESC')
            ->paginate(10)
            ->appends($request->all());

        return view(
            'form.wire.index_audit',
            compact('data', 'search', 'date', 'shift')
        );
    }

    public function duplicateToAudit($uuid)
    {
        $wire = Wire::where('uuid', $uuid)
            ->where('is_audit', false)
            ->firstOrFail();

        $audit = $wire->auditVersion;

        if (!$audit) {
            $audit = $wire->copyToAudit();
        }

        return redirect()->route(
            'wire.edit.form',
            $audit->uuid
        );
    }

    public function autoDuplicateToAudit($uuid)
    {
        $created = false;
 
        DB::transaction(function () use ($uuid, &$created) {
            $wire = Wire::where('uuid', $uuid)
                ->where('plant', Auth::user()->plant)
                ->where('is_audit', false)
                ->lockForUpdate()
                ->firstOrFail();
 
            if (!$wire->auditVersion) {
                $wire->copyToAudit();
                $created = true;
            }
        });
 
        return back()->with(
            'success',
            $created
                ? 'Data berhasil diduplikasi menjadi data Audit.'
                : 'Data Audit sudah tersedia, tidak diduplikasi ulang.'
        );
    }
 
    private function bulkAuditBaseQuery(string $start, string $end)
    {
        return Wire::query()
            ->where('plant', Auth::user()->plant)
            ->where('is_audit', false)
            ->whereDate('date', '>=', $start)
            ->whereDate('date', '<=', $end);
    }
 
    public function auditBulkPreview(Request $request)
    {
        $request->validate([
            'start_date' => ['required', 'date'],
            'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
        ]);
 
        $base = fn () => $this->bulkAuditBaseQuery($request->start_date, $request->end_date);
 
        $total    = $base()->count();
        $sudahAda = $base()->whereHas('auditVersion')->count();
 
        return response()->json([
            'total'       => $total,
            'sudah_ada'   => $sudahAda,
            'akan_dibuat' => $total - $sudahAda,
        ]);
    }
 
    public function auditBulkExecute(Request $request)
    {
        $request->validate([
            'start_date' => ['required', 'date'],
            'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
        ]);
 
        $rows = $this->bulkAuditBaseQuery($request->start_date, $request->end_date)
            ->whereDoesntHave('auditVersion')
            ->get();
 
        if ($rows->isEmpty()) {
            return back()->with('info', 'Tidak ada data yang perlu diduplikasi.');
        }
 
        $created = 0;
        $failed  = 0;
 
        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, &$created) {
                    // Cek ulang di dalam transaksi supaya tidak dobel
                    $fresh = Wire::where('uuid', $row->uuid)->lockForUpdate()->first();
 
                    if ($fresh && !$fresh->auditVersion()->exists()) {
                        $fresh->copyToAudit();
                        $created++;
                    }
                });
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }
 
        if ($failed > 0) {
            return back()->with('warning', "{$created} data berhasil diduplikasi, {$failed} gagal (cek log).");
        }
 
        return back()->with('success', "{$created} data berhasil diduplikasi menjadi data Audit.");
    }

    public function exportPdf(Request $request)
    {
        $search    = $request->input('search');
        $date      = $request->input('date');
        $shift     = $request->input('shift');
        $userPlant = Auth::user()->plant;
        $isAudit = $request->input('is_audit', 0);

        $items = Wire::query()
            ->where('plant', $userPlant)
            ->where('is_audit', $isAudit)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nama_produk', 'like', "%{$search}%")
                        ->orWhere('nama_supplier', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->orderBy('date', 'asc')
            ->orderBy('shift', 'asc')
            ->get();

        if ($request->boolean('check')) {
            if ($items->isEmpty()) {
                session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }
            return response()->json(['exists' => $items->isNotEmpty()]);
        }

        if ($items->isEmpty()) {
            return redirect()->back()
                ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
        }

        $noDokumen = List_form::where('plant', $userPlant)
            ->where('laporan', 'Data No. Lot Wire')
            ->value('no_dokumen');

        $grids = [];

        foreach ($items as $item) {
            $dataWire = json_decode($item->data_wire, true);

            if (!is_array($dataWire)) {
                continue;
            }

            foreach ($dataWire as $mesin) {
                $details = $mesin['detail'] ?? [];

                if (!is_array($details)) {
                    continue;
                }

                foreach ($details as $detail) {
                    $grids[] = [
                        'mesin'  => $mesin['mesin'] ?? '-',
                        'start'  => $detail['start'] ?? '-',
                        'end'    => $detail['end'] ?? '-',
                        'no_lot' => $detail['no_lot'] ?? '-',
                    ];
                }
            }
        }

        $pages = array_chunk($grids, 45);

        if (empty($pages)) {
            $pages = [[]];
        }

        $firstItem = $items->first();

        $supplier = $firstItem->nama_supplier ?? '-';

        $pemeriksa = trim((string) ($firstItem->username_updated ?? $firstItem->username ?? ''));

        $tglPemeriksa = $firstItem && $firstItem->created_at
            ? \Carbon\Carbon::parse($firstItem->created_at)->format('d-m-Y')
            : '';

        $semuaDisetujui = $items->isNotEmpty()
            && $items->every(fn ($item) => (string) $item->status_spv === '1');

        $spv = $semuaDisetujui
            ? trim((string) ($firstItem->nama_spv ?? ''))
            : '';

        $tglSpv = $semuaDisetujui && $firstItem->tgl_update_spv
            ? \Carbon\Carbon::parse($firstItem->tgl_update_spv)->format('d-m-Y')
            : '';

        if (ob_get_length()) {
            ob_end_clean();
        }

        $pdf = new \TCPDF('L', PDF_UNIT, 'A4', true, 'UTF-8', false);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor('CPI');
        $pdf->SetTitle('Laporan Data No. Lot Wire');
        $pdf->SetSubject('Laporan Data No. Lot Wire');

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 5);

        $pdf->SetFont('helvetica', '', 7);
        $pdf->AddPage();

        $html = view('reports.wire', compact(
            'pages',
            'request',
            'noDokumen',
            'supplier',
            'pemeriksa',
            'tglPemeriksa',
            'spv',
            'tglSpv'
        ))->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Output('Laporan_Wire_' . date('d-m-Y_His') . '.pdf', 'I');

        exit();
    }

    public function create()
    {
        $userPlant = Auth::user()->plant;

        $produks = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
            ->where('jenis_mesin', 'Stuffing')
            ->orderBy('nama_mesin')
            ->get();

        $suppliers = Supplier::where('plant', $userPlant)
            ->where('jenis_barang', 'Packaging')
            ->orderBy('nama_supplier')
            ->get();

        return view('form.wire.create', compact('produks', 'mesins', 'suppliers'));
    }

    public function store(Request $request)
    {
        $username   = Auth::user()->username ?? 'User RTM';
        $userPlant  = Auth::user()->plant;

        $request->validate([
            'date'        => 'required|date',
            'shift'       => 'required',
            'nama_produk' => 'required',
            'nama_supplier' => 'required',
            'catatan'         => 'nullable|string',
            'data_wire'       => 'nullable|array',
        ]);

        $data = $request->only(['date', 'shift', 'nama_produk', 'nama_supplier', 'catatan']);
        $data['username']        = $username;
        $data['plant']           = $userPlant;
        $data['status_spv']      = "0";
        $data['data_wire']       = json_encode($request->input('data_wire', []), JSON_UNESCAPED_UNICODE);

        Wire::create($data);

        return redirect()->route('wire.index')
            ->with('success', 'Data No. Lot Wire berhasil disimpan');
    }

    public function update(string $uuid)
    {
        $wire = Wire::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $produks = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
            ->where('jenis_mesin', 'Stuffing')
            ->orderBy('nama_mesin')
            ->get();

        $suppliers = Supplier::where('plant', $userPlant)
            ->where('jenis_barang', 'Packaging')
            ->orderBy('nama_supplier')
            ->get();

        $wireData = !empty($wire->data_wire) ? json_decode($wire->data_wire, true) : [];

        return view('form.wire.update', compact('wire', 'produks', 'wireData', 'mesins', 'suppliers'));
    }

    public function update_qc(Request $request, string $uuid)
    {
        $wire = Wire::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User RTM';

        $request->validate([
            'date'           => 'required|date',
            'shift'          => 'required',
            'nama_produk'    => 'required|string',
            'nama_supplier'  => 'required|string',
            'catatan'        => 'nullable|string',
            'data_wire'      => 'nullable|array',
        ]);

        $data_wire = $request->input('data_wire', []);

        $wire->update([
            'date'             => $request->date,
            'shift'            => $request->shift,
            'nama_produk'      => $request->nama_produk,
            'nama_supplier'    => $request->nama_supplier,
            'catatan'          => $request->catatan,
            'username_updated' => $username_updated,
            'data_wire'        => json_encode($data_wire, JSON_UNESCAPED_UNICODE),
        ]);

        return redirect()->route('wire.index')->with('success', 'Data No. Lot Wire berhasil diperbarui');
    }

    public function edit(string $uuid)
    {
        $wire = Wire::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $produks = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
            ->where('jenis_mesin', 'Stuffing')
            ->orderBy('nama_mesin')
            ->get();

        $suppliers = Supplier::where('plant', $userPlant)
            ->where('jenis_barang', 'Packaging')
            ->orderBy('nama_supplier')
            ->get();

        $wireData = !empty($wire->data_wire) ? json_decode($wire->data_wire, true) : [];

        return view('form.wire.edit', compact('wire', 'produks', 'wireData', 'mesins', 'suppliers'));
    }

    public function edit_spv(Request $request, string $uuid)
    {
        $wire = Wire::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User RTM';

        $request->validate([
            'date'           => 'required|date',
            'shift'          => 'required',
            'nama_produk'    => 'required|string',
            'nama_supplier'  => 'required|string',
            'catatan'        => 'nullable|string',
            'data_wire'      => 'nullable|array',
        ]);

        $data_wire = $request->input('data_wire', []);

        $wire->update([
            'date'             => $request->date,
            'shift'            => $request->shift,
            'nama_produk'      => $request->nama_produk,
            'nama_supplier'    => $request->nama_supplier,
            'catatan'          => $request->catatan,
            'username_updated' => $username_updated,
            'data_wire'        => json_encode($data_wire, JSON_UNESCAPED_UNICODE),
        ]);

        return redirect()->route('wire.index')->with('success', 'Data No. Lot Wire berhasil diperbarui');
    }

    public function verification(Request $request)
    {
        $search     = $request->input('search');
        $date = $request->input('date');
        $userPlant  = Auth::user()->plant;

        $data = Wire::query()
            ->where('plant', $userPlant)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhere('nama_supplier', 'like', "%{$search}%")
                        ->orWhere('data_wire', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('form.wire.index', compact('data', 'search', 'date'));
    }

    public function updateVerification(Request $request, $uuid)
    {
        $request->validate([
            'status_spv' => 'required|in:1,2',
            'catatan_spv' => 'nullable|string|max:255',
            'tgl_update_spv'
        ]);

        $wire = Wire::where('uuid', $uuid)->firstOrFail();

        $wire->update([
            'status_spv' => $request->status_spv,
            'catatan_spv' => $request->catatan_spv,
            'nama_spv' => Auth::user()->username,
            'tgl_update_spv' => now(),
        ]);

        return redirect()->route('wire.index', [
            'page' => $request->input('page', 1),
            'search' => $request->input('search'),
            'date' => $request->input('date'),
            'shift' => $request->input('shift'),
        ])->with('success', 'Status Verifikasi Data No. Lot Wire berhasil diperbarui.');
    }

    public function multiVerification(Request $request)
    {
        $request->validate([
            'startdate' => 'required|date',
            'enddate'   => 'required|date|after_or_equal:startdate',
        ]);

        $updated = Wire::where('is_audit', 0)
            ->where('plant', Auth::user()->plant_active ?? Auth::user()->plant)
            ->where('status_spv', 0)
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

        return redirect()->route('wire.index')
            ->with('success', "Multi Verification Data No. Lot Wire berhasil. {$updated} data diperbarui.");
    }

    public function destroy($uuid)
    {
        $wire = Wire::where('uuid', $uuid)->firstOrFail();
        $wire->delete();
        return redirect()->route('wire.index')->with('success', 'Wire berhasil dihapus');
    }

    public function recyclebin()
    {
        $wire = Wire::onlyTrashed()
            ->orderBy('deleted_at', 'desc')
            ->paginate(10);

        return view('form.wire.recyclebin', compact('wire'));
    }
    public function restore($uuid)
    {
        $wire = Wire::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $wire->restore();

        return redirect()->route('wire.recyclebin')
            ->with('success', 'Data berhasil direstore.');
    }
    public function deletePermanent($uuid)
    {
        $wire = Wire::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $wire->forceDelete();

        return redirect()->route('wire.recyclebin')
            ->with('success', 'Data berhasil dihapus permanen.');
    }
}
