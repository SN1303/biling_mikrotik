<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MikrotikService;
use App\Services\TagihanService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TagihanService::gantiPaket: tagihan bulan berjalan ikut paket baru, tunggakan beku,
 * MikroTik & Telegram dipanggil setelah commit.
 */
class GantiPaketServiceTest extends TestCase
{
  use RefreshDatabase;

  private int $pelanggan;
  private int $kategori;
  private int $mikrotikId;
  private int $paketLama;
  private int $paketBaru;
  private object $mikrotik;
  private object $telegram;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertSame('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');

    Auth::login(User::create(['name' => 'Kasir', 'email' => 'kasir@test', 'wa' => '1', 'password' => 'x', 'idRole' => 2]));
    $this->pelanggan = User::create(['name' => 'Budi', 'email' => 'budi@test', 'wa' => '2', 'password' => 'x', 'idRole' => 5])->id;

    $kategori = $this->kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paketLama = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kategori, 'kode' => 'P20', 'nama' => '20 Mbps', 'price' => '200000']);
    $this->paketBaru = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kategori, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '150000']);
    $this->mikrotikId = DB::table('lamtim_mikrotiks')->insertGetId(['kode' => 'MT1', 'nama' => 'MT', 'username' => 'u', 'ip' => '1.1.1.1', 'port' => 8728]);
    DB::table('lamtim_user_details')->insert(['idUser' => $this->pelanggan]);

    $this->mikrotik = new class extends MikrotikService {
      public array $calls = [];
      public array $hasil = ['success' => true];
      public function __construct() {}
      public function setPppoeProfile(int $idMikrotik, string $pppoeUsername, string $profileName): array
      {
        $this->calls[] = [$idMikrotik, $pppoeUsername, $profileName];
        return $this->hasil;
      }
    };
    $this->telegram = new class extends TelegramService {
      public array $teks = [];
      public function aktif(): bool { return true; }
      public function kirim(string $teks): bool { $this->teks[] = $teks; return true; }
    };
    $this->app->instance(MikrotikService::class, $this->mikrotik);
    $this->app->instance(TelegramService::class, $this->telegram);
  }

  private function userMikrotik(?string $pppoe = 'budi-pppoe'): void
  {
    DB::table('lamtim_user_mikrotik_details')->insert([
      'idUser' => $this->pelanggan, 'idPaket' => $this->paketLama, 'idKategori' => $this->kategori,
      'idMikrotik' => $pppoe ? $this->mikrotikId : null, 'namaMikrotikUser' => $pppoe,
    ]);
  }

  private function tagihan(int $bulan, int $tahun, int $total = 200000, int $status = 0): int
  {
    return DB::table('lamtim_tagihans')->insertGetId([
      'idUser' => $this->pelanggan, 'idPaket' => $this->paketLama, 'noTagihan' => uniqid(),
      'bulan' => $bulan, 'tahun' => $tahun, 'statusBayar' => $status, 'harga' => $total, 'ppn' => 0,
      'diskon' => 0, 'total' => $total, 'terbayar' => $status ? $total : 0, 'tglJatuhTempo' => "$tahun-$bulan-10",
    ]);
  }

  private function ganti(int $idTagihan): array
  {
    return app(TagihanService::class)->gantiPaket(encrypt($idTagihan), $this->paketBaru);
  }

  private function bulanIni(): array
  {
    return [(int) now()->month, (int) now()->year];
  }

  private function totalDb(int $id): float
  {
    return (float) DB::table('lamtim_tagihans')->find($id)->total;
  }

  private function idPaketUser(): int
  {
    return (int) DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->value('idPaket');
  }

  public function test_tagihan_bulan_berjalan_ikut_harga_paket_baru(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $res = $this->ganti($id);

    $this->assertTrue($res['success']);
    $this->assertSame(150000.0, $this->totalDb($id));
    $this->assertSame($this->paketBaru, $this->idPaketUser());
    $this->assertSame([[$this->mikrotikId, 'budi-pppoe', 'P10']], $this->mikrotik->calls);
    $this->assertSame('ok', $res['data']['mikrotik']);
  }

  public function test_tunggakan_bulan_lalu_tidak_berubah(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $lama = now()->subMonths(2);
    $okt = $this->tagihan($lama->month, $lama->year);
    $sekarang = $this->tagihan($b, $t);

    $this->ganti($sekarang);

    $this->assertSame(200000.0, $this->totalDb($okt));
    $this->assertSame(150000.0, $this->totalDb($sekarang));
  }

  public function test_tagihan_bulan_berjalan_lunas_tidak_disentuh(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t, 200000, 1);

    $this->ganti($id);

    $this->assertSame(200000.0, $this->totalDb($id));
    $this->assertSame($this->paketBaru, $this->idPaketUser());
  }

  public function test_tanpa_tagihan_bulan_berjalan_hanya_update_idpaket(): void
  {
    $this->userMikrotik();
    $lama = now()->subMonth();
    $id = $this->tagihan($lama->month, $lama->year);

    $this->ganti($id);

    $this->assertSame(1, DB::table('lamtim_tagihans')->count());
    $this->assertSame(200000.0, $this->totalDb($id));
    $this->assertSame($this->paketBaru, $this->idPaketUser());
  }

  public function test_mikrotik_gagal_tetap_commit(): void
  {
    $this->userMikrotik();
    $this->mikrotik->hasil = ['success' => false];
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $res = $this->ganti($id);

    $this->assertTrue($res['success']);
    $this->assertSame('gagal', $res['data']['mikrotik']);
    $this->assertSame($this->paketBaru, $this->idPaketUser());
    $this->assertSame(150000.0, $this->totalDb($id));
  }

  public function test_pppoe_kosong_dilewati(): void
  {
    $this->userMikrotik(null);
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $res = $this->ganti($id);

    $this->assertSame([], $this->mikrotik->calls);
    $this->assertSame('dilewati', $res['data']['mikrotik']);
  }

  public function test_telegram_dipanggil_saat_aktif(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $this->ganti($id);

    $this->assertCount(1, $this->telegram->teks);
    $this->assertStringContainsString('🔄 GANTI PAKET', $this->telegram->teks[0]);
  }
}
