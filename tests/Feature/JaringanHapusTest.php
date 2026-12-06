<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\MikrotikRepository;
use App\Services\MikrotikService;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Hapus perangkat jaringan: teknisi ditolak, perangkat yang masih dipakai ditolak (400),
 * dan hapus pelanggan dari peta mematikan secret PPPoE dulu.
 */
class JaringanHapusTest extends TestCase
{
  use RefreshDatabase;

  public static array $disable = [];
  public static array $hasilDisable = ['success' => true, 'message' => 'ok'];

  private int $olt;
  private int $odc;
  private int $odp;
  private int $mt;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertSame('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    $this->withoutMiddleware(VerifyCsrfToken::class);
    self::$disable = [];
    self::$hasilDisable = ['success' => true, 'message' => 'ok'];
    app()->instance(MikrotikService::class, new class(app(MikrotikRepository::class)) extends MikrotikService {
      public function disablePppoeUser(int $idMikrotik, string $pppoeUsername): array
      {
        JaringanHapusTest::$disable[] = $pppoeUsername;
        return JaringanHapusTest::$hasilDisable;
      }
    });
    $this->olt = DB::table('lamtim_olts')->insertGetId(['kode' => 'OLT1', 'nama' => 'OLT', 'latitude' => -5.1, 'longitude' => 105.6]);
    $this->odc = DB::table('lamtim_odcs')->insertGetId(['idOlt' => $this->olt, 'kode' => 'ODC1', 'nama' => 'ODC']);
    $this->odp = DB::table('lamtim_odps')->insertGetId(['idOlt' => $this->olt, 'idOdc' => $this->odc, 'kode' => 'ODP1', 'nama' => 'ODP', 'portSisa' => 3]);
    $this->mt = PppEventTest::buatMikrotik('MT1');
  }

  private function masuk(int $role): void
  {
    $this->actingAs(User::create(['name' => "Staf $role", 'email' => "s$role@test", 'wa' => '1', 'password' => 'x', 'idRole' => $role, 'isActive' => 1]));
  }

  public static function teknisi(): array
  {
    return ['teknisi' => [4], 'teknisi-kolektor' => [7]];
  }

  #[DataProvider('teknisi')]
  public function test_teknisi_tidak_boleh_hapus_odc_odp_area(int $role): void
  {
    $area = DB::table('lamtim_areas')->insertGetId(['name' => 'A', 'address' => '-', 'code_area' => 'A1']);
    $this->masuk($role);

    $this->deleteJson('/odc/' . encrypt($this->odc))->assertForbidden();
    $this->deleteJson('/odp/' . encrypt($this->odp))->assertForbidden();
    $this->deleteJson('/area/' . encrypt($area))->assertForbidden();
    $this->deleteJson('/area/' . encrypt($area) . '/delete')->assertForbidden();
    $this->deleteJson("/google-map/odc/{$this->odc}")->assertForbidden();
    $this->deleteJson("/google-map/odp/{$this->odp}")->assertForbidden();
    $this->deleteJson('/google-map/area/' . encrypt($area))->assertForbidden();

    $this->assertDatabaseHas('lamtim_odcs', ['id' => $this->odc]);
    $this->assertDatabaseHas('lamtim_odps', ['id' => $this->odp]);
    $this->assertDatabaseHas('lamtim_areas', ['id' => $area]);
  }

  #[DataProvider('teknisi')]
  public function test_teknisi_masih_boleh_ubah_odc_odp(int $role): void
  {
    $this->masuk($role);
    $this->putJson("/google-map/odc/{$this->odc}", ['nama' => 'ODC Baru'])->assertOk();
    $this->putJson("/google-map/odp/{$this->odp}", ['nama' => 'ODP Baru'])->assertOk();
  }

  public function test_hapus_odc_ditolak_bila_masih_ada_odp(): void
  {
    $this->masuk(1);
    $res = $this->deleteJson('/odc/' . encrypt($this->odc))->assertStatus(400);
    $this->assertStringContainsString('1 ODP', $res->json('message'));
    $this->assertDatabaseHas('lamtim_odcs', ['id' => $this->odc]);
  }

  public function test_hapus_odp_ditolak_bila_masih_ada_pelanggan(): void
  {
    PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, $this->odp);
    $this->masuk(1);
    $res = $this->deleteJson('/odp/' . encrypt($this->odp))->assertStatus(400);
    $this->assertStringContainsString('1 pelanggan', $res->json('message'));
    $this->assertDatabaseHas('lamtim_odps', ['id' => $this->odp]);
  }

  public function test_hapus_olt_ditolak_bila_masih_ada_odc(): void
  {
    $this->masuk(1);
    $this->deleteJson('/olt/' . encrypt($this->olt))->assertStatus(400);
    $this->assertDatabaseHas('lamtim_olts', ['id' => $this->olt]);
  }

  public function test_hapus_mikrotik_ditolak_bila_masih_ada_pelanggan(): void
  {
    PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt);
    $this->masuk(1);
    $this->deleteJson('/mikrotik/' . encrypt($this->mt))->assertStatus(400);
    $this->assertDatabaseHas('lamtim_mikrotiks', ['id' => $this->mt]);
  }

  public function test_admin_hapus_odp_kosong_berhasil(): void
  {
    $this->masuk(2);
    $this->deleteJson('/odp/' . encrypt($this->odp))->assertOk();
    $this->assertDatabaseMissing('lamtim_odps', ['id' => $this->odp]);
  }

  public function test_odp_update_parent_diri_sendiri_dan_loop_ditolak(): void
  {
    $anak = DB::table('lamtim_odps')->insertGetId(['idOlt' => $this->olt, 'idOdp' => $this->odp, 'kode' => 'ODP2', 'nama' => 'Anak']);
    $this->masuk(1);
    $this->putJson("/google-map/odp/{$this->odp}", ['idOdp' => $this->odp])->assertStatus(422);
    $this->putJson("/google-map/odp/{$this->odp}", ['idOdp' => $anak])->assertStatus(422);
    $this->putJson("/google-map/odp/{$this->odp}", ['idOdp' => 99999])->assertStatus(422)->assertJsonValidationErrors('idOdp');
    $this->putJson("/google-map/odp/{$this->odp}", ['idOdc' => $this->odc, 'idOdp' => $anak])->assertStatus(422);
  }

  // ===== hapus pelanggan dari peta =====

  public function test_hapus_pelanggan_peta_mematikan_secret_dulu_lalu_hapus_akun(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, $this->odp);
    $idUser = DB::table('lamtim_user_mikrotik_details')->where('id', $d)->value('idUser');
    $this->masuk(1);

    $this->deleteJson("/google-map/client/{$d}")->assertOk()->assertJson(['success' => true]);

    $this->assertSame(['andi@x'], self::$disable);
    $this->assertDatabaseMissing('lamtim_user_mikrotik_details', ['id' => $d]);
    $this->assertDatabaseMissing('users', ['id' => $idUser]);
  }

  public function test_hapus_pelanggan_peta_dibatalkan_bila_router_tidak_terjangkau(): void
  {
    self::$hasilDisable = ['success' => false, 'unreachable' => true, 'message' => 'Gagal disable'];
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, $this->odp);
    $this->masuk(1);

    $this->deleteJson("/google-map/client/{$d}")->assertStatus(502)->assertJson(['success' => false]);
    $this->assertDatabaseHas('lamtim_user_mikrotik_details', ['id' => $d]);
  }

  public function test_form_peta_tidak_mengubah_status_isolir(): void
  {
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, null, ['statusIsolir' => 0]);
    $this->masuk(1);

    $this->putJson("/google-map/client/{$d}", ['status' => 'isolir', 'latitude' => -5.5])->assertOk();
    $this->assertSame(0, (int) DB::table('lamtim_user_mikrotik_details')->find($d)->statusIsolir);
    $this->assertNotSame('isolir', DB::table('lamtim_user_mikrotik_details')->find($d)->status);

    DB::table('lamtim_user_mikrotik_details')->where('id', $d)->update(['statusIsolir' => 1]);
    $this->putJson("/google-map/client/{$d}", ['status' => 'online'])->assertOk();
    $this->assertSame(1, (int) DB::table('lamtim_user_mikrotik_details')->find($d)->statusIsolir);

    $this->postJson('/google-map/client', ['nama' => 'Baru', 'latitude' => -5.5, 'longitude' => 105.5, 'status' => 'isolir'])->assertOk();
    $this->assertSame(0, (int) DB::table('lamtim_user_mikrotik_details')->orderByDesc('id')->first()->statusIsolir);
  }
}
