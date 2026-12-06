<?php

namespace Tests\Feature;

use App\Http\Controllers\Master\PaketController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Validasi PaketController: harga bulat >= 0, kategori harus ada, kode unik.
 */
class PaketValidasiTest extends TestCase
{
  use RefreshDatabase;

  private int $kategori;
  private int $paket;

  protected function setUp(): void
  {
    parent::setUp();
    $this->kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'Rumahan', 'description' => '-']);
    $this->paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $this->kategori, 'kode' => 'P10', 'nama' => '10 Mbps', 'price' => '100000']);
  }

  private function input(array $o = []): array
  {
    return $o + ['idKategori' => $this->kategori, 'kode' => 'P20', 'nama' => '20 Mbps', 'price' => 200000, 'description' => '-', 'isActive' => 1];
  }

  private function galat(callable $fn): array
  {
    try {
      $fn();
    } catch (ValidationException $e) {
      return array_keys($e->errors());
    }
    return [];
  }

  public function test_store_menolak_harga_negatif_desimal_kategori_tak_ada_dan_kode_ganda(): void
  {
    $c = app(PaketController::class);
    $store = fn(array $o) => $this->galat(fn() => $c->store(Request::create('/', 'POST', $this->input($o))));

    $this->assertContains('price', $store(['price' => -1]));
    $this->assertContains('price', $store(['price' => '1000.5']));
    $this->assertContains('idKategori', $store(['idKategori' => 9999]));
    $this->assertContains('kode', $store(['kode' => 'P10']));
    $this->assertSame([], $store([]));
  }

  public function test_update_boleh_kode_sendiri_tapi_tidak_kode_paket_lain(): void
  {
    DB::table('lamtim_pakets')->insert(['idKategori' => $this->kategori, 'kode' => 'P30', 'nama' => '30 Mbps', 'price' => '300000']);
    $c = app(PaketController::class);
    $update = fn(array $o) => $this->galat(fn() => $c->update(Request::create('/', 'PUT', $this->input($o)), encrypt($this->paket)));

    $this->assertSame([], $update(['kode' => 'P10']));
    $this->assertContains('kode', $update(['kode' => 'P30']));
    $this->assertContains('price', $update(['kode' => 'P10', 'price' => -5]));
    $this->assertSame([], $update(['kode' => 'P10', 'price' => 0]));
  }
}
