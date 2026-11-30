<?php

namespace App\Http\Controllers;

use App\Models\Labelisasi_pvdc;
use App\Models\Mincing;
use App\Models\Produk;
use App\Models\Mesin;
use App\Models\Operator;
use App\Models\List_form;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use TCPDF;

class Labelisasi_pvdcController extends Controller
{

    private function normalizeFilePath(?string $filePath): ?string
    {
        if (empty($filePath)) {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $filePath)) {
            $parsed = parse_url($filePath);
            $path = $parsed['path'] ?? $filePath;
            $path = preg_replace('#^/storage/#i', '', $path);
            return ltrim($path, '/');
        }

        return ltrim($filePath, '/');
    }

    public function index(Request $request)
    {
        if (auth()->user()->isAuditView()) {
            return redirect()->route('labelisasi_pvdc.audit');
        }

        $search    = $request->input('search');
        $date      = $request->input('date');
        $shift     = $request->input('shift');
        $userPlant = Auth::user()->plant;

        $data = Labelisasi_pvdc::query()
        ->where('plant', $userPlant)
        ->with('auditVersion')
        ->where('is_audit', false)
        ->when($search, function ($query) use ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                ->orWhere('nama_produk', 'like', "%{$search}%")
                ->orWhere('nama_operator', 'like', "%{$search}%");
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
        return view('form.labelisasi_pvdc.index', compact('data', 'search', 'date', 'shift'));
    }

    public function auditIndex(Request $request)
    {
        if (!auth()->user()->isAuditView()) {                   
            return redirect()->route('labelisasi_pvdc.index');
        }
        $search = $request->input('search');
        $date = $request->input('date');
        $shift = $request->input('shift');

        $userPlant = Auth::user()->plant;

        $data = Labelisasi_pvdc::where('plant', $userPlant)
            ->where(function ($query) {
                $query->where('is_audit', true)
                    ->orWhere(function ($subQuery) {
                        $subQuery->where('is_audit', false)
                            ->whereDoesntHave('auditVersion');
                    });
            })
            ->when($search, function ($query) use ($search) {
                $search = strtolower(trim($search));

                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(username) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(nama_produk) LIKE ?', ["%{$search}%"]);
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->orderByRaw('COALESCE((SELECT original.date FROM labelisasi_pvdcs AS original WHERE original.uuid = labelisasi_pvdcs.source_uuid LIMIT 1), labelisasi_pvdcs.date) DESC')
            ->orderByRaw('CAST(COALESCE((SELECT original.shift FROM labelisasi_pvdcs AS original WHERE original.uuid = labelisasi_pvdcs.source_uuid LIMIT 1), labelisasi_pvdcs.shift) AS UNSIGNED) DESC')
            ->orderByRaw('COALESCE((SELECT original.created_at FROM labelisasi_pvdcs AS original WHERE original.uuid = labelisasi_pvdcs.source_uuid LIMIT 1), labelisasi_pvdcs.created_at) DESC')
            ->paginate(10)
            ->appends($request->all());

        return view('form.labelisasi_pvdc.index_audit', compact(
            'data',
            'search',
            'date',
            'shift'
        ));
    }

    public function duplicateToAudit($uuid)
    {
        $labelisasi = Labelisasi_pvdc::where('uuid', $uuid)
            ->where('is_audit', false)
            ->firstOrFail();

        $audit = $labelisasi->auditVersion;

        if (!$audit) {
            $audit = $labelisasi->copyToAudit();
        }

        return redirect()->route(
            'labelisasi_pvdc.edit.form',
            $audit->uuid
        );
    }

    public function autoDuplicateToAudit($uuid)
    {
        $created = false;
 
        DB::transaction(function () use ($uuid, &$created) {
            $labelisasi = Labelisasi_pvdc::where('uuid', $uuid)
                ->where('plant', Auth::user()->plant)
                ->where('is_audit', false)
                ->lockForUpdate()
                ->firstOrFail();
 
            if (!$labelisasi->auditVersion) {
                $labelisasi->copyToAudit();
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
        return Labelisasi_pvdc::query()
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
                    $fresh = Labelisasi_pvdc::where('uuid', $row->uuid)->lockForUpdate()->first();
 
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

    //modal new function supaya ringan
    public function result($uuid)
    {
        $dep = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();

        return view('form.labelisasi_pvdc.result', compact('dep'));
    }

    public function create()
    {
        $userPlant = Auth::user()->plant;

        $produks   = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
        ->where('jenis_mesin', 'Stuffing')
        ->orderBy('nama_mesin')
        ->get(['uuid', 'nama_mesin']);
        
        $operators = Operator::where('plant', $userPlant)
        ->where('bagian', 'Operator')
        ->orderBy('nama_karyawan')
        ->get();

        session()->forget('pvdc_temp');

        return view('form.labelisasi_pvdc.create', compact('produks', 'mesins', 'operators'));
    }

    public function saveRowTemp(Request $request)
    {
        try {
            $request->validate([
                'mesin' => 'required|string',
                'kode_batch' => 'required|string',
                'file' => 'required|image|mimes:jpeg,png,jpg|max:5120',
                'keterangan' => 'nullable|string',
            ]);

            $file = $request->file('file');

            $path = 'uploads/pvdc_temp';
            $filename = time() . '_' . Str::random(8) . '.jpg';
            $relativePath = "{$path}/{$filename}";

            $this->compressAndStore($file, $path, $filename);

            $previewUrl = asset('storage/' . $relativePath);

            $tempData = session()->get('pvdc_temp', []);
            $tempData[] = [
                'mesin' => $request->mesin,
                'kode_batch' => $request->kode_batch,
                'file' => $relativePath,
                'keterangan' => $request->keterangan ?? null,
            ];

            session()->put('pvdc_temp', $tempData);

            return response()->json([
                'success' => true,
                'file' => $previewUrl,
                'message' => 'Data berhasil disimpan sementara dengan gambar terkompresi.'
            ]);
        } catch (\Exception $e) {
            \Log::error('saveRowTemp Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ]);
        }
    }

    public function storeFinal(Request $request)
    {
        $username = Auth::user()->username ?? 'User RTT';
        $userPlant = Auth::user()->plant;
        $uuid = Str::uuid()->toString();

        $request->validate([
            'date' => 'required|date',
            'shift' => 'required|string',
            'nama_produk' => 'required|string',
            'nama_operator' => 'required|string',
            'data_pvdc' => 'required|array|min:1',
            'data_pvdc.*.mesin' => 'required|string',
            'data_pvdc.*.kode_batch' => 'required|string',
            'data_pvdc.*.kode_produksi' => 'required|file|image|mimes:jpg,jpeg,png|max:5120',
        ]);

        $dataPvdc = [];
        foreach ($request->data_pvdc as $item) {
            $file = $item['kode_produksi'];
            $filename = time() . '_' . Str::random(8) . '.jpg';
            $path = 'uploads/pvdc';
            $relativePath = "{$path}/{$filename}";
            
            $this->compressAndStore($file, $path, $filename);

            $dataPvdc[] = [
                'mesin' => $item['mesin'],
                'kode_batch' => $item['kode_batch'],
                'file' => $relativePath,
                'keterangan' => $item['keterangan'] ?? null,
            ];
        }

        Labelisasi_pvdc::create([
            'uuid' => $uuid,
            'date' => $request->date,
            'shift' => $request->shift,
            'nama_produk' => $request->nama_produk,
            'nama_operator' => $request->nama_operator,
            'username' => $username,
            'plant' => $userPlant,
            'status_operator' => "1",
            'status_spv' => "0",
            'labelisasi' => json_encode($dataPvdc, JSON_UNESCAPED_UNICODE),
        ]);

        return response()->json([
            'success' => true,
            'redirect_url' => route('labelisasi_pvdc.index'),
            'message' => 'Data Labelisasi PVDC berhasil disimpan.'
        ]);
    }


    public function update($uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $produks   = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
        ->where('jenis_mesin', 'Stuffing')
        ->orderBy('nama_mesin')
        ->get(['uuid', 'nama_mesin']);
        $operators = Operator::where('plant', $userPlant)
        ->where('bagian', 'Operator')
        ->orderBy('nama_karyawan')
        ->get();

        $labelisasi_pvdcData = json_decode($labelisasi_pvdc->labelisasi, true) ?? [];

        // Normalize file path from legacy absolute URLs and add kode_produksi display
        foreach ($labelisasi_pvdcData as &$row) {
            $row['file'] = $this->normalizeFilePath($row['file'] ?? null);
            if (!empty($row['kode_batch'])) {
                $mincing = Mincing::where('uuid', $row['kode_batch'])->first();
                if ($mincing) {
                    $row['kode_produksi_display'] = $mincing->kode_produksi;
                }
            }
        }

        session()->put('pvdc_temp', $labelisasi_pvdcData);

        return view('form.labelisasi_pvdc.update', compact(
            'labelisasi_pvdc',
            'produks',
            'mesins',
            'operators',
            'labelisasi_pvdcData'
        ));
    }

    public function update_qc(Request $request, $uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User RTT';

        $request->validate([
            'date' => 'required|date',
            'shift' => 'required|string',
            'nama_produk' => 'required|string',
            'nama_operator' => 'required|string',
        ]);

        $updatedData = [];
        $tempData = session()->get('pvdc_temp', []);

        if ($request->has('data_pvdc')) {
            foreach ($request->data_pvdc as $row) {
                $mesin = $row['mesin'] ?? '-';
                $keterangan = $row['keterangan'] ?? null;
                $fileUrl = null;

                if (isset($row['kode_produksi']) && $row['kode_produksi'] instanceof \Illuminate\Http\UploadedFile) {
                    $file = $row['kode_produksi'];

                    $path = 'uploads/pvdc';
                    $filename = time() . '_' . Str::random(8) . '.jpg';
                    $this->compressAndStore($file, $path, $filename);

                    $fileUrl = "{$path}/{$filename}";
                } else {
                    $old = collect($tempData)->firstWhere('mesin', $mesin);
                    $fileUrl = $this->normalizeFilePath($old['file'] ?? null);
                }

                $updatedData[] = [
                    'mesin' => $mesin,
                    'kode_batch' => $row['kode_batch'] ?? '-',
                    'file' => $fileUrl,
                    'keterangan' => $keterangan,
                ];
            }
        }

        try {
            $labelisasi_pvdc->update([
                'date' => $request->date,
                'shift' => $request->shift,
                'nama_produk' => $request->nama_produk,
                'nama_operator' => $request->nama_operator,
                'username_updated' => $username_updated,
                'labelisasi' => json_encode($updatedData, JSON_UNESCAPED_UNICODE),
            ]);

            session()->forget('pvdc_temp');

            return response()->json([
                'success' => true,
                'redirect_url' => route('labelisasi_pvdc.index'),
                'message' => 'Data Labelisasi PVDC berhasil diperbarui.'
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Gagal memperbarui: ' . $e->getMessage()]);
        }
    }


    public function edit($uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;

        $produks   = Produk::where('plant', $userPlant)->get();
        $mesins = Mesin::where('plant', $userPlant)
        ->where('jenis_mesin', 'Stuffing')
        ->orderBy('nama_mesin')
        ->get(['uuid', 'nama_mesin']);
        $operators = Operator::where('plant', $userPlant)
        ->where('bagian', 'Operator')
        ->orderBy('nama_karyawan')
        ->get();

        $labelisasi_pvdcData = json_decode($labelisasi_pvdc->labelisasi, true) ?? [];
        foreach ($labelisasi_pvdcData as &$row) {
            $row['file'] = $this->normalizeFilePath($row['file'] ?? null);
            if (!empty($row['kode_batch'])) {
                $mincing = Mincing::where('uuid', $row['kode_batch'])->first();
                if ($mincing) {
                    $row['kode_produksi_display'] = $mincing->kode_produksi;
                }
            }
        }
        session()->put('pvdc_temp', $labelisasi_pvdcData);

        return view('form.labelisasi_pvdc.edit', compact(
            'labelisasi_pvdc',
            'produks',
            'mesins',
            'operators',
            'labelisasi_pvdcData'
        ));
    }

    public function edit_spv(Request $request, $uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User RTT';

        $request->validate([
            'date' => 'required|date',
            'shift' => 'required|string',
            'nama_produk' => 'required|string',
            'nama_operator' => 'required|string',
        ]);

        $updatedData = [];
        $tempData = session()->get('pvdc_temp', []);

        if ($request->has('data_pvdc')) {
            foreach ($request->data_pvdc as $row) {
                $mesin = $row['mesin'] ?? '-';
                $keterangan = $row['keterangan'] ?? null;
                $fileUrl = null;

                if (isset($row['kode_produksi']) && $row['kode_produksi'] instanceof \Illuminate\Http\UploadedFile) {
                    $file = $row['kode_produksi'];

                    $path = 'uploads/pvdc';
                    $filename = time() . '_' . Str::random(8) . '.jpg';
                    $this->compressAndStore($file, $path, $filename);

                    $fileUrl = "{$path}/{$filename}";
                } else {
                    $old = collect($tempData)->firstWhere('mesin', $mesin);
                    $fileUrl = $this->normalizeFilePath($old['file'] ?? null);
                }

                $updatedData[] = [
                    'mesin' => $mesin,
                    'kode_batch' => $row['kode_batch'] ?? '-',
                    'file' => $fileUrl,
                    'keterangan' => $keterangan,
                ];
            }
        }

        try {
            $labelisasi_pvdc->update([
                'date' => $request->date,
                'shift' => $request->shift,
                'nama_produk' => $request->nama_produk,
                'nama_operator' => $request->nama_operator,
                'username_updated' => $username_updated,
                'labelisasi' => json_encode($updatedData, JSON_UNESCAPED_UNICODE),
            ]);

            session()->forget('pvdc_temp');

            return response()->json([
                'success' => true,
                'redirect_url' => route('labelisasi_pvdc.index'),
                'message' => 'Data Labelisasi PVDC berhasil diperbarui.'
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Gagal memperbarui: ' . $e->getMessage()]);
        }
    }
    public function verification(Request $request)
    {
        $search     = $request->input('search');
        $date       = $request->input('date');
        $userPlant  = Auth::user()->plant;

        $data = Labelisasi_pvdc::query()
        ->where('plant', $userPlant)
        ->when($search, fn($q) => $q->where(function ($sub) use ($search) {
            $sub->where('username', 'like', "%{$search}%")
            ->orWhere('nama_produk', 'like', "%{$search}%");
        }))
        ->when($date, function ($query) use ($date) {
            $query->whereDate('date', $date);
        })
        ->orderBy('date', 'desc')
        ->paginate(10)
        ->appends($request->all());

        return view('form.labelisasi_pvdc.index', compact('data', 'search', 'date'));
    }

    public function updateVerification(Request $request, $uuid)
    {
        $request->validate([
            'status_spv' => 'required|in:1,2',
            'catatan_spv' => 'nullable|string|max:255',
        ]);

        $labelisasi_pvdc = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();

        $labelisasi_pvdc->update([
            'status_spv' => $request->status_spv,
            'catatan_spv' => $request->catatan_spv,
            'nama_spv' => Auth::user()->username,
            'tgl_update_spv' => now(),
        ]);

        return redirect()->route('labelisasi_pvdc.index', [
            'page' => $request->input('page', 1),
            'date' => $request->input('date'),
            'shift' => $request->input('shift'),
            'search' => $request->input('search'),
        ])->with('success', 'Status Verifikasi Labelisasi PVDC berhasil diperbarui.');
    }

    public function multiVerification(Request $request)
    {
        $request->validate([
            'startdate' => 'required|date',
            'enddate'   => 'required|date|after_or_equal:startdate',
        ]);

        $updated = Labelisasi_pvdc::where('is_audit', 0)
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

        return redirect()->route('labelisasi_pvdc.index')
            ->with('success', "Multi Verification Labelisasi PVDC berhasil. {$updated} data diperbarui.");
    }

    public function destroy($uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::where('uuid', $uuid)->firstOrFail();
        $labelisasi_pvdc->delete();

        return redirect()->route('labelisasi_pvdc.index')->with('success', 'Data Labelisasi PVDC berhasil dihapus.');
    }

    public function recyclebin()
    {
        $labelisasi_pvdc = Labelisasi_pvdc::onlyTrashed()
        ->orderBy('deleted_at', 'desc')
        ->paginate(10);

        return view('form.labelisasi_pvdc.recyclebin', compact('labelisasi_pvdc'));
    }

    public function restore($uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $labelisasi_pvdc->restore();

        return redirect()->route('labelisasi_pvdc.recyclebin')
        ->with('success', 'Data berhasil direstore.');
    }

    public function deletePermanent($uuid)
    {
        $labelisasi_pvdc = Labelisasi_pvdc::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $labelisasi_pvdc->forceDelete();

        return redirect()->route('labelisasi_pvdc.recyclebin')
        ->with('success', 'Data berhasil dihapus permanen.');
    }

    private function compressAndStore($file, $path, $filename)
    {
        $manager = new ImageManager(new Driver());
        $image = $manager->read($file)
        ->scale(width: 1280)
        ->toJpeg(quality: 90);

        Storage::disk('public')->put("{$path}/{$filename}", (string) $image);
    }

    public function exportPdf(Request $request)
    {
        $search    = $request->input('search');
        $date      = $request->input('date');
        $shift     = $request->input('shift');
        $userPlant = Auth::user()->plant;
        $isAudit = $request->input('is_audit', 0);

        $noDokumen = List_form::where('plant', $userPlant)
            ->where('laporan', 'Kontrol Labelisasi PVDC')
            ->value('no_dokumen');

        $produks = Labelisasi_pvdc::query()
            ->where('plant', $userPlant)
            ->where('is_audit', $isAudit)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nama_produk', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($shift, function ($query) use ($shift) {
                $query->where('shift', $shift);
            })
            ->orderBy('date', 'asc')
            ->get();

        if ($request->boolean('check')) {
            if ($produks->isEmpty()) {
                session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }
            return response()->json(['exists' => $produks->isNotEmpty()]);
        }

        if ($produks->isEmpty()) {
            return redirect()->back()
                ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
        }

        $usernames = $produks
            ->flatMap(fn($p) => [$p->username, $p->nama_spv])
            ->filter()
            ->unique()
            ->values();

        $userMap  = \App\Models\User::whereIn('username', $usernames)->pluck('name', 'username');
        $namaUser = fn($username) => $username ? ($userMap[$username] ?? $username) : '';

        $rows = [];

        foreach ($produks as $row) {
            $operator = $row->nama_operator ?: '-';
            $qc       = $namaUser($row->username) ?: '-';

            foreach ($row->labelisasi_detail ?? [] as $item) {
                $file     = $item['file'] ?? null;
                $filePath = $file ? storage_path('app/public/' . $file) : '';

                $rows[] = [
                    'mesin'      => $item['mesin'] ?? '-',
                    'kode'       => optional($item['mincing'] ?? null)->kode_produksi ?? '-',
                    'file'       => ($filePath && file_exists($filePath)) ? $filePath : '',
                    'operator'   => $operator,
                    'qc'         => $qc,
                    'keterangan' => $item['keterangan'] ?? '',
                ];
            }
        }

        $pages = empty($rows) ? [[]] : array_chunk($rows, 8);

        $first      = $produks->first();
        $tanggal    = $first && $first->date
            ? \Carbon\Carbon::parse($first->date)->format('d-m-Y')
            : '';
        $shiftText  = $first->shift ?? '';
        $namaProduk = $first->nama_produk ?? '';

        $pemeriksa    = $first ? $namaUser(trim((string) $first->username)) : '';
        $tglPemeriksa = ($first && $first->created_at)
            ? \Carbon\Carbon::parse($first->created_at)->format('d-m-Y')
            : '';

        $semuaDisetujui = $produks->count() > 0
            && $produks->every(fn($p) => (int) $p->status_spv === 1);

        $spv    = '';
        $tglSpv = '';

        if ($semuaDisetujui) {
            $spvRow = $produks->first(fn($p) => !empty($p->nama_spv));

            if ($spvRow) {
                $spv    = $namaUser(trim((string) $spvRow->nama_spv));
                $tglSpv = $spvRow->tgl_update_spv
                    ? \Carbon\Carbon::parse($spvRow->tgl_update_spv)->format('d-m-Y')
                    : '';
            }
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        $pdf = new \TCPDF('L', 'mm', [330, 210], true, 'UTF-8', false);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetTitle('Laporan Labelisasi PVDC');

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 5);

        $pdf->SetFont('helvetica', '', 6);
        $pdf->AddPage();

        $html = view('reports.labelisasi-pvdc', compact(
            'pages',
            'tanggal',
            'shiftText',
            'namaProduk',
            'noDokumen',
            'pemeriksa',
            'tglPemeriksa',
            'spv',
            'tglSpv',
            'semuaDisetujui'
        ))->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Output('Labelisasi_PVDC_' . date('Ymd_His') . '.pdf', 'I');

        exit();
    }

}