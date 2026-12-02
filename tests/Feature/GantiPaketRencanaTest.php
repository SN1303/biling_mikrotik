<?php

namespace Tests\Feature;

use App\Services\TagihanService;
use Tests\TestCase;

/**
 * Fungsi murni keputusan tagihan bulan berjalan saat ganti paket (tanpa DB).
 */
class GantiPaketRencanaTest extends TestCase
{
  public function test_tagihan_tidak_ada_mengembalikan_null(): void
  {
    $this->assertNull(TagihanService::rencanaGantiTagihan(null, 0, 150000, 0, 0));
  }

  public function test_tagihan_lunas_mengembalikan_null(): void
  {
    $this->assertNull(TagihanService::rencanaGantiTagihan(1, 150000, 150000, 0, 0));
  }

  public function test_belum_bayar_tanpa_ppn(): void
  {
    $r = TagihanService::rencanaGantiTagihan(0, 0, 150000, 0, 0);
    $this->assertEquals(150000, $r['total']);
    $this->assertEquals(0, $r['ppn']);
    $this->assertSame(0, $r['statusBayar']);
    $this->assertFalse($r['lunasKarenaCicilan']);
  }

  public function test_dengan_ppn_11(): void
  {
    $r = TagihanService::rencanaGantiTagihan(0, 0, 150000, 0, 11);
    $this->assertEquals(16500, $r['ppn']);
    $this->assertEquals(166500, $r['total']);
  }

  public function test_dengan_diskon(): void
  {
    $r = TagihanService::rencanaGantiTagihan(0, 0, 150000, 50000, 11);
    $this->assertEquals(11000, $r['ppn']);
    $this->assertEquals(111000, $r['total']);
  }

  public function test_cicilan_menutup_total_jadi_lunas(): void
  {
    $r = TagihanService::rencanaGantiTagihan(0, 200000, 150000, 0, 0);
    $this->assertSame(1, $r['statusBayar']);
    $this->assertTrue($r['lunasKarenaCicilan']);
  }

  public function test_cicilan_sebagian_tetap_belum_lunas(): void
  {
    $r = TagihanService::rencanaGantiTagihan(0, 100000, 150000, 0, 0);
    $this->assertSame(0, $r['statusBayar']);
    $this->assertFalse($r['lunasKarenaCicilan']);
  }
}
