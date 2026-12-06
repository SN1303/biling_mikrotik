<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Lamtim_user_mikrotik_details;
use App\Models\User;
use App\Services\GenieAcsService;
use App\Services\GoogleMapsService;
use App\Services\RemoteOntService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

/**
 * Perbaikan temuan review keamanan: kebocoran password PPPoE, scope pelanggan, staf, login,
 * SSRF peta, foto, proxy ONT, ipAman remote, dan hapus kategori.
 */
class KeamananReviewTest extends TestCase
{
  use RefreshDatabase;

  private int $pelanggan;
  private int $kategori;
  private int $paket;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertStringStartsWith('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    $this->withoutMiddleware(VerifyCsrfToken::class);
    config(['cache.default' => 'array']);

    $this->kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $this->kategori, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '100000']);
    $this->pelanggan = User::create(['name' => 'Rizal', 'email' => 'rizal@test', 'wa' => '2', 'password' => 'x', 'idRole' => 5, 'isActive' => 1])->id;
    DB::table('lamtim_user_details')->insert(['idUser' => $this->pelanggan, 'noIdentitas' => '3201999888777']);
    DB::table('lamtim_user_mikrotik_details')->insert([
      'idUser' => $this->pelanggan, 'idPaket' => $this->paket, 'statusIsolir' => 0,
      'namaMikrotikUser' => 'rizal@tji-1', 'password' => 'rahasia-pppoe-123',
    ]);
  }

  private function masukSebagai(int $role, ?string $email = null): User
  {
    $this->flushSession(); // ganti pengguna: sesi lama (hash password pengguna sebelumnya) dibuang
    $u = User::create(['name' => "Staf $role", 'email' => $email ?? "staf$role@test", 'wa' => "9$role", 'password' => 'passwordlama1', 'idRole' => $role, 'isActive' => 1]);
    $this->actingAs($u);
    return $u;
  }

  // ---- 1. password PPPoE / noIdentitas tidak bocor di /user/data/json ----

  public function test_json_pelanggan_tidak_memuat_password_pppoe(): void
  {
    foreach ([1, 3, 4, 6] as $role) {
      $this->masukSebagai($role);
      $res = $this->get('/user/data/json')->assertOk();
      $this->assertStringNotContainsString('rahasia-pppoe-123', $res->getContent(), "role $role");
    }
  }

  public function test_json_pelanggan_sembunyikan_no_identitas_untuk_bendahara_dan_kolektor(): void
  {
    foreach ([3, 6] as $role) {
      $this->masukSebagai($role);
      $this->assertStringNotContainsString('3201999888777', $this->get('/user/data/json')->assertOk()->getContent(), "role $role");
    }
    foreach ([1, 4] as $role) {
      $this->masukSebagai($role);
      $this->assertStringContainsString('3201999888777', $this->get('/user/data/json')->assertOk()->getContent(), "role $role");
    }
  }

  public function test_model_sembunyikan_password_tapi_baca_eksplisit_tetap_jalan(): void
  {
    $m = Lamtim_user_mikrotik_details::where('idUser', $this->pelanggan)->first();
    $this->assertArrayNotHasKey('password', $m->toArray());
    $this->assertStringNotContainsString('rahasia-pppoe-123', $m->toJson());
    $this->assertSame('rahasia-pppoe-123', $m->password);
  }

  // ---- 3. staf ----

  public function test_staf_baru_telegram_tanpa_password_dan_teks_admin_benar(): void
  {
    $this->masukSebagai(1);
    $pesan = null;
    $this->mock(TelegramService::class, function ($m) use (&$pesan) {
      $m->shouldReceive('kirim')->once()->andReturnUsing(function ($teks) use (&$pesan) {
        $pesan = $teks;
        return true;
      });
    });

    $this->postJson('/staff', ['name' => 'Budi', 'email' => 'budi@test', 'wa' => '081', 'idRole' => 2, 'password' => 'RahasiaBaru-99'])
      ->assertCreated();

    $this->assertStringNotContainsString('RahasiaBaru-99', $pesan);
    $this->assertStringContainsString('diberikan langsung oleh Super Admin', $pesan);
    $this->assertStringNotContainsString('Manajemen Staf', $pesan);
  }

  public function test_reset_password_memutar_remember_token(): void
  {
    $this->masukSebagai(1);
    $target = User::create(['name' => 'T', 'email' => 't@test', 'wa' => '1', 'password' => 'x', 'idRole' => 4, 'isActive' => 1, 'remember_token' => 'tokenlama']);

    $this->postJson("/staff/{$target->id}/reset-password", ['password' => 'PasswordBaru-1'])->assertOk();

    $this->assertNotSame('tokenlama', $target->fresh()->remember_token);
    $this->assertNotEmpty($target->fresh()->remember_token);
  }

  public function test_update_staf_dengan_password_memutar_remember_token(): void
  {
    $this->masukSebagai(1);
    $target = User::create(['name' => 'T', 'email' => 't@test', 'wa' => '1', 'password' => 'x', 'idRole' => 4, 'isActive' => 1, 'remember_token' => 'tokenlama']);

    $this->postJson("/staff/{$target->id}/update", [
      'name' => 'T', 'email' => 't@test', 'wa' => '1', 'idRole' => 4, 'isActive' => 1, 'password' => 'PasswordBaru-1',
    ])->assertOk();

    $this->assertNotSame('tokenlama', $target->fresh()->remember_token);
  }

  public function test_authenticate_session_aktif_di_grup_web(): void
  {
    $web = app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'];
    $this->assertContains(\Illuminate\Session\Middleware\AuthenticateSession::class, $web);
  }

  public function test_sesi_mati_setelah_password_diubah(): void
  {
    $u = User::create(['name' => 'SA', 'email' => 'sa@test', 'wa' => '1', 'password' => 'PasswordLama-1', 'idRole' => 1, 'isActive' => 1]);
    $this->post('/auth/proses-login', ['email' => 'sa@test', 'password' => 'PasswordLama-1'])->assertRedirect();
    $this->getJson('/staff/json')->assertOk();

    // password diganti dari tempat lain (mis. reset oleh Super Admin lain)
    DB::table('users')->where('id', $u->id)->update(['password' => bcrypt('PasswordBaru-1')]);

    $this->app['auth']->forgetGuards(); // permintaan baru = guard baru (tes memakai satu instance app)
    $this->getJson('/staff/json')->assertUnauthorized();
  }

  // ---- 4. login: batas per email, tidak mengunci email lain dari IP yang sama ----

  public function test_login_dibatasi_per_email_tanpa_mengunci_staf_lain(): void
  {
    // Di balik proxy semua staf ber-IP sama: email lain tidak boleh ikut terkunci
    $server = ['REMOTE_ADDR' => '203.0.113.9'];
    for ($i = 1; $i <= 5; $i++) {
      $this->withServerVariables($server)->post('/auth/proses-login', ['email' => 'target@test.id', 'password' => 'salah']);
    }
    $this->withServerVariables($server)->post('/auth/proses-login', ['email' => 'target@test.id', 'password' => 'salah']);
    $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));

    $this->withServerVariables($server)->post('/auth/proses-login', ['email' => 'staf.lain@test.id', 'password' => 'salah']);
    $this->assertStringContainsString('Email atau password salah', session('errors')->first('email'));
  }

  // ---- 5. SSRF Google Maps + URL peta ----

  public function test_host_google_maps_diizinkan_hanya_untuk_google(): void
  {
    $cek = new \ReflectionMethod(GoogleMapsService::class, 'hostDiizinkan');
    $cek->setAccessible(true);
    $boleh = fn(string $u) => $cek->invoke(null, $u);

    foreach (['https://maps.app.goo.gl/abc', 'https://goo.gl/maps/x', 'https://www.google.com/maps?q=1', 'https://google.com/maps', 'https://maps.google.com/x', 'http://www.google.com/maps', 'https://accounts.google.com/x', 'https://www.google.co.id/maps?q=1', 'https://maps.google.co.id/x'] as $u) {
      $this->assertTrue($boleh($u), $u);
    }
    foreach ([
      'http://169.254.169.254/latest/meta-data', 'http://127.0.0.1/', 'http://localhost/', 'https://evil.com/google.com',
      'https://google.com.evil.com/', 'https://evilgoogle.com/', 'https://google.co.id.evil.com/', 'https://evilgoogle.co.id/', 'https://google.com@evil.com/', 'ftp://maps.google.com/x',
      'file:///etc/passwd', 'gopher://maps.google.com/', 'https://maps.google.com:8080/x', 'javascript:alert(1)',
    ] as $u) {
      $this->assertFalse($boleh($u), $u);
    }
  }

  public function test_koordinat_dari_url_non_google_tidak_memicu_request(): void
  {
    Http::fake();
    $hasil = GoogleMapsService::extractCoordinates('http://169.254.169.254/latest/meta-data/');
    $this->assertNull($hasil['lat']);
  }

  public function test_store_pelanggan_menolak_google_map_url_bukan_http(): void
  {
    $this->masukSebagai(1);
    $this->post('/user', ['google_map_url' => 'javascript:alert(1)'])->assertSessionHasErrors('google_map_url');
  }

  public function test_json_tautan_peta_hanya_http_dan_ada_rel(): void
  {
    $this->masukSebagai(1);
    DB::table('lamtim_user_details')->where('idUser', $this->pelanggan)->update(['googleMap' => 'javascript:alert(1)']);
    $this->assertStringNotContainsString('javascript:alert', $this->get('/user/data/json')->json('data.0.googleMap'));

    DB::table('lamtim_user_details')->where('idUser', $this->pelanggan)->update(['googleMap' => 'https://maps.app.goo.gl/abc']);
    $isi = $this->get('/user/data/json')->json('data.0.googleMap');
    $this->assertStringContainsString('noopener noreferrer', $isi);
    $this->assertStringContainsString('https://maps.app.goo.gl/abc', $isi);
  }

  // ---- 6. finder dibatasi ke pelanggan (idRole 5) ----

  public function test_edit_foto_destroy_mapping_menolak_bukan_pelanggan(): void
  {
    $admin = $this->masukSebagai(1);
    $idStaf = encrypt($admin->id);

    $this->get("/user/$idStaf/edit")->assertNotFound();
    $this->get("/user/$idStaf/foto")->assertNotFound();
    $this->get("/user/edit/mapping/$idStaf")->assertNotFound();
    $this->deleteJson("/user/$idStaf")->assertNotFound();
    $this->assertNotNull(User::find($admin->id));
  }

  public function test_id_rusak_jadi_404_bukan_500(): void
  {
    $this->masukSebagai(1);
    $this->get('/user/ngawur/edit')->assertNotFound();
    $this->get('/user/ngawur/foto')->assertNotFound();
    $this->get('/user/edit/mapping/ngawur')->assertNotFound();
  }

  public function test_update_menolak_akun_staf_dan_password_tidak_berubah(): void
  {
    $admin = $this->masukSebagai(1);
    $hash = $admin->password;
    $this->post('/user/' . encrypt($admin->id), [
      'nama' => 'X', 'status_user' => 1, 'wa' => '1', 'status_isolir' => 0, 'tgl_daftar' => '2026-01-01', 'jatuh_tempo' => '2026-02-01',
      'status_ppn' => 0, 'status_tagihan' => 1, 'jenis_bayar' => 1, 'jenis_kelamin' => 'L', 'jenis_identitas' => 'KTP', 'password' => 'diambil-alih-1',
    ])->assertNotFound();
    $this->assertSame($hash, $admin->fresh()->password);
  }

  // ---- 7. FotoController ----

  public function test_foto_upload_menolak_id_bukan_pelanggan(): void
  {
    $admin = $this->masukSebagai(1);
    $this->postJson('/foto/upload', ['idUser' => encrypt($admin->id), 'fotos' => [\Illuminate\Http\UploadedFile::fake()->image('a.jpg')]])
      ->assertNotFound();
    $this->assertDatabaseCount('lamtim_fotos', 0);
  }

  public function test_foto_upload_validasi_gagal_pesan_tidak_500(): void
  {
    $this->masukSebagai(1);
    $res = $this->postJson('/foto/upload', ['idUser' => encrypt($this->pelanggan)]);
    $res->assertStatus(400);
    $this->assertStringStartsWith('Validasi gagal', $res->json('message'));
  }

  public function test_foto_upload_error_server_pesan_generik(): void
  {
    $this->masukSebagai(1);
    \Illuminate\Support\Facades\Storage::shouldReceive('disk')->andThrow(new \RuntimeException('rahasia-internal-path'));
    $res = $this->postJson('/foto/upload', ['idUser' => encrypt($this->pelanggan), 'fotos' => [\Illuminate\Http\UploadedFile::fake()->image('a.jpg')]]);
    $this->assertStringNotContainsString('rahasia-internal-path', $res->getContent());
  }

  public function test_foto_disimpan_privat_dan_hanya_dibuka_staf_login(): void
  {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Storage::fake('public');
    $this->masukSebagai(1);
    $this->postJson('/foto/upload', ['idUser' => encrypt($this->pelanggan), 'fotos' => [\Illuminate\Http\UploadedFile::fake()->image('a.jpg')]])
      ->assertSuccessful();
    $foto = \App\Models\Lamtim_foto::firstOrFail();

    \Illuminate\Support\Facades\Storage::disk('local')->assertExists($foto->foto);
    \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($foto->foto);
    $this->get(route('foto.lihat', encrypt($foto->id)))->assertOk();

    \Illuminate\Support\Facades\Auth::logout();
    $this->get(route('foto.lihat', encrypt($foto->id)))->assertRedirect();
  }

  public function test_foto_lama_di_disk_public_tetap_terbaca_dan_bisa_dipindah(): void
  {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Storage::fake('public');
    $path = 'fotos/user/' . $this->pelanggan . '/lama.jpg';
    \Illuminate\Support\Facades\Storage::disk('public')->put($path, 'isi');
    $foto = \App\Models\Lamtim_foto::create(['idPelanggan' => $this->pelanggan, 'idJenis' => 1, 'foto' => $path, 'extensi' => 'jpg']);

    $this->masukSebagai(1);
    $this->get(route('foto.lihat', encrypt($foto->id)))->assertOk();

    $this->artisan('foto:pindah-privat')->assertSuccessful();
    \Illuminate\Support\Facades\Storage::disk('local')->assertExists($path);
    \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($path);
  }

  public function test_hapus_foto_menolak_foto_bukan_pelanggan_dan_path_asing(): void
  {
    \Illuminate\Support\Facades\Storage::fake('local');
    \Illuminate\Support\Facades\Storage::fake('public');
    $admin = $this->masukSebagai(1);
    $bukanPelanggan = \App\Models\Lamtim_foto::create(['idPelanggan' => $admin->id, 'idJenis' => 1, 'foto' => 'fotos/user/x/a.jpg', 'extensi' => 'jpg']);
    $this->deleteJson('/foto/' . encrypt($bukanPelanggan->id))->assertNotFound();
    $this->assertDatabaseHas('lamtim_fotos', ['id' => $bukanPelanggan->id]);

    \Illuminate\Support\Facades\Storage::disk('public')->put('rahasia.txt', 'x');
    $asing = \App\Models\Lamtim_foto::create(['idPelanggan' => $this->pelanggan, 'idJenis' => 1, 'foto' => 'rahasia.txt', 'extensi' => 'txt']);
    $this->deleteJson('/foto/' . encrypt($asing->id))->assertSuccessful();
    \Illuminate\Support\Facades\Storage::disk('public')->assertExists('rahasia.txt');
  }

  public function test_trust_hosts_mengizinkan_host_remote_ont_dan_laporan_mikrotik(): void
  {
    config([
      'app.url' => 'https://billing.contoh.id',
      'services.genieacs.remote_host' => 'ont.contoh.id',
      'services.ppp_notif.url' => 'http://10.0.0.5:8080',
      'app.trusted_hosts' => 'cadangan.contoh.id, ',
    ]);
    $hosts = (new \App\Http\Middleware\TrustHosts(app()))->hosts();
    $cocok = fn(string $h) => collect($hosts)->contains(fn($p) => preg_match('{' . $p . '}i', $h));

    foreach (['billing.contoh.id', 'ont.contoh.id', '10.0.0.5', 'cadangan.contoh.id'] as $h) {
      $this->assertTrue($cocok($h), $h);
    }
    foreach (['evil.com', 'ont.contoh.id.evil.com', '10.0.0.55'] as $h) {
      $this->assertFalse($cocok($h), $h);
    }
  }

  // ---- 8. proxy ONT: cookie billing tidak diteruskan ----

  private function sesiProxy(): string
  {
    config(['services.genieacs.url' => 'http://acs.test:7557', 'services.genieacs.remote_host' => 'ont.test']);
    $staf = User::create(['name' => 'Teknisi', 'email' => 'tek@test', 'wa' => '1', 'password' => 'x', 'idRole' => 4, 'isActive' => 1]);
    Session::getHandler()->write(RemoteOntServiceTest::SID, 'x');
    Http::fake(['acs.test:7557/devices/*' => Http::response([RemoteOntServiceTest::deviceDenganIp('10.1.1.5')])]);
    $ont = app(GenieAcsService::class)->devices([])[0];
    $tiket = app(RemoteOntService::class)->buatTiket($staf, RemoteOntServiceTest::SID, $ont);
    return Crypt::encryptString(app(RemoteOntService::class)->tukarTiket($tiket));
  }

  public function test_proxy_tidak_meneruskan_cookie_sesi_billing(): void
  {
    $cookie = $this->sesiProxy();
    Http::fake(['http://10.1.1.5/*' => Http::response('ok', 200, ['Set-Cookie' => 'SID=abc; Path=/'])]);
    $nama = config('session.cookie');

    $this->call('GET', 'http://ont.test/index.asp', [], ['ont_remote' => $cookie], [],
      ['HTTP_COOKIE' => "ont_remote=$cookie; $nama=sesi-rahasia; XSRF-TOKEN=xsrf; remember_web_abc=ingat; SID=abc"])->assertOk();

    Http::assertSent(function (Request $r) {
      return $r->url() === 'http://10.1.1.5/index.asp' && $r->header('Cookie') === ['SID=abc'];
    });
  }

  public function test_proxy_buang_set_cookie_billing_dari_ont(): void
  {
    $cookie = $this->sesiProxy();
    $nama = config('session.cookie');
    Http::fake(['http://10.1.1.5/*' => Http::response('ok', 200, ['Set-Cookie' => [
      "$nama=jahat; Path=/", 'XSRF-TOKEN=jahat; Path=/', 'remember_web_x=jahat; Path=/', 'SID=abc; Path=/',
    ]])]);

    $res = $this->call('GET', 'http://ont.test/', [], ['ont_remote' => $cookie], [], ['HTTP_COOKIE' => "ont_remote=$cookie"]);

    $namaCookie = collect($res->headers->getCookies())->map(fn($c) => $c->getName())->all();
    $this->assertContains('SID', $namaCookie);
    $this->assertNotContains($nama, $namaCookie);
    $this->assertNotContains('XSRF-TOKEN', $namaCookie);
    $this->assertNotContains('remember_web_x', $namaCookie);
  }

  public function test_proxy_tolak_body_terlalu_besar(): void
  {
    $cookie = $this->sesiProxy();
    Http::fake(['http://10.1.1.5/*' => Http::response('ok')]);

    $this->call('POST', 'http://ont.test/upload.cgi', [], ['ont_remote' => $cookie], [],
      ['HTTP_COOKIE' => "ont_remote=$cookie", 'CONTENT_LENGTH' => 9 * 1024 * 1024, 'CONTENT_TYPE' => 'application/octet-stream'], 'x')
      ->assertStatus(413);
    Http::assertNothingSent();
  }

  // ---- 9. ipAman remote ----

  private function buatTiketKe(string $ip): string
  {
    $staf = User::create(['name' => 'Teknisi', 'email' => 'tek' . uniqid() . '@test', 'wa' => '1', 'password' => 'x', 'idRole' => 4, 'isActive' => 1]);
    return app(RemoteOntService::class)->buatTiket($staf, 'sesi', ['id' => 'dev', 'ip' => $ip]);
  }

  public function test_ip_remote_loopback_dan_link_local_ditolak(): void
  {
    foreach (['127.0.0.1', '127.5.5.5', '169.254.169.254', '0.0.0.0'] as $ip) {
      try {
        $this->buatTiketKe($ip);
        $this->fail("$ip seharusnya ditolak");
      } catch (\DomainException) {
        $this->assertTrue(true);
      }
    }
  }

  public function test_ip_router_mikrotik_dan_genieacs_ditolak(): void
  {
    config(['services.genieacs.url' => 'http://10.9.9.9:7557']);
    DB::table('lamtim_mikrotiks')->insert(['nama' => 'RB', 'kode' => 'RB1', 'username' => 'admin', 'password' => null, 'ip' => '10.20.30.40', 'port' => '8728', 'isActive' => 1]);
    Cache::forget('ont-remote:ip-terlarang');

    foreach (['10.20.30.40', '10.9.9.9'] as $ip) {
      try {
        $this->buatTiketKe($ip);
        $this->fail("$ip seharusnya ditolak");
      } catch (\DomainException) {
        $this->assertTrue(true);
      }
    }
    $this->assertNotEmpty($this->buatTiketKe('10.1.1.5'));
  }

  public function test_remote_cidr_membatasi_ip(): void
  {
    config(['services.genieacs.remote_cidr' => '10.1.1.0/24, 100.64.0.0/10']);
    $this->assertNotEmpty($this->buatTiketKe('10.1.1.77'));
    $this->assertNotEmpty($this->buatTiketKe('100.80.1.1'));
    $this->expectException(\DomainException::class);
    $this->buatTiketKe('10.2.2.2');
  }

  public function test_umur_sesi_remote_mutlak_walau_ip_diperbarui(): void
  {
    config(['services.genieacs.url' => 'http://acs.test:7557']);
    $staf = User::create(['name' => 'T', 'email' => 'umur@test', 'wa' => '1', 'password' => 'x', 'idRole' => 4, 'isActive' => 1]);
    Session::getHandler()->write('sesi-umur', 'x');
    $tiket = app(RemoteOntService::class)->buatTiket($staf, 'sesi-umur', ['id' => 'dev', 'ip' => '10.1.1.5']);
    $id = app(RemoteOntService::class)->tukarTiket($tiket);

    $data = Cache::get("ont-remote:$id");
    $this->assertArrayHasKey('dibuat', $data);
    $data['dibuat'] = now()->timestamp - 7201; // sudah lewat 2 jam
    $data['cek'] = now()->timestamp;           // refresh IP baru saja terjadi
    Cache::put("ont-remote:$id", $data, 3600);

    $this->assertNull(app(RemoteOntService::class)->sesi($id));
    $this->assertNull(Cache::get("ont-remote:$id"));
  }

  // ---- 16. hapus kategori ----

  public function test_hapus_kategori_ditolak_bila_dipakai_paket(): void
  {
    $this->masukSebagai(1);
    $res = $this->deleteJson('/kategori/' . encrypt($this->kategori));
    $res->assertStatus(400);
    $this->assertStringContainsString('masih dipakai oleh paket', $res->json('message'));
    $this->assertDatabaseHas('lamtim_kategoris', ['id' => $this->kategori]);
  }

  public function test_hapus_kategori_kosong_berhasil(): void
  {
    $this->masukSebagai(1);
    $kosong = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Kosong', 'description' => '-']);
    $this->deleteJson('/kategori/' . encrypt($kosong))->assertOk();
    $this->assertDatabaseMissing('lamtim_kategoris', ['id' => $kosong]);
  }
}
