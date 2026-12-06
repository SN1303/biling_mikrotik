@extends('layouts/layoutMaster')

@section('title', 'Data Pelanggan Mapping')
@section('page-script')
@php
// Prepare semua data PHP di luar JavaScript untuk menghindari auto-format issues
$paketData = Helper::getPaketGrouped();
$dariDbValue = $dariDb ?? '';
$hasUserMikrotikValue = $hasUserMikrotik ?? false;
$hasNamaMikrotikUserValue = $hasNamaMikrotikUser ?? false;
@endphp
<script>
  // Toggle tampil/sembunyi password
  document.addEventListener("click", function (e) {
    const b = e.target.closest(".pw-toggle");
    if (!b) return;
    const inp = document.querySelector(b.dataset.target);
    if (!inp) return;
    const show = inp.type === "password";
    inp.type = show ? "text" : "password";
    b.querySelector("i").className = show ? "mdi mdi-eye-off-outline" : "mdi mdi-eye-outline";
  });

  const paketData = @json(Helper::getPaketGrouped());

  document.getElementById('kategori').addEventListener('change', function() {
    const kategoriId = this.value.toString(); // pastikan string
    const paketSelect = document.getElementById('paket');
    paketSelect.innerHTML = '<option value="00">Pilih</option>';

    if (paketData[kategoriId]) {
      paketData[kategoriId].forEach(paket => {
        const option = document.createElement('option');
        option.value = paket.id;
        option.text = paket.nama;
        paketSelect.appendChild(option);
      });
    }
    // console.log('kategoriId:', kategoriId);
    // console.log('paketData keys:', Object.keys(paketData));
    // console.log('paketData[kategoriId]:', paketData[kategoriId]);
  });

  $(document).ready(function() {
    function loadSecretApi(idMikrotik) {
      const $secretSelect = $('#secretapi-select');

      // Destroy select2 jika sudah diinisialisasi
      if ($secretSelect.hasClass('select2-hidden-accessible')) {
        $secretSelect.select2('destroy');
      }

      $secretSelect.html('<option>Loading...</option>');

      $.get('/select/secret-api/' + idMikrotik, function(res) {

        if (res.status) {
          let dariDb = @json($dariDbValue);

          $secretSelect.empty().append(new Option("Pilih Secret", ""));
          res.data.forEach(function(item) {
            const opt = new Option(item.name, item.name, false, item.name === dariDb);
            $(opt).attr({
              "data-id": item[".id"] || "",
              "data-service": item.service || "",
              "data-profile": item.profile || "",
              "data-password": item.password || "",
              "data-local": item["local-address"] || "",
              "data-remote": item["remote-address"] || ""
            });
            $secretSelect.append(opt);
          });

          // Inisialisasi Select2 dengan search
          $secretSelect.select2({
            placeholder: 'Pilih atau cari Secret'
            , allowClear: true
            , dropdownParent: $secretSelect.closest('.card-body, .offcanvas-body, body')
            , width: '100%'
            , minimumResultsForSearch: 0 // Selalu tampilkan search box
          });

          // Pastikan label tetap terlihat setelah Select2 diinisialisasi
          setTimeout(function() {
            const $label = $secretSelect.siblings('label');
            if ($label.length) {
              $label.css('display', 'block').css('opacity', '1').css('visibility', 'visible');
            }
            // Juga pastikan label di parent
            const $parentLabel = $secretSelect.closest('.col-md-4').find('label.form-label');
            if ($parentLabel.length) {
              $parentLabel.css('display', 'block').css('opacity', '1').css('visibility', 'visible');
            }
          }, 100);

          // Jika ada secret yang sudah dipilih (selected), isi field-field terkait
          const selectedOption = $secretSelect.find('option:selected');
          if (selectedOption.length && selectedOption.val()) {
            $('#id-api').val(selectedOption.data('id') || '');
            $('#service-api').val(selectedOption.data('service') || '');
            $('#profile-api').val(selectedOption.data('profile') || '');
            $('#password-api').val(selectedOption.data('password') || '');
          }
        } else {
          $secretSelect.html('<option value="">Tidak ditemukan</option>');
          console.error(res.message);
        }
      }).fail(function() {
        $secretSelect.html('<option value="">Gagal ambil data</option>');
      });
    }
    // Event change untuk select2 (menggunakan event delegation karena select2 diinisialisasi dinamis)
    $(document).on('change', '#secretapi-select', function() {
      const selected = $(this).find('option:selected');

      $('#id-api').val(selected.data('id') || '');
      $('#service-api').val(selected.data('service') || '');
      $('#profile-api').val(selected.data('profile') || '');
      $('#password-api').val(selected.data('password') || '');

      // Trigger change untuk memastikan nilai ter-update
      $('#id-api').trigger('change');
      $('#service-api').trigger('change');
      $('#profile-api').trigger('change');
      $('#password-api').trigger('change');
    });

    // Saat aksi berubah
    $('select[name="aksi"]').on('change', function() {
      const aksi = $(this).val();
      const idMikrotik = $('#idmikrotik').val();

      if (aksi === '1') {
        // Tampilkan input manual
        $('#secretapi-input').removeClass('d-none');

        $('#manual-secret-api').removeClass('d-none');

        // Sembunyikan input API otomatis
        $('#secret-mikrotip-api').addClass('d-none');

        // Destroy select2 jika ada
        if ($('#secretapi-select').hasClass('select2-hidden-accessible')) {
          $('#secretapi-select').select2('destroy');
        }
      } else if (aksi === '2') {
        // Tampilkan input API otomatis
        $('#secret-mikrotip-api').removeClass('d-none');

        // Sembunyikan input manual
        $('#secretapi-input').addClass('d-none');

        $('#manual-secret-api').addClass('d-none');

        // Load API jika idMikrotik sudah dipilih
        if (idMikrotik && idMikrotik !== '00') {
          loadSecretApi(idMikrotik);
        }
      }
    });


    // Saat server berubah
    $('#idmikrotik').on('change', function() {
      const aksi = $('select[name="aksi"]').val();
      const idMikrotik = $(this).val();
      if (aksi === '2' && idMikrotik && idMikrotik !== '00') {
        loadSecretApi(idMikrotik);
      }
    });

    // Inisialisasi: Load secret saat halaman pertama kali dimuat jika sudah ada mikrotik dan aksi = 2
    const idMikrotik = $('#idmikrotik').val();
    const aksi = $('select[name="aksi"]').val();
    const hasUserMikrotik = @json($hasUserMikrotikValue);

    // Jika sudah ada mikrotik dipilih, aksi = 2 (API), dan sudah ada user_mikrotik
    if (idMikrotik && idMikrotik !== '00' && aksi === '2') {
      // Delay sedikit untuk memastikan DOM sudah ready
      setTimeout(function() {
        loadSecretApi(idMikrotik);
      }, 300);
    }

    $('#submitMapping').click(function() {
      const aksi = $('select[name="aksi"]').val();

      // Ambil data umum
      let formData = {
        aksi: aksi
        , kategori: $('#kategori').val()
        , paket: $('#paket').val()
        , idmikrotik: $('select[name="idmikrotik"]').val()
        , nama: $('#nama').val()
        , wa: $('#wa').val()
        , odp: $('select[name="odp"]').val()
        , idd: $('#idd').val()
        , port: $('#port').val()
        , latitude: $('#lat').val()
        , longitude: $('#lng').val()
      };

      if (aksi === '1') {
        // Ambil dari manual input
        formData.secretapi = $('#secretapi-input').val();
        formData.password = $('#password').val();
      } else if (aksi === '2') {
        // Ambil dari pilihan API
        const selected = $('#secretapi-select option:selected');
        formData.secretapi = selected.val();
        formData.id_api = $('#id-api').val();
        formData.service_api = $('#service-api').val();
        formData.profile_api = $('#profile-api').val();
        formData.password = $('#password-api').val();
      }

      $.ajax({
        url: '{{ route("user.mapping.store") }}'
        , type: 'POST'
        , data: formData
        , headers: {
          'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
        , success: function(response) {
          toastr.success(response.message);
        }
        , error: function(xhr) {
          let message = 'Terjadi kesalahan.';
          if (xhr.responseJSON && xhr.responseJSON.message) {
            message = xhr.responseJSON.message;
          }
          toastr.error(message);
        }
      });
    });


  });



  const latitude = "{{ config('services.mapping.latitude-server') }}";
  const longitude = "{{ config('services.mapping.longitude-server') }}";
  const centerLatLng = [parseFloat(latitude), parseFloat(longitude)];

  // Inisialisasi peta dengan fullscreenControl
  const map = L.map('map', {
    fullscreenControl: true, // Aktifkan tombol fullscreen
    maxZoom: 21
  }).setView(centerLatLng, 13);

  // Definisi Layer Peta (Google Satellite, Google Hybrid, Google Roads, OpenStreetMap)
  const googleHybrid = L.tileLayer('https://{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
    maxZoom: 21,
    maxNativeZoom: 20,
    subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
    attribution: '© Google Maps'
  });

  const googleSat = L.tileLayer('https://{s}.google.com/vt/lyrs=s&x={x}&y={y}&z={z}', {
    maxZoom: 21,
    maxNativeZoom: 20,
    subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
    attribution: '© Google Maps'
  });

  const googleStreets = L.tileLayer('https://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
    maxZoom: 21,
    maxNativeZoom: 20,
    subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
    attribution: '© Google Maps'
  });

  const osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 21,
    maxNativeZoom: 19,
    attribution: '© OpenStreetMap'
  });

  // Default aktif: Google Satelit Hybrid
  googleHybrid.addTo(map);

  const baseMaps = {
    "Satelit Hybrid": googleHybrid,
    "Satelit Murni": googleSat,
    "Google Jalan": googleStreets,
    "OpenStreetMap": osm
  };

  // Kontrol layer Leaflet bawaan (pojok kanan atas)
  L.control.layers(baseMaps, null, { position: 'topright' }).addTo(map);

  // Event handler tombol switcher visual
  $(document).on('click', '.btn-map-type', function() {
    const selected = $(this).data('layer');
    [googleHybrid, googleSat, googleStreets, osm].forEach(l => {
      if (map.hasLayer(l)) map.removeLayer(l);
    });

    if (selected === 'googleHybrid') googleHybrid.addTo(map);
    else if (selected === 'googleSat') googleSat.addTo(map);
    else if (selected === 'googleStreets') googleStreets.addTo(map);
    else if (selected === 'osm') osm.addTo(map);

    $('.btn-map-type').removeClass('btn-primary active').addClass('btn-outline-secondary');
    $(this).removeClass('btn-outline-secondary').addClass('btn-primary active');
  });

  // Sinkronisasi tombol ketika layer diganti via Leaflet control
  map.on('baselayerchange', function(e) {
    $('.btn-map-type').removeClass('btn-primary active').addClass('btn-outline-secondary');
    if (e.layer === googleHybrid) $('[data-layer="googleHybrid"]').removeClass('btn-outline-secondary').addClass('btn-primary active');
    else if (e.layer === googleSat) $('[data-layer="googleSat"]').removeClass('btn-outline-secondary').addClass('btn-primary active');
    else if (e.layer === googleStreets) $('[data-layer="googleStreets"]').removeClass('btn-outline-secondary').addClass('btn-primary active');
    else if (e.layer === osm) $('[data-layer="osm"]').removeClass('btn-outline-secondary').addClass('btn-primary active');
  });

  // Marker Server Pusat
  L.marker(centerLatLng)
    .addTo(map)
    .bindPopup('<b>Server Kang Wifi</b>')
    .openPopup();

  // Fungsi untuk membuat animated polyline modern dengan efek garis bergerak
  function createAnimatedPolyline(coordinates, options = {}) {
    const defaultOptions = {
      color: '#3388ff'
      , weight: 3
      , opacity: 0.85
      , smoothFactor: 1
    };

    const finalOptions = {
      ...defaultOptions
      , ...options
    };

    // Buat polyline dengan dash array untuk efek animasi
    const polyline = L.polyline(coordinates, {
      color: finalOptions.color
      , weight: finalOptions.weight
      , opacity: finalOptions.opacity
      , smoothFactor: finalOptions.smoothFactor
      , className: 'animated-polyline'
    });

    // Tambahkan animasi setelah polyline ditambahkan ke map
    polyline.on('add', function() {
      const path = this._path;
      if (path) {
        // Set stroke-dasharray untuk efek garis putus-putus
        const dashLength = 15;
        const gapLength = 8;
        path.setAttribute('stroke-dasharray', `${dashLength},${gapLength}`);

        // Buat animasi dengan menggunakan SVG animate
        const animate = document.createElementNS('http://www.w3.org/2000/svg', 'animate');
        animate.setAttribute('attributeName', 'stroke-dashoffset');
        animate.setAttribute('from', '0');
        animate.setAttribute('to', dashLength + gapLength);
        animate.setAttribute('dur', '1s');
        animate.setAttribute('repeatCount', 'indefinite');
        path.appendChild(animate);

        // Tambahkan efek glow/shadow
        path.style.filter = `drop-shadow(0 0 3px ${finalOptions.color})`;
        path.style.transition = 'opacity 0.3s ease';
      }
    });

    return polyline;
  }

  function tampilkanJarakGaris(p1, p2, satuan = 'm') {
    const distance = map.distance(p1, p2); // dalam meter
    const midPoint = [
      (p1[0] + p2[0]) / 2
      , (p1[1] + p2[1]) / 2
    ];

    let label = satuan === 'km' && distance > 1000 ?
      (distance / 1000).toFixed(2) + ' km' :
      distance.toFixed(0) + ' m';

    L.tooltip({
        permanent: true
        , direction: 'center'
        , className: 'distance-label'
      })
      .setLatLng(midPoint)
      .setContent(label)
      .addTo(map);
  }


  let odcMap = {};
  let odpMap = {};
  let odpPending = [];

  const userId = "{{ $id }}";
  @if($hasNamaMikrotikUserValue)
  fetch(`/mapping/json/mapping/user/${userId}`)
    .then(response => response.json())
    .then(res => {
      const data = res.data || [];

      data.forEach(item => {
        const lat = parseFloat(item.latitude);
        const lng = parseFloat(item.longitude);
        if (isNaN(lat) || isNaN(lng)) return;

        const position = [lat, lng];

        let iconClass = '';
        if (item.type === 'ODC') iconClass = 'odc-icon';
        if (item.type === 'ODP') iconClass = 'odp-icon';

        const icon = L.divIcon({
          className: ''
          , html: `<span class="custom-marker ${iconClass}"></span>`
          , iconSize: [16, 16]
          , iconAnchor: [8, 8]
        });

        if (item.type === 'ODC') {
          // Simpan marker & posisi ODC
          const marker = L.marker(position, {
            icon
          }).addTo(map);
          marker.bindPopup(`<b>ODC</b><br>Nama: ${escHtml(item.nama)}<br>Port: ${escHtml(item.port)}<br>Port Sisa: ${escHtml(item.portSisa)}<br>Port OLT: ${escHtml(item.portOlt)}`);
          odcMap[item.id] = position;

          // Garis dari server pusat ke ODC dengan animasi modern
          createAnimatedPolyline([centerLatLng, position], {
            color: '#ff9800'
            , weight: 3
            , opacity: 0.85
          }).addTo(map);
          tampilkanJarakGaris(centerLatLng, position);
        } else if (item.type === 'ODP') {
          // Simpan marker & posisi ODP
          const marker = L.marker(position, {
            icon
          }).addTo(map);
          marker.bindPopup(`<b>ODP</b><br>Nama: ${escHtml(item.nama)}<br>Port: ${escHtml(item.port)}<br>Port Sisa: ${escHtml(item.portSisa)}<br>Port ODC: ${escHtml(item.portOdc)}`);
          odpMap[item.id] = position;

          // Jika ODC-nya sudah tersedia dengan animasi modern
          if (item.idOdc && odcMap[item.idOdc]) {
            createAnimatedPolyline([odcMap[item.idOdc], position], {
              color: '#4caf50'
              , weight: 3
              , opacity: 0.85
            }).addTo(map);
            tampilkanJarakGaris(odcMap[item.idOdc], position);
          }

          // Garis dari ODP ke ODP parent (warna ungu) dengan animasi modern
          if (item.idOdp) {
            if (odpMap[item.idOdp]) {
              createAnimatedPolyline([odpMap[item.idOdp], position], {
                color: '#9c27b0'
                , weight: 3
                , opacity: 0.85
              }).addTo(map);
              tampilkanJarakGaris(odpMap[item.idOdp], position);
            } else {
              odpPending.push({
                from: item.idOdp
                , to: position
              });
            }
          }
        } else if (item.type === 'USER') {
          const userIcon = L.divIcon({
            className: ''
            , html: `<span class="custom-marker" style="background-color: blue;"></span>`
            , iconSize: [16, 16]
            , iconAnchor: [8, 8]
          });

          const marker = L.marker(position, {
            icon: userIcon
          }).addTo(map);
          marker.bindPopup(`<b>USER</b><br>ID User: ${escHtml(item.idUser)}`);

          // Jika ODP-nya sudah tersedia dengan animasi modern
          if (item.idOdp && odpMap[item.idOdp]) {
            createAnimatedPolyline([odpMap[item.idOdp], position], {
              color: '#2196f3'
              , weight: 3
              , opacity: 0.85
            }).addTo(map);
            tampilkanJarakGaris(odpMap[item.idOdp], position);
          }
        }
      });

      // Gambar garis ODP-ODP yang pending dengan animasi modern
      odpPending.forEach(p => {
        if (odpMap[p.from]) {
          createAnimatedPolyline([odpMap[p.from], p.to], {
            color: '#9c27b0'
            , weight: 3
            , opacity: 0.85
          }).addTo(map);
        }
      });
    })
    .catch(error => {
      console.error("Gagal load data mapping:", error);
    });

  @else
  //load odc odp jika blm di maping lokasi user
  fetch("{{ route('mapping.json.server') }}")
    .then(response => response.json())
    .then(data => {
      data.forEach(item => {
        const lat = parseFloat(item.latitude);
        const lng = parseFloat(item.longitude);

        if (isNaN(lat) || isNaN(lng)) return;

        const position = [lat, lng];

        const iconClass = item.type === 'ODC' ? 'odc-icon' : 'odp-icon';
        // Buat icon HTML
        const icon = L.divIcon({
          className: '', // kosongkan agar tidak override
          html: `<span class="custom-marker ${iconClass}"></span>`
          , iconSize: [16, 16]
          , iconAnchor: [8, 8]
        });
        if (item.type === 'ODC') {
          // Tambahkan marker
          const marker = L.marker(position, {
            icon
          }).addTo(map);
          marker.bindPopup(`<b>${escHtml(item.type)}</b><br>Nama : ${escHtml(item.nama)}<br>Port : ${escHtml(item.port)}<br>Port Sisa : ${escHtml(item.portSisa)}<br>Port OLT : ${escHtml(item.portOlt)}`);

          // Simpan posisi ODC berdasarkan ID
          odcMap[item.id] = position;

          // Garis dari server pusat ke ODC (warna oranye) dengan animasi modern
          createAnimatedPolyline([centerLatLng, position], {
            color: '#ff9800'
            , weight: 3
            , opacity: 0.85
          }).addTo(map);

        } else if (item.type === 'ODP') {
          const marker = L.marker(position, {
            icon
          }).addTo(map);
          marker.bindPopup(`<b>${escHtml(item.type)}</b><br>Nama : ${escHtml(item.nama)}<br>Port : ${escHtml(item.port)}<br>Port Sisa : ${escHtml(item.portSisa)}<br>Port ODC : ${escHtml(item.portOdc)}`);

          // Simpan posisi ODP
          odpMap[item.id] = position;

          // Garis dari ODP ke ODC (warna hijau) dengan animasi modern
          if (item.idOdc && odcMap[item.idOdc]) {
            createAnimatedPolyline([odcMap[item.idOdc], position], {
              color: '#4caf50'
              , weight: 3
              , opacity: 0.85
            }).addTo(map);
          }

          // Garis dari ODP ke ODP parent (warna ungu) dengan animasi modern
          if (item.idOdp) {
            if (odpMap[item.idOdp]) {
              createAnimatedPolyline([odpMap[item.idOdp], position], {
                color: '#9c27b0'
                , weight: 3
                , opacity: 0.85
              }).addTo(map);
            } else {
              odpPending.push({
                from: item.idOdp
                , to: position
              });
            }
          }
        }
      });

      // Gambar garis ODP-ODP yang pending
      odpPending.forEach(p => {
        if (odpMap[p.from]) {
          L.polyline([odpMap[p.from], p.to], {
            color: 'purple'
            , weight: 2
            , opacity: 0.7
            , dashArray: '3,5'
          }).addTo(map);
        }
      });
    })
    .catch(error => {
      console.error("Gagal load data mapping:", error);
    });
  //load odc odp
  @endif

  //pilih area untuk di pindai
  let marker;
  map.on('click', function(e) {
    const lat = e.latlng.lat.toFixed(6);
    const lng = e.latlng.lng.toFixed(6);

    document.getElementById('lat').value = lat;
    document.getElementById('lng').value = lng;

    if (marker) {
      map.removeLayer(marker);
    }

    marker = L.marker([lat, lng]).addTo(map)
      .bindPopup(`Koordinat: ${lat}, ${lng}`)
      .openPopup();
  });

</script>
@endsection

@section('content')
<div class="card p-3">

  <div class="row g-4 align-items-start">

    <div class="col-md-12">

      {{-- Map Section with Layer Switcher --}}
      <div class="card mb-4 border shadow-sm">
        <div class="card-body p-3">
          <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 px-1 gap-2">
            <small class="fw-semibold text-muted">
              <i class="mdi mdi-map-marker-radius me-1"></i> Peta Lokasi Pelanggan & Jalur Distribusi (Klik peta untuk tentukan koordinat rumah):
            </small>
            <div class="btn-group btn-group-sm shadow-xs" role="group" id="map-layer-switcher">
              <button type="button" class="btn btn-primary active btn-map-type" data-layer="googleHybrid" title="Peta Satelit dengan Nama Jalan">
                <i class="mdi mdi-satellite-variant me-1"></i> Satelit Hybrid
              </button>
              <button type="button" class="btn btn-outline-secondary btn-map-type" data-layer="googleSat" title="Citra Satelit Asli">
                <i class="mdi mdi-earth me-1"></i> Satelit Murni
              </button>
              <button type="button" class="btn btn-outline-secondary btn-map-type" data-layer="googleStreets" title="Peta Jalan Google Maps">
                <i class="mdi mdi-google-maps me-1"></i> Google Jalan
              </button>
              <button type="button" class="btn btn-outline-secondary btn-map-type" data-layer="osm" title="Peta OpenStreetMap">
                <i class="mdi mdi-map-outline me-1"></i> OSM
              </button>
            </div>
          </div>
          <div id="map" style="width: 100%; height: 420px; border-radius: 8px;"></div>
          <input type="hidden" id="lat" name="latitude" value="{{ $query->user_mikrotik?->latitude ?? '' }}">
          <input type="hidden" id="lng" name="longitude" value="{{ $query->user_mikrotik?->longitude ?? '' }}">
        </div>
      </div>

      <div id="formMapping">

        {{-- Baris 1: ODC, ODP, Keterangan --}}
        <div class="row">
          <div class="col-md-3 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <select required name="aksi" class="form-select">
                  <option value="1">Buat Data Ke Miktorik</option>
                  <option {{ optional($query->user_mikrotik)->id !== null ? 'selected' : '' }} value="2">Ambil Data
                    Miktorik
                  </option>
                </select>
                <label>AKSI</label>
              </div>
            </div>
          </div>

          <div class="col-md-3 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <select required name="kategori" id="kategori" class="form-select">
                  <option value="00">Pilih</option>
                  @foreach (Helper::getKategori() as $val)
                  <option {{ $query->user_mikrotik?->idKategori == $val->id ? 'selected' : '' }} value="{{ $val->id
                    }}">{{ $val->nama }}</option>
                  @endforeach
                </select>
                <label>Kategori</label>
              </div>
            </div>
          </div>
          <div class="col-md-3 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <select required name="paket" id="paket" class="form-select">
                  <option value="00">Pilih</option>
                  @foreach (Helper::getPaket() as $val)
                  <option {{ $query->user_mikrotik?->idPaket == $val->id ? 'selected' : '' }} value="{{ $val->id }}">{{
                    $val->nama }}</option>
                  @endforeach
                </select>
                <label>Paket</label>
              </div>
            </div>
          </div>
          <div class="col-md-3 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <select required id="odp" name="odp" class="form-select">
                  <option value="">Pilih</option>
                  @foreach (Helper::getOdp() as $val)
                  <option {{ $query->user_mikrotik?->idOdp == $val->id ? 'selected' : '' }} value="{{ $val->id
                    }}">{{ $val->nama }}</option>
                  @endforeach
                </select>
                <label>ODP</label>
              </div>
            </div>
          </div>
        </div>
        {{-- baris mikrotik --}}
        <div class="row">
          <div class="col-md-4 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <select required id="idmikrotik" name="idmikrotik" class="form-select">
                  <option value="00">Pilih</option>
                  @foreach (Helper::getMikrotik() as $val)
                  <option {{ $query->user_mikrotik?->idMikrotik == $val->id ? 'selected' : '' }} value="{{ $val->id
                    }}">{{
                    $val->kode }} | {{ $val->nama }}</option>
                  @endforeach
                </select>
                <label>Server Mikrotik</label>
              </div>
            </div>
          </div>
          <div class="col-md-2 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <input type="number" id="port" name="port" class="form-control"
                  value="{{ $query->user_mikrotik?->portOdp ?? null }}" autocomplete="off" />
                <label>Lokasi Port ODP</label>
              </div>
            </div>
          </div>
          <div class="col-md-3 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <input type="text" id="nama" name="nama" class="form-control" value="{{ $query->name ?? null }}"
                  readonly disabled />
                <input type="hidden" id="idd" name="idd" class="form-control" value="{{ $id }}" readonly />
                <label>Nama</label>
              </div>
            </div>
          </div>
          <div class="col-md-3 mb-3">
            <div class="input-group input-group-merge">
              <div class="form-floating form-floating-outline w-100">
                <input type="text" id="wa" name="wa" class="form-control" value="{{ $query->wa ?? null }}" readonly
                  disabled />
                <label>Wa</label>
              </div>
            </div>
          </div>



          <!-- Secret API Section - Dropdown dan Input -->
          <div id="secret-mikrotip-api" class="row {{ $query->user_mikrotik?->id === null ? 'd-none' : '' }}">
            <div class="col-md-4 mb-3">
              <label for="secretapi-select" class="form-label">Secret</label>
              <select name="secretapi" id="secretapi-select" class="form-select select2">
                <option value="">Pilih Secret</option>
              </select>
            </div>

            <div class="col-md-1 mb-3">
              <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline w-100">
                  <input readonly value="{{ $query->user_mikrotik?->idMikrotikUser ?? '' }}" type="text" name="id-api"
                    id="id-api" class="form-control" />
                  <label>Id Api</label>
                </div>
              </div>
            </div>

            <div class="col-md-2 mb-3">
              <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline w-100">
                  <input readonly value="{{ $query->user_mikrotik?->serviceMikrotikUser ?? '' }}" type="text"
                    name="service-api" id="service-api" class="form-control" />
                  <label>Service Api</label>
                </div>
              </div>
            </div>

            <div class="col-md-2 mb-3">
              <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline w-100">
                  <input readonly value="{{ $query->user_mikrotik?->profileMikrotikUser ?? '' }}" type="text"
                    name="profile-api" id="profile-api" class="form-control" />
                  <label>Paket Api</label>
                </div>
              </div>
            </div>
            <div class="col-md-2 mb-3">
              <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline flex-grow-1">
                  <input readonly value="{{ $query->user_mikrotik?->password ?? '' }}" type="password" autocomplete="off" name="password-api"
                    id="password-api" class="form-control" />
                  <label>password Api</label>
                </div>
                <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="#password-api" aria-label="Tampilkan password"><i class="mdi mdi-eye-outline"></i></button>
              </div>
            </div>
          </div>



          <!-- Manual Secret Input & Password -->
          <div id="manual-secret-api" class="row {{ $query->user_mikrotik?->id !== null ? 'd-none' : '' }}">
            <div class="col-md-3 mb-3">
              <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline w-100">
                  <input type="text" name="secretapi" id="secretapi-input" class="form-control"
                    placeholder="mryes22@codeteam.id" value="{{ $query->user_mikrotik?->namaMikrotikUser ?? '' }}" />
                  <label>Secret</label>
                </div>
              </div>
            </div>

            <div class="col-md-4 mb-3">
              <div class="input-group input-group-merge">
                <div class="form-floating form-floating-outline flex-grow-1">
                  <input type="password" autocomplete="new-password" id="password" name="password" class="form-control"
                    value="{{ $query->user_mikrotik?->password ?? '' }}" />
                  <label>Password Secret</label>
                </div>
                <button type="button" class="btn btn-outline-secondary pw-toggle" data-target="#password" aria-label="Tampilkan password"><i class="mdi mdi-eye-outline"></i></button>
              </div>
            </div>
          </div>

        </div>
        <div class="row">
          <div class="col-md-4 mb-3 d-flex align-items-end">
            <button type="button" id="submitMapping" class="btn btn-primary w-100">Simpan</button>
          </div>
        </div>
      </div>
    </div>


  </div>
</div>
@endsection