@extends('layouts/layoutMaster')

@section('title', 'Kelola Isolir')

@section("vendor-style")
<style>
  /* Bukan .search-input: nama itu memicu pencarian navbar template (main.js) */
  .isolir-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem 1.5rem; }
  .isolir-head h4 { margin: 0; }

  /* Ringkasan = filter status */
  .isolir-tabs { display: flex; gap: .25rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6); padding: 0 .75rem; overflow-x: auto; overflow-y: hidden; scrollbar-width: none; }
  .isolir-tab {
    display: inline-flex; align-items: baseline; gap: .4rem; min-height: 44px; padding: .6rem .75rem;
    background: none; border: 0; border-bottom: 2px solid transparent; margin-bottom: -1px;
    color: var(--bs-secondary-color, #6c757d); font-size: .9375rem; white-space: nowrap; cursor: pointer;
  }
  .isolir-tab b { font-size: 1.0625rem; font-weight: 600; color: var(--bs-body-color, #433c50); font-variant-numeric: tabular-nums; }
  .isolir-tab[data-filter="isolir"] b { color: var(--bs-danger, #ff4c51); }
  .isolir-tab[data-filter="aktif"] b { color: var(--bs-success, #72e128); }
  .isolir-tab:hover { color: var(--bs-body-color, #433c50); }
  .isolir-tab.active { color: var(--bs-body-color, #433c50); border-bottom-color: var(--bs-primary, #666cff); font-weight: 500; }
  .isolir-tab:focus-visible, .pagination-btn:focus-visible, .isolir-tbl .user-checkbox:focus-visible { outline: 2px solid var(--bs-primary, #666cff); outline-offset: -2px; }

  .isolir-tools { display: flex; flex-wrap: wrap; gap: .75rem; padding: .75rem; }
  .isolir-tools .tool-server { flex: 0 1 260px; min-width: 200px; }
  .isolir-tools .tool-cari { flex: 1 1 220px; }
  @media (max-width: 575.98px) { .isolir-tools .tool-server { flex-basis: 100%; } }
  .isolir-tools .form-select, .isolir-tools .form-control { min-height: 42px; }

  /* Tabel */
  .isolir-tbl { width: 100%; margin: 0; border-collapse: collapse; }
  .isolir-tbl th { font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color, #6c757d); padding: .55rem .75rem; background: var(--bs-gray-50, rgba(67, 89, 113, .04)); border-block: 1px solid var(--bs-border-color, #dee2e6); text-align: left; }
  .isolir-tbl td { padding: .55rem .75rem; vertical-align: middle; border-bottom: 1px solid var(--bs-border-color, #dee2e6); font-size: .875rem; }
  .isolir-tbl .c-chk { width: 44px; }
  .isolir-tbl .c-act { width: 1%; white-space: nowrap; text-align: right; }
  .isolir-tbl .user-checkbox, .isolir-tbl #selectAll { width: 20px; height: 20px; cursor: pointer; margin: 0; }
  .isolir-tbl .row-name { font-weight: 600; overflow-wrap: anywhere; }
  .isolir-tbl .row-wa, .isolir-tbl .row-sub { font-size: .75rem; color: var(--bs-secondary-color, #6c757d); }
  .isolir-tbl .row-pppoe { font-family: var(--bs-font-monospace, monospace); font-size: .8125rem; overflow-wrap: anywhere; }
  .isolir-tbl tr.is-isolir td { background: rgba(255, 76, 81, .06); }
  .isolir-tbl tr.is-isolir td:first-child { box-shadow: inset 3px 0 0 var(--bs-danger, #ff4c51); }
  .isolir-tbl tr.selected td { background: rgba(102, 108, 255, .1); }
  .isolir-tbl .btn-row { min-width: 92px; }
  .isolir-tbl .sel-label { font-size: .8125rem; text-transform: none; letter-spacing: 0; font-weight: 500; margin-left: .5rem; }
  .isolir-tbl thead .c-chk { display: table-cell; }

  @media (max-width: 767.98px) {
    .isolir-tbl, .isolir-tbl tbody { display: block; }
    .isolir-tbl thead { display: block; }
    .isolir-tbl thead tr { display: flex; align-items: center; }
    .isolir-tbl thead th { display: none; border: 0; }
    .isolir-tbl thead th.c-chk { display: flex; align-items: center; width: auto; padding: .6rem .75rem; }
    .isolir-tbl thead { background: var(--bs-gray-50, rgba(67, 89, 113, .04)); border-block: 1px solid var(--bs-border-color, #dee2e6); }
    .isolir-tbl tbody tr {
      display: grid; grid-template-columns: 40px minmax(0, 1fr) auto; column-gap: .25rem; align-items: center;
      grid-template-areas: "chk name status" "chk pppoe act" "chk paket act";
      padding: .65rem .75rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6);
    }
    .isolir-tbl td { display: block; padding: 0; border: 0; background: transparent !important; box-shadow: none !important; }
    .isolir-tbl tr.is-isolir { box-shadow: inset 3px 0 0 var(--bs-danger, #ff4c51); background: rgba(255, 76, 81, .06); }
    .isolir-tbl tr.selected { background: rgba(102, 108, 255, .1); }
    .isolir-tbl .c-chk { grid-area: chk; width: auto; }
    .isolir-tbl .c-name { grid-area: name; }
    .isolir-tbl .c-status { grid-area: status; justify-self: end; }
    .isolir-tbl .c-pppoe { grid-area: pppoe; margin-top: .15rem; }
    .isolir-tbl .c-paket { grid-area: paket; }
    .isolir-tbl .c-act { grid-area: act; width: auto; align-self: end; }
    .isolir-tbl .btn-row { min-height: 40px; min-width: 96px; }
    .isolir-tbl .user-checkbox { width: 24px; height: 24px; }
  }

  /* Bar aksi massal */
  .bulk-action-bar {
    position: fixed; bottom: 12px; left: 50%; transform: translateX(-50%);
    width: min(560px, calc(100% - 24px));
    background: var(--bs-card-bg, #fff); border: 1px solid var(--bs-border-color, #dee2e6);
    border-radius: 10px; padding: 10px 12px; box-shadow: 0 4px 16px rgba(0, 0, 0, .12);
    display: none; z-index: 1040;
  }
  .bulk-action-bar.show { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
  .bulk-action-bar .bulk-count { flex: 1 1 100%; font-weight: 600; font-size: .9375rem; }
  .bulk-action-bar .btn { min-height: 42px; }
  .bulk-action-bar .btn-link { min-height: 0; text-transform: none; box-shadow: none; }
  .bulk-action-bar .bulk-btns { display: flex; gap: .5rem; flex: 1 1 100%; }
  .bulk-action-bar .bulk-btns .btn { flex: 1 1 0; }
  body.bulk-open .container-p-y { padding-bottom: 9rem !important; }
  @media (min-width: 576px) {
    .bulk-action-bar .bulk-count { flex: 1 1 auto; }
    .bulk-action-bar .bulk-btns { flex: 0 0 auto; }
  }

  .empty-state { text-align: center; padding: 40px 16px; color: var(--bs-secondary-color, #6c757d); }
  .empty-state i { font-size: 28px; }
  .empty-state .t { color: var(--bs-body-color, #433c50); font-weight: 600; margin: .25rem 0; }

  /* Paginasi */
  #paginationContainer { border-top: 1px solid var(--bs-border-color, #dee2e6); padding: .75rem; }
  .pagination-btn {
    min-width: 40px; height: 40px; padding: 0 8px; border-radius: 8px;
    border: 1px solid var(--bs-border-color, #dee2e6); background: transparent; color: inherit;
    display: inline-flex; align-items: center; justify-content: center; cursor: pointer;
  }
  .pagination-btn:hover:not(:disabled) { border-color: var(--bs-primary, #666cff); color: var(--bs-primary, #666cff); }
  .pagination-btn:disabled { opacity: .5; cursor: not-allowed; }
  .pagination-btn.active { background: var(--bs-primary, #666cff); border-color: var(--bs-primary, #666cff); color: #fff; }
</style>
@endsection

@section("vendor-script")
@endsection

@section('page-script')
<script>
let allUsers = [];
let selectedUsers = [];
let currentFilter = 'all';
let currentMikrotik = '';
let currentSearch = '';
let currentPage = 1;
let perPage = 20;
let paginationData = null;

$(document).ready(function() {
  // Tampilkan pesan untuk pilih server terlebih dahulu
  showSelectServerMessage();

  // Filter buttons
  $('.filter-btn').on('click', function() {
    $('.filter-btn').removeClass('active').attr('aria-pressed', 'false');
    $(this).addClass('active').attr('aria-pressed', 'true');
    currentFilter = $(this).data('filter');
    currentPage = 1;
    resetPilihan();
    if (currentMikrotik) {
      loadData();
    }
  });

  // Mikrotik filter
  $('#filterMikrotik').on('change', function() {
    currentMikrotik = $(this).val();
    currentPage = 1;
    resetPilihan();
    if (currentMikrotik) {
      loadData();
    } else {
      showSelectServerMessage();
    }
  });

  // Search
  let searchTimeout;
  $('#searchInput').on('input', function() {
    clearTimeout(searchTimeout);
    currentSearch = $(this).val();
    searchTimeout = setTimeout(() => {
      currentPage = 1;
      resetPilihan();
      if (currentMikrotik) {
        loadData();
      }
    }, 300);
  });

  // Per page change
  $(document).on('change', '#perPageSelect', function() {
    perPage = parseInt($(this).val());
    currentPage = 1;
    loadData();
  });

  // Select all
  $(document).on('change', '#selectAll', function() {
    const isChecked = $(this).is(':checked');

    if (isChecked) {
      selectedUsers = allUsers.map(u => u.id);
    } else {
      selectedUsers = [];
    }
    renderUsers();
    updateBulkActionBar();
  });

  // Bulk isolir
  $('#bulkIsolir').on('click', function() {
    if (selectedUsers.length === 0) return;

    Swal.fire({
      title: `Isolir ${selectedUsers.length} pelanggan?`,
      text: "Internet pelanggan terpilih akan diputus sampai diaktifkan lagi.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Ya, isolir",
      cancelButtonText: "Batal",
      buttonsStyling: false,
      customClass: { confirmButton: "btn btn-danger me-2", cancelButton: "btn btn-outline-secondary" }
    }).then((result) => {
      if (result.isConfirmed) {
        bulkAction('isolir', selectedUsers);
      }
    });
  });

  // Bulk aktifkan
  $('#bulkAktifkan').on('click', function() {
    if (selectedUsers.length === 0) return;

    Swal.fire({
      title: `Aktifkan ${selectedUsers.length} pelanggan?`,
      text: "Pelanggan terpilih akan bisa memakai internet lagi.",
      icon: "question",
      showCancelButton: true,
      confirmButtonText: "Ya, aktifkan",
      cancelButtonText: "Batal",
      buttonsStyling: false,
      customClass: { confirmButton: "btn btn-success me-2", cancelButton: "btn btn-outline-secondary" }
    }).then((result) => {
      if (result.isConfirmed) {
        bulkAction('aktifkan', selectedUsers);
      }
    });
  });

  // Clear selection
  $('#clearSelection').on('click', function() {
    selectedUsers = [];
    $('#selectAll').prop('checked', false);
    renderUsers();
    updateBulkActionBar();
  });
});

function loadData() {
  $('#usersContainer').html(`
    <div class="text-center py-5" role="status">
      <div class="spinner-border text-primary" aria-hidden="true"></div>
      <p class="mt-3 text-muted">Memuat data pelanggan...</p>
    </div>
  `);
  $('#paginationContainer').hide();

  $.ajax({
    url: "{{ route('mikrotik.kelola-isolir.data') }}",
    method: 'GET',
    data: {
      mikrotik: currentMikrotik,
      search: currentSearch,
      status: currentFilter === 'all' ? '' : (currentFilter === 'isolir' ? 1 : 0),
      page: currentPage,
      per_page: perPage
    },
    success: function(response) {
      if (!response.error) {
        allUsers = response.data;
        paginationData = response.pagination;
        updateStats(response.stats);
        renderUsers();
        renderPagination();
      } else {
        showError(response.message);
      }
    },
    error: function(xhr) {
      showError(xhr.responseJSON?.message || 'Gagal memuat data');
    }
  });
}

function updateStats(stats) {
  $('#statTotal').text(stats.total);
  $('#statAktif').text(stats.aktif);
  $('#statIsolir').text(stats.isolir);
}

function renderUsers() {
  const users = allUsers;

  if (users.length === 0) {
    $('#usersContainer').html(`
      <div class="empty-state">
        <i class="mdi mdi-account-search-outline" aria-hidden="true"></i>
        <div class="t">Tidak ada pelanggan</div>
        <div class="small">Tidak ada yang cocok dengan pencarian atau filter ini.</div>
      </div>
    `);
    $('#paginationContainer').hide();
    return;
  }

  const allSelected = users.length > 0 && users.every(u => selectedUsers.includes(u.id));
  let html = `<table class="isolir-tbl">
    <thead><tr>
      <th class="c-chk"><div class="d-flex align-items-center"><input type="checkbox" class="form-check-input" id="selectAll" aria-label="Pilih semua pelanggan di halaman ini" ${allSelected ? 'checked' : ''}><label for="selectAll" class="sel-label d-md-none mb-0">Pilih semua di halaman ini</label></div></th>
      <th>Pelanggan</th><th>PPPoE</th><th>Paket</th><th>Status</th><th></th>
    </tr></thead><tbody>`;
  users.forEach(user => {
    const isIsolir = user.status_isolir == 1;
    const isSelected = selectedUsers.includes(user.id);

    html += `
      <tr class="isolir-row ${isIsolir ? 'is-isolir' : 'is-normal'} ${isSelected ? 'selected' : ''}" data-id="${escHtml(user.id)}">
        <td class="c-chk"><input type="checkbox" class="form-check-input user-checkbox" data-id="${escHtml(user.id)}" aria-label="Pilih ${escHtml(user.name)}" ${isSelected ? 'checked' : ''}></td>
        <td class="c-name">
          <div class="row-name">${escHtml(user.name)}</div>
          <div class="row-wa">${waLink(user.wa)}</div>
        </td>
        <td class="c-pppoe"><span class="row-pppoe">${escHtml(user.pppoe_username)}</span></td>
        <td class="c-paket">${escHtml(user.paket)}</td>
        <td class="c-status">${isIsolir
          ? '<span class="badge bg-label-danger">Terisolir</span>'
          : '<span class="badge bg-label-success">Normal</span>'}</td>
        <td class="c-act">${isIsolir
          ? `<button type="button" class="btn btn-sm btn-outline-success btn-row" data-action="aktifkan" data-id="${escHtml(user.id)}" data-name="${escHtml(user.name)}"><i class="mdi mdi-lock-open-outline me-1" aria-hidden="true"></i>Aktifkan</button>`
          : `<button type="button" class="btn btn-sm btn-outline-danger btn-row" data-action="isolir" data-id="${escHtml(user.id)}" data-name="${escHtml(user.name)}"><i class="mdi mdi-lock-outline me-1" aria-hidden="true"></i>Isolir</button>`}</td>
      </tr>`;
  });
  html += '</tbody></table>';

  $('#usersContainer').html(html);

  // Checkbox event
  $('.user-checkbox').on('change', function() {
    const userId = $(this).data('id');
    if ($(this).is(':checked')) {
      if (!selectedUsers.includes(userId)) {
        selectedUsers.push(userId);
      }
    } else {
      selectedUsers = selectedUsers.filter(id => id !== userId);
    }
    $(this).closest('.isolir-row').toggleClass('selected', $(this).is(':checked'));
    $('#selectAll').prop('checked', allUsers.length > 0 && selectedUsers.length === allUsers.length);
    updateBulkActionBar();
  });
}

// Pilihan dikosongkan saat daftar berganti, supaya aksi massal tidak memproses pelanggan yang tak terlihat
function resetPilihan() {
  selectedUsers = [];
  updateBulkActionBar();
}

function updateBulkActionBar() {
  if (selectedUsers.length > 0) {
    $('#bulkActionBar').addClass('show');
    $('#selectedCount').text(selectedUsers.length);
    $('body').addClass('bulk-open');
  } else {
    $('#bulkActionBar').removeClass('show');
    $('body').removeClass('bulk-open');
  }
}

function renderPagination() {
  if (!paginationData || paginationData.total === 0) {
    $('#paginationContainer').hide();
    return;
  }

  const { current_page, last_page, per_page, total, from, to } = paginationData;

  let pagesHtml = '';

  // Previous button
  pagesHtml += `<button type="button" aria-label="Halaman sebelumnya" class="pagination-btn" onclick="goToPage(${current_page - 1})" ${current_page === 1 ? 'disabled' : ''}>
    <i class="mdi mdi-chevron-left"></i>
  </button>`;

  // Page numbers
  let startPage = Math.max(1, current_page - 2);
  let endPage = Math.min(last_page, current_page + 2);

  if (startPage > 1) {
    pagesHtml += `<button type="button" class="pagination-btn" aria-label="Halaman 1" onclick="goToPage(1)">1</button>`;
    if (startPage > 2) {
      pagesHtml += `<span class="px-2">...</span>`;
    }
  }

  for (let i = startPage; i <= endPage; i++) {
    pagesHtml += `<button type="button" class="pagination-btn ${i === current_page ? 'active' : ''}" aria-label="Halaman ${i}" ${i === current_page ? 'aria-current="page"' : ''} onclick="goToPage(${i})">${i}</button>`;
  }

  if (endPage < last_page) {
    if (endPage < last_page - 1) {
      pagesHtml += `<span class="px-2">...</span>`;
    }
    pagesHtml += `<button type="button" class="pagination-btn" aria-label="Halaman ${last_page}" onclick="goToPage(${last_page})">${last_page}</button>`;
  }

  // Next button
  pagesHtml += `<button type="button" aria-label="Halaman berikutnya" class="pagination-btn" onclick="goToPage(${current_page + 1})" ${current_page === last_page ? 'disabled' : ''}>
    <i class="mdi mdi-chevron-right"></i>
  </button>`;

  $('#paginationContainer').html(`
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div class="text-muted small">Menampilkan ${from || 0} - ${to || 0} dari ${total} pelanggan</div>
      <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="d-flex align-items-center gap-2">
          <label class="text-muted small mb-0" for="perPageSelect">Per halaman</label>
          <select class="form-select form-select-sm" id="perPageSelect" style="width: auto;">
            <option value="10" ${per_page == 10 ? 'selected' : ''}>10</option>
            <option value="20" ${per_page == 20 ? 'selected' : ''}>20</option>
            <option value="50" ${per_page == 50 ? 'selected' : ''}>50</option>
            <option value="100" ${per_page == 100 ? 'selected' : ''}>100</option>
          </select>
        </div>
        <nav class="d-flex align-items-center gap-1 flex-wrap" aria-label="Halaman">
          ${pagesHtml}
        </nav>
      </div>
    </div>
  `).show();
}

function goToPage(page) {
  if (page < 1 || (paginationData && page > paginationData.last_page)) return;
  currentPage = page;
  selectedUsers = [];
  $('#selectAll').prop('checked', false);
  updateBulkActionBar();
  loadData();
}

// Delegated handler: nama dibaca dari data-name (aman untuk apostrof/HTML)
$(document).on("click", "button[data-action]", function() {
  const id = $(this).data("id"), name = String($(this).attr("data-name") || "");
  if ($(this).data("action") === "aktifkan") aktifkanUser(id, name); else isolirUser(id, name);
});

function isolirUser(userId, userName) {
  Swal.fire({
    title: `Isolir ${userName}?`,
    text: "Internet pelanggan ini akan diputus sampai diaktifkan lagi.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Ya, isolir",
    cancelButtonText: "Batal",
    buttonsStyling: false,
    customClass: { confirmButton: "btn btn-danger me-2", cancelButton: "btn btn-outline-secondary" }
  }).then((result) => {
    if (result.isConfirmed) {
      doIsolir(userId);
    }
  });
}

function aktifkanUser(userId, userName) {
  Swal.fire({
    title: `Aktifkan ${userName}?`,
    text: "Pelanggan ini akan bisa memakai internet lagi.",
    icon: "question",
    showCancelButton: true,
    confirmButtonText: "Ya, aktifkan",
    cancelButtonText: "Batal",
    buttonsStyling: false,
    customClass: { confirmButton: "btn btn-success me-2", cancelButton: "btn btn-outline-secondary" }
  }).then((result) => {
    if (result.isConfirmed) {
      doAktifkan(userId);
    }
  });
}

function doIsolir(userId) {
  showLoading();
  $.ajax({
    url: "{{ route('mikrotik.kelola-isolir.isolir') }}",
    method: 'POST',
    data: { user_id: userId, _token: '{{ csrf_token() }}' },
    success: function(response) {
      hideLoading();
      if (!response.error) {
        tampilHasil(response.message);
        loadData();
      } else {
        toastr.error(escHtml(response.message));
      }
    },
    error: function(xhr) {
      hideLoading();
      toastr.error(escHtml(xhr.responseJSON?.message || 'Gagal isolir user. Coba lagi.'));
    }
  });
}

function doAktifkan(userId) {
  showLoading();
  $.ajax({
    url: "{{ route('mikrotik.kelola-isolir.aktifkan') }}",
    method: 'POST',
    data: { user_id: userId, _token: '{{ csrf_token() }}' },
    success: function(response) {
      hideLoading();
      if (!response.error) {
        tampilHasil(response.message);
        loadData();
      } else {
        toastr.error(escHtml(response.message));
      }
    },
    error: function(xhr) {
      hideLoading();
      toastr.error(escHtml(xhr.responseJSON?.message || 'Gagal aktifkan user. Coba lagi.'));
    }
  });
}

function bulkAction(action, userIds) {
  showLoading();
  const url = action === 'isolir'
    ? "{{ route('mikrotik.kelola-isolir.bulk-isolir') }}"
    : "{{ route('mikrotik.kelola-isolir.bulk-aktifkan') }}";

  $.ajax({
    url: url,
    method: 'POST',
    data: { user_ids: userIds, _token: '{{ csrf_token() }}' },
    success: function(response) {
      hideLoading();
      if (!response.error) {
        // Sebagian/semua gagal (mis. router mati): tampilkan sebagai peringatan beserta alasannya
        const d = response.data || {};
        const gagal = Number(d.failed ?? response.failed ?? 0);
        const alasan = d.errors || response.errors || [];
        if (gagal > 0) {
          const daftar = alasan.slice(0, 10).map(a => `<li>${escHtml(a)}</li>`).join('');
          Swal.fire({
            icon: 'warning',
            title: 'Sebagian gagal diproses',
            html: `<p class="mb-2">${escHtml(response.message)}</p>` +
              (daftar ? `<p class="mb-1 fw-semibold">Yang gagal:</p><ul class="text-start small mb-0">${daftar}</ul>` +
                (alasan.length > 10 ? `<p class="small text-muted mt-2 mb-0">dan ${alasan.length - 10} lainnya.</p>` : '') : ''),
            confirmButtonText: 'Mengerti',
            buttonsStyling: false,
            customClass: { confirmButton: 'btn btn-primary' }
          });
        } else {
          tampilHasil(response.message);
        }
        selectedUsers = [];
        $('#selectAll').prop('checked', false);
        updateBulkActionBar();
        loadData();
      } else {
        toastr.error(escHtml(response.message));
      }
    },
    error: function(xhr) {
      hideLoading();
      toastr.error(escHtml(xhr.responseJSON?.message || 'Gagal melakukan aksi. Coba lagi.'));
    }
  });
}

// Sukses biasa = hijau; bila sesi gagal diputus (isolir/aktif tetap tersimpan) = peringatan kuning
function tampilHasil(message) {
  const msg = String(message || '');
  if (/gagal diputus/i.test(msg)) {
    toastr.warning(escHtml(msg), 'Berhasil, tapi perlu perhatian', { timeOut: 10000 });
  } else {
    toastr.success(escHtml(msg));
  }
}

function showError(message) {
  $('#usersContainer').html(`
    <div class="alert alert-danger" role="alert">
      <i class="mdi mdi-alert-circle me-2" aria-hidden="true"></i>${escHtml(message)}
    </div>
  `);
}

function showSelectServerMessage() {
  allUsers = [];
  updateStats({ total: 0, aktif: 0, isolir: 0 });
  $('#paginationContainer').hide();
  $('#usersContainer').html(`
    <div class="empty-state">
      <i class="mdi mdi-server-network" aria-hidden="true"></i>
      <h5 class="mt-2">Pilih server MikroTik dulu</h5>
      <p class="text-muted mb-0">Pilih server di kolom "Server MikroTik" di atas untuk menampilkan pelanggan.</p>
    </div>
  `);
}

function showLoading() {
  Swal.fire({
    title: 'Mohon Tunggu...',
    allowOutsideClick: false,
    didOpen: () => { Swal.showLoading(); }
  });
}

function hideLoading() {
  Swal.close();
}
</script>
@endsection

@section('content')
<div class="isolir-head mb-3">
  <div>
    <h4>Kelola Isolir</h4>
    <div class="text-muted small">Putus atau pulihkan internet pelanggan per server MikroTik.</div>
  </div>
</div>

<div class="card">
  <!-- Ringkasan sekaligus filter status -->
  <div class="isolir-tabs" role="group" aria-label="Filter status">
    <button type="button" class="isolir-tab filter-btn active" data-filter="all" aria-pressed="true">Semua <b id="statTotal">0</b></button>
    <button type="button" class="isolir-tab filter-btn" data-filter="aktif" aria-pressed="false">Normal <b id="statAktif">0</b></button>
    <button type="button" class="isolir-tab filter-btn" data-filter="isolir" aria-pressed="false">Terisolir <b id="statIsolir">0</b></button>
  </div>

  <div class="isolir-tools">
    <div class="tool-server">
      <label class="visually-hidden" for="filterMikrotik">Server MikroTik</label>
      <select class="form-select" id="filterMikrotik">
        <option value="">- Pilih server MikroTik -</option>
        @foreach(\App\Helpers\Helpers::getMikrotik() as $mk)
          <option value="{{ $mk->id }}">{{ $mk->nama }}</option>
        @endforeach
      </select>
    </div>
    <div class="tool-cari">
      <label class="visually-hidden" for="searchInput">Cari pelanggan</label>
      <input type="search" class="form-control" id="searchInput" placeholder="Cari nama, WA, atau PPPoE" autocomplete="off">
    </div>
  </div>

  <div id="usersContainer" aria-live="polite">
    <div class="empty-state">
      <i class="mdi mdi-server-network" aria-hidden="true"></i>
      <div class="t">Pilih server MikroTik dulu</div>
      <div class="small">Pilih server di atas untuk menampilkan pelanggan.</div>
    </div>
  </div>

  <div id="paginationContainer" style="display: none;"></div>
</div>

<!-- Aksi massal: muncul saat ada yang dipilih -->
<div class="bulk-action-bar" id="bulkActionBar" role="region" aria-label="Aksi massal">
  <div class="bulk-count"><span id="selectedCount">0</span> dipilih
    <button type="button" class="btn btn-sm btn-link p-0 ms-2 align-baseline" id="clearSelection">Batal pilih</button>
  </div>
  <div class="bulk-btns">
    <button type="button" class="btn btn-success" id="bulkAktifkan"><i class="mdi mdi-lock-open-outline me-1" aria-hidden="true"></i>Aktifkan</button>
    <button type="button" class="btn btn-danger" id="bulkIsolir"><i class="mdi mdi-lock-outline me-1" aria-hidden="true"></i>Isolir</button>
  </div>
</div>
@endsection
