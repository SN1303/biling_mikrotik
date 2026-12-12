<?php

namespace App\Services;

use App\Models\Lamtim_address_list;
use App\Models\Lamtim_ip_pool;
use App\Models\Lamtim_kategori;
use App\Models\Lamtim_mikrotik;
use App\Models\Lamtim_paket;
use App\Models\Lamtim_tagihans;
use App\Models\Lamtim_user_details;
use App\Models\Lamtim_user_mikrotik_details;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Sinkron MikroTik dua tahap: tarik() hanya membaca router & membandingkan dengan DB (snapshot di cache),
 * terapkan() menulis DB sesuai pilihan admin, hanya dari isi snapshot (klien tidak bisa menyisipkan data lain).
 */
class SinkronMikrotikService
{
  private const SNAPSHOT_MENIT = 30;
  // Lebih lama dari set_time_limit(600) di controller: lock tidak boleh lepas di tengah terapkan
  private const LOCK_DETIK = 660;

  public function __construct(private MikrotikService $mikrotik)
  {
  }

  // ===== Tahap 1: tarik (baca saja) =====

  public function tarik(int $idUser, Lamtim_mikrotik $mt): array
  {
    $id = (int) $mt->id;
    $peringatan = [];

    $profiles = $this->baca($mt, '/ppp/profile/print');
    if (!$profiles) {
      throw new HttpException(422, 'Router tidak mengirim daftar paket (PPP Profile). Minta teknisi cek izin user API.');
    }
    $semuaSecret = $this->baca($mt, '/ppp/secret/print');
    if (!$semuaSecret) {
      throw new HttpException(422, 'Router tidak mengirim data akun PPPoE. Minta teknisi cek izin user API.');
    }
    $sesiAktif = $this->bacaLunak($id, '/ppp/active/print', 'sesi aktif', $peringatan);
    $pools = $this->bacaLunak($id, '/ip/pool/print', 'IP pool', $peringatan);
    $daftarIp = $this->bacaLunak($id, '/ip/firewall/address-list/print', 'address list', $peringatan);

    // Service "any" (default RouterOS) juga dipakai untuk PPPoE, jadi ikut diambil
    $secrets = array_values(array_filter($semuaSecret, fn($s) => in_array($s['service'] ?? 'any', ['pppoe', 'any'], true)));
    $kat = $this->infoKategori();
    $paketDiff = $this->bandingkanPaket($profiles, $secrets, $kat);
    $jaringan = $this->bandingkanJaringan($pools, $daftarIp);
    $pelanggan = $this->bandingkanPelanggan($id, $secrets, $sesiAktif, $paketDiff['baru_map'], array_column($semuaSecret, 'name'));

    // Daftar router kosong sebagian biasanya karena terpotong, bukan karena pelanggan berhenti massal
    $jumlahApp = $pelanggan['jumlah_app'];
    if ($jumlahApp >= 5 && count($semuaSecret) * 2 < $jumlahApp) {
      $peringatan[] = 'Jumlah akun di router (' . count($semuaSecret) . ') jauh lebih sedikit dari data aplikasi (' . $jumlahApp . '). Data mungkin terpotong.';
    }

    $token = Str::random(40);
    $diambil = now()->format('Y-m-d H:i:s');
    $respons = [
      'token' => $token,
      'diambil_at' => $diambil,
      'router' => ['id' => $id, 'nama' => $mt->nama],
      'kategori' => $kat['respons'],
      'paket' => [
        'baru' => $paketDiff['baru'],
        'berubah' => $paketDiff['berubah'],
        'harga_nol' => $paketDiff['harga_nol'],
        'ambigu' => $paketDiff['ambigu'],
      ],
      'pelanggan' => ['sama' => $pelanggan['sama'], 'items' => $pelanggan['items']],
      'orphan' => $pelanggan['orphan'],
      'jaringan' => $jaringan['respons'],
      'peringatan' => $peringatan,
    ];

    // Password hanya ada di snapshot terenkripsi, tidak pernah di respons
    $snapshot = [
      'respons' => $respons,
      'secrets' => $pelanggan['secrets'],
      'pool' => $jaringan['pool_data'],
      'sidik' => $paketDiff['sidik'],
    ];
    Cache::put(
      $this->kunci($idUser, $id, $token),
      Crypt::encryptString(json_encode($snapshot)),
      now()->addMinutes(self::SNAPSHOT_MENIT)
    );

    return $respons;
  }

  /** Baca endpoint wajib; gagal koneksi/login jadi pesan awam. */
  private function baca(Lamtim_mikrotik $mt, string $perintah): array
  {
    try {
      return MikrotikMulti::commandApi($mt->id, $perintah) ?: [];
    } catch (\Throwable $e) {
      Log::error("Sinkron: gagal membaca {$perintah} dari MikroTik ID {$mt->id}: " . $e->getMessage());
      if (stripos($e->getMessage(), 'user name or password') !== false) {
        throw new HttpException(422, "Login ke MikroTik \"{$mt->nama}\" ({$mt->ip}) ditolak: username/password salah. Perbarui di menu Jaringan, MikroTik, Server MikroTik.");
      }
      throw new HttpException(422, "Tidak bisa terhubung ke MikroTik \"{$mt->nama}\" ({$mt->ip}:{$mt->port}). Periksa IP, port, dan jaringan (detail di log server).");
    }
  }

  /** Endpoint pelengkap: gagal dibaca tidak membatalkan tarik, hanya diberi peringatan. */
  private function bacaLunak(int $id, string $perintah, string $label, array &$peringatan): array
  {
    try {
      return MikrotikMulti::commandApi($id, $perintah) ?: [];
    } catch (\Throwable $e) {
      Log::warning("Sinkron: gagal membaca {$perintah} dari MikroTik ID {$id}: " . $e->getMessage());
      $peringatan[] = "Data {$label} tidak bisa dibaca dari router, bagian itu dilewati.";
      return [];
    }
  }

  private function infoKategori(): array
  {
    $aktif = Lamtim_kategori::where('isActive', 1)->orderBy('id')->get(['id', 'nama']);
    $gratis = $aktif->first(fn($k) => stripos((string) $k->nama, 'gratis') !== false);
    $default = $aktif->first(fn($k) => strcasecmp((string) $k->nama, 'UMUM') === 0)
      ?? $aktif->first(fn($k) => stripos((string) $k->nama, 'gratis') === false);

    return [
      'gratis_id' => $gratis->id ?? null,
      'default_id' => $default->id ?? null,
      'respons' => [
        'akan_buat_umum' => $aktif->isEmpty(),
        'default_id' => $default->id ?? null,
        'gratis_id' => $gratis->id ?? null,
      ],
    ];
  }

  private function bandingkanPaket(array $profiles, array $secrets, array $kat): array
  {
    $pakets = Lamtim_paket::with('kategori:id,nama')->get();
    $dipakaiDb = Lamtim_user_mikrotik_details::whereNotNull('idPaket')->selectRaw('idPaket, count(*) as jml')
      ->groupBy('idPaket')->pluck('jml', 'idPaket');
    $dipakaiProfile = [];
    foreach ($secrets as $s) {
      $k = mb_strtolower($s['profile'] ?? 'default');
      $dipakaiProfile[$k] = ($dipakaiProfile[$k] ?? 0) + 1;
    }

    $baru = $berubah = $hargaNol = $ambigu = $sidik = [];
    $sudah = [];
    foreach ($profiles as $p) {
      $nama = $p['name'] ?? null;
      // Profile isolir/default bukan paket yang dijual
      if (!$nama || in_array($nama, ['default', 'default-encryption'], true) || MikrotikService::isIsolirProfile($nama)) {
        continue;
      }
      $kunci = mb_strtolower($nama);
      if (isset($sudah[$kunci])) {
        continue; // profile kembar beda huruf besar/kecil tidak membuat entri dobel
      }
      $sudah[$kunci] = true;

      $cocok = $pakets->filter(fn($x) => mb_strtolower((string) $x->kode) === $kunci || mb_strtolower((string) $x->nama) === $kunci)->values();
      if ($cocok->count() > 1) {
        $ambigu[] = ['profile' => $nama, 'ids' => $cocok->pluck('id')->all()];
        continue;
      }

      $speed = $p['rate-limit'] ?? null;
      $pool = $p['remote-address'] ?? null;
      if ($cocok->isEmpty()) {
        $baru[] = [
          'profile' => $nama,
          'speed_limit' => $speed,
          'ip_pool' => $pool,
          'kategori_saran_id' => (stripos($nama, 'gratis') !== false && $kat['gratis_id']) ? $kat['gratis_id'] : $kat['default_id'],
          'dipakai' => $dipakaiProfile[$kunci] ?? 0,
        ];
        continue;
      }

      $paket = $cocok->first();
      $sidik[$paket->id] = $this->sidikPaket($paket);
      $perubahan = [];
      if ($speed !== null && (string) $paket->speed_limit !== $speed) {
        $perubahan['speed_limit'] = [$paket->speed_limit, $speed];
      }
      if ($pool !== null && (string) $paket->ip_pool !== $pool) {
        $perubahan['ip_pool'] = [$paket->ip_pool, $pool];
      }
      if ((string) $paket->kode !== $nama) {
        $perubahan['kode'] = [$paket->kode, $nama];
      }
      if ($perubahan) {
        $berubah[] = ['id' => $paket->id, 'nama' => $paket->nama, 'profile' => $nama, 'perubahan' => $perubahan];
      }
      if ((float) $paket->price <= 0 && !$this->paketGratis($paket) && ($dipakaiDb[$paket->id] ?? 0) > 0) {
        $hargaNol[] = ['id' => $paket->id, 'nama' => $paket->nama, 'dipakai' => (int) $dipakaiDb[$paket->id]];
      }
    }

    return [
      'baru' => $baru,
      'baru_map' => collect($baru)->keyBy(fn($b) => mb_strtolower($b['profile']))->all(),
      'berubah' => $berubah,
      'harga_nol' => $hargaNol,
      'ambigu' => $ambigu,
      'sidik' => $sidik,
    ];
  }

  /** Selaras TagihanRepository::rincianTagihan: gratis bila kategori atau nama paket memuat "gratis". */
  private function paketGratis(Lamtim_paket $paket): bool
  {
    return stripos((string) optional($paket->kategori)->nama, 'gratis') !== false
      || stripos((string) $paket->nama, 'gratis') !== false;
  }

  private function sidikPaket(Lamtim_paket $paket): array
  {
    return ['updated_at' => (string) $paket->updated_at, 'price' => (string) (float) $paket->price];
  }

  private function bandingkanJaringan(array $pools, array $daftarIp): array
  {
    $poolDb = Lamtim_ip_pool::pluck('ranges', 'name');
    $poolBaru = $poolBerubah = $poolData = [];
    foreach ($pools as $p) {
      $nama = $p['name'] ?? null;
      if (!$nama || isset($poolData[$nama])) {
        continue;
      }
      $ranges = $p['ranges'] ?? '';
      if (!$poolDb->has($nama)) {
        $poolBaru[] = ['name' => $nama, 'ranges' => $ranges];
      } elseif ((string) $poolDb[$nama] !== $ranges) {
        $poolBerubah[] = ['name' => $nama, 'ranges_lama' => (string) $poolDb[$nama], 'ranges_baru' => $ranges];
      } else {
        continue;
      }
      $poolData[$nama] = ['ranges' => $ranges, 'next_pool' => $p['next-pool'] ?? null];
    }

    $listDb = Lamtim_address_list::pluck('name')->flip();
    $listBaru = collect($daftarIp)->pluck('list')->filter()->unique()->reject(fn($n) => isset($listDb[$n]))->values()->all();

    return [
      'respons' => ['pool_baru' => $poolBaru, 'pool_berubah' => $poolBerubah, 'list_baru' => $listBaru],
      'pool_data' => $poolData,
    ];
  }

  /** $semuaNama: nama semua akun di router (semua service), agar akun ovpn/l2tp tidak dianggap hilang. */
  private function bandingkanPelanggan(int $id, array $secrets, array $sesiAktif, array $profilBaru, array $semuaNama): array
  {
    $ipAktif = [];
    foreach ($sesiAktif as $a) {
      $ipAktif[$a['name'] ?? ''] = $a['address'] ?? '';
    }

    $detail = $this->detailRouter($id);
    $namaLain = Lamtim_user_mikrotik_details::whereNotNull('idMikrotik')->where('idMikrotik', '!=', $id)->pluck('namaMikrotikUser')->flip();
    $cariPaket = $this->mikrotik->pencariPaket();

    $items = $simpan = [];
    $sama = 0;
    $idUserPindah = [];
    foreach ($secrets as $s) {
      $nama = $s['name'] ?? '';
      if ($nama === '') {
        continue;
      }
      $profile = $s['profile'] ?? 'default';
      $isolir = MikrotikService::isIsolirProfile($profile);
      $mati = ($s['disabled'] ?? 'false') === 'true';
      $service = $s['service'] ?? 'pppoe';
      // Prioritas IP: remote-address (statis), lalu sesi aktif. Bukan local-address (itu IP gateway)
      $ip = ($s['remote-address'] ?? '') ?: ($ipAktif[$nama] ?? '');
      $d = $detail->get($nama);
      $paket = $cariPaket($profile);
      $baru = (!$paket && !$isolir) ? ($profilBaru[mb_strtolower($profile)] ?? null) : null;

      $label = [];
      $tampilPaket = false;
      if (!$d) {
        $label[] = 'baru';
        $isolir && $label[] = 'isolir';
        $mati && $label[] = 'dimatikan';
        if (!$paket && !$baru) {
          $label[] = 'tanpa_paket';
        }
        $tampilPaket = true;
      } else {
        $profilBerubah = !empty($d->profileMikrotikUser) && mb_strtolower($d->profileMikrotikUser) !== mb_strtolower($profile);
        if ($isolir && !$d->statusIsolir) {
          $label[] = 'isolir';
        } elseif (!$isolir && $d->statusIsolir) {
          $label[] = 'buka_isolir';
        }
        if ($mati && !$d->ppp_secret_nonaktif) {
          $label[] = 'dimatikan';
        } elseif (!$mati && $d->ppp_secret_nonaktif) {
          $label[] = 'dihidupkan';
        }
        // Aturan paket sama dengan MikrotikService::executeSyncCustomers
        if (!$isolir) {
          if (($paket || $baru) && ($profilBerubah || !$d->idPaket)) {
            if ($baru || (int) $paket->id !== (int) $d->idPaket) {
              $label[] = 'pindah_paket';
              $tampilPaket = true;
              $idUserPindah[] = $d->idUser;
            }
          } elseif ($paket && (int) $paket->id !== (int) $d->idPaket) {
            // Profile tidak berubah, paket diatur admin (mis. gratis ber-profile 7M): tidak ada yang perlu disinkron
          } elseif (!$paket && !$baru && $profilBerubah && $d->idPaket) {
            $label[] = 'paket_dipertahankan';
          } elseif (!$paket && !$baru && !$d->idPaket) {
            $label[] = 'tanpa_paket';
          }
        }
        // Password/service diganti di router atau router belum tercatat: harus ikut sinkron.
        // IP tidak dihitung: IP dinamis berubah tiap sesi dan sudah diperbarui cron ppp:cocokkan.
        if (!$label && ((string) ($s['password'] ?? '') !== (string) $d->password
          || $service !== (string) $d->serviceMikrotikUser
          || (string) ($s['.id'] ?? '') !== (string) $d->idMikrotikUser
          || !$d->idMikrotik)) {
          $label[] = 'data_akun';
        }
      }

      $konflik = !$d && isset($namaLain[$nama]);
      if (!$label) {
        $sama++;
        continue;
      }

      $items[] = [
        'name' => $nama,
        'status' => $d ? 'existing' : 'new',
        'nama_pelanggan' => $d ? ($d->user->name ?? null) : null,
        'profile' => $profile,
        'ip' => $ip,
        'paket_sekarang' => ($d && $d->paket) ? ['id' => $d->paket->id, 'nama' => $d->paket->nama, 'price' => $this->angka($d->paket->price)] : null,
        'paket_baru' => !$tampilPaket ? null : ($paket
          ? ['id' => $paket->id, 'nama' => $paket->nama, 'price' => $this->angka($paket->price), 'akan_dibuat' => false]
          : ($baru ? ['id' => null, 'nama' => $profile, 'price' => null, 'akan_dibuat' => true] : null)),
        'perubahan' => $label,
        'tagihan_bulan_ini' => false,
        'konflik' => $konflik,
        'pilih_default' => !$konflik && !in_array('tanpa_paket', $label, true) && !(!$d && $service === 'any' && !$paket),
      ];
      if (!$konflik) {
        $simpan[$nama] = [
          'mikrotik_id' => (string) ($s['.id'] ?? ''),
          'password' => $s['password'] ?? '',
          'service' => $service,
          'profile' => $profile,
          'remote_address' => $ip,
          'disabled' => $mati,
        ];
      }
    }

    // Tagihan bulan berjalan tidak ikut berubah saat pindah paket: tandai agar admin tahu
    if ($idUserPindah) {
      $punya = Lamtim_tagihans::where('bulan', now()->month)->where('tahun', now()->year)
        ->whereIn('idUser', array_unique($idUserPindah))->pluck('idUser')->flip();
      foreach ($items as $i => $it) {
        if (in_array('pindah_paket', $it['perubahan'], true) && isset($punya[$detail->get($it['name'])->idUser])) {
          $items[$i]['tagihan_bulan_ini'] = true;
        }
      }
    }

    // Pelanggan router ini yang secret-nya tidak ada di router (dihapus/di-rename): tetap aktif & ditagih
    $namaDiRouter = array_flip($semuaNama);
    $tagihanAktif = Lamtim_user_details::where('statusTagihan', 1)->pluck('idUser')->flip();
    $milikRouter = $detail->filter(fn($d) => (int) $d->idMikrotik === $id);
    $orphan = $milikRouter
      ->filter(fn($d) => !isset($namaDiRouter[$d->namaMikrotikUser]) && ($d->user->isActive ?? 0) && isset($tagihanAktif[$d->idUser]))
      ->map(fn($d) => ['name' => $d->namaMikrotikUser, 'nama_pelanggan' => $d->user->name ?? '-'])
      ->values()->all();

    return [
      'sama' => $sama,
      'items' => $items,
      'orphan' => $orphan,
      'secrets' => $simpan,
      'jumlah_app' => $milikRouter->count(),
    ];
  }

  /**
   * Detail pelanggan yang boleh dicocokkan ke router ini (milik router ini atau idMikrotik kosong),
   * dikunci per nama secret; yang sudah terikat ke router ini diutamakan.
   */
  private function detailRouter(int $id, ?array $nama = null, bool $relasi = true)
  {
    return Lamtim_user_mikrotik_details::query()
      ->when($relasi, fn($q) => $q->with(['user:id,name,isActive', 'paket:id,nama,price']))
      ->where(fn($q) => $q->where('idMikrotik', $id)->orWhereNull('idMikrotik'))
      ->when($nama !== null, fn($q) => $q->whereIn('namaMikrotikUser', $nama))
      ->orderByRaw('idMikrotik IS NULL')
      ->get()
      ->unique('namaMikrotikUser')
      ->keyBy('namaMikrotikUser');
  }

  /** Harga bulat tampil sebagai int. */
  private function angka($nilai): int|float|null
  {
    if ($nilai === null) {
      return null;
    }
    $f = (float) $nilai;
    return $f == floor($f) ? (int) $f : $f;
  }

  // ===== Tahap 2: terapkan =====

  public function terapkan(int $idUser, array $in): array
  {
    $id = (int) $in['id_mikrotik'];
    $dipilihPaket = collect($in['paket'] ?? [])->keyBy(fn($p) => mb_strtolower($p['profile']));
    $dipilihPool = $in['pool'] ?? [];
    $dipilihList = $in['address_list'] ?? [];
    $dipilihNama = $in['pelanggan'] ?? [];

    $lock = Cache::lock("sync:router:{$id}", self::LOCK_DETIK);
    if (!$lock->get()) {
      throw new HttpException(409, 'Sinkron sedang dijalankan admin lain. Coba lagi sebentar.');
    }

    try {
      $kunci = $this->kunci($idUser, $id, $in['token']);
      $mentah = Cache::get($kunci);
      try {
        $snap = $mentah ? json_decode(Crypt::decryptString($mentah), true) : null;
      } catch (\Illuminate\Contracts\Encryption\DecryptException) {
        $snap = null; // APP_KEY berganti / cache rusak: perlakukan seperti kedaluwarsa
      }
      if (!$snap) {
        throw new HttpException(410, 'Data sudah kedaluwarsa, ambil ulang dari router.');
      }
      $respons = $snap['respons'];

      // Semua pilihan harus berasal dari snapshot
      $paketBaru = collect($respons['paket']['baru'])->keyBy(fn($b) => mb_strtolower($b['profile']));
      $poolSah = collect($respons['jaringan']['pool_baru'])->merge($respons['jaringan']['pool_berubah'])->pluck('name')->all();
      $namaSah = collect($respons['pelanggan']['items'])->where('konflik', false)->pluck('name')->all();
      foreach ([
        'paket' => [$dipilihPaket->keys()->all(), $paketBaru->keys()->all()],
        'pool' => [$dipilihPool, $poolSah],
        'daftar IP' => [$dipilihList, $respons['jaringan']['list_baru']],
        'pelanggan' => [$dipilihNama, $namaSah],
      ] as $label => [$pilih, $sah]) {
        if (array_diff($pilih, $sah)) {
          throw new HttpException(422, "Pilihan {$label} tidak ada di data yang diambil. Ambil ulang dari router.");
        }
      }

      // Paket baru berharga 0 hanya boleh untuk kategori gratis (selaras TagihanRepository::rincianTagihan)
      $namaKategori = Lamtim_kategori::whereIn('id', array_filter(array_merge(
        $dipilihPaket->pluck('id_kategori')->all(),
        [$in['kategori_default_id'] ?? null]
      )))->pluck('nama', 'id');
      foreach ($dipilihPaket as $p) {
        $idKat = $p['id_kategori'] ?? $in['kategori_default_id'] ?? null;
        $kategoriGratis = $idKat && stripos((string) ($namaKategori[$idKat] ?? ''), 'gratis') !== false;
        if ((int) $p['harga'] === 0 && !$kategoriGratis && stripos($p['profile'], 'gratis') === false) {
          throw new HttpException(422, "Paket \"{$p['profile']}\" berharga Rp 0 tetapi bukan kategori gratis. Isi harganya atau pilih kategori gratis.");
        }
      }

      $this->pastikanPaketBelumBerubah($snap['sidik'], $dipilihPaket->keys()->all());

      $laporan = $this->tulis($id, $in, $respons, $snap, $dipilihPaket, $dipilihPool, $dipilihList, $dipilihNama);
      Cache::forget($kunci);

      Log::info('Sinkron MikroTik diterapkan', [
        'user' => $idUser, 'router' => $id,
        'pool' => $laporan['pool'], 'address_list' => $laporan['address_list'],
        'paket' => $laporan['paket'],
        'pelanggan' => ['created' => $laporan['pelanggan']['created'], 'updated' => $laporan['pelanggan']['updated'], 'failed' => $laporan['pelanggan']['failed']],
      ]);

      return ['laporan' => $laporan];
    } finally {
      $lock->release();
    }
  }

  /** Harga/waktu ubah paket yang cocok berbeda dari saat tarik, atau paket baru sudah dibuat orang lain. */
  private function pastikanPaketBelumBerubah(array $sidik, array $profilBaru): void
  {
    $pesan = 'Data paket diubah sejak data diambil. Ambil ulang.';
    $kini = Lamtim_paket::whereIn('id', array_keys($sidik))->get()->keyBy('id');
    foreach ($sidik as $idPaket => $lama) {
      if (!isset($kini[$idPaket]) || $this->sidikPaket($kini[$idPaket]) !== $lama) {
        throw new HttpException(409, $pesan);
      }
    }
    $cari = $this->mikrotik->pencariPaket();
    foreach ($profilBaru as $profile) {
      if ($cari($profile)) {
        throw new HttpException(409, $pesan);
      }
    }
  }

  private function tulis(int $id, array $in, array $respons, array $snap, $dipilihPaket, array $dipilihPool, array $dipilihList, array $dipilihNama): array
  {
    $umumDibuat = false;
    $dibuat = [];
    $diperbarui = 0;

    DB::transaction(function () use ($id, $in, $respons, $snap, $dipilihPaket, $dipilihPool, $dipilihList, &$umumDibuat, &$dibuat, &$diperbarui) {
      $idDefault = $in['kategori_default_id'] ?? $this->infoKategori()['default_id'];
      if (!Lamtim_kategori::where('isActive', 1)->exists()) {
        $idDefault = Lamtim_kategori::create(['nama' => 'UMUM', 'description' => 'Kategori default sistem', 'isActive' => 1])->id;
        $umumDibuat = true;
      }

      foreach ($dipilihPool as $nama) {
        Lamtim_ip_pool::updateOrCreate(['name' => $nama], [
          'ranges' => $snap['pool'][$nama]['ranges'] ?? '',
          'next_pool' => $snap['pool'][$nama]['next_pool'] ?? null,
        ]);
      }
      foreach ($dipilihList as $nama) {
        Lamtim_address_list::firstOrCreate(['name' => $nama], ['description' => "Sinkronisasi dari MikroTik ID: {$id}"]);
      }

      // Data teknis paket cocok mengikuti router (kode = ejaan profile; RouterOS peka huruf besar/kecil). Harga/kategori tidak disentuh
      foreach ($respons['paket']['berubah'] as $b) {
        $data = [];
        foreach ($b['perubahan'] as $kolom => [, $baru]) {
          $data[$kolom] = $baru;
        }
        Lamtim_paket::where('id', $b['id'])->update($data);
        $diperbarui++;
      }

      $paketBaru = collect($respons['paket']['baru'])->keyBy(fn($x) => mb_strtolower($x['profile']));
      foreach ($dipilihPaket as $kunci => $p) {
        $info = $paketBaru[$kunci];
        Lamtim_paket::create([
          'idKategori' => $p['id_kategori'] ?? $idDefault,
          'kode' => $info['profile'],
          'nama' => $info['profile'],
          'price' => $p['harga'],
          'description' => "Profil MikroTik: {$info['profile']}",
          'speed_limit' => $info['speed_limit'],
          'ip_pool' => $info['ip_pool'],
          'isActive' => 1,
        ]);
        $dibuat[] = $info['profile'];
      }
    });

    // Status new/existing & db_id dihitung ulang dari DB, bukan dari snapshot
    $ada = $this->detailRouter($id, $dipilihNama, false);
    $secrets = [];
    foreach ($dipilihNama as $nama) {
      $s = $snap['secrets'][$nama];
      $secrets[] = $s + [
        'name' => $nama,
        'status' => $ada->has($nama) ? 'existing' : 'new',
        'db_id' => $ada->get($nama)->id ?? null,
      ];
    }
    $hasil = $secrets
      ? $this->mikrotik->executeSyncCustomers($id, $secrets)
      : ['created' => 0, 'updated' => 0, 'failed' => 0, 'errors' => [], 'warnings' => []];

    $tanpaPaket = $dipilihNama
      ? Lamtim_user_mikrotik_details::where('idMikrotik', $id)->whereIn('namaMikrotikUser', $dipilihNama)->whereNull('idPaket')->count()
      : 0;

    return [
      'diambil_at' => $respons['diambil_at'],
      'kategori_umum_dibuat' => $umumDibuat,
      'pool' => count($dipilihPool),
      'address_list' => count($dipilihList),
      'paket' => ['dibuat' => $dibuat, 'diperbarui' => $diperbarui],
      'pelanggan' => [
        'created' => $hasil['created'],
        'updated' => $hasil['updated'],
        'failed' => $hasil['failed'],
        'errors' => $hasil['errors'],
        'warnings' => $hasil['warnings'],
      ],
      'tanpa_paket_setelah' => $tanpaPaket,
    ];
  }

  private function kunci(int $idUser, int $idMikrotik, string $token): string
  {
    return "sync:snap:{$idUser}:{$idMikrotik}:{$token}";
  }
}
