<?php

/**
 * Tempat untuk menuliskan logika bisnis, pengolahan data, dan koordinasi antara repository dan controller.
 * Memanggil repository dan olah datanya
 * Menyusun aturan bisnis (misalnya: validasi manual, perhitungan)
 * Bisa juga trigger event, queue, dsb.
 */

namespace App\Services;

use App\Models\Lamtim_mikrotik;
use App\Models\Lamtim_user_details;
use App\Models\Lamtim_user_mikrotik_details;
use App\Models\User;
use App\Repositories\MikrotikRepository;
use App\SendRespon\LamtimResponse;
use App\Services\MikrotikMulti;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Yajra\DataTables\Facades\DataTables;
use \RouterOS\Client;
use \RouterOS\Query;

class MikrotikService
{
  /** Nama profile PPPoE di router untuk pelanggan yang diisolir */
  public const ISOLIR_PROFILE = 'ISOLIR';

  protected $mikrotikRepo;

  public function __construct(MikrotikRepository $mikrotikRepo)
  {
    $this->mikrotikRepo = $mikrotikRepo;
  }

  /**
   * Profile PPPoE yang dipasang saat pelanggan diaktifkan kembali.
   * Profile tersimpan bisa saja "ISOLIR" (data lama hasil sinkron saat pelanggan terisolir),
   * jadi pakai kode paketnya sebagai cadangan. null = tidak bisa ditentukan.
   */
  public function profileAktif(?Lamtim_user_mikrotik_details $detail): ?string
  {
    if (!$detail) {
      return null;
    }
    $profile = $detail->profileMikrotikUser;
    if (!empty($profile) && $profile !== self::ISOLIR_PROFILE) {
      return $profile;
    }
    return optional($detail->paket)->kode ?: null;
  }

  /** Router benar-benar tidak terjangkau (koneksi/login gagal), bukan perintah yang ditolak. */
  private static function routerMati(\Throwable $e): bool
  {
    return $e instanceof \RouterOS\Exceptions\ConnectException
      || $e instanceof \RouterOS\Exceptions\BadCredentialsException
      || $e instanceof \RouterOS\Exceptions\StreamException
      || $e instanceof \RuntimeException; // MikrotikMulti: router tidak ditemukan / koneksi gagal
  }

  public function getAll()
  {
    return $this->mikrotikRepo->getAll();
  }

  public function store(array $data)
  {
    DB::beginTransaction();
    try {
      $this->mikrotikRepo->create($data);
      DB::commit();
      return LamtimResponse::accept('Data berhasil ditambahkan.');
    } catch (Exception $e) {
      DB::rollBack();

      Log::error('Gagal menambahkan Mikrotik: ' . $e->getMessage(), [
        'data' => \Illuminate\Support\Arr::except($data, ['password']),
        'trace' => $e->getTraceAsString()
      ]);
      return LamtimResponse::internalServerError('Gagal Tambahkan data.');
    }
  }

  public function update(array $data, string $id)
  {
    DB::beginTransaction();
    try {
      $this->mikrotikRepo->update($data, decrypt($id));
      DB::commit();
      return LamtimResponse::accept('Data berhasil diperbarui.');
    } catch (Exception $e) {
      DB::rollBack();
      Log::error("Gagal mengupdate Mikrotik ID {$id}: " . $e->getMessage(), [
        'data' => \Illuminate\Support\Arr::except($data, ['password']),
        'trace' => $e->getTraceAsString()
      ]);
      return LamtimResponse::internalServerError('Gagal Update data.');
    }
  }

  public function deleteByEncryptedId(string $encryptedId)
  {
    try {
      $id = decrypt($encryptedId);

      return DB::transaction(function () use ($id) {
        $deleted = $this->mikrotikRepo->deleteById($id);

        if (!$deleted) {
          throw new \Exception('Data tidak ditemukan.');
        }

        // Contoh: log aktivitas jika perlu
        // ActivityLog::create([...]);

        return LamtimResponse::accept('Data berhasil dihapus.');
      });
    } catch (DecryptException $e) {
      return LamtimResponse::badRequest('ID tidak valid.');
    } catch (Exception $e) {
      Log::error("Gagal Hapus Data ID {$id}: " . $e->getMessage(), [
        'trace' => $e->getTraceAsString()
      ]);
      return LamtimResponse::internalServerError('Gagal menghapus data.');
    }
  }
  public function getDatatablesJson($request)
  {
    $query = $this->mikrotikRepo->datatableQuery($request);
    return DataTables::of($query)
      ->editColumn('created_at', function ($row) {
        return Carbon::parse($row->created_at)->format('d-m-Y H:i:s');
      })
      ->editColumn('id', function ($row) {
        return encrypt($row->id); // langsung encrypt
      })
      ->make(true);
  }

  /**
   * Cek koneksi ke MikroTik server.
   */
  public function checkConnection(int $idMikrotik): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);
      $query = new Query('/system/identity/print');
      $response = $client->query($query)->read();

      $identity = $response[0]['name'] ?? 'Unknown';

      return [
        'connected' => true,
        'message'   => "Terhubung ke {$identity}",
        'identity'  => $identity,
      ];
    } catch (\Exception $e) {
      Log::error("Gagal koneksi Mikrotik ID {$idMikrotik}: " . $e->getMessage());
      return [
        'connected' => false,
        'message'   => 'Gagal terhubung ke MikroTik. Periksa IP, port, dan kredensial (detail di log server).',
        'identity'  => null,
      ];
    }
  }

  /**
   * Ambil semua PPPoE secrets dari MikroTik server.
   */
  public function getPppoeUsers(int $idMikrotik): array
  {
    try {
      $data = MikrotikMulti::commandApi($idMikrotik, '/ppp/secret/print', ['service' => 'pppoe']);
      return ['success' => true, 'data' => $data];
    } catch (\Exception $e) {
      Log::error("Gagal ambil PPPoE users dari Mikrotik ID {$idMikrotik}: " . $e->getMessage());
      return ['success' => false, 'data' => [], 'message' => 'Gagal terhubung ke MikroTik (detail di log server).'];
    }
  }

  /**
   * Disable PPPoE secret di MikroTik dan disconnect sesi aktif.
   */
  public function disablePppoeUser(int $idMikrotik, string $pppoeUsername): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);

      // Cari .id secret
      $findQuery = new Query('/ppp/secret/print');
      $findQuery->where('name', $pppoeUsername);
      $findQuery->where('service', 'pppoe');
      $secrets = $client->query($findQuery)->read();

      if (empty($secrets)) {
        return ['success' => false, 'tidak_ditemukan' => true, 'message' => "PPPoE user '{$pppoeUsername}' tidak ditemukan."];
      }

      $secretId = $secrets[0]['.id'];

      // Disable secret
      $setQuery = new Query('/ppp/secret/set');
      $setQuery->equal('.id', $secretId);
      $setQuery->equal('disabled', 'yes');
      $client->query($setQuery)->read();

      // Tandai dulu, sebelum sesi ditendang: laporan "down" yang menyusul tidak boleh jadi notifikasi offline
      $this->tandaiSecret($pppoeUsername, true, $idMikrotik);

      // Disconnect sesi aktif
      $sesiDitendang = $this->removeActivePppSession($client, $pppoeUsername);

      Log::info("PPPoE user '{$pppoeUsername}' berhasil di-disable pada Mikrotik ID {$idMikrotik}.");
      return [
        'success' => true,
        'session_kicked' => $sesiDitendang,
        'message' => "PPPoE user '{$pppoeUsername}' berhasil di-disable." . ($sesiDitendang ? '' : ' Sesi aktif gagal diputus, pelanggan harus reconnect.'),
      ];
    } catch (\Exception $e) {
      Log::error("Gagal disable PPPoE '{$pppoeUsername}': " . $e->getMessage());
      return ['success' => false, 'message' => 'Gagal disable: MikroTik tidak merespons (detail di log server).'];
    }
  }

  /**
   * Enable PPPoE secret di MikroTik.
   */
  public function enablePppoeUser(int $idMikrotik, string $pppoeUsername): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);

      // Cari .id secret
      $findQuery = new Query('/ppp/secret/print');
      $findQuery->where('name', $pppoeUsername);
      $findQuery->where('service', 'pppoe');
      $secrets = $client->query($findQuery)->read();

      if (empty($secrets)) {
        return ['success' => false, 'message' => "PPPoE user '{$pppoeUsername}' tidak ditemukan."];
      }

      $secretId = $secrets[0]['.id'];

      // Enable secret
      $setQuery = new Query('/ppp/secret/set');
      $setQuery->equal('.id', $secretId);
      $setQuery->equal('disabled', 'no');
      $client->query($setQuery)->read();
      $this->tandaiSecret($pppoeUsername, false, $idMikrotik);

      Log::info("PPPoE user '{$pppoeUsername}' berhasil di-enable pada Mikrotik ID {$idMikrotik}.");
      return ['success' => true, 'message' => "PPPoE user '{$pppoeUsername}' berhasil di-enable."];
    } catch (\Exception $e) {
      Log::error("Gagal enable PPPoE '{$pppoeUsername}': " . $e->getMessage());
      return ['success' => false, 'message' => 'Gagal enable: MikroTik tidak merespons (detail di log server).'];
    }
  }

  /**
   * Catat secret PPPoE nonaktif/aktif di billing, supaya notifikasi Telegram tidak melaporkan
   * pelanggan yang memang sengaja dimatikan.
   */
  public function tandaiSecret(string $pppoeUsername, bool $nonaktif, ?int $idMikrotik = null): void
  {
    Lamtim_user_mikrotik_details::where('namaMikrotikUser', $pppoeUsername)
      ->when($idMikrotik, fn($q) => $q->where(fn($w) => $w->where('idMikrotik', $idMikrotik)->orWhereNull('idMikrotik')))
      ->update(['ppp_secret_nonaktif' => $nonaktif ? 1 : 0]);
  }

  /**
   * Remove sesi PPP aktif (disconnect user).
   * @return bool false bila sesi aktif ada tapi gagal diputus (pelanggan harus reconnect sendiri)
   */
  private function removeActivePppSession(Client $client, string $pppoeUsername): bool
  {
    try {
      $findActive = new Query('/ppp/active/print');
      $findActive->where('name', $pppoeUsername);
      $actives = $client->query($findActive)->read();

      if (!empty($actives)) {
        $removeQuery = new Query('/ppp/active/remove');
        $removeQuery->equal('.id', $actives[0]['.id']);
        $client->query($removeQuery)->read();
      }
      return true;
    } catch (\Exception $e) {
      Log::warning("Gagal remove active session '{$pppoeUsername}': " . $e->getMessage());
      return false;
    }
  }

  /**
   * Ambil profile PPPoE user saat ini dari MikroTik.
   */
  public function getPppoeUserProfile(int $idMikrotik, string $pppoeUsername): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);

      $findQuery = new Query('/ppp/secret/print');
      $findQuery->where('name', $pppoeUsername);
      $secrets = $client->query($findQuery)->read();

      if (empty($secrets)) {
        return ['success' => false, 'message' => "PPPoE user '{$pppoeUsername}' tidak ditemukan."];
      }

      return [
        'success' => true,
        'profile' => $secrets[0]['profile'] ?? 'default',
        'data' => $secrets[0]
      ];
    } catch (\Exception $e) {
      Log::error("Gagal ambil profile PPPoE '{$pppoeUsername}': " . $e->getMessage());
      return ['success' => false, 'message' => 'Gagal ambil profile: MikroTik tidak merespons (detail di log server).'];
    }
  }

  /**
   * Ganti profile PPPoE user di MikroTik.
   */
  public function setPppoeProfile(int $idMikrotik, string $pppoeUsername, string $profileName): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);

      // Cari .id secret
      $findQuery = new Query('/ppp/secret/print');
      $findQuery->where('name', $pppoeUsername);
      $secrets = $client->query($findQuery)->read();

      if (empty($secrets)) {
        return ['success' => false, 'message' => "PPPoE user '{$pppoeUsername}' tidak ditemukan."];
      }

      $secretId = $secrets[0]['.id'];
      $oldProfile = $secrets[0]['profile'] ?? 'default';

      // Set profile baru
      $setQuery = new Query('/ppp/secret/set');
      $setQuery->equal('.id', $secretId);
      $setQuery->equal('profile', $profileName);
      $client->query($setQuery)->read();

      Log::info("PPPoE user '{$pppoeUsername}' profile diubah dari '{$oldProfile}' ke '{$profileName}' pada Mikrotik ID {$idMikrotik}.");
      return [
        'success' => true,
        'message' => "Profile berhasil diubah ke '{$profileName}'.",
        'old_profile' => $oldProfile
      ];
    } catch (\Exception $e) {
      Log::error("Gagal ubah profile PPPoE '{$pppoeUsername}': " . $e->getMessage());
      return ['success' => false, 'message' => 'Gagal ubah profile: MikroTik tidak merespons (detail di log server).'];
    }
  }

  /**
   * Isolir user - ganti profile ke profile isolir dan disconnect.
   */
  public function isolirPppoeUser(int $idMikrotik, string $pppoeUsername, string $isolirProfile = 'ISOLIR'): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);

      // Cari .id secret dan profile saat ini
      $findQuery = new Query('/ppp/secret/print');
      $findQuery->where('name', $pppoeUsername);
      $secrets = $client->query($findQuery)->read();

      if (empty($secrets)) {
        return ['success' => false, 'message' => "PPPoE user '{$pppoeUsername}' tidak ditemukan."];
      }

      $secretId = $secrets[0]['.id'];
      $originalProfile = $secrets[0]['profile'] ?? 'default';

      // Jangan isolir jika sudah di profile isolir
      if (strtoupper($originalProfile) === strtoupper($isolirProfile)) {
        // Sudah isolir di router = tujuan tercapai: sukses supaya pemanggil menyamakan DB
        return [
          'success' => true,
          'already' => true,
          'session_kicked' => true,
          'message' => "User '{$pppoeUsername}' sudah berada di profile isolir di router (tidak ada perubahan).",
          'original_profile' => $originalProfile,
        ];
      }

      // Set profile ke isolir
      $setQuery = new Query('/ppp/secret/set');
      $setQuery->equal('.id', $secretId);
      $setQuery->equal('profile', $isolirProfile);
      $client->query($setQuery)->read();

      // Disconnect sesi aktif agar profile baru berlaku
      $sesiDitendang = $this->removeActivePppSession($client, $pppoeUsername);

      Log::info("PPPoE user '{$pppoeUsername}' berhasil diisolir (profile: {$originalProfile} -> {$isolirProfile}) pada Mikrotik ID {$idMikrotik}.");
      return [
        'success' => true,
        'session_kicked' => $sesiDitendang,
        'message' => "User '{$pppoeUsername}' berhasil diisolir." . ($sesiDitendang ? '' : ' Sesi aktif gagal diputus, pelanggan harus reconnect agar isolir berlaku.'),
        'original_profile' => $originalProfile
      ];
    } catch (\Exception $e) {
      Log::error("Gagal isolir PPPoE '{$pppoeUsername}': " . $e->getMessage());
      // Hanya gagal koneksi/login yang berarti router mati; error perintah (trap) cukup gagal untuk user ini
      $mati = self::routerMati($e);
      return ['success' => false, 'unreachable' => $mati, 'message' => $mati ? 'Gagal isolir: MikroTik tidak merespons (detail di log server).' : 'Gagal isolir: perintah ditolak MikroTik (detail di log server).'];
    }
  }

  /**
   * Aktifkan user - kembalikan profile ke profile asli dan disconnect untuk refresh.
   */
  public function aktifkanPppoeUser(int $idMikrotik, string $pppoeUsername, string $originalProfile): array
  {
    try {
      $client = MikrotikMulti::connectionMikrotik($idMikrotik);

      // Cari .id secret
      $findQuery = new Query('/ppp/secret/print');
      $findQuery->where('name', $pppoeUsername);
      $secrets = $client->query($findQuery)->read();

      if (empty($secrets)) {
        return ['success' => false, 'message' => "PPPoE user '{$pppoeUsername}' tidak ditemukan."];
      }

      $secretId = $secrets[0]['.id'];

      // Sudah memakai profile aktif = tujuan tercapai (tanpa putus sesi)
      if (($secrets[0]['profile'] ?? null) === $originalProfile) {
        return [
          'success' => true,
          'already' => true,
          'session_kicked' => true,
          'message' => "User '{$pppoeUsername}' sudah memakai profile '{$originalProfile}' di router (tidak ada perubahan).",
        ];
      }

      // Set profile kembali ke profile asli
      $setQuery = new Query('/ppp/secret/set');
      $setQuery->equal('.id', $secretId);
      $setQuery->equal('profile', $originalProfile);
      $client->query($setQuery)->read();

      // Disconnect sesi aktif agar profile baru berlaku
      $sesiDitendang = $this->removeActivePppSession($client, $pppoeUsername);

      Log::info("PPPoE user '{$pppoeUsername}' berhasil diaktifkan (profile dikembalikan ke: {$originalProfile}) pada Mikrotik ID {$idMikrotik}.");
      return [
        'success' => true,
        'session_kicked' => $sesiDitendang,
        'message' => "User '{$pppoeUsername}' berhasil diaktifkan dengan profile '{$originalProfile}'." . ($sesiDitendang ? '' : ' Sesi aktif gagal diputus, pelanggan harus reconnect.'),
      ];
    } catch (\Exception $e) {
      Log::error("Gagal aktifkan PPPoE '{$pppoeUsername}': " . $e->getMessage());
      $mati = self::routerMati($e);
      return ['success' => false, 'unreachable' => $mati, 'message' => $mati ? 'Gagal aktifkan: MikroTik tidak merespons (detail di log server).' : 'Gagal aktifkan: perintah ditolak MikroTik (detail di log server).'];
    }
  }

  /**
   * Fetch PPPoE secrets dari Mikrotik dan bandingkan dengan database.
   */
  public function fetchSecretsForSync(int $idMikrotik): array
  {
    try {
      $secrets = MikrotikMulti::commandApi($idMikrotik, '/ppp/secret/print', ['service' => 'pppoe']);

      // Ambil active sessions untuk IP dinamis (secret tanpa remote-address)
      $activeMap = [];
      try {
        $actives = MikrotikMulti::commandApi($idMikrotik, '/ppp/active/print');
        foreach ($actives as $a) {
          $activeMap[$a['name'] ?? ''] = $a['address'] ?? '';
        }
      } catch (\Exception $e) {
        Log::warning("Gagal ambil active sessions Mikrotik ID {$idMikrotik}: " . $e->getMessage());
      }

      // Ambil semua user mikrotik detail yang terhubung ke server ini (match by nama secret saja)
      // (termasuk detail yang idMikrotik-nya masih kosong; yang sudah terikat ke router ini diutamakan)
      $existingUsers = Lamtim_user_mikrotik_details::with('user:id,name')
        ->where(fn($q) => $q->where('idMikrotik', $idMikrotik)->orWhereNull('idMikrotik'))
        ->orderByRaw('idMikrotik IS NULL')
        ->get()
        ->unique('namaMikrotikUser')
        ->keyBy('namaMikrotikUser');

      $result = [];
      foreach ($secrets as $secret) {
        $name = $secret['name'] ?? '';
        $apiId = $secret['.id'] ?? '';

        // Prioritas IP: remote-address (statis) -> sesi aktif (dinamis).
        // JANGAN pakai local-address: itu IP sisi router/gateway, bukan IP pelanggan
        // (dulu membuat banyak pelanggan offline tercatat ber-IP sama).
        $ip = $secret['remote-address'] ?? '';
        if (empty($ip) && isset($activeMap[$name])) {
          $ip = $activeMap[$name];
        }

        // Match by namaMikrotikUser saja (id API bisa tabrakan antar server)
        $existing = $existingUsers->get($name);

        $result[] = [
          'mikrotik_id'    => $apiId,
          'name'           => $name,
          'password'       => $secret['password'] ?? '',
          'service'        => $secret['service'] ?? 'pppoe',
          'profile'        => $secret['profile'] ?? 'default',
          'remote_address' => $ip,
          'disabled'       => ($secret['disabled'] ?? 'false') === 'true',
          'comment'        => $secret['comment'] ?? '',
          'status'         => $existing ? 'existing' : 'new',
          'db_id'          => $existing ? $existing->id : null,
          'db_user_id'     => $existing ? $existing->idUser : null,
          'db_user_name'   => $existing ? ($existing->user->name ?? '-') : null,
        ];
      }

      return ['success' => true, 'data' => $result];
    } catch (\Exception $e) {
      Log::error("Gagal fetch secrets untuk sync dari Mikrotik ID {$idMikrotik}: " . $e->getMessage());
      return ['success' => false, 'data' => [], 'message' => 'Gagal terhubung ke MikroTik (detail di log server).'];
    }
  }

  /**
   * Eksekusi sinkronisasi: update existing, create new.
   */
  public function executeSyncCustomers(int $idMikrotik, array $secrets): array
  {
    $created = 0;
    $updated = 0;
    $failed = 0;
    $errors = [];

    // Pre-load semua paket untuk mapping (menghindari N+1 query).
    // Profile di router dibuat dari kode paket, jadi cocokkan by kode dulu, baru by nama.
    $allPakets = \App\Models\Lamtim_paket::all();
    $paketByKode = $allPakets->keyBy('kode');
    $paketByNama = $allPakets->keyBy('nama');

    // Pre-load detail yang mungkin dicocokkan: by id kiriman klien & by nama secret.
    // Hanya baris milik router ini (atau idMikrotik kosong) yang dipakai; db_id dari klien tidak dipercaya mentah.
    $dbIds = collect($secrets)->pluck('db_id')->filter()->unique()->values()->all();
    $namaSecret = collect($secrets)->pluck('name')->filter()->unique()->values()->all();
    $milikRouter = fn($q) => $q->where('idMikrotik', $idMikrotik)->orWhereNull('idMikrotik');
    $detailById = Lamtim_user_mikrotik_details::whereIn('id', $dbIds)->where($milikRouter)->get()->keyBy('id');
    $detailByNama = Lamtim_user_mikrotik_details::whereIn('namaMikrotikUser', $namaSecret)->where($milikRouter)
      ->orderByRaw('idMikrotik IS NULL')->get()->unique('namaMikrotikUser')->keyBy('namaMikrotikUser');
    // Username yang sudah dipakai di mana pun (termasuk router lain): tidak boleh dibuatkan pelanggan baru
    $namaTerpakai = Lamtim_user_mikrotik_details::whereIn('namaMikrotikUser', $namaSecret)->pluck('namaMikrotikUser')->flip();

    foreach ($secrets as $secret) {
      try {
        $profileName = $secret['profile'] ?? 'default';
        // Awalan ISOLIR (mis. "ISOLIR-EXP") juga profile isolir, bukan paket pelanggan
        $isIsolirProfile = str_starts_with(strtoupper($profileName), strtoupper(self::ISOLIR_PROFILE));
        $paket = $isIsolirProfile ? null : ($paketByKode[$profileName] ?? $paketByNama[$profileName] ?? null);
        $idPaket = $paket->id ?? null;
        $idKategori = $paket->idKategori ?? null;

        // Cocokkan ke data lokal: db_id klien hanya dipakai bila barisnya milik router ini; selain itu by nama secret
        $byId = !empty($secret['db_id']) ? $detailById->get($secret['db_id']) : null;
        if ($byId && $byId->namaMikrotikUser !== $secret['name']) {
          $byId = null; // db_id tidak cocok dengan nama secret: abaikan
        }
        $mikrotikDetail = $byId ?? $detailByNama->get($secret['name']);

        if ($mikrotikDetail || $secret['status'] === 'existing') {
          // Update existing user mikrotik details
          if ($mikrotikDetail) {
            $data = [
              'idMikrotik'           => $idMikrotik, // isi bila sebelumnya kosong
              'idMikrotikUser'       => $secret['mikrotik_id'],
              'namaMikrotikUser'     => $secret['name'],
              'serviceMikrotikUser'  => $secret['service'] ?? 'pppoe',
              'password'             => $secret['password'] ?? $mikrotikDetail->password,
              // Pelanggan offline (IP kosong) → pertahankan IP terakhir yang diketahui
              'localAdress'          => !empty($secret['remote_address']) ? $secret['remote_address'] : $mikrotikDetail->localAdress,
            ];

            // statusIsolir mengikuti router: 1 bila profile router = ISOLIR, selain itu 0
            $data['statusIsolir'] = $isIsolirProfile ? 1 : 0;
            // Status berubah karena diubah langsung di router: catat tanggalnya seperti isolir/aktifkan biasa
            if ($data['statusIsolir'] !== (int) $mikrotikDetail->statusIsolir) {
              $data[$isIsolirProfile ? 'tglDiIsolir' : 'tglDiBuka'] = now();
            }

            // Saat terisolir, profile router "ISOLIR" bukan paket pelanggan: profile & paket asli
            // dipertahankan supaya "Aktifkan" mengembalikan profile yang benar.
            $sedangIsolir = $isIsolirProfile;
            if (!$sedangIsolir) {
              $data['profileMikrotikUser'] = $profileName;
              if ($paket) {
                $data['idPaket'] = $idPaket;
                $data['idKategori'] = $idKategori;
              } elseif ($mikrotikDetail->idPaket) {
                // Jangan kosongkan paket: tanpa paket, pelanggan dilewati saat generate tagihan
                $errors[] = "{$secret['name']}: profile \"{$profileName}\" tidak cocok dengan kode/nama paket mana pun, paket lama dipertahankan.";
              }
            }

            $mikrotikDetail->update($data);
            $updated++;
          } else {
            $failed++;
            $errors[] = "{$secret['name']}: Data mikrotik detail tidak ditemukan atau bukan milik server ini.";
          }
        } elseif ($secret['status'] === 'new') {
          // Jangan buat pelanggan dobel bila username sudah terdaftar (mis. di server lain)
          if (isset($namaTerpakai[$secret['name']])) {
            $failed++;
            $errors[] = "{$secret['name']}: username sudah terdaftar pada pelanggan lain, tidak dibuat ulang.";
            continue;
          }
          // Buat user baru dalam transaksi
          DB::transaction(function () use ($secret, $idMikrotik, $profileName, $isIsolirProfile, $idPaket, $idKategori, &$created) {
            // 1. Create User
            // Password login acak: password PPPoE diketahui pelanggan & tertulis di router,
            // jadi tidak boleh dipakai sebagai password login (portal pelanggan nanti diatur terpisah)
            $user = User::create([
              'name'     => $secret['name'],
              'email'    => $secret['name'] . '@sync.local',
              'password' => Hash::make(\Illuminate\Support\Str::random(40)),
              'idRole'   => 5,
              'isActive' => 1,
              'wa'       => '-',
            ]);

            // 2. Create user details
            Lamtim_user_details::create([
              'idUser'       => $user->id,
              'tglDafatar'   => now()->format('Y-m-d'),
              'statusPpn'    => 0,
              'statusTagihan'=> 1,
              'jenisBayar'   => 1,
            ]);

            // 3. Create user mikrotik details
            Lamtim_user_mikrotik_details::create([
              'idUser'              => $user->id,
              'idMikrotik'          => $idMikrotik,
              'idMikrotikUser'      => $secret['mikrotik_id'],
              'namaMikrotikUser'    => $secret['name'],
              'serviceMikrotikUser' => $secret['service'] ?? 'pppoe',
              'profileMikrotikUser' => $profileName,
              'idPaket'             => $idPaket,
              'idKategori'          => $idKategori,
              'password'            => $secret['password'] ?? '',
              'localAdress'         => $secret['remote_address'] ?? null,
              // Secret yang di router sedang ber-profile ISOLIR langsung tercatat terisolir
              'statusIsolir'        => $isIsolirProfile ? 1 : 0,
            ]);

            $created++;
          });
          $namaTerpakai->put($secret['name'], 0); // cegah dobel dalam satu batch
        }
      } catch (\Exception $e) {
        $failed++;
        $errors[] = "{$secret['name']}: gagal diproses (lihat log server).";
        Log::error("Sync error for secret '{$secret['name']}': " . $e->getMessage());
      }
    }

    return [
      'success' => true,
      'created' => $created,
      'updated' => $updated,
      'failed'  => $failed,
      'errors'  => $errors,
    ];
  }
}
