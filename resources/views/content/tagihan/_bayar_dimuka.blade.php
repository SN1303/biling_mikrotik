{{-- Modal kasir: bayar di muka beberapa bulan sekaligus (tagihan bulan berikutnya langsung dibuat lunas) --}}
<div class="modal fade" id="modalBayarDimuka" tabindex="-1" aria-labelledby="modalBayarDimukaLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-md">
    <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
      <div class="modal-header py-2 px-3 border-bottom">
        <h5 class="modal-title fw-bold mb-0" id="modalBayarDimukaLabel">
          <i class="mdi mdi-calendar-clock text-primary me-1"></i>Bayar di Muka
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body p-3">
        {{-- 1. Pilih pelanggan --}}
        <div id="dm-step-cari">
          <label for="dm-cari" class="form-label fw-semibold small">Cari pelanggan</label>
          <input type="search" id="dm-cari" class="form-control" placeholder="Nama, julukan, atau nomor WA" autocomplete="off">
          <div class="form-text">Ketik minimal 2 huruf.</div>
          <div id="dm-hasil" class="list-group mt-2"></div>
        </div>

        <div id="dm-step-bayar" class="d-none">
          <div class="d-flex align-items-center justify-content-between gap-2 border rounded-3 p-2 mb-3">
            <div class="text-truncate">
              <div class="fw-semibold text-truncate" id="dm-nama"></div>
              <small class="text-muted" id="dm-paket"></small>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" id="dm-ganti">Ganti</button>
          </div>

          {{-- 2. Jumlah bulan --}}
          <label for="dm-jumlah" class="form-label fw-semibold small">Jumlah bulan</label>
          <select id="dm-jumlah" class="form-select mb-3">
            @for ($i = 1; $i <= \App\Services\TagihanService::MAKS_BULAN_DIMUKA; $i++)
              <option value="{{ $i }}" @selected($i === 2)>{{ $i }} bulan</option>
            @endfor
          </select>

          {{-- Pratinjau periode --}}
          <div id="dm-pratinjau" class="mb-3"></div>

          {{-- 3. Metode bayar --}}
          <div class="form-label fw-semibold small">Metode bayar</div>
          <div class="row g-1 g-sm-2 mb-3">
            @foreach (['cod' => ['Tunai', 'mdi-cash-multiple text-success'], 'transfer' => ['Transfer', 'mdi-bank-transfer text-primary'], 'qris' => ['QRIS', 'mdi-qrcode-scan text-info'], 'ewallet' => ['E-Wallet', 'mdi-cellphone-nfc text-warning']] as $nilai => [$label, $ikon])
              <div class="col-3">
                <input type="radio" class="btn-check" name="dm_metode" id="dm_metode_{{ $nilai }}" value="{{ $nilai }}" @checked($nilai === 'cod') autocomplete="off">
                <label class="btn btn-outline-secondary w-100 p-2 d-flex flex-column align-items-center rounded-3" for="dm_metode_{{ $nilai }}" style="min-height: 56px;">
                  <i class="mdi {{ $ikon }} fs-4"></i>
                  <span class="fw-bold mt-1" style="font-size: 0.75rem;">{{ $label }}</span>
                </label>
              </div>
            @endforeach
          </div>

          <label for="dm-keterangan" class="form-label fw-semibold small">Keterangan <span class="text-muted fw-normal">(opsional)</span></label>
          <input type="text" id="dm-keterangan" class="form-control" maxlength="255" placeholder="Mis. bayar 3 bulan sekaligus">
        </div>
      </div>
      <div class="modal-footer p-2 px-3">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="dm-proses" disabled>
          <i class="mdi mdi-check-circle-outline me-1"></i><span id="dm-proses-teks">Proses</span>
        </button>
      </div>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('modalBayarDimuka');
    if (!modal) return;

    const el = (id) => document.getElementById(id);
    const rupiah = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
    const csrf = '{{ csrf_token() }}';
    const urlCari = @json(route('tagihan.bayar-dimuka.cari'));
    const urlPratinjau = @json(route('tagihan.bayar-dimuka.pratinjau'));
    const urlBayar = @json(route('tagihan.bayar-dimuka'));

    let pelanggan = null;   // {id, nama, paket}
    let pratinjau = null;   // hasil pratinjau terakhir yang valid
    let token = null;
    let timerCari = null;
    let nomorPratinjau = 0; // abaikan respons lama bila jumlah bulan cepat diganti

    function buatToken() {
      return (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'dm-' + Date.now() + '-' + Math.random().toString(36).slice(2);
    }

    function reset() {
      pelanggan = null; pratinjau = null; token = buatToken();
      el('dm-cari').value = '';
      el('dm-hasil').innerHTML = '';
      el('dm-keterangan').value = '';
      el('dm-jumlah').value = '2';
      el('dm_metode_cod').checked = true;
      el('dm-step-cari').classList.remove('d-none');
      el('dm-step-bayar').classList.add('d-none');
      setTombol();
    }

    function setTombol() {
      const ok = !!(pelanggan && pratinjau);
      el('dm-proses').disabled = !ok;
      el('dm-proses-teks').textContent = ok ? 'Proses ' + rupiah(pratinjau.total) : 'Proses';
    }

    modal.addEventListener('shown.bs.modal', () => el('dm-cari').focus());
    modal.addEventListener('hidden.bs.modal', reset);

    el('dm-cari').addEventListener('input', function () {
      clearTimeout(timerCari);
      const q = this.value.trim();
      if (q.length < 2) { el('dm-hasil').innerHTML = ''; return; }
      timerCari = setTimeout(async () => {
        try {
          const res = await fetch(urlCari + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
          const json = await res.json();
          const data = json.data || [];
          el('dm-hasil').innerHTML = data.length ? data.map((p, i) => `
            <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2" data-i="${i}" ${p.tunggakan ? 'disabled' : ''}>
              <span class="text-truncate">
                <span class="fw-semibold">${escHtml(p.nama)}</span>${p.julukan ? ` <small class="text-muted">(${escHtml(p.julukan)})</small>` : ''}
                <small class="d-block text-muted">${escHtml(p.paket || 'Tanpa paket')}</small>
              </span>
              ${p.tunggakan ? `<span class="badge bg-label-danger flex-shrink-0">${p.tunggakan} tunggakan</span>` : ''}
            </button>`).join('')
            : '<div class="text-muted small p-2">Pelanggan tidak ditemukan.</div>';
          el('dm-hasil').querySelectorAll('[data-i]').forEach(b => b.addEventListener('click', () => pilih(data[b.dataset.i])));
          if (data.some(p => p.tunggakan)) {
            el('dm-hasil').insertAdjacentHTML('beforeend', '<div class="form-text">Pelanggan yang masih punya tunggakan harus dilunasi dulu di daftar tagihan.</div>');
          }
        } catch (e) {
          el('dm-hasil').innerHTML = '<div class="text-danger small p-2">Gagal mencari pelanggan. Coba lagi.</div>';
        }
      }, 300);
    });

    function pilih(p) {
      pelanggan = p;
      el('dm-nama').textContent = p.nama;
      el('dm-paket').textContent = p.paket || 'Tanpa paket';
      el('dm-step-cari').classList.add('d-none');
      el('dm-step-bayar').classList.remove('d-none');
      muatPratinjau();
    }

    el('dm-ganti').addEventListener('click', () => {
      pelanggan = null; pratinjau = null;
      el('dm-step-bayar').classList.add('d-none');
      el('dm-step-cari').classList.remove('d-none');
      el('dm-cari').focus();
      setTombol();
    });

    el('dm-jumlah').addEventListener('change', muatPratinjau);

    async function muatPratinjau() {
      if (!pelanggan) return;
      const nomor = ++nomorPratinjau;
      pratinjau = null; setTombol();
      el('dm-pratinjau').innerHTML = '<div class="text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Menghitung…</div>';
      try {
        const res = await fetch(`${urlPratinjau}?id=${encodeURIComponent(pelanggan.id)}&jumlah=${el('dm-jumlah').value}`, { headers: { 'Accept': 'application/json' } });
        const json = await res.json();
        if (nomor !== nomorPratinjau) return;
        if (!json.success) {
          el('dm-pratinjau').innerHTML = `<div class="alert alert-warning py-2 small mb-0">${escHtml(json.message)}</div>`;
          return;
        }
        pratinjau = json.data;
        el('dm-pratinjau').innerHTML = `
          <div class="border rounded-3">
            <ul class="list-group list-group-flush small">
              ${pratinjau.items.map(it => `
                <li class="list-group-item d-flex justify-content-between bg-transparent">
                  <span>${escHtml(it.periode)} <span class="text-muted">· ${escHtml(it.paket)}</span></span>
                  <span>${rupiah(it.total)}</span>
                </li>`).join('')}
              <li class="list-group-item d-flex justify-content-between fw-bold bg-transparent">
                <span>Total ${pratinjau.jumlah_bulan} bulan</span><span class="text-primary">${rupiah(pratinjau.total)}</span>
              </li>
            </ul>
          </div>
          <div class="form-text">Tagihan bulan-bulan ini langsung tercatat lunas dan tidak dibuat lagi saat generate bulanan.</div>`;
      } catch (e) {
        if (nomor === nomorPratinjau) el('dm-pratinjau').innerHTML = '<div class="text-danger small">Gagal memuat pratinjau. Coba lagi.</div>';
      }
      setTombol();
    }

    el('dm-proses').addEventListener('click', async function () {
      if (!pelanggan || !pratinjau) return;
      const metode = document.querySelector('input[name="dm_metode"]:checked').value;
      const label = document.querySelector(`label[for="dm_metode_${metode}"]`).textContent.trim();

      const konfirmasi = await Swal.fire({
        icon: 'question',
        title: 'Proses bayar di muka?',
        text: `${pelanggan.nama}: ${pratinjau.jumlah_bulan} bulan (${pratinjau.periode_teks}), ${rupiah(pratinjau.total)} via ${label}.`,
        showCancelButton: true,
        confirmButtonText: 'Ya, proses',
        cancelButtonText: 'Batal',
        reverseButtons: true,
        buttonsStyling: false,
        customClass: { confirmButton: 'btn btn-primary', cancelButton: 'btn btn-outline-secondary me-2' }
      });
      if (!konfirmasi.isConfirmed) return;

      const btn = this;
      btn.disabled = true;
      try {
        const res = await fetch(urlBayar, {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({
            id: pelanggan.id,
            jumlah_bulan: pratinjau.jumlah_bulan,
            total: pratinjau.total,
            metode_bayar: metode,
            keterangan: el('dm-keterangan').value.trim() || null,
            request_token: token
          })
        });
        const json = await res.json();
        if (!json.success) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: json.message || 'Gagal memproses bayar di muka.' });
          token = buatToken();
          muatPratinjau();
          return;
        }
        bootstrap.Modal.getInstance(modal).hide();
        Swal.fire({
          icon: 'success',
          title: 'Bayar di muka berhasil',
          text: `${json.data.nama}: ${json.data.periode_teks} lunas, total ${rupiah(json.data.total)}.`
        });
      } catch (e) {
        Swal.fire({ icon: 'error', title: 'Gagal', text: 'Koneksi bermasalah. Cek di Riwayat Lunas sebelum mencoba lagi.' });
      } finally {
        setTombol();
      }
    });

    reset();
  });
</script>
