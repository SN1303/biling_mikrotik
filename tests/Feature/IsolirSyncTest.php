<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\MikrotikRepository;
use App\Services\MikrotikService;
use App\Services\PppoeService;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * MikroTik tiruan (tanpa jaringan): isolir/aktifkan (hasil "sudah isolir", sesi gagal ditendang, router mati saat bulk),
 * sinkron pelanggan (statusIsolir ikut router, cocokkan idMikrotik kosong, tanpa dobel, db_id asing diabaikan),
 * dan password PPPoE acak.
 */
class IsolirSyncTest extends TestCase
{
  use RefreshDatabase;

  public static array $hasil = [];
  public static array $dipanggil = [];
  /** Perintah yang diterima router tiruan: [endpoint, atribut] */
  public static array $perintah = [];
  private int $mt;
  private int $mtLain;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertSame('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    $this->withoutMiddleware(VerifyCsrfToken::class);
    self::$hasil = [];
    self::$dipanggil = [];
    self::$perintah = [];
    \App\Services\MikrotikMulti::resetConnection();
    app()->instance(MikrotikService::class, new class(app(MikrotikRepository::class)) extends MikrotikService {
      public function isolirPppoeUser(int $idMikrotik, string $pppoeUsername, string $isolirProfile = 'ISOLIR'): array
      {
        IsolirSyncTest::$dipanggil[] = $pppoeUsername;
        return IsolirSyncTest::$hasil[$pppoeUsername] ?? ['success' => true, 'session_kicked' => true, 'message' => 'ok'];
      }
      public function aktifkanPppoeUser(int $idMikrotik, string $pppoeUsername, string $originalProfile): array
      {
        IsolirSyncTest::$dipanggil[] = $pppoeUsername;
        return IsolirSyncTest::$hasil[$pppoeUsername] ?? ['success' => true, 'session_kicked' => true, 'message' => 'ok'];
      }
    });
    $this->mt = PppEventTest::buatMikrotik('MT1');
    $this->mtLain = PppEventTest::buatMikrotik('MT2');
    $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test', 'wa' => '1', 'password' => 'x', 'idRole' => 1, 'isActive' => 1]));
  }

  protected function tearDown(): void
  {
    // Client RouterOS tiruan disimpan statis: jangan bocor ke test kelas lain
    \App\Services\MikrotikMulti::resetConnection();
    parent::tearDown();
  }

  private function idUser(int $idDetail): int
  {
    return (int) DB::table('lamtim_user_mikrotik_details')->where('id', $idDetail)->value('idUser');
  }

  private function baris(int $idDetail): object
  {
    return DB::table('lamtim_user_mikrotik_details')->find($idDetail);
  }

  // ===== isolir / aktifkan =====

  public function test_sudah_isolir_di_router_dihitung_sukses_dan_db_disamakan(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt);
    self::$hasil['andi@x'] = ['success' => true, 'already' => true, 'session_kicked' => true, 'message' => 'sudah isolir'];

    $this->postJson('/mikrotik/kelola-isolir/isolir', ['user_id' => $this->idUser($d)])->assertOk()->assertJson(['error' => false]);
    $this->assertSame(1, (int) $this->baris($d)->statusIsolir);
  }

  public function test_sesi_gagal_ditendang_tetap_isolir_dengan_pesan_reconnect(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt);
    self::$hasil['andi@x'] = ['success' => true, 'session_kicked' => false, 'message' => 'ok'];

    $res = $this->postJson('/mikrotik/kelola-isolir/isolir', ['user_id' => $this->idUser($d)])->assertOk();
    $this->assertStringContainsString('reconnect', $res->json('message'));
    $this->assertSame(1, (int) $this->baris($d)->statusIsolir);
  }

  public function test_isolir_gagal_di_router_tidak_mengubah_db(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt);
    self::$hasil['andi@x'] = ['success' => false, 'message' => 'Gagal isolir: router mati'];

    $this->postJson('/mikrotik/kelola-isolir/isolir', ['user_id' => $this->idUser($d)])->assertStatus(422);
    $this->assertSame(0, (int) $this->baris($d)->statusIsolir);
  }

  public function test_bulk_router_mati_melewati_sisa_user_router_itu(): void
  {
    $a = PppEventTest::buatPelanggan('A', 'a@x', $this->mt);
    $b = PppEventTest::buatPelanggan('B', 'b@x', $this->mt);
    $c = PppEventTest::buatPelanggan('C', 'c@x', $this->mtLain);
    self::$hasil['a@x'] = ['success' => false, 'unreachable' => true, 'message' => 'Gagal isolir: MikroTik tidak merespons'];

    $res = $this->postJson('/mikrotik/kelola-isolir/bulk-isolir', ['user_ids' => [$this->idUser($a), $this->idUser($b), $this->idUser($c)]])->assertOk();

    $this->assertSame(1, $res->json('success'));
    $this->assertSame(2, $res->json('failed'));
    $this->assertSame(['a@x', 'c@x'], self::$dipanggil, 'User B (router sama yang mati) tidak boleh menghubungi router');
    $this->assertStringContainsString('B: dilewati', $res->json('errors')[1]);
    $this->assertSame(0, (int) $this->baris($b)->statusIsolir);
    $this->assertSame(1, (int) $this->baris($c)->statusIsolir);
  }

  public function test_bulk_dibatasi_500_user(): void
  {
    $this->postJson('/mikrotik/kelola-isolir/bulk-isolir', ['user_ids' => range(1, 501)])
      ->assertStatus(422)->assertJsonValidationErrors('user_ids');
  }

  // ===== sinkron =====

  private function secret(string $nama, string $profile, array $lebih = []): array
  {
    return $lebih + ['mikrotik_id' => '*1', 'name' => $nama, 'password' => 'pw', 'service' => 'pppoe', 'profile' => $profile,
      'remote_address' => '10.1.1.1', 'status' => 'existing', 'db_id' => null];
  }

  public function test_sync_status_isolir_mengikuti_router_dan_paket_dipertahankan(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, null, ['profileMikrotikUser' => 'P10']);
    $paket = $this->baris($d)->idPaket;

    app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('andi@x', 'ISOLIR', ['db_id' => $d])]);
    $baris = $this->baris($d);
    $this->assertSame(1, (int) $baris->statusIsolir);
    $this->assertSame('P10', $baris->profileMikrotikUser);
    $this->assertSame($paket, $baris->idPaket);

    app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('andi@x', 'P10', ['db_id' => $d])]);
    $this->assertSame(0, (int) $this->baris($d)->statusIsolir);
  }

  public function test_sync_cocokkan_idmikrotik_kosong_dan_isi_tanpa_dobel(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', null);
    $jumlahUser = User::count();

    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('andi@x', 'default', ['status' => 'new'])]);

    $this->assertSame(1, $hasil['updated']);
    $this->assertSame(0, $hasil['created']);
    $this->assertSame($jumlahUser, User::count());
    $this->assertSame($this->mt, (int) $this->baris($d)->idMikrotik);
  }

  public function test_sync_tidak_membuat_pelanggan_bila_username_sudah_ada_di_router_lain(): void
  {
    PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mtLain);
    $jumlahUser = User::count();

    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('andi@x', 'default', ['status' => 'new'])]);

    $this->assertSame(0, $hasil['created']);
    $this->assertSame(1, $hasil['failed']);
    $this->assertSame($jumlahUser, User::count());
  }

  public function test_sync_mengabaikan_db_id_milik_router_lain(): void
  {
    $asing = PppEventTest::buatPelanggan('Budi', 'budi@x', $this->mtLain, null, ['profileMikrotikUser' => 'ASLI']);

    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('budi@x', 'LAIN', ['db_id' => $asing])]);

    $this->assertSame(0, $hasil['updated']);
    $this->assertSame('ASLI', $this->baris($asing)->profileMikrotikUser);
    $this->assertSame($this->mtLain, (int) $this->baris($asing)->idMikrotik);
  }

  public function test_sync_endpoint_memvalidasi_field_secret(): void
  {
    $this->postJson('/mikrotik/sync-customers/execute', ['idMikrotik' => $this->mt, 'secrets' => [['name' => 'x', 'status' => 'new']]])
      ->assertStatus(422)->assertJsonValidationErrors('secrets.0.mikrotik_id');
  }

  public function test_profile_isolir_dikenali_dengan_awalan_dan_huruf_kecil(): void
  {
    $this->assertTrue(MikrotikService::isIsolirProfile('ISOLIR'));
    $this->assertTrue(MikrotikService::isIsolirProfile('isolir-exp'));
    $this->assertFalse(MikrotikService::isIsolirProfile('P10'));
    $this->assertFalse(MikrotikService::isIsolirProfile('Isolirasi 5M'));
    $this->assertFalse(MikrotikService::isIsolirProfile(null));
  }

  public function test_sync_pelanggan_baru_tanpa_paket_diberi_peringatan(): void
  {
    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('baru@x', 'TIDAK-ADA', ['status' => 'new'])]);

    $this->assertSame(1, $hasil['created']);
    $detail = DB::table('lamtim_user_mikrotik_details')->where('namaMikrotikUser', 'baru@x')->first();
    $this->assertNull($detail->idPaket);
    $this->assertSame([], $hasil['errors']);
    $this->assertStringContainsString('tanpa paket', implode(' ', $hasil['warnings']));
  }

  public function test_sync_cocokkan_paket_lewat_kode_tanpa_beda_huruf(): void
  {
    $kat = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kat, 'kode' => 'P20', 'nama' => '20 Mbps', 'price' => '150000']);

    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('baru@x', 'p20', ['status' => 'new'])]);

    $this->assertSame([], $hasil['errors']);
    $this->assertSame([], $hasil['warnings']);
    $this->assertSame($paket, (int) DB::table('lamtim_user_mikrotik_details')->where('namaMikrotikUser', 'baru@x')->value('idPaket'));
  }

  public function test_sync_secret_disabled_dicatat_dan_pelanggan_baru_tidak_ditagih(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt);

    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [
      $this->secret('andi@x', 'default', ['db_id' => $d, 'disabled' => true]),
      $this->secret('baru@x', 'default', ['status' => 'new', 'disabled' => 'true']),
    ]);

    $this->assertSame(1, (int) $this->baris($d)->ppp_secret_nonaktif);
    $this->assertStringContainsString('andi@x: secret nonaktif', implode(' ', $hasil['warnings']));
    $baru = DB::table('lamtim_user_mikrotik_details')->where('namaMikrotikUser', 'baru@x')->first();
    $this->assertSame(1, (int) $baru->ppp_secret_nonaktif);
    $this->assertSame(0, (int) DB::table('lamtim_user_details')->where('idUser', $baru->idUser)->value('statusTagihan'));
  }

  public function test_sync_paket_hanya_ikut_router_bila_profile_diganti(): void
  {
    $kat = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $p7 = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kat, 'kode' => 'PAKET-7M', 'nama' => 'PAKET-7M', 'price' => '150000']);
    $p15 = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kat, 'kode' => 'PAKET-15M', 'nama' => 'PAKET-15M', 'price' => '150000']);
    // Pelanggan gratis ber-profile paket-7M: paket billing diatur admin, beda dari profile
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, null, ['profileMikrotikUser' => 'paket-7M']);
    $paketAdmin = $this->baris($d)->idPaket;

    $hasil = app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('andi@x', 'paket-7M', ['db_id' => $d])]);
    $this->assertSame($paketAdmin, $this->baris($d)->idPaket, 'Profile tidak berubah: paket admin dipertahankan');
    $this->assertStringContainsString('Ganti Paket', implode(' ', $hasil['warnings']));

    app(MikrotikService::class)->executeSyncCustomers($this->mt, [$this->secret('andi@x', 'paket-15M', ['db_id' => $d])]);
    $this->assertSame($p15, (int) $this->baris($d)->idPaket, 'Profile diganti di router: paket ikut');
    $this->assertNotSame($p7, $p15);
  }

  /** Pasang Client RouterOS tiruan untuk router $idMikrotik: jawaban per endpoint, tanpa jaringan. */
  private function routerTiruan(int $idMikrotik, array $jawaban): void
  {
    $client = new class($jawaban) extends \RouterOS\Client {
      private string $endpoint = '';
      private $socket;
      public function __construct(private array $jawaban) { $this->socket = fopen('php://memory', 'r'); }
      public function getSocket() { return $this->socket; }
      public function query($endpoint, ?array $where = null, ?string $operations = null, ?string $tag = null): \RouterOS\Interfaces\ClientInterface
      {
        $this->endpoint = $endpoint instanceof \RouterOS\Query ? (string) $endpoint->getEndpoint() : (string) $endpoint;
        IsolirSyncTest::$perintah[] = [$this->endpoint, $endpoint instanceof \RouterOS\Query ? $endpoint->getAttributes() : []];
        return $this;
      }
      public function read(bool $parse = true, array $options = []) { return $this->jawaban[$this->endpoint] ?? []; }
    };
    $prop = new \ReflectionProperty(\App\Services\MikrotikMulti::class, 'clients');
    $prop->setValue(null, [$idMikrotik => $client]);
  }

  public function test_fetch_ambil_service_any_tandai_masalah_paket_dan_orphan(): void
  {
    $kat = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    DB::table('lamtim_pakets')->insert([
      ['idKategori' => $kat, 'kode' => 'P20', 'nama' => '20 Mbps', 'price' => '150000'],
      ['idKategori' => $kat, 'kode' => 'P0', 'nama' => 'Baru', 'price' => '0'],
    ]);
    $hilang = PppEventTest::buatPelanggan('Hilang', 'hilang@x', $this->mt);
    $berhenti = PppEventTest::buatPelanggan('Berhenti', 'berhenti@x', $this->mt);
    PppEventTest::buatPelanggan('Lain', 'lain@x', $this->mtLain);
    DB::table('lamtim_user_details')->insert([
      ['idUser' => $this->idUser($hilang), 'statusTagihan' => 1],
      ['idUser' => $this->idUser($berhenti), 'statusTagihan' => 0],
    ]);
    $this->routerTiruan($this->mt, ['/ppp/secret/print' => [
      ['.id' => '*1', 'name' => 'a@x', 'service' => 'any', 'profile' => 'p20'],
      ['.id' => '*2', 'name' => 'b@x', 'service' => 'pppoe', 'profile' => 'P0'],
      ['.id' => '*3', 'name' => 'c@x', 'service' => 'pppoe', 'profile' => 'ENTAH'],
      ['.id' => '*4', 'name' => 'd@x', 'service' => 'pppoe', 'profile' => 'ISOLIR'],
      ['.id' => '*5', 'name' => 'vpn', 'service' => 'ovpn', 'profile' => 'default'],
    ]]);

    $hasil = app(MikrotikService::class)->fetchSecretsForSync($this->mt);

    $this->assertTrue($hasil['success']);
    $masalah = array_column($hasil['data'], 'masalah_paket', 'name');
    $this->assertSame(['a@x' => null, 'b@x' => 'harga_0', 'c@x' => 'tanpa_paket', 'd@x' => null], $masalah);
    $this->assertSame(['hilang@x'], array_column($hasil['orphans'], 'name'), 'Pelanggan router lain / tagihan nonaktif bukan orphan');
  }

  public function test_sync_paket_cocokkan_kode_tanpa_dobel_dan_lewati_isolir(): void
  {
    $kat = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    DB::table('lamtim_pakets')->insert(['idKategori' => $kat, 'kode' => 'P20', 'nama' => '20 Mbps', 'price' => '150000']);
    $this->routerTiruan($this->mt, ['/ppp/profile/print' => [
      ['name' => 'p20', 'rate-limit' => '20M/20M'],
      ['name' => 'isolir-exp'],
      ['name' => 'Isolirasi 5M'],
    ]]);

    $this->postJson('/settings/sync/paket', ['id_mikrotik' => $this->mt, 'id_kategori' => $kat])->assertOk()->assertJson(['status' => true]);

    $this->assertSame(['20 Mbps', 'Isolirasi 5M'], DB::table('lamtim_pakets')->orderBy('id')->pluck('nama')->all());
    $p20 = DB::table('lamtim_pakets')->where('nama', '20 Mbps')->first();
    $this->assertSame('p20', $p20->kode, 'Kode disamakan dengan ejaan profile router');
    $this->assertSame('20M/20M', $p20->speed_limit);
    $this->assertSame(150000, (int) $p20->price);
    $this->assertSame('Isolirasi 5M', DB::table('lamtim_pakets')->where('nama', 'Isolirasi 5M')->value('kode'));
  }

  public function test_isolir_memakai_ejaan_profile_di_router(): void
  {
    $this->routerTiruan($this->mt, [
      '/ppp/secret/print' => [['.id' => '*9', 'name' => 'andi@x', 'profile' => 'paket-7M']],
      '/ppp/profile/print' => [['name' => 'paket-7M'], ['name' => 'isolir']],
    ]);
    $service = new MikrotikService(app(MikrotikRepository::class));

    $hasil = $service->isolirPppoeUser($this->mt, 'andi@x', MikrotikService::ISOLIR_PROFILE);

    $this->assertTrue($hasil['success']);
    $set = collect(self::$perintah)->firstWhere(0, '/ppp/secret/set');
    $this->assertContains('=profile=isolir', $set[1], 'Router hanya punya "isolir" huruf kecil');
  }

  public function test_ganti_profile_ditolak_bila_profile_tidak_ada_di_router(): void
  {
    $this->routerTiruan($this->mt, [
      '/ppp/secret/print' => [['.id' => '*9', 'name' => 'andi@x', 'profile' => 'paket-7M']],
      '/ppp/profile/print' => [['name' => 'paket-7M'], ['name' => 'paket-15M']],
    ]);
    $service = new MikrotikService(app(MikrotikRepository::class));

    $this->assertFalse($service->setPppoeProfile($this->mt, 'andi@x', 'PAKET-5M')['success']);
    $this->assertTrue($service->setPppoeProfile($this->mt, 'andi@x', 'PAKET-15M')['success']);
    $set = collect(self::$perintah)->firstWhere(0, '/ppp/secret/set');
    $this->assertContains('=profile=paket-15M', $set[1]);
  }

  // ===== password PPPoE =====

  public function test_password_pppoe_acak_dan_bukan_username(): void
  {
    $a = PppoeService::generateCredentials('Budi Santoso');
    $b = PppoeService::generateCredentials('Budi Santoso');
    $this->assertNotSame($a['username'], $a['password']);
    $this->assertMatchesRegularExpression('/^[abcdefghjkmnpqrstuvwxyz23456789]{8,10}$/', $a['password']);
    $this->assertNotSame($a['password'], $b['password']);
  }
}
