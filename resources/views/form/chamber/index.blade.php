@extends('layouts.app')

@section('content')
    <div class="container-fluid py-0">

        {{-- Alert --}}
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle me-2"></i> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle me-2"></i> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="card shadow-sm">
            <div class="card-body">

                {{-- HEADER: Style Washing (Ada Export PDF) --}}
                <div class="d-sm-flex justify-content-between align-items-center mb-4">
                    <h2 class="h4"> Verifikasi Timer Chamber</h2>
                    <div class="btn-group">
                        @can('can access add button')
                            <a href="{{ route('chamber.create') }}" class="btn btn-success">
                                <i class="bi bi-plus-circle"></i> Tambah
                            </a>
                        @endcan
                        @can('can access export')
                            {{-- Tombol Export PDF --}}
                            <button type="button" class="btn btn-danger" id="exportPdfBtn">
                                <i class="bi bi-file-earmark-pdf"></i> Export PDF
                            </button>
                        @endcan
                        @can('can access verification button')
                            <button type="button" class="btn btn-primary" id="multiVerificationBtn">
                                <i class="bi bi-check2-all"></i> Multi Verification
                            </button>
                        @endcan
                        @can('can access recycle')
                            <a href="{{ route('chamber.recyclebin') }}" class="btn btn-secondary">
                                <i class="bi bi-trash"></i> Recycle Bin
                            </a>
                        @endcan
                    </div>
                </div>

                <div class="modal fade" id="multiVerificationModal" tabindex="-1" aria-labelledby="multiVerificationLabel" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form action="{{ route('chamber.multiVerification') }}" method="POST">
                                @csrf
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="multiVerificationLabel">
                                        <i class="bi bi-check2-all"></i> Multi Verification
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label for="startdate" class="form-label">Start Date</label>
                                        <input type="date" class="form-control" name="startdate" id="startdate" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="enddate" class="form-label">End Date</label>
                                        <input type="date" class="form-control" name="enddate" id="enddate" required>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check2-all"></i> Verifikasi
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <script>
                    document.getElementById('multiVerificationBtn').addEventListener('click', function () {
                        const modal = new bootstrap.Modal(document.getElementById('multiVerificationModal'));
                        modal.show();
                    });
                </script>

                <div class="card shadow-sm mb-3 w-100">
                    <div class="card-body d-flex flex-wrap justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <h6 class="mb-0">
                                <span class="text-primary" style="font-weight: 600;"><i class="bi bi-clipboard-check" style="font-size: 1.75rem; margin-right: 0.75rem;"></i> Mode Operasional</span>
                            </h6>
                        </div>

                        <form action="{{ route('toggle.mode.audit') }}" method="POST"
                            onsubmit="return confirm('Masuk ke Mode Audit?')">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-shield-check"></i> Mode Audit
                            </button>
                        </form>
                    </div>
                </div>


                {{-- FILTER: Style Washing (Compact & Ada Shift) --}}
                <form id="filterForm" method="GET" action="{{ route('chamber.index') }}"
                    class="d-flex flex-wrap align-items-center gap-2 mb-3 p-3 border rounded bg-white shadow-sm">
                    <div class="row w-100">
                        <div class="col-md-2">
                            <div class="mb-1">Pilih Bulan</div>
                            <div class="input-group mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-white border-end-0">
                                        <i class="bi bi-calendar3 text-muted"></i>
                                    </span>
                                </div>
                                <input type="month" name="month" id="filter_month" class="form-control border-start-0"
                                    value="{{ request('month') }}">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="mb-1">Pilih Tanggal</div>
                            <div class="input-group mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-white border-end-0">
                                        <i class="bi bi-calendar-date text-muted"></i>
                                    </span>
                                </div>
                                <input type="date" name="date" id="filter_date" class="form-control border-start-0"
                                    value="{{ request('date') }}" placeholder="Tanggal">
                            </div>
                        </div>
                        <div class="col-md-2">
                            {{-- Filter Shift --}}
                            <div class="mb-1">Pilih Shift</div>
                            <div class="input-group mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-white border-end-0">
                                        <i class="bi bi-hourglass-split text-muted"></i>
                                    </span>
                                </div>
                                <select name="shift" id="filter_shift" class="form-select border-start-0 form-control">
                                    <option value="">Semua Shift</option>
                                    <option value="1" {{ request('shift') == '1' ? 'selected' : '' }}>Shift 1</option>
                                    <option value="2" {{ request('shift') == '2' ? 'selected' : '' }}>Shift 2</option>
                                    <option value="3" {{ request('shift') == '3' ? 'selected' : '' }}>Shift 3</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="mb-1">Cari Data</div>
                            <div class="input-group mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-white border-end-0">
                                        <i class="bi bi-search text-muted"></i>
                                    </span>
                                </div>
                                <input type="text" name="search" id="search" class="form-control border-start-0"
                                    value="{{ request('search') }}" placeholder="Cari Operator / No Chamber...">
                            </div>
                        </div>
                        <div class="col-md-2 align-self-end">
                            <!-- <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Filter</button> -->
                            <a href="{{ route('chamber.index') }}" class="btn btn-primary mb-2"><i
                                    class="bi bi-arrow-counterclockwise"></i> Reset</a>
                        </div>
                    </div>

                </form>

                {{-- warning modal --}}
                <div class="modal fade" id="warningModal" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">(!) Filter Belum Lengkap Untuk Export Data</h5>
                            </div>
                            <div class="modal-body">
                                Silakan pilih <b>Bulan</b> yang spesifik di bagian filter terlebih dahulu sebelum melakukan
                                export.
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-primary" data-dismiss="modal">
                                    OK
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal fade" id="exportTypeModal" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered modal-sm">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Export Jenis Data</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                            <div class="modal-body">
                                <div class="d-flex" style="gap: 0.5rem;">
                                    <button type="button" class="btn"
                                        style="flex: 1 1 0; font-weight: 600; background: #fff; color: #6f42c1; border: 2px solid #6f42c1; border-radius: 8px;"
                                        data-audit="0">
                                        <i class="bi bi-clipboard-check"></i> Operasional
                                    </button>
                                    <button type="button" class="btn"
                                        style="flex: 1 1 0; font-weight: 600; background: #6f42c1; color: #fff; border: 2px solid #6f42c1; border-radius: 8px;"
                                        data-audit="1">
                                        <i class="bi bi-shield-check"></i> Audit
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- SCRIPT: Handle Auto Submit & Export PDF (Sama dengan Washing) --}}
                <script>
                    document.addEventListener('DOMContentLoaded', () => {
                        const search = document.getElementById('search');
                        const month = document.getElementById('filter_month');
                        const date = document.getElementById('filter_date');
                        const shift = document.getElementById('filter_shift');
                        const form = document.getElementById('filterForm');
                        const exportPdfBtn = document.getElementById('exportPdfBtn');

                        let timer;

                        search.addEventListener('input', () => {
                            clearTimeout(timer);
                            timer = setTimeout(() => form.submit(), 500);
                        });

                        if (month) {
                            month.addEventListener('change', () => {
                                if (month.value) {
                                    date.value = '';
                                }
                                form.submit();
                            });
                        }

                        if (date) {
                            date.addEventListener('change', () => {
                                if (date.value) {
                                    month.value = '';
                                }
                                form.submit();
                            });
                        }

                        if (shift) {
                            shift.addEventListener('change', () => form.submit());
                        }

                        let pendingExport = null;

                        const exportTypeModal = new bootstrap.Modal(document.getElementById('exportTypeModal'));

                        function handleExport(route, target = '_blank') {
                            if (!month.value) {
                                new bootstrap.Modal(document.getElementById('warningModal')).show();
                                return;
                            }

                            pendingExport = { route, target };
                            exportTypeModal.show();
                        }

                        document.querySelectorAll('#exportTypeModal [data-audit]').forEach(btn => {
                            btn.addEventListener('click', async () => {
                                if (!pendingExport) return;

                                const { route, target } = pendingExport;
                                pendingExport = null;

                                const params = new URLSearchParams(new FormData(form));
                                params.set('is_audit', btn.dataset.audit);

                                exportTypeModal.hide();

                                const win = target === '_blank' ? window.open('', '_blank') : null;

                                try {
                                    const checkParams = new URLSearchParams(params);
                                    checkParams.set('check', '1');

                                    const res = await fetch(route + '?' + checkParams.toString(), {
                                        headers: { 'Accept': 'application/json' }
                                    });
                                    const json = await res.json();

                                    if (!json.exists) {
                                        if (win) win.close();
                                        window.location.reload(); 
                                        return;
                                    }
                                } catch (e) {
                                    if (win) win.close();
                                    window.location.reload();
                                    return;
                                }

                                const url = route + '?' + params.toString();

                                if (win) {
                                    win.location.href = url;    
                                } else {
                                    window.location.href = url;
                                }
                            });
                        });

                        if (exportPdfBtn) {
                            exportPdfBtn.addEventListener('click', () => {
                                handleExport("{{ route('chamber.exportPdf') }}", '_blank');
                            });
                        }
                    });
                </script>

                {{-- TABEL DATA --}}
                <div class="table-responsive">
                    <table class="table">
                        <thead class="table-secondary text-center">
                            <tr>
                                <th>NO.</th>
                                <th>Date | Shift</th>
                                <th>Pemeriksaan</th>
                                <th>QC (User)</th>
                                <th>Operator</th>
                                <th>Status SPV</th>
                                @can('can access update button')
                                <th>Aksi</th>
                                @endcan {{-- Ubah Header jadi Action agar konsisten --}}
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $no = ($data->currentPage() - 1) * $data->perPage() + 1;
                            @endphp
                            @forelse ($data as $dep)
                                <tr>
                                    <td class="text-center align-middle">{{ $no++ }}</td>
                                    <td class="text-center align-middle">
                                        {{ \Carbon\Carbon::parse($dep->date)->format('d-m-Y') }} | Shift:
                                        {{ $dep->shift }}</td>
                                    {{-- KOLOM PEMERIKSAAN (MODAL RESULT - Style Primary Standard) --}}
                                    <td class="text-center align-middle">
                                        @php
                                            $chambers = json_decode($dep->verifikasi, true);
                                            $rentang_menit = [5, 10, 20, 30, 60];
                                        @endphp

                                        @if (!empty($chambers))
                                            <a href="javascript:void(0);" data-bs-toggle="modal"
                                                data-bs-target="#chamberModal{{ $dep->uuid }}"
                                                class="text-primary fw-bold text-decoration-none"
                                                style="cursor: pointer;">Result</a>

                                            <div class="modal fade" id="chamberModal{{ $dep->uuid }}" tabindex="-1"
                                                aria-labelledby="chamberModalLabel{{ $dep->uuid }}"
                                                aria-hidden="true">
                                                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                                                    {{-- Pakai scrollable & XL --}}
                                                    <div class="modal-content">
                                                        {{-- Header Primary seperti Washing --}}
                                                        <div class="modal-header bg-primary text-white">
                                                            <h5 class="modal-title"
                                                                id="chamberModalLabel{{ $dep->uuid }}">
                                                                <i class="bi bi-list-task me-2"></i> Detail Verifikasi
                                                                Timer Chamber
                                                            </h5>
                                                            <button type="button" class="btn-close btn-close-white"
                                                                data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>

                                                        <div class="modal-body text-start">
                                                            <div class="table-responsive">
                                                                <table
                                                                    class="table table-bordered table-striped table-sm text-center align-middle mb-3"
                                                                    style="font-size: 0.8rem;">
                                                                    <thead class="table-light">
                                                                        <tr class="table-secondary">
                                                                            <th rowspan="2" colspan="2"
                                                                                class="align-middle">RENTANG UKUR</th>
                                                                            @foreach ($chambers as $index => $row)
                                                                                <th colspan="6" class="fw-bold">No.
                                                                                    Chamber {{ $index + 1 }}</th>
                                                                            @endforeach
                                                                        </tr>
                                                                        <tr>
                                                                            @foreach ($chambers as $index => $row)
                                                                                <th colspan="2">PLC</th>
                                                                                <th colspan="2">STOPWATCH</th>
                                                                                <th colspan="2">KOREKSI</th>
                                                                            @endforeach
                                                                        </tr>
                                                                        <tr>
                                                                            <th>MNT</th>
                                                                            <th>DTK</th>
                                                                            @foreach ($chambers as $index => $row)
                                                                                <th>MNT</th>
                                                                                <th>DTK</th>
                                                                                <th>MNT</th>
                                                                                <th>DTK</th>
                                                                                <th colspan="2">Factor</th>
                                                                            @endforeach
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        @foreach ($rentang_menit as $rentang)
                                                                            <tr>
                                                                                <td class="fw-bold">{{ $rentang }}
                                                                                </td>
                                                                                <td>00</td>
                                                                                @foreach ($chambers as $index => $row)
                                                                                    <td>{{ $row['plc_menit_' . $rentang] ?? '-' }}
                                                                                    </td>
                                                                                    <td>{{ $row['plc_detik_' . $rentang] ?? '-' }}
                                                                                    </td>
                                                                                    <td>{{ $row['stopwatch_menit_' . $rentang] ?? '-' }}
                                                                                    </td>
                                                                                    <td>{{ $row['stopwatch_detik_' . $rentang] ?? '-' }}
                                                                                    </td>
                                                                                    <td colspan="2"
                                                                                        class="fw-bold text-danger">
                                                                                        {{ $row['faktor_koreksi_' . $rentang] ?? '-' }}
                                                                                    </td>
                                                                                @endforeach
                                                                            </tr>
                                                                        @endforeach
                                                                    </tbody>
                                                                </table>
                                                            </div>

                                                            @if ($dep->catatan)
                                                                <h6 class="text-primary fw-bold mt-2"><i
                                                                        class="bi bi-journal-text me-1"></i> Catatan</h6>
                                                                <p>{{ $dep->catatan }}</p>
                                                            @endif
                                                        </div>

                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary btn-sm"
                                                                data-bs-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>

                                    <td class="text-center">
                                        {{ \Illuminate\Support\Facades\DB::table('users')->where('username', $dep->username)->value('name') }}
                                    </td>
                                    <td class="text-center align-middle">{{ $dep->nama_operator }}</td>

                                    {{-- STATUS SPV (Sama dengan Washing) --}}
                                    <td class="text-center align-middle">
                                        @if ($dep->status_spv == 0)
                                            <span class="fw-bold text-secondary">Created</span>
                                        @elseif ($dep->status_spv == 1)
                                            <span class="fw-bold text-success">Verified</span>
                                        @elseif ($dep->status_spv == 2)
                                            <a href="javascript:void(0);" data-bs-toggle="modal"
                                                data-bs-target="#revisionModal{{ $dep->uuid }}"
                                                class="text-danger fw-bold text-decoration-none"
                                                style="cursor: pointer;">Revision</a>

                                            {{-- Modal Revisi (Style Danger Standard) --}}
                                            <div class="modal fade" id="revisionModal{{ $dep->uuid }}" tabindex="-1"
                                                aria-hidden="true">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <div class="modal-content">
                                                        <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title">Detail Revisi</h5>
                                                            <button type="button" class="btn-close btn-close-white"
                                                                data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body text-start">
                                                            <ul class="list-unstyled mb-0">
                                                                <li><strong>Status:</strong> Revision</li>
                                                                <li><strong>Catatan:</strong>
                                                                    {{ $dep->catatan_spv ?? '-' }}</li>
                                                            </ul>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary btn-sm"
                                                                data-bs-dismiss="modal">Tutup</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </td>

                                    {{-- ACTION & MODAL VERIFIKASI (Sama Persis dengan Washing - Gradient Style) --}}
                                    <td class="text-center align-middle">
                                        @can('can access verification button')
                                            <button type="button" class="btn btn-primary btn-sm fw-bold shadow-sm mb-1"
                                                data-bs-toggle="modal" data-bs-target="#verifyModal{{ $dep->uuid }}">
                                                <i class="bi bi-shield-check me-1"></i> Verifikasi
                                            </button>
                                        @endcan

                                        @can('can access edit button')
                                            <a href="{{ route('chamber.edit.form', $dep->uuid) }}"
                                                class="btn btn-warning btn-sm me-1 mb-1">
                                                <i class="bi bi-pencil-square"></i> Edit
                                            </a>
                                        @endcan
                                        @can('can access update button')
                                            <a href="{{ route('chamber.update.form', $dep->uuid) }}"
                                                class="btn btn-info btn-sm me-1 mb-1">
                                                <i class="bi bi-pencil"></i> Update
                                            </a>
                                        @endcan

                                        @can('can access delete button')
                                            <form action="{{ route('chamber.destroy', $dep->uuid) }}" method="POST"
                                                class="d-inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-sm mb-1"
                                                    onclick="return confirm('Yakin ingin menghapus?')">
                                                    <i class="bi bi-trash"></i> Hapus
                                                </button>
                                            </form>
                                        @endcan

                                        {{-- MODAL VERIFIKASI (Style Server: Gradient Merah-Gelap) --}}
                                        {{-- Copy-paste dari Washing, disesuaikan ID dan Routenya --}}
                                        <div class="modal fade" id="verifyModal{{ $dep->uuid }}" tabindex="-1"
                                            aria-labelledby="verifyModalLabel{{ $dep->uuid }}" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered modal-md">
                                                <form action="{{ route('chamber.verification.update', $dep->uuid) }}"
                                                    method="POST">
                                                    @csrf @method('PUT')
                                                    <input type="hidden" name="page"
                                                        value="{{ request('page', 1) }}">
                                                    <input type="hidden" name="search"
                                                        value="{{ request('search') }}">
                                                    <input type="hidden" name="date" value="{{ request('date') }}">

                                                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden text-white"
                                                        style="background: linear-gradient(145deg, #7a1f12, #9E3419); box-shadow: 0 15px 40px rgba(0,0,0,0.5);">

                                                        <div class="modal-header border-bottom border-light-subtle p-4"
                                                            style="border-bottom-width: 3px !important;">
                                                            <h5 class="modal-title fw-bolder fs-3 text-uppercase"
                                                                id="verifyModalLabel{{ $dep->uuid }}"
                                                                style="color: #00ffc4;">
                                                                <i class="bi bi-gear-fill me-2"></i> VERIFICATION
                                                            </h5>
                                                            <button type="button"
                                                                class="btn-close btn-close-white shadow-none"
                                                                data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>

                                                        <div class="modal-body p-5">
                                                            <p class="text-light mb-4 fs-6">
                                                                Pastikan data yang akan diverifikasi di check dengan teliti
                                                                terlebih dahulu.
                                                            </p>
                                                            <div class="row g-4">
                                                                <div class="col-md-12">
                                                                    <label for="status_spv_{{ $dep->uuid }}"
                                                                        class="form-label fw-bold mb-2 text-center d-block"
                                                                        style="color: #FFE5DE; font-size: 0.95rem;">
                                                                        Pilih Status Verifikasi
                                                                    </label>

                                                                    <select name="status_spv"
                                                                        id="status_spv_{{ $dep->uuid }}"
                                                                        class="form-select form-select-lg fw-bold text-center mx-auto"
                                                                        style="background: linear-gradient(135deg, #fff1f0, #ffe5de); border: 2px solid #dc3545; border-radius: 12px; color: #dc3545; height: 55px; font-size: 1.1rem; box-shadow: 0 6px 12px rgba(0,0,0,0.1); width: 85%; transition: all 0.3s ease;"
                                                                        required>
                                                                        {{-- Value 1 = Verified, 2 = Revision --}}
                                                                        <option value="1"
                                                                            {{ $dep->status_spv == 1 ? 'selected' : '' }}
                                                                            style="color: #198754; font-weight: 600;">✅
                                                                            Verified (Disetujui)</option>
                                                                        <option value="2"
                                                                            {{ $dep->status_spv == 2 ? 'selected' : '' }}
                                                                            style="color: #dc3545; font-weight: 600;">❌
                                                                            Revision (Perlu Perbaikan)</option>
                                                                    </select>
                                                                </div>

                                                                <div class="col-md-12 mt-3">
                                                                    <label for="catatan_spv_{{ $dep->uuid }}"
                                                                        class="form-label fw-bold text-light mb-2">
                                                                        Catatan Tambahan (Opsional)
                                                                    </label>
                                                                    <textarea name="catatan_spv" id="catatan_spv_{{ $dep->uuid }}" rows="4"
                                                                        class="form-control text-dark border-0 shadow-none" placeholder="Masukkan catatan, misalnya alasan revisi..."
                                                                        style="background-color: #FFE5DE; height: 120px;">{{ $dep->catatan_spv }}</textarea>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="modal-footer justify-content-end p-4 border-top"
                                                            style="background-color: #9E3419; border-color: #00ffc4 !important;">
                                                            <button type="button"
                                                                class="btn btn-outline-light fw-bold rounded-pill px-4 me-2"
                                                                data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" class="btn fw-bolder rounded-pill px-5"
                                                                style="background-color: #E39581; color: #2c3e50;">
                                                                <i class="bi bi-save-fill me-1"></i> SUBMIT
                                                            </button>
                                                        </div>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                        {{-- END MODAL VERIFY GRADIENT --}}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center">Belum ada data verifikasi timer chamber.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-3">
                    {{ $data->withQueryString()->links('pagination::bootstrap-5') }}
                </div>
            </div>
        </div>
    </div>

    <script>
        setTimeout(() => {
            const alert = document.querySelector('.alert');
            if (alert) {
                alert.classList.remove('show');
                alert.classList.add('fade');
            }
        }, 3000);
    </script>

    <style>
        .table td,
        .table th {
            font-size: 0.85rem;
            white-space: nowrap;
        }

        .table td.text-start {
            text-align: left !important;
        }

        .container {
            padding-left: 2px !important;
            padding-right: 2px !important;
        }
    </style>
@endsection
