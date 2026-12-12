<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RouterTiruan;
use Tests\TestCase;

/** Halaman Sinkron MikroTik: tarik (baca saja, diff) lalu terapkan (tulis sesuai pilihan), dengan router tiruan. */
class SinkronMikrotikTest extends TestCase
{
  use RefreshDatabase, RouterTiruan;

  private int $mt;
  private int $mtLain;
  private int $katUmum;
  private int $katGratis;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertSame('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    $this->withoutMiddleware(VerifyCsrfToken::class);
    self::$perintah = [];
    \App\Services\MikrotikMulti::resetConnection();
    Cache::flush();
    $this->mt = PppEventTest::buatMikrotik('MT1');
    $this->mtLain = PppEventTest::buatMikrotik('MT2');
    $this->katUmum = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'UMUM', 'description' => '-', 'isActive' => 1]);
    $this->katGratis = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Gratis', 'description' => '-', 'isActive' => 1]);
    $this->actingAs($this->admin('admin@test'));
  }

  protected function tearDown(): void
  {
    \App\Services\MikrotikMulti::resetConnection();
    parent::tearDown();
  }

  private function admin(string $email): User
  {
    return User::create(['name' => 'Admin', 'email' => $email, 'wa' => '1', 'password' => 'x', 'idRole' => 1, 'isActive' => 1]);
  }

  private function paket(string $kode, int $harga, ?int $kat = null, ?string $nama = null, array $lebih = []): int
  {
    return DB::table('lamtim_pakets')->insertGetId($lebih + [
      'idKategori' => $kat ?? $this->katUmum, 'kode' => $kode, 'nama' => $nama ?? $kode, 'price' => (string) $harga,
    ]);
  }

  private function baris(int $idDetail): object
  {
    return DB::table('lamtim_user_mikrotik_details')->find($idDetail);
  }

  private function secret(string $nama, string $profile, array $lebih = []): array
  {
    return $lebih + ['.id' => '*' . crc32($nama), 'name' => $nama, 'password' => 'rahasia123', 'service' => 'pppoe', 'profile' => $profile];
  }

  private function router(array $secrets, array $profiles, array $lebih = []): void
  {
    $this->routerTiruan($this->mt, $lebih + ['/ppp/profile/print' => $profiles, '/ppp/secret/print' => $secrets]);
  }

  private function tarik()
  {
    return $this->postJson('/settings/sync/tarik', ['id_mikrotik' => $this->mt]);
  }

  private function terapkan(string $token, array $lebih = [])
  {
    return $this->postJson('/settings/sync/terapkan', $lebih + ['token' => $token, 'id_mikrotik' => $this->mt]);
  }

  private function hitung(): array
  {
    return array_map(fn($t) => DB::table($t)->count(), [
      'users', 'lamtim_user_details', 'lamtim_user_mikrotik_details', 'lamtim_pakets', 'lamtim_kategoris', 'lamtim_ip_pools', 'lamtim_address_lists',
    ]);
  }

  private function item(array $items, string $nama): array
  {
    return collect($items)->firstWhere('name', $nama) ?? [];
  }

  public function test_token_dipakai_untuk_router_lain_410(): void
  {
    $this->router([$this->secret('andi@x', 'default')], [['name' => 'default']]);
    $token = $this->tarik()->assertOk()->json('token');

    $this->postJson('/settings/sync/terapkan', ['token' => $token, 'id_mikrotik' => $this->mtLain, 'pelanggan' => ['andi@x']])->assertStatus(410);
  }

  public function test_perubahan_teknis_paket_lama_tertulis_tanpa_ubah_harga(): void
  {
    $p = $this->paket('PAKET-15M', 150000, null, null, ['speed_limit' => '20M/10M']);
    $this->router([$this->secret('andi@x', 'default')], [['name' => 'default'], ['name' => 'paket-15M', 'rate-limit' => '20M/15M', 'remote-address' => 'pool-15M']]);

    $this->terapkan($this->tarik()->assertOk()->json('token'))->assertOk();

    $baris = DB::table('lamtim_pakets')->find($p);
    $this->assertSame(['paket-15M', '20M/15M', 'pool-15M', 150000], [$baris->kode, $baris->speed_limit, $baris->ip_pool, (int) $baris->price]);
  }

  public function test_password_diganti_di_router_ikut_sinkron(): void
  {
    $p = $this->paket('paket-7M', 100000);
    $d = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, null, [
      'idPaket' => $p, 'profileMikrotikUser' => 'paket-7M', 'password' => 'lama', 'serviceMikrotikUser' => 'pppoe', 'idMikrotikUser' => '*' . crc32('andi@x'),
    ]);
    $this->router([$this->secret('andi@x', 'paket-7M', ['password' => 'baru'])], [['name' => 'paket-7M']]);

    $res = $this->tarik()->assertOk();
    $this->assertSame(['data_akun'], $this->item($res->json('pelanggan.items'), 'andi@x')['perubahan']);

    $this->terapkan($res->json('token'), ['pelanggan' => ['andi@x']])->assertOk();
    $this->assertSame('baru', $this->baris($d)->password);
  }

  public function test_tarik_tidak_menulis_db_router_hanya_print_dan_respons_tanpa_password(): void
  {
    $this->paket('P20', 150000);
    PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, null, ['profileMikrotikUser' => 'P20']);
    $this->router(
      [$this->secret('andi@x', 'P20', ['disabled' => 'true']), $this->secret('baru@x', 'paket-25M')],
      [['name' => 'P20'], ['name' => 'paket-25M', 'rate-limit' => '20M/25M']],
      ['/ip/pool/print' => [['name' => 'pool-25M', 'ranges' => '10.25.0.2-10.25.0.254']]]
    );
    $sebelum = $this->hitung();

    $res = $this->tarik()->assertOk();

    $this->assertSame($sebelum, $this->hitung(), 'Tarik tidak boleh menulis DB');
    $this->assertNotEmpty(self::$perintah);
    foreach (self::$perintah as [$endpoint]) {
      $this->assertStringEndsWith('/print', $endpoint);
    }
    $this->assertStringNotContainsString('rahasia123', $res->getContent());
    $this->assertStringNotContainsString('password', $res->getContent());
    $this->assertSame(40, strlen($res->json('token')));
  }

  public function test_tarik_gagal_422_bila_tidak_ada_akun_atau_paket(): void
  {
    $this->routerTiruan($this->mt, ['/ppp/profile/print' => [['name' => 'P20']]]);
    $this->tarik()->assertStatus(422)->assertJsonFragment(['message' => 'Router tidak mengirim data akun PPPoE. Minta teknisi cek izin user API.']);

    $this->routerTiruan($this->mt, []);
    $this->tarik()->assertStatus(422);
  }

  public function test_tarik_kategorisasi_perubahan_paket_pelanggan_orphan_dan_jaringan(): void
  {
    $p7 = $this->paket('PAKET-7M', 100000, null, null, ['speed_limit' => '10M/7M']);
    $p15 = $this->paket('PAKET-15M', 150000, null, null, ['speed_limit' => '20M/10M']);
    $nol = $this->paket('paket-test', 0);
    $this->paket('DUP', 50000, null, 'dup-a');
    $this->paket('dup-b', 50000, null, 'DUP');
    $this->paket('GRATIS-A', 0, $this->katGratis);

    $pindah = PppEventTest::buatPelanggan('Andi', 'andi@x', $this->mt, null, ['profileMikrotikUser' => 'PAKET-7M', 'idPaket' => $p7]);
    DB::table('lamtim_tagihans')->insert(['idUser' => $this->idUserDetail($pindah), 'idPaket' => $p7, 'noTagihan' => 'T-1', 'harga' => 100000, 'ppn' => 0, 'diskon' => 0, 'total' => 100000, 'tglJatuhTempo' => now()->toDateString(), 'bulan' => now()->month, 'tahun' => now()->year]);
    PppEventTest::buatPelanggan('Budi', 'budi@x', $this->mt, null, ['profileMikrotikUser' => 'PAKET-7M', 'idPaket' => $p7]);
    PppEventTest::buatPelanggan('Citra', 'citra@x', $this->mt, null, ['profileMikrotikUser' => 'PAKET-7M', 'idPaket' => $p7]);
    PppEventTest::buatPelanggan('Dodi', 'dodi@x', $this->mt, null, ['profileMikrotikUser' => 'PAKET-7M', 'idPaket' => $p7, 'password' => 'rahasia123', 'serviceMikrotikUser' => 'pppoe', 'idMikrotikUser' => '*' . crc32('dodi@x')]);
    PppEventTest::buatPelanggan('Tes', 'tes@x', $this->mt, null, ['profileMikrotikUser' => 'paket-test', 'idPaket' => $nol, 'password' => 'rahasia123', 'serviceMikrotikUser' => 'pppoe', 'idMikrotikUser' => '*' . crc32('tes@x')]);
    PppEventTest::buatPelanggan('Lain', 'lain@x', $this->mtLain);
    $hilang = PppEventTest::buatPelanggan('Hilang', 'hilang@x', $this->mt);
    DB::table('lamtim_user_details')->insert(['idUser' => $this->idUserDetail($hilang), 'statusTagihan' => 1]);
    DB::table('lamtim_ip_pools')->insert([['name' => 'pool-7M', 'ranges' => '10.7.0.2-10.7.0.9'], ['name' => 'pool-sama', 'ranges' => '1-2']]);
    DB::table('lamtim_address_lists')->insert(['name' => 'ada']);

    $this->router([
      $this->secret('andi@x', 'paket-15M'),                       // pindah paket
      $this->secret('budi@x', 'ISOLIR'),                           // isolir
      $this->secret('citra@x', 'PAKET-7M', ['disabled' => 'true']), // dimatikan
      $this->secret('dodi@x', 'PAKET-7M'),                         // sama
      $this->secret('tes@x', 'paket-test'),                        // paket Rp 0
      $this->secret('baru@x', 'paket-25M'),                        // baru + paket baru
      $this->secret('lain@x', 'PAKET-7M'),                         // dipakai router lain
      $this->secret('nol@x', 'default'),                           // tanpa paket
      $this->secret('amb@x', 'dup'),
    ], [
      ['name' => 'default'], ['name' => 'PAKET-7M', 'rate-limit' => '10M/7M'],
      ['name' => 'paket-15M', 'rate-limit' => '20M/15M', 'remote-address' => 'pool-15M'],
      ['name' => 'paket-test'], ['name' => 'paket-25M', 'rate-limit' => '20M/25M', 'remote-address' => 'pool-25M'],
      ['name' => 'isolir'], ['name' => 'dup'],
    ], [
      '/ip/pool/print' => [
        ['name' => 'pool-25M', 'ranges' => '10.25.0.2-10.25.0.254'],
        ['name' => 'pool-7M', 'ranges' => '10.7.0.2-10.7.0.99'],
        ['name' => 'pool-sama', 'ranges' => '1-2'],
      ],
      '/ip/firewall/address-list/print' => [['list' => 'ada'], ['list' => 'isolir'], ['list' => 'isolir']],
    ]);

    $j = $this->tarik()->assertOk()->json();

    // paket
    $this->assertSame(['paket-25M'], array_column($j['paket']['baru'], 'profile'));
    $this->assertSame(1, $j['paket']['baru'][0]['dipakai']);
    $this->assertSame($this->katUmum, $j['paket']['baru'][0]['kategori_saran_id']);
    $this->assertSame($this->katGratis, $j['kategori']['gratis_id']);
    $this->assertFalse($j['kategori']['akan_buat_umum']);
    $this->assertSame([$p15], array_column($j['paket']['berubah'], 'id'));
    $this->assertSame(['20M/10M', '20M/15M'], $j['paket']['berubah'][0]['perubahan']['speed_limit']);
    $this->assertSame(['PAKET-15M', 'paket-15M'], $j['paket']['berubah'][0]['perubahan']['kode']);
    $this->assertSame([['id' => $nol, 'nama' => 'paket-test', 'dipakai' => 1]], $j['paket']['harga_nol']);
    $this->assertSame('dup', $j['paket']['ambigu'][0]['profile']);
    $this->assertCount(2, $j['paket']['ambigu'][0]['ids']);

    // pelanggan
    $items = $j['pelanggan']['items'];
    $this->assertSame(2, $j['pelanggan']['sama']);
    $a = $this->item($items, 'andi@x');
    $this->assertSame(['pindah_paket'], $a['perubahan']);
    $this->assertTrue($a['tagihan_bulan_ini']);
    $this->assertSame($p7, $a['paket_sekarang']['id']);
    $this->assertSame($p15, $a['paket_baru']['id']);
    $this->assertSame(['isolir'], $this->item($items, 'budi@x')['perubahan']);
    $this->assertSame(['dimatikan'], $this->item($items, 'citra@x')['perubahan']);
    $this->assertSame([], $this->item($items, 'dodi@x'));
    $this->assertSame([], $this->item($items, 'tes@x'));
    $baru = $this->item($items, 'baru@x');
    $this->assertSame('new', $baru['status']);
    $this->assertSame(['baru'], $baru['perubahan']);
    $this->assertTrue($baru['paket_baru']['akan_dibuat']);
    $this->assertTrue($baru['pilih_default']);
    $konflik = $this->item($items, 'lain@x');
    $this->assertTrue($konflik['konflik']);
    $this->assertFalse($konflik['pilih_default']);
    $nol_ = $this->item($items, 'nol@x');
    $this->assertSame(['baru', 'tanpa_paket'], $nol_['perubahan']);
    $this->assertFalse($nol_['pilih_default']);
    $this->assertSame(['hilang@x'], array_column($j['orphan'], 'name'));

    // jaringan
    $this->assertSame([['name' => 'pool-25M', 'ranges' => '10.25.0.2-10.25.0.254']], $j['jaringan']['pool_baru']);
    $this->assertSame([['name' => 'pool-7M', 'ranges_lama' => '10.7.0.2-10.7.0.9', 'ranges_baru' => '10.7.0.2-10.7.0.99']], $j['jaringan']['pool_berubah']);
    $this->assertSame(['isolir'], $j['jaringan']['list_baru']);
  }

  private function idUserDetail(int $idDetail): int
  {
    return (int) DB::table('lamtim_user_mikrotik_details')->where('id', $idDetail)->value('idUser');
  }

  public function test_tarik_peringatan_bila_akun_router_jauh_lebih_sedikit_dari_aplikasi(): void
  {
    for ($i = 0; $i < 6; $i++) {
      PppEventTest::buatPelanggan("P$i", "p$i@x", $this->mt);
    }
    $this->router([$this->secret('p0@x', 'default')], [['name' => 'default']]);

    $peringatan = $this->tarik()->assertOk()->json('peringatan');

    $this->assertStringContainsString('jauh lebih sedikit', implode(' ', $peringatan));
  }

  public function test_terapkan_urutan_paket_baru_dengan_harga_dan_kategori_lalu_pelanggan_memakainya(): void
  {
    $this->router(
      [$this->secret('baru@x', 'paket-25M', ['remote-address' => '10.25.0.5'])],
      [['name' => 'paket-25M', 'rate-limit' => '20M/25M', 'remote-address' => 'pool-25M']],
      ['/ip/pool/print' => [['name' => 'pool-25M', 'ranges' => '10.25.0.2-10.25.0.254']], '/ip/firewall/address-list/print' => [['list' => 'isolir']]]
    );
    $token = $this->tarik()->assertOk()->json('token');

    $res = $this->terapkan($token, [
      'paket' => [['profile' => 'paket-25M', 'harga' => 175000, 'id_kategori' => $this->katUmum]],
      'pool' => ['pool-25M'], 'address_list' => ['isolir'], 'pelanggan' => ['baru@x'],
    ])->assertOk();

    $paket = DB::table('lamtim_pakets')->where('nama', 'paket-25M')->first();
    $this->assertSame(175000, (int) $paket->price);
    $this->assertSame($this->katUmum, (int) $paket->idKategori);
    $this->assertSame('paket-25M', $paket->kode);
    $this->assertSame('20M/25M', $paket->speed_limit);
    $this->assertSame('pool-25M', $paket->ip_pool);
    $detail = DB::table('lamtim_user_mikrotik_details')->where('namaMikrotikUser', 'baru@x')->first();
    $this->assertSame((int) $paket->id, (int) $detail->idPaket);
    $this->assertSame($this->katUmum, (int) $detail->idKategori);
    $this->assertSame('rahasia123', $detail->password);
    $this->assertSame(1, DB::table('lamtim_ip_pools')->where('name', 'pool-25M')->count());
    $this->assertSame(1, DB::table('lamtim_address_lists')->where('name', 'isolir')->count());
    $laporan = $res->json('laporan');
    $this->assertSame(['paket-25M'], $laporan['paket']['dibuat']);
    $this->assertSame(1, $laporan['pelanggan']['created']);
    $this->assertSame(0, $laporan['tanpa_paket_setelah']);
    $this->assertSame(1, $laporan['pool']);
    $this->assertSame(1, $laporan['address_list']);
  }

  public function test_snapshot_dihapus_setelah_sukses(): void
  {
    $this->router([$this->secret('baru@x', 'default')], [['name' => 'default']]);
    $token = $this->tarik()->json('token');

    $this->terapkan($token, ['pelanggan' => ['baru@x']])->assertOk();

    $this->terapkan($token, ['pelanggan' => ['baru@x']])->assertStatus(410);
  }

  public function test_terapkan_ulang_tidak_membuat_data_dobel(): void
  {
    $this->paket('P20', 150000);
    $this->router([$this->secret('a@x', 'P20'), $this->secret('b@x', 'P20')], [['name' => 'P20']]);
    $tokenA = $this->tarik()->json('token');
    $tokenB = $this->tarik()->json('token');

    $this->terapkan($tokenA, ['pelanggan' => ['a@x', 'b@x']])->assertOk()->assertJsonPath('laporan.pelanggan.created', 2);
    $jumlah = $this->hitung();
    // Dua tab dengan data lama yang sama: yang kedua memperbarui, tidak membuat dobel
    $this->terapkan($tokenB, ['pelanggan' => ['a@x', 'b@x']])->assertOk()
      ->assertJsonPath('laporan.pelanggan.created', 0)->assertJsonPath('laporan.pelanggan.updated', 2);

    $this->assertSame($jumlah, $this->hitung());
    $this->assertSame([], $this->tarik()->json('pelanggan.items') ?: []);
  }

  public function test_token_salah_atau_milik_user_lain_410(): void
  {
    $this->router([$this->secret('a@x', 'default')], [['name' => 'default']]);
    $token = $this->tarik()->json('token');

    $this->terapkan(str_repeat('x', 40), ['pelanggan' => ['a@x']])->assertStatus(410)
      ->assertJsonFragment(['message' => 'Data sudah kedaluwarsa, ambil ulang dari router.']);

    $this->actingAs($this->admin('lain@test'));
    $this->terapkan($token, ['pelanggan' => ['a@x']])->assertStatus(410);
    $this->assertSame(0, DB::table('lamtim_user_mikrotik_details')->count());
  }

  public function test_nama_di_luar_snapshot_422(): void
  {
    $this->router([$this->secret('a@x', 'default')], [['name' => 'default']]);
    $token = $this->tarik()->json('token');

    $this->terapkan($token, ['pelanggan' => ['a@x', 'siluman@x']])->assertStatus(422)->assertJsonStructure(['message']);
    $this->terapkan($token, ['pool' => ['pool-gaib']])->assertStatus(422);
    $this->terapkan($token, ['paket' => [['profile' => 'gaib', 'harga' => 1, 'id_kategori' => $this->katUmum]]])->assertStatus(422);
    $this->assertSame(0, DB::table('lamtim_user_mikrotik_details')->count());
  }

  public function test_pelanggan_konflik_tidak_bisa_diterapkan(): void
  {
    PppEventTest::buatPelanggan('Lain', 'lain@x', $this->mtLain);
    $this->router([$this->secret('lain@x', 'default')], [['name' => 'default']]);
    $token = $this->tarik()->json('token');

    $this->terapkan($token, ['pelanggan' => ['lain@x']])->assertStatus(422);
  }

  public function test_paket_baru_rp0_kategori_non_gratis_422_tapi_kategori_gratis_boleh(): void
  {
    $this->router([$this->secret('a@x', 'paket-promo')], [['name' => 'paket-promo']]);
    $token = $this->tarik()->json('token');

    $this->terapkan($token, ['paket' => [['profile' => 'paket-promo', 'harga' => 0, 'id_kategori' => $this->katUmum]]])->assertStatus(422);
    $this->assertSame(0, DB::table('lamtim_pakets')->where('nama', 'paket-promo')->count());

    $this->terapkan($token, ['paket' => [['profile' => 'paket-promo', 'harga' => 0, 'id_kategori' => $this->katGratis]]])->assertOk();
    $this->assertSame(1, DB::table('lamtim_pakets')->where('nama', 'paket-promo')->count());
  }

  public function test_lock_dipegang_admin_lain_409(): void
  {
    $this->router([$this->secret('a@x', 'default')], [['name' => 'default']]);
    $token = $this->tarik()->json('token');
    $lock = Cache::lock("sync:router:{$this->mt}", 120);
    $this->assertTrue($lock->get());

    $this->terapkan($token, ['pelanggan' => ['a@x']])->assertStatus(409)
      ->assertJsonFragment(['message' => 'Sinkron sedang dijalankan admin lain. Coba lagi sebentar.']);
    $this->assertSame(0, DB::table('lamtim_user_mikrotik_details')->count());

    $lock->release();
    $this->terapkan($token, ['pelanggan' => ['a@x']])->assertOk();
  }

  public function test_harga_paket_diubah_sejak_tarik_409(): void
  {
    $p = $this->paket('P20', 150000);
    $this->router([$this->secret('a@x', 'P20')], [['name' => 'p20', 'rate-limit' => '20M/20M']]);
    $token = $this->tarik()->json('token');
    DB::table('lamtim_pakets')->where('id', $p)->update(['price' => '200000']);

    $this->terapkan($token, ['pelanggan' => ['a@x']])->assertStatus(409)
      ->assertJsonFragment(['message' => 'Data paket diubah sejak data diambil. Ambil ulang.']);
    $this->assertSame(0, DB::table('lamtim_user_mikrotik_details')->count());
    $this->assertNull(DB::table('lamtim_pakets')->where('id', $p)->value('speed_limit'));
  }

  public function test_halaman_lama_sync_customers_redirect_ke_halaman_baru(): void
  {
    $this->get('/mikrotik/sync-customers')->assertRedirect(route('settings.sync.index'));
    $this->assertSame(url('/mikrotik/sync-customers'), route('mikrotik.sync-customers'));
  }
}
