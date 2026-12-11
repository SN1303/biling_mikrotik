<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  // Setoran tunai petugas ke bendahara. Saldo belum disetor = tunai (cod) diterima - setoran.
  // Setoran yang dibatalkan disimpan (deleted_at + batalOleh), tidak dihapus permanen.
  public function up(): void
  {
    Schema::create('lamtim_setorans', function (Blueprint $t) {
      $t->id();
      $t->foreignId('idPetugas')->constrained('users');
      $t->unsignedInteger('jumlah');
      $t->date('tglSetor');
      $t->text('catatan')->nullable();
      $t->foreignId('dicatatOleh')->constrained('users');
      $t->string('batalOleh')->nullable();
      $t->timestamps();
      $t->softDeletes();
      $t->index(['idPetugas', 'tglSetor']);
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('lamtim_setorans');
  }
};
