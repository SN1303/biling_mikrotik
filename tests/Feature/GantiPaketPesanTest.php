<?php

namespace Tests\Feature;

use App\Services\TagihanService;
use Tests\TestCase;

class GantiPaketPesanTest extends TestCase
{
  private function data(array $o = []): array
  {
    return array_merge([
      'nama' => 'Budi Santoso',
      'julukan' => 'Budi RT3',
      'pppoe' => 'budi-rt3',
      'paketLamaNama' => 'Home 200',
      'paketLamaHarga' => 200000,
      'paketBaruNama' => 'Home 150',
      'paketBaruHarga' => 150000,
      'periodeBerjalan' => 'Desember 2026',
      'tagihanDampak' => 'Rp 200.000 → Rp 150.000',
      'tunggakanLama' => 400000,
      'totalBelum' => 550000,
      'bulanTunggakan' => 'Okt, Nov',
      'mikrotikStatus' => 'ok',
      'petugas' => 'Andi (kolektor)',
      'waktu' => '02/12/2026 14:35',
    ], $o);
  }

  public function test_pesan_dengan_tunggakan_memuat_baris_tunggakan_dan_total()
  {
    $p = TagihanService::pesanGantiPaket($this->data());
    $this->assertStringContainsString('Tunggakan lama (beku): Rp 400.000  (Okt, Nov)', $p);
    $this->assertStringContainsString('Total belum terbayar: Rp 550.000', $p);
  }

  public function test_pesan_tanpa_tunggakan_tidak_memuat_baris_tunggakan()
  {
    $p = TagihanService::pesanGantiPaket($this->data(['tunggakanLama' => 0, 'totalBelum' => 150000]));
    $this->assertStringNotContainsString('Tunggakan lama', $p);
    $this->assertStringNotContainsString('Total belum terbayar', $p);
  }

  public function test_pesan_mikrotik_gagal_memuat_peringatan()
  {
    $p = TagihanService::pesanGantiPaket($this->data(['mikrotikStatus' => 'gagal']));
    $this->assertStringContainsString('GAGAL push profil', $p);
  }

  public function test_pesan_memuat_pppoe_dan_header()
  {
    $p = TagihanService::pesanGantiPaket($this->data());
    $this->assertStringContainsString('PPPoE:', $p);
    $this->assertStringContainsString('🔄 GANTI PAKET', $p);
    $this->assertStringContainsString('Paket: Home 200 (Rp 200.000) → Home 150 (Rp 150.000)', $p);
    $this->assertStringContainsString('Pelanggan: Budi Santoso (Budi RT3)', $p);
  }

  public function test_pesan_tanpa_pppoe_tidak_memuat_baris_pppoe()
  {
    $p = TagihanService::pesanGantiPaket($this->data(['pppoe' => null]));
    $this->assertStringNotContainsString('PPPoE:', $p);
  }
}
