@extends('layouts/layoutMaster')

@php
$container = 'container-fluid px-2';
$containerNav = 'container-fluid';
$isFooter = false;
$isFlex = true;
@endphp

@section('title', 'Data Pelanggan Mapping')

@section("vendor-style")
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous" />
<style>
  /* Hilangkan padding default layout agar map benar-benar full screen */
  .layout-page {
    padding-top: 0 !important;
  }
  .content-wrapper {
    padding-top: 0 !important;
  }
  .content-wrapper > div.container-p-y,
  .content-wrapper > div.container-fluid,
  .content-wrapper > div.container-xxl {
    padding-top: 6px !important;
    padding-bottom: 6px !important;
    padding-left: 8px !important;
    padding-right: 8px !important;
  }

  .mapping-wrapper {
    display: flex;
    flex-direction: column;
    height: calc(100vh - 12px);
    width: 100%;
  }

  /* Responsif Mobile & Tablet */
  @media (max-width: 1199.98px) {
    .mapping-wrapper {
      height: calc(100dvh - 68px) !important;
    }
  }

  @media (max-width: 767.98px) {
    .content-wrapper > div.container-p-y,
    .content-wrapper > div.container-fluid,
    .content-wrapper > div.container-xxl {
      padding: 4px 6px !important;
    }

    .mapping-wrapper {
      height: calc(100dvh - 62px) !important;
    }

    .mapping-toolbar {
      padding: 6px 8px !important;
      margin-bottom: 6px !important;
      overflow-x: auto !important;
      flex-wrap: nowrap !important;
      white-space: nowrap !important;
      gap: 6px !important;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: none;
      /* Pudar di kanan: tanda toolbar bisa digeser */
      -webkit-mask-image: linear-gradient(to right, #000 88%, transparent);
      mask-image: linear-gradient(to right, #000 88%, transparent);
      padding-right: 32px !important;
    }

    .mapping-toolbar::-webkit-scrollbar {
      display: none;
    }

    .mapping-toolbar .btn-group,
    .mapping-toolbar .btn,
    .mapping-toolbar > div {
      flex-shrink: 0 !important;
    }

    .mapping-toolbar .btn {
      padding: 4px 8px !important;
      font-size: 0.72rem !important;
    }

    #map-container {
      min-height: calc(100dvh - 120px) !important;
      border-radius: 6px !important;
    }

    #map {
      min-height: calc(100dvh - 120px) !important;
      border-radius: 6px !important;
    }
  }

  .mapping-toolbar {
    background: #ffffff;
    border-radius: 8px;
    padding: 7px 12px;
    margin-bottom: 8px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.06);
    border: 1px solid #e2e8f0;
    flex-shrink: 0;
  }
  html.dark-style .mapping-toolbar {
    background: var(--mryes-surface, #1e293b);
    border-color: rgba(255, 255, 255, 0.08);
  }

  #map-container {
    position: relative;
    flex-grow: 1;
    width: 100%;
    min-height: 580px;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
    border: 1px solid #cbd5e1;
  }

  #map {
    width: 100% !important;
    height: 100% !important;
    min-height: 580px;
    position: relative;
    z-index: 1;
    border-radius: 8px;
  }

  .filter-overlay {
    position: relative;
    z-index: 9991;
  }

  /* Pastikan tombol toggle distance dan name selalu terlihat */
  #toggle-distance,
  #toggle-name {
    display: inline-block !important;
    visibility: visible !important;
    opacity: 1 !important;
    position: relative !important;
  }

  /* Pastikan map container tidak membuat stacking context yang mengganggu */
  #map.leaflet-container {
    z-index: 1 !important;
    position: relative !important;
  }

  /* Pastikan leaflet container memiliki z-index rendah */
  .leaflet-container {
    z-index: 1 !important;
    position: relative !important;
  }

  .leaflet-pane {
    z-index: 1 !important;
  }

  .leaflet-map-pane {
    z-index: 1 !important;
  }

  .leaflet-tile-pane {
    z-index: 1 !important;
  }

  .leaflet-overlay-pane {
    z-index: 2 !important;
  }

  .leaflet-shadow-pane {
    z-index: 3 !important;
  }

  .leaflet-marker-pane {
    z-index: 4 !important;
  }

  .leaflet-tooltip-pane {
    z-index: 5 !important;
  }

  .leaflet-popup-pane {
    z-index: 6 !important;
  }

  .leaflet-top,
  .leaflet-bottom {
    z-index: 7 !important;
  }

  .leaflet-control {
    z-index: 7 !important;
  }

  /* Perbaiki z-index untuk dropdown menu agar muncul di atas map */
  .dropdown-menu {
    z-index: 9999 !important;
  }

  .dropdown {
    z-index: 9999 !important;
  }

  .dropdown.show {
    z-index: 9999 !important;
  }

  .dropdown-toggle::after {
    z-index: 10000 !important;
  }

  /* Perbaiki z-index untuk menu horizontal (menu-sub) - hanya z-index, jangan ubah position */
  .menu-sub {
    z-index: 9999 !important;
  }

  .menu-dropdown {
    z-index: 9999 !important;
  }

  .menu-item.menu-dropdown {
    z-index: 9999 !important;
  }

  .menu-item.menu-dropdown.open {
    z-index: 9999 !important;
  }

  .menu-horizontal {
    z-index: 9998 !important;
  }

  .layout-menu-horizontal {
    z-index: 9998 !important;
  }

  /* Pastikan semua elemen dropdown di atas map */
  body .dropdown-menu {
    z-index: 9999 !important;
  }

  body .navbar .dropdown-menu {
    z-index: 9999 !important;
  }

  body .menu-sub {
    z-index: 9999 !important;
  }

  /* Pastikan parent element dropdown juga di atas */
  .navbar-nav .dropdown {
    z-index: 9999 !important;
  }

  .navbar-nav .nav-item.dropdown {
    z-index: 9999 !important;
  }

  /* Pastikan semua elemen di navbar di atas map */
  .layout-navbar .dropdown-menu {
    z-index: 9999 !important;
  }

  .layout-navbar .navbar-nav {
    z-index: 9999 !important;
  }

  .layout-navbar .nav-item {
    z-index: 9999 !important;
  }

  /* Pastikan layout wrapper tidak menghalangi */
  .layout-wrapper {
    z-index: 10 !important;
  }

  .layout-navbar {
    z-index: 9998 !important;
  }

  /* Pastikan content wrapper di atas map */
  .content-wrapper {
    z-index: 10 !important;
  }

  .layout-page {
    z-index: 10 !important;
  }

  .offcanvas {
    z-index: 1055 !important;
  }

  .modal {
    z-index: 1060 !important;
  }

  .btn-group {
    z-index: 1050 !important;
    position: relative !important;
  }

  /* Pastikan card dan form di atas map */
  .card {
    position: relative;
    z-index: 10 !important;
  }

  /* Pastikan navbar dan menu di atas map */
  .layout-navbar {
    z-index: 9998 !important;
    position: relative !important;
  }

  .navbar {
    z-index: 9998 !important;
    position: relative !important;
  }

  .navbar-brand,
  .navbar-nav,
  .navbar-nav .nav-link {
    z-index: 9998 !important;
    position: relative !important;
  }

  /* Pastikan dropdown di navbar juga di atas map */
  .navbar .dropdown-menu {
    z-index: 9999 !important;
    position: absolute !important;
  }

  .navbar .dropdown {
    z-index: 9999 !important;
    position: relative !important;
  }

  .navbar .dropdown.show {
    z-index: 9999 !important;
  }

  /* Pastikan tooltip dan popover di atas map */
  .tooltip {
    z-index: 1070 !important;
  }

  .popover {
    z-index: 1060 !important;
  }

  /* Pastikan select2 dropdown di atas map */
  .select2-container {
    z-index: 1050 !important;
  }

  .select2-dropdown {
    z-index: 1051 !important;
  }

  .custom-marker {
    border-radius: 50%;
    width: 16px;
    height: 16px;
    display: block;
    border: 2px solid white;
    box-shadow: 0 0 2px rgba(0, 0, 0, 0.5);
  }

  .odc-icon {
    background-color: orange;
  }

  .odp-icon {
    background-color: green;
  }

  .distance-label {
    background: rgba(255, 255, 255, 0.8);
    padding: 2px 4px;
    border-radius: 4px;
    font-size: 10px;
    color: #333;
    border: 1px solid #ccc;
  }

  .name-label {
    background: rgba(255, 255, 255, 0.95);
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 500;
    color: #333;
    border: 1px solid #007bff;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
    white-space: nowrap;
  }

  .custom-marker {
    animation: pulse 2s infinite;
  }

  @keyframes pulse {
    0%, 100% {
      transform: scale(1);
      opacity: 1;
    }
    50% {
      transform: scale(1.1);
      opacity: 0.8;
    }
  }

  .leaflet-control-fullscreen-btn {
    width: 34px;
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    cursor: pointer;
    background: #fff;
    border: none;
    text-decoration: none;
    color: #333;
  }
  .leaflet-control-fullscreen-btn:hover {
    background: #f4f4f4;
  }

  /* Filter panel inside map (visible in fullscreen) */
  .leaflet-control-filter-panel {
    display: none;
    background: rgba(255, 255, 255, 0.95);
    border-radius: 8px;
    padding: 10px 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
    max-width: 420px;
  }

  /* Show filter panel only when map is fullscreen */
  #map:fullscreen .leaflet-control-filter-panel,
  #map:-webkit-full-screen .leaflet-control-filter-panel {
    display: block !important;
  }

  .filter-panel-title {
    font-size: 12px;
    font-weight: 600;
    color: #333;
    margin-bottom: 6px;
  }

  .filter-panel-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-bottom: 6px;
  }

  .filter-panel-buttons .fp-btn {
    padding: 4px 10px;
    font-size: 11px;
    border: 1px solid #7c7c7c;
    border-radius: 4px;
    cursor: pointer;
    background: #fff;
    color: #333;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all 0.2s;
  }

  .filter-panel-buttons .fp-btn:hover {
    background: #e9ecef;
  }

  .filter-panel-buttons .fp-btn.fp-active {
    background: #696cff;
    color: #fff;
    border-color: #696cff;
  }

  .filter-panel-toggles {
    display: flex;
    gap: 4px;
    border-top: 1px solid #ddd;
    padding-top: 6px;
  }

  .filter-panel-toggles .fp-toggle {
    padding: 3px 8px;
    font-size: 10px;
    border: 1px solid #7c7c7c;
    border-radius: 4px;
    cursor: pointer;
    background: #fff;
    color: #555;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    transition: all 0.2s;
  }

  .filter-panel-toggles .fp-toggle:hover {
    background: #e9ecef;
  }

  .filter-panel-toggles .fp-toggle.fp-on {
    background: #6c757d;
    color: #fff;
    border-color: #6c757d;
  }

  /* Legenda keterangan marker */
  .map-legend {
    background: rgba(255, 255, 255, 0.96);
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 8px 10px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18);
    font-size: 11px;
    color: #1f2937;
    line-height: 1.5;
  }

  .map-legend .legend-title {
    font-weight: 700;
    margin-bottom: 4px;
    color: #0f172a;
  }

  .map-legend .legend-sub {
    font-weight: 600;
    margin: 5px 0 2px;
    color: #475569;
    border-top: 1px solid #e2e8f0;
    padding-top: 4px;
  }

  .map-legend .legend-row {
    display: flex;
    align-items: center;
    gap: 6px;
  }

  .map-legend .legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    border: 1.5px solid #fff;
    box-shadow: 0 0 1px rgba(0, 0, 0, 0.4);
    flex-shrink: 0;
  }
</style>
@endsection


@section("vendor-script")
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
@endsection

@section('page-script')

<script>
  // Perbaiki z-index dropdown saat dibuka - hanya z-index, jangan ubah position
  $(document).on('show.bs.dropdown', '.dropdown', function() {
    $(this).css('z-index', '9999');
    $(this).find('.dropdown-menu').css('z-index', '9999');
    // Pastikan parent juga memiliki z-index tinggi
    $(this).closest('.navbar-nav, .navbar, .layout-navbar').css('z-index', '9998');
  });

  $(document).on('shown.bs.dropdown', '.dropdown', function() {
    $(this).css('z-index', '9999');
    $(this).find('.dropdown-menu').css('z-index', '9999');
    // Pastikan parent juga memiliki z-index tinggi
    $(this).closest('.navbar-nav, .navbar, .layout-navbar').css('z-index', '9998');
  });

  // Pastikan saat dropdown ditutup, z-index tetap tinggi untuk navbar
  $(document).on('hide.bs.dropdown', '.dropdown', function() {
    $(this).closest('.navbar-nav, .navbar, .layout-navbar').css('z-index', '9998');
  });

  // Perbaiki z-index untuk menu horizontal (menu-sub)
  function fixMenuZIndex() {
    // Pastikan menu-sub selalu di atas map - hanya z-index, jangan ubah position
    $('.menu-sub').css('z-index', '9999');
    $('.menu-dropdown').css('z-index', '9999');
    $('.menu-item.menu-dropdown').css('z-index', '9999');
    $('.menu-horizontal, .layout-menu-horizontal').css('z-index', '9998');
    $('.menu-item.menu-dropdown.open').css('z-index', '9999');
  }

  $(document).ready(function() {
    fixMenuZIndex();
    
    // Update z-index saat menu dibuka/ditutup
    $(document).on('click', '.menu-toggle', function() {
      setTimeout(fixMenuZIndex, 50);
    });

    // Observer untuk perubahan class
    const observer = new MutationObserver(function(mutations) {
      mutations.forEach(function(mutation) {
        if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
          setTimeout(fixMenuZIndex, 10);
        }
      });
    });

    // Observe semua menu-item
    $('.menu-item.menu-dropdown').each(function() {
      observer.observe(this, {
        attributes: true,
        attributeFilter: ['class']
      });
    });
  });

  const latitude = "{{ config('services.mapping.latitude-server') }}";
  const longitude = "{{ config('services.mapping.longitude-server') }}";
  const centerLatLng = [parseFloat(latitude), parseFloat(longitude)];

  // Inisialisasi peta
  const map = L.map('map', { maxZoom: 21 }).setView(centerLatLng, 13);

  // Resize handler agar ukuran map selalu maksimal & mulus
  setTimeout(function() {
    map.invalidateSize();
  }, 250);
  window.addEventListener('resize', function() {
    map.invalidateSize();
  });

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

  // Default aktif: Google Satelit Hybrid
  googleHybrid.addTo(map);

  const baseMaps = {
    "Satelit Hybrid": googleHybrid,
    "Satelit Murni": googleSat
  };

  // Kontrol layer Leaflet bawaan (pojok kanan atas)
  L.control.layers(baseMaps, null, { position: 'topright' }).addTo(map);

  // Event handler tombol switcher visual
  $(document).on('click', '.btn-map-type', function() {
    const selected = $(this).data('layer');
    [googleHybrid, googleSat].forEach(l => {
      if (map.hasLayer(l)) map.removeLayer(l);
    });

    if (selected === 'googleHybrid') googleHybrid.addTo(map);
    else if (selected === 'googleSat') googleSat.addTo(map);

    $('.btn-map-type').removeClass('btn-primary active').addClass('btn-outline-secondary');
    $(this).removeClass('btn-outline-secondary').addClass('btn-primary active');
  });

  // Sinkronisasi tombol ketika layer diganti via Leaflet control
  map.on('baselayerchange', function(e) {
    $('.btn-map-type').removeClass('btn-primary active').addClass('btn-outline-secondary');
    if (e.layer === googleHybrid) $('[data-layer="googleHybrid"]').removeClass('btn-outline-secondary').addClass('btn-primary active');
    else if (e.layer === googleSat) $('[data-layer="googleSat"]').removeClass('btn-outline-secondary').addClass('btn-primary active');
  });

  // Custom fullscreen control (native browser API)
  L.Control.FullscreenCustom = L.Control.extend({
    options: { position: 'topleft' },
    onAdd: function(map) {
      const container = L.DomUtil.create('div', 'leaflet-bar leaflet-control');
      const btn = L.DomUtil.create('a', 'leaflet-control-fullscreen-btn', container);
      btn.href = '#';
      btn.title = 'Fullscreen';
      btn.innerHTML = '&#x26F6;';
      btn.setAttribute('role', 'button');

      L.DomEvent.disableClickPropagation(container);
      L.DomEvent.on(btn, 'click', function(e) {
        L.DomEvent.preventDefault(e);
        const mapEl = map.getContainer();
        if (!document.fullscreenElement) {
          mapEl.requestFullscreen().then(() => {
            btn.innerHTML = '&#x2716;';
            btn.title = 'Keluar Fullscreen';
            setTimeout(() => map.invalidateSize(), 200);
          }).catch(() => {});
        } else {
          document.exitFullscreen().then(() => {
            btn.innerHTML = '&#x26F6;';
            btn.title = 'Fullscreen';
            setTimeout(() => map.invalidateSize(), 200);
          }).catch(() => {});
        }
      });

      document.addEventListener('fullscreenchange', function() {
        if (!document.fullscreenElement) {
          btn.innerHTML = '&#x26F6;';
          btn.title = 'Fullscreen';
          setTimeout(() => map.invalidateSize(), 200);
        }
      });

      return container;
    }
  });
  map.addControl(new L.Control.FullscreenCustom());

  // Filter panel control (visible only in fullscreen)
  L.Control.FilterPanel = L.Control.extend({
    options: { position: 'topleft' },
    onAdd: function(map) {
      const container = L.DomUtil.create('div', 'leaflet-control leaflet-control-filter-panel');
      L.DomEvent.disableClickPropagation(container);
      L.DomEvent.disableScrollPropagation(container);

      container.innerHTML = `
        <div class="filter-panel-title">Filter Tampilan</div>
        <div class="filter-panel-buttons">
          <a href="#" class="fp-btn fp-active" data-fp-filter="all">Semua</a>
          <a href="#" class="fp-btn" data-fp-filter="odc">ODC</a>
          <a href="#" class="fp-btn" data-fp-filter="odp">ODP</a>
          <a href="#" class="fp-btn" data-fp-filter="user">Pelanggan</a>
        </div>
        <div class="filter-panel-toggles">
          <a href="#" class="fp-toggle fp-on" id="fp-toggle-distance">Jarak: ON</a>
          <a href="#" class="fp-toggle" id="fp-toggle-name">Nama: OFF</a>
          <a href="#" class="fp-toggle" id="fp-toggle-user-name">Pelanggan: OFF</a>
        </div>
      `;

      // Filter buttons
      container.querySelectorAll('.fp-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
          e.preventDefault();
          const type = this.getAttribute('data-fp-filter');
          // Update active state in this panel
          container.querySelectorAll('.fp-btn').forEach(b => b.classList.remove('fp-active'));
          this.classList.add('fp-active');
          // Call the global filter function
          if (typeof window.filterMap === 'function') {
            window.filterMap(type);
          }
          // Sync external buttons
          document.querySelectorAll('[id^="filter-"]').forEach(b => {
            b.classList.remove('active', 'btn-primary');
            b.classList.add('btn-outline-primary');
          });
          const extBtn = document.getElementById('filter-' + type);
          if (extBtn) {
            extBtn.classList.add('active');
            extBtn.classList.remove('btn-outline-primary');
            extBtn.classList.add('btn-primary');
          }
        });
      });

      // Distance toggle
      const fpDistBtn = container.querySelector('#fp-toggle-distance');
      fpDistBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (typeof window.toggleDistanceLabels === 'function') {
          window.toggleDistanceLabels();
        }
        // Sync state
        if (distanceLabelsVisible) {
          this.textContent = 'Jarak: ON';
          this.classList.add('fp-on');
        } else {
          this.textContent = 'Jarak: OFF';
          this.classList.remove('fp-on');
        }
      });

      // Name toggle (ODC & ODP)
      const fpNameBtn = container.querySelector('#fp-toggle-name');
      fpNameBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (typeof window.toggleNameLabels === 'function') {
          window.toggleNameLabels();
        }
        if (nameLabelsVisible) {
          this.textContent = 'Nama: ON';
          this.classList.add('fp-on');
        } else {
          this.textContent = 'Nama: OFF';
          this.classList.remove('fp-on');
        }
      });

      // User name toggle (Pelanggan)
      const fpUserNameBtn = container.querySelector('#fp-toggle-user-name');
      fpUserNameBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (typeof window.toggleUserNameLabels === 'function') {
          window.toggleUserNameLabels();
        }
        if (userNameLabelsVisible) {
          this.textContent = 'Pelanggan: ON';
          this.classList.add('fp-on');
        } else {
          this.textContent = 'Pelanggan: OFF';
          this.classList.remove('fp-on');
        }
      });

      return container;
    }
  });
  map.addControl(new L.Control.FilterPanel());

  // Warna status koneksi pelanggan (dipakai marker + popup + legenda)
  const STATUS_PELANGGAN = {
    online:  { color: '#22c55e', label: 'Online' },
    offline: { color: '#ef4444', label: 'Offline' },
    isolir:  { color: '#f59e0b', label: 'Isolir' },
  };

  // Legenda keterangan marker (pojok kiri bawah)
  const Legend = L.Control.extend({
    options: { position: 'bottomleft' },
    onAdd: function () {
      const div = L.DomUtil.create('div', 'map-legend');
      const row = (c, t) => `<div class="legend-row"><span class="legend-dot" style="background:${c}"></span>${t}</div>`;
      div.innerHTML =
        '<div class="legend-title">Keterangan</div>' +
        row('#ff9800', 'ODC') +
        row('#008000', 'ODP') +
        '<div class="legend-sub">Pelanggan</div>' +
        row(STATUS_PELANGGAN.online.color, 'Online') +
        row(STATUS_PELANGGAN.offline.color, 'Offline') +
        row(STATUS_PELANGGAN.isolir.color, 'Isolir');
      L.DomEvent.disableClickPropagation(div);
      return div;
    }
  });
  map.addControl(new Legend());

  // Marker Server Pusat
  L.marker(centerLatLng)
    .addTo(map)
    .bindPopup('<b>Server Kang Wifi</b>')
    .openPopup();


  function tampilkanJarakGaris(p1, p2, satuan = 'm', type = 'all') {
    const distance = map.distance(p1, p2); // dalam meter
    const midPoint = [
      (p1[0] + p2[0]) / 2,
      (p1[1] + p2[1]) / 2
    ];

    let label = satuan === 'km' && distance > 1000
      ? (distance / 1000).toFixed(2) + ' km'
      : distance.toFixed(0) + ' m';

    const tooltip = L.tooltip({
      permanent: true,
      direction: 'center',
      className: 'distance-label'
    })
    .setLatLng(midPoint)
    .setContent(label)
    .addTo(map);
    
    // Simpan type untuk filter
    tooltip.options.type = type;
    allDistanceLabels.push(tooltip);
    
    return tooltip;
  }


  // Fungsi untuk membuat animated polyline modern dengan efek garis bergerak
  function createAnimatedPolyline(coordinates, options = {}) {
    const defaultOptions = {
      color: '#3388ff',
      weight: 3,
      opacity: 0.85,
      smoothFactor: 1
    };
    
    const finalOptions = { ...defaultOptions, ...options };
    
    // Buat polyline dengan dash array untuk efek animasi
    const polyline = L.polyline(coordinates, {
      color: finalOptions.color,
      weight: finalOptions.weight,
      opacity: finalOptions.opacity,
      smoothFactor: finalOptions.smoothFactor,
      className: 'animated-polyline'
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

let odcMap = {};
let odpMap = {};
let odpPending = [];
let allMarkers = []; // Simpan semua marker untuk filter
let allPolylines = []; // Simpan semua polyline untuk filter
let allDistanceLabels = []; // Simpan semua label jarak untuk filter
let allNameLabels = []; // Simpan semua label nama untuk filter (ODC & ODP)
let allUserNameLabels = []; // Simpan label nama user/pelanggan
let nameLabelsVisible = false; // Status tampilan label nama ODC/ODP
let userNameLabelsVisible = false; // Status tampilan label nama pelanggan
let distanceLabelsVisible = true; // Status tampilan label jarak

// Fungsi untuk filter tampilan
window.filterMap = function(type) {
  // Filter markers terlebih dahulu
  allMarkers.forEach(marker => {
    const markerType = marker.options.type;
    if (type === 'all' || markerType === type) {
      if (!map.hasLayer(marker)) {
        marker.addTo(map);
      }
    } else {
      if (map.hasLayer(marker)) {
        map.removeLayer(marker);
      }
    }
  });

  // Filter polylines - tampilkan jika type sesuai dengan filter
  allPolylines.forEach(polyline => {
    if (!polyline || !polyline.options) return; // Skip jika polyline tidak valid
    
    const polylineType = polyline.options.type;
    let shouldShow = false;
    
    if (type === 'all') {
      shouldShow = true;
    } else if (type === 'odc') {
      // Tampilkan garis server->ODC (type: 'odc')
      shouldShow = polylineType === 'odc';
    } else if (type === 'odp') {
      // Tampilkan garis ODC->ODP (type: 'odp') dan ODP->ODP parent (type: 'odp_parent')
      shouldShow = polylineType === 'odp' || polylineType === 'odp_parent';
    } else if (type === 'user') {
      // Tampilkan garis ODP->User (type: 'user')
      shouldShow = polylineType === 'user';
    }
    
    try {
      if (shouldShow) {
        // Pastikan polyline ditambahkan ke map
        if (!map.hasLayer(polyline)) {
          polyline.addTo(map);
        }
      } else {
        // Hapus polyline dari map jika tidak sesuai filter
        if (map.hasLayer(polyline)) {
          map.removeLayer(polyline);
        }
      }
    } catch (e) {
      console.error('Error filtering polyline:', e);
    }
  });

  // Filter distance labels
  allDistanceLabels.forEach(label => {
    const labelType = label.options.type;
    let shouldShow = false;
    
    if (type === 'all') {
      shouldShow = true;
    } else if (type === 'odc') {
      shouldShow = labelType === 'odc';
    } else if (type === 'odp') {
      shouldShow = labelType === 'odp';
    } else if (type === 'user') {
      shouldShow = labelType === 'user';
    }
    
    // Hanya tampilkan jika sesuai filter DAN distance labels visible
    if (shouldShow && distanceLabelsVisible) {
      if (!map.hasLayer(label)) {
        label.addTo(map);
      }
    } else {
      if (map.hasLayer(label)) {
        map.removeLayer(label);
      }
    }
  });

  // Filter name labels (ODC & ODP)
  allNameLabels.forEach(label => {
    const labelType = label.options.type;
    let shouldShow = false;

    if (type === 'all') {
      shouldShow = true;
    } else if (type === 'odc') {
      shouldShow = labelType === 'odc';
    } else if (type === 'odp') {
      shouldShow = labelType === 'odp';
    }

    if (shouldShow && nameLabelsVisible) {
      if (!map.hasLayer(label)) {
        label.addTo(map);
      }
    } else {
      if (map.hasLayer(label)) {
        map.removeLayer(label);
      }
    }
  });

  // Filter user name labels (terpisah)
  allUserNameLabels.forEach(label => {
    let shouldShow = (type === 'all' || type === 'user');

    if (shouldShow && userNameLabelsVisible) {
      if (!map.hasLayer(label)) {
        label.addTo(map);
      }
    } else {
      if (map.hasLayer(label)) {
        map.removeLayer(label);
      }
    }
  });
}

// Fungsi untuk toggle show/hide jarak
window.toggleDistanceLabels = function() {
  distanceLabelsVisible = !distanceLabelsVisible;
  
  const toggleBtn = document.getElementById('toggle-distance');
  const labelText = document.getElementById('distance-label-text');
  
  if (distanceLabelsVisible) {
    labelText.textContent = 'Sembunyikan';
    toggleBtn.classList.remove('btn-outline-secondary');
    toggleBtn.classList.add('btn-secondary');
  } else {
    labelText.textContent = 'Tampilkan';
    toggleBtn.classList.remove('btn-secondary');
    toggleBtn.classList.add('btn-outline-secondary');
  }
  
  // Update semua distance labels berdasarkan status
  allDistanceLabels.forEach(label => {
    if (distanceLabelsVisible) {
      // Tampilkan label jika sesuai dengan filter aktif
      const currentFilter = document.querySelector('[id^="filter-"].active')?.id?.replace('filter-', '') || 'all';
      const labelType = label.options.type;
      let shouldShow = false;
      
      if (currentFilter === 'all') {
        shouldShow = true;
      } else if (currentFilter === 'odc') {
        shouldShow = labelType === 'odc';
      } else if (currentFilter === 'odp') {
        shouldShow = labelType === 'odp';
      } else if (currentFilter === 'user') {
        shouldShow = labelType === 'user';
      }
      
      if (shouldShow && !map.hasLayer(label)) {
        label.addTo(map);
      }
    } else {
      // Sembunyikan semua label
      if (map.hasLayer(label)) {
        map.removeLayer(label);
      }
    }
  });
}

// Fungsi untuk membuat label nama
function tampilkanNamaLabel(position, nama, type = 'all') {
  const nameLabel = L.tooltip({
    permanent: true,
    direction: 'top',
    className: 'name-label',
    offset: [0, -10]
  })
  .setLatLng(position)
  .setContent(escHtml(nama));

  nameLabel.options.type = type;

  // Pisahkan array: user ke allUserNameLabels, sisanya ke allNameLabels
  if (type === 'user') {
    allUserNameLabels.push(nameLabel);
  } else {
    allNameLabels.push(nameLabel);
  }

  return nameLabel;
}


// Toggle show/hide nama ODC & ODP
window.toggleNameLabels = function() {
  nameLabelsVisible = !nameLabelsVisible;

  const toggleBtn = document.getElementById('toggle-name');
  const labelText = document.getElementById('name-label-text');

  if (nameLabelsVisible) {
    labelText.textContent = 'Sembunyikan';
    toggleBtn.classList.remove('btn-outline-secondary');
    toggleBtn.classList.add('btn-secondary');
  } else {
    labelText.textContent = 'Tampilkan';
    toggleBtn.classList.remove('btn-secondary');
    toggleBtn.classList.add('btn-outline-secondary');
  }

  // Sync fullscreen panel button
  const fpBtn = document.getElementById('fp-toggle-name');
  if (fpBtn) {
    fpBtn.textContent = nameLabelsVisible ? 'Nama: ON' : 'Nama: OFF';
    fpBtn.classList.toggle('fp-on', nameLabelsVisible);
  }

  const currentFilter = document.querySelector('[id^="filter-"].active')?.id?.replace('filter-', '') || 'all';

  allNameLabels.forEach(label => {
    if (nameLabelsVisible) {
      const labelType = label.options.type;
      let shouldShow = (currentFilter === 'all') || (currentFilter === labelType);
      if (shouldShow && !map.hasLayer(label)) {
        label.addTo(map);
      }
    } else {
      if (map.hasLayer(label)) {
        map.removeLayer(label);
      }
    }
  });
}

// Toggle show/hide nama Pelanggan (terpisah)
window.toggleUserNameLabels = function() {
  userNameLabelsVisible = !userNameLabelsVisible;

  const toggleBtn = document.getElementById('toggle-user-name');
  const labelText = document.getElementById('user-name-label-text');

  if (userNameLabelsVisible) {
    labelText.textContent = 'Sembunyikan';
    toggleBtn.classList.remove('btn-outline-info');
    toggleBtn.classList.add('btn-info');
  } else {
    labelText.textContent = 'Tampilkan';
    toggleBtn.classList.remove('btn-info');
    toggleBtn.classList.add('btn-outline-info');
  }

  // Sync fullscreen panel button
  const fpBtn = document.getElementById('fp-toggle-user-name');
  if (fpBtn) {
    fpBtn.textContent = userNameLabelsVisible ? 'Pelanggan: ON' : 'Pelanggan: OFF';
    fpBtn.classList.toggle('fp-on', userNameLabelsVisible);
  }

  const currentFilter = document.querySelector('[id^="filter-"].active')?.id?.replace('filter-', '') || 'all';

  allUserNameLabels.forEach(label => {
    if (userNameLabelsVisible) {
      let shouldShow = (currentFilter === 'all' || currentFilter === 'user');
      if (shouldShow && !map.hasLayer(label)) {
        label.addTo(map);
      }
    } else {
      if (map.hasLayer(label)) {
        map.removeLayer(label);
      }
    }
  });
}

fetch(`/mapping/json/mapping/show/user`)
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
        className: '',
        html: `<span class="custom-marker ${iconClass}"></span>`,
        iconSize: [16, 16],
        iconAnchor: [8, 8]
      });

      if (item.type === 'ODC') {
        // Simpan marker & posisi ODC
        const marker = L.marker(position, { icon, type: 'odc' }).addTo(map);
        marker.bindPopup(`<b>ODC</b><br>Nama: ${escHtml(item.nama)}
        <br>Port: ${escHtml(item.port)}
        <br>Port Sisa: ${escHtml(item.portSisa)}
        <br>Port OLT: ${escHtml(item.portOlt)}
        <br>Total ODP: ${escHtml(item.totalOdp)}
        <br>Total User: ${escHtml(item.countUser)}
        `);
        odcMap[item.id] = position;
        allMarkers.push(marker);
        
        // Tambahkan label nama
        const nameLabel = tampilkanNamaLabel(position, item.nama, 'odc');
        if (nameLabelsVisible) {
          nameLabel.addTo(map);
        }

        // Garis dari server pusat ke ODC dengan animasi modern
        const polyline = createAnimatedPolyline([centerLatLng, position], {
          color: '#ff9800',
          weight: 3,
          opacity: 0.85,
          type: 'odc'
        });
        polyline.addTo(map);
        allPolylines.push(polyline);
        
        // Tampilkan jarak secara otomatis
        tampilkanJarakGaris(centerLatLng, position, 'm', 'odc');
      }

      else if (item.type === 'ODP') {
        // Simpan marker & posisi ODP
        const marker = L.marker(position, { icon, type: 'odp' }).addTo(map);
        marker.bindPopup(`<b>ODP</b><br>Nama: ${escHtml(item.nama)}<br>Port: ${escHtml(item.port)}<br>Port Sisa: ${escHtml(item.portSisa)}
        <br>Port ODC: ${escHtml(item.portOdc)}
        <br>Total User: ${escHtml(item.countUser)}
        `);
        odpMap[item.id] = position;
        allMarkers.push(marker);
        
        // Tambahkan label nama
        const nameLabel = tampilkanNamaLabel(position, item.nama, 'odp');
        if (nameLabelsVisible) {
          nameLabel.addTo(map);
        }

        // Jika ODC-nya sudah tersedia dengan animasi modern
        if (item.idOdc && odcMap[item.idOdc]) {
          const polyline = createAnimatedPolyline([odcMap[item.idOdc], position], {
            color: '#4caf50',
            weight: 3,
            opacity: 0.85,
            type: 'odp'
          });
          polyline.addTo(map);
          allPolylines.push(polyline);
          // Tampilkan jarak secara otomatis
          tampilkanJarakGaris(odcMap[item.idOdc], position, 'm', 'odp');
        }

        // Garis dari ODP ke ODP parent (warna ungu) dengan animasi modern
        if (item.idOdp) {
          if (odpMap[item.idOdp]) {
            const polyline = createAnimatedPolyline([odpMap[item.idOdp], position], {
              color: '#9c27b0',
              weight: 3,
              opacity: 0.85,
              type: 'odp_parent'
            });
            polyline.addTo(map);
            allPolylines.push(polyline);
            // Tampilkan jarak secara otomatis
            tampilkanJarakGaris(odpMap[item.idOdp], position, 'm', 'odp');
          } else {
            odpPending.push({ from: item.idOdp, to: position });
          }
        }
      }

      else if (item.type === 'USER') {
        const st = STATUS_PELANGGAN[item.status] || STATUS_PELANGGAN.offline;
        const userIcon = L.divIcon({
          className: '',
          html: `<span class="custom-marker" style="background-color: ${st.color};"></span>`,
          iconSize: [16, 16],
          iconAnchor: [8, 8]
        });

        const marker = L.marker(position, { icon: userIcon, type: 'user' }).addTo(map);
        marker.bindPopup(`<b>USER</b>
        <br>ID User: ${escHtml(item.idUser)}
        <br>Nama: ${escHtml(item.nama)}
        <br>Status: <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${st.color};margin:0 4px -1px 0;"></span>${st.label}
        <br>Kategori: ${escHtml(item.kategori)}
        <br>Paket: ${escHtml(item.paket)}`);
        allMarkers.push(marker);

        // Tambahkan label nama user
        const nameLabel = tampilkanNamaLabel(position, item.nama, 'user');
        if (userNameLabelsVisible) {
          nameLabel.addTo(map);
        }

        // Jika ODP-nya sudah tersedia dengan animasi modern
        if (item.idOdp && odpMap[item.idOdp]) {
          const polyline = createAnimatedPolyline([odpMap[item.idOdp], position], {
            color: '#2196f3',
            weight: 3,
            opacity: 0.85,
            type: 'user'
          });
          polyline.addTo(map);
          allPolylines.push(polyline);
          // Tampilkan jarak secara otomatis
          tampilkanJarakGaris(odpMap[item.idOdp], position, 'm', 'user');
        }
      }
    });

    // Gambar garis ODP-ODP yang pending dengan animasi modern
    odpPending.forEach(p => {
      if (odpMap[p.from]) {
        const polyline = createAnimatedPolyline([odpMap[p.from], p.to], {
          color: '#9c27b0',
          weight: 3,
          opacity: 0.85,
          type: 'odp_parent'
        });
        polyline.addTo(map);
        allPolylines.push(polyline);
        // Tampilkan jarak secara otomatis
        tampilkanJarakGaris(odpMap[p.from], p.to, 'm', 'odp');
      }
    });

    // Update fungsi filter untuk update button state setelah filterMap didefinisikan
    if (typeof window.filterMap !== 'undefined') {
      const originalFilterMap = window.filterMap;
      window.filterMap = function(type) {
        originalFilterMap(type);

        // Update external button states
        document.querySelectorAll('[id^="filter-"]').forEach(btn => {
          btn.classList.remove('active');
          btn.classList.add('btn-outline-primary');
          btn.classList.remove('btn-primary');
        });

        const activeBtn = document.getElementById(`filter-${type}`);
        if (activeBtn) {
          activeBtn.classList.add('active');
          activeBtn.classList.remove('btn-outline-primary');
          activeBtn.classList.add('btn-primary');
        }

        // Sync in-map filter panel buttons
        document.querySelectorAll('.fp-btn').forEach(b => b.classList.remove('fp-active'));
        const fpBtn = document.querySelector(`.fp-btn[data-fp-filter="${type}"]`);
        if (fpBtn) fpBtn.classList.add('fp-active');
      };
    }

    // Sync in-map toggle states after data loaded
    const fpDist = document.getElementById('fp-toggle-distance');
    const fpName = document.getElementById('fp-toggle-name');
    const fpUserName = document.getElementById('fp-toggle-user-name');
    if (fpDist) {
      fpDist.textContent = distanceLabelsVisible ? 'Jarak: ON' : 'Jarak: OFF';
      fpDist.classList.toggle('fp-on', distanceLabelsVisible);
    }
    if (fpName) {
      fpName.textContent = nameLabelsVisible ? 'Nama: ON' : 'Nama: OFF';
      fpName.classList.toggle('fp-on', nameLabelsVisible);
    }
    if (fpUserName) {
      fpUserName.textContent = userNameLabelsVisible ? 'Pelanggan: ON' : 'Pelanggan: OFF';
      fpUserName.classList.toggle('fp-on', userNameLabelsVisible);
    }
  })
  .catch(error => {
    console.error("Gagal load data mapping:", error);
  });




</script>
@endsection

@section('content')
<div class="mapping-wrapper">
  {{-- Compact Top Toolbar --}}
  <div class="mapping-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2">
    {{-- Left: Filter Entitas & Label Toggles --}}
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="btn-group btn-group-sm shadow-xs" role="group" aria-label="Filter tampilan">
        <button type="button" class="btn btn-primary active" onclick="filterMap('all')" id="filter-all" title="Tampilkan Semua Entitas">
          <i class="mdi mdi-view-grid me-1"></i> Semua
        </button>
        <button type="button" class="btn btn-outline-primary" onclick="filterMap('odc')" id="filter-odc" title="Hanya ODC">
          <i class="mdi mdi-server me-1"></i> ODC
        </button>
        <button type="button" class="btn btn-outline-primary" onclick="filterMap('odp')" id="filter-odp" title="Hanya ODP">
          <i class="mdi mdi-router me-1"></i> ODP
        </button>
        <button type="button" class="btn btn-outline-primary" onclick="filterMap('user')" id="filter-user" title="Hanya Pelanggan">
          <i class="mdi mdi-account me-1"></i> Pelanggan
        </button>
      </div>

      <div class="vr mx-1 d-none d-md-inline" style="height: 22px;"></div>

      <div class="btn-group btn-group-sm shadow-xs" role="group" aria-label="Toggle Label">
        <button type="button" class="btn btn-secondary" onclick="toggleDistanceLabels()" id="toggle-distance" title="Tampilkan / sembunyikan label jarak" aria-label="Tampilkan / sembunyikan label jarak">
          <i class="mdi mdi-ruler"></i><span class="d-none d-lg-inline ms-1"><span id="distance-label-text">Sembunyikan</span> Jarak</span>
        </button>
        <button type="button" class="btn btn-outline-secondary" onclick="toggleNameLabels()" id="toggle-name" title="Tampilkan / sembunyikan nama ODC & ODP" aria-label="Tampilkan / sembunyikan nama ODC & ODP">
          <i class="mdi mdi-label-outline"></i><span class="d-none d-lg-inline ms-1"><span id="name-label-text">Tampilkan</span> Nama</span>
        </button>
        <button type="button" class="btn btn-outline-info" onclick="toggleUserNameLabels()" id="toggle-user-name" title="Tampilkan / sembunyikan nama pelanggan" aria-label="Tampilkan / sembunyikan nama pelanggan">
          <i class="mdi mdi-account-circle-outline"></i><span class="d-none d-lg-inline ms-1"><span id="user-name-label-text">Tampilkan</span> Pelanggan</span>
        </button>
      </div>
    </div>

    {{-- Right: Mode Peta & Shortcut Tab Baru --}}
    <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
      <div class="btn-group btn-group-sm shadow-xs" role="group" id="map-layer-switcher">
        <button type="button" class="btn btn-primary active btn-map-type" data-layer="googleHybrid" title="Satelit Hybrid — citra satelit dengan nama jalan">
          <i class="mdi mdi-satellite-variant"></i><span class="d-none d-xxl-inline ms-1">Hybrid</span>
        </button>
        <button type="button" class="btn btn-outline-secondary btn-map-type" data-layer="googleSat" title="Satelit Murni — citra satelit asli">
          <i class="mdi mdi-earth"></i><span class="d-none d-xxl-inline ms-1">Satelit</span>
        </button>
      </div>

      <a href="{{ route('google-map.standalone') }}" target="_blank" class="btn btn-sm btn-outline-dark d-flex align-items-center gap-1 shadow-xs" title="Buka Mode Peta Standalone Layar Penuh di Tab Baru">
        <i class="mdi mdi-open-in-new"></i>
        <span class="d-none d-sm-inline">Peta Tab Baru</span>
      </a>
    </div>
  </div>

  {{-- Maximized Map Container --}}
  <div id="map-container">
    <div id="map"></div>
  </div>
</div>
@endsection