<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\TagihanRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BayarDimukaTest extends TestCase
{
  use RefreshDatabase;

  private int $paket;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertStringStartsWith('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');
    Carbon::setTestNow('2026-12-15 10:00:00');

    $kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kategori, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '100000']);
  }

  protected function tearDown(): void
  {
    Carbon::setTestNow();
    parent::tearDown();
  }

  private function pelanggan(string $nama, array $detail = [], array $mikrotik = []): int
  {
    $id = User::create(['name' => $nama, 'email' => strtolower($nama) . '@test', 'wa' => '0812' . strlen($nama), 'password' => 'x', 'idRole' => 5, 'isActive' => 1])->id;
    DB::table('lamtim_user_details')->insert($detail + ['idUser' => $id, 'statusTagihan' => 1, 'tglJatuhTempo' => '2026-01-05']);
    DB::table('lamtim_user_mikrotik_details')->insert($mikrotik + ['idUser' => $id, 'idPaket' => $this->paket, 'statusIsolir' => 0]);
    return $id;
  }

  private function tagihan(int $idUser, int $bulan, int $tahun, int $statusBayar): void
  {
    DB::table('lamtim_tagihans')->insert([
      'idUser' => $idUser, 'idPaket' => $this->paket, 'noTagihan' => "T-$idUser-$bulan$tahun", 'bulan' => $bulan, 'tahun' => $tahun,
      'statusBayar' => $statusBayar, 'harga' => 100000, 'ppn' => 0, 'diskon' => 0, 'total' => 100000,
      'terbayar' => $statusBayar ? 100000 : 0, 'tglJatuhTempo' => "$tahun-$bulan-05",
    ]);
  }

  private function kasir(int $role = 6): User
  {
    $kasir = User::create(['name' => 'Kasir', 'email' => "kasir$role@test", 'wa' => '1', 'password' => 'x', 'idRole' => $role, 'isActive' => 1]);
    $this->actingAs($kasir);
    return $kasir;
  }

  private function pratinjau(int $idUser, int $jumlah)
  {
    return $this->getJson(route('tagihan.bayar-dimuka.pratinjau', ['id' => encrypt($idUser), 'jumlah' => $jumlah]));
  }

  /** Alur kasir: pratinjau dulu, lalu kirim total yang dilihat */
  private function bayar(int $idUser, array $data = [])
  {
    $jumlah = $data['jumlah_bulan'] ?? 3;
    $total = $data['total'] ?? ($this->pratinjau($idUser, $jumlah)->json('data.total') ?? 1);

    return $this->postJson(route('tagihan.bayar-dimuka'), $data + [
      'id' => encrypt($idUser), 'jumlah_bulan' => $jumlah, 'total' => $total, 'metode_bayar' => 'cod', 'request_token' => uniqid(),
    ]);
  }

  public function test_bayar_dimuka_membuat_bulan_berikutnya_lunas_dan_generate_melewatinya(): void
  {
    $andi = $this->pelanggan('Andi');
    $this->tagihan($andi, 12, 2026, 1);
    $this->kasir();

    $this->bayar($andi)->assertOk()->assertJson(['success' => true, 'data' => ['jumlah_bulan' => 3, 'total' => 300000]]);

    $baru = DB::table('lamtim_tagihans')->where('idUser', $andi)->where('aksi', 'Bayar Dimuka')->orderBy('tahun')->orderBy('bulan')->get();
    $this->assertSame([[1, 2027], [2, 2027], [3, 2027]], $baru->map(fn ($t) => [(int) $t->bulan, (int) $t->tahun])->all());
    $this->assertTrue($baru->every(fn ($t) => (int) $t->statusBayar === 1 && (int) $t->terbayar === 100000 && $t->metode === 'cod'));
    $this->assertSame('2027-02-05', (string) $baru[1]->tglJatuhTempo);
    $this->assertSame(3, DB::table('lamtim_transaksis')->where('idUser', $andi)->where('total', 100000)->count());

    // Generate Februari 2027: tagihan Andi sudah ada (lunas), jadi dilewati
    Carbon::setTestNow('2027-02-01 00:10:00');
    $hasil = app(TagihanRepository::class)->generateTagihanBulananRepo();
    $this->assertSame(0, $hasil['inserted']);
    $this->assertSame(1, $hasil['skipped']);
  }

  public function test_tanpa_tagihan_bulan_ini_mulai_dari_bulan_berjalan(): void
  {
    $budi = $this->pelanggan('Budi');
    $this->kasir();

    $this->bayar($budi, ['jumlah_bulan' => 2])->assertJson(['success' => true, 'data' => ['periode_teks' => 'Des 2026 – Jan 2027']]);
  }

  public function test_diskon_dan_ppn_dihitung_sama_dengan_generate(): void
  {
    $citra = $this->pelanggan('Citra', ['statusPpn' => 1], ['diskon' => 10000]);
    $this->kasir();

    // (100.000 - 10.000) + PPN 11% = 99.900
    $this->bayar($citra, ['jumlah_bulan' => 1])->assertJson(['success' => true, 'data' => ['total' => 99900]]);
    $t = DB::table('lamtim_tagihans')->where('idUser', $citra)->first();
    $this->assertSame([10000, 9900, 99900], [(int) $t->diskon, (int) $t->ppn, (int) $t->total]);
  }

  public function test_ditolak_bila_masih_ada_tunggakan(): void
  {
    $dedi = $this->pelanggan('Dedi');
    $this->tagihan($dedi, 11, 2026, 0);
    $this->kasir();

    $this->bayar($dedi)->assertJson(['success' => false]);
    $this->assertSame(1, DB::table('lamtim_tagihans')->where('idUser', $dedi)->count());
  }

  public function test_ditolak_bila_pelanggan_diisolir(): void
  {
    $joko = $this->pelanggan('Joko', [], ['statusIsolir' => 1]);
    $this->kasir();

    $this->bayar($joko, ['total' => 300000])->assertJson(['success' => false]);
    $this->assertSame(0, DB::table('lamtim_tagihans')->where('idUser', $joko)->count());
  }

  public function test_ditolak_bila_nominal_berubah_sejak_pratinjau(): void
  {
    $kiki = $this->pelanggan('Kiki');
    $this->kasir();

    $total = $this->pratinjau($kiki, 2)->json('data.total');
    DB::table('lamtim_pakets')->where('id', $this->paket)->update(['price' => '150000']);

    $this->bayar($kiki, ['jumlah_bulan' => 2, 'total' => $total])->assertJson(['success' => false]);
    $this->assertSame(0, DB::table('lamtim_tagihans')->where('idUser', $kiki)->count());
  }

  public function test_maksimal_12_bulan(): void
  {
    $eka = $this->pelanggan('Eka');
    $this->kasir();

    $this->bayar($eka, ['jumlah_bulan' => 13])->assertJson(['success' => false]);
    $this->assertSame(0, DB::table('lamtim_tagihans')->where('idUser', $eka)->count());
  }

  public function test_klik_ganda_tidak_membuat_tagihan_dua_kali(): void
  {
    $fani = $this->pelanggan('Fani');
    $this->kasir();

    $data = ['jumlah_bulan' => 2, 'request_token' => 'token-sama'];
    $this->bayar($fani, $data)->assertJson(['success' => true]);
    $this->bayar($fani, $data)->assertJson(['success' => false]);
    $this->assertSame(2, DB::table('lamtim_tagihans')->where('idUser', $fani)->count());
  }

  public function test_pratinjau_tidak_menyimpan_dan_cari_menandai_tunggakan(): void
  {
    $gita = $this->pelanggan('Gita');
    $hadi = $this->pelanggan('Hadiah');
    $this->tagihan($hadi, 12, 2026, 0);
    $this->kasir();

    $this->pratinjau($gita, 3)
      ->assertJson(['success' => true, 'data' => ['jumlah_bulan' => 3, 'total' => 300000]]);
    $this->assertSame(0, DB::table('lamtim_tagihans')->where('idUser', $gita)->count());

    $hasil = $this->getJson(route('tagihan.bayar-dimuka.cari') . '?q=ha')->assertOk()->json('data');
    $this->assertSame(['Hadiah'], array_column($hasil, 'nama'));
    $this->assertSame(1, $hasil[0]['tunggakan']);
    $this->assertSame($hadi, decrypt($hasil[0]['id']));
  }

  public function test_teknisi_tidak_boleh(): void
  {
    $ika = $this->pelanggan('Ika');
    $this->kasir(4);

    $this->bayar($ika)->assertForbidden();
  }
}
