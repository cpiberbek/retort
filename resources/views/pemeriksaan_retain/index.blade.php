@extends('layouts.app')

@push('styles')
    {{-- Library Icons --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <style>
        /* --- 1. Style Global & Tabel --- */
        body {
            background-color: #f8f9fa;
        }

        .table td,
        .table th {
            font-size: 0.85rem;
            white-space: nowrap;
            vertical-align: middle;
        }

        .card-custom {
            border: none;
            border-radius: 0.75rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .input-group:focus-within {
            box-shadow: none;
        }

        .form-control:focus,
        .input-group-text:focus {
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
            border-color: #86b7fe;
        }

        /* Status Badge Style */
        .badge-status {
            padding: 0.5em 0.75em;
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: 50rem;
        }

        .status-pending {
            background-color: rgba(108, 117, 125, 0.1);
            color: #6c757d;
        }

        .status-verified {
            background-color: rgba(25, 135, 84, 0.1);
            color: #198754;
        }

        .status-revision {
            background-color: rgba(220, 53, 69, 0.1);
            color: #DC3545;
        }

        /* --- 2. Style Khusus Modal Verifikasi --- */
        :root {
            --primary-brand-dark: #7a1f12;
            --primary-brand-light: #9E3419;
            --accent-color-1: #E39581;
            --accent-color-2: #FFE5DE;
            --text-on-dark: #FFFFFF;
            --text-on-light: #2c3e50;
        }

        .modal-verification .modal-content {
            border: none;
            border-radius: 1rem;
            background: linear-gradient(145deg, var(--primary-brand-dark), var(--primary-brand-light));
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.5);
            color: var(--text-on-dark);
            overflow: hidden;
        }

        .modal-verification .modal-header {
            border-bottom: 2px solid rgba(255, 255, 255, 0.2);
            padding: 1.5rem;
        }

        .modal-verification .modal-body {
            padding: 2rem;
        }

        .modal-verification .modal-footer {
            background-color: var(--primary-brand-light);
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            padding: 1rem 1.5rem;
        }

        .modal-verification .form-select-custom {
            background: linear-gradient(135deg, #fff1f0, var(--accent-color-2));
            border: 2px solid #dc3545;
            border-radius: 12px;
            color: #7a1f12;
            font-size: 1.1rem;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .modal-verification .textarea-custom {
            background-color: var(--accent-color-2);
            color: var(--text-on-light);
            border: none;
            border-radius: 0.5rem;
            height: 120px;
        }
    </style>
@endpush

@section('content')
    <div class="container-fluid py-0">

        {{-- Alert Section --}}
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle me-2"></i> {{ trim(session('success')) }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if (session('warning'))
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                {{ session('warning') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if (session('info'))
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                {{ session('info') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="d-sm-flex justify-content-between align-items-center mb-4">
            <h2 class="h4">Data Pemeriksaan Retain</h2>
            <div class="btn-group" role="group">
                @can('can access add button')
                    <a href="{{ route('pemeriksaan_retain.create') }}" class="btn btn-success">
                        <i class="bi bi-plus-circle"></i> Tambah
                    </a>
                @endcan
                @can('can access export')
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
                    <a href="{{ route('pemeriksaan_retain.recyclebin') }}" class="btn btn-secondary">
                        <i class="bi bi-trash"></i> Recycle Bin
                    </a>
                @endcan
            </div>
        </div>

        <div class="modal fade" id="multiVerificationModal" tabindex="-1" aria-labelledby="multiVerificationLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('pemeriksaan_retain.multiVerification') }}" method="POST">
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

        @unless(auth()->user()->hasRole('auditor'))
            <div class="card shadow-sm mb-3 w-100">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0">
                        <span class="text-primary" style="font-weight: 600;">
                            <i class="bi bi-clipboard-check" style="font-size: 1.75rem; margin-right: 0.75rem;"></i>
                            Mode Operasional
                        </span>
                    </h6>
                    <form action="{{ route('toggle.mode.audit') }}" method="POST" class="d-inline"
                        onsubmit="return confirm('Masuk ke Mode Audit?')">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-shield-check"></i> Mode Audit
                        </button>
                    </form>
                </div>
            </div>
        @endunless

        {{-- Filter dan Live Search --}}
        <form id="filterForm" method="GET" action="{{ route('pemeriksaan_retain.index') }}"
            class="d-flex flex-wrap align-items-center gap-2 mb-3 p-3 border rounded bg-white shadow-sm">
            <div class="row w-100">
                <div class="col-md-4">
                    <div class="mb-1">Pilih Tanggal</div>
                    <div class="input-group mb-2">
                        <span class="input-group-text bg-white border-end-0">
                            <i class="bi bi-calendar-date text-muted"></i>
                        </span>
                        <input type="date" name="date" id="filter_date" class="form-control border-start-0"
                            value="{{ request('date') }}" placeholder="Tanggal">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="mb-1">Cari Kode Batch</div>
                    <div class="input-group mb-2">
                        <span class="input-group-text bg-white border-end-0">
                            <i class="bi bi-search text-muted"></i>
                        </span>
                        <input type="text" name="kode_produksi" id="kode_produksi" class="form-control border-start-0"
                            value="{{ request('kode_produksi') }}" placeholder="Cari Kode Batch...">
                    </div>
                </div>
                <div class="col-md-4 align-self-end">
                    <a href="{{ route('pemeriksaan_retain.index') }}" class="btn btn-primary mb-2">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                    </a>
                </div>
            </div>
        </form>

        <div class="card card-custom mb-4">
            <div class="card-body">
                {{-- Tabel Data --}}
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-secondary text-center">
                            <tr>
                                <th>NO.</th>
                                <th>Tanggal</th>
                                <th>Hari</th>
                                <th>Kode Batch</th>
                                <th>Keterangan</th>
                                <th>Jumlah Item</th>
                                <th>Dibuat Oleh</th>
                                <th>Status SPV</th> {{-- Kolom Status Baru --}}
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($pemeriksaanRetains as $p)
                                <tr>
                                    {{-- Penomoran Halaman --}}
                                    <td class="text-center">
                                        {{ $loop->iteration + ($pemeriksaanRetains->currentPage() - 1) * $pemeriksaanRetains->perPage() }}
                                    </td>

                                    {{-- Tanggal --}}
                                    <td class="text-center align-middle">
                                        {{ \Carbon\Carbon::parse($p->tanggal)->format('d-m-Y') }}
                                    </td>

                                    {{-- Hari --}}
                                    <td class="text-center align-middle">{{ $p->hari }}</td>


                                    {{-- Kode Batch --}}
                                    <td class="text-center align-middle">
                                        @forelse($p->items as $item)
                                            {{ $item->kode_produksi }}<br>
                                        @empty
                                            -
                                        @endforelse
                                    </td>

                                    {{-- Keterangan --}}
                                    <td class="align-middle">{{ Str::limit($p->keterangan, 50) }}</td>

                                    {{-- Jumlah Item --}}
                                    <td class="text-center align-middle">
                                        <span class="align-middle">{{ $p->items_count ?? 0 }}</span>
                                    </td>

                                    {{-- Creator --}}
                                    <td class="text-center align-middle">{{ $p->creator->name ?? '-' }}</td>

                                    {{-- Kolom Status (Diambil dari logika referensi) --}}
                                    <td class="text-center align-middle">
                                        @if (isset($p->status_spv))
                                            @if ($p->status_spv == 1)
                                                <span class="badge-status status-verified"><i
                                                        class="fas fa-check-circle me-1"></i>Verified</span>
                                            @elseif($p->status_spv == 2)
                                                <span class="badge-status status-revision"><i
                                                        class="fas fa-exclamation-circle me-1"></i>Revision</span>
                                            @else
                                                <span class="badge-status status-pending"><i
                                                        class="fas fa-clock me-1"></i>Pending</span>
                                            @endif
                                        @else
                                            <span class="badge-status status-pending">-</span>
                                        @endif
                                    </td>

                                    {{-- Aksi --}}
                                    <td class="text-center align-middle">
                                        <div class="d-flex justify-content-center align-items-center">

                                            {{-- 0. Tombol Verifikasi (Memicu Modal) --}}
                                            @can('can access verification button')
                                                <button type="button" class="btn btn-primary btn-sm fw-bold shadow-sm mx-1"
                                                    data-bs-toggle="modal" data-bs-target="#verifyModal{{ $p->uuid }}">
                                                    <i class="bi bi-shield-check me-1"></i> Verifikasi
                                                </button>
                                            @endcan

                                            {{-- 1. Detail --}}
                                            <a href="{{ route('pemeriksaan_retain.show', $p->uuid) }}"
                                                class="btn btn-outline-primary btn-sm mx-1" title="Detail">
                                                <i class="bi bi-eye"></i>
                                            </a>

                                            {{-- 3. Edit --}}
                                            @can('can access edit button')
                                                <a href="{{ route('pemeriksaan_retain.edit', $p->uuid) }}"
                                                    class="btn btn-warning btn-sm mx-1" title="Edit">
                                                    <i class="bi bi-pencil-square"></i> Edit Data
                                                </a>
                                            @endcan

                                            @can('can access update button')
                                                <a href="{{ route('pemeriksaan_retain.edit-for-update', $p->uuid) }}"
                                                    class="btn btn-info btn-sm mx-1 text-white" title="Update Form">
                                                    <i class="bi bi-pencil"></i> Update
                                                </a>
                                            @endcan

                                            {{-- 4. Hapus --}}
                                            @can('can access delete button')
                                                <form action="{{ route('pemeriksaan_retain.destroy', $p->uuid) }}"
                                                    method="POST" class="d-inline"
                                                    onsubmit="return confirm('Yakin ingin menghapus data pemeriksaan retain ini?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-sm mx-1" title="Hapus">
                                                        <i class="bi bi-trash"></i> Hapus
                                                    </button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                        Belum ada data pemeriksaan retain.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Pagination --}}
        <div class="mt-3">
            {{ $pemeriksaanRetains->withQueryString()->links('pagination::bootstrap-5') }}
        </div>
    </div>

    {{-- warning modal --}}
    <div class="modal fade" id="warningModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">(!) Filter Belum Lengkap Untuk Export Data</h5>
                </div>
                <div class="modal-body">
                    Silakan pilih <b>Tanggal & Kode Batch</b> yang spesifik di bagian filter terlebih dahulu sebelum
                    melakukan export.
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

    {{--
=======================================================
MODAL VERIFIKASI (LOOPING)
=======================================================
--}}
    @foreach ($pemeriksaanRetains as $p)
        <div class="modal fade modal-verification" id="verifyModal{{ $p->uuid }}" tabindex="-1"
            aria-labelledby="verifyModalLabel{{ $p->uuid }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    {{-- Form Mengarah ke Route 'pemeriksaan_retain.verify' (Pastikan route ini ada) --}}
                    <form action="{{ route('pemeriksaan_retain.verify', $p->uuid) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="page" value="{{ request('page', 1) }}">
                        <input type="hidden" name="search" value="{{ request('search') }}">
                        <input type="hidden" name="start_date" value="{{ request('start_date') }}">
                        <input type="hidden" name="end_date" value="{{ request('end_date') }}">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bolder fs-4 text-uppercase"
                                id="verifyModalLabel{{ $p->uuid }}"><i class="bi bi-gear-fill me-2"></i>Verification
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                                aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-light mb-4">
                                Verifikasi Data Tanggal:
                                <strong>{{ \Carbon\Carbon::parse($p->tanggal)->format('d-m-Y') }}</strong><br>
                                Keterangan: {{ $p->keterangan }}
                            </p>

                            <div class="mb-4">
                                <label for="status_spv_{{ $p->uuid }}"
                                    class="form-label fw-bold d-block text-center mb-2">Pilih Status Verifikasi</label>
                                <select name="status_spv" id="status_spv_{{ $p->uuid }}"
                                    class="form-select form-select-lg fw-bold text-center mx-auto form-select-custom"
                                    style="width: 85%;" required>
                                    {{-- Check apakah property status_spv ada, jika belum set default null --}}
                                    @php $currentStatus = $p->status_spv ?? null; @endphp
                                    <option value="1" {{ old('status_spv', $currentStatus) != 2 ? 'selected' : '' }}
                                        style="color: #198754;">✅ Verified (Disetujui)</option>
                                    <option value="2" {{ old('status_spv', $currentStatus) == 2 ? 'selected' : '' }}
                                        style="color: #dc3545;">❌ Revision (Perlu Perbaikan)</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="catatan_spv_{{ $p->uuid }}" class="form-label fw-bold">Catatan
                                    Verifikasi (Wajib jika 'Revision')</label>
                                <textarea name="catatan_spv" id="catatan_spv_{{ $p->uuid }}" rows="4"
                                    class="form-control shadow-none textarea-custom" placeholder="Tuliskan catatan perbaikan...">{{ old('catatan_spv', $p->catatan_spv ?? '') }}</textarea>
                            </div>
                        </div>
                        <div class="modal-footer justify-content-end">
                            <button type="button" class="btn btn-outline-light rounded-pill px-4 fw-bold"
                                data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn rounded-pill px-5 fw-bolder"
                                style="background-color: var(--accent-color-1); color: var(--text-on-light);"><i
                                    class="bi bi-save-fill me-1"></i> SUBMIT</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => {
                const alert = document.querySelector('.alert');
                if (alert) {
                    alert.classList.remove('show');
                    alert.classList.add('fade');
                }
            }, 3000);

            const kodeProduksi = document.getElementById('kode_produksi');
            const date = document.getElementById('filter_date');
            const form = document.getElementById('filterForm');
            const exportPdfBtn = document.getElementById('exportPdfBtn');
            let timer;

            kodeProduksi.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(() => form.submit(), 500);
            });

            date.addEventListener('change', () => form.submit());

            let pendingExport = null;

            const exportTypeModal = new bootstrap.Modal(document.getElementById('exportTypeModal'));

            function handleExport(route, target = '_blank') {
                if (!date.value || !kodeProduksi.value.trim()) {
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
                    handleExport("{{ route('pemeriksaan_retain.exportPdf') }}", '_blank');
                });
            }
        });
    </script>
@endsection
