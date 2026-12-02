# Ganti Paket dari Kasir Pembayaran — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Petugas bisa mengganti paket pelanggan langsung dari modal Kasir Pembayaran; tagihan bulan berjalan ikut harga paket baru, tunggakan lama dibekukan, profil MikroTik di-push, dan notifikasi Telegram terkirim.

**Architecture:** Endpoint baru `POST /tagihan/ganti-paket/{id}` → `TagihanController::gantiPaket` → `TagihanService::gantiPaket`. Logika uang dipecah jadi dua fungsi murni yang di-TDD (`rencanaGantiTagihan`, `pesanGantiPaket`); orkestrasi membungkus update DB dalam `DB::transaction`, lalu push MikroTik (`MikrotikService::setPppoeProfile`) dan kirim Telegram (`TelegramService::kirim`) setelah commit. Frontend menambah panel "Ganti Paket" di modal `modalBayar`.

**Tech Stack:** Laravel (PHP), Eloquent, jQuery/Bootstrap modal, PHPUnit (tests/Feature).

**Spec:** [docs/superpowers/specs/2026-12-02-ganti-paket-design.md](../specs/2026-12-02-ganti-paket-design.md)

## Global Constraints

- Jangan hapus+buat ulang tagihan; **update baris yang sama**. Hard delete tagihan dilarang.
- Tunggakan bulan-bulan sebelumnya **tidak disentuh** (beku di harga lama).
- "Tagihan bulan berjalan" = baris `lamtim_tagihans` dengan `idUser` pelanggan, `bulan` = `now()->month`, `tahun` = `now()->year` (unik, ada constraint unique `(idUser,bulan,tahun)`).
- PPN & total dihitung ulang dengan `TagihanRepository::hitungTotal($harga, $diskon, $persenPpn)`. `persenPpn` = `config('billing.ppn', 11)` bila `user_detail.statusPpn === 1`, selain itu `0`. Diskon mengikuti aturan generate: diskon bulan ini (`Lamtim_diskon` idUser+bulan+tahun, `whereNull('deleted_at')`) bila ada, selain itu `user_mikrotik->diskon`, selain itu `0`.
- `TelegramService::kirim()` menerima **teks biasa** (tanpa Markdown), tidak melempar exception; kegagalannya tidak membatalkan ganti paket.
- `MikrotikService::setPppoeProfile($idMikrotik, $pppoeUsername, $profileName)` mengembalikan `['success'=>bool, ...]`. `profileName` = **kode paket** (`Lamtim_paket.kode`). Kegagalannya tidak membatalkan ganti paket.
- MikroTik & Telegram di-resolve via container (`app(MikrotikService::class)`, `app(TelegramService::class)`) agar bisa di-fake di test lewat `$this->app->instance(...)`.
- Efek samping luar (push MikroTik, kirim Telegram) hanya dijalankan **setelah** `DB::commit`.

## Review Focus

- **Paket baru tidak aktif / harga 0** → endpoint menolak (Task 4 validasi: `isActive=1` dan `price>0`).
- **Pelanggan tanpa tagihan bulan berjalan** → `idPaket` tetap diganti + MikroTik di-push, tidak ada baris tagihan yang disentuh (Task 3 test).
- **Tagihan bulan berjalan sudah lunas** (`statusBayar=1`) → tidak diutak-atik (Task 1 & Task 3 test).
- **`namaMikrotikUser`/`idMikrotik` kosong** → push MikroTik dilewati tanpa error, status "dilewati" (Task 3 test).
- **MikroTik push gagal / Telegram gagal** → DB tetap commit, ganti paket tetap sukses dengan peringatan (Task 3 test).

---

### Task 1: Fungsi murni keputusan tagihan — `rencanaGantiTagihan`

Menentukan perubahan tagihan bulan berjalan menurut aturan beku/ganti/lunas, tanpa DB.

**Files:**
- Modify: `app/Services/TagihanService.php`
- Test: `tests/Feature/GantiPaketRencanaTest.php`

**Interfaces:**
- Produces: `TagihanService::rencanaGantiTagihan(?int $statusBayar, float $terbayar, float $priceBaru, float $diskon, float $persenPpn): ?array`
  - `null` bila `$statusBayar` null (tagihan bulan berjalan tidak ada) atau `=== 1` (sudah lunas).
  - Selain itu `['harga'=>float, 'ppn'=>float, 'diskon'=>float, 'total'=>float, 'statusBayar'=>int, 'lunasKarenaCicilan'=>bool]` di mana `[ppn,total] = TagihanRepository::hitungTotal($priceBaru,$diskon,$persenPpn)`; `statusBayar=1` dan `lunasKarenaCicilan=true` bila `$terbayar >= $total`, selain itu `statusBayar=0`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// tests/Feature/GantiPaketRencanaTest.php
// - test_tagihan_tidak_ada_mengembalikan_null: rencanaGantiTagihan(null, 0, 150000, 0, 0) === null
// - test_tagihan_lunas_mengembalikan_null: rencanaGantiTagihan(1, 150000, 150000, 0, 0) === null
// - test_belum_bayar_tanpa_ppn: rencana(0, 0, 150000, 0, 0) => total 150000, ppn 0, statusBayar 0
// - test_dengan_ppn_11: rencana(0, 0, 150000, 0, 11) => ppn 16500, total 166500
// - test_dengan_diskon: rencana(0, 0, 150000, 50000, 11) => ppn 11000, total 111000
// - test_cicilan_menutup_total_jadi_lunas: rencana(0, 200000, 150000, 0, 0) => statusBayar 1, lunasKarenaCicilan true
// - test_cicilan_sebagian_tetap_belum_lunas: rencana(0, 100000, 150000, 0, 0) => statusBayar 0
```

- [ ] **Step 2: Jalankan test, pastikan gagal** — `php artisan test --filter=GantiPaketRencanaTest` → FAIL (method belum ada).
- [ ] **Step 3: Implement `rencanaGantiTagihan(...)` di `app/Services/TagihanService.php`** sesuai Interfaces. Gunakan `TagihanRepository::hitungTotal`.
- [ ] **Step 4: Jalankan test, pastikan lulus** — `php artisan test --filter=GantiPaketRencanaTest` → PASS.
- [ ] **Step 5: Commit** — `git add app/Services/TagihanService.php tests/Feature/GantiPaketRencanaTest.php && git commit -m "feat(tagihan): rencana ganti tagihan bulan berjalan saat ganti paket"`

---

### Task 2: Fungsi murni teks Telegram — `pesanGantiPaket`

**Files:**
- Modify: `app/Services/TagihanService.php`
- Test: `tests/Feature/GantiPaketPesanTest.php`

**Interfaces:**
- Produces: `TagihanService::pesanGantiPaket(array $d): string`. Kunci `$d`: `nama, julukan(?), pppoe(?), paketLamaNama, paketLamaHarga, paketBaruNama, paketBaruHarga, periodeBerjalan` (mis. "Desember 2026"), `tagihanDampak` (string sudah jadi, mis. "Rp 200.000 → Rp 150.000" atau "sudah lunas, tidak diubah (berlaku mulai Januari)" atau "belum terbit (berlaku bulan depan)"), `sisaTagihanIni(?float)`, `tunggakanLama` (float), `totalBelum` (float), `mikrotikStatus` ('ok'|'gagal'|'dilewati'), `petugas`, `waktu`. Format persis seperti blok di spec (teks biasa, rupiah `Rp 150.000`). Baris "Tunggakan lama" & "Total belum terbayar" **dihilangkan** bila `tunggakanLama <= 0`. Baris MikroTik: ok → `MikroTik: profil baru terpasang ✅`; gagal → `⚠️ MikroTik: GAGAL push profil — perlu sync ulang`; dilewati → `MikroTik: dilewati (tidak ada data PPPoE)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// tests/Feature/GantiPaketPesanTest.php
// - test_pesan_dengan_tunggakan_memuat_baris_tunggakan_dan_total
// - test_pesan_tanpa_tunggakan_tidak_memuat_baris_tunggakan (assertStringNotContainsString 'Tunggakan lama')
// - test_pesan_mikrotik_gagal_memuat_peringatan (assertStringContainsString 'GAGAL push profil')
// - test_pesan_memuat_pppoe_dan_header (assertStringContainsString 'PPPoE:' dan '🔄 GANTI PAKET')
```

- [ ] **Step 2: Jalankan test, pastikan gagal** — `php artisan test --filter=GantiPaketPesanTest` → FAIL.
- [ ] **Step 3: Implement `pesanGantiPaket(array $d): string`** di `app/Services/TagihanService.php`. Format rupiah: `'Rp ' . number_format($n, 0, ',', '.')`.
- [ ] **Step 4: Jalankan test, pastikan lulus** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(tagihan): format pesan Telegram ganti paket"`

---

### Task 3: Orkestrasi service — `TagihanService::gantiPaket`

Transaksi DB (update `idPaket` + tulis ulang tagihan bulan berjalan), lalu push MikroTik & Telegram setelah commit.

**Files:**
- Modify: `app/Services/TagihanService.php`
- Test: `tests/Feature/GantiPaketServiceTest.php`

**Interfaces:**
- Consumes: Task 1 `rencanaGantiTagihan`, Task 2 `pesanGantiPaket`, `TagihanRepository::hitungTotal`, `MikrotikService::setPppoeProfile`, `TelegramService::kirim`/`aktif`.
- Produces: `TagihanService::gantiPaket(string $encryptedTagihanId, int $idPaketBaru): array` — mengembalikan `ApiResponseTrait` payload (`successResponse`/`errorResponse`) berisi, pada sukses: `bill` (harga/ppn/total/terbayar/sisa/statusBayar terbaru atau null), `mikrotik` ('ok'|'gagal'|'dilewati'), `message` yang menyebut hasil MikroTik.

**Alur `gantiPaket`:**
1. `decrypt` id tagihan → `find`; tidak ada → `errorResponse`. Ambil `idUser`.
2. Muat `user_mikrotik` (idPaket lama, idMikrotik, namaMikrotikUser), `user_detail` (statusPpn), paket lama, paket baru (`Lamtim_paket::find($idPaketBaru)`). Paket baru tidak ada → `errorResponse`.
3. Hitung `diskon` (aturan generate) & `persenPpn`. Cari tagihan bulan berjalan (`idUser`, bulan/tahun sekarang).
4. `rencana = rencanaGantiTagihan($tagihanBulanIni?->statusBayar, $tagihanBulanIni?->terbayar ?? 0, $paketBaru->price, $diskon, $persenPpn)`.
5. `DB::transaction`: update `user_mikrotik_details` (`idPaket`=baru, `idKategori`=paket baru->idKategori). Bila `$rencana !== null`: update tagihan bulan berjalan dengan field rencana; bila `lunasKarenaCicilan`, set `tglBayar=now`, `prosesBy=Auth::id()`, `prosesNama`.
6. Setelah commit: bila `idMikrotik` & `namaMikrotikUser` ada → `setPppoeProfile($idMikrotik, $namaMikrotikUser, $paketBaru->kode)`; `mikrotikStatus` = 'ok'/'gagal' menurut `success`. Bila salah satu kosong → 'dilewati'.
7. Bila `TelegramService::aktif()` → susun data (termasuk `tunggakanLama` & `totalBelum` dari seluruh tagihan `statusBayar=0` pelanggan, pola `TagihanController::show`) → `kirim(pesanGantiPaket($data))`. Abaikan nilai balik.
8. `successResponse` dengan ringkasan.

- [ ] **Step 1: Tulis test yang gagal** (fake MikroTik & Telegram via `$this->app->instance`)

```php
// tests/Feature/GantiPaketServiceTest.php — pakai RefreshDatabase + factory/seed minimal
// - test_tagihan_bulan_berjalan_ikut_harga_paket_baru: Des 200rb -> ganti 150rb => tagihan Des total 150rb; idPaket user_mikrotik berubah
// - test_tunggakan_bulan_lalu_tidak_berubah: tagihan Okt/Nov tetap 200rb setelah ganti
// - test_tagihan_bulan_berjalan_lunas_tidak_disentuh: statusBayar=1 => total tetap
// - test_tanpa_tagihan_bulan_berjalan_hanya_update_idpaket: tidak ada baris bulan ini => idPaket berubah, tak ada tagihan dibuat
// - test_mikrotik_gagal_tetap_commit: fake setPppoeProfile => ['success'=>false]; idPaket & tagihan tetap berubah; response.mikrotik === 'gagal'
// - test_pppoe_kosong_dilewati: namaMikrotikUser null => setPppoeProfile tak dipanggil; response.mikrotik === 'dilewati'
// - test_telegram_dipanggil_saat_aktif: fake TelegramService merekam teks; assert memuat '🔄 GANTI PAKET'
```

- [ ] **Step 2: Jalankan test, pastikan gagal** — `php artisan test --filter=GantiPaketServiceTest` → FAIL.
- [ ] **Step 3: Implement `gantiPaket(...)`** sesuai Alur di atas.
- [ ] **Step 4: Jalankan test, pastikan lulus** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(tagihan): service gantiPaket (tulis ulang tagihan + sync MikroTik + notif Telegram)"`

---

### Task 4: HTTP — route, controller, validasi

**Files:**
- Modify: `routes/modules/tagihan.php`, `app/Http/Controllers/Master/TagihanController.php`
- Test: `tests/Feature/GantiPaketEndpointTest.php`

**Interfaces:**
- Consumes: Task 3 `TagihanService::gantiPaket`.
- Produces: route bernama `tagihan.ganti-paket` → `POST /tagihan/ganti-paket/{id}` (sejajar dengan route `bayar`, di dalam grup role `1,2,3,6,7`). `TagihanController::gantiPaket($id, Request $request)` memvalidasi `idPaket` (required, exists:lamtim_pakets,id, dan paket `isActive=1` serta `price>0`) lalu `return $this->service->gantiPaket($id, (int)$request->idPaket)`.

- [ ] **Step 1: Tulis test yang gagal**

```php
// tests/Feature/GantiPaketEndpointTest.php — actingAs user role penagihan
// - test_endpoint_ganti_paket_sukses: POST ganti-paket => 200, tagihan bulan ini total berubah
// - test_tolak_paket_tidak_aktif: idPaket isActive=0 => 422
// - test_tolak_paket_harga_nol: price=0 => 422
```

- [ ] **Step 2: Jalankan test, pastikan gagal** — `php artisan test --filter=GantiPaketEndpointTest` → FAIL.
- [ ] **Step 3: Tambah route di `routes/modules/tagihan.php`** (sejajar `bayar`) dan method `gantiPaket` + validasi di `TagihanController`.
- [ ] **Step 4: Jalankan test, pastikan lulus** — PASS.
- [ ] **Step 5: Commit** — `git commit -m "feat(tagihan): endpoint ganti-paket"`

---

### Task 5: Frontend — panel "Ganti Paket" di modal kasir

Tombol di samping "Metode Pembayaran" membuka panel: paket sekarang + dropdown paket aktif → konfirmasi → panggil endpoint → muat ulang rincian modal.

**Files:**
- Modify: `resources/views/content/tagihan/tagihan.blade.php`
- Modify: `app/Http/Controllers/Master/TagihanController.php` (sertakan daftar paket aktif ke view `index`, dan `paket_nama`/`idPaket` saat ini sudah ada di `show`)

**Interfaces:**
- Consumes: route `tagihan.ganti-paket`; endpoint `tagihan.show` untuk refresh.
- Produces: elemen UI `#btn-ganti-paket`, panel `#panel-ganti-paket` (dropdown `#select-paket-baru`, tombol `#btn-konfirmasi-ganti-paket`), di dalam `#form-bayar` dekat label Metode Pembayaran ([tagihan.blade.php:1458](../../../resources/views/content/tagihan/tagihan.blade.php#L1458)).

- [ ] **Step 1: Tambah daftar paket aktif ke view.** Di `TagihanController::index`, kirim `$pakets = Lamtim_paket::where('isActive',1)->where('price','>',0)->get(['id','nama','price','kode'])` ke blade. Verifikasi manual: `php artisan test` tetap hijau (tidak ada regresi).
- [ ] **Step 2: Tambah markup panel Ganti Paket** di `tagihan.blade.php` tepat sebelum blok Metode Pembayaran: tombol toggle + panel tersembunyi berisi "Paket saat ini: <span id="gp-paket-sekarang">" dan `<select id="select-paket-baru">` (opsi dari `$pakets`) + tombol konfirmasi.
- [ ] **Step 3: Isi "paket sekarang" saat modal dibuka.** Di `bukaModalKasir` ([tagihan.blade.php:503](../../../resources/views/content/tagihan/tagihan.blade.php#L503)), set `#gp-paket-sekarang` dari `billData.paket_nama`; sembunyikan panel & reset dropdown.
- [ ] **Step 4: Handler konfirmasi ganti paket.** Pada klik `#btn-konfirmasi-ganti-paket`: `Swal` konfirmasi ("Ganti paket <X> → <Y>? Tagihan bulan berjalan ikut harga baru.") → `POST {tagihan.ganti-paket}` dengan `idPaket` terpilih + CSRF → sukses: `Swal` info hasil (termasuk peringatan bila `mikrotik==='gagal'`), lalu muat ulang rincian via `GET tagihan/{id}` dan panggil `bukaModalKasir` agar angka modal (harga/total/sisa) ter-refresh; gagal: `Swal` error.
- [ ] **Step 5: Verifikasi manual di browser** (atau `webapp-testing`): buka kasir seorang pelanggan, ganti paket, pastikan badge paket & total modal berubah dan modal tetap siap untuk Bayar.
- [ ] **Step 6: Commit** — `git commit -m "feat(tagihan): tombol & panel ganti paket di modal kasir"`

---

## Catatan pengerjaan

- Attribution commit mengikuti aturan repo (Co-Authored-By sesuai system-reminder).
- Logika berisiko (uang) ada di Task 1 & 3 → kerjakan dengan TDD, jangan lewati langkah "pastikan test gagal".
- Minimalis (ponytail): jangan menambah abstraksi/dependency di luar yang disebut plan ini.
