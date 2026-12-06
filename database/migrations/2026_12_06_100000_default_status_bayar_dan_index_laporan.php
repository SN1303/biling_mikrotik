<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  // statusBayar default 1 (lunas) berbahaya: baris yang lupa mengisi kolom ini langsung dianggap lunas.
  // Index untuk laporan pendapatan (tglBayar) & rekap periode (tahun, bulan, statusBayar).
  // Index dibuat hanya jika belum ada, aman dijalankan di database yang sudah berjalan.
  public function up(): void
  {
    // ALTER ... SET DEFAULT hanya mengganti default, tipe/NULL kolom di database live tidak tersentuh
    DB::statement('ALTER TABLE `lamtim_tagihans` ALTER COLUMN `statusBayar` SET DEFAULT 0');

    if (!$this->adaIndex('lamtim_transaksis', 'lamtim_transaksis_tglbayar_index')) {
      Schema::table('lamtim_transaksis', fn ($t) => $t->index('tglBayar', 'lamtim_transaksis_tglbayar_index'));
    }
    if (!$this->adaIndex('lamtim_tagihans', 'lamtim_tagihans_periode_status_index')) {
      Schema::table('lamtim_tagihans', fn ($t) => $t->index(['tahun', 'bulan', 'statusBayar'], 'lamtim_tagihans_periode_status_index'));
    }
  }

  public function down(): void
  {
    if ($this->adaIndex('lamtim_tagihans', 'lamtim_tagihans_periode_status_index')) {
      Schema::table('lamtim_tagihans', fn ($t) => $t->dropIndex('lamtim_tagihans_periode_status_index'));
    }
    if ($this->adaIndex('lamtim_transaksis', 'lamtim_transaksis_tglbayar_index')) {
      Schema::table('lamtim_transaksis', fn ($t) => $t->dropIndex('lamtim_transaksis_tglbayar_index'));
    }
    DB::statement('ALTER TABLE `lamtim_tagihans` ALTER COLUMN `statusBayar` SET DEFAULT 1');
  }

  private function adaIndex(string $tabel, string $nama): bool
  {
    return collect(DB::select("SHOW INDEX FROM `{$tabel}`"))->contains(fn ($i) => $i->Key_name === $nama);
  }
};
