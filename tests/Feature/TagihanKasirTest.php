<?php

namespace Tests\Feature;

use App\Models\Lamtim_transaksi;
use App\Models\User;
use App\Services\TagihanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Validasi input kasir, batal pembayaran tagihan gratis, dan hapus tagihan yang pernah dibayar.
 */
class TagihanKasirTest extends TestCase
{
  use RefreshDatabase;

  private int $pelanggan;
  private int $paket;

  protected function setUp(): void
  {
    parent::setUp();
    $this->assertStringStartsWith('lamtim_biling_test', DB::connection()->getDatabaseName(), 'Tes harus memakai database tes');

    Auth::login(User::create(['name' => 'Kasir', 'email' => 'kasir@test', 'wa' => '1', 'password' => 'x', 'idRole' => 2]));
    $this->pelanggan = User::create(['name' => 'Budi', 'email' => 'budi@test', 'wa' => '2', 'password' => 'x', 'idRole' => 5])->id;
    $kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kategori, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '100000']);
  }

  private function tagihan(int $total = 100000, array $extra = []): int
  {
    return DB::table('lamtim_tagihans')->insertGetId($extra + [
      'idUser' => $this->pelanggan, 'idPaket' => $this->paket, 'noTagihan' => uniqid(),
      'bulan' => 11, 'tahun' => 2026, 'statusBayar' => 0, 'harga' => $total, 'ppn' => 0,
      'diskon' => 0, 'total' => $total, 'terbayar' => 0, 'tglJatuhTempo' => '2026-11-10',
    ]);
  }

  private function bayar(int $id, array $input): array
  {
    return app(TagihanService::class)->bayarTagihan(encrypt($id), Request::create('/', 'POST', $input));
  }

  public function test_metode_gratis_dan_tak_dikenal_ditolak(): void
  {
    $id = $this->tagihan();

    foreach (['gratis', 'cash', 'xyz', ''] as $metode) {
      $this->assertFalse($this->bayar($id, ['metode_bayar' => $metode])['success'], "metode '$metode' harus ditolak");
    }
    $this->assertSame(0, Lamtim_transaksi::count());
  }

  public function test_semua_metode_ui_kasir_diterima(): void
  {
    foreach (['cod', 'transfer', 'qris', 'ewallet'] as $i => $metode) {
      $id = $this->tagihan(100000, ['bulan' => $i + 1]); // bulan beda tiap tagihan (unik per user+periode)
      $this->assertTrue($this->bayar($id, ['metode_bayar' => $metode])['success'], $metode);
    }
  }

  public function test_nominal_nol_negatif_desimal_ditolak_bukan_bayar_penuh(): void
  {
    $id = $this->tagihan();

    foreach (['0', 0, -5000, '1000.5', 'abc'] as $nominal) {
      $this->assertFalse($this->bayar($id, ['metode_bayar' => 'cod', 'nominal_bayar' => $nominal])['success'], "nominal '$nominal'");
      $this->assertFalse($this->bayar($id, ['metode_bayar' => 'cod', 'uang_diterima' => $nominal])['success'], "uang '$nominal'");
    }
    $this->assertSame(0, (int) DB::table('lamtim_tagihans')->find($id)->statusBayar);
    $this->assertSame(0, Lamtim_transaksi::count());
  }

  public function test_keterangan_lebih_dari_255_ditolak(): void
  {
    $id = $this->tagihan();

    $this->assertFalse($this->bayar($id, ['metode_bayar' => 'cod', 'keterangan' => str_repeat('a', 256)])['success']);
    $this->assertTrue($this->bayar($id, ['metode_bayar' => 'cod', 'keterangan' => str_repeat('a', 255)])['success']);
  }

  public function test_nominal_kosong_tetap_bayar_penuh(): void
  {
    $id = $this->tagihan();

    $this->assertTrue($this->bayar($id, ['metode_bayar' => 'cod', 'nominal_bayar' => ''])['success']);
    $this->assertSame(1, (int) DB::table('lamtim_tagihans')->find($id)->statusBayar);
  }

  public function test_batal_tagihan_gratis_ditolak_berdasarkan_total_bukan_metode(): void
  {
    $gratis = $this->tagihan(0, ['statusBayar' => 1, 'metode' => 'transfer']);
    $this->assertFalse(app(TagihanService::class)->batalPembayaran(encrypt($gratis))['success']);

    // total > 0 dengan metode 'gratis' (data kotor) tetap boleh dibatalkan
    $berbayar = $this->tagihan(100000, ['bulan' => 10, 'statusBayar' => 1, 'terbayar' => 100000, 'metode' => 'gratis']);
    $this->assertTrue(app(TagihanService::class)->batalPembayaran(encrypt($berbayar))['success']);
  }

  public function test_hapus_tagihan_dengan_pembayaran_yang_sudah_dibatalkan_ditolak(): void
  {
    $id = $this->tagihan();
    $this->bayar($id, ['metode_bayar' => 'cod']);
    app(TagihanService::class)->batalPembayaran(encrypt($id));
    $this->assertSame(1, Lamtim_transaksi::onlyTrashed()->where('idTagihan', $id)->count());

    $res = app(TagihanService::class)->deleteByEncryptedId(encrypt($id));

    $this->assertFalse($res['success']);
    $this->assertNotNull(DB::table('lamtim_tagihans')->find($id));
    $this->assertSame(1, Lamtim_transaksi::onlyTrashed()->where('idTagihan', $id)->count());
  }

  public function test_hapus_tagihan_tanpa_pembayaran_berhasil(): void
  {
    $id = $this->tagihan();

    $this->assertTrue(app(TagihanService::class)->deleteByEncryptedId(encrypt($id))['success']);
    $this->assertNull(DB::table('lamtim_tagihans')->find($id));
  }
}
