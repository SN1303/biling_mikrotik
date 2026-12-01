<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('lamtim_user_mikrotik_details', function (Blueprint $table) {
      $table->unsignedBigInteger('ppp_last_rx_byte')->default(0)->after('ppp_secret_nonaktif');
      $table->unsignedBigInteger('ppp_last_tx_byte')->default(0)->after('ppp_last_rx_byte');
    });

    Schema::create('lamtim_ppp_traffic_bulanans', function (Blueprint $table) {
      $table->id();
      $table->unsignedBigInteger('id_user_mikrotik_detail');
      $table->string('bulan', 7); // format YYYY-MM
      $table->unsignedBigInteger('bytes_in')->default(0);  // upload dari pelanggan (rx-byte)
      $table->unsignedBigInteger('bytes_out')->default(0); // download ke pelanggan (tx-byte)
      $table->timestamps();

      $table->unique(['id_user_mikrotik_detail', 'bulan'], 'uniq_detail_bulan');
      $table->index('bulan');
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('lamtim_ppp_traffic_bulanans');

    Schema::table('lamtim_user_mikrotik_details', function (Blueprint $table) {
      $table->dropColumn(['ppp_last_rx_byte', 'ppp_last_tx_byte']);
    });
  }
};
