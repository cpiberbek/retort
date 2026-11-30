@extends('layouts.app')

@section('content')
<div class="container-fluid py-0">
    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i> {{ trim(session('success')) }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif
    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    <div class="d-sm-flex justify-content-between align-items-center mb-4">
        <h2 class="h4">Kontrol Labelisasi PVDC</h2>
        <div class="btn-group" role="group">
            @can('can access add button')
            <a href="{{ route('labelisasi_pvdc.create') }}" class="btn btn-success">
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
            <a href="{{ route('labelisasi_pvdc.recyclebin') }}" class="btn btn-secondary">
                <i class="bi bi-trash"></i> Recycle Bin
            </a>
            @endcan
        </div>
    </div>

    <div class="modal fade" id="multiVerificationModal" tabindex="-1" aria-labelledby="multiVerificationLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('labelisasi_pvdc.multiVerification') }}" method="POST">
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

    {{-- Filter Bar --}}
    <form id="filterForm" method="GET" action="{{ route('labelisasi_pvdc.index') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3 p-3 border rounded bg-white shadow-sm">
        <div class="row w-100">
            <div class="col-md-3">
                <div class="mb-1">Pilih Tanggal</div>
                <div class="input-group mb-2">
                    <div class="input-group-prepend">
                        <span class="input-group-text bg-white border-end-0">
                            <i class="bi bi-calendar-date text-muted"></i>
                        </span>
                    </div>
                    <input type="date" name="date" id="filter_date" class="form-control border-start-0"
                    value="{{ request('date') }}">
                </div>
            </div>
            <div class="col-md-3">
                <div class="mb-1">Pilih Shift</div>
                <div class="input-group mb-2">
                    <div class="input-group-prepend">
                        <span class="input-group-text bg-white border-end-0">
                            <i class="bi bi-hourglass-split text-muted"></i>
                        </span>
                    </div>
                    <select name="shift" id="filter_shift" class="form-select border-start-0 form-control">
                        <option value="">Semua Shift</option>
                        <option value="1" {{ request("shift")=="1" ? "selected" : "" }}>Shift 1</option>
                        <option value="2" {{ request("shift")=="2" ? "selected" : "" }}>Shift 2</option>
                        <option value="3" {{ request("shift")=="3" ? "selected" : "" }}>Shift 3</option>
                    </select>
                </div>
            </div>
            <div class="col-md-3">
                <div class="mb-1">Cari Data</div>
                <div class="input-group mb-2">
                    <div class="input-group-prepend">
                        <span class="input-group-text bg-white border-end-0">
                            <i class="bi bi-search text-muted"></i>
                        </span>
                    </div>
                    <input type="text" name="search" id="search" class="form-control border-start-0"
                    value="{{ request('search') }}" placeholder="Cari Varian / Operator...">
                </div>
            </div>
            <div class="col-md-3 align-self-end">
                <a href="{{ route('labelisasi_pvdc.index') }}" class="btn btn-primary mb-2">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset
                </a>
            </div>
        </div>
    </form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('filterForm');
    const date = document.getElementById('filter_date');
    const shift = document.getElementById('filter_shift');
    const search = document.getElementById('search');
    const exportBtn = document.getElementById('exportPdfBtn');

    let timer;

    [date, shift].forEach(function (el) {
        el.addEventListener('change', function () {
            form.submit();
        });
    });

    search.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            form.submit();
        }, 500);
    });

    let pendingExport = null;

    const exportTypeModal = new bootstrap.Modal(document.getElementById('exportTypeModal'));

    function handleExport(route, target = '_blank') {
        if (date.value.trim() === '' || shift.value.trim() === '') {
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

            // buka tab dulu secara sinkron supaya tidak diblokir popup blocker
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
                    window.location.reload(); // pesan error muncul dari flash session
                    return;
                }
            } catch (e) {
                if (win) win.close();
                window.location.reload();
                return;
            }

            const url = route + '?' + params.toString();

            if (win) {
                win.location.href = url;    // PDF (tab baru)
            } else {
                window.location.href = url;
            }
        });
    });

    if (exportBtn) {
        exportBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            handleExport("{{ route('labelisasi_pvdc.exportPdf') }}", '_blank');
        });
    }
});
</script>

     <div class="modal fade" id="warningModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">(!) Filter Belum Lengkap Untuk Export Data</h5>
                </div>
                <div class="modal-body">
                    Silakan pilih <b>Tanggal</b> & <b>Shift</b> yang spesifik di bagian filter terlebih dahulu sebelum melakukan export.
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


    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead class="table-secondary text-center">
                        <tr>
                            <th>NO.</th>
                            <th>Date | Shift</th>
                            <th>Nama Varian</th>
                            <th>Hasil Pemeriksaan</th>
                            <th>QC</th>
                            <th>Operator</th>
                            <th>SPV</th>
                            @can('can access update button')
                                <th>Aksi</th>
                                @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $index => $dep)
                        <tr>
                            <td class="text-center">{{ $loop->iteration + ($data->currentPage() - 1) * $data->perPage()
                            }}</td>
                            <td class="text-center">{{ \Carbon\Carbon::parse($dep->date)->format('d-m-Y') }} | Shift: {{$dep->shift }}</td>
                            <td class="text-center">{{ $dep->nama_produk }}</td>

                            {{-- Modal Result --}}
                            <td class="text-center">
                                <a href="#" class="fw-bold text-decoration-underline btn-result"
                                    data-uuid="{{ $dep->uuid }}">Result</a>
                            </td>

                            <td class="text-center">
                                {{ \Illuminate\Support\Facades\DB::table('users')->where('username', $dep->username)->value('name') }}
                            </td>
                            <td class="text-center">{{ $dep->nama_operator }}</td>

                            {{-- Status SPV --}}
                            <td class="text-center">
                                @if ($dep->status_spv == 0)
                                <span class="fw-bold text-secondary">Created</span>
                                @elseif ($dep->status_spv == 1)
                                <span class="fw-bold text-success">Verified</span>
                                @elseif ($dep->status_spv == 2)
                                <a href="#" data-bs-toggle="modal" data-bs-target="#revModal{{ $dep->uuid }}"
                                    class="text-danger fw-bold">Revision</a>
                                    {{-- Modal Revision Simple --}}
                                    <div class="modal fade" id="revModal{{ $dep->uuid }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header bg-danger text-white">
                                                    <h5>Detail Revisi</h5><button class="btn-close btn-close-white"
                                                    data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body"><strong>Catatan:</strong> {{ $dep->catatan_spv }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    @endif
                                </td>

                                {{-- Action & Verification --}}
                                <td class="text-center">
                                    @can('can access verification button')
                                        <button
                                            class="btn btn-primary btn-sm fw-bold shadow-sm mb-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#verifyModal{{ $dep->uuid }}"
                                        >
                                            <i class="bi bi-shield-check"></i>
                                            Verifikasi
                                        </button>
                                    @endcan

                                    @can('can access edit button')
                                        <a
                                            href="{{ route('labelisasi_pvdc.edit.form', $dep->uuid) }}"
                                            class="btn btn-warning btn-sm me-1 mb-1"
                                        >
                                            <i class="bi bi-pencil-square"></i>
                                            Edit
                                        </a>
                                    @endcan

                                    @can('can access update button')
                                        <a
                                            href="{{ route('labelisasi_pvdc.update.form', $dep->uuid) }}"
                                            class="btn btn-info btn-sm me-1 mb-1"
                                        >
                                            <i class="bi bi-pencil"></i>
                                            Update
                                        </a>
                                    @endcan

                                    

                                    @can('can access delete button')
                                        <form
                                            action="{{ route('labelisasi_pvdc.destroy', $dep->uuid) }}"
                                            method="POST"
                                            class="d-inline"
                                            onsubmit="return confirm('Hapus data?')"
                                        >
                                            @csrf
                                            @method('DELETE')

                                            <button class="btn btn-danger btn-sm mb-1">
                                                <i class="bi bi-trash"></i>
                                                Hapus
                                            </button>
                                        </form>
                                    @endcan

                                    {{-- Modal Verification --}}
                                    <div
                                        class="modal fade"
                                        id="verifyModal{{ $dep->uuid }}"
                                        tabindex="-1"
                                        aria-hidden="true"
                                        data-bs-backdrop="static"
                                    >
                                        <div
                                            class="modal-dialog modal-dialog-centered"
                                            style="max-width: 700px;"
                                        >
                                            <form
                                                action="{{ route('labelisasi_pvdc.verification.update', $dep->uuid) }}"
                                                method="POST"
                                            >
                                                @csrf
                                                @method('PUT')

                                                <input
                                                    type="hidden"
                                                    name="page"
                                                    value="{{ request()->query('page', 1) }}"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="date"
                                                    value="{{ request()->query('date', '') }}"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="shift"
                                                    value="{{ request()->query('shift', '') }}"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="search"
                                                    value="{{ request()->query('search', '') }}"
                                                >

                                                <div
                                                    class="modal-content border-0 shadow-lg rounded-4 overflow-hidden text-white"
                                                    style="background: linear-gradient(145deg, #7a1f12, #9E3419);"
                                                >

                                                    {{-- HEADER --}}
                                                    <div
                                                        class="modal-header border-bottom border-light-subtle p-3 position-relative"
                                                    >
                                                        <h5
                                                            class="modal-title fw-bolder text-uppercase w-100 text-center"
                                                            style="color: #00ffc4; letter-spacing: 1px;"
                                                        >
                                                            <i class="bi bi-gear-fill me-2"></i>
                                                            VERIFICATION
                                                        </h5>

                                                        <button
                                                            type="button"
                                                            class="btn-close btn-close-white position-absolute end-0 me-3"
                                                            data-bs-dismiss="modal"
                                                        ></button>
                                                    </div>

                                                    {{-- BODY --}}
                                                    <div class="modal-body p-4 text-center">

                                                        <p
                                                            class="mb-4 text-light opacity-75"
                                                            style="font-size: 0.95rem;"
                                                        >
                                                            Pastikan data yang akan diverifikasi di check
                                                            dengan teliti terlebih dahulu.
                                                        </p>

                                                        <div class="row justify-content-center">
                                                            <div class="col-10">

                                                                {{-- Pilih Status --}}
                                                                <div class="mb-4">
                                                                    <label class="fw-bold mb-2 d-block text-white">
                                                                        Pilih Status Verifikasi
                                                                    </label>

                                                                    <select
                                                                        name="status_spv"
                                                                        class="form-select form-select-lg fw-bold text-center w-100 shadow-sm"
                                                                        style="background: #fff; color: #dc3545; border-radius: 10px; border: none; cursor: pointer;"
                                                                    >
                                                                        <option
                                                                            value="1"
                                                                            {{ $dep->status_spv == 1 ? 'selected' : '' }}
                                                                        >
                                                                            ✅ Verified (Disetujui)
                                                                        </option>

                                                                        <option
                                                                            value="2"
                                                                            {{ $dep->status_spv == 2 ? 'selected' : '' }}
                                                                        >
                                                                            ❌ Revision (Perlu Perbaikan)
                                                                        </option>
                                                                    </select>
                                                                </div>

                                                                {{-- Catatan --}}
                                                                <div class="mb-2">
                                                                    <label class="fw-bold mb-2 d-block text-white">
                                                                        Catatan Tambahan (Opsional)
                                                                    </label>

                                                                    <textarea
                                                                        name="catatan_spv"
                                                                        rows="4"
                                                                        class="form-control w-100 shadow-sm"
                                                                        style="background-color: #FFE5DE; border-radius: 10px; border: none;"
                                                                        placeholder="Masukkan catatan..."
                                                                    >{{ $dep->catatan_spv }}</textarea>
                                                                </div>

                                                            </div>
                                                        </div>
                                                    </div>

                                                    {{-- FOOTER --}}
                                                    <div
                                                        class="modal-footer justify-content-center border-top p-3"
                                                        style="background-color: #9E3419; border-color: rgba(255,255,255,0.2) !important;"
                                                    >
                                                        <button
                                                            type="button"
                                                            class="btn btn-outline-light rounded-pill px-4 me-2 fw-bold"
                                                            data-bs-dismiss="modal"
                                                        >
                                                            Batal
                                                        </button>

                                                        <button
                                                            type="submit"
                                                            class="btn fw-bolder rounded-pill px-5 shadow"
                                                            style="background-color: #E39581; color: #2c3e50;"
                                                        >
                                                            <i class="bi bi-box-arrow-in-down me-1"></i>
                                                            SUBMIT
                                                        </button>
                                                    </div>

                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="8" class="text-center">Belum ada data.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Pagination --}}
            <div class="mt-3">{{ $data->withQueryString()->links('pagination::bootstrap-5') }}</div>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('.btn-result').forEach(function (button) {
                    button.addEventListener('click', function (e) {
                        e.preventDefault();

                        const uuid = this.dataset.uuid;

                        fetch("{{ url('/labelisasi-pvdc') }}/" + uuid + "/result")
                            .then(response => response.text())
                            .then(html => {
                                document.body.insertAdjacentHTML('beforeend', html);

                                const modalElement = document.getElementById('resultModal' + uuid);

                                const modal = new bootstrap.Modal(modalElement);

                                modalElement.addEventListener('hidden.bs.modal', function () {
                                    this.remove();
                                });

                                modal.show();
                            });
                    });
                });
            });

            setTimeout(() => { document.querySelector('.alert')?.classList.remove('show'); }, 3000);
            
        </script>
        <style>
            .table td,
            .table th {
                font-size: 0.85rem;
                white-space: nowrap;
            }
        </style>
        @endsection
