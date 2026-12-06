<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MikrotikService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Endpoint POST /tagihan/ganti-paket/{id}: validasi paket & delegasi ke service.
 */
class GantiPaketEndpointTest extends TestCase
{
  use RefreshDatabase;

  private User $kasir;
  private int $pelanggan;
  private int $kategori;
  private int $paketLama;
  private int $tagihanId;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertStringStartsWith('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);

    $this->kasir = User::create(['name' => 'Kasir', 'email' => 'kasir@test', 'wa' => '1', 'password' => 'x', 'idRole' => 2, 'isActive' => 1]);
    $this->pelanggan = User::create(['name' => 'Budi', 'email' => 'budi@test', 'wa' => '2', 'password' => 'x', 'idRole' => 5])->id;

    $this->kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paketLama = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $this->kategori, 'kode' => 'P20', 'nama' => '20 Mbps', 'price' => '200000']);
    $mikrotikId = DB::table('lamtim_mikrotiks')->insertGetId(['kode' => 'MT1', 'nama' => 'MT', 'username' => 'u', 'ip' => '1.1.1.1', 'port' => 8728]);
    DB::table('lamtim_user_details')->insert(['idUser' => $this->pelanggan]);
    DB::table('lamtim_user_mikrotik_details')->insert([
      'idUser' => $this->pelanggan, 'idPaket' => $this->paketLama, 'idKategori' => $this->kategori,
      'idMikrotik' => $mikrotikId, 'namaMikrotikUser' => 'budi-pppoe',
    ]);
    $this->tagihanId = DB::table('lamtim_tagihans')->insertGetId([
      'idUser' => $this->pelanggan, 'idPaket' => $this->paketLama, 'noTagihan' => uniqid(),
      'bulan' => now()->month, 'tahun' => now()->year, 'statusBayar' => 0, 'harga' => 200000, 'ppn' => 0,
      'diskon' => 0, 'total' => 200000, 'terbayar' => 0, 'tglJatuhTempo' => now()->format('Y-m-10'),
    ]);

    $this->app->instance(MikrotikService::class, new class extends MikrotikService {
      public function __construct() {}
      public function setPppoeProfile(int $idMikrotik, string $pppoeUsername, string $profileName): array
      {
        return ['success' => true];
      }
    });
    $this->app->instance(TelegramService::class, new class extends TelegramService {
      public function aktif(): bool { return false; }
      public function kirim(string $teks, bool $html = false): bool { return true; }
    });
  }

  private function paket(int $isActive, string $price): int
  {
    return DB::table('lamtim_pakets')->insertGetId([
      'idKategori' => $this->kategori, 'kode' => uniqid('P'), 'nama' => 'Baru', 'price' => $price, 'isActive' => $isActive,
    ]);
  }

  private function gantiKe(int $idPaket)
  {
    return $this->actingAs($this->kasir)->postJson(route('tagihan.ganti-paket', encrypt($this->tagihanId)), ['idPaket' => $idPaket]);
  }

  public function test_endpoint_ganti_paket_sukses(): void
  {
    $this->gantiKe($this->paket(1, '150000'))->assertOk()->assertJson(['success' => true]);

    $this->assertEquals(150000, DB::table('lamtim_tagihans')->find($this->tagihanId)->total);
  }

  public function test_tolak_paket_tidak_aktif(): void
  {
    $this->gantiKe($this->paket(0, '150000'))->assertStatus(422);

    $this->assertEquals(200000, DB::table('lamtim_tagihans')->find($this->tagihanId)->total);
  }

  public function test_tolak_paket_harga_nol(): void
  {
    $this->gantiKe($this->paket(1, '0'))->assertStatus(422);

    $this->assertEquals(200000, DB::table('lamtim_tagihans')->find($this->tagihanId)->total);
  }
}
