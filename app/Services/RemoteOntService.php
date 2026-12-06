<?php

namespace App\Services;

use App\Exceptions\GenieAcsTidakTerjangkau;
use App\Models\Lamtim_mikrotik;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * Sesi remote web ONT. Data sesi (staf, device, IP) disimpan di cache server; browser
 * hanya membawa ID-nya, lewat tiket sekali pakai lalu cookie di host remote.
 * IP selalu berasal dari GenieACS, tidak pernah dari isian pengguna.
 */
class RemoteOntService
{
  private const MASA_SESI = 7200;   // 2 jam
  private const MASA_TIKET = 60;    // detik
  private const CEK_IP = 300;       // cek ulang IP ke GenieACS tiap 5 menit
  private const ROLE = [1, 2, 4, 7];

  public function __construct(private GenieAcsService $acs)
  {
  }

  public function aktif(): bool
  {
    return (string) config('services.genieacs.remote_host') !== '' && $this->acs->aktif();
  }

  /** @throws \DomainException bila ONT tidak punya IP di GenieACS */
  public function buatTiket(User $staf, string $sessionIdBilling, array $ont): string
  {
    if (empty($ont['ip'])) {
      throw new \DomainException('IP ONT belum terbaca di GenieACS (IPTR069 / pppoeIP kosong).');
    }
    if (!$this->ipAman($ont['ip'])) {
      throw new \DomainException("IP ONT dari GenieACS tidak valid untuk remote ({$ont['ip']}).");
    }
    $id = Str::random(40);
    Cache::put("ont-remote:$id", [
      'user' => $staf->id,
      'sesi' => $sessionIdBilling,
      'device' => $ont['id'],
      'ip' => $ont['ip'],
      'cek' => now()->timestamp,
      'dibuat' => now()->timestamp, // umur sesi dihitung dari sini (batas mutlak), bukan dari refresh IP
    ], self::MASA_SESI);

    return Crypt::encryptString(json_encode(['id' => $id, 'exp' => now()->timestamp + self::MASA_TIKET]));
  }

  /** ID sesi bila tiket sah, belum kedaluwarsa, dan belum pernah dipakai. */
  public function tukarTiket(string $tiket): ?string
  {
    try {
      $isi = json_decode(Crypt::decryptString($tiket), true);
    } catch (\Throwable) {
      return null;
    }
    if (!is_array($isi) || empty($isi['id']) || ($isi['exp'] ?? 0) < now()->timestamp) {
      return null;
    }
    if (!Cache::add("ont-remote-tiket:{$isi['id']}", 1, self::MASA_TIKET * 2)) {
      return null; // sudah dipakai
    }
    return Cache::has("ont-remote:{$isi['id']}") ? $isi['id'] : null;
  }

  /**
   * IP dilaporkan oleh device, yang bisa dikendalikan pelanggan. Hanya IPv4 polos yang
   * boleh, dan bukan loopback, 0.0.0.0/8, link-local (169.254, metadata cloud) atau rentang
   * cadangan lain: billing tidak boleh mem-proxy ke layanannya sendiri. LAN (10/8, 192.168/16,
   * 172.16/12) dan CGNAT 100.64/10 tetap boleh.
   */
  private function ipAman(string $ip): bool
  {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_RES_RANGE) === false) {
      return false;
    }
    $n = ip2long($ip);
    // Loopback & link-local selalu ditolak (juga bila rentang cadangan di atas berubah)
    if ($this->dalamCidr($n, '127.0.0.0/8') || $this->dalamCidr($n, '169.254.0.0/16')) {
      return false;
    }
    // Billing tidak boleh mem-proxy ke router MikroTik atau GenieACS miliknya sendiri
    if (in_array($ip, $this->ipTerlarang(), true)) {
      return false;
    }
    // Opsional: bila diisi, hanya IP di dalam CIDR ini yang boleh (mis. 10.10.0.0/16 atau rentang CGNAT/pelanggan)
    $cidr = array_filter(array_map('trim', explode(',', (string) config('services.genieacs.remote_cidr'))));
    if ($cidr) {
      foreach ($cidr as $c) {
        if ($this->dalamCidr($n, $c)) {
          return true;
        }
      }
      return false;
    }
    return true;
  }

  /** @return array<int,string> IPv4 router MikroTik (kolom ip) dan host GenieACS */
  private function ipTerlarang(): array
  {
    $cache = Cache::get('ont-remote:ip-terlarang');
    if (is_array($cache)) {
      return $cache;
    }

    $host = Lamtim_mikrotik::query()->pluck('ip')->all();
    $host[] = parse_url((string) config('services.genieacs.url'), PHP_URL_HOST);
    $ipv4 = [];
    $adaGagal = false;
    foreach (array_filter(array_map(fn($h) => trim((string) $h), $host)) as $h) {
      if (filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $ipv4[] = $h;
        continue;
      }
      $hasil = gethostbynamel($h); // host (DDNS) diuraikan ke IP-nya
      if ($hasil) {
        $ipv4 = array_merge($ipv4, $hasil);
      } else {
        $adaGagal = true;
      }
    }
    $ipv4 = array_values(array_unique($ipv4));

    // Hasil yang kurang lengkap (DNS gagal) tidak disimpan, supaya IP router itu
    // tidak lolos dari daftar blokir selama 5 menit; dicoba lagi pada permintaan berikutnya.
    if (!$adaGagal) {
      Cache::put('ont-remote:ip-terlarang', $ipv4, 300);
    }
    return $ipv4;
  }

  private function dalamCidr(int|false $ipLong, string $cidr): bool
  {
    [$dasar, $bit] = array_pad(explode('/', $cidr, 2), 2, '32');
    $dasarLong = filter_var($dasar, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? ip2long($dasar) : false;
    if ($ipLong === false || $dasarLong === false || !ctype_digit($bit) || (int) $bit > 32) {
      return false;
    }
    $mask = (int) $bit === 0 ? 0 : (-1 << (32 - (int) $bit)) & 0xFFFFFFFF;
    return (($ipLong & $mask) === ($dasarLong & $mask));
  }

  /** @return array{ip:string,user:int}|null */
  public function sesi(?string $id): ?array
  {
    $data = $id ? Cache::get("ont-remote:$id") : null;
    if (!$data) {
      return null;
    }

    // Umur sesi tidak boleh diperpanjang oleh refresh IP: lewat MASA_SESI sejak dibuat = mati
    $dibuat = $data['dibuat'] ?? $data['cek'];
    if (now()->timestamp - $dibuat >= self::MASA_SESI) {
      Cache::forget("ont-remote:$id");
      return null;
    }

    $staf = User::find($data['user']);
    $sesiBillingHidup = Session::getHandler()->read($data['sesi']) !== '';
    if (!$staf || !$staf->isActive || !in_array((int) $staf->idRole, self::ROLE, true) || !$sesiBillingHidup) {
      Cache::forget("ont-remote:$id");
      return null;
    }

    // PPPoE bisa tersambung ulang dengan IP lain: ikuti IP baru dari device yang sama
    if (now()->timestamp - $data['cek'] >= self::CEK_IP) {
      try {
        $ont = $this->acs->devices(['_id' => $data['device']])[0] ?? null;
        if (!$ont || empty($ont['ip']) || !$this->ipAman($ont['ip'])) {
          Cache::forget("ont-remote:$id");
          return null;
        }
        $data['ip'] = $ont['ip'];
      } catch (GenieAcsTidakTerjangkau) {
        // GenieACS sedang tidak terjangkau: tetap pakai IP terakhir yang diketahui
      }
      $data['cek'] = now()->timestamp;
      Cache::put("ont-remote:$id", $data, max(1, self::MASA_SESI - (now()->timestamp - $dibuat)));
    }

    return ['ip' => $data['ip'], 'user' => $staf->id];
  }
}
