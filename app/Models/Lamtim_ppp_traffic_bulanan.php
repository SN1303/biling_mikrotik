<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lamtim_ppp_traffic_bulanan extends Model
{
  protected $table = 'lamtim_ppp_traffic_bulanans';
  protected $guarded = [];

  public function detail()
  {
    return $this->belongsTo(Lamtim_user_mikrotik_details::class, 'id_user_mikrotik_detail', 'id');
  }

  public static function formatBytes(int $bytes): string
  {
    if ($bytes <= 0) {
      return '0 B';
    }
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = (int) floor(log($bytes, 1024));
    $i = min($i, count($units) - 1);
    return round($bytes / (1024 ** $i), 2) . ' ' . $units[$i];
  }
}
