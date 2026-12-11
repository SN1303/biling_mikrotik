<?php

namespace Tests\Feature;

use App\Models\Lamtim_setoran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Rekap Kolektor & setoran: per prosesBy (ID), kolektor hanya melihat miliknya, setoran dicatat Admin/Bendahara. */
class RekapKolektorTest extends TestCase
{
  use RefreshDatabase;

  private User $admin;
  private User $budi;
  private User $ani;

  protected function setUp(): void
  {
    parent::setUp();
    $buat = fn ($nama, $role) => User::create(['name' => $nama, 'email' => "$nama@test", 'wa' => $nama, 'password' => 'x', 'idRole' => $role, 'isActive' => 1]);
    $this->admin = $buat('Admin', 1);
    $this->budi = $buat('Budi', 6);
    $this->ani = $buat('Ani', 6);

    $kategori = DB::table('lamtim_kategoris')->insertGetId(['nama' => 'R', 'description' => '-']);
    $paket = DB::table('lamtim_pakets')->insertGetId(['idKategori' => $kategori, 'kode' => 'P', 'nama' => 'P', 'price' => '100000']);
    $pelanggan = $buat('Pelanggan', 5);
    $tagihan = DB::table('lamtim_tagihans')->insertGetId([
      'idUser' => $pelanggan->id, 'idPaket' => $paket, 'noTagihan' => 'T1', 'bulan' => 12, 'tahun' => 2026,
      'statusBayar' => 1, 'harga' => 100000, 'ppn' => 0, 'diskon' => 0, 'total' => 100000, 'terbayar' => 100000, 'tglJatuhTempo' => '2026-12-10',
    ]);

    $trx = fn ($petugas, $nama, $metode, $total, $tgl = '2026-12-05 10:00:00', $hapus = null) => DB::table('lamtim_transaksis')->insert([
      'idUser' => $pelanggan->id, 'idTagihan' => $tagihan, 'metodeBayar' => $metode, 'tglBayar' => $tgl,
      'prosesBy' => $petugas, 'prosesNama' => $nama, 'total' => $total, 'deleted_at' => $hapus,
    ]);
    // Budi: dua nama berbeda (nama lama sebelum diganti) tetap satu baris karena ID sama
    $trx($this->budi->id, 'Budi Lama', 'cod', 50000);
    $trx($this->budi->id, 'Budi', 'transfer', 30000);
    $trx($this->budi->id, 'Budi', 'cod', 99000, '2026-11-30 23:00:00');     // bulan lain
    $trx($this->budi->id, 'Budi', 'cod', 77000, hapus: '2026-12-06 00:00:00'); // dibatalkan
    $trx($this->budi->id, 'Budi', 'gratis', 0);
    $trx($this->ani->id, 'Ani', 'qris', 20000);
  }

  public function test_admin_melihat_semua_petugas(): void
  {
    $res = $this->actingAs($this->admin)->get(route('tagihan.rekap-kolektor', ['bulan' => 12, 'tahun' => 2026]))->assertOk();
    $rekap = $res->viewData('rekap')->keyBy('id');

    $this->assertCount(2, $rekap);
    $budi = $rekap[$this->budi->id];
    $this->assertSame('Budi', $budi->nama);
    $this->assertEquals(2, $budi->jumlah);
    $this->assertEquals(50000, $budi->tunai);
    $this->assertEquals(30000, $budi->non_tunai);
    $this->assertEquals(80000, $budi->total);
    $this->assertEquals(20000, $rekap[$this->ani->id]->non_tunai);
  }

  public function test_kolektor_hanya_melihat_miliknya(): void
  {
    $res = $this->actingAs($this->ani)->get(route('tagihan.rekap-kolektor', ['bulan' => 12, 'tahun' => 2026, 'petugas' => $this->budi->id]))->assertOk();

    $this->assertSame([$this->ani->id], $res->viewData('rekap')->pluck('id')->map(fn ($v) => (int) $v)->all());
    $this->assertCount(1, $res->viewData('detail'));
    $res->assertDontSee('Budi');
  }

  public function test_setoran_mengurangi_saldo_dan_bisa_dibatalkan(): void
  {
    // Tunai Budi sejak awal: 50rb (Des) + 99rb (Nov); 77rb dibatalkan tidak dihitung
    $this->assertEquals(149000, Lamtim_setoran::saldoPetugas($this->budi->id)->first()->saldo);

    $setor = fn ($jumlah) => $this->actingAs($this->admin)->post(route('tagihan.setoran.simpan'), [
      'idPetugas' => $this->budi->id, 'jumlah' => $jumlah, 'tglSetor' => '2026-12-07',
    ]);
    $setor(150000)->assertSessionHasErrors('jumlah'); // melebihi saldo
    $setor(100000)->assertSessionHas('sukses');
    $this->assertEquals(49000, Lamtim_setoran::saldoPetugas($this->budi->id)->first()->saldo);
    $this->actingAs($this->admin)->get(route('tagihan.rekap-kolektor', ['bulan' => 12, 'tahun' => 2026]))
      ->assertOk()->assertSee('Rp 100.000')->assertSee('Rp 49.000');

    $id = Lamtim_setoran::value('id');
    $this->actingAs($this->admin)->delete(route('tagihan.setoran.batal', $id))->assertSessionHas('sukses');
    $this->assertSoftDeleted('lamtim_setorans', ['id' => $id, 'batalOleh' => 'Admin']);
    $this->assertEquals(149000, Lamtim_setoran::saldoPetugas($this->budi->id)->first()->saldo);
  }

  public function test_kolektor_tidak_bisa_mencatat_setoran_dan_melihat_saldonya_di_dashboard(): void
  {
    $this->actingAs($this->budi)->post(route('tagihan.setoran.simpan'), [
      'idPetugas' => $this->budi->id, 'jumlah' => 1000, 'tglSetor' => '2026-12-07',
    ])->assertForbidden();
    $this->assertDatabaseCount('lamtim_setorans', 0);

    $tagihan = $this->actingAs($this->budi)->get('/')->assertOk()->viewData('tagihan');
    $this->assertEquals(149000, $tagihan['belum_setor']);
  }
}
