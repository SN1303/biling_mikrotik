@extends('layouts/layoutMaster')

@section('title', 'Sinkronisasi Sistem')

@section('vendor-style')
<link rel="stylesheet" href="{{asset('assets/vendor/libs/animate-css/animate.css')}}" />
<link rel="stylesheet" href="{{asset('assets/vendor/libs/sweetalert2/sweetalert2.css')}}" />
@endsection

@section('content')
<div class="row">
    <div class="col-12">
        <div class="card mb-4 overflow-hidden">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0 text-white"><i class="mdi mdi-sync-circle me-2"></i>Pusat Sinkronisasi Multi-MikroTik</h5>
                <span class="badge bg-white text-primary">v2.0</span>
            </div>
            <div class="card-body pt-4">
                <div class="row mb-4">
                    <div class="col-md-12 mb-3">
                        <div class="alert alert-outline-primary mb-0 w-100 py-2">
                            <i class="mdi mdi-information-outline me-2"></i>
                            Pastikan koneksi API MikroTik aktif sebelum memulai.
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Pilih MikroTik Utama</label>
                        <select id="mikrotik-select" class="form-select form-select-lg border-primary">
                            @foreach($mikrotiks as $m)
                                <option value="{{ $m->id }}">{{ $m->nama }} ({{ $m->ip }})</option>
                            @endforeach
                        </select>
                        <div class="form-text mt-2">Pilih server MikroTik yang akan menjadi sumber sinkronisasi data.</div>
                    </div>
                </div>

                <div class="row g-4">
                    <!-- Step 1: Kategori -->
                    <div class="col-md-3">
                        <div class="card border shadow-none h-100 sync-card" id="card-kategori">
                            <div class="card-body text-center p-4">
                                <div class="avatar avatar-lg mx-auto mb-3">
                                    <span class="avatar-initial rounded-circle bg-label-info"><i class="mdi mdi-shape-outline mdi-24px"></i></span>
                                </div>
                                <h5 class="mb-2">1. Verifikasi Kategori</h5>
                                <p class="text-muted small">Memastikan data kategori paket tersedia di sistem untuk pengelompokan.</p>
                                <button class="btn btn-info w-100 btn-sync" data-type="kategori">
                                    <i class="mdi mdi-check-circle-outline me-1"></i> Verifikasi Data
                                </button>
                                <div class="sync-status mt-3 d-none">
                                    <div class="spinner-border spinner-border-sm text-info me-2" role="status"></div>
                                    <span class="small fw-bold">Memeriksa...</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Jaringan -->
                    <div class="col-md-3">
                        <div class="card border shadow-none h-100 sync-card" id="card-jaringan">
                            <div class="card-body text-center p-4">
                                <div class="avatar avatar-lg mx-auto mb-3">
                                    <span class="avatar-initial rounded-circle bg-label-primary"><i class="mdi mdi-lan mdi-24px"></i></span>
                                </div>
                                <h5 class="mb-2">2. Sinkron Jaringan</h5>
                                <p class="text-muted small">Mengambil data IP Pool dan Address List dari MikroTik.</p>
                                <button class="btn btn-primary w-100 btn-sync" data-type="jaringan" disabled>
                                    <i class="mdi mdi-sync me-1"></i> Mulai Sinkron
                                </button>
                                <div class="sync-status mt-3 d-none">
                                    <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                                    <span class="small fw-bold">Memproses...</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Paket -->
                    <div class="col-md-3">
                        <div class="card border shadow-none h-100 sync-card" id="card-paket">
                            <div class="card-body text-center p-4">
                                <div class="avatar avatar-lg mx-auto mb-3">
                                    <span class="avatar-initial rounded-circle bg-label-warning"><i class="mdi mdi-package-variant mdi-24px"></i></span>
                                </div>
                                <h5 class="mb-2">3. Sinkron Paket</h5>
                                <p class="text-muted small mb-1">Semua PPP Profile MikroTik akan disinkron.</p>
                                <p class="text-muted small">Kategori untuk <b>paket baru</b> (paket lama tetap di kategorinya, profil bernama "gratis" otomatis ke kategori Gratis):</p>
                                
                                <select id="category-select" class="form-select form-select-sm mb-3 border-warning" disabled>
                                    @foreach($kategoris as $k)
                                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                                    @endforeach
                                </select>

                                <button class="btn btn-warning w-100 btn-sync" data-type="paket" disabled>
                                    <i class="mdi mdi-sync me-1"></i> Mulai Sinkron
                                </button>
                                <div class="sync-status mt-3 d-none">
                                    <div class="spinner-border spinner-border-sm text-warning me-2" role="status"></div>
                                    <span class="small fw-bold">Memproses...</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 4: Pelanggan -->
                    <div class="col-md-3">
                        <div class="card border shadow-none h-100 sync-card" id="card-pelanggan">
                            <div class="card-body text-center p-4">
                                <div class="avatar avatar-lg mx-auto mb-3">
                                    <span class="avatar-initial rounded-circle bg-label-success"><i class="mdi mdi-account-group mdi-24px"></i></span>
                                </div>
                                <h5 class="mb-2">4. Sinkron Pelanggan</h5>
                                <p class="text-muted small">Pilih secret yang disinkron, cek paket yang belum cocok / masih Rp 0, dan pelanggan yang secret-nya sudah tidak ada di router.</p>
                                <a href="{{ route('mikrotik.sync-customers') }}" class="btn btn-success w-100 disabled" id="link-sync-pelanggan" aria-disabled="true" tabindex="-1">
                                    <i class="mdi mdi-arrow-right-circle me-1"></i> Buka Sinkron Pelanggan
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-5 p-3 bg-light rounded border border-dashed">
                    <h6 class="fw-bold mb-3"><i class="mdi mdi-history me-2"></i>Log Aktivitas Terakhir</h6>
                    <div id="sync-logs" class="small text-muted" style="max-height: 150px; overflow-y: auto;">
                        <div class="mb-1 text-primary">[INFO] Sistem siap untuk sinkronisasi.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('vendor-script')
<script src="{{asset('assets/vendor/libs/sweetalert2/sweetalert2.js')}}"></script>
@endsection

@section('page-script')
<script>
$(function() {
    const logs = $('#sync-logs');
    
    function addLog(msg, type = 'info') {
        const time = new Date().toLocaleTimeString();
        const color = type === 'success' ? 'text-success' : (type === 'error' ? 'text-danger' : 'text-primary');
        logs.prepend(`<div class="mb-1 ${color}">[${time}] ${escHtml(msg)}</div>`);
    }

    // Ganti router: sinkron kategori/jaringan/paket harus diulang untuk router yang baru
    $('#mikrotik-select').on('change', function() {
        $('.sync-card').removeClass('bg-label-success border-success');
        $('[data-type="kategori"]').prop('disabled', false).html('<i class="mdi mdi-check-circle-outline me-1"></i> Verifikasi Data');
        $('[data-type="jaringan"], [data-type="paket"]').prop('disabled', true).html('<i class="mdi mdi-sync me-1"></i> Mulai Sinkron');
        $('#category-select').prop('disabled', true);
        $('#link-sync-pelanggan').addClass('disabled').attr({ 'aria-disabled': 'true', tabindex: '-1' });
        addLog('Router diganti, mulai lagi dari langkah 1.', 'info');
    });

    $('#link-sync-pelanggan').on('click', function(e) {
        // .disabled hanya mematikan klik mouse; Enter dari keyboard tetap harus ditolak
        if ($(this).hasClass('disabled')) { e.preventDefault(); return; }
        this.href = "{{ route('mikrotik.sync-customers') }}?mikrotik=" + encodeURIComponent($('#mikrotik-select').val());
    });

    $('.btn-sync').on('click', function() {
        const btn = $(this);
        const type = btn.data('type');
        const idMikrotik = $('#mikrotik-select').val();
        const idKategori = $('#category-select').val(); // Ambil kategori yang dipilih
        const card = btn.closest('.sync-card');
        const status = card.find('.sync-status');

        btn.prop('disabled', true);
        status.removeClass('d-none');
        addLog(`Memulai sinkronisasi ${type}...`, 'info');

        $.ajax({
            url: `/settings/sync/${type}`,
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                id_mikrotik: idMikrotik,
                id_kategori: idKategori // Kirim ke server
            },
            success: function(res) {
                status.addClass('d-none');
                // Router diganti saat permintaan berjalan: hasil router lama jangan membuka langkah berikutnya
                if (idMikrotik !== $('#mikrotik-select').val()) return;
                if (res.status) {
                    addLog(res.message, 'success');
                    card.addClass('bg-label-success border-success');
                    btn.html('<i class="mdi mdi-check-circle me-1"></i> Selesai');
                    
                    // Enable next step & populate dropdown if needed
                    if (type === 'kategori') {
                        const select = $('#category-select');
                        select.empty().prop('disabled', false);
                        if (res.data && res.data.length > 0) {
                            res.data.forEach(item => {
                                select.append(new Option(item.nama, item.id));
                            });
                        }
                        $('[data-type="jaringan"]').prop('disabled', false);
                    } else if (type === 'jaringan') {
                        $('[data-type="paket"]').prop('disabled', false);
                    } else if (type === 'paket') {
                        $('#link-sync-pelanggan').removeClass('disabled').attr({ 'aria-disabled': 'false', tabindex: '0' });
                        // Paket baru masih Rp 0: wajib diatur dulu, kalau tidak pelanggannya dilewati saat generate tagihan
                        if (res.message.includes('PERHATIAN')) {
                            Swal.fire({ icon: 'warning', title: 'Atur harga paket baru', text: res.message });
                        }
                    }
                } else {
                    handleSyncError(res.message, btn, status, null);
                }
            },
            error: function(xhr) {
                handleSyncError(xhr.responseJSON?.message || 'Gagal', btn, status, null);
            }
        });
    });

    function handleSyncError(msg, btn, status, progressContainer) {
        status.addClass('d-none');
        if (progressContainer) progressContainer.addClass('d-none');
        btn.prop('disabled', false).html('<i class="mdi mdi-sync me-1"></i> Mulai Sinkron');
        addLog(`ERROR: ${msg}`, 'error');
        Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
    }
});
</script>

<style>
.sync-card {
    transition: all 0.3s ease;
}
.sync-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1) !important;
}
</style>
@endsection
