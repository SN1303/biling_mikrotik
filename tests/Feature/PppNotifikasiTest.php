<?php

namespace Tests\Feature;

use App\Services\MikrotikPpp;
use App\Services\MikrotikService;
use App\Services\NotifikasiPpp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ringkasan Telegram: pelanggan offline > jeda (per ODP, judul massal) dan online lagi.
 */
class PppNotifikasiTest extends TestCase
{
  use RefreshDatabase;

  private int $mt;
  private array $p = []; // nama => id baris detail
  /** @var array<string,bool>|\RuntimeException balasan tiruan secretNonaktif */
  public static array|\RuntimeException $secret = [];
  /** @var list<array{0:array,1:int}> antrean balasan Telegram; kosong = selalu ok */
  public static array $telegram = [];
  /** @var list<string> username yang sedang aktif di MikroTik tiruan */
  public static array $aktif = [];
  /** @var list<array{time:string,user:string,uptime:int,in:int,out:int,hash:string}> log logged out tiruan */
  public static array $log = [];

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertSame('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    config(['services.telegram.token' => 'T', 'services.telegram.chat_id' => '99',
      'services.ppp_notif.jeda_menit' => 10, 'services.ppp_notif.ambang_massal' => 3]);
    self::$telegram = [];
    Http::fake(['api.telegram.org/*' => function () {
      [$isi, $kode, $samping] = (array_shift(self::$telegram) ?? [['ok' => true], 200]) + [2 => null];
      if ($samping) $samping();
      return Http::response($isi, $kode);
    }]);
    self::$secret = [];
    self::$aktif = [];
    self::$log = [];
    app()->instance(MikrotikPpp::class, new class extends MikrotikPpp {
      public function logLoggedOut(int $idMikrotik): array
      {
        return PppNotifikasiTest::$log;
      }
      public function aktif(int $idMikrotik): array
      {
        if (PppNotifikasiTest::$secret instanceof \RuntimeException) throw PppNotifikasiTest::$secret;
        return PppNotifikasiTest::$aktif;
      }
      public function secretNonaktif(int $idMikrotik): array
      {
        if (PppNotifikasiTest::$secret instanceof \RuntimeException) throw PppNotifikasiTest::$secret;
        return PppNotifikasiTest::$secret;
      }
    });

    $this->mt = PppEventTest::buatMikrotik();
    $olt = DB::table('lamtim_olts')->insertGetId(['kode' => 'OLT1', 'nama' => 'OLT', 'latitude' => -5, 'longitude' => 105]);
    $tji1 = DB::table('lamtim_odps')->insertGetId(['idOlt' => $olt, 'kode' => 'TJI1', 'nama' => 'TJI-1']);
    $tji6 = DB::table('lamtim_odps')->insertGetId(['idOlt' => $olt, 'kode' => 'TJI6', 'nama' => 'TJI-6']);
    foreach (['RIZAL' => $tji1, 'DALIJO' => $tji1, 'SUMILAN' => $tji1, 'SRIEDI' => $tji1, 'BAGOS' => $tji6] as $nama => $odp) {
      $this->p[$nama] = PppEventTest::buatPelanggan($nama, strtolower($nama) . '@tj', $this->mt, $odp, ['ppp_online' => 1]);
    }
  }

  private function offline(string $nama, int $menit, array $lain = []): void
  {
    DB::table('lamtim_user_mikrotik_details')->where('id', $this->p[$nama])
      ->update($lain + ['ppp_online' => 0, 'ppp_offline_sejak' => now()->subMinutes($menit)]);
  }

  private function kol(string $nama, string $kolom)
  {
    return DB::table('lamtim_user_mikrotik_details')->where('id', $this->p[$nama])->value($kolom);
  }

  private function jalankan(): ?string
  {
    return app(NotifikasiPpp::class)->jalankan();
  }

  public function test_offline_kurang_10_menit_tidak_dikirim(): void
  {
    $this->offline('RIZAL', 9);
    $this->assertNull($this->jalankan());
    Http::assertNothingSent();
  }

  public function test_offline_10_menit_dikirim_per_odp(): void
  {
    $this->offline('RIZAL', 11);
    $this->offline('BAGOS', 11);
    $teks = $this->jalankan();
    foreach (['ODP TJI-1', 'RIZAL', 'rizal@tj', 'ODP TJI-6', 'BAGOS', '11 menit'] as $isi) {
      $this->assertStringContainsString($isi, $teks);
    }
    $this->assertStringNotContainsString('⚠️', $teks);
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_dikabari'));
    $this->assertNull($this->jalankan());
  }

  public function test_pesan_html_nama_di_escape(): void
  {
    PppEventTest::buatPelanggan('A<B & C', 'ab@tj', $this->mt, null, ['ppp_online' => 0, 'ppp_offline_sejak' => now()->subMinutes(15)]);
    $teks = $this->jalankan();
    $this->assertStringContainsString('A&lt;B &amp; C', $teks);
    $this->assertStringContainsString('<b>PELANGGAN OFFLINE</b>', $teks);
    Http::assertSent(fn($r) => $r['parse_mode'] === 'HTML');
  }

  public function test_lama_online_dan_pemakaian_bulan_ini(): void
  {
    $log = fn(int $uptime) => ['time' => '', 'user' => 'rizal@tj', 'uptime' => $uptime, 'in' => 0, 'out' => 0, 'hash' => (string) $uptime];
    self::$log = [$log(60), $log(3 * 86400 + 4 * 3600)]; // entri terakhir yang dipakai
    DB::table('lamtim_ppp_traffic_bulanans')->insert(['id_user_mikrotik_detail' => $this->p['RIZAL'], 'bulan' => now()->format('Y-m'),
      'bytes_in' => 10 * 1024 ** 3, 'bytes_out' => (int) (2.4 * 1024 ** 3)]);
    $this->offline('RIZAL', 15);
    $this->offline('BAGOS', 15);
    $teks = $this->jalankan();
    $this->assertStringContainsString('Online  : 3 hari 4 jam', $teks);
    $this->assertStringContainsString('Pakai   : 12,4 GB bulan ini', $teks);
    $this->assertSame(1, substr_count($teks, 'Online  :')); // BAGOS tanpa log: baris Online tidak muncul
  }

  public function test_html_ditolak_dikirim_ulang_teks_polos(): void
  {
    self::$telegram = [[['ok' => false, 'description' => "Bad Request: can't parse entities: x"], 400]];
    $this->offline('RIZAL', 20);
    $this->assertNotNull($this->jalankan());
    $kedua = Http::recorded()[1][0];
    $this->assertArrayNotHasKey('parse_mode', $kedua->data());
    $this->assertStringNotContainsString('<b>', $kedua['text']);
    $this->assertStringContainsString('RIZAL', $kedua['text']);
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_dikabari'));
  }

  public function test_dikabari_lalu_diisolir_tidak_dilaporkan_pulih(): void
  {
    DB::table('lamtim_user_mikrotik_details')->where('id', $this->p['RIZAL'])
      ->update(['ppp_online' => 1, 'ppp_dikabari' => 1, 'statusIsolir' => 1, 'ppp_offline_sejak' => now()->subMinutes(30)]);
    $this->assertNull($this->jalankan());
    $this->assertSame(0, (int) $this->kol('RIZAL', 'ppp_dikabari'));
  }

  public function test_offline_tanpa_odp_tidak_error(): void
  {
    // Pelanggan tanpa ODP (idOdp null) harus masuk grup "Tanpa ODP", bukan memicu error Collection
    PppEventTest::buatPelanggan('NO ODP', 'noodp@tj', $this->mt, null, ['ppp_online' => 0, 'ppp_offline_sejak' => now()->subMinutes(15)]);
    $this->offline('RIZAL', 15);
    $teks = $this->jalankan();
    $this->assertStringContainsString('Tanpa ODP', $teks);
    $this->assertStringContainsString('NO ODP', $teks);
    $this->assertStringContainsString('ODP TJI-1', $teks);
  }

  public function test_judul_massal_3_dari_4(): void
  {
    foreach (['RIZAL', 'DALIJO', 'SUMILAN'] as $n) $this->offline($n, 12);
    $teks = $this->jalankan();
    $this->assertStringContainsString('⚠️', $teks);
    $this->assertStringContainsString('3 dari 4', $teks);
  }

  public function test_massal_menghitung_yang_sudah_dikabari(): void
  {
    $this->offline('RIZAL', 30, ['ppp_dikabari' => 1]);
    $this->offline('DALIJO', 30, ['ppp_dikabari' => 1]);
    $this->offline('SUMILAN', 11);
    $teks = $this->jalankan();
    $this->assertStringContainsString('3 dari 4', $teks);
    $this->assertStringContainsString('SUMILAN', $teks);
    // Yang masih offline tetap ikut ditampilkan meski sudah pernah dikabari (kondisi terkini)
    $this->assertStringContainsString('RIZAL', $teks);
    $this->assertStringContainsString('DALIJO', $teks);
  }

  public function test_offline_lama_tetap_ikut_saat_ada_offline_baru(): void
  {
    // Offline pertama sudah dikabari & masih offline; lalu ada offline baru → laporan harus memuat keduanya
    $this->offline('RIZAL', 30, ['ppp_dikabari' => 1]);
    $this->offline('BAGOS', 11);
    $teks = $this->jalankan();
    $this->assertStringContainsString('BAGOS', $teks);
    $this->assertStringContainsString('RIZAL', $teks);
  }

  public function test_masih_offline_tetap_ikut_saat_ada_yang_pulih(): void
  {
    // Satu masih offline (sudah dikabari), satu pulih → laporan harus memuat blok offline DAN online kembali
    $this->offline('RIZAL', 30, ['ppp_dikabari' => 1]);
    DB::table('lamtim_user_mikrotik_details')->where('id', $this->p['BAGOS'])
      ->update(['ppp_online' => 1, 'ppp_dikabari' => 1, 'ppp_offline_sejak' => now()->subMinutes(20)]);
    $teks = $this->jalankan();
    $this->assertStringContainsString('ONLINE KEMBALI', $teks);
    $this->assertStringContainsString('BAGOS', $teks);
    $this->assertStringContainsString('PELANGGAN OFFLINE', $teks);
    $this->assertStringContainsString('RIZAL', $teks);
  }

  /** ODC-A → ODP P (→ ODP Q berinduk P) dan ODP R. @return array<string,int> */
  private function topologi(): array
  {
    $olt = DB::table('lamtim_olts')->value('id');
    $odc = DB::table('lamtim_odcs')->insertGetId(['idOlt' => $olt, 'kode' => 'ODCA', 'nama' => 'ODC-A']);
    $p = DB::table('lamtim_odps')->insertGetId(['idOlt' => $olt, 'idOdc' => $odc, 'kode' => 'P', 'nama' => 'P']);
    $q = DB::table('lamtim_odps')->insertGetId(['idOlt' => $olt, 'idOdp' => $p, 'kode' => 'Q', 'nama' => 'Q']);
    $r = DB::table('lamtim_odps')->insertGetId(['idOlt' => $olt, 'idOdc' => $odc, 'kode' => 'R', 'nama' => 'R']);
    return compact('p', 'q', 'r');
  }

  private function pelangganDi(string $nama, int $odp, bool $offline): void
  {
    PppEventTest::buatPelanggan($nama, strtolower($nama) . '@jl', $this->mt, $odp,
      $offline ? ['ppp_online' => 0, 'ppp_offline_sejak' => now()->subMinutes(15)] : ['ppp_online' => 1]);
  }

  public function test_dugaan_putus_di_odp_induk(): void
  {
    ['p' => $p, 'q' => $q, 'r' => $r] = $this->topologi();
    $this->pelangganDi('P1', $p, true);
    $this->pelangganDi('Q1', $q, true);
    $this->pelangganDi('Q2', $q, true);
    $this->pelangganDi('R1', $r, false);
    $this->pelangganDi('R2', $r, false);
    $teks = $this->jalankan();
    $this->assertStringContainsString('DUGAAN PUTUS JALUR', $teks);
    $this->assertStringContainsString('ODP P</b>: 3 dari 3 pelanggan offline di 2 cabang', $teks);
    $this->assertStringNotContainsString('ODC ODC-A</b>:', $teks); // cabang R masih online
  }

  public function test_dugaan_putus_hanya_simpul_teratas(): void
  {
    ['p' => $p, 'q' => $q, 'r' => $r] = $this->topologi();
    $this->pelangganDi('P1', $p, true);
    $this->pelangganDi('Q1', $q, true);
    $this->pelangganDi('R1', $r, true);
    $teks = $this->jalankan();
    $this->assertStringContainsString('ODC ODC-A</b>: 3 dari 3 pelanggan offline di 2 cabang', $teks);
    $this->assertStringNotContainsString('ODP P</b>:', $teks); // sudah tercakup ODC-A
  }

  public function test_odp_tak_berhubungan_bukan_putus_jalur(): void
  {
    // Dua ODP beda jalur mati bersamaan: OLT punya 2 cabang offline, tapi mayoritas pelanggannya online
    $this->offline('RIZAL', 15);
    $this->offline('BAGOS', 15);
    $this->assertStringNotContainsString('DUGAAN PUTUS JALUR', $this->jalankan());
  }

  public function test_online_lagi_hanya_yang_dikabari(): void
  {
    DB::table('lamtim_user_mikrotik_details')->where('id', $this->p['RIZAL'])
      ->update(['ppp_online' => 1, 'ppp_dikabari' => 1, 'ppp_offline_sejak' => now()->subMinutes(35)]);
    $teks = $this->jalankan();
    $this->assertStringContainsString('🟢', $teks);
    $this->assertStringContainsString('RIZAL', $teks);
    $this->assertStringContainsString('35 menit', $teks);
    $this->assertStringNotContainsString('DALIJO', $teks);
    $this->assertSame(0, (int) $this->kol('RIZAL', 'ppp_dikabari'));
    $this->assertNull($this->kol('RIZAL', 'ppp_offline_sejak'));
  }

  public static function tidakLayak(): array
  {
    return ['isolir' => ['lamtim_user_mikrotik_details', 'statusIsolir', 1], 'akun nonaktif' => ['users', 'isActive', 0],
      'secret nonaktif' => ['lamtim_user_mikrotik_details', 'ppp_secret_nonaktif', 1]];
  }

  #[DataProvider('tidakLayak')]
  public function test_isolir_nonaktif_secret_tidak_dikabari(string $tabel, string $kolom, int $nilai): void
  {
    $this->offline('RIZAL', 20);
    $id = $tabel === 'users' ? DB::table('lamtim_user_mikrotik_details')->where('id', $this->p['RIZAL'])->value('idUser') : $this->p['RIZAL'];
    DB::table($tabel)->where('id', $id)->update([$kolom => $nilai]);
    $this->assertNull($this->jalankan());
  }

  public function test_secret_dinonaktifkan_di_winbox_dibuang(): void
  {
    self::$secret = ['rizal@tj' => true, 'bagos@tj' => false];
    $this->offline('RIZAL', 20);
    $this->offline('BAGOS', 20);
    $teks = $this->jalankan();
    $this->assertStringNotContainsString('RIZAL', $teks);
    $this->assertStringContainsString('BAGOS', $teks);
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_secret_nonaktif'));
  }

  public function test_mikrotik_mati_saat_cek_secret_tetap_kirim(): void
  {
    self::$secret = new \RuntimeException('MikroTik tidak terjangkau');
    $this->offline('RIZAL', 20);
    $this->assertStringContainsString('RIZAL', $this->jalankan());
  }

  public function test_telegram_gagal_tidak_menandai(): void
  {
    self::$telegram = [[['ok' => false], 500]];
    $this->offline('RIZAL', 20);
    $this->assertNull($this->jalankan());
    $this->assertSame(0, (int) $this->kol('RIZAL', 'ppp_dikabari'));
    $this->assertStringContainsString('RIZAL', $this->jalankan());
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_dikabari'));
  }

  public function test_telegram_belum_diatur_diam(): void
  {
    config(['services.telegram.token' => '']);
    $this->offline('RIZAL', 20);
    $this->assertNull($this->jalankan());
    $this->assertSame(0, (int) $this->kol('RIZAL', 'ppp_dikabari'));
  }

  public function test_down_up_berulang_tanpa_pesan(): void
  {
    config(['services.ppp_notif.secret' => 'rahasia']);
    for ($i = 0; $i < 3; $i++) {
      $this->post('/api/mikrotik/ppp-event', ['m' => $this->mt, 'e' => 'down', 'u' => 'rizal@tj'], ['X-Notif-Token' => 'rahasia']);
      $this->travel(2)->minutes();
      $this->post('/api/mikrotik/ppp-event', ['m' => $this->mt, 'e' => 'up', 'u' => 'rizal@tj'], ['X-Notif-Token' => 'rahasia']);
      $this->travel(1)->minutes();
    }
    $this->assertNull($this->jalankan());
    $this->assertNull($this->kol('RIZAL', 'ppp_offline_sejak'));
  }

  public function test_pesan_panjang_dipecah(): void
  {
    $odp = DB::table('lamtim_odps')->value('id');
    for ($i = 0; $i < 120; $i++) {
      PppEventTest::buatPelanggan("PELANGGAN NOMOR $i DENGAN NAMA PANJANG", "pelanggan$i@area-panjang", $this->mt, $odp,
        ['ppp_online' => 0, 'ppp_offline_sejak' => now()->subMinutes(15)]);
    }
    $this->assertNotNull($this->jalankan());
    $this->assertGreaterThan(1, count(Http::recorded()));
    foreach (Http::recorded() as [$r]) { // blok <pre> yang terbelah harus ditutup/dibuka lagi per bagian
      $this->assertSame(substr_count($r['text'], '<pre>'), substr_count($r['text'], '</pre>'));
    }
    $this->assertSame(0, DB::table('lamtim_user_mikrotik_details')->where('ppp_online', 0)->where('ppp_dikabari', 0)->count());
  }

  public function test_lama_offline_dalam_jam(): void
  {
    $this->offline('RIZAL', 135);
    $this->assertStringContainsString('2 jam 15 menit', $this->jalankan());
  }

  public function test_disable_dari_billing_tandai_secret_nonaktif(): void
  {
    $svc = app(MikrotikService::class);
    $svc->tandaiSecret('rizal@tj', true);
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_secret_nonaktif'));
    $svc->tandaiSecret('rizal@tj', false);
    $this->assertSame(0, (int) $this->kol('RIZAL', 'ppp_secret_nonaktif'));
  }

  public function test_ternyata_aktif_di_mikrotik_tidak_dilaporkan(): void
  {
    // Laporan "up" hilang (billing restart / 429): sebelum mengirim, cek /ppp/active
    self::$aktif = ['rizal@tj'];
    $this->offline('RIZAL', 20);
    $this->offline('BAGOS', 20);
    $teks = $this->jalankan();
    $this->assertStringNotContainsString('RIZAL', $teks);
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_online'));
    $this->assertNull($this->kol('RIZAL', 'ppp_offline_sejak'));
  }

  public function test_up_datang_saat_mengirim_tidak_ditandai_dikabari(): void
  {
    $this->offline('RIZAL', 20);
    $id = $this->p['RIZAL'];
    self::$telegram = [[['ok' => true], 200, fn() => DB::table('lamtim_user_mikrotik_details')->where('id', $id)->update(['ppp_online' => 1, 'ppp_offline_sejak' => null])]];
    $this->assertNotNull($this->jalankan());
    $this->assertSame(0, (int) $this->kol('RIZAL', 'ppp_dikabari'));
  }

  public function test_down_datang_saat_mengirim_pulih_tidak_direset(): void
  {
    DB::table('lamtim_user_mikrotik_details')->where('id', $this->p['RIZAL'])
      ->update(['ppp_online' => 1, 'ppp_dikabari' => 1, 'ppp_offline_sejak' => now()->subMinutes(35)]);
    $id = $this->p['RIZAL'];
    self::$telegram = [[['ok' => true], 200, fn() => DB::table('lamtim_user_mikrotik_details')->where('id', $id)->update(['ppp_online' => 0])]];
    $this->assertNotNull($this->jalankan());
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_dikabari'));
    $this->assertNotNull($this->kol('RIZAL', 'ppp_offline_sejak'));
  }

  public function test_jadwal_kunci_tumpang_tindih_singkat(): void
  {
    $jadwal = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
    $menit = fn($cmd) => $jadwal->first(fn($e) => str_contains($e->command ?? '', $cmd))->expiresAt;
    $this->assertSame(5, $menit('ppp:notifikasi'));
    $this->assertSame(20, $menit('ppp:cocokkan'));
  }
  public function test_command_jalan(): void
  {
    $this->offline('RIZAL', 20);
    $this->artisan('ppp:notifikasi')->assertSuccessful();
    $this->assertSame(1, (int) $this->kol('RIZAL', 'ppp_dikabari'));
  }
}
