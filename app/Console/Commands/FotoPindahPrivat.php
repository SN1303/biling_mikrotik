<?php

namespace App\Console\Commands;

use App\Models\Lamtim_foto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class FotoPindahPrivat extends Command
{
  protected $signature = 'foto:pindah-privat';
  protected $description = 'Pindahkan foto pelanggan lama dari disk public (bisa dibuka siapa saja) ke disk privat';

  public function handle(): int
  {
    $lama = Storage::disk(Lamtim_foto::DISK_LAMA);
    $baru = Storage::disk(Lamtim_foto::DISK);
    $pindah = 0;
    $gagal = 0;

    Lamtim_foto::whereNotNull('foto')->orderBy('id')->chunkById(200, function ($fotos) use ($lama, $baru, &$pindah, &$gagal) {
      foreach ($fotos as $foto) {
        if (!Lamtim_foto::pathAman($foto->foto) || !$lama->exists($foto->foto)) {
          continue;
        }
        $stream = $lama->readStream($foto->foto);
        $ok = $stream && $baru->writeStream($foto->foto, $stream);
        if (is_resource($stream)) {
          fclose($stream);
        }
        // File lama baru dihapus setelah salinan privat dipastikan ada
        if ($ok && $baru->exists($foto->foto)) {
          $lama->delete($foto->foto);
          $pindah++;
        } else {
          $gagal++;
          $this->warn("Gagal memindah foto #{$foto->id}: {$foto->foto}");
        }
      }
    });

    $this->info("Foto dipindah: {$pindah}, gagal: {$gagal}.");
    return $gagal ? self::FAILURE : self::SUCCESS;
  }
}
