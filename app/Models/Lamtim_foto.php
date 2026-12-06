<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lamtim_foto extends Model
{
    protected $table = 'lamtim_fotos';
    
    public $timestamps = true; // Aktifkan timestamps untuk created_at
    const UPDATED_AT = null; // Tabel tidak memiliki updated_at
    
    protected $fillable = [
        'idPelanggan',
        'idJenis',
        'foto',
        'extensi',
        'ukuran',
        'ukuran2'
    ];

    /** Disk privat (storage/app), tidak bisa dibuka langsung lewat URL /storage */
    const DISK = 'local';
    /** Disk lama; foto lama tetap terbaca sampai dipindah dengan `php artisan foto:pindah-privat` */
    const DISK_LAMA = 'public';

    public function user()
    {
        return $this->belongsTo(User::class, 'idPelanggan', 'id');
    }

    /** Path aman = di bawah fotos/user/ tanpa "..", supaya tidak bisa menunjuk file lain */
    public static function pathAman(?string $path): bool
    {
        return is_string($path) && str_starts_with($path, 'fotos/user/') && !str_contains($path, '..');
    }

    /** Nama disk tempat file foto ini berada, atau null bila file tidak ada */
    public function diskFile(): ?string
    {
        if (!self::pathAman($this->foto)) {
            return null;
        }
        foreach ([self::DISK, self::DISK_LAMA] as $disk) {
            if (\Illuminate\Support\Facades\Storage::disk($disk)->exists($this->foto)) {
                return $disk;
            }
        }
        return null;
    }

    /** Hapus file dari disk privat maupun disk lama */
    public function hapusFile(): void
    {
        if (!self::pathAman($this->foto)) {
            return;
        }
        foreach ([self::DISK, self::DISK_LAMA] as $disk) {
            \Illuminate\Support\Facades\Storage::disk($disk)->delete($this->foto);
        }
    }
}
