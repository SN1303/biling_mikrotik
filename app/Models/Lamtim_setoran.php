<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Lamtim_setoran extends Model
{
  use SoftDeletes;

  protected $fillable = ['idPetugas', 'jumlah', 'tglSetor', 'catatan', 'dicatatOleh', 'batalOleh'];

  protected $casts = ['tglSetor' => 'date'];

  public function petugas()
  {
    return $this->belongsTo(User::class, 'idPetugas');
  }

  public function pencatat()
  {
    return $this->belongsTo(User::class, 'dicatatOleh');
  }

  /**
   * Saldo tunai belum disetor per petugas, dihitung sejak awal (tunggakan setoran bulan lalu ikut).
   * Hasil: koleksi {id, nama, tunai, setor, saldo} keyed by id petugas. Hanya yang saldonya bukan 0.
   */
  public static function saldoPetugas(?int $idPetugas = null): Collection
  {
    $tunai = DB::table('lamtim_transaksis')
      ->whereNull('deleted_at')->where('metodeBayar', 'cod')->whereNotNull('prosesBy')
      ->when($idPetugas, fn ($q) => $q->where('prosesBy', $idPetugas))
      ->groupBy('prosesBy')->pluck(DB::raw('SUM(total)'), 'prosesBy');

    $setor = DB::table('lamtim_setorans')
      ->whereNull('deleted_at')
      ->when($idPetugas, fn ($q) => $q->where('idPetugas', $idPetugas))
      ->groupBy('idPetugas')->pluck(DB::raw('SUM(jumlah)'), 'idPetugas');

    $ids = $tunai->keys()->merge($setor->keys())->unique();
    $nama = User::whereIn('id', $ids)->pluck('name', 'id');

    return $ids->map(fn ($id) => (object) [
      'id' => (int) $id,
      'nama' => $nama[$id] ?? '-',
      'tunai' => (float) ($tunai[$id] ?? 0),
      'setor' => (float) ($setor[$id] ?? 0),
      'saldo' => (float) ($tunai[$id] ?? 0) - (float) ($setor[$id] ?? 0),
    ])->filter(fn ($s) => $s->saldo != 0)->sortByDesc('saldo')->keyBy('id');
  }
}
