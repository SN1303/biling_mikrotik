<?php

namespace Tests\Feature;

use App\Services\MikrotikPpp;
use App\Services\NotifikasiPpp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pencatatan traffic bulanan dari log `logged out` + counter interface: kursor log di DB,
 * jadi cache:clear tidak membuat log dihitung ulang.
 */
class PppTrafficTest extends TestCase
{
  use RefreshDatabase;

  public static array $log = [];
  public static array $iface = [];

  private int $mt;
  private int $rizal;

  protected function setUp(): void
  {
    parent::setUp();
    config(['services.telegram.token' => '', 'services.ppp_notif.ulang_detik' => 0]);
    Http::fake();
    self::$log = [];
    self::$iface = [];
    app()->instance(MikrotikPpp::class, new class extends MikrotikPpp {
      public function aktif(int $idMikrotik): array { return ['rizal@tj']; }
      public function secretNonaktif(int $idMikrotik): array { return ['rizal@tj' => false]; }
      public function logLoggedOut(int $idMikrotik): array { return PppTrafficTest::$log; }
      public function interfacePpp(int $idMikrotik): array { return PppTrafficTest::$iface; }
    });
    $this->mt = PppEventTest::buatMikrotik();
    $this->rizal = PppEventTest::buatPelanggan('RIZAL', 'rizal@tj', $this->mt, null, ['ppp_online' => 1]);
  }

  private static function log(string $time, int $in, int $out): array
  {
    return ['time' => $time, 'user' => 'rizal@tj', 'uptime' => 60, 'in' => $in, 'out' => $out, 'hash' => sha1("$time|$in")];
  }

  private function total(): int
  {
    $r = DB::table('lamtim_ppp_traffic_bulanans')->where('id_user_mikrotik_detail', $this->rizal)->first();
    return $r ? (int) $r->bytes_in + (int) $r->bytes_out : 0;
  }

  private function cocokkan(): void
  {
    app(NotifikasiPpp::class)->cocokkan($this->mt);
  }

  public function test_tanpa_kursor_log_lama_tidak_dihitung(): void
  {
    self::$log = [self::log(now()->subHours(5)->format('Y-m-d H:i:s'), 1000, 2000)];
    $this->cocokkan();
    $this->assertSame(0, $this->total());
    $this->assertNotNull(DB::table('lamtim_mikrotiks')->where('id', $this->mt)->value('ppp_log_kursor'));
  }

  public function test_log_baru_dihitung_sekali_walau_cache_dihapus(): void
  {
    self::$log = [self::log(now()->subHours(5)->format('Y-m-d H:i:s'), 1000, 2000)];
    $this->cocokkan(); // titik awal

    self::$log[] = self::log(now()->format('Y-m-d H:i:s'), 300, 700);
    $this->cocokkan();
    $this->assertSame(1000, $this->total());

    Cache::flush(); // mis. php artisan cache:clear saat deploy
    $this->cocokkan();
    $this->assertSame(1000, $this->total());
  }

  public function test_kursor_cache_lama_dipakai_sekali_lalu_pindah_ke_db(): void
  {
    $kemarin = now()->subDay()->format('Y-m-d H:i:s');
    Cache::forever("ppp-traffic-last-log:{$this->mt}", ['time' => $kemarin, 'hashes' => []]);
    self::$log = [self::log(now()->subDays(2)->format('Y-m-d H:i:s'), 5000, 5000), self::log(now()->format('Y-m-d H:i:s'), 100, 200)];
    $this->cocokkan();
    $this->assertSame(300, $this->total()); // hanya log setelah kursor cache
    $this->assertNull(Cache::get("ppp-traffic-last-log:{$this->mt}"));
  }
}
