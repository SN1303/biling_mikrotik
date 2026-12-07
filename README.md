# lamtim_biling_mikrotik
aplikasi biling rt rw net sederhana

## Pasang / update di server

1. `.env` produksi: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` milik server sendiri (jangan salin dari `.env.example`).
2. Ambil kode lalu jalankan:
   ```
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   npm ci && npm run build
   php artisan optimize
   ```
   Build frontend butuh Node 18 ke atas.
3. Cron sekali saja, supaya tagihan bulanan terbit otomatis tiap tanggal 1 jam 00:10:
   `* * * * * cd /path/ke/aplikasi && php artisan schedule:run >> /dev/null 2>&1`

## GenieACS (ONT & WiFi pelanggan)

Opsional. Isi di `.env`, lalu ikuti [docs/genieacs/README.md](docs/genieacs/README.md) (membuka NBI ke VM billing; GenieACS tidak perlu ditambah apa-apa).

Belum punya GenieACS? Pakai GenieACS siap pakai (sudah termasuk UI multi-tab) di [SN1303/GACS-multitabV2](https://github.com/SN1303/GACS-multitabV2), lalu arahkan `GENIEACS_URL` ke NBI-nya.

```
GENIEACS_URL=http://<ip-genieacs>:7557   # kosong = fitur ONT mati
GENIEACS_USER=
GENIEACS_PASS=
GENIEACS_ONLINE_MENIT=10
GENIEACS_REMOTE_HOST=                    # opsional: subdomain remote web ONT, lihat panduan
```

## Notifikasi Telegram pelanggan offline

Opsional. Billing mengirim ringkasan ke Telegram: pelanggan PPPoE yang offline lebih dari 10 menit (dikelompokkan per ODP, gangguan massal ditandai ⚠️) dan yang online lagi.

1. Isi `.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`, `PPP_NOTIF_SECRET` (kode acak ≥ 32 karakter), dan `PPP_NOTIF_URL` (alamat billing yang bisa dijangkau MikroTik; kosong = `APP_URL`).
2. Di halaman **MikroTik**, menu ⋮ → **Pasang skrip otomatis**. Atau **Skrip manual**, lalu tempel sendiri di Winbox (*PPP → Profiles → Scripts*, On Up dan On Down). Skrip lain di profile tidak diubah.
3. Pastikan cron penjadwal berjalan (lihat di atas): `ppp:notifikasi` tiap menit dan `ppp:cocokkan` tiap 10 menit.

Laporan juga menandai **dugaan putus jalur** di ODP induk, ODC (termasuk ODC berinduk ODC), atau OLT: bila pelanggan offline tersebar di minimal `PPP_NOTIF_AMBANG_JALUR` cabang (bawaan 2) dan minimal `PPP_NOTIF_RASIO_JALUR` dari pelanggan di bawahnya offline (bawaan 0.5). Hanya titik teratas yang dilaporkan. Supaya akurat, isi induk ODP (ODP/ODC) dan induk ODC di data jaringan.

Pelanggan nonaktif, diisolir, atau dengan secret PPPoE nonaktif tidak dikabari. Profile PPP baru yang dibuat belakangan perlu dipasang ulang. Username PPPoE yang berisi `+`, `&`, atau `%` tidak terbaca dengan benar oleh laporan MikroTik.

**Kalau sebelumnya sudah memakai skrip bot Telegram lain di on-up/on-down**, hapus atau matikan skrip itu, supaya notifikasi tidak dobel. Tombol pasang tidak menyentuh skrip lain.

## Menjalankan tes

Tes memakai database terpisah `lamtim_biling_test` (lihat `phpunit.xml`), jadi data asli tidak tersentuh.
Strukturnya dibangun dari `database/schema/mysql-schema.sql`, lalu migration yang lebih baru.

1. Buat database kosong sekali saja: `CREATE DATABASE lamtim_biling_test;`
2. Pastikan client `mysql` di PATH versi baru (MariaDB 10.5+ / MySQL 8).
3. Jalankan `php artisan test`.

Setelah menambah banyak migration, perbarui schema dengan `php artisan schema:dump`.
