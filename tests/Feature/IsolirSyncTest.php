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
  private int $mt;
  private int $mtLain;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertSame('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    $this->withoutMiddleware(VerifyCsrfToken::class);
    self::$hasil = [];
    self::$dipanggil = [];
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
