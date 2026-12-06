<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

class TrustHosts extends Middleware
{
    /**
     * Host yang boleh dipakai di header Host (mencegah host-header injection pada URL yang dibuat Laravel).
     * Selain APP_URL, host remote ONT dan alamat laporan MikroTik (PPP_NOTIF_URL) juga diizinkan,
     * karena keduanya memanggil aplikasi yang sama dengan host berbeda.
     * Tambahan lain: TRUSTED_HOSTS di .env (pisah koma).
     *
     * @return array<int, string|null>
     */
    public function hosts(): array
    {
        $hosts = [$this->allSubdomainsOfApplicationUrl()];

        $tambahan = [
            config('services.genieacs.remote_host'),
            parse_url((string) config('services.ppp_notif.url'), PHP_URL_HOST),
            ...explode(',', (string) config('app.trusted_hosts', '')),
        ];
        foreach ($tambahan as $host) {
            $host = strtolower(trim((string) $host));
            $host = preg_replace('/:\d+$/', '', $host); // buang port bila ada
            if ($host !== '') {
                $hosts[] = '^' . preg_quote($host) . '$';
            }
        }

        return array_values(array_unique($hosts));
    }
}
