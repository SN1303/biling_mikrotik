@php
$menuCollapsed = ($configData['menuCollapsed'] === 'layout-menu-collapsed') ? json_encode(true) : false;
@endphp
<!-- laravel style -->
<script src="{{ asset('assets/vendor/js/helpers.js') }}"></script>
<!-- beautify ignore:start -->
@if ($configData['hasCustomizer'])
  <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->
  <!--? Template customizer: To hide customizer set displayCustomizer value false in config.js.  -->
  <script src="{{ asset('assets/vendor/js/template-customizer.js') }}"></script>
@endif

  <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
  <script src="{{ asset('assets/js/config.js') }}"></script>

@if ($configData['hasCustomizer'])
<script>
  window.templateCustomizer = new TemplateCustomizer({
    cssPath: '',
    themesPath: '',
    defaultStyle: "{{$configData['styleOpt']}}",
    defaultShowDropdownOnHover: "{{$configData['showDropdownOnHover']}}", // true/false (for horizontal layout only)
    displayCustomizer: "{{$configData['displayCustomizer']}}",
    lang: '{{ app()->getLocale() }}',
    pathResolver: function(path) {
      var resolvedPaths = {
        // Core stylesheets
        @foreach (['core'] as $name)
          '{{ $name }}.css': '{{ asset(mix("assets/vendor/css{$configData['rtlSupport']}/{$name}.css")) }}',
          '{{ $name }}-dark.css': '{{ asset(mix("assets/vendor/css{$configData['rtlSupport']}/{$name}-dark.css")) }}',
        @endforeach

        // Themes
        @foreach (['default', 'bordered', 'semi-dark'] as $name)
          'theme-{{ $name }}.css': '{{ asset(mix("assets/vendor/css{$configData['rtlSupport']}/theme-{$name}.css")) }}',
          'theme-{{ $name }}-dark.css':
          '{{ asset(mix("assets/vendor/css{$configData['rtlSupport']}/theme-{$name}-dark.css")) }}',
        @endforeach
      }
      return resolvedPaths[path] || path;
    },
    'controls': <?php echo json_encode($configData['customizerControls']); ?>,
  });
</script>
@endif

<script>
  function setAppTheme(theme) {
    if (theme === 'system') {
      const isDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
      theme = isDark ? 'dark' : 'light';
    }
    // Set cookie valid 1 tahun untuk PHP
    document.cookie = "style=" + theme + ";path=/;max-age=31536000;SameSite=Lax";
    try {
      localStorage.setItem('templateCustomizer--Style', theme);
      for (let i = 0; i < localStorage.length; i++) {
        const k = localStorage.key(i);
        if (k && k.includes('--Style')) localStorage.setItem(k, theme);
      }
    } catch (e) {}
    window.location.reload();
  }
</script>

<script>
  // Helper global: escape HTML untuk data tak tepercaya (null/undefined -> '')
  window.escHtml = function (s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  };
  // Escape sekali saja: nilai yang sudah di-escape server (Yajra) di-decode dulu, supaya tidak tampil "&amp;"
  window.escSekali = function (s) {
    if (s === null || s === undefined) return '';
    var asli = String(s).replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"')
      .replace(/&#0?39;/g, "'").replace(/&amp;/g, '&');
    return window.escHtml(asli);
  };

  // Helper global: nomor WA jadi link chat WhatsApp (08xxx -> 628xxx). Kosong/"-" -> teks redup.
  window.waLink = function (wa) {
    var angka = String(wa || '').replace(/[^0-9]/g, '');
    if (!angka) return '<span class="text-muted">Belum ada WA</span>';
    var intl = angka.replace(/^0/, '62');
    return '<a href="https://wa.me/' + intl + '" target="_blank" rel="noopener" class="text-success text-decoration-none">'
      + '<i class="mdi mdi-whatsapp me-1" aria-hidden="true"></i>' + angka + '</a>';
  };

  // Helper global: konfirmasi hapus seragam (teks polos, bukan html)
  window.konfirmasiHapus = function (judul, teks, opsi) {
    return Swal.fire(Object.assign({
      icon: 'warning',
      title: judul,
      text: teks,
      showCancelButton: true,
      confirmButtonText: 'Ya, hapus',
      cancelButtonText: 'Batal',
      reverseButtons: true,
      focusCancel: true,
      buttonsStyling: false,
      customClass: {
        confirmButton: 'btn btn-danger',
        cancelButton: 'btn btn-outline-secondary me-2'
      }
    }, opsi || {}));
  };
</script>
