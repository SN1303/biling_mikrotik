# Desain: Ganti Paket Pelanggan dari Kasir Pembayaran

Tanggal: 2026-12-02
Status: Menunggu persetujuan

## Latar & Tujuan (why)

Kolektor sering datang ke rumah pelanggan, lalu pelanggan minta pindah paket di tempat.
Tagihan bulan berjalan sudah kadung ter-generate otomatis tiap tanggal 1
([app/Console/Kernel.php:16](../../../app/Console/Kernel.php#L16), model prabayar).
Saat ini tidak ada cara mengganti paket dari layar bayar; petugas harus utak-atik manual
(hapus tagihan / ubah paket lewat menu lain), yang berisiko menghilangkan jejak dan cicilan.

Tujuan: petugas bisa ganti paket langsung dari modal "Kasir Pembayaran" dalam sekali alur,
tagihan bulan berjalan otomatis menyesuaikan harga paket baru, lalu dibayar seperti biasa.

## Goals

- Tombol **Ganti Paket** di modal bayar (`modalBayar`), di samping "Metode Pembayaran".
- Panel kecil: tampil paket saat ini + dropdown paket aktif → pilih → konfirmasi.
- Tagihan **bulan berjalan** (bulan & tahun = sekarang) ditulis ulang ke harga paket baru
  (harga, PPN, total dihitung ulang) **di baris yang sama** (bukan hapus + buat baru).
- `user_mikrotik_details.idPaket` ikut diganti → generate bulan depan dst pakai paket baru.
- Profil MikroTik di-push ke router (kecepatan/ip pool ikut berubah).
- Notifikasi Telegram terkirim tiap kali ada ganti paket.

## Non-goals

- Tidak menghitung ulang **tunggakan bulan-bulan sebelumnya** — dibekukan di harga lama.
- Tidak mengubah logika/alur tombol **Bayar** yang sudah ada.
- Tidak ada prorata per hari.
- Tidak membuat `TelegramService` baru — pakai yang sudah ada.

## Anti-goals (bikin gagal walau "jalan")

- Menghapus baris tagihan lalu membuat baru → hilang nomor tagihan, jejak, dan cicilan. Dilarang.
- Ganti paket gagal total hanya karena router MikroTik sedang offline.
- Menyentuh tagihan tunggakan lama atau tagihan yang sudah lunas.

## Constraints

- Tagihan menyimpan **snapshot** `idPaket`/`harga`/`ppn`/`total` saat terbit
  ([app/Repositories/TagihanRepository.php:207](../../../app/Repositories/TagihanRepository.php#L207)).
  Riwayat tagihan lama harus tetap akurat.
- Unique `(idUser, bulan, tahun)` pada tagihan → "tagihan bulan berjalan" unik & mudah dikenali.
- PPN & diskon harus dihitung ulang dengan cara yang sama seperti generate
  (`hitungTotal`, ikut `statusPpn` pelanggan dan diskon bulan ini).
- `TelegramService::kirim($teks)` menerima **teks biasa** (tanpa Markdown), dan tidak pernah
  melempar exception.

## Approaches yang dipertimbangkan

- **A — Bekukan semua tagihan yang sudah terbit.** Ganti paket hanya berlaku untuk generate
  berikutnya; tagihan bulan berjalan tetap harga lama. Paling simpel, tak menyentuh tagihan.
- **B — Tulis ulang tagihan bulan berjalan (DIPILIH).** Tagihan bulan ini ikut harga paket baru;
  tunggakan bulan sebelumnya tetap beku. Sesuai model **prabayar**: yang dibayar bulan ini adalah
  untuk pemakaian paket baru ke depan.
- **C — Prorata per hari.** Paling "adil" tapi kompleks; jarang dipakai ISP kecil. Dibuang.

Dipilih **B** karena cocok dengan prabayar dan sesuai ekspektasi petugas di lapangan,
tanpa kerumitan prorata.

## Keputusan "how" yang sudah diambil

**Aturan ganti paket** (contoh: kolektor datang Desember, paket 200 → 150):

| Tagihan | Jadi |
|---|---|
| Oktober, November (tunggakan lama) | tetap 200 (beku) |
| Desember (bulan berjalan) | 150 (ditulis ulang) |
| Januari dst (generate baru) | 150 |

**Alur UI:** tombol "Ganti Paket" → panel (paket sekarang + dropdown paket `isActive`) →
konfirmasi → tagihan di-update di server → angka di modal (harga/PPN/total/sisa) refresh →
petugas lanjut tekan Bayar seperti biasa. Logika Bayar tidak diubah.

**Target tulis ulang:** baris tagihan dengan `idUser` = pelanggan, `bulan`/`tahun` = sekarang.
Dihitung ulang: `idPaket`, `harga` (= price paket baru), `ppn`, `total` lewat `hitungTotal`.
`terbayar` tidak diubah; `sisa` = `total − terbayar` menyesuaikan.

**Kasus khusus:**
- Tagihan bulan berjalan **sudah lunas** (`statusBayar=1`) → tidak diutak-atik; ganti paket hanya
  berlaku Januari dst (tetap update `idPaket` + MikroTik).
- Tagihan bulan berjalan **sudah dicicil** (`terbayar>0`) → total dihitung ulang ke paket baru,
  cicilan tetap; bila `terbayar ≥ total` baru → tagihan otomatis lunas.
- **Tidak ada** tagihan bulan berjalan (belum ke-generate) → cukup update `idPaket` + MikroTik;
  generate berikutnya sudah pakai paket baru.
- **MikroTik gagal push** (router offline) → tagihan & `idPaket` tetap tersimpan; kembalikan
  peringatan "profil MikroTik gagal di-push, coba sync ulang". Ganti paket tidak dibatalkan.

**Notifikasi Telegram:** setelah ganti paket sukses, kirim teks biasa via `TelegramService::kirim`.
Kegagalan Telegram hanya dicatat log, tidak membatalkan ganti paket. Format final:

```
🔄 GANTI PAKET

Pelanggan: Budi Santoso (Budi RT3)
PPPoE: budi-rt3
Paket: Home 200 (Rp 200.000) → Home 150 (Rp 150.000)

Tagihan Desember 2026: Rp 200.000 → Rp 150.000
Tunggakan lama (beku): Rp 400.000  (Okt, Nov)
Total belum terbayar: Rp 550.000

MikroTik: profil baru terpasang ✅
Petugas: Andi (kolektor)
Waktu: 02/12/2026 14:35
```

Field sumber: nama (`user.name`) + julukan (`user.julukan`); PPPoE (`namaMikrotikUser`);
paket lama/baru beserta `price`; dampak tagihan bulan berjalan (harga lama → baru, atau
keterangan "sudah lunas / belum terbit"); tunggakan lama & total dari `total_tunggakan`
([TagihanController.php:252](../../../app/Http/Controllers/Master/TagihanController.php#L252));
status MikroTik (✅ terpasang / ⚠️ GAGAL push — perlu sync ulang); petugas (`Auth`); waktu.

Baris "Tunggakan lama" & "Total belum terbayar" **dihilangkan** bila pelanggan tanpa tunggakan.

**Transaksi DB:** update tagihan + update `user_mikrotik_details.idPaket` dibungkus satu transaksi
(`DB::transaction`). Push MikroTik & kirim Telegram dilakukan **setelah** commit (efek samping luar).

**Keamanan/audit:** endpoint ganti paket mengikuti proteksi menu tagihan yang ada; catat pelaku
(`Auth::id`/nama) di notifikasi/log.

## Yang diserahkan ke builder

- Nama & lokasi endpoint/route (ikut pola `TagihanController`/service yang ada).
- Detail tata letak panel "Ganti Paket" di dalam modal (ikut gaya POS yang sudah ada).
- Pemilihan method sinkron MikroTik yang tepat di `MikrotikService` untuk menerapkan profil paket baru.
- Format teks pesan Telegram final.
- Tes (TDD) untuk logika tulis-ulang tagihan: tunggakan beku, bulan berjalan berubah,
  kasus lunas, kasus cicilan, dan kasus tagihan bulan berjalan belum ada.
