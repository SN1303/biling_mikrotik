@extends('layouts/layoutMaster')

@section('title', 'Sinkron MikroTik')

@section('vendor-style')
<link rel="stylesheet" href="{{asset('assets/vendor/libs/animate-css/animate.css')}}" />
<link rel="stylesheet" href="{{asset('assets/vendor/libs/sweetalert2/sweetalert2.css')}}" />
<style>
  .sync-stat .num { font-size: 1.6rem; font-weight: 600; line-height: 1.1; }
  .sync-bar { position: sticky; bottom: 0; z-index: 5; }
  .sync-item { border: 1px solid rgba(0,0,0,.08); border-radius: .5rem; padding: .65rem .8rem; }
  .sync-item.is-off { opacity: .6; }
  .sync-pill.active { box-shadow: 0 2px 8px rgba(0,0,0,.15); }
  .sync-mono { font-family: var(--bs-font-monospace, monospace); word-break: break-all; }
</style>
@endsection

@section('content')
<div class="row">
  <div class="col-12">

    {{-- Header: pilih router + ambil data --}}
    <div class="card mb-4">
      <div class="card-body">
        <div class="d-flex align-items-center mb-3">
          <span class="avatar-initial rounded bg-label-primary p-2 me-3"><i class="mdi mdi-sync-circle mdi-24px"></i></span>
          <div>
            <h5 class="mb-0">Sinkron MikroTik</h5>
            <small class="text-muted">Samakan data aplikasi dengan isi router.</small>
          </div>
        </div>
        @if($mikrotiks->isEmpty())
          <div class="alert alert-warning mb-0"><i class="mdi mdi-alert-outline me-1"></i>Belum ada router aktif.</div>
        @else
          <div class="row g-3 align-items-end">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold" for="sel-router">Router</label>
              <select id="sel-router" class="form-select">
                @foreach($mikrotiks as $m)
                  <option value="{{ $m->id }}">{{ $m->nama }} ({{ $m->ip }})</option>
                @endforeach
              </select>
            </div>
            <div class="col-12 col-md-6">
              <button type="button" id="btn-tarik" class="btn btn-primary w-100 w-md-auto">
                <i class="mdi mdi-cloud-download-outline me-1"></i>Ambil Data dari Router
              </button>
              <div class="form-text mt-1">Hanya membaca, belum mengubah apa pun.</div>
            </div>
          </div>
        @endif
      </div>
    </div>

    {{-- Hasil (diisi JS) --}}
    <div id="area-loading" class="card mb-4 d-none">
      <div class="card-body text-center py-5">
        <div class="spinner-border text-primary" role="status"></div>
        <p class="mt-3 mb-0 text-muted" id="loading-text">Mengambil data dari router...</p>
      </div>
    </div>

    <div id="area-hasil" class="d-none">
      <div id="banner-peringatan"></div>
      <div id="kartu-angka" class="row row-cols-2 row-cols-md-4 g-3 mb-4"></div>

      <div id="sec-perhatian" class="card mb-4 border-warning d-none">
        <div class="card-header bg-label-warning py-3">
          <h6 class="mb-0"><i class="mdi mdi-alert-circle-outline me-1"></i>Perlu perhatian</h6>
        </div>
        <div class="card-body" id="isi-perhatian"></div>
      </div>

      <div class="accordion mb-4" id="acc-sync"></div>

      <div class="card mb-4">
        <div class="card-body py-2">
          <a class="text-body d-flex justify-content-between align-items-center" data-bs-toggle="collapse" href="#kol-lanjutan" role="button" aria-expanded="false" aria-controls="kol-lanjutan">
            <span><i class="mdi mdi-cog-outline me-1"></i>Pengaturan lanjutan</span>
            <i class="mdi mdi-chevron-down"></i>
          </a>
          <div class="collapse pt-3" id="kol-lanjutan">
            <label class="form-label" for="sel-kat-default">Kategori bawaan paket</label>
            <select id="sel-kat-default" class="form-select"></select>
            <div class="form-text">Dipakai bila kategori umum belum ada. Biasanya tidak perlu diubah.</div>
          </div>
        </div>
      </div>

      <div class="sync-bar">
        <div class="card shadow border">
          <div class="card-body py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
              <div class="fw-semibold" id="bar-ringkas">Dipilih: 0 pelanggan, 0 paket</div>
              <div class="small text-danger d-none" id="bar-alasan"></div>
            </div>
            <button type="button" id="btn-terapkan" class="btn btn-success">
              <i class="mdi mdi-check-all me-1"></i>Terapkan ke Aplikasi
            </button>
          </div>
        </div>
      </div>
    </div>

    <div id="area-menerapkan" class="card mb-4 d-none">
      <div class="card-body text-center py-5">
        <div class="spinner-border text-success" role="status"></div>
        <h6 class="mt-3 mb-1">Menerapkan...</h6>
        <p class="mb-0 text-muted">Jangan tutup halaman ini sampai selesai.</p>
      </div>
    </div>

    <div id="area-laporan" class="d-none"></div>

  </div>
</div>
@endsection

@section('vendor-script')
<script src="{{asset('assets/vendor/libs/sweetalert2/sweetalert2.js')}}"></script>
@endsection

@section('page-script')
<script>
$(function () {
  const URL_TARIK = @json(route('settings.sync.tarik'));
  const URL_TERAPKAN = @json(route('settings.sync.terapkan'));
  const CSRF = '{{ csrf_token() }}';
  const KATEGORI = @json($kategoris->map(fn ($k) => ['id' => $k->id, 'nama' => $k->nama])->values());

  const LABEL = {
    baru: ['Baru', 'bg-label-success'],
    pindah_paket: ['Pindah paket', 'bg-label-info'],
    isolir: ['Diisolir', 'bg-label-warning'],
    buka_isolir: ['Isolir dibuka', 'bg-label-success'],
    dimatikan: ['Dimatikan di router', 'bg-label-secondary'],
    dihidupkan: ['Dihidupkan', 'bg-label-success'],
    tanpa_paket: ['Tanpa paket', 'bg-label-danger'],
    paket_dipertahankan: ['Paket lama dipertahankan', 'bg-label-secondary'],
    data_akun: ['Password/data akun berubah', 'bg-label-primary'],
  };
  const LABEL_FIELD = { speed_limit: 'Kecepatan', kode: 'Kode', ip_pool: 'Daftar IP (pool)', nama: 'Nama' };

  let snap = null;         // respons tarik (token tidak pernah ditampilkan)
  let idRouter = null;
  let busy = false;        // sedang menerapkan
  let filter = 'all';
  const selPel = new Set();
  const selPool = new Set();
  const selList = new Set();
  let paketBaru = {};      // profile -> {on, harga, kat}
  let lastReport = '';

  const E = (s) => escHtml(s === null || s === undefined ? '' : String(s));
  const rp = (n) => (n === null || n === undefined) ? '-' : 'Rp ' + Number(n).toLocaleString('id-ID');
  const isGratisId = (id) => KATEGORI.some(k => String(k.id) === String(id) && /gratis/i.test(k.nama));
  const gratisId = () => (snap && snap.kategori && snap.kategori.gratis_id) || (KATEGORI.find(k => /gratis/i.test(k.nama)) || {}).id || null;

  window.addEventListener('beforeunload', function (e) {
    if (busy) { e.preventDefault(); e.returnValue = ''; }
  });

  function pesanError(xhr, fallback) {
    if (xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
    if (xhr.status === 0) return 'Tidak bisa terhubung ke server. Periksa koneksi internet lalu coba lagi.';
    if (xhr.status === 419) return 'Sesi habis. Muat ulang halaman lalu coba lagi.';
    return fallback;
  }

  // ---------- Tarik ----------
  function tarik() {
    idRouter = $('#sel-router').val();
    if (!idRouter) return;
    $('#btn-tarik').prop('disabled', true);
    $('#area-hasil, #area-laporan').addClass('d-none');
    $('#area-loading').removeClass('d-none');
    $.ajax({
      url: URL_TARIK, method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF },
      data: { id_mikrotik: idRouter },
    }).done(function (res) {
      snap = res;
      initState();
      render();
      $('#area-hasil').removeClass('d-none');
    }).fail(function (xhr) {
      Swal.fire({
        icon: 'error', title: 'Gagal mengambil data',
        text: pesanError(xhr, 'Router tidak bisa dibaca. Coba lagi.'),
        buttonsStyling: false, customClass: { confirmButton: 'btn btn-primary' },
      });
    }).always(function () {
      $('#area-loading').addClass('d-none');
      $('#btn-tarik').prop('disabled', false);
    });
  }

  function initState() {
    selPel.clear(); selPool.clear(); selList.clear(); filter = 'all';
    snap.pelanggan.items.forEach(p => { if (p.pilih_default && !p.konflik) selPel.add(p.name); });
    (snap.jaringan.pool_baru || []).forEach(p => selPool.add(p.name));
    (snap.jaringan.pool_berubah || []).forEach(p => selPool.add(p.name));
    (snap.jaringan.list_baru || []).forEach(n => selList.add(n));
    paketBaru = {};
    snap.paket.baru.forEach(p => { paketBaru[p.profile] = { on: true, harga: '', kat: p.kategori_saran_id || snap.kategori.default_id || '' }; });
    const $d = $('#sel-kat-default').empty();
    KATEGORI.forEach(k => $d.append(new Option(k.nama, k.id)));
    if (snap.kategori.default_id) $d.val(String(snap.kategori.default_id));
  }

  // ---------- Render ----------
  const isPerhatian = (p) => p.konflik || p.perubahan.includes('tanpa_paket') || (p.status === 'existing' && p.perubahan.includes('pindah_paket'));

  function render() {
    renderBanner();
    renderKartu();
    renderPerhatian();
    renderAccordion();
    updateBar();
  }

  function renderBanner() {
    const w = (snap.peringatan || []).slice();
    let h = '';
    if (snap.kategori.akan_buat_umum) w.push('Kategori "UMUM" belum ada dan akan dibuat otomatis.');
    if (w.length) {
      h = '<div class="alert alert-warning"><i class="mdi mdi-alert-outline me-1"></i><ul class="mb-0 ps-3">' +
        w.map(x => '<li>' + E(x) + '</li>').join('') + '</ul></div>';
    }
    h += '<p class="small text-muted mb-3">Data diambil ' + E(snap.diambil_at) + ' dari router ' + E(snap.router.nama) + '.</p>';
    $('#banner-peringatan').html(h);
  }

  function renderKartu() {
    const items = snap.pelanggan.items;
    const baru = items.filter(p => p.status === 'new').length;
    const upd = items.length - baru;
    const perhatian = snap.paket.baru.length + snap.paket.harga_nol.length + snap.paket.ambigu.length + items.filter(isPerhatian).length;
    const k = (judul, n, warna, ikon) =>
      '<div class="col"><div class="card h-100 sync-stat"><div class="card-body py-3 d-flex align-items-center">' +
      '<span class="avatar-initial rounded bg-label-' + warna + ' p-2 me-3"><i class="mdi ' + ikon + ' mdi-20px"></i></span>' +
      '<div><div class="num">' + E(n) + '</div><div class="small text-muted">' + judul + '</div></div></div></div></div>';
    $('#kartu-angka').html(
      k('Paket baru', snap.paket.baru.length, 'primary', 'mdi-package-variant-closed-plus') +
      k('Pelanggan baru', baru, 'success', 'mdi-account-plus-outline') +
      k('Pelanggan diperbarui', upd, 'info', 'mdi-account-sync-outline') +
      k('Perlu perhatian', perhatian, perhatian ? 'warning' : 'secondary', 'mdi-alert-circle-outline')
    );
  }

  function katOptions(sel) {
    return KATEGORI.map(k => '<option value="' + E(k.id) + '"' + (String(k.id) === String(sel) ? ' selected' : '') + '>' + E(k.nama) + '</option>').join('');
  }

  function paketBaruRow(p) {
    const s = paketBaru[p.profile];
    const id = 'pb-' + btoa(unescape(encodeURIComponent(p.profile))).replace(/[^A-Za-z0-9]/g, '');
    return '<div class="sync-item mb-2 pb-row' + (s.on ? '' : ' is-off') + '" data-profile="' + E(p.profile) + '">' +
      '<div class="d-flex align-items-start gap-2">' +
        '<input class="form-check-input mt-1 pb-on" type="checkbox" id="' + id + '"' + (s.on ? ' checked' : '') + '>' +
        '<label class="flex-grow-1" for="' + id + '"><span class="fw-semibold">' + E(p.profile) + '</span> <span class="badge bg-label-primary">Paket baru</span>' +
          '<div class="small text-muted">Kecepatan ' + E(p.speed_limit || '-') + ' &middot; dipakai ' + E(p.dipakai) + ' akun</div></label>' +
      '</div>' +
      '<div class="row g-2 mt-1">' +
        '<div class="col-12 col-md-5"><div class="input-group input-group-sm"><span class="input-group-text">Rp</span>' +
          '<input type="number" min="0" max="100000000" inputmode="numeric" class="form-control pb-harga" placeholder="Harga per bulan" aria-label="Harga ' + E(p.profile) + '" value="' + E(s.harga) + '">' +
          '<button type="button" class="btn btn-outline-secondary pb-gratis"' + (gratisId() ? '' : ' disabled') + '>Gratis</button></div></div>' +
        '<div class="col-12 col-md-4"><select class="form-select form-select-sm pb-kat" aria-label="Kategori ' + E(p.profile) + '">' + katOptions(s.kat) + '</select></div>' +
      '</div></div>';
  }

  function pelRow(p) {
    const on = selPel.has(p.name);
    const badges = p.perubahan.map(c => { const l = LABEL[c] || [c, 'bg-label-secondary']; return '<span class="badge ' + l[1] + ' me-1">' + E(l[0]) + '</span>'; }).join('');
    let paket = '';
    if (p.paket_baru || p.paket_sekarang) {
      const lama = p.paket_sekarang ? E(p.paket_sekarang.nama) + ' (' + rp(p.paket_sekarang.price) + ')' : 'tanpa paket';
      const bn = p.paket_baru ? E(p.paket_baru.nama) + (p.paket_baru.akan_dibuat ? ' (paket baru)' : (p.paket_baru.price !== null ? ' (' + rp(p.paket_baru.price) + ')' : '')) : null;
      paket = p.perubahan.includes('pindah_paket') && bn ? lama + ' &rarr; ' + bn : (p.paket_sekarang ? lama : (bn || lama));
    }
    let extra = '';
    if (p.tagihan_bulan_ini) extra += '<div class="small text-warning mt-1"><i class="mdi mdi-information-outline me-1"></i>Tagihan bulan ini tetap harga lama.</div>';
    if (p.konflik) extra += '<div class="small text-danger mt-1"><i class="mdi mdi-lock-outline me-1"></i>Sudah dipakai router lain, tidak bisa dipilih.</div>';
    return '<div class="sync-item mb-2 pel-row' + (on ? '' : ' is-off') + '">' +
      '<div class="d-flex align-items-start gap-2">' +
        '<input class="form-check-input mt-1 pel-cb" type="checkbox" data-name="' + E(p.name) + '" aria-label="Pilih ' + E(p.name) + '"' + (on ? ' checked' : '') + (p.konflik ? ' disabled' : '') + '>' +
        '<div class="flex-grow-1 min-w-0">' +
          '<div class="fw-semibold sync-mono">' + E(p.name) + (p.nama_pelanggan ? ' <span class="fw-normal text-muted">&middot; ' + E(p.nama_pelanggan) + '</span>' : '') + '</div>' +
          '<div class="small text-muted">Paket di router: ' + E(p.profile || '-') + (p.ip ? ' &middot; IP ' + E(p.ip) : '') + '</div>' +
          (paket ? '<div class="small">' + paket + '</div>' : '') +
          '<div class="mt-1">' + badges + '</div>' + extra +
        '</div></div></div>';
  }

  function renderPerhatian() {
    const s = snap.paket, items = snap.pelanggan.items.filter(isPerhatian);
    let h = '';
    if (s.baru.length) {
      h += '<h6 class="mb-1">Paket baru: isi harga</h6><p class="small text-muted">Paket yang tidak dicentang tidak dibuat. Pelanggannya tetap disinkron tanpa paket.</p>' + s.baru.map(paketBaruRow).join('');
    }
    if (s.harga_nol.length) {
      h += '<h6 class="mt-3 mb-1">Paket masih Rp 0</h6><p class="small text-muted">Pelanggan paket ini dilewati saat buat tagihan. Atur harganya di menu Paket.</p><ul class="mb-0">' +
        s.harga_nol.map(p => '<li>' + E(p.nama) + ' <span class="text-muted">(dipakai ' + E(p.dipakai) + ' pelanggan)</span></li>').join('') + '</ul>';
    }
    if (s.ambigu.length) {
      h += '<h6 class="mt-3 mb-1">Paket kembar</h6><p class="small text-muted">Lebih dari satu paket cocok dengan paket router ini. Rapikan di menu Paket.</p><ul class="mb-0">' +
        s.ambigu.map(p => '<li><span class="sync-mono">' + E(p.profile) + '</span> <span class="text-muted">(paket nomor ' + p.ids.map(E).join(', ') + ')</span></li>').join('') + '</ul>';
    }
    if (items.length) {
      h += '<h6 class="mt-3 mb-2">Pelanggan perlu dicek (' + items.length + ')</h6><div id="list-perhatian">' + items.map(pelRow).join('') + '</div>';
    }
    $('#isi-perhatian').html(h);
    $('#sec-perhatian').toggleClass('d-none', !h);
  }

  function accItem(id, judul, badge, body, open) {
    return '<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button' + (open ? '' : ' collapsed') + '" type="button" data-bs-toggle="collapse" data-bs-target="#' + id + '" aria-expanded="' + (open ? 'true' : 'false') + '">' +
      judul + ' <span class="badge bg-label-secondary ms-2">' + badge + '</span></button></h2>' +
      '<div id="' + id + '" class="accordion-collapse collapse' + (open ? ' show' : '') + '" data-bs-parent="#acc-sync"><div class="accordion-body">' + body + '</div></div></div>';
  }

  function renderAccordion() {
    const s = snap.paket, j = snap.jaringan;
    let h = '';
    if (s.berubah.length) {
      const b = s.berubah.map(p => {
        const det = Object.keys(p.perubahan).map(f => '<div class="small">' + E(LABEL_FIELD[f] || f) + ': <span class="text-muted">' + E(p.perubahan[f][0] || '-') + '</span> &rarr; <b>' + E(p.perubahan[f][1] || '-') + '</b></div>').join('');
        return '<div class="sync-item mb-2"><div class="fw-semibold">' + E(p.nama) + '</div>' + det + '</div>';
      }).join('');
      h += accItem('acc-paket', 'Paket', s.berubah.length + ' berubah', '<p class="small text-muted">Perubahan teknis paket ini ikut diterapkan otomatis.</p>' + b, false);
    }
    const rest = snap.pelanggan.items.filter(p => !isPerhatian(p));
    if (rest.length || snap.pelanggan.sama) {
      let b = '<div class="d-flex flex-wrap gap-2 mb-3" id="pel-filter">' +
        [['all', 'Semua'], ['new', 'Baru'], ['existing', 'Diperbarui'], ['off', 'Dimatikan']].map(f =>
          '<button type="button" class="btn btn-sm btn-outline-secondary sync-pill' + (filter === f[0] ? ' active' : '') + '" data-f="' + f[0] + '">' + f[1] + '</button>').join('') +
        '</div>' +
        '<div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="pel-all"><label class="form-check-label" for="pel-all">Pilih semua yang tampil</label></div>' +
        '<div id="pel-list"></div>' +
        '<p class="small text-muted mt-2 mb-0">' + E(snap.pelanggan.sama) + ' pelanggan sudah sama dengan router.</p>';
      h += accItem('acc-pel', 'Pelanggan', rest.length + ' berubah', b, rest.length > 0);
    }
    const nJ = (j.pool_baru || []).length + (j.pool_berubah || []).length + (j.list_baru || []).length;
    if (nJ) {
      let nCb = 0; // id berbasis urutan: nama pool bisa bentrok setelah karakter diganti
      const cb = (kind, name, label) => { const id = 'net-cb-' + (nCb++); return '<div class="form-check mb-1"><input class="form-check-input net-cb" type="checkbox" data-kind="' + kind + '" data-name="' + E(name) + '" id="' + id + '" checked>' +
        '<label class="form-check-label" for="' + id + '">' + label + '</label></div>'; };
      let b = '';
      (j.pool_baru || []).forEach(p => { b += cb('pool', p.name, '<span class="sync-mono">' + E(p.name) + '</span> <span class="badge bg-label-success">Baru</span> <span class="small text-muted">' + E(p.ranges) + '</span>'); });
      (j.pool_berubah || []).forEach(p => { b += cb('pool', p.name, '<span class="sync-mono">' + E(p.name) + '</span> <span class="badge bg-label-info">Berubah</span> <span class="small text-muted">' + E(p.ranges_lama) + ' &rarr; ' + E(p.ranges_baru) + '</span>'); });
      (j.list_baru || []).forEach(n => { b += cb('list', n, '<span class="sync-mono">' + E(n) + '</span> <span class="badge bg-label-success">Daftar IP baru</span>'); });
      h += accItem('acc-net', 'Daftar IP', nJ + ' berubah', b, false);
    }
    if ((snap.orphan || []).length) {
      const b = '<p class="small text-muted">Ada di aplikasi, tidak ada di router. Hanya info, tidak diubah.</p><ul class="mb-0">' +
        snap.orphan.map(o => '<li><span class="sync-mono">' + E(o.name) + '</span>' + (o.nama_pelanggan ? ' <span class="text-muted">&middot; ' + E(o.nama_pelanggan) + '</span>' : '') + '</li>').join('') + '</ul>';
      h += accItem('acc-orphan', 'Ada di aplikasi, tidak ada di router', snap.orphan.length, b, false);
    }
    $('#acc-sync').html(h || '<div class="alert alert-success mb-0"><i class="mdi mdi-check-circle-outline me-1"></i>Semua sudah sama dengan router. Tidak ada yang perlu diterapkan.</div>');
    renderPelList();
  }

  function renderPelList() {
    const rest = snap.pelanggan.items.filter(p => !isPerhatian(p)).filter(p =>
      filter === 'all' ? true : filter === 'off' ? p.perubahan.includes('dimatikan') : p.status === filter);
    $('#pel-list').html(rest.length ? rest.map(pelRow).join('') : '<p class="text-muted small mb-0">Tidak ada data untuk filter ini.</p>');
    $('#pel-all').prop('checked', rest.length > 0 && rest.every(p => selPel.has(p.name)));
    $('#pel-filter .sync-pill').each(function () { $(this).toggleClass('active', $(this).data('f') === filter); });
  }

  // ---------- Hitung & validasi ----------
  function alasanBlokir() {
    for (const p of snap.paket.baru) {
      const s = paketBaru[p.profile];
      if (!s.on) continue;
      if (s.harga === '' || !Number.isInteger(Number(s.harga)) || Number(s.harga) < 0) return 'Isi harga paket ' + p.profile + ' (atau hilangkan centangnya).';
      if (Number(s.harga) === 0 && !isGratisId(s.kat)) return 'Paket ' + p.profile + ' harga 0: pilih kategori Gratis (tombol Gratis) atau isi harga.';
      if (!s.kat) return 'Pilih kategori untuk paket ' + p.profile + '.';
    }
    return '';
  }

  const nPaketDipilih = () => snap.paket.baru.filter(p => paketBaru[p.profile].on).length;

  function updateBar() {
    if (!snap) return;
    const alasan = alasanBlokir();
    // Perubahan teknis paket lama (kecepatan/kode) ikut diterapkan walau tidak ada yang dicentang
    const total = selPel.size + nPaketDipilih() + selPool.size + selList.size + snap.paket.berubah.length;
    $('#bar-ringkas').text('Dipilih: ' + selPel.size + ' pelanggan, ' + nPaketDipilih() + ' paket');
    $('#bar-alasan').toggleClass('d-none', !alasan).text(alasan);
    $('#btn-terapkan').prop('disabled', !!alasan || busy || total === 0);
  }

  function syncCb(name, on) {
    $('.pel-cb').filter(function () { return $(this).attr('data-name') === name; }).prop('checked', on)
      .closest('.pel-row').toggleClass('is-off', !on);
  }

  // ---------- Event ----------
  $('#btn-tarik').on('click', tarik);

  $(document).on('change', '.pel-cb', function () {
    const n = $(this).attr('data-name'), on = $(this).is(':checked');
    on ? selPel.add(n) : selPel.delete(n);
    syncCb(n, on);
    $('#pel-all').prop('checked', $('#pel-list .pel-cb:not(:disabled)').length > 0 && $('#pel-list .pel-cb:not(:disabled):not(:checked)').length === 0);
    updateBar();
  });
  $(document).on('change', '#pel-all', function () {
    const on = $(this).is(':checked');
    $('#pel-list .pel-cb:not(:disabled)').each(function () {
      const n = $(this).attr('data-name');
      on ? selPel.add(n) : selPel.delete(n);
      syncCb(n, on);
    });
    updateBar();
  });
  $(document).on('click', '#pel-filter .sync-pill', function () { filter = $(this).data('f'); renderPelList(); });
  $(document).on('change', '.net-cb', function () {
    const set = $(this).attr('data-kind') === 'pool' ? selPool : selList, n = $(this).attr('data-name');
    $(this).is(':checked') ? set.add(n) : set.delete(n);
    updateBar();
  });

  function rowState($el) { return paketBaru[$el.closest('.pb-row').attr('data-profile')]; }
  $(document).on('change', '.pb-on', function () {
    rowState($(this)).on = $(this).is(':checked');
    $(this).closest('.pb-row').toggleClass('is-off', !$(this).is(':checked'));
    updateBar();
  });
  $(document).on('input', '.pb-harga', function () { rowState($(this)).harga = $(this).val(); updateBar(); });
  $(document).on('change', '.pb-kat', function () { rowState($(this)).kat = $(this).val(); updateBar(); });
  $(document).on('click', '.pb-gratis', function () {
    const st = rowState($(this)), row = $(this).closest('.pb-row');
    st.harga = '0'; st.kat = String(gratisId());
    row.find('.pb-harga').val('0');
    row.find('.pb-kat').val(st.kat);
    updateBar();
  });

  // ---------- Terapkan ----------
  function payload() {
    return {
      token: snap.token,
      id_mikrotik: Number(idRouter),
      kategori_default_id: $('#sel-kat-default').val() ? Number($('#sel-kat-default').val()) : null,
      paket: snap.paket.baru.filter(p => paketBaru[p.profile].on).map(p => ({ profile: p.profile, harga: Number(paketBaru[p.profile].harga), id_kategori: Number(paketBaru[p.profile].kat) })),
      pool: Array.from(selPool),
      address_list: Array.from(selList),
      pelanggan: Array.from(selPel),
    };
  }

  $('#btn-terapkan').on('click', function () {
    if (!snap || busy || alasanBlokir()) return;
    // Ejaan profile di akun bisa beda huruf dengan daftar paket baru; pelanggan lama tetap memakai paket lamanya
    const paketBaruDari = (nama) => { const b = snap.paket.baru.find(x => x.profile.toLowerCase() === String(nama).toLowerCase()); return b ? paketBaru[b.profile] : null; };
    const tanpaPaket = snap.pelanggan.items.filter(p => selPel.has(p.name) && p.status === 'new' && p.paket_baru && p.paket_baru.akan_dibuat && !(paketBaruDari(p.paket_baru.nama) || {}).on).length;
    const baru = snap.pelanggan.items.filter(p => selPel.has(p.name) && p.status === 'new').length;
    const upd = selPel.size - baru;
    let html = '<div class="text-start"><ul class="mb-2">' +
      '<li>' + baru + ' pelanggan baru dibuat</li>' +
      '<li>' + upd + ' pelanggan diperbarui</li>' +
      '<li>' + nPaketDipilih() + ' paket baru dibuat</li>' +
      '<li>' + (selPool.size + selList.size) + ' Daftar IP diperbarui</li></ul>';
    if (tanpaPaket) html += '<div class="alert alert-warning py-2 mb-2">' + tanpaPaket + ' pelanggan akan dibuat tanpa paket karena paket barunya tidak dicentang.</div>';
    html += '<p class="small text-muted mb-0">Tagihan yang sudah terbit tidak diubah.</p></div>';
    Swal.fire({
      icon: 'question', title: 'Terapkan ke aplikasi?', html: html,
      showCancelButton: true, confirmButtonText: 'Ya, Terapkan', cancelButtonText: 'Periksa Lagi',
      buttonsStyling: false, customClass: { confirmButton: 'btn btn-primary me-2', cancelButton: 'btn btn-outline-secondary' },
    }).then(function (r) { if (r.isConfirmed) terapkan(); });
  });

  function terapkan() {
    busy = true;
    $('#area-hasil').addClass('d-none');
    $('#area-menerapkan').removeClass('d-none');
    $('#btn-tarik').prop('disabled', true);
    $.ajax({
      url: URL_TERAPKAN, method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF },
      contentType: 'application/json', data: JSON.stringify(payload()),
    }).done(function (res) {
      busy = false;
      snap = null;
      $('#area-menerapkan').addClass('d-none');
      renderLaporan(res.laporan);
    }).fail(function (xhr) {
      busy = false;
      $('#area-menerapkan').addClass('d-none');
      $('#area-hasil').removeClass('d-none');
      const pesan = pesanError(xhr, 'Penerapan gagal. Periksa data lalu coba lagi.');
      if (xhr.status === 410) {
        snap = null;
        $('#area-hasil').addClass('d-none');
        Swal.fire({
          icon: 'warning', title: 'Data kedaluwarsa', text: pesan,
          showCancelButton: true, confirmButtonText: 'Ambil Data Lagi', cancelButtonText: 'Tutup',
          buttonsStyling: false, customClass: { confirmButton: 'btn btn-primary me-2', cancelButton: 'btn btn-outline-secondary' },
        }).then(function (r) { if (r.isConfirmed) tarik(); });
      } else {
        Swal.fire({
          icon: xhr.status === 409 ? 'warning' : 'error', title: xhr.status === 409 ? 'Belum bisa diterapkan' : 'Gagal menerapkan', text: pesan,
          buttonsStyling: false, customClass: { confirmButton: 'btn btn-primary' },
        });
      }
    }).always(function () {
      $('#btn-tarik').prop('disabled', false);
      updateBar();
    });
  }

  // ---------- Laporan ----------
  function renderLaporan(l) {
    const pl = l.pelanggan || {};
    const gagal = (pl.failed || 0) > 0, warn = (pl.warnings || []).length > 0 || (l.tanpa_paket_setelah || 0) > 0;
    const warna = gagal ? 'danger' : (warn ? 'warning' : 'success');
    const ikon = gagal ? 'mdi-alert-circle-outline' : (warn ? 'mdi-alert-outline' : 'mdi-check-circle-outline');
    const judul = gagal ? 'Selesai, ada yang gagal' : (warn ? 'Selesai dengan catatan' : 'Selesai tanpa masalah');
    const dibuat = (l.paket && l.paket.dibuat) || [];
    const baris = [
      judul,
      'Diambil: ' + l.diambil_at,
      'Pelanggan baru dibuat: ' + (pl.created || 0),
      'Pelanggan diperbarui: ' + (pl.updated || 0),
      'Pelanggan gagal: ' + (pl.failed || 0),
      'Paket baru dibuat: ' + dibuat.length + (dibuat.length ? ' (' + dibuat.join(', ') + ')' : ''),
      'Paket diperbarui: ' + ((l.paket && l.paket.diperbarui) || 0),
      'Daftar IP (pool): ' + (l.pool || 0) + ', Daftar IP (list): ' + (l.address_list || 0),
      'Kategori UMUM dibuat: ' + (l.kategori_umum_dibuat ? 'ya' : 'tidak'),
      'Pelanggan tanpa paket: ' + (l.tanpa_paket_setelah || 0),
    ];
    (pl.errors || []).forEach(x => baris.push('GAGAL: ' + x));
    (pl.warnings || []).forEach(x => baris.push('CATATAN: ' + x));
    lastReport = baris.join('\n');

    const li = (arr, cls) => arr.length ? '<ul class="' + cls + ' mb-2">' + arr.map(x => '<li>' + E(x) + '</li>').join('') + '</ul>' : '';
    const stat = (judul, n) => '<div class="col"><div class="border rounded p-2 text-center"><div class="fs-4 fw-semibold">' + E(n) + '</div><div class="small text-muted">' + judul + '</div></div></div>';
    $('#area-laporan').html(
      '<div class="card border-' + warna + ' mb-4"><div class="card-header bg-label-' + warna + ' py-3"><h6 class="mb-0"><i class="mdi ' + ikon + ' me-1"></i>' + E(judul) + '</h6></div>' +
      '<div class="card-body">' +
        '<div class="row row-cols-2 row-cols-md-4 g-2 mb-3">' +
          stat('Pelanggan baru', pl.created || 0) + stat('Pelanggan diperbarui', pl.updated || 0) + stat('Paket baru', dibuat.length) + stat('Gagal', pl.failed || 0) +
        '</div>' +
        ((l.tanpa_paket_setelah || 0) ? '<div class="alert alert-warning py-2">' + E(l.tanpa_paket_setelah) + ' pelanggan masih tanpa paket. Mereka tidak akan ditagih sampai paketnya diatur.</div>' : '') +
        '<a class="text-body d-inline-block mb-2" data-bs-toggle="collapse" href="#kol-detail" role="button" aria-expanded="false" aria-controls="kol-detail"><i class="mdi mdi-chevron-down me-1"></i>Lihat detail</a>' +
        '<div class="collapse" id="kol-detail"><div class="small">' +
          '<div>Paket diperbarui: ' + E((l.paket && l.paket.diperbarui) || 0) + '</div>' +
          '<div>Daftar IP: ' + E(l.pool || 0) + ' pool, ' + E(l.address_list || 0) + ' daftar</div>' +
          (l.kategori_umum_dibuat ? '<div>Kategori UMUM dibuat otomatis.</div>' : '') +
          (dibuat.length ? '<div>Paket dibuat: ' + dibuat.map(E).join(', ') + '</div>' : '') +
          li(pl.errors || [], 'text-danger') + li(pl.warnings || [], 'text-warning') +
        '</div></div>' +
        '<div class="d-flex flex-column flex-md-row gap-2 mt-3">' +
          '<button type="button" class="btn btn-outline-secondary" id="btn-salin"><i class="mdi mdi-content-copy me-1"></i>Salin laporan</button>' +
          '<button type="button" class="btn btn-primary" id="btn-ulang"><i class="mdi mdi-refresh me-1"></i>Ambil Data Lagi</button>' +
        '</div>' +
      '</div></div>'
    ).removeClass('d-none');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  $(document).on('click', '#btn-ulang', function () { $('#area-laporan').addClass('d-none'); tarik(); });
  $(document).on('click', '#btn-salin', function () {
    const done = () => $('#btn-salin').html('<i class="mdi mdi-check me-1"></i>Tersalin');
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(lastReport).then(done);
    } else {
      const ta = $('<textarea>').val(lastReport).css({ position: 'fixed', opacity: 0 }).appendTo('body');
      ta[0].select(); document.execCommand('copy'); ta.remove(); done();
    }
  });
});
</script>
@endsection
