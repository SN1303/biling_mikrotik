<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\TagihanRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeneratePratinjauTest extends TestCase
{
  use RefreshDatabase;

  private int $paket;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertStringStartsWith('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');

    $kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kategori, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '100000']);
  }

  private function pelanggan(string $nama, int $isolir = 0): int
  {
    $id = User::create(['name' => $nama, 'email' => strtolower($nama) . '@test', 'wa' => '1', 'password' => 'x', 'idRole' => 5, 'isActive' => 1])->id;
    DB::table('lamtim_user_details')->insert(['idUser' => $id, 'statusTagihan' => 1]);
    DB::table('lamtim_user_mikrotik_details')->insert(['idUser' => $id, 'idPaket' => $this->paket, 'statusIsolir' => $isolir]);
    return $id;
  }

  public function test_pratinjau_sama_dengan_hasil_generate(): void
  {
    $this->pelanggan('Andi');
    $budi = $this->pelanggan('Budi');
    $this->pelanggan('Citra', 1); // diisolir: tidak ditagih
    DB::table('lamtim_tagihans')->insert([
      'idUser' => $budi, 'idPaket' => $this->paket, 'noTagihan' => 'LAMA', 'bulan' => now()->month, 'tahun' => now()->year,
      'statusBayar' => 0, 'harga' => 100000, 'ppn' => 0, 'diskon' => 0, 'total' => 100000, 'terbayar' => 0, 'tglJatuhTempo' => now()->toDateString(),
    ]);

    $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@test', 'wa' => '1', 'password' => 'x', 'idRole' => 1, 'isActive' => 1]));
    $this->getJson(route('tagihan.generate-pratinjau'))
      ->assertOk()
      ->assertJson(['akan_dibuat' => 1, 'sudah_ada' => 1, 'isolir' => 1, 'bulan' => now()->month, 'tahun' => now()->year]);

    $hasil = app(TagihanRepository::class)->generateTagihanBulananRepo();
    $this->assertSame(1, $hasil['inserted']);
    $this->assertSame(1, $hasil['skipped']);
  }

  public function test_pratinjau_tidak_untuk_teknisi(): void
  {
    $this->actingAs(User::create(['name' => 'Tek', 'email' => 'tek@test', 'wa' => '1', 'password' => 'x', 'idRole' => 4, 'isActive' => 1]));
    $this->getJson(route('tagihan.generate-pratinjau'))->assertForbidden();
  }
}
