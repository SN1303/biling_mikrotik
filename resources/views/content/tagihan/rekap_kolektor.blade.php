@extends('layouts/layoutMaster')

@section('title', 'Rekap Kolektor')

@section('page-style')
<style>
  .rekap-kolektor .nilai { white-space: nowrap; font-variant-numeric: tabular-nums; }
  .rekap-kolektor .list-group-item-action { cursor: pointer; }
</style>
@endsection

@section('page-script')
<script>
  document.querySelectorAll('.filter-rekap').forEach(function (el) {
    el.addEventListener('change', function () {
      const url = new URL(window.location.href);
      url.searchParams.set(this.name, this.value);
      url.hash = '';
      window.location.href = url.toString();
    });
  });

  // Tombol "Setor" di baris saldo: isi petugas & jumlah saldo otomatis
  document.querySelectorAll('[data-setor-petugas]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('setor-petugas').value = this.dataset.setorPetugas;
      document.getElementById('setor-jumlah').value = this.dataset.setorJumlah;
    });
  });

  document.querySelectorAll('.form-batal-setoran').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!confirm('Batalkan setoran ini? Saldo petugas akan kembali bertambah.')) e.preventDefault();
    });
  });

  @if($errors->any())
    new bootstrap.Modal(document.getElementById('modal-setoran')).show();
  @endif
</script>
@endsection

@section('content')
@php
  $rupiah = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
  $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $labelMetode = ['cod' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'ewallet' => 'E-Wallet'];
  $url = fn (array $p = []) => route('tagihan.rekap-kolektor', $p + ['bulan' => $bulan, 'tahun' => $tahun, 'petugas' => $idPetugas]);
  $sebelum = \Carbon\Carbon::create($tahun, $bulan, 1)->subMonth();
  $sesudah = \Carbon\Carbon::create($tahun, $bulan, 1)->addMonth();
  $bolehMaju = $sesudah->lte(now()->startOfMonth());
  $petugasDipilih = $rekap->firstWhere('id', $idPetugas);
  $saldoSaya = $saldo->first()->saldo ?? 0;
@endphp

<div class="rekap-kolektor">

@if(session('sukses'))
  <div class="alert alert-success alert-dismissible" role="alert">
    {{ session('sukses') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
  </div>
@endif

{{-- Header & Filter --}}
<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
  <div>
    <h4 class="fw-bold mb-1">Rekap Kolektor</h4>
    <p class="text-muted mb-0" style="font-size:.875rem;">
      {{ $bisaSemua ? 'Uang masuk per petugas yang menerima pembayaran.' : 'Pembayaran yang Anda terima.' }}
      Tunai = uang yang dipegang petugas dan perlu disetor.
    </p>
  </div>
  <div class="d-flex align-items-center gap-1">
    <a href="{{ $url(['bulan' => $sebelum->month, 'tahun' => $sebelum->year]) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="Bulan sebelumnya"><i class="mdi mdi-chevron-left"></i></a>
    <select name="bulan" class="form-select form-select-sm filter-rekap" style="width:auto;" aria-label="Bulan">
      @foreach($namaBulan as $no => $nama)
        <option value="{{ $no }}" {{ $no == $bulan ? 'selected' : '' }}>{{ $nama }}</option>
      @endforeach
    </select>
    <select name="tahun" class="form-select form-select-sm filter-rekap" style="width:auto;" aria-label="Tahun">
      @foreach($listTahun as $t)
        <option value="{{ $t }}" {{ $t == $tahun ? 'selected' : '' }}>{{ $t }}</option>
      @endforeach
    </select>
    <a href="{{ $bolehMaju ? $url(['bulan' => $sesudah->month, 'tahun' => $sesudah->year]) : '#' }}" class="btn btn-sm btn-icon btn-outline-secondary {{ $bolehMaju ? '' : 'disabled' }}" title="Bulan berikutnya"><i class="mdi mdi-chevron-right"></i></a>
  </div>
</div>

{{-- Ringkasan bulan terpilih --}}
@php
  $ringkasan = [
    ['label' => 'Transaksi', 'nilai' => number_format($rekap->sum('jumlah'), 0, ',', '.'), 'ikon' => 'mdi-receipt-text-check-outline', 'warna' => 'primary'],
    ['label' => 'Tunai',     'nilai' => $rupiah($rekap->sum('tunai')),     'ikon' => 'mdi-cash',          'warna' => 'warning'],
    ['label' => 'Non-Tunai', 'nilai' => $rupiah($rekap->sum('non_tunai')), 'ikon' => 'mdi-bank-transfer', 'warna' => 'info'],
    ['label' => 'Total',     'nilai' => $rupiah($rekap->sum('total')),     'ikon' => 'mdi-cash-multiple', 'warna' => 'success'],
  ];
@endphp
<div class="row g-2 g-sm-3 mb-4">
  @foreach($ringkasan as $r)
  <div class="col-6 col-md-3">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-body p-3 d-flex align-items-center gap-3">
        <div class="d-none d-sm-flex align-items-center justify-content-center bg-label-{{ $r['warna'] }} rounded-2 flex-shrink-0" style="width:42px;height:42px;">
          <i class="mdi {{ $r['ikon'] }} fs-5"></i>
        </div>
        <div class="min-w-0">
          <div class="text-muted small">{{ $r['label'] }} {{ $namaBulan[$bulan] }}</div>
          <div class="fw-bold fs-6 nilai">{{ $r['nilai'] }}</div>
        </div>
      </div>
    </div>
  </div>
  @endforeach
</div>

<div class="row g-3">
<div class="col-lg-6">

{{-- Saldo belum disetor (sejak awal) --}}
<div class="card border-0 shadow-sm mb-3">
  <div class="card-header py-3 d-flex justify-content-between align-items-center gap-2">
    <h6 class="mb-0 fw-bold">Tunai Belum Disetor</h6>
    @if($bisaSemua)
      <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modal-setoran" data-setor-petugas="" data-setor-jumlah="">
        <i class="mdi mdi-plus me-1"></i>Catat Setoran
      </button>
    @endif
  </div>
  @if($bisaSemua)
  <ul class="list-group list-group-flush">
    @forelse($saldo as $s)
    <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
      <div class="min-w-0">
        <div class="fw-semibold text-truncate">{{ $s->nama }}</div>
        <small class="text-muted">Tunai {{ $rupiah($s->tunai) }} · disetor {{ $rupiah($s->setor) }}</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-shrink-0">
        <span class="fw-bold nilai {{ $s->saldo > 0 ? 'text-warning' : 'text-danger' }}">{{ $rupiah($s->saldo) }}</span>
        @if($s->saldo > 0)
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-setoran"
          data-setor-petugas="{{ $s->id }}" data-setor-jumlah="{{ (int) $s->saldo }}">Setor</button>
        @endif
      </div>
    </li>
    @empty
    <li class="list-group-item text-center text-muted py-4">Semua tunai sudah disetor 🎉</li>
    @endforelse
  </ul>
  @else
  <div class="card-body">
    <div class="fs-4 fw-bold nilai {{ $saldoSaya > 0 ? 'text-warning' : 'text-success' }}">{{ $rupiah($saldoSaya) }}</div>
    <small class="text-muted">Total tunai yang Anda terima dikurangi setoran yang sudah dicatat bendahara.</small>
  </div>
  @endif
</div>

{{-- Per petugas bulan terpilih (Admin & Bendahara) --}}
@if($bisaSemua)
<div class="card border-0 shadow-sm mb-3">
  <div class="card-header py-3"><h6 class="mb-0 fw-bold">Per Petugas — {{ $namaBulan[$bulan] }} {{ $tahun }}</h6></div>
  <div class="list-group list-group-flush">
    @forelse($rekap as $r)
      @php $aktif = $r->id && $r->id == $idPetugas; @endphp
      <a @if($r->id) href="{{ $url(['petugas' => $aktif ? 0 : $r->id]) }}#rincian" @endif
         class="list-group-item {{ $r->id ? 'list-group-item-action' : '' }} {{ $aktif ? 'active' : '' }} py-2">
        <div class="d-flex justify-content-between gap-2">
          <span class="fw-semibold text-truncate">{{ $r->nama }}</span>
          <span class="fw-bold nilai">{{ $rupiah($r->total) }}</span>
        </div>
        <small class="{{ $aktif ? '' : 'text-muted' }}">Tunai {{ $rupiah($r->tunai) }} · Non-tunai {{ $rupiah($r->non_tunai) }} · {{ $r->jumlah }} trx</small>
      </a>
    @empty
      <div class="list-group-item text-center text-muted py-4">Belum ada pembayaran bulan ini.</div>
    @endforelse
  </div>
</div>
@endif

{{-- Riwayat setoran bulan terpilih --}}
<div class="card border-0 shadow-sm mb-3">
  <div class="card-header py-3"><h6 class="mb-0 fw-bold">Setoran {{ $namaBulan[$bulan] }} {{ $tahun }}</h6></div>
  <ul class="list-group list-group-flush">
    @forelse($setoran as $st)
    <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
      <div class="min-w-0">
        <div class="fw-semibold text-truncate">{{ $bisaSemua ? ($st->petugas->name ?? '-') : $rupiah($st->jumlah) }}</div>
        <small class="text-muted">{{ $st->tglSetor->format('d/m/Y') }} · dicatat {{ $st->pencatat->name ?? '-' }}@if($st->catatan) · {{ $st->catatan }}@endif</small>
      </div>
      @if($bisaSemua)
      <div class="d-flex align-items-center gap-2 flex-shrink-0">
        <span class="fw-bold nilai">{{ $rupiah($st->jumlah) }}</span>
        <form method="POST" action="{{ route('tagihan.setoran.batal', $st->id) }}" class="form-batal-setoran">
          @csrf @method('DELETE')
          <button class="btn btn-sm btn-icon btn-text-danger" title="Batalkan setoran"><i class="mdi mdi-close"></i></button>
        </form>
      </div>
      @endif
    </li>
    @empty
    <li class="list-group-item text-center text-muted py-4">Belum ada setoran bulan ini.</li>
    @endforelse
  </ul>
</div>

</div>
<div class="col-lg-6">

{{-- Rincian transaksi satu petugas --}}
@if($idPetugas > 0)
<div class="card border-0 shadow-sm" id="rincian">
  <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h6 class="mb-0 fw-bold">{{ $bisaSemua ? 'Rincian ' . ($petugasDipilih->nama ?? '') : 'Pembayaran Saya' }} — {{ $namaBulan[$bulan] }}</h6>
    @if($bisaSemua)
      <a href="{{ $url(['petugas' => 0]) }}" class="btn btn-sm btn-outline-secondary"><i class="mdi mdi-arrow-left me-1"></i>Kembali</a>
    @endif
  </div>
  <ul class="list-group list-group-flush">
    @forelse($detail as $d)
    <li class="list-group-item py-2">
      <div class="d-flex justify-content-between gap-2">
        <span class="fw-semibold text-truncate">{{ $d->pelanggan ?? '-' }}</span>
        <span class="fw-bold nilai">{{ $rupiah($d->total) }}</span>
      </div>
      <div class="d-flex align-items-center gap-2 small text-muted min-w-0">
        <span class="nilai">{{ \Carbon\Carbon::parse($d->tglBayar)->format('d/m H:i') }}</span>
        <span class="badge {{ $d->metodeBayar === 'cod' ? 'bg-label-warning' : 'bg-label-info' }}">{{ $labelMetode[$d->metodeBayar] ?? ($d->metodeBayar ?: '-') }}</span>
        <span class="text-truncate">{{ $d->keterangan }}</span>
      </div>
    </li>
    @empty
    <li class="list-group-item text-center text-muted py-4">Belum ada pembayaran bulan ini.</li>
    @endforelse
  </ul>
</div>
@elseif($bisaSemua)
<div class="card border-0 shadow-sm">
  <div class="card-body text-center text-muted py-5">
    <i class="mdi mdi-gesture-tap fs-2 d-block mb-2"></i>Pilih petugas untuk melihat rincian transaksinya.
  </div>
</div>
@endif

</div>
</div>

{{-- Modal catat setoran --}}
@if($bisaSemua)
<div class="modal fade" id="modal-setoran" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('tagihan.setoran.simpan') }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title">Catat Setoran Tunai</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label" for="setor-petugas">Petugas</label>
          <select name="idPetugas" id="setor-petugas" class="form-select @error('idPetugas') is-invalid @enderror" required>
            <option value="">— pilih —</option>
            @foreach($listPetugas as $id => $nama)
              <option value="{{ $id }}" {{ old('idPetugas') == $id ? 'selected' : '' }}>{{ $nama }}@isset($saldo[$id]) (saldo {{ $rupiah($saldo[$id]->saldo) }})@endisset</option>
            @endforeach
          </select>
          @error('idPetugas')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
          <label class="form-label" for="setor-jumlah">Jumlah (Rp)</label>
          <input type="number" name="jumlah" id="setor-jumlah" min="1" step="1" inputmode="numeric" value="{{ old('jumlah') }}" class="form-control @error('jumlah') is-invalid @enderror" required>
          @error('jumlah')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
          <label class="form-label" for="setor-tgl">Tanggal</label>
          <input type="date" name="tglSetor" id="setor-tgl" value="{{ old('tglSetor', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control @error('tglSetor') is-invalid @enderror" required>
          @error('tglSetor')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div>
          <label class="form-label" for="setor-catatan">Catatan</label>
          <input type="text" name="catatan" id="setor-catatan" maxlength="500" value="{{ old('catatan') }}" class="form-control" placeholder="opsional">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>
@endif

</div>
@endsection
