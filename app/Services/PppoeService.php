<?php

namespace App\Services;

use App\Models\Lamtim_odp;
use App\Models\Lamtim_user_mikrotik_details;
use Illuminate\Support\Str;

class PppoeService
{
    /**
     * Generate username dan password PPPoE berdasarkan nama pelanggan dan ODP (ID atau Kode ODP)
     * Aturan:
     * - Username: <nama_slug>@<kode_odp> (mengambil KODE ODP, mempertahankan tanda strip -)
     * - Password: acak 8-10 karakter huruf kecil/angka tanpa karakter membingungkan (bukan username)
     * - Anti-duplikasi otomatis: <nama_slug>2@<kode_odp>, dst.
     *
     * @param string $name
     * @param string|int|null $odpParam
     * @param int|null $excludeUserId
     * @return array{username: string, password: string}
     */
    public static function generateCredentials(string $name, $odpParam = null, ?int $excludeUserId = null): array
    {
        // Bersihkan nama menjadi slug tanpa spasi/simbol
        $slugName = Str::slug($name, '');
        if (empty($slugName)) {
            $slugName = 'user';
        }

        $odpName = 'odp';
        if (!empty($odpParam)) {
            if (is_numeric($odpParam)) {
                $odpRecord = Lamtim_odp::find($odpParam);
                if ($odpRecord) {
                    // Prioritaskan KODE ODP (bukan nama)
                    $odpName = !empty($odpRecord->kode) ? $odpRecord->kode : $odpRecord->nama;
                }
            } else {
                // Cek kemungkinan ID terenkripsi atau teks kode langsung
                try {
                    $decrypted = decrypt($odpParam);
                    $odpRecord = Lamtim_odp::find($decrypted);
                    if ($odpRecord) {
                        $odpName = !empty($odpRecord->kode) ? $odpRecord->kode : $odpRecord->nama;
                    } else {
                        $odpName = (string) $odpParam;
                    }
                } catch (\Exception $e) {
                    // Cari berdasarkan kode atau nama ODP di database
                    $odpRecord = Lamtim_odp::where('kode', $odpParam)->orWhere('nama', $odpParam)->first();
                    if ($odpRecord) {
                        $odpName = !empty($odpRecord->kode) ? $odpRecord->kode : $odpRecord->nama;
                    } else {
                        $odpName = (string) $odpParam;
                    }
                }
            }
        }

        // Sanitasi KODE ODP: huruf kecil, pertahankan pemisah strip (-)
        $cleanOdpName = Str::slug($odpName, '-');
        if (empty($cleanOdpName)) {
            $cleanOdpName = 'odp';
        }

        $baseUsername = "{$slugName}@{$cleanOdpName}";
        $candidate = $baseUsername;
        $counter = 2;

        // Cek duplikasi di database tabel lamtim_user_mikrotik_details
        while (true) {
            $query = Lamtim_user_mikrotik_details::where('namaMikrotikUser', $candidate);
            if ($excludeUserId) {
                $query->where('idUser', '!=', $excludeUserId);
            }

            if (!$query->exists()) {
                break;
            }

            $candidate = "{$slugName}{$counter}@{$cleanOdpName}";
            $counter++;
        }

        return [
            'username' => $candidate,
            'password' => self::randomPassword(),
        ];
    }

    /** Password PPPoE acak 8-10 karakter, huruf kecil + angka tanpa karakter ambigu (0/o, 1/l/i). */
    public static function randomPassword(): string
    {
        $alfabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $panjang = random_int(8, 10);
        $hasil = '';
        for ($n = 0; $n < $panjang; $n++) {
            $hasil .= $alfabet[random_int(0, strlen($alfabet) - 1)];
        }
        return $hasil;
    }
}
