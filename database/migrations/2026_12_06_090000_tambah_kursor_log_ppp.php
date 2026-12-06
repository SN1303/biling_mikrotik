<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  /**
   * Posisi terakhir log `logged out` yang sudah dihitung ke traffic bulanan, per MikroTik.
   * Sebelumnya di cache: cache:clear saat deploy membuat log sebulan dihitung ulang (traffic dobel).
   */
  public function up(): void
  {
    if (!Schema::hasColumn('lamtim_mikrotiks', 'ppp_log_kursor')) {
      Schema::table('lamtim_mikrotiks', function (Blueprint $table) {
        $table->text('ppp_log_kursor')->nullable();
      });
    }
  }

  public function down(): void
  {
    Schema::table('lamtim_mikrotiks', function (Blueprint $table) {
      $table->dropColumn('ppp_log_kursor');
    });
  }
};
