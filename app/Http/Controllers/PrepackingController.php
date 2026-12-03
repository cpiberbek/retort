<?php

namespace App\Http\Controllers;

use App\Models\Prepacking;
use App\Models\Produk;
use App\Models\Mincing;
use App\Models\List_form;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use TCPDF;

class PrepackingController extends Controller
{
    private const LAPORAN_PREPACKING = 'Pemeriksaan Pre Packing';

    private const KONDISI_KEYS = [
        'basah_air_ujung', 'basah_air_seal', 'kering_air_ujung', 'kering_air_seal',
        'basah_minyak_ujung', 'basah_minyak_seal', 'kering_minyak_ujung', 'kering_minyak_seal',
    ];

    public function index(Request $request)
    {
        if (Auth::user()->isAuditView()) {
            return redirect()->route('prepacking.audit');
        }

        $search = $request->input('search');
        $date = $request->input('date');
        $userPlant = Auth::user()->plant;

        $data = Prepacking::query()
            ->where('plant', $userPlant)
            ->where('is_audit', false)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhere('kode_produksi', 'like', "%{$search}%")
                        ->orWhereExists(function ($sub) use ($search) {
                            $sub->selectRaw(1)
                                ->from('mincings')
                                ->whereColumn('mincings.uuid', 'prepackings.kode_produksi')
                                ->where('mincings.kode_produksi', 'like', "%{$search}%");
                        });
                });
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->appends($request->all());

        $data->getCollection()->transform(function ($item) {
            $item->kode_produksi = Mincing::where('uuid', $item->kode_produksi)
                ->value('kode_produksi') ?? $item->kode_produksi;

            return $item;
        });

        return view('form.prepacking.index', compact('data', 'search', 'date'));
    }

    public function auditIndex(Request $request)
    {
        if (!Auth::user()->isAuditView()) {
            return redirect()->route('prepacking.index');
        }

        $search = $request->input('search');
        $date   = $request->input('date');

        $auditedSourceUuids = Prepacking::where('is_audit', true)
            ->whereNotNull('source_uuid')
            ->pluck('source_uuid')
            ->toArray();

        $data = Prepacking::query()
            ->where('plant', Auth::user()->plant)
            ->with(['auditVersion', 'mincing'])
            ->where(function ($q) use ($auditedSourceUuids) {
                $q->where('is_audit', true)
                    ->orWhere(function ($sub) use ($auditedSourceUuids) {
                        $sub->where('is_audit', false);
                        if (!empty($auditedSourceUuids)) {
                            $sub->whereNotIn('uuid', $auditedSourceUuids);
                        }
                    });
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%")
                        ->orWhere('kode_produksi', 'like', "%{$search}%")
                        ->orWhereExists(function ($sub) use ($search) {
                            $sub->selectRaw(1)
                                ->from('mincings')
                                ->whereColumn('mincings.uuid', 'prepackings.kode_produksi')
                                ->where('mincings.kode_produksi', 'like', "%{$search}%");
                        });
                });
            })
            ->when($date, fn ($q) => $q->whereDate('date', $date))
            ->orderByRaw('COALESCE((SELECT original.date FROM prepackings AS original WHERE original.uuid = prepackings.source_uuid LIMIT 1), prepackings.date) DESC')
            ->orderByRaw('COALESCE((SELECT original.created_at FROM prepackings AS original WHERE original.uuid = prepackings.source_uuid LIMIT 1), prepackings.created_at) DESC')
            ->paginate(10)
            ->appends($request->all());

        return view('form.prepacking.index_audit', compact('data', 'search', 'date'));
    }

    public function duplicateToAudit(string $uuid)
    {
        abort_if(Auth::user()->hasRole('auditor'), 403);

        $row = Prepacking::where('uuid', $uuid)
            ->where('plant', Auth::user()->plant)
            ->where('is_audit', false)
            ->firstOrFail();

        if ($existing = $row->auditVersion) {
            return redirect()->route('prepacking.edit.form', $existing->uuid);
        }

        $clone = $this->createCorrectedAudit($row);

        return redirect()->route('prepacking.edit.form', $clone->uuid)
            ->with('info', 'Salinan data audit berhasil dibuat. Silakan lakukan penyesuaian.');
    }

    private function createCorrectedAudit(Prepacking $row): Prepacking
    {
        return DB::transaction(function () use ($row) {
            $clone = $row->copyToAudit();
            $this->autoCorrectFromMaster($clone);
            return $clone;
        });
    }

    private function bulkBase(Request $request): array
    {
        abort_if(Auth::user()->hasRole('auditor'), 403);

        $request->validate([
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
        ]);

        $start = Carbon::parse($request->start_date)->toDateString();
        $end   = Carbon::parse($request->end_date)->toDateString();
        $plant = Auth::user()->plant;

        $master = List_form::where('plant', $plant)
            ->where('laporan', self::LAPORAN_PREPACKING)
            ->first();

        abort_if(empty($master?->standar_ref), 422, 'Master auto correct belum diterapkan untuk plant ini.');

        $base = Prepacking::where('plant', $plant)
            ->where('is_audit', false)
            ->whereDate('date', '>=', $start)
            ->whereDate('date', '<=', $end);

        return [$base];
    }

    public function auditBulkPreview(Request $request)
    {
        [$base] = $this->bulkBase($request);

        $total = (clone $base)->count();
        $sudah = (clone $base)->whereHas('auditVersion')->count();

        return response()->json([
            'total'       => $total,
            'sudah_ada'   => $sudah,
            'akan_dibuat' => $total - $sudah,
        ]);
    }

    public function auditBulkExecute(Request $request)
    {
        [$base] = $this->bulkBase($request);

        $total = (clone $base)->count();
        if ($total === 0) {
            return redirect()->route('prepacking.audit')->with('warning', 'Tidak ada entry di tanggal ini.');
        }

        $targets = (clone $base)->whereDoesntHave('auditVersion')->get();
        $skipped = $total - $targets->count();
        $created = 0;
        $failed  = 0;

        foreach ($targets as $row) {
            try {
                $this->createCorrectedAudit($row);
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                report($e);
            }
        }

        if ($created === 0 && $failed === 0) {
            return redirect()->route('prepacking.audit')
                ->with('info', "0 data baru. {$skipped} data dilewati karena sudah ada audit.");
        }

        $msg = "{$created} data diduplikasi dan disesuaikan sesuai master. {$skipped} dilewati karena sudah ada.";
        if ($failed) $msg .= " {$failed} gagal diproses (cek log).";

        return redirect()->route('prepacking.audit')->with($failed ? 'warning' : 'success', $msg);
    }

    /**
     * Kolom JSON bisa array, JSON string, atau JSON yang di-encode dua kali.
     */
    private function decodeJson($value): array
    {
        $guard = 0;
        while (is_string($value) && $guard++ < 3) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private function fmtNum(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    private function autoCorrectFromMaster(Prepacking $model): void
    {
        $master = List_form::where('plant', $model->plant)
            ->where('laporan', self::LAPORAN_PREPACKING)
            ->first();

        $std = $master?->standar_ref;
        if (is_string($std)) $std = json_decode($std, true);
        if (!is_array($std) || empty($std)) return;

        $range = function (string $key) use ($std) {
            $r = $std[$key] ?? null;
            if (!is_array($r)) return null;

            $min = $r['min'] ?? null;
            $max = $r['max'] ?? null;
            if ($min === null || $min === '' || $max === null || $max === '') return null;

            return [(float) $min, (float) $max];
        };

        $rand = fn (array $r) => $this->fmtNum(
            mt_rand((int) round($r[0] * 100), (int) round($r[1] * 100)) / 100
        );

        // suhu_produk dan berat_produk: key bernomor (suhu_1..n, pcs_1..n, toples_1..n)
        $jobs = [
            'suhu_produk'  => [['suhu_prepacking', '/^suhu_\d+$/']],
            'berat_produk' => [['pcs', '/^pcs_\d+$/'], ['toples', '/^toples_\d+$/']],
        ];

        foreach ($jobs as $col => $defs) {
            $original = $model->$col;
            $rows     = $this->decodeJson($original);
            if (empty($rows)) continue;

            $changed = false;

            foreach ($defs as [$ruleKey, $pattern]) {
                if (!($r = $range($ruleKey))) continue;

                foreach (array_keys($rows) as $k) {
                    if (preg_match($pattern, (string) $k)) {
                        $rows[$k] = $rand($r);
                        $changed  = true;
                    }
                }
            }

            if ($changed) {
                $model->$col = is_array($original) ? $rows : json_encode($rows);
            }
        }

        // kondisi_produk
        $original = $model->kondisi_produk;
        $kondisi  = $this->decodeJson($original);

        if (!empty($kondisi)) {
            $changed = false;

            foreach (self::KONDISI_KEYS as $key) {
                if ($r = $range($key)) {
                    $kondisi[$key] = $rand($r);
                    $changed = true;
                }
            }

            if ($changed) {
                // total (ASUMSI: ujung + seal, hanya jika key total memang ada)
                foreach (['basah_air', 'kering_air', 'basah_minyak', 'kering_minyak'] as $p) {
                    if (array_key_exists("{$p}_total", $kondisi)) {
                        $kondisi["{$p}_total"] = $this->fmtNum(
                            (float) ($kondisi["{$p}_ujung"] ?? 0) + (float) ($kondisi["{$p}_seal"] ?? 0)
                        );
                    }
                }

                $model->kondisi_produk = is_array($original) ? $kondisi : json_encode($kondisi);
            }
        }

        $catatan = $std['catatan'] ?? null;
        if (is_string($catatan) && trim($catatan) !== '') {
            $model->catatan = trim($catatan);
        }

        $model->save();
    }

    public function create()
    {
        $userPlant = Auth::user()->plant;
        $produks = Produk::where('plant', $userPlant)->get();

        return view('form.prepacking.create', compact('produks'));
    }

    public function store(Request $request)
    {
        $username   = Auth::user()->username ?? 'User RTM';
        $userPlant  = Auth::user()->plant;

        $request->validate([
            'date'          => 'required|date',
            'nama_produk'   => 'required',
            'kode_produksi' => 'required|string',
            'conveyor'      => 'nullable|string',
            'berat_produk'  => 'nullable|array',
            'suhu_produk'   => 'nullable|array',
            'kondisi_produk' => 'nullable|array',
            'catatan'       => 'nullable|string',
        ]);

        $data = $request->only([
            'date',
            'nama_produk',
            'kode_produksi',
            'catatan',
            'conveyor',
        ]);

        $data['username']            = $username;
        $data['plant']               = $userPlant;
        $data['status_spv']          = "0";
        $data['berat_produk']        = json_encode($request->input('berat_produk', []), JSON_UNESCAPED_UNICODE);
        $data['suhu_produk']         = json_encode($request->input('suhu_produk', []), JSON_UNESCAPED_UNICODE);
        $data['kondisi_produk']      = json_encode($request->input('kondisi_produk', []), JSON_UNESCAPED_UNICODE);

        Prepacking::create($data);

        return redirect()->route('prepacking.index')->with('success', 'Pemeriksaan Pre Packing berhasil disimpan');
    }

    public function update(string $uuid)
    {
        $prepacking = Prepacking::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;
        $produks = Produk::where('plant', $userPlant)->get();

        $beratData = !empty($prepacking->berat_produk)
            ? json_decode($prepacking->berat_produk, true)
            : [];
        $suhuData = !empty($prepacking->suhu_produk)
            ? json_decode($prepacking->suhu_produk, true)
            : [];
        $kondisiData = !empty($prepacking->kondisi_produk)
            ? json_decode($prepacking->kondisi_produk, true)
            : [];

        return view('form.prepacking.update', compact(
            'prepacking',
            'produks',
            'beratData',
            'suhuData',
            'kondisiData'
        ));
    }

    public function update_qc(Request $request, string $uuid)
    {
        $prepacking = Prepacking::where('uuid', $uuid)->firstOrFail();
        $username_updated = Auth::user()->username ?? 'User QC';

        $request->validate([
            'date'          => 'required|date',
            'nama_produk'   => 'required',
            'kode_produksi' => 'required|string',
            'conveyor'      => 'nullable|string',
            'berat_produk'  => 'nullable|array',
            'suhu_produk'   => 'nullable|array',
            'kondisi_produk' => 'nullable|array',
            'catatan'       => 'nullable|string',
        ]);

        $data = [
            'date'             => $request->date,
            'nama_produk'      => $request->nama_produk,
            'kode_produksi'    => $request->kode_produksi,
            'catatan'          => $request->catatan,
            'username_updated' => $username_updated,
            'conveyor'         => $request->conveyor,
            'berat_produk'     => json_encode($request->input('berat_produk', []), JSON_UNESCAPED_UNICODE),
            'suhu_produk'      => json_encode($request->input('suhu_produk', []), JSON_UNESCAPED_UNICODE),
            'kondisi_produk'   => json_encode($request->input('kondisi_produk', []), JSON_UNESCAPED_UNICODE),
        ];

        $prepacking->update($data);

        return redirect()->route('prepacking.index')->with('success', 'Data Pemeriksaan Prepacking berhasil diperbarui');
    }

    public function edit(string $uuid)
    {
        $prepacking = Prepacking::where('uuid', $uuid)->firstOrFail();
        $userPlant = Auth::user()->plant;
        $produks = Produk::where('plant', $userPlant)->get();

        $beratData = !empty($prepacking->berat_produk)
            ? json_decode($prepacking->berat_produk, true)
            : [];
        $suhuData = !empty($prepacking->suhu_produk)
            ? json_decode($prepacking->suhu_produk, true)
            : [];
        $kondisiData = !empty($prepacking->kondisi_produk)
            ? json_decode($prepacking->kondisi_produk, true)
            : [];

        return view('form.prepacking.edit', compact('prepacking', 'produks', 'beratData', 'suhuData', 'kondisiData'));
    }

    public function edit_spv(Request $request, string $uuid)
    {
        $prepacking = Prepacking::where('uuid', $uuid)->firstOrFail();

        $request->validate([
            'date'          => 'required|date',
            'nama_produk'   => 'required',
            'kode_produksi' => 'required|string',
            'conveyor'      => 'nullable|string',
            'berat_produk'  => 'nullable|array',
            'suhu_produk'   => 'nullable|array',
            'kondisi_produk' => 'nullable|array',
            'catatan'       => 'nullable|string',
        ]);

        $data = [
            'date'             => $request->date,
            'nama_produk'      => $request->nama_produk,
            'kode_produksi'    => $request->kode_produksi,
            'catatan'          => $request->catatan,
            'conveyor'         => $request->conveyor,
            'berat_produk'     => json_encode($request->input('berat_produk', []), JSON_UNESCAPED_UNICODE),
            'suhu_produk'      => json_encode($request->input('suhu_produk', []), JSON_UNESCAPED_UNICODE),
            'kondisi_produk'   => json_encode($request->input('kondisi_produk', []), JSON_UNESCAPED_UNICODE),
        ];

        $prepacking->update($data);

        return redirect()->route('prepacking.index')->with('success', 'Data Pemeriksaan Prepacking berhasil diperbarui');
    }

    public function verification(Request $request)
    {
        $search     = $request->input('search');
        $date       = $request->input('date');
        $userPlant  = Auth::user()->plant;

        $data = Prepacking::query()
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

        return view('form.prepacking.index', compact('data', 'search', 'date'));
    }

    public function updateVerification(Request $request, $uuid)
    {
        $request->validate([
            'status_spv'  => 'required|in:1,2',
            'catatan_spv' => 'nullable|string|max:255',
        ]);

        $prepacking = Prepacking::where('uuid', $uuid)->firstOrFail();

        $prepacking->update([
            'status_spv'      => $request->status_spv,
            'catatan_spv'     => $request->catatan_spv,
            'nama_spv'        => Auth::user()->username,
            'tgl_update_spv'  => now(),
        ]);

        return redirect()->route('prepacking.index', [
            'page'   => $request->input('page', 1),
            'search' => $request->input('search'),
            'date'   => $request->input('date'),
        ])->with('success', 'Status Verifikasi Pemeriksaan Pre Packing berhasil diperbarui.');
    }

    public function multiVerification(Request $request)
    {
        $request->validate([
            'startdate' => 'required|date',
            'enddate'   => 'required|date|after_or_equal:startdate',
        ]);

        $updated = Prepacking::where('is_audit', 0)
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

        return redirect()->route('prepacking.index')
            ->with('success', "Multi Verification Pemeriksaan Pre Packing berhasil. {$updated} data diperbarui.");
    }

    public function destroy($uuid)
    {
        $prepacking = Prepacking::where('uuid', $uuid)->firstOrFail();
        $prepacking->delete();
        return redirect()->route('prepacking.index')->with('success', 'Prepacking berhasil dihapus');
    }

    public function recyclebin()
    {
        $prepacking = Prepacking::onlyTrashed()
            ->orderBy('deleted_at', 'desc')
            ->paginate(10);

        return view('form.prepacking.recyclebin', compact('prepacking'));
    }
    public function restore($uuid)
    {
        $prepacking = Prepacking::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $prepacking->restore();

        return redirect()->route('prepacking.recyclebin')
            ->with('success', 'Data berhasil direstore.');
    }
    public function deletePermanent($uuid)
    {
        $prepacking = Prepacking::onlyTrashed()->where('uuid', $uuid)->firstOrFail();
        $prepacking->forceDelete();

        return redirect()->route('prepacking.recyclebin')
            ->with('success', 'Data berhasil dihapus permanen.');
    }

    public function exportPdf(Request $request)
    {
        $date      = $request->input('date');
        $search    = $request->input('search');
        $userPlant = Auth::user()->plant;
        $isAudit = $request->input('is_audit', 0);

        $prepackings = Prepacking::query()
            ->where('plant', $userPlant)
            ->where('is_audit', $isAudit)
            ->when($date, function ($query) use ($date) {
                $query->whereDate('date', $date);
            })
            ->when($search, function ($query) use ($search) {
                $uuidMincing = Mincing::where('kode_produksi', 'like', "%{$search}%")
                    ->pluck('uuid')
                    ->toArray();

                $query->where(function ($q) use ($search, $uuidMincing) {
                    $q->where('username', 'like', "%{$search}%")
                        ->orWhere('nama_produk', 'like', "%{$search}%");

                    if (!empty($uuidMincing)) {
                        $q->orWhereIn('kode_produksi', $uuidMincing);
                    } else {
                        $q->orWhere('kode_produksi', 'like', "%{$search}%");
                    }
                });
            })
            ->orderBy('date', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();

        if ($request->boolean('check')) {
        if ($prepackings->isEmpty()) {
                session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }
            return response()->json(['exists' => $prepackings->isNotEmpty()]);
        }

        if ($prepackings->isEmpty()) {
            return redirect()->back()
                ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
        }

        $noDokumen = List_form::where('plant', $userPlant)
            ->where('laporan', 'Pemeriksaan Pre Packing')
            ->value('no_dokumen');

        $dateFilter = $date
            ? \Carbon\Carbon::parse($date)->format('d-m-Y')
            : 'Semua Tanggal';

        $kodeMap = \App\Models\Mincing::whereIn(
            'uuid',
            $prepackings->pluck('kode_produksi')->filter()->unique()
        )->pluck('kode_produksi', 'uuid');

        $usernames = $prepackings
            ->flatMap(fn($p) => [$p->username, $p->nama_spv])
            ->filter()
            ->unique()
            ->values();

        $userMap  = \App\Models\User::whereIn('username', $usernames)->pluck('name', 'username');
        $namaUser = fn($username) => $username ? ($userMap[$username] ?? $username) : '';

        $toArray = function ($value) {
            if (is_array($value)) {
                return $value;
            }
            if (is_string($value) && $value !== '') {
                $decoded = json_decode($value, true);
                return is_array($decoded) ? $decoded : [];
            }
            return [];
        };

        $num = fn($v) => is_numeric($v) ? $v + 0 : 0;

        $rows = [];

        foreach ($prepackings as $i => $p) {
            $kondisi = $toArray($p->kondisi_produk);
            $berat   = $toArray($p->berat_produk);
            $suhuArr = $toArray($p->suhu_produk);

            $abU = $kondisi['basah_air_ujung'] ?? 0;
            $akU = $kondisi['kering_air_ujung'] ?? 0;
            $mbU = $kondisi['basah_minyak_ujung'] ?? 0;
            $mkU = $kondisi['kering_minyak_ujung'] ?? 0;

            $abS = $kondisi['basah_air_seal'] ?? 0;
            $akS = $kondisi['kering_air_seal'] ?? 0;
            $mbS = $kondisi['basah_minyak_seal'] ?? 0;
            $mkS = $kondisi['kering_minyak_seal'] ?? 0;

            $rows[] = [
                'no'       => $i + 1,
                'nama'     => $p->nama_produk ?: '-',
                'kode'     => $kodeMap[$p->kode_produksi] ?? '-',
                'conveyor' => $p->conveyor ?: '-',
                'paraf'    => $namaUser($p->username) ?: '-',
                'lines'    => [
                    [
                        'suhu'   => $suhuArr['suhu_1'] ?? $suhuArr[0] ?? '-',
                        'bagian' => 'Ujung',
                        'ab'     => $abU,
                        'ak'     => $akU,
                        'mb'     => $mbU,
                        'mk'     => $mkU,
                        'pcs'    => $berat['pcs_1'] ?? 0,
                        'toples' => $berat['toples_1'] ?? 0,
                    ],
                    [
                        'suhu'   => $suhuArr['suhu_2'] ?? $suhuArr[1] ?? '-',
                        'bagian' => 'Seal',
                        'ab'     => $abS,
                        'ak'     => $akS,
                        'mb'     => $mbS,
                        'mk'     => $mkS,
                        'pcs'    => $berat['pcs_2'] ?? 0,
                        'toples' => $berat['toples_2'] ?? 0,
                    ],
                    [
                        'suhu'   => $suhuArr['suhu_3'] ?? $suhuArr[2] ?? '-',
                        'bagian' => 'Total',
                        'ab'     => round($num($abU) + $num($abS), 2),
                        'ak'     => round(abs(100 - ($num($akU) + $num($akS))), 2),
                        'mb'     => round($num($mbU) + $num($mbS), 2),
                        'mk'     => round(abs(100 - ($num($mkU) + $num($mkS))), 2),
                        'pcs'    => $berat['pcs_3'] ?? 0,
                        'toples' => $berat['toples_3'] ?? 0,
                    ],
                ],
            ];
        }

        $pages = empty($rows) ? [[]] : array_chunk($rows, 6);

        $catatan = $prepackings
            ->filter(fn($p) => !empty(trim((string) $p->catatan)))
            ->map(fn($p) => ($kodeMap[$p->kode_produksi] ?? '-') . ': ' . trim($p->catatan))
            ->implode(', ');

        $first        = $prepackings->first();
        $pemeriksa    = $first ? $namaUser(trim((string) $first->username)) : '';
        $tglPemeriksa = ($first && $first->created_at)
            ? \Carbon\Carbon::parse($first->created_at)->format('d-m-Y')
            : '';

        $semuaDisetujui = $prepackings->isNotEmpty()
            && $prepackings->every(fn($p) => !empty($p->nama_spv));

        $spv    = '';
        $tglSpv = '';

        if ($semuaDisetujui) {
            $spv    = $namaUser(trim((string) $first->nama_spv));
            $tglSpv = $first->tgl_update_spv
                ? \Carbon\Carbon::parse($first->tgl_update_spv)->format('d-m-Y')
                : '';
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        $pdf = new \TCPDF('L', PDF_UNIT, 'F4', true, 'UTF-8', false);

        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetTitle('Pemeriksaan Pre Packing');

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);

        $pdf->SetMargins(5, 5, 5);
        $pdf->SetAutoPageBreak(true, 5);

        $pdf->SetFont('helvetica', '', 6);
        $pdf->AddPage();

        $html = view('reports.pengecekan-pre-packing', compact(
            'pages',
            'dateFilter',
            'noDokumen',
            'catatan',
            'pemeriksa',
            'tglPemeriksa',
            'spv',
            'tglSpv',
            'semuaDisetujui'
        ))->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Output('Pemeriksaan_Pre_Packing_' . date('Ymd_His') . '.pdf', 'I');

        exit();
    }

    public function exportExcel(Request $request)
    {
        try {
            $date = $request->input('date');
            $userPlant = Auth::user()->plant;
            $search = $request->input('search');
            $isAudit = $request->input('is_audit', 0);

            $prepackings = Prepacking::query()
                ->where('plant', $userPlant)
                ->where('is_audit', $isAudit)
                ->when($date, function ($query) use ($date) {
                    $query->whereDate('date', $date);
                })
                ->when($search, function ($query) use ($search) {
                    $uuidMincing = Mincing::where('kode_produksi', 'like', "%{$search}%")
                        ->pluck('uuid')
                        ->toArray();

                    $query->where(function ($q) use ($search, $uuidMincing) {
                        $q->where('username', 'like', "%{$search}%")
                            ->orWhere('nama_produk', 'like', "%{$search}%");

                        if (!empty($uuidMincing)) {
                            $q->orWhereIn('kode_produksi', $uuidMincing);
                        }
                    });
                })
                ->orderBy('date', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();

            if ($request->boolean('check')) {
                if ($prepackings->isEmpty()) {
                    session()->flash('error', 'Data tidak ditemukan untuk filter yang dipilih.');
                }
                return response()->json(['exists' => $prepackings->isNotEmpty()]);
            }

            if ($prepackings->isEmpty()) {
                return redirect()->back()
                    ->with('error', 'Data tidak ditemukan untuk filter yang dipilih.');
            }

            $templatePath = app_path('templates/pre_packing.xlsx');

            $spreadsheet = IOFactory::load($templatePath);
            $sheet = $spreadsheet->getActiveSheet();

            $sheet->getStyle($sheet->calculateWorksheetDimension())
                ->getFont()
                ->setName('Times New Roman');

            $prepackings = Prepacking::query()
                ->where('plant', $userPlant)
                ->when($date, function ($query) use ($date) {
                    $query->whereDate('date', $date);
                })
                ->when($search, function ($query) use ($search) {

                    $uuidMincing = Mincing::where('kode_produksi', 'like', "%{$search}%")
                        ->pluck('uuid')
                        ->toArray();

                    $query->where(function ($q) use ($search, $uuidMincing) {

                        $q->where('username', 'like', "%{$search}%")
                            ->orWhere('nama_produk', 'like', "%{$search}%");

                        if (!empty($uuidMincing)) {
                            $q->orWhereIn('kode_produksi', $uuidMincing);
                        }
                    });
                })
                ->orderBy('date', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();

            if ($prepackings->isEmpty()) {
                return back()->with('error', 'Data tidak ditemukan');
            }

            $noDokumen = List_form::where('plant', $userPlant)
                ->where('laporan', 'Pemeriksaan Pre Packing')
                ->value('no_dokumen');

            $row = 10;
            $no = 1;

            foreach ($prepackings as $prepacking) {

                $startRow = $row;
                $endRow = $row + 2;

                $kodeProduksi = Mincing::where('uuid', $prepacking->kode_produksi)
                    ->value('kode_produksi') ?? '-';

                $suhu = is_array($prepacking->suhu_produk)
                    ? $prepacking->suhu_produk
                    : json_decode($prepacking->suhu_produk, true);

                $suhu = is_array($suhu) ? $suhu : [];

                $suhuText = implode(' | ', $suhu);

                $kondisi = is_array($prepacking->kondisi_produk)
                    ? $prepacking->kondisi_produk
                    : json_decode($prepacking->kondisi_produk, true);

                $kondisi = is_array($kondisi) ? $kondisi : [];

                $berat = is_array($prepacking->berat_produk)
                    ? $prepacking->berat_produk
                    : json_decode($prepacking->berat_produk, true);

                $berat = is_array($berat) ? $berat : [];

                $pcs = implode(' | ', [
                    $berat['pcs_1'] ?? 0,
                    $berat['pcs_2'] ?? 0,
                    $berat['pcs_3'] ?? 0
                ]);

                $toples = implode(' | ', [
                    $berat['toples_1'] ?? 0,
                    $berat['toples_2'] ?? 0,
                    $berat['toples_3'] ?? 0
                ]);

                $data = [
                    'airBasahUjung' => $kondisi['basah_air_ujung'] ?? 0,
                    'airKeringUjung' => $kondisi['kering_air_ujung'] ?? 0,
                    'minyakBasahUjung' => $kondisi['basah_minyak_ujung'] ?? 0,
                    'minyakKeringUjung' => $kondisi['kering_minyak_ujung'] ?? 0,

                    'airBasahSeal' => $kondisi['basah_air_seal'] ?? 0,
                    'airKeringSeal' => $kondisi['kering_air_seal'] ?? 0,
                    'minyakBasahSeal' => $kondisi['basah_minyak_seal'] ?? 0,
                    'minyakKeringSeal' => $kondisi['kering_minyak_seal'] ?? 0,
                ];

                $sheet->mergeCells("A{$startRow}:A{$endRow}");
                $sheet->mergeCells("B{$startRow}:B{$endRow}");
                $sheet->mergeCells("C{$startRow}:C{$endRow}");
                $sheet->mergeCells("D{$startRow}:D{$endRow}");
                $sheet->mergeCells("E{$startRow}:E{$endRow}");
                $sheet->mergeCells("M{$startRow}:M{$endRow}");

                $sheet->setCellValue("A{$startRow}", $no++);
                $sheet->setCellValue("B{$startRow}", $prepacking->nama_produk ?? '-');
                $sheet->setCellValue("C{$startRow}", $kodeProduksi);
                $sheet->setCellValue("D{$startRow}", $prepacking->conveyor ?? '-');
                $sheet->setCellValue("E{$startRow}", $suhuText);
                $sheet->setCellValue("M{$startRow}", $prepacking->username ?? '-');

                $sheet->setCellValue("F{$startRow}", 'Ujung');
                $sheet->setCellValue("G{$startRow}", $data['airBasahUjung']);
                $sheet->setCellValue("H{$startRow}", $data['airKeringUjung']);
                $sheet->setCellValue("I{$startRow}", $data['minyakBasahUjung']);
                $sheet->setCellValue("J{$startRow}", $data['minyakKeringUjung']);
                $sheet->setCellValue("K{$startRow}", $pcs);
                $sheet->setCellValue("L{$startRow}", $toples);

                $sheet->setCellValue("F" . ($startRow + 1), 'Seal');
                $sheet->setCellValue("G" . ($startRow + 1), $data['airBasahSeal']);
                $sheet->setCellValue("H" . ($startRow + 1), $data['airKeringSeal']);
                $sheet->setCellValue("I" . ($startRow + 1), $data['minyakBasahSeal']);
                $sheet->setCellValue("J" . ($startRow + 1), $data['minyakKeringSeal']);

                $sheet->setCellValue("F" . ($startRow + 2), 'Total');
                $sheet->setCellValue("G" . ($startRow + 2), $data['airBasahUjung'] + $data['airBasahSeal']);
                $sheet->setCellValue("H" . ($startRow + 2), $data['airKeringUjung'] + $data['airKeringSeal']);
                $sheet->setCellValue("I" . ($startRow + 2), $data['minyakBasahUjung'] + $data['minyakBasahSeal']);
                $sheet->setCellValue("J" . ($startRow + 2), $data['minyakKeringUjung'] + $data['minyakKeringSeal']);

                $sheet->getStyle("A{$startRow}:M{$endRow}")
                    ->getAlignment()
                    ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
                    ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                    ->setWrapText(true);

                $sheet->getStyle("A{$startRow}:M{$endRow}")
                    ->getBorders()
                    ->getAllBorders()
                    ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

                $row += 3;
            }

            $lastRow = $row - 1;

            $footerStart = max(37, $lastRow + 1);

            $sheet->setCellValue("M{$footerStart}", $noDokumen);

            $sheet->getStyle("M{$footerStart}")
                ->getFont()
                ->setItalic(true);

            $sheet->getStyle("M{$footerStart}")
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);


            $catatanRow = $footerStart + 5;

            $catatan = $prepackings->pluck('catatan')->filter()->first();

            $sheet->mergeCells("A{$catatanRow}:E" . ($catatanRow + 2));
            $sheet->setCellValue("A{$catatanRow}", "CATATAN :\n" . ($catatan ?? '-'));

            $sheet->getStyle("A{$catatanRow}:E" . ($catatanRow + 2))
                ->getAlignment()
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP)
                ->setWrapText(true);


            $allApproved = $prepackings->every(fn($item) => !empty($item->nama_spv));

            $namaSpv = $allApproved && $prepackings->isNotEmpty()
                ? $prepackings->first()->nama_spv
                : 'Belum Semua Entry Disetujui Oleh SPV';


            $ttdRow = $footerStart + 8;

            $sheet->mergeCells("M{$ttdRow}:M" . ($ttdRow + 3));

            $sheet->setCellValue(
                "M{$ttdRow}",
                "Disetujui Oleh,\n\n\n(" . $namaSpv . ")\nQC SPV"
            );

            $sheet->getStyle("M{$ttdRow}:M" . ($ttdRow + 3))
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
                ->setWrapText(true);


            $sheet->getPageSetup()
                ->setFitToWidth(1)
                ->setFitToHeight(0);

            $sheet->getPageMargins()
                ->setTop(0.3)
                ->setBottom(0.3)
                ->setLeft(0.3)
                ->setRight(0.3);

            $filename = 'Pemeriksaan_Pre_Packing_' . ($date ? date('d-m-Y', strtotime($date)) : date('d-m-Y')) . '.xlsx';

            return response()->streamDownload(function () use ($spreadsheet) {

                if (ob_get_length()) {
                    ob_end_clean();
                }

                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            }, $filename);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function getBatch($nama_produk)
    {
        $data = DB::table('mincings')
            ->where('nama_produk', $nama_produk)
            ->select('uuid', 'kode_produksi')
            ->get();

        return response()->json($data);
    }
}
