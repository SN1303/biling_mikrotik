<?php


namespace App\Http\Controllers\pages;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Lamtim_mikrotik;
use App\Models\Lamtim_tagihans;
use App\Models\Lamtim_paket;
use App\Models\Lamtim_setoran;
use App\Models\Lamtim_transaksi;
use App\Models\Lamtim_ppp_traffic_bulanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class HomePage extends Controller
{
  public function index()
  {
    // Get current month and year
    $currentMonth = Carbon::now()->month;
    $currentYear = Carbon::now()->year;

    // Angka uang (pendapatan, tunggakan, transaksi) hanya untuk Admin & Bendahara
    $lihatUang = auth()->user()->hasRole(1, 2, 3);

    // Pemakaian bandwidth PPPoE bulan ini — dipakai dashboard admin & teknisi
    $bulanTraffic = Carbon::now()->format('Y-m');
    $monthlyUsage = (int) Lamtim_ppp_traffic_bulanan::where('bulan', $bulanTraffic)
      ->sum(DB::raw('bytes_in + bytes_out'));
    $topUsage = Lamtim_ppp_traffic_bulanan::where('lamtim_ppp_traffic_bulanans.bulan', $bulanTraffic)
      ->join('lamtim_user_mikrotik_details', 'lamtim_user_mikrotik_details.id', '=', 'lamtim_ppp_traffic_bulanans.id_user_mikrotik_detail')
      ->join('users', 'users.id', '=', 'lamtim_user_mikrotik_details.idUser')
      ->orderByDesc(DB::raw('bytes_in + bytes_out'))
      ->limit(5)
      ->get(['users.name', 'lamtim_ppp_traffic_bulanans.bytes_in', 'lamtim_ppp_traffic_bulanans.bytes_out']);

    if (!$lihatUang) {
      $stats = [
        'total_users' => User::where('isActive', 1)->where('idRole', 5)->count(),
        'active_mikrotik' => Lamtim_mikrotik::where('isActive', 1)->count(),
        'total_mikrotik' => Lamtim_mikrotik::count(),
        'monthly_usage' => $monthlyUsage,
      ];
      // Kolektor (6) & Teknisi-Kolektor (7): siapa yang masih perlu ditagih dan siapa yang sudah bayar
      $tagihan = null;
      if (auth()->user()->hasRole(6, 7)) {
        $kolom = ['idUser', 'bulan', 'tahun', 'total', 'terbayar', 'tglJatuhTempo', 'tglBayar'];
        $tagihan = [
          // Belum bayar sama sekali (yang sudah mencicil masuk daftar "cicilan")
          'belum' => Lamtim_tagihans::with('user:id,name,wa')->where('statusBayar', 0)->where('terbayar', '<=', 0)
            ->orderBy('tglJatuhTempo')->limit(10)->get($kolom),
          'jumlah_belum' => Lamtim_tagihans::where('statusBayar', 0)->where('terbayar', '<=', 0)->count(),
          // Sudah mencicil tapi belum lunas: tampil terus sampai lunas
          'cicilan' => Lamtim_tagihans::with('user:id,name,wa')->where('statusBayar', 0)->where('terbayar', '>', 0)
            ->orderBy('tglJatuhTempo')->get($kolom),
          // Lunas bulan ini (tanggal bayar), tagihan periode mana pun
          'sudah' => Lamtim_tagihans::with('user:id,name,wa')->where('statusBayar', 1)
            ->whereBetween('tglBayar', [now()->startOfMonth(), now()->endOfMonth()])
            ->orderByDesc('tglBayar')->limit(10)->get($kolom),
          'jumlah_sudah' => Lamtim_tagihans::where('statusBayar', 1)
            ->whereBetween('tglBayar', [now()->startOfMonth(), now()->endOfMonth()])->count(),
        ];
        // Tunai yang dipegang kolektor dan belum disetor ke bendahara (sejak awal)
        $tagihan['belum_setor'] = Lamtim_setoran::saldoPetugas((int) auth()->id())->first()->saldo ?? 0;
      }
      return view('content.pages.home', ['stats' => $stats, 'lihatUang' => false, 'tagihan' => $tagihan, 'recent_transactions' => collect(), 'monthlyRevenue' => [], 'topUsage' => $topUsage]);
    }

    // Statistics for dashboard
    $stats = [
      // Total Users
      'total_users' => User::where('isActive', 1)->where('idRole', 5)->count(),

      // Active Mikrotik Servers
      'active_mikrotik' => Lamtim_mikrotik::where('isActive', 1)->count(),
      'total_mikrotik' => Lamtim_mikrotik::count(),

      // Monthly Bills Statistics
      'monthly_bills' => Lamtim_tagihans::where('bulan', $currentMonth)
        ->where('tahun', $currentYear)
        ->count(),

      'paid_bills' => Lamtim_tagihans::where('bulan', $currentMonth)
        ->where('tahun', $currentYear)
        ->where('statusBayar', 1)
        ->count(),

      'unpaid_bills' => Lamtim_tagihans::where('bulan', $currentMonth)
        ->where('tahun', $currentYear)
        ->where('statusBayar', 0)
        ->count(),

      // Pendapatan = uang masuk bulan ini (tanggal bayar transaksi, termasuk cicilan &
      // tunggakan lama). Transaksi yang dibatalkan otomatis tidak terhitung (soft delete).
      'monthly_revenue' => self::uangMasuk(Carbon::now())->sum('total'),
      'monthly_transactions' => self::uangMasuk(Carbon::now())->count(),

      // Tagihan tertunda = semua sisa yang belum lunas, termasuk tunggakan bulan-bulan lalu
      'pending_revenue' => (float) Lamtim_tagihans::where('statusBayar', 0)
        ->sum(DB::raw('GREATEST(total - COALESCE(terbayar, 0), 0)')),
      'pending_bills' => Lamtim_tagihans::where('statusBayar', 0)->count(),

      // Total Packages
      'total_packages' => Lamtim_paket::count(),

      // Total pemakaian bandwidth PPPoE bulan ini (bytes_in + bytes_out semua pelanggan)
      'monthly_usage' => $monthlyUsage,
    ];

    // Recent transactions (last 5) — dari tabel transaksi agar cicilan ikut tampil
    $recent_transactions = Lamtim_transaksi::with('user')
      ->leftJoin('lamtim_tagihans', 'lamtim_tagihans.id', '=', 'lamtim_transaksis.idTagihan')
      ->where('lamtim_transaksis.total', '>', 0)
      ->orderBy('lamtim_transaksis.tglBayar', 'desc')
      ->orderBy('lamtim_transaksis.id', 'desc')
      ->limit(5)
      ->get(['lamtim_transaksis.*', 'lamtim_tagihans.noTagihan', 'lamtim_tagihans.statusBayar as tagihanLunas']);

    // Monthly revenue chart data (last 6 months)
    $monthlyRevenue = [];
    for ($i = 5; $i >= 0; $i--) {
      $date = Carbon::now()->startOfMonth()->subMonths($i);
      $monthlyRevenue[] = [
        'month' => $date->locale('id')->translatedFormat('M Y'),
        'revenue' => (float) self::uangMasuk($date)->sum('total'),
      ];
    }

    return view('content.pages.home', compact('stats', 'recent_transactions', 'monthlyRevenue', 'topUsage') + ['lihatUang' => true]);
  }

  /** Transaksi berbayar yang tanggal bayarnya jatuh di bulan $bulan. */
  private static function uangMasuk(Carbon $bulan)
  {
    return Lamtim_transaksi::where('total', '>', 0)
      ->whereBetween('tglBayar', [$bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth()]);
  }
}
