@php
$configData = Helper::appClasses();
$currentUser = auth()->user();

// Dynamic Greeting based on Indonesian time
$hour = (int) Carbon\Carbon::now()->format('H');
if ($hour >= 5 && $hour < 11) {
    $greeting = 'Selamat Pagi';
} elseif ($hour >= 11 && $hour < 15) {
    $greeting = 'Selamat Siang';
} elseif ($hour >= 15 && $hour < 18) {
    $greeting = 'Selamat Sore';
} else {
    $greeting = 'Selamat Malam';
}
@endphp

@extends('layouts/layoutMaster')

@section('title', 'Dashboard - KNS NET Billing')

@section('vendor-style')
<link rel="stylesheet" href="{{ asset('assets/vendor/libs/apex-charts/apex-charts.css') }}" />
@endsection

@section('vendor-script')
<script src="{{ asset('assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
@endsection

@section('page-script')
@if($lihatUang)
<script>
  document.addEventListener('DOMContentLoaded', function() {
    const isDark = document.documentElement.classList.contains('dark-style');
    const warnaTeks = isDark ? '#e2e8f0' : '#0f172a';
    const warnaRedup = isDark ? '#94a3b8' : '#64748b';

    // Revenue Chart with Modern NOC styling
    const revenueChartEl = document.querySelector('#revenueChart');
    if (revenueChartEl) {
      const revenueData = @json($monthlyRevenue);
      const months = revenueData.map(item => item.month);
      const revenues = revenueData.map(item => item.revenue);

      const revenueChart = new ApexCharts(revenueChartEl, {
        chart: {
          height: 310,
          type: 'area',
          toolbar: { show: false },
          fontFamily: "'Plus Jakarta Sans', sans-serif",
          sparkline: { enabled: false }
        },
        series: [{
          name: 'Pendapatan',
          data: revenues
        }],
        colors: ['#2563eb'],
        fill: {
          type: 'gradient',
          gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.45,
            opacityTo: 0.05,
            stops: [0, 95, 100]
          }
        },
        stroke: {
          curve: 'smooth',
          width: 3
        },
        // Nilai per titik cukup lewat tooltip; label angka di grafik bertumpuk di layar HP
        dataLabels: { enabled: false },
        xaxis: {
          categories: months,
          axisBorder: { show: false },
          axisTicks: { show: false },
          labels: {
            rotate: 0,
            hideOverlappingLabels: true,
            // Di HP cukup nama bulan ("Jul"), tahun tetap terlihat di tooltip
            formatter: (v) => (window.innerWidth < 576 && v ? String(v).split(' ')[0] : v),
            style: {
              colors: warnaRedup,
              fontSize: '12px',
              fontWeight: 500
            }
          }
        },
        yaxis: {
          labels: {
            minWidth: 56,
            style: {
              colors: warnaRedup,
              fontSize: '12px'
            },
            formatter: function (val) {
              if (val >= 1000000) {
                return (val / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
              } else if (val >= 1000) {
                return Math.round(val / 1000) + ' rb';
              }
              return val.toLocaleString('id-ID');
            }
          }
        },
        tooltip: {
          theme: isDark ? 'dark' : 'light',
          x: { formatter: (v, opts) => months[opts.dataPointIndex] ?? v },
          y: {
            formatter: function (val) {
              return 'Rp ' + val.toLocaleString('id-ID');
            }
          }
        },
        grid: {
          borderColor: isDark ? '#334155' : '#f1f5f9',
          strokeDashArray: 4,
          padding: { top: 10, right: 10, bottom: 0, left: 10 }
        },
        markers: {
          size: 4,
          colors: ['#2563eb'],
          strokeColors: isDark ? '#1e293b' : '#ffffff',
          strokeWidth: 2,
          hover: { size: 6 }
        }
      });
      revenueChart.render();
    }

    // Bills Status Donut Chart
    const billsChartEl = document.querySelector('#billsChart');
    if (billsChartEl) {
      const paidBills = {{ (int) $stats['paid_bills'] }};
      const unpaidBills = {{ (int) $stats['unpaid_bills'] }};
      const hasData = (paidBills + unpaidBills) > 0;

      const billsChart = new ApexCharts(billsChartEl, {
        chart: {
          height: 230,
          type: 'donut',
          fontFamily: "'Plus Jakarta Sans', sans-serif"
        },
        series: hasData ? [paidBills, unpaidBills] : [1],
        labels: hasData ? ['Terbayar', 'Belum Bayar'] : ['Belum Ada Tagihan'],
        colors: hasData ? ['#10b981', '#ef4444'] : [isDark ? '#334155' : '#e2e8f0'],
        tooltip: { theme: isDark ? 'dark' : 'light' },
        legend: {
          position: 'bottom',
          labels: { colors: warnaRedup },
          fontSize: '13px',
          fontWeight: 600,
          markers: { radius: 12 }
        },
        stroke: { width: 0 },
        plotOptions: {
          pie: {
            donut: {
              size: '75%',
              labels: {
                show: true,
                name: {
                  show: true,
                  fontSize: '13px',
                  fontWeight: 600,
                  color: warnaRedup
                },
                value: {
                  show: true,
                  fontSize: '20px',
                  fontWeight: 700,
                  color: warnaTeks,
                  formatter: function(val) {
                    return hasData ? val : 0;
                  }
                },
                total: {
                  show: true,
                  label: 'Total Tagihan',
                  fontSize: '12px',
                  fontWeight: 600,
                  color: warnaRedup,
                  formatter: function() {
                    return {{ (int) $stats['monthly_bills'] }};
                  }
                }
              }
            }
          }
        },
        dataLabels: { enabled: false }
      });
      billsChart.render();
    }
  });
</script>
@endif
@endsection

@section('content')

<!-- Compact Modern Hero Banner: Telecom & ISP Command Center -->
<div class="row mb-2 mb-sm-3">
  <div class="col-12">
    <div class="card mryes-hero-banner py-3 px-3 px-md-3.5">
      <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div class="min-w-0">
          <div class="hero-date small mb-1" style="font-size: 0.75rem;">{{ Carbon\Carbon::now()->locale('id')->isoFormat('dddd, D MMMM Y') }}</div>
          <h5 class="hero-title fw-bold mb-0.5" style="letter-spacing: -0.01em; font-size: 1.15rem;">
            {{ $greeting }}, {{ $currentUser->name ?? 'Administrator' }}! 👋
          </h5>
          <p class="hero-subtitle mb-0 text-truncate d-none d-md-block" style="font-size: 0.78rem; max-width: 650px;">
            Sistem operasional terintegrasi: Monitoring MikroTik, Manajemen PPPoE/Isolir, Penagihan, dan Pemetaan ODP.
          </p>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap flex-shrink-0">
          @if($currentUser && $currentUser->hasRole(1, 2))
          <a href="{{ route('user.create') }}" class="btn btn-sm btn-primary fw-semibold d-flex align-items-center gap-1 shadow-sm px-2.5 py-1.5" style="font-size: 0.8125rem;">
            <i class="mdi mdi-account-plus fs-6"></i>
            <span>Pelanggan Baru</span>
          </a>
          @endif

          @if($currentUser && $currentUser->hasRole(1, 2))
          <a href="{{ route('mikrotik.index') }}" class="btn btn-sm btn-outline-primary fw-semibold d-flex align-items-center gap-1 shadow-xs px-2.5 py-1.5" id="hero-btn-mikrotik" style="font-size: 0.8125rem;">
            <i class="mdi mdi-router-wireless fs-6"></i>
            <span>Router MikroTik</span>
          </a>
          @endif

        </div>
      </div>
    </div>
  </div>
</div>

<!-- 4 Key Metric Cards -->
<div class="row g-2 g-sm-3 mb-3">
  <!-- Total Pelanggan Aktif -->
  <div class="col-6 col-xl-3">
    <div class="card metric-card h-100">
      <div class="card-body d-flex align-items-center justify-content-between p-2 p-sm-3">
        <div>
          <span class="metric-label d-block mb-1">Pelanggan Aktif</span>
          <div class="metric-value mb-1">{{ number_format($stats['total_users']) }}</div>
          <div class="d-flex align-items-center gap-1" style="font-size: 0.75rem; color: #64748b;">
            <span class="text-success fw-semibold"><i class="mdi mdi-check-circle-outline"></i> Siap Layanan</span>
          </div>
        </div>
        <div class="metric-icon-box bg-primary-subtle text-primary border border-primary-subtle">
          <i class="mdi mdi-account-group-outline"></i>
        </div>
      </div>
    </div>
  </div>

  <!-- Router Server Aktif -->
  <div class="col-6 col-xl-3">
    <div class="card metric-card h-100">
      <div class="card-body d-flex align-items-center justify-content-between p-2 p-sm-3">
        <div>
          <span class="metric-label d-block mb-1">Router MikroTik</span>
          <div class="metric-value mb-1">{{ $stats['active_mikrotik'] }} <span class="text-muted fw-normal" style="font-size: 0.95rem;">/ {{ $stats['total_mikrotik'] }}</span></div>
          <div class="d-flex align-items-center gap-1" style="font-size: 0.75rem;">
            @if($stats['active_mikrotik'] > 0)
              <span class="text-success fw-semibold"><i class="mdi mdi-lan-connect"></i> Terhubung API</span>
            @else
              <span class="text-danger fw-semibold"><i class="mdi mdi-lan-disconnect"></i> Belum Aktif</span>
            @endif
          </div>
        </div>
        <div class="metric-icon-box bg-success-subtle text-success border border-success-subtle">
          <i class="mdi mdi-router-wireless"></i>
        </div>
      </div>
    </div>
  </div>

  @if($lihatUang)
  <!-- Pendapatan Bulan Ini -->
  <div class="col-6 col-xl-3">
    <div class="card metric-card h-100">
      <div class="card-body d-flex align-items-center justify-content-between p-2 p-sm-3">
        <div>
          <span class="metric-label d-block mb-1">Pendapatan Bulan Ini</span>
          <div class="metric-value mb-1 text-nowrap" style="font-size: 1.25rem; color: #047857;">Rp {{ number_format($stats['monthly_revenue'], 0, ',', '.') }}</div>
          <div class="d-flex align-items-center gap-1" style="font-size: 0.75rem; color: #64748b;">
            <span>{{ $stats['monthly_transactions'] }} transaksi masuk</span>
          </div>
        </div>
        <div class="metric-icon-box bg-success-subtle text-success border border-success-subtle">
          <i class="mdi mdi-cash-check"></i>
        </div>
      </div>
    </div>
  </div>

  <!-- Tagihan Tertunda -->
  <div class="col-6 col-xl-3">
    <div class="card metric-card h-100">
      <div class="card-body d-flex align-items-center justify-content-between p-2 p-sm-3">
        <div>
          <span class="metric-label d-block mb-1">Tagihan Tertunda</span>
          <div class="metric-value mb-1 text-nowrap" style="font-size: 1.25rem; color: #b91c1c;">Rp {{ number_format($stats['pending_revenue'], 0, ',', '.') }}</div>
          <div style="font-size: 0.75rem; color: #64748b;">
            <span class="text-danger fw-semibold">{{ $stats['pending_bills'] }} invoice</span> belum lunas
          </div>
        </div>
        <div class="metric-icon-box bg-danger-subtle text-danger border border-danger-subtle">
          <i class="mdi mdi-alert-circle-outline"></i>
        </div>
      </div>
    </div>
  </div>
  @endif
</div>

@if($lihatUang)
<!-- Main Operations Hub: Charts & Fast Status -->
<div class="row g-3 mb-4">
  <!-- Trend Pendapatan Chart -->
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center justify-content-between">
        <div>
          <h5 class="card-title mb-0">Tren Arus Kas Pembayaran</h5>
          <small class="text-muted">Riwayat realisasi pendapatan 6 bulan terakhir</small>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
          <i class="mdi mdi-trending-up me-1"></i> Arus Kas
        </span>
      </div>
      <div class="card-body">
        <div id="revenueChart"></div>
      </div>
    </div>
  </div>

  <!-- Status Tagihan & Quick Stats -->
  <div class="col-lg-4 d-flex flex-column gap-3">
    <!-- Donut Chart -->
    <div class="card">
      <div class="card-header pb-2">
        <h5 class="card-title mb-0">Realisasi Tagihan</h5>
        <small class="text-muted">{{ Carbon\Carbon::now()->locale('id')->isoFormat('MMMM Y') }}</small>
      </div>
      <div class="card-body pt-1">
        <div id="billsChart"></div>
        <div class="row g-2 text-center mt-2 pt-2 border-top">
          <div class="col-6">
            <span class="text-muted d-block small">Terbayar</span>
            <span class="text-success fw-bold fs-6">{{ $stats['paid_bills'] }}</span>
          </div>
          <div class="col-6">
            <span class="text-muted d-block small">Belum Bayar</span>
            <span class="text-danger fw-bold fs-6">{{ $stats['unpaid_bills'] }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Quick Network Summary -->
    <div class="card flex-grow-1">
      <div class="card-header pb-2">
        <h5 class="card-title mb-0">Rangkuman Operasional</h5>
      </div>
      <div class="card-body pt-2 d-flex flex-column justify-content-around gap-2">
        <div class="d-flex align-items-center justify-content-between p-2 rounded-3 mryes-soft-box">
          <div class="d-flex align-items-center gap-2">
            <div class="rounded-2 p-1 text-primary bg-primary-subtle"><i class="mdi mdi-speedometer"></i></div>
            <span class="small fw-semibold text-secondary">Total Paket Internet</span>
          </div>
          <span class="badge bg-light text-dark border">{{ $stats['total_packages'] }} Paket</span>
        </div>

        <div class="d-flex align-items-center justify-content-between p-2 rounded-3 mryes-soft-box">
          <div class="d-flex align-items-center gap-2">
            <div class="rounded-2 p-1 text-success bg-success-subtle"><i class="mdi mdi-percent"></i></div>
            <span class="small fw-semibold text-secondary">Rasio Pembayaran</span>
          </div>
          <span class="badge bg-success-subtle text-success border border-success-subtle">
            {{ $stats['monthly_bills'] > 0 ? number_format(($stats['paid_bills'] / $stats['monthly_bills']) * 100, 1) : 0 }}%
          </span>
        </div>

        <div class="d-flex align-items-center justify-content-between p-2 rounded-3 mryes-soft-box">
          <div class="d-flex align-items-center gap-2">
            <div class="rounded-2 p-1 text-info bg-info-subtle"><i class="mdi mdi-receipt-outline"></i></div>
            <span class="small fw-semibold text-secondary">Tagihan Diterbitkan</span>
          </div>
          <span class="badge bg-info-subtle text-info border border-info-subtle">{{ $stats['monthly_bills'] }} Invoice</span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Recent Transactions Table -->
<div class="row mb-4">
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
          <h5 class="card-title mb-0">
            <i class="mdi mdi-history text-primary me-1"></i> 5 Pembayaran Terakhir
          </h5>
          <small class="text-muted">Transaksi pelunasan tagihan realtime yang berhasil dicatat sistem</small>
        </div>
        @if($currentUser && $currentUser->hasRole(1, 2, 3, 6, 7))
        <a href="{{ route('tagihan.lunas') }}" class="btn btn-sm btn-outline-primary d-flex align-items-center gap-1">
          <i class="mdi mdi-format-list-bulleted"></i>
          <span>Lihat Semua Transaksi</span>
        </a>
        @endif
      </div>
      <div class="card-body p-0">
        @if($recent_transactions->count() > 0)
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th class="d-none d-md-table-cell">No. Invoice</th>
                <th>Pelanggan</th>
                <th class="d-none d-sm-table-cell">Paket Layanan</th>
                <th>Nominal</th>
                <th class="d-none d-sm-table-cell">Waktu Pembayaran</th>
                <th class="text-center">Status</th>
              </tr>
            </thead>
            <tbody>
              @foreach($recent_transactions as $transaction)
              <tr>
                <td class="d-none d-md-table-cell">
                  <span class="badge bg-light text-dark border font-monospace" style="font-size: 0.8rem;">
                    #{{ $transaction->noTagihan ?? '-' }}
                  </span>
                </td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle d-none d-sm-flex align-items-center justify-content-center text-white fw-bold" style="width: 32px; height: 32px; background: linear-gradient(135deg, #3b82f6, #0ea5e9); font-size: 0.8rem;">
                      {{ strtoupper(substr($transaction->user->name ?? 'P', 0, 1)) }}
                    </div>
                    <div class="fw-semibold text-dark">{{ $transaction->user->name ?? 'Pelanggan N/A' }}</div>
                  </div>
                </td>
                <td class="d-none d-sm-table-cell">
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                    {{ $transaction->namaPaket ?? 'Paket N/A' }}
                  </span>
                </td>
                <td>
                  <span class="fw-bold text-success text-nowrap" style="font-size: 0.95rem;">
                    Rp {{ number_format($transaction->total, 0, ',', '.') }}
                  </span>
                </td>
                <td class="d-none d-sm-table-cell">
                  <span class="text-secondary small">
                    <i class="mdi mdi-clock-outline me-1"></i>{{ Carbon\Carbon::parse($transaction->tglBayar)->locale('id')->isoFormat('D MMM Y, HH:mm') }} WIB
                  </span>
                </td>
                <td class="text-center">
                  @if($transaction->tagihanLunas)
                  <span class="badge badge-status-active">
                    <i class="mdi mdi-check-circle-outline me-1"></i>LUNAS
                  </span>
                  @else
                  <span class="badge badge-status-partial">
                    <i class="mdi mdi-progress-clock me-1"></i>CICILAN
                  </span>
                  @endif
                </td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @else
        <div class="text-center py-5">
          <div class="mb-2 text-muted" style="font-size: 2.5rem;">
            <i class="mdi mdi-receipt-text-outline"></i>
          </div>
          <h6 class="text-dark fw-bold mb-1">Belum Ada Pembayaran</h6>
          <p class="text-muted small mb-0">Pembayaran yang dicatat di menu Tagihan akan muncul di sini.</p>
        </div>
        @endif
      </div>
    </div>
  </div>
</div>
@endif

@if($lihatUang || ($currentUser && $currentUser->hasRole(4, 7)))
<!-- Pemakaian Bandwidth Bulan Ini -->
<div class="row mb-4">
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
          <h5 class="card-title mb-0">
            <i class="mdi mdi-chart-areaspline text-info me-1"></i> Pemakaian Bandwidth Bulan Ini
          </h5>
          <small class="text-muted">Akumulasi trafik PPPoE seluruh pelanggan — {{ Carbon\Carbon::now()->locale('id')->isoFormat('MMMM Y') }}</small>
        </div>
        <div class="text-end">
          <div class="fw-bold text-info" style="font-size: 1.35rem; line-height: 1.1;">
            {{ \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes((int) $stats['monthly_usage']) }}
          </div>
          <small class="text-muted">total pemakaian</small>
        </div>
      </div>
      <div class="card-body p-0">
        @if($topUsage->count() > 0)
        <div class="px-3 pt-3 pb-1">
          <small class="text-muted text-uppercase fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.03em;">
            <i class="mdi mdi-trophy-outline me-1"></i> Top Pemakai
          </small>
        </div>
        <ul class="list-group list-group-flush">
          @foreach($topUsage as $i => $u)
          @php $totalBytes = (int) $u->bytes_in + (int) $u->bytes_out; @endphp
          <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
              <span class="badge rounded-pill {{ $i === 0 ? 'bg-info' : 'bg-light text-dark border' }} flex-shrink-0">{{ $i + 1 }}</span>
              <span class="fw-semibold text-dark text-truncate">{{ $u->name ?? 'Pelanggan N/A' }}</span>
            </div>
            <div class="text-end flex-shrink-0">
              <div class="fw-bold text-dark">{{ \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes($totalBytes) }}</div>
              <small class="text-muted">
                ↓ {{ \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes((int) $u->bytes_out) }}
                · ↑ {{ \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes((int) $u->bytes_in) }}
              </small>
            </div>
          </li>
          @endforeach
        </ul>
        @else
        <div class="text-center py-5">
          <div class="mb-2 text-muted" style="font-size: 2.5rem;">
            <i class="mdi mdi-chart-areaspline"></i>
          </div>
          <h6 class="text-dark fw-bold mb-1">Belum Ada Data Pemakaian</h6>
          <p class="text-muted small mb-0">Trafik PPPoE akan tercatat otomatis saat sinkronisasi MikroTik berjalan.</p>
        </div>
        @endif
      </div>
    </div>
  </div>
</div>
@endif

<!-- Operational Quick Navigation Grid -->
<div class="row g-2 g-sm-3">
  @php $kolomOps = !empty($tagihan) ? 'col-md-4' : 'col-md-3'; @endphp
  @if($currentUser && $currentUser->hasRole(4, 7))
  <div class="col-6 {{ $kolomOps }}">
    <a href="{{ route('google-map.standalone') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 bg-primary-subtle text-primary">
          <i class="mdi mdi-map-marker-radius fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="text-dark fw-bold mb-0 text-truncate" style="font-size: 0.875rem;">Peta Jaringan</h6>
          <small class="text-muted text-truncate d-none d-sm-block">Lokasi pelanggan &amp; ODP</small>
        </div>
      </div>
    </a>
  </div>
  <div class="col-6 {{ $kolomOps }}">
    <a href="{{ route('user.index') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 bg-info-subtle text-info">
          <i class="mdi mdi-account-group fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="text-dark fw-bold mb-0 text-truncate" style="font-size: 0.875rem;">Daftar Pelanggan</h6>
          <small class="text-muted text-truncate d-none d-sm-block">Alamat, WA, foto</small>
        </div>
      </div>
    </a>
  </div>
  @endif

  @if(!empty($tagihan))
  {{-- Uang tunai milik kolektor sendiri yang belum disetor --}}
  <div class="col-12 {{ $kolomOps }}">
    <a href="{{ route('tagihan.rekap-kolektor') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 {{ $tagihan['belum_setor'] > 0 ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success' }}">
          <i class="mdi mdi-cash fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="fw-bold mb-0 text-truncate {{ $tagihan['belum_setor'] > 0 ? 'text-warning' : 'text-success' }}" style="font-size: 0.875rem;">Rp {{ number_format((float) $tagihan['belum_setor'], 0, ',', '.') }}</h6>
          <small class="text-muted text-truncate d-block">Tunai belum disetor</small>
        </div>
      </div>
    </a>
  </div>
  @endif

  @if($currentUser && $currentUser->hasRole(1, 2))
  <div class="col-6 col-md-3">
    <a href="{{ route('user.create') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 bg-primary-subtle text-primary">
          <i class="mdi mdi-account-plus fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="text-dark fw-bold mb-0 text-truncate" style="font-size: 0.875rem;">Tambah Pelanggan</h6>
          <small class="text-muted text-truncate d-none d-sm-block">Registrasi baru</small>
        </div>
      </div>
    </a>
  </div>
  @endif

  @if($currentUser && $currentUser->hasRole(1, 2, 3))
  <div class="col-6 col-md-3">
    <a href="{{ route('tagihan.generate') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 bg-success-subtle text-success">
          <i class="mdi mdi-lightning-bolt-circle fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="text-dark fw-bold mb-0 text-truncate" style="font-size: 0.875rem;">Generate Tagihan</h6>
          <small class="text-muted text-truncate d-none d-sm-block">Terbitkan invoice</small>
        </div>
      </div>
    </a>
  </div>
  @endif

  @if($currentUser && $currentUser->hasRole(1, 2))
  <div class="col-6 col-md-3">
    <a href="{{ route('mikrotik.index') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 bg-info-subtle text-info">
          <i class="mdi mdi-router-wireless fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="text-dark fw-bold mb-0 text-truncate" style="font-size: 0.875rem;">Server MikroTik</h6>
          <small class="text-muted text-truncate d-none d-sm-block">Status koneksi</small>
        </div>
      </div>
    </a>
  </div>
  @endif

  @if($currentUser && $currentUser->hasRole(1, 2, 3))
  <div class="col-6 col-md-3">
    <a href="{{ route('tagihan.rekap') }}" class="card text-decoration-none h-100 metric-card p-2 p-sm-3 border">
      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <div class="rounded-3 p-2 p-sm-3 bg-warning-subtle text-warning">
          <i class="mdi mdi-file-chart-outline fs-4"></i>
        </div>
        <div class="overflow-hidden">
          <h6 class="text-dark fw-bold mb-0 text-truncate" style="font-size: 0.875rem;">Rekapitulasi Kas</h6>
          <small class="text-muted text-truncate d-none d-sm-block">Laporan kasir</small>
        </div>
      </div>
    </a>
  </div>
  @endif
</div>

@if(!empty($tagihan))
{{-- Kolektor: daftar tagih. Nominal per pelanggan saja, tanpa total pendapatan. --}}
@php
  $periode = fn ($t) => Carbon\Carbon::create($t->tahun, $t->bulan, 1)->locale('id')->translatedFormat('M Y');
  $rupiah = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
@endphp
<div class="card mt-2 mt-sm-3">
  <div class="card-header pb-0 border-bottom-0">
    <ul class="nav nav-tabs card-header-tabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-belum" type="button" role="tab">
          Belum Bayar <span class="badge rounded-pill bg-danger ms-1">{{ $tagihan['jumlah_belum'] }}</span>
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sudah" type="button" role="tab">
          Sudah Bayar <span class="badge rounded-pill bg-success ms-1">{{ $tagihan['cicilan']->count() + $tagihan['jumlah_sudah'] }}</span>
        </button>
      </li>
    </ul>
  </div>
  <div class="tab-content p-0">
    <div class="tab-pane fade show active" id="tab-belum" role="tabpanel">
      <ul class="list-group list-group-flush">
        @forelse($tagihan['belum'] as $t)
        <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
          <div class="min-w-0">
            <div class="fw-semibold text-truncate">{{ $t->user->name ?? '-' }}</div>
            <small class="text-muted">{{ $periode($t) }}@if($t->tglJatuhTempo) · jatuh tempo {{ $t->tglJatuhTempo->locale('id')->translatedFormat('j M') }}@endif</small>
          </div>
          <div class="fw-bold text-danger text-nowrap flex-shrink-0">{{ $rupiah($t->total) }}</div>
        </li>
        @empty
        <li class="list-group-item text-center text-muted py-4">Tidak ada yang belum bayar sama sekali 🎉</li>
        @endforelse
      </ul>
      <div class="card-footer text-center py-2">
        <a href="{{ route('tagihan.index') }}" class="fw-semibold">Buka Tagihan Aktif untuk menagih <i class="mdi mdi-chevron-right"></i></a>
      </div>
    </div>
    <div class="tab-pane fade" id="tab-sudah" role="tabpanel">
      <ul class="list-group list-group-flush">
        {{-- Cicilan selalu di atas sampai lunas --}}
        @foreach($tagihan['cicilan'] as $t)
        <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
          <div class="min-w-0">
            <div class="fw-semibold text-truncate">{{ $t->user->name ?? '-' }}</div>
            <small class="text-muted">{{ $periode($t) }} · dibayar {{ $rupiah($t->terbayar) }}</small>
          </div>
          <div class="text-end flex-shrink-0">
            <span class="badge badge-status-partial">CICILAN</span>
            <div><small class="text-danger fw-semibold text-nowrap">sisa {{ $rupiah(max(0, $t->total - $t->terbayar)) }}</small></div>
          </div>
        </li>
        @endforeach
        @forelse($tagihan['sudah'] as $t)
        <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
          <div class="min-w-0">
            <div class="fw-semibold text-truncate">{{ $t->user->name ?? '-' }}</div>
            <small class="text-muted">{{ $periode($t) }}</small>
          </div>
          <div class="text-end flex-shrink-0">
            <span class="badge bg-success-subtle text-success border border-success-subtle">LUNAS</span>
            @if($t->tglBayar)<div><small class="text-muted text-nowrap">{{ $t->tglBayar->locale('id')->translatedFormat('j M') }}</small></div>@endif
          </div>
        </li>
        @empty
        @if($tagihan['cicilan']->isEmpty())
        <li class="list-group-item text-center text-muted py-4">Belum ada tagihan yang lunas bulan ini</li>
        @endif
        @endforelse
      </ul>
      <div class="card-footer text-center py-2">
        <a href="{{ route('tagihan.lunas') }}" class="fw-semibold">Lihat Riwayat Lunas <i class="mdi mdi-chevron-right"></i></a>
      </div>
    </div>
  </div>
</div>
@endif

@endsection
