<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Teknisi melengkapi data lapangan (WA, alamat, lokasi, ODP) tanpa bisa mengubah paket/tagihan. */
class LengkapiPelangganTest extends TestCase
{
  use RefreshDatabase;

  private int $pelanggan;
  private int $odpBaru;
  private int $olt;

  protected function setUp(): void
  {
    parent::setUp();
    $this->withoutMiddleware(VerifyCsrfToken::class);

    $this->olt = DB::table('lamtim_olts')->insertGetId(['kode' => 'OLT1', 'nama' => 'OLT', 'latitude' => -5.1, 'longitude' => 105.6]);
    $odcBaru = DB::table('lamtim_odcs')->insertGetId(['idOlt' => $this->olt, 'kode' => 'ODC2', 'nama' => 'ODC Dua']);
    $odpLama = DB::table('lamtim_odps')->insertGetId(['idOlt' => $this->olt, 'kode' => 'ODP1', 'nama' => 'ODP Satu']);
    $this->odpBaru = DB::table('lamtim_odps')->insertGetId(['idOlt' => $this->olt, 'idOdc' => $odcBaru, 'kode' => 'ODP2', 'nama' => 'ODP Dua']);
    $kat = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'R', 'description' => '-']);
    $paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kat, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '100000']);

    $this->pelanggan = User::create(['name' => 'Budi', 'email' => 'budi@test', 'wa' => '0811', 'password' => 'x', 'idRole' => 5, 'isActive' => 1])->id;
    DB::table('lamtim_user_details')->insert(['idUser' => $this->pelanggan, 'alamat' => 'Alamat lama', 'statusPpn' => 0]);
    DB::table('lamtim_user_mikrotik_details')->insert([
      'idUser' => $this->pelanggan, 'idPaket' => $paket, 'idOdp' => $odpLama, 'portOdp' => 1,
      'status' => 'online', 'statusIsolir' => 0, 'latitude' => -5.0, 'longitude' => 105.0,
    ]);
  }

  private function staf(int $role): User
  {
    return User::create(['name' => "Staf $role", 'email' => "s$role@test", 'wa' => "9$role", 'password' => 'x', 'idRole' => $role, 'isActive' => 1]);
  }

  public function test_teknisi_melengkapi_data_lapangan(): void
  {
    $id = encrypt($this->pelanggan);
    $this->actingAs($this->staf(4))->get(route('user.lengkapi', $id))->assertOk()->assertSee('Budi');

    $this->post(route('user.lengkapi.simpan', $id), [
      'wa' => '0822', 'alamat' => 'Jl. Baru 1', 'google_map_url' => 'https://www.google.com/maps?q=-5.2,105.3',
      'latitude' => '-5.2', 'longitude' => '105.3', 'odp' => $this->odpBaru, 'port' => 4,
      // kolom di luar form lengkapi harus diabaikan
      'status_ppn' => 1, 'name' => 'Ganti Nama',
    ])->assertRedirect(route('user.lengkapi', $id));

    $this->assertDatabaseHas('users', ['id' => $this->pelanggan, 'wa' => '0822', 'name' => 'Budi']);
    $this->assertDatabaseHas('lamtim_user_details', ['idUser' => $this->pelanggan, 'alamat' => 'Jl. Baru 1', 'statusPpn' => 0]);
    $um = DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->first();
    $this->assertEquals([-5.2, 105.3, $this->odpBaru, 4], [(float) $um->latitude, (float) $um->longitude, $um->idOdp, $um->portOdp]);
    $this->assertEquals($this->olt, $um->idOlt);
    $this->assertNotNull($um->idOdc);
  }

  public function test_kolom_kosong_tidak_menghapus_data_lama(): void
  {
    $this->actingAs($this->staf(7))->post(route('user.lengkapi.simpan', encrypt($this->pelanggan)), [
      'wa' => '', 'alamat' => '', 'latitude' => '', 'longitude' => '',
    ])->assertRedirect();

    $this->assertDatabaseHas('users', ['id' => $this->pelanggan, 'wa' => '0811']);
    $this->assertDatabaseHas('lamtim_user_details', ['idUser' => $this->pelanggan, 'alamat' => 'Alamat lama']);
    $this->assertEquals(-5.0, (float) DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->value('latitude'));
  }

  public function test_kolektor_dan_bendahara_tidak_bisa(): void
  {
    foreach ([3, 6] as $role) {
      $this->actingAs($this->staf($role))->get(route('user.lengkapi', encrypt($this->pelanggan)))->assertForbidden();
    }
  }
}
