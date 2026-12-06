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
    $this->assertStringStartsWith('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');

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
      public ?\Throwable $lempar = null;
      public function __construct() {}
      public function setPppoeProfile(int $idMikrotik, string $pppoeUsername, string $profileName): array
      {
        $this->calls[] = [$idMikrotik, $pppoeUsername, $profileName];
        if ($this->lempar) { throw $this->lempar; }
        return $this->hasil;
      }
    };
    $this->telegram = new class extends TelegramService {
      public array $teks = [];
      public bool $aktif = true;
      public function aktif(): bool { return $this->aktif; }
      public function kirim(string $teks, bool $html = false): bool { $this->teks[] = $teks; return true; }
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

  private function tagihan(int $bulan, int $tahun, int $total = 200000, int $status = 0, ?int $terbayar = null): int
  {
    return DB::table('lamtim_tagihans')->insertGetId([
      'idUser' => $this->pelanggan, 'idPaket' => $this->paketLama, 'noTagihan' => uniqid(),
      'bulan' => $bulan, 'tahun' => $tahun, 'statusBayar' => $status, 'harga' => $total, 'ppn' => 0,
      'diskon' => 0, 'total' => $total, 'terbayar' => $terbayar ?? ($status ? $total : 0), 'tglJatuhTempo' => "$tahun-$bulan-10",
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
    $this->assertSame($this->paketBaru, (int) DB::table('lamtim_tagihans')->find($id)->idPaket);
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

  private function bill(int $id): object
  {
    return DB::table('lamtim_tagihans')->find($id);
  }

  public function test_ppn_diterapkan_pada_tagihan_baru(): void
  {
    $this->userMikrotik();
    DB::table('lamtim_user_details')->where('idUser', $this->pelanggan)->update(['statusPpn' => 1]);
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $this->ganti($id);

    $this->assertEquals(150000, $this->bill($id)->harga);
    $this->assertEquals(16500, $this->bill($id)->ppn);
    $this->assertEquals(166500, $this->bill($id)->total);
  }

  public function test_diskon_bulan_ini_dari_tabel_diskon_diterapkan(): void
  {
    $this->userMikrotik();
    DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->update(['diskon' => 5000]);
    [$b, $t] = $this->bulanIni();
    DB::table('lamtim_diskons')->insert(['idUser' => $this->pelanggan, 'bulan' => $b, 'tahun' => $t, 'nominal' => 20000]);
    // diskon yang sudah dihapus (soft delete) diabaikan
    DB::table('lamtim_diskons')->insert(['idUser' => $this->pelanggan, 'bulan' => $b, 'tahun' => $t, 'nominal' => 99000, 'deleted_at' => now()]);
    $id = $this->tagihan($b, $t);

    $this->ganti($id);

    $this->assertEquals(20000, $this->bill($id)->diskon);
    $this->assertEquals(130000, $this->bill($id)->total);
  }

  public function test_diskon_fallback_ke_diskon_user_mikrotik(): void
  {
    $this->userMikrotik();
    DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->update(['diskon' => 5000]);
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $this->ganti($id);

    $this->assertEquals(5000, $this->bill($id)->diskon);
    $this->assertEquals(145000, $this->bill($id)->total);
  }

  public function test_cicilan_sebagian_tetap_belum_lunas(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t, 200000, 0, 100000);

    $res = $this->ganti($id);

    $this->assertSame(0, (int) $this->bill($id)->statusBayar);
    $this->assertEquals(150000, $this->bill($id)->total);
    $this->assertEquals(100000, $this->bill($id)->terbayar);
    $this->assertEquals(50000, $res['data']['bill']['sisa']);
  }

  public function test_cicilan_jadi_lunas_saat_harga_turun_ke_terbayar(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t, 200000, 0, 150000);

    $res = $this->ganti($id);

    $row = $this->bill($id);
    $this->assertSame(1, (int) $row->statusBayar);
    $this->assertNotNull($row->tglBayar);
    $this->assertSame((int) Auth::id(), (int) $row->prosesBy);
    $this->assertSame('Kasir', $row->prosesNama);
    $this->assertCount(1, $this->mikrotik->calls);
    $this->assertSame(0.0, (float) $res['data']['bill']['sisa']);
  }

  public function test_id_tagihan_rusak_ditolak_tanpa_exception(): void
  {
    $res = app(TagihanService::class)->gantiPaket('bukan-id-terenkripsi', $this->paketBaru);

    $this->assertFalse($res['success']);
    $this->assertSame([], $this->telegram->teks);
  }

  public function test_error_tak_terduga_di_mikrotik_tidak_membatalkan_proses(): void
  {
    $this->userMikrotik();
    $this->mikrotik->lempar = new \Error('boom');
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $res = $this->ganti($id);

    $this->assertTrue($res['success']);
    $this->assertSame('gagal', $res['data']['mikrotik']);
    $this->assertSame(150000.0, $this->totalDb($id));
    $this->assertCount(1, $this->telegram->teks);
    $this->assertStringContainsString('GAGAL push profil', $this->telegram->teks[0]);
  }

  public function test_telegram_tidak_aktif_tidak_dikirim(): void
  {
    $this->userMikrotik();
    $this->telegram->aktif = false;
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $res = $this->ganti($id);

    $this->assertTrue($res['success']);
    $this->assertSame([], $this->telegram->teks);
  }

  public function test_telegram_memuat_tunggakan_lama(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $lama = now()->subMonths(2);
    $this->tagihan($lama->month, $lama->year);
    $id = $this->tagihan($b, $t);

    $this->ganti($id);

    $teks = $this->telegram->teks[0];
    $this->assertStringContainsString('Tunggakan lama (beku): Rp 200.000', $teks);
    $this->assertStringContainsString('Total belum terbayar: Rp 350.000', $teks);
    $this->assertStringContainsString('Rp 200.000 → Rp 150.000', $teks);
  }

  public function test_telegram_petugas_memuat_peran(): void
  {
    $this->userMikrotik();
    Auth::login(User::create(['name' => 'Budi', 'email' => 'kolektor@test', 'wa' => '9', 'password' => 'x', 'idRole' => 6]));
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $this->ganti($id);

    $this->assertStringContainsString('Petugas: Budi (Kolektor)', $this->telegram->teks[0]);
  }

  public function test_pelanggan_isolir_tidak_di_push_ke_mikrotik_tapi_db_berubah(): void
  {
    $this->userMikrotik();
    DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->update(['statusIsolir' => 1]);
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t);

    $res = $this->ganti($id);

    $this->assertTrue($res['success']);
    $this->assertSame([], $this->mikrotik->calls);
    $this->assertSame('isolir', $res['data']['mikrotik']);
    $this->assertSame($this->paketBaru, $this->idPaketUser());
    $this->assertSame(150000.0, $this->totalDb($id));
    $this->assertStringContainsString('sedang isolir', $this->telegram->teks[0]);
    // "Aktifkan" memakai profileMikrotikUser: harus sudah profil paket baru, bukan paket lama
    $kodeBaru = DB::table('lamtim_pakets')->where('id', $this->paketBaru)->value('kode');
    $this->assertSame($kodeBaru, DB::table('lamtim_user_mikrotik_details')->where('idUser', $this->pelanggan)->value('profileMikrotikUser'));
  }

  public function test_lunas_otomatis_menyamakan_aksi_dan_mencatat_kelebihan_bayar(): void
  {
    $this->userMikrotik();
    [$b, $t] = $this->bulanIni();
    $id = $this->tagihan($b, $t, 200000, 0, 180000);
    DB::table('lamtim_tagihans')->where('id', $id)->update(['aksi' => 'Cicilan', 'metode' => 'transfer']);

    $this->ganti($id);

    $row = $this->bill($id);
    $this->assertSame(1, (int) $row->statusBayar);
    $this->assertSame('Pembayaran', $row->aksi);
    $this->assertSame('transfer', $row->metode);
    $this->assertStringContainsString('kelebihan bayar Rp 30.000', $this->telegram->teks[0]);
  }
}
