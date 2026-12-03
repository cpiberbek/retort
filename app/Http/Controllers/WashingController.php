<?php

namespace App\Http\Controllers;

use App\Models\Washing;
use App\Models\Produk;
use App\Models\List_form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use TCPDF;

class WashingController extends Controller
{

    private const LAPORAN_WASHING = 'Pemeriksaan Washing - Drying';

    public function index(Request $request)
    {
        if (Auth::user()->isAuditView()) {
            return redirect()->route('washing.audit');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');
        $kode_batch = $request->input('kode_batch');
        $userPlant = Auth::user()->plant;

        $data = Washing::with(['mincing', 'auditVersion'])
            ->where('plant', $userPlant)
            ->where('is_audit', false)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhereHas('mincing', function ($sub) use ($search) {
                            $sub->where('kode_produksi', 'like', "%{$search}%");
                        });
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->when($kode_batch, function ($query) use ($kode_batch) {
                $query->whereHas('mincing', function ($q) use ($kode_batch) {
                    $q->where('kode_produksi', 'like', "%{$kode_batch}%");
                });
            })
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('form.washing.index', compact(
            'data',
            'search',
            'date',
            'shift',
            'kode_batch'
        ));
    }

    public function auditIndex(Request $request)
    {
        if (!Auth::user()->isAuditView()) {
            return redirect()->route('washing.index');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');
        $kode_batch = $request->input('kode_batch');
        $userPlant = Auth::user()->plant;

        $data = Washing::with(['mincing', 'auditVersion'])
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
                        ->orWhereHas('mincing', function ($sub) use ($search) {
                            $sub->where('kode_produksi', 'like', "%{$search}%");
                        });
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->when($kode_batch, function ($query) use ($kode_batch) {
                $query->whereHas('mincing', function ($q) use ($kode_batch) {
                    $q->where('kode_produksi', 'like', "%{$kode_batch}%");
                });
            })
            ->orderByRaw('COALESCE((SELECT original.date FROM washings AS original WHERE original.uuid = washings.source_uuid LIMIT 1), washings.date) DESC')
            ->orderByRaw('CAST(COALESCE((SELECT original.shift FROM washings AS original WHERE original.uuid = washings.source_uuid LIMIT 1), washings.shift) AS UNSIGNED) DESC')
            ->orderByRaw('COALESCE((SELECT original.created_at FROM washings AS original WHERE original.uuid = washings.source_uuid LIMIT 1), washings.created_at) DESC')
            ->paginate(10)
            ->appends($request->all());

        return view('form.washing.index_audit', compact(
            'data',
            'search',
            'date',
            'shift',
            'kode_batch'
        ));
    }

    public function duplicateToAudit(string $uuid)
    {
        $washing = Washing::where('uuid', $uuid)
            ->where('is_audit', false)
            ->firstOrFail();

        if ($existing = $washing->auditVersion) {
            return redirect()->route('washing.edit.form', $existing->uuid);
        }

        $clone = $this->createCorrectedAudit($washing);

        return redirect()->route('washing.edit.form', $clone->uuid)
            ->with('info', 'Salinan data audit berhasil dibuat. Silakan lakukan penyesuaian.');
    }

    private function createCorrectedAudit(Washing $washing): Washing
    {
        return DB::transaction(function () use ($washing) {
            $clone = $washing->copyToAudit();

            $this->autoCorrectFromMaster(
                $clone,
                self::LAPORAN_WASHING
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
            ->where('laporan', self::LAPORAN_WASHING)
            ->first();

        abort_if(
            empty($master?->standar_ref),
            422,
            'Master auto correct belum diterapkan untuk plant ini.'
        );

        $base = Washing::where('plant', $plant)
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
            return redirect()->route('washing.index')
                ->with('warning', 'Tidak ada entry di tanggal ini.');
        }

        $targets = (clone $base)
            ->whereDoesntHave('auditVersion')
            ->get();

        $skipped = $total - $targets->count();
        $created = 0;
        $failed = 0;

        foreach ($targets as $washing) {
            try {
                $this->createCorrectedAudit($washing);
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                report($e);
            }
        }

        if ($created === 0 && $failed === 0) {
            return redirect()->route('washing.index')
                ->with('info', "0 data baru. {$skipped} data dilewati karena sudah ada audit.");
        }

        $msg = "{$created} data diduplikasi dan disesuaikan sesuai master. {$skipped} dilewati karena sudah ada.";

        if ($failed) {
            $msg .= " {$failed} gagal diproses (cek log).";
        }

        return redirect()
            ->route('washing.index')
            ->with($failed ? 'warning' : 'success', $msg);
    }

    private function autoCorrectFromMaster($model, string $laporan): void
    {
        $master = List_form::where('plant', $model->plant)
            ->where('laporan', $laporan)
            ->first();

        $std = $master?->standar_ref;

        if (!is_array($std) || empty($std)) {
            return;
        }

        foreach ($std as $col => $rule) {
            if (!is_string($col) || !array_key_exists($col, $model->getAttributes())) {
                continue;
            }

            [$apply, $value] = $this->acResolve($rule);

            if ($apply) {
                $model->$col = $value;
            }
        }

        $model->save();
    }

    private function acResolve($rule): array
    {
        if ($this->acIsRange($rule)) {
            $value = $this->acRandomize($rule);

            return [$value !== null, $value];
        }

        if (
            is_array($rule)
            || $rule === null
            || (is_string($rule) && trim($rule) === '')
        ) {
            return [false, null];
        }

        return [true, $rule];
    }

    private function acIsRange($rule): bool
    {
        return is_array($rule)
            && (
                array_key_exists('min', $rule)
                || array_key_exists('max', $rule)
            );
    }

    private function acRandomize(array $range): ?float
    {
        if (
            !isset($range['min'], $range['max'])
            || $range['min'] === ''
            || $range['max'] === ''
        ) {
            return null;
        }

        $min = (int) round((float) $range['min'] * 100);
        $max = (int) round((float) $range['max'] * 100);

        if ($min > $max) {
            return null;
        }

        return round(mt_rand($min, $max) / 100, 2);
    }

    public function exportPdf(Request $request)
    {
        $search     = $request->input('search');
        $date       = $request->input('date');
        $shift      = $request->input('shift');
        $kode_batch = $request->input('kode_batch');
        $userPlant  = Auth::user()->plant;
        $isAudit    = $request->input('is_audit', 0);

        $items = Washing::with('mincing')
            ->where('plant', $userPlant)
            ->where('is_audit', $isAudit)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nama_produk', 'like', "%{$search}%")
                        ->orWhereHas('mincing', function ($sub) use ($search) {
                            $sub->where('kode_produksi', 'like', "%{$search}%");
                        });
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->when($kode_batch, function ($query) use ($kode_batch) {
                $query->whereHas('mincing', function ($q) use ($kode_batch) {
                    $q->where('kode_produksi', 'like', "%{$kode_batch}%");
                });
            })
            ->orderBy('date', 'asc')
            ->orderBy('shift', 'asc')
            ->orderBy('pukul', 'asc')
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
            ->where('laporan', 'Pemeriksaan Washing - Drying')
            ->value('no_dokumen');

        $item = $items->first();

        $rows = [
            'Nama Produk'                    => $item->nama_produk ?? '-',
            'Kode Produksi'                  => optional($item->mincing ?? null)->kode_produksi ?? '-',
            'Waktu'                          => ($item && $item->pukul) ? \Carbon\Carbon::parse($item->pukul)->format('H:i') : '-',
            'Panjang Produk Akhir'           => $item->panjang_produk ?? '-',
            'Diameter Produk Akhir'          => $item->diameter_produk ?? '-',
            'Airtrap'                        => $item->airtrap ?? '-',
            'Lengket'                        => $item->lengket ?? '-',
            'Sisa Adonan'                    => $item->sisa_adonan ?? '-',
            'Cek Kebocoran/Vacuum'           => $item->kebocoran ?? '-',
            'Kekuatan Seal'                  => $item->kekuatan_seal ?? '-',
            'Print Kode Produksi'            => $item->print_kode ?? '-',
            'Konsentrasi PC Kleer 1'         => $item->konsentrasi_pckleer ?? '-',
            'Suhu PC Kleer 1'                => $item->suhu_pckleer_1 ?? '-',
            'Suhu PC Kleer 2'                => $item->suhu_pckleer_2 ?? '-',
            'pH PC Kleer'                    => $item->ph_pckleer ?? '-',
            'Kondisi Air PC Kleer'           => $item->kondisi_air_pckleer ?? '-',
            'Konsentrasi Pottasium Sorbate'  => $item->konsentrasi_pottasium ?? '-',
            'Suhu Pottasium Sorbate'         => $item->suhu_pottasium ?? '-',
            'pH Pottasium Sorbate'           => $item->ph_pottasium ?? '-',
            'Kondisi Air Pottasium Sorbate'  => $item->kondisi_pottasium ?? '-',
            'Suhu Heater'                    => $item->suhu_heater ?? '-',
            'Speed Conv. Drying 1'           => $item->speed_1 ?? '-',
            'Speed Conv. Drying 2'           => $item->speed_2 ?? '-',
            'Speed Conv. Drying 3'           => $item->speed_3 ?? '-',
            'Speed Conv. Drying 4'           => $item->speed_4 ?? '-',
        ];

        $catatan = $item->catatan ?? '';

        $usernames = collect([
            $item->username_updated ?? null,
            $item->username ?? null,
            $item->nama_spv ?? null,
        ])->filter()->unique()->values();

        $userMap  = \App\Models\User::whereIn('username', $usernames)->pluck('name', 'username');
        $namaUser = fn($username) => $username ? ($userMap[$username] ?? $username) : '';

        $pemeriksa    = $item ? $namaUser(trim((string) ($item->username_updated ?? $item->username))) : '';
        $tglPemeriksa = ($item && $item->created_at)
            ? \Carbon\Carbon::parse($item->created_at)->format('d-m-Y')
            : '';

        $spv    = ($item && !empty($item->nama_spv)) ? $namaUser(trim((string) $item->nama_spv)) : '';
        $tglSpv = ($item && !empty($item->nama_spv) && $item->tgl_update_spv)
            ? \Carbon\Carbon::parse($item->tgl_update_spv)->format('d-m-Y')
            : '';

        if (ob_get_length()) {
            ob_end_clean();
        }

        $pdf = new \TCPDF('P', PDF_UNIT, 'F4', true, 'UTF-8', false);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetTitle('Laporan Pemeriksaan Washing - Drying');

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 5);

        $pdf->SetFont('helvetica', '', 6);
        $pdf->AddPage();

        $html = view('reports.washing', compact(
            'rows',
            'catatan',
            'noDokumen',
            'pemeriksa',
            'tglPemeriksa',
            'spv',
            'tglSpv'
        ))->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Output('Laporan_Washing_' . date('d-m-Y_His') . '.pdf', 'I');

        exit();
    }

    public function create()
    {
        $userPlant = Auth::user()->plant;
        $produks = Produk::where('plant', $userPlant)->get();

        return view('form.washing.create', compact('produks'));
    }

    public function store(Request $request)
    {
        $username   = Auth::user()->username ?? 'User RTM';
        $userPlant  = Auth::user()->plant;
        $nama_produksi = session()->has('selected_produksi')
            ? \App\Models\User::where('uuid', session('selected_produksi'))->first()->name
            : 'Produksi RTT';

        // Validasi semua field sesuai tipe data
        $request->validate([
            'date'                   => 'required|date',
            'shift'                  => 'required|string',
            'nama_produk'            => 'required|string',
            'kode_produksi'          => 'required|string',
            'pukul'                  => 'required',
            'panjang_produk'         => 'nullable|numeric',
            'diameter_produk'        => 'nullable|numeric',
            'airtrap'                => 'nullable|string',
            'lengket'                => 'nullable|string',
            'sisa_adonan'            => 'nullable|string',
            'kebocoran'              => 'nullable|string',
            'kekuatan_seal'          => 'nullable|string',
            'print_kode'             => 'nullable|string',
            'konsentrasi_pckleer'    => 'nullable|numeric',
            'suhu_pckleer_1'         => 'nullable|numeric',
            'suhu_pckleer_2'         => 'nullable|numeric',
            'ph_pckleer'             => 'nullable|numeric',
            'kondisi_air_pckleer'    => 'nullable|string',
            'konsentrasi_pottasium'  => 'nullable|numeric',
            'suhu_pottasium'         => 'nullable|numeric',
            'ph_pottasium'           => 'nullable|numeric',
            'kondisi_pottasium'      => 'nullable|string',
            'suhu_heater'            => 'nullable|numeric',
            'speed_1'                => 'nullable|numeric',
            'speed_2'                => 'nullable|numeric',
            'speed_3'                => 'nullable|numeric',
            'speed_4'                => 'nullable|numeric',
            'catatan'                => 'nullable|string',
        ]);

        $data = $request->only([
            'date',
            'shift',
            'nama_produk',
            'kode_produksi',
            'pukul',
            'panjang_produk',
            'diameter_produk',
            'airtrap',
            'lengket',
            'sisa_adonan',
            'kebocoran',
            'kekuatan_seal',
            'print_kode',
            'konsentrasi_pckleer',
            'suhu_pckleer_1',
            'suhu_pckleer_2',
            'ph_pckleer',
            'kondisi_air_pckleer',
            'konsentrasi_pottasium',
            'suhu_pottasium',
            'ph_pottasium',
            'kondisi_pottasium',
            'suhu_heater',
            'speed_1',
            'speed_2',
            'speed_3',
            'speed_4',
            'catatan'
        ]);

        // Tambahan default
        $data['username']            = $username;
        $data['plant']               = $userPlant;
        $data['nama_produksi']       = $nama_produksi;
        $data['status_produksi']     = "1";
        $data['tgl_update_produksi'] = now()->addHour();
        $data['status_spv']          = "0";

        Washing::create($data);

        return redirect()->route('washing.index')->with('success', 'Pemeriksaan Washing - Drying berhasil disimpan');
    }

    public function update(string $uuid)
    {
        $washing = Washing::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;
        $produks = Produk::where('plant', $userPlant)->get();

        return view('form.washing.update', compact('washing', 'produks'));
    }

    public function update_qc(Request $request, string $uuid)
    {
        $washing = Washing::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User QC';

        $request->validate([
            'date'                   => 'required|date',
            'shift'                  => 'required|string',
            'nama_produk'            => 'required|string',
            'kode_produksi'          => 'required|string',
            'pukul'                  => 'required',
            'panjang_produk'         => 'nullable|numeric',
            'diameter_produk'        => 'nullable|numeric',
            'airtrap'                => 'nullable|string',
            'lengket'                => 'nullable|string',
            'sisa_adonan'            => 'nullable|string',
            'kebocoran'              => 'nullable|string',
            'kekuatan_seal'          => 'nullable|string',
            'print_kode'             => 'nullable|string',
            'konsentrasi_pckleer'    => 'nullable|numeric',
            'suhu_pckleer_1'         => 'nullable|numeric',
            'suhu_pckleer_2'         => 'nullable|numeric',
            'ph_pckleer'             => 'nullable|numeric',
            'kondisi_air_pckleer'    => 'nullable|string',
            'konsentrasi_pottasium'  => 'nullable|numeric',
            'suhu_pottasium'         => 'nullable|numeric',
            'ph_pottasium'           => 'nullable|numeric',
            'kondisi_pottasium'      => 'nullable|string',
            'suhu_heater'            => 'nullable|numeric',
            'speed_1'                => 'nullable|numeric',
            'speed_2'                => 'nullable|numeric',
            'speed_3'                => 'nullable|numeric',
            'speed_4'                => 'nullable|numeric',
            'berat_produk'           => 'nullable|numeric',
            'suhu_produk'            => 'nullable|numeric',
            'jumlah_tray'            => 'nullable|string',
            'total_reject'           => 'nullable|numeric',
            'catatan'                => 'nullable|string',
        ]);

        $data = $request->only([
            'date',
            'shift',
            'nama_produk',
            'kode_produksi',
            'pukul',
            'panjang_produk',
            'diameter_produk',
            'airtrap',
            'lengket',
            'sisa_adonan',
            'kebocoran',
            'kekuatan_seal',
            'print_kode',
            'konsentrasi_pckleer',
            'suhu_pckleer_1',
            'suhu_pckleer_2',
            'ph_pckleer',
            'kondisi_air_pckleer',
            'konsentrasi_pottasium',
            'suhu_pottasium',
            'ph_pottasium',
            'kondisi_pottasium',
            'suhu_heater',
            'speed_1',
            'speed_2',
            'speed_3',
            'speed_4',
            'berat_produk',
            'suhu_produk',
            'jumlah_tray',
            'total_reject',
            'catatan'
        ]);

        $data['username_updated'] = $username_updated;

        $washing->update($data);

        return redirect()->route('washing.index')->with('success', 'Data Pemeriksaan Washing - Drying berhasil diperbarui');
    }

    public function edit(string $uuid)
    {
        $washing = Washing::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;
        $produks = Produk::where('plant', $userPlant)->get();

        return view('form.washing.edit', compact('washing', 'produks'));
    }

    public function edit_spv(Request $request, string $uuid)
    {
        $washing = Washing::where('uuid', $uuid)->firstOrFail();

        $request->validate([
            'date'                   => 'required|date',
            'shift'                  => 'required|string',
            'nama_produk'            => 'required|string',
            'kode_produksi'          => 'required|string',
            'pukul'                  => 'required',
            'panjang_produk'         => 'nullable|numeric',
            'diameter_produk'        => 'nullable|numeric',
            'airtrap'                => 'nullable|string',
            'lengket'                => 'nullable|string',
            'sisa_adonan'            => 'nullable|string',
            'kebocoran'              => 'nullable|string',
            'kekuatan_seal'          => 'nullable|string',
            'print_kode'             => 'nullable|string',
            'konsentrasi_pckleer'    => 'nullable|numeric',
            'suhu_pckleer_1'         => 'nullable|numeric',
            'suhu_pckleer_2'         => 'nullable|numeric',
            'ph_pckleer'             => 'nullable|numeric',
            'kondisi_air_pckleer'    => 'nullable|string',
            'konsentrasi_pottasium'  => 'nullable|numeric',
            'suhu_pottasium'         => 'nullable|numeric',
            'ph_pottasium'           => 'nullable|numeric',
            'kondisi_pottasium'      => 'nullable|string',
            'suhu_heater'            => 'nullable|numeric',
            'speed_1'                => 'nullable|numeric',
            'speed_2'                => 'nullable|numeric',
            'speed_3'                => 'nullable|numeric',
            'speed_4'                => 'nullable|numeric',
            'berat_produk'           => 'nullable|numeric',
            'suhu_produk'            => 'nullable|numeric',
            'jumlah_tray'            => 'nullable|string',
            'total_reject'           => 'nullable|numeric',
            'catatan'                => 'nullable|string',
        ]);

        $data = $request->only([
            'date',
            'shift',
            'nama_produk',
            'kode_produksi',
            'pukul',
            'panjang_produk',
            'diameter_produk',
            'airtrap',
            'lengket',
            'sisa_adonan',
            'kebocoran',
            'kekuatan_seal',
            'print_kode',
            'konsentrasi_pckleer',
            'suhu_pckleer_1',
            'suhu_pckleer_2',
            'ph_pckleer',
            'kondisi_air_pckleer',
            'konsentrasi_pottasium',
            'suhu_pottasium',
            'ph_pottasium',
            'kondisi_pottasium',
            'suhu_heater',
            'speed_1',
            'speed_2',
            'speed_3',
            'speed_4',
            'berat_produk',
            'suhu_produk',
            'jumlah_tray',
            'total_reject',
            'catatan'
        ]);

        $washing->update($data);

        return redirect()->route('washing.index')->with('success', 'Data Pemeriksaan Washing - Drying berhasil diperbarui');
    }

    public function verification(Request $request)
    {
        $search     = $request->input('search');
        $date   = $request->input('date');
        $userPlant  = Auth::user()->plant;

        $data = Washing::query()
            ->where('plant', $userPlant)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhere('kode_produksi', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->all());

        return view('form.washing.index', compact('data', 'search', 'date'));
    }

    public function updateVerification(Request $request, $uuid)
    {
        $request->validate([
            'status_spv'  => 'required|in:1,2',
            'catatan_spv' => 'nullable|string|max:255',
        ]);

        $washing = Washing::where('uuid', $uuid)->firstOrFail();

        $washing->update([
            'status_spv'      => $request->status_spv,
            'catatan_spv'     => $request->catatan_spv,
            'nama_spv'        => Auth::user()->username,
            'tgl_update_spv'  => now(),
        ]);

        return redirect()->route('washing.index', [
            'page' => $request->input('page', 1),
            'search' => $request->input('search'),
            'date' => $request->input('date'),
        ])->with('success', 'Status Verifikasi Pemeriksaan Washing - Drying berhasil diperbarui.');
    }

    public function multiVerification(Request $request)
    {
        $request->validate([
            'startdate' => 'required|date',
            'enddate'   => 'required|date|after_or_equal:startdate',
        ]);

        $updated = Washing::where('is_audit', 0)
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

        return redirect()->route('washing.index')
            ->with('success', "Multi Verification Pemeriksaan Washing - Drying berhasil. {$updated} data diperbarui.");
    }

    public function destroy($uuid)
    {
        $washing = Washing::where('uuid', $uuid)->firstOrFail();
        $washing->delete();
        return redirect()->route('washing.index')->with('success', 'Washing berhasil dihapus');
    }

    public function recyclebin()
    {
        $washing = Washing::onlyTrashed()
            ->orderBy('deleted_at', 'desc')
            ->paginate(10);

        return view('form.washing.recyclebin', compact('washing'));
    }
    public function restore($uuid)
    {
        $washing = Washing::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $washing->restore();

        return redirect()->route('washing.recyclebin')
            ->with('success', 'Data berhasil direstore.');
    }
    public function deletePermanent($uuid)
    {
        $washing = Washing::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $washing->forceDelete();

        return redirect()->route('washing.recyclebin')
            ->with('success', 'Data berhasil dihapus permanen.');
    }
}
