@extends('layouts.app')

@section('title', 'Daftar Pemeriksaan Kekuatan Magnet Trap')

{{-- 
=======================================================
STYLING KHUSUS (Modal Gradient & Tombol Rapi)
=======================================================
--}}
@push('styles')
{{-- Library Icons --}}
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

<style>
    /* --- Style Global & Tabel --- */
    .card-custom { border: none; border-radius: 0.8rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
    .table td, .table th { font-size: 0.9rem; padding: 0.75rem 0.5rem; vertical-align: middle; }

    /* Input Group Seamless */
    .input-group-text { background-color: #fff; }
    .input-group:focus-within .input-group-text,
    .input-group:focus-within .form-control { border-color: #86b7fe; box-shadow: none; }

    /* Status Badge Style */
    .badge-status { padding: 0.5em 0.75em; font-size: 0.75rem; font-weight: 600; border-radius: 50rem; display: inline-block; }
    .status-pending { background-color: rgba(108, 117, 125, 0.1); color: #6c757d; }
    .status-verified { background-color: rgba(25, 135, 84, 0.1); color: #198754; }
    .status-revision { background-color: rgba(220, 53, 69, 0.1); color: #DC3545; }

    /* --- Style Khusus Modal Verifikasi (Gradient Merah/Coklat) --- */
    :root {
        --primary-brand-dark: #7a1f12;
        --primary-brand-light: #9E3419;
        --accent-color-1: #E39581;
        --accent-color-2: #FFE5DE;
        --text-on-dark: #FFFFFF;
        --text-on-light: #2c3e50;
    }
    .modal-verification .modal-content { 
        border: none; border-radius: 1rem; 
        background: linear-gradient(145deg, var(--primary-brand-dark), var(--primary-brand-light)); 
        box-shadow: 0 15px 40px rgba(0,0,0,0.5); 
        color: var(--text-on-dark); overflow: hidden; 
    }
    .modal-verification .modal-header { border-bottom: 2px solid rgba(255, 255, 255, 0.2); padding: 1.5rem; }
    .modal-verification .modal-body { padding: 2rem; }
    .modal-verification .modal-footer { background-color: var(--primary-brand-light); border-top: 1px solid rgba(255, 255, 255, 0.2); padding: 1rem 1.5rem; }
    .modal-verification .form-select-custom { 
        background: linear-gradient(135deg, #fff1f0, var(--accent-color-2)); 
        border: 2px solid #dc3545; border-radius: 12px; color: #7a1f12; font-size: 1.1rem; 
        box-shadow: 0 6px 12px rgba(0,0,0,0.1); transition: all 0.3s ease; 
    }
    .modal-verification .textarea-custom { background-color: var(--accent-color-2); color: var(--text-on-light); border: none; border-radius: 0.5rem; height: 120px; }
</style>
@endpush

@section('content')
<div class="container-fluid py-0">

    {{-- Alert Section --}}
    @if($message = Session::get('success'))
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        <i class="bi bi-check-circle me-2"></i> {{ $message }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if($message = Session::get('error'))
    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
        {{ $message }}
        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
    @endif

    <div class="d-sm-flex justify-content-between align-items-center mb-4">
        <h2 class="h4">Pemeriksaan Kekuatan Magnet Trap</h2>
        <div class="btn-group" role="group">
            @can('can access add button')
            <a href="{{ route('pemeriksaan-kekuatan-magnet-trap.create') }}" class="btn btn-success">
                <i class="bi bi-plus-circle"></i> Tambah
            </a>
            @endcan
            @can('can access export')
            <button type="button" id="exportPdfBtn" class="btn btn-danger">
                <i class="bi bi-file-earmark-pdf"></i> Export PDF
            </button>
            @endcan
            @can('can access verification button')
                <button type="button" class="btn btn-primary" id="multiVerificationBtn">
                    <i class="bi bi-check2-all"></i> Multi Verification
                </button>
            @endcan
            {{-- Tombol Export PDF dihapus sementara karena tidak ada di snippet asli, silakan tambahkan jika routenya ada --}}
            @can('can access recycle')
            <a href="{{ route('pemeriksaan-kekuatan-magnet-trap.recyclebin') }}" class="btn btn-secondary">
                <i class="bi bi-trash"></i> Recycle Bin
            </a>
            @endcan
        </div>
    </div>

    <div class="modal fade" id="multiVerificationModal" tabindex="-1" aria-labelledby="multiVerificationLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('pemeriksaan-kekuatan-magnet-trap.multiVerification') }}" method="POST">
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

    {{-- Filter dan Live Search --}}
    <form id="filterForm" method="GET" action="{{ route('pemeriksaan-kekuatan-magnet-trap.index') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3 p-3 border rounded bg-white shadow-sm">
        <div class="row w-100">
            <div class="col-md-3">
                <div class="mb-1">Pilih Bulan</div>
                <div class="input-group mb-2">
                    <span class="input-group-text bg-white border-end-0">
                        <i class="bi bi-calendar-month"></i>
                    </span>
                    <input type="month"
                        name="month"
                        id="filter_month"
                        class="form-control border-start-0 ps-0 shadow-none filter-input text-muted"
                        value="{{ request('month') }}">
                </div>
            </div>
            <div class="col-md-3">
                <div class="mb-1">Pilih Tanggal</div>
                <div class="input-group mb-2">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-calendar4-week"></i></span>
                    <input type="date" name="date" id="filter_date" class="form-control border-start-0 ps-0 shadow-none filter-input text-muted"
                    value="{{ request('date') }}">
                </div>
            </div>
            <div class="col-md-3">
                <div class="mb-1">Cari Data</div>
                <div class="input-group mb-2">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" id="filter_search" class="form-control border-start-0 ps-0 shadow-none filter-input"
                    placeholder="Cari Magnet Ke, Petugas..." value="{{ request('search') }}">
                </div>
            </div>
            <div class="col-md-3 align-self-end">
                <a href="{{ route('pemeriksaan-kekuatan-magnet-trap.index') }}" class="btn btn-primary mb-2">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                </a>
            </div>
        </div>
    </form>

    <div class="modal fade" id="warningModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">(!) Filter Belum Lengkap Untuk Export Data</h5>
                </div>
                <div class="modal-body">
                    Silakan pilih <b>Bulan</b> terlebih dahulu sebelum sebelum melakukan export.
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

    <div class="card card-custom mb-4">
        <div class="card-body">
            {{-- Tabel Data --}}
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-secondary text-center">
                        <tr>
                            <th style="width: 4%;">No</th>
                            <th style="width: 9%;">Tanggal</th>
                            <th style="width: 14%;">Kondisi Visual</th>
                            <th style="width: 11%;">Petugas QC</th>
                            <th style="width: 9%;">Parameter</th>
                            <th style="width: 9%;">Status SPV</th>
                            <th style="width: 15%;">Hasil Pemeriksaan</th>
                            <th style="width: 29%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pemeriksaanKekuatanMagnetTraps as $item)
                        <tr>
                            <td class="text-center fw-bold text-secondary">
                                {{ $loop->iteration + ($pemeriksaanKekuatanMagnetTraps->currentPage() - 1) * $pemeriksaanKekuatanMagnetTraps->perPage() }}
                            </td>
                            <td class="text-center">
                                {{ \Carbon\Carbon::parse($item->tanggal)->format('d-m-Y') }}
                            </td>
                            <td>{{ $item->kondisi_magnet_trap }}</td>
                            <td>{{ $item->petugas_qc }}</td>

                            {{-- Parameter --}}
                            <td class="text-center">
                                @if($item->parameter_sesuai)
                                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i> Sesuai</span>
                                @else
                                <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i> Tdk Sesuai</span>
                                @endif
                            </td>

                            {{-- Status SPV --}}
                            <td class="text-center">
                                @if($item->status_spv == 0) 
                                <span class="badge-status status-pending"><i class="bi bi-hourglass-split me-1"></i>Pending</span>
                                @elseif($item->status_spv == 1) 
                                <span class="badge-status status-verified"><i class="bi bi-check-circle me-1"></i>Verified</span>
                                @else 
                                <span class="badge-status status-revision"><i class="bi bi-x-circle me-1"></i>Revisi</span>
                                @endif
                            </td>

                            {{-- Detail --}}
                            <td class="text-center">
                                <a href="{{ route('pemeriksaan-kekuatan-magnet-trap.show', $item->id) }}" class="btn btn-outline-primary btn-sm mx-1" title="Detail">
                                    <i class="bi bi-eye me-1"></i> Detail
                                </a>
                            </td>

                            {{-- Aksi dengan Layout Text-Nowrap + MX-1 --}}
                            <td class="text-center align-middle text-nowrap">
                                <div class="d-flex justify-content-center align-items-center">
                                    @can('can access verification button')
                                    {{-- 0. Tombol Verifikasi (Memicu Modal) --}}
                                    <button type="button" class="btn btn-primary btn-sm fw-bold shadow-sm mx-1" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#verifyModal{{ $item->id }}"
                                        title="Verifikasi SPV">
                                        <i class="bi bi-shield-check me-1"></i> Verifikasi
                                    </button>
                                    @endcan

                                {{-- Edit --}}
                                @can('can access edit button')
                                <a href="{{ route('pemeriksaan-kekuatan-magnet-trap.edit', $item->id) }}" class="btn btn-warning btn-sm mx-1" title="Edit">
                                    <i class="bi bi-pencil-square me-1"></i> Edit
                                </a>
                                @endcan

                                {{-- Update Form --}}
                                @can('can access update button')
                                <a href="{{ route('pemeriksaan-kekuatan-magnet-trap.update_form', $item->id) }}" class="btn btn-info btn-sm mx-1 text-white" title="Update / Lengkapi Data">
                                    <i class="bi bi-pencil me-1"></i> Update
                                </a>
                                @endcan

                                {{-- Hapus --}}
                                @can('can access delete button')
                                <form action="{{ route('pemeriksaan-kekuatan-magnet-trap.destroy', $item->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data ini?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm mx-1" title="Hapus">
                                        <i class="bi bi-trash me-1"></i> Hapus
                                    </button>
                                </form>
                                @endcan

                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <div class="mb-2"><i class="bi bi-clipboard-x display-4 text-secondary opacity-50"></i></div>
                            <h6 class="fw-bold">Data tidak ditemukan</h6>
                            <p class="small mb-0">Silakan tambahkan data baru atau ubah kata kunci pencarian.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Pagination --}}
@if ($pemeriksaanKekuatanMagnetTraps->hasPages())
<div class="mt-3">
    {!! $pemeriksaanKekuatanMagnetTraps->withQueryString()->links('pagination::bootstrap-5') !!}
</div>
@endif
</div>

{{-- 
=======================================================
MODAL VERIFIKASI (LOOPING)
=======================================================
--}}
@foreach ($pemeriksaanKekuatanMagnetTraps as $item)
<div class="modal fade modal-verification" id="verifyModal{{ $item->id }}" tabindex="-1" aria-labelledby="verifyModalLabel{{ $item->id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            {{-- Mengarah ke Route Verify SPV --}}
            <form action="{{ route('pemeriksaan-kekuatan-magnet-trap.verify.spv', $item->id) }}" method="POST">
                @csrf
                @method('POST') 
                <input type="hidden" name="page" value="{{ request()->query('page', 1) }}">
                <input type="hidden" name="month" value="{{ request()->query('month', '') }}">
                <input type="hidden" name="date" value="{{ request()->query('date', '') }}">
                <input type="hidden" name="search" value="{{ request()->query('search', '') }}">
                <div class="modal-header">
                    <h5 class="modal-title fw-bolder fs-4 text-uppercase" id="verifyModalLabel{{ $item->id }}">
                        <i class="bi bi-gear-fill me-2"></i>Verification
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body">
                    <p class="text-light mb-4 text-center">
                        Verifikasi Data Magnet Trap Tanggal: <br>
                        <span class="fs-3 fw-bold">{{ \Carbon\Carbon::parse($item->tanggal)->format('d M Y') }}</span>
                    </p>

                    <div class="mb-4">
                        <label for="status_spv_{{ $item->id }}" class="form-label fw-bold d-block text-center mb-2">Pilih Status Verifikasi</label>
                        <select name="status_spv" id="status_spv_{{ $item->id }}" class="form-select form-select-lg fw-bold text-center mx-auto form-select-custom" style="width: 85%;" required>
                            @php $current = $item->status_spv ?? 0; @endphp
                            <option value="1" {{ $current != 2 ? 'selected' : '' }} style="color: #198754;">✅ Verified (Disetujui)</option>
                            <option value="2" {{ $current == 2 ? 'selected' : '' }} style="color: #dc3545;">❌ Revision (Perlu Perbaikan)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="catatan_spv_{{ $item->id }}" class="form-label fw-bold">Catatan Verifikasi (Wajib jika 'Revision')</label>
                        <textarea name="catatan_spv" id="catatan_spv_{{ $item->id }}" rows="4"
                            class="form-control shadow-none textarea-custom"
                            placeholder="Tuliskan catatan perbaikan...">{{ old('catatan_spv', $item->catatan_spv) }}</textarea>
                        </div>
                    </div>

                    <div class="modal-footer justify-content-end">
                        <button type="button" class="btn btn-outline-light rounded-pill px-4 fw-bold" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn rounded-pill px-5 fw-bolder" style="background-color: var(--accent-color-1); color: var(--text-on-light);">
                            <i class="bi bi-save-fill me-1"></i> SUBMIT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endforeach

    {{-- Script Auto Submit --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('filterForm');
            const month = document.getElementById('filter_month');
            const date = document.getElementById('filter_date');
            const search = document.getElementById('filter_search');
            const exportPdfBtn = document.getElementById('exportPdfBtn');

            let debounceTimer;

            function showWarning() {
                new bootstrap.Modal(document.getElementById('warningModal')).show();
            }

            function submitFilter() {
                form.submit();
            }

            date.addEventListener('change', function () {
                if (date.value) {
                    month.value = '';
                }

                submitFilter();
            });

            month.addEventListener('change', function () {
                if (month.value) {
                    date.value = '';
                }

                submitFilter();
            });

            search.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(submitFilter, 600);
            });

            let pendingExport = null;

            const exportTypeModal = new bootstrap.Modal(document.getElementById('exportTypeModal'));

            function handleExport(route, target = '_blank') {
                if (!month.value) {
                    showWarning();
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

            exportPdfBtn.addEventListener('click', function () {
                handleExport("{{ route('checkingpowermagnettrap.exportPdf') }}", '_blank');
            });
        });
    </script>
    @endsection