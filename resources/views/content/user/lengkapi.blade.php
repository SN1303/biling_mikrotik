@extends('layouts/layoutMaster')

@section('title', 'Lengkapi Data Pelanggan')

@section('page-script')
<script>
  // Ambil koordinat dari GPS HP (butuh HTTPS & izin lokasi)
  document.getElementById('btn-lokasi').addEventListener('click', function () {
    const btn = this;
    const info = document.getElementById('info-lokasi');
    if (!navigator.geolocation) {
      info.textContent = 'Browser tidak mendukung lokasi.';
      return;
    }
    btn.disabled = true;
    info.textContent = 'Mengambil lokasi…';
    navigator.geolocation.getCurrentPosition(function (pos) {
      const lat = pos.coords.latitude.toFixed(7);
      const lng = pos.coords.longitude.toFixed(7);
      document.getElementById('latitude').value = lat;
      document.getElementById('longitude').value = lng;
      document.getElementById('google_map_url').value = `https://www.google.com/maps?q=${lat},${lng}`;
      info.textContent = `Akurasi ±${Math.round(pos.coords.accuracy)} m. Tekan Simpan.`;
      btn.disabled = false;
    }, function (err) {
      info.textContent = 'Gagal mengambil lokasi: ' + err.message + '. Pastikan GPS & izin lokasi aktif.';
      btn.disabled = false;
    }, { enableHighAccuracy: true, timeout: 20000 });
  });
</script>
@endsection

@section('content')
@php
  $um = $query->user_mikrotik;
  $detail = $query->user_detail;
@endphp

<div class="row justify-content-center">
<div class="col-lg-7">

@if(session('sukses'))
  <div class="alert alert-success alert-dismissible" role="alert">
    {{ session('sukses') }}
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
  </div>
@endif

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center gap-2">
    <div class="min-w-0">
      <h5 class="mb-0 text-truncate">{{ $query->name }}</h5>
      <small class="text-muted">Lengkapi data lapangan. Kolom yang dikosongkan tidak menghapus data lama.</small>
    </div>
    <a href="{{ route('user.index') }}" class="btn btn-sm btn-outline-secondary flex-shrink-0"><i class="mdi mdi-arrow-left me-1"></i>Kembali</a>
  </div>

  <form method="POST" action="{{ route('user.lengkapi.simpan', $id) }}" class="card-body">
    @csrf

    <div class="mb-3">
      <label class="form-label" for="wa">Nomor WA</label>
      <input type="tel" inputmode="tel" name="wa" id="wa" maxlength="100" value="{{ old('wa', $query->wa) }}" class="form-control @error('wa') is-invalid @enderror">
      @error('wa')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="mb-3">
      <label class="form-label" for="alamat">Alamat Pemasangan</label>
      <textarea name="alamat" id="alamat" rows="3" maxlength="1000" class="form-control @error('alamat') is-invalid @enderror">{{ old('alamat', $detail?->alamat) }}</textarea>
      @error('alamat')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <h6 class="mt-4 mb-2">Lokasi</h6>
    <button type="button" id="btn-lokasi" class="btn btn-outline-primary w-100 mb-1"><i class="mdi mdi-crosshairs-gps me-1"></i>Pakai lokasi saya sekarang</button>
    <small id="info-lokasi" class="text-muted d-block mb-3">Tekan saat berada di rumah pelanggan.</small>

    <div class="mb-3">
      <label class="form-label" for="google_map_url">Link Google Maps</label>
      <input type="url" name="google_map_url" id="google_map_url" maxlength="500" value="{{ old('google_map_url', $detail?->googleMap) }}" class="form-control @error('google_map_url') is-invalid @enderror" placeholder="https://maps.app.goo.gl/...">
      @error('google_map_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    @if($um)
    <div class="row g-2 mb-3">
      <div class="col-6">
        <label class="form-label" for="latitude">Latitude</label>
        <input type="text" inputmode="decimal" name="latitude" id="latitude" value="{{ old('latitude', $um->latitude) }}" class="form-control @error('latitude') is-invalid @enderror">
        @error('latitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-6">
        <label class="form-label" for="longitude">Longitude</label>
        <input type="text" inputmode="decimal" name="longitude" id="longitude" value="{{ old('longitude', $um->longitude) }}" class="form-control @error('longitude') is-invalid @enderror">
        @error('longitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
    </div>

    <h6 class="mt-4 mb-2">Jaringan</h6>
    <div class="row g-2 mb-3">
      <div class="col-8">
        <label class="form-label" for="odp">ODP</label>
        <select name="odp" id="odp" class="form-select @error('odp') is-invalid @enderror">
          <option value="">— tidak diubah —</option>
          @foreach($odps as $o)
            <option value="{{ $o->id }}" {{ old('odp', $um->idOdp) == $o->id ? 'selected' : '' }}>{{ $o->nama }}</option>
          @endforeach
        </select>
        @error('odp')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-4">
        <label class="form-label" for="port">Port ODP</label>
        <input type="number" inputmode="numeric" min="0" max="255" name="port" id="port" value="{{ old('port', $um->portOdp) }}" class="form-control @error('port') is-invalid @enderror">
        @error('port')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
    </div>
    @else
    {{-- Koordinat hanya tersimpan setelah pelanggan di-mapping; tombol lokasi tetap mengisi link Maps --}}
    <input type="hidden" id="latitude"><input type="hidden" id="longitude">
    <div class="alert alert-info py-2 small">Pelanggan belum di-mapping ke jaringan. Titik peta, ODP, dan port bisa diisi setelah Admin melakukan mapping.</div>
    @endif

    <button type="submit" class="btn btn-primary w-100 mt-2"><i class="mdi mdi-content-save me-1"></i>Simpan</button>
  </form>
</div>

</div>
</div>
@endsection
