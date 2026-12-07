<?php

namespace App\Services;

use App\Models\Lamtim_mikrotik;
use App\Models\Lamtim_ppp_traffic_bulanan;
use App\Models\Lamtim_user_mikrotik_details;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/**
 * Ringkasan Telegram pelanggan offline (lebih dari jeda, per ODP) dan online lagi.
 * Status koneksi dicatat oleh laporan MikroTik (PppEventController) dan pencocokan.
 */
class NotifikasiPpp
{
  private const GARIS = '━━━━━━━━━━━━━━━━';

  /** @var array<string,int> namaMikrotikUser => detik sesi terakhir sebelum putus */
  private array $uptime = [];

  /** @var array<int,int> id detail => total byte bulan ini */
  private array $pemakaian = [];

  public function __construct(private TelegramService $telegram, private MikrotikPpp $ppp)
  {
  }

  /** Kirim satu ringkasan bila ada isinya. @return string|null teks yang terkirim */
  public function jalankan(): ?string
  {
    if (!$this->telegram->aktif()) {
      return null;
    }

    $ambangWaktu = now()->subMinutes((int) config('services.ppp_notif.jeda_menit', 10));

    // Pemicu murah: ada pelanggan offline yang belum dikabari (hindari query MikroTik tiap menit)
    $adaKandidatBaru = $this->layak()->where('ppp_online', 0)->where('ppp_dikabari', 0)
      ->where('ppp_offline_sejak', '<=', $ambangWaktu)->exists();

    // Yang sudah dikabari lalu diisolir/dinonaktifkan: bukan "online kembali", cukup lepas penandanya
    // supaya tidak menggantung (dan dikabari lagi bila nanti aktif tapi masih offline)
    // id diambil dulu: MySQL menolak UPDATE yang subquery-nya membaca tabel yang sama
    $lepas = Lamtim_user_mikrotik_details::where('ppp_dikabari', 1)->whereNotIn('id', $this->layak()->select('id'))->pluck('id');
    Lamtim_user_mikrotik_details::whereIn('id', $lepas)->update(['ppp_dikabari' => 0]);
    $pulih = $this->layak()->with('user:id,name')->where('ppp_online', 1)->where('ppp_dikabari', 1)->get();

    if (!$adaKandidatBaru && $pulih->isEmpty()) {
      return null;
    }

    // Tampilkan SEMUA yang sekarang masih offline (termasuk yang sudah pernah dikabari),
    // bukan hanya yang baru — supaya tiap laporan memperlihatkan kondisi terkini:
    // offline pertama tetap ikut di laporan offline ke-2, dan tetap muncul saat yang lain pulih.
    $offline = $this->layak()->with(['user:id,name', 'odp:id,nama'])
      ->where('ppp_online', 0)
      ->where('ppp_offline_sejak', '<=', $ambangWaktu)
      ->get();
    $this->uptime = [];
    $offline = $this->saringDenganMikrotik($offline);

    // Pemicu sebenarnya setelah disaring: ada offline yang belum dikabari, atau ada yang pulih
    $adaOfflineBaru = $offline->contains(fn($p) => !$p->ppp_dikabari);
    if (!$adaOfflineBaru && $pulih->isEmpty()) {
      return null;
    }

    $this->pemakaian = Lamtim_ppp_traffic_bulanan::where('bulan', now()->format('Y-m'))
      ->whereIn('id_user_mikrotik_detail', $offline->pluck('id')->merge($pulih->pluck('id')))
      ->selectRaw('id_user_mikrotik_detail, bytes_in + bytes_out AS total')
      ->pluck('total', 'id_user_mikrotik_detail')->map(fn($v) => (int) $v)->all();

    $teks = implode("\n" . self::GARIS . "\n", array_filter([
      $this->kepala($offline->count(), $pulih->count()),
      $offline->isEmpty() ? '' : $this->blokJalur(),
      $this->blokOffline($offline), $this->blokPulih($pulih),
    ]));
    if (!$this->telegram->kirim($teks, true)) {
      return null; // dicoba lagi menit berikutnya; penanda belum diubah
    }

    // Bersyarat: laporan up/down yang datang selama Telegram mengirim tidak boleh tertimpa
    Lamtim_user_mikrotik_details::whereIn('id', $offline->pluck('id'))->where('ppp_online', 0)->update(['ppp_dikabari' => 1]);
    Lamtim_user_mikrotik_details::whereIn('id', $pulih->pluck('id'))->where('ppp_online', 1)->update(['ppp_dikabari' => 0, 'ppp_offline_sejak' => null]);
    return $teks;
  }

  /**
   * Cocokkan status dengan /ppp/active dan /ppp/secret: menutup laporan on-up/on-down yang
   * hilang, dan memberi tahu bila MikroTik tidak terjangkau (sekali) atau pulih (sekali).
   */
  public function cocokkan(int $idMikrotik): void
  {
    $kunci = "ppp-mikrotik-terjangkau:$idMikrotik";
    $nama = Lamtim_mikrotik::whereKey($idMikrotik)->value('nama') ?? "#$idMikrotik";

    try {
      [$aktif, $secret] = $this->ambil($idMikrotik);
    } catch (\RuntimeException $e) {
      // Pelanggan tidak diubah: putus ke MikroTik bukan berarti pelanggan offline
      if (Cache::get($kunci, true) && $this->telegram->kirim("⚠️ MikroTik $nama tidak terjangkau dari billing. Status pelanggan tidak bisa dipantau sampai MikroTik terjangkau lagi.")) {
        Cache::forever($kunci, false);
      }
      return;
    }
    if (!Cache::get($kunci, true) && $this->telegram->kirim("✅ MikroTik $nama terjangkau lagi. Pemantauan pelanggan berjalan normal.")) {
      Cache::forever($kunci, true);
    }

    $aktif = array_flip($aktif);
    $ipAktif = $this->ppp->aktifIp($idMikrotik);
    // Pelanggan tanpa idMikrotik hanya bisa dipastikan bila MikroTik aktif cuma satu
    $satuMikrotik = Lamtim_mikrotik::where('isActive', 1)->count() <= 1;
    $pelanggan = Lamtim_user_mikrotik_details::whereNotNull('namaMikrotikUser')
      ->where(fn($q) => $q->where('idMikrotik', $idMikrotik)->when($satuMikrotik, fn($w) => $w->orWhereNull('idMikrotik')))
      ->get();

    foreach ($pelanggan as $p) {
      $ubah = [];
      if (isset($aktif[$p->namaMikrotikUser])) {
        if ($p->ppp_online !== 1 && $p->ppp_online !== true) {
          $ubah = ['ppp_online' => 1] + ($p->ppp_dikabari ? [] : ['ppp_offline_sejak' => null]);
        }
        $ipBaru = $ipAktif[$p->namaMikrotikUser] ?? null;
        if ($ipBaru !== null && $ipBaru !== '' && $p->localAdress !== $ipBaru) {
          $ubah['localAdress'] = $ipBaru;
        }
      } elseif (!array_key_exists($p->namaMikrotikUser, $secret)) {
        // Secret sudah dihapus di MikroTik: bukan gangguan, jangan dilaporkan offline
      } elseif ($p->ppp_online === null) {
        // Belum pernah terlihat online (mis. pemasangan belum selesai): jangan dilaporkan offline
      } elseif ($p->ppp_online || !$p->ppp_offline_sejak) {
        $ubah = ['ppp_online' => 0, 'ppp_offline_sejak' => $p->ppp_offline_sejak ?? now()];
      }
      if (array_key_exists($p->namaMikrotikUser, $secret) && (bool) $p->ppp_secret_nonaktif !== $secret[$p->namaMikrotikUser]) {
        $ubah['ppp_secret_nonaktif'] = $secret[$p->namaMikrotikUser] ? 1 : 0;
        // Secret diaktifkan lagi tapi masih offline: lama offline dihitung dari sekarang, bukan sejak diisolir
        if (!$secret[$p->namaMikrotikUser] && !isset($aktif[$p->namaMikrotikUser])) {
          $ubah['ppp_offline_sejak'] = now();
        }
      }
      if ($ubah) {
        $p->update($ubah);
      }
    }

    try {
      $this->catatTraffic($idMikrotik, $pelanggan);
    } catch (\Throwable $e) {
      // Kegagalan membaca traffic/log tidak boleh mengganggu pemantauan status offline/online,
      // tapi dicatat supaya traffic yang berhenti tercatat (mis. migrasi belum dijalankan) ketahuan
      \Illuminate\Support\Facades\Log::warning("Pencatatan traffic MikroTik #$idMikrotik gagal: " . $e->getMessage());
    }
  }

  /**
   * Catat pemakaian traffic bulanan (kombinasi log `logged out` + counter `/interface/print` aktif).
   */
  private function catatTraffic(int $idMikrotik, Collection $pelanggan): void
  {
    $byUser = $pelanggan->keyBy('namaMikrotikUser');
    if ($byUser->isEmpty()) {
      return;
    }

    $lastRx = [];
    $lastTx = [];
    $origRx = [];
    $origTx = [];
    foreach ($pelanggan as $p) {
      $lastRx[$p->id] = $origRx[$p->id] = (int) ($p->ppp_last_rx_byte ?? 0);
      $lastTx[$p->id] = $origTx[$p->id] = (int) ($p->ppp_last_tx_byte ?? 0);
    }

    $deltaIn = [];
    $deltaOut = [];

    // 1. Tutup sisa byte sesi yang baru putus dari log `logged out`
    // Kursor disimpan di DB, bukan cache: cache:clear saat deploy tidak boleh membuat log dihitung ulang.
    // Cache lama hanya dibaca sekali sebagai peralihan.
    $cacheKey = "ppp-traffic-last-log:$idMikrotik";
    $kursor = DB::table('lamtim_mikrotiks')->where('id', $idMikrotik)->value('ppp_log_kursor');
    $state = $kursor ? json_decode($kursor, true) : Cache::get($cacheKey);
    // Belum ada kursor sama sekali: log yang ada tidak diketahui sudah dihitung atau belum, jadi hanya
    // ditandai sebagai titik awal (lebih baik kurang sedikit daripada dobel)
    $titikAwal = !is_array($state) || ($state['time'] ?? null) === null;
    $lastTime = $state['time'] ?? null;
    $lastHashes = array_flip($state['hashes'] ?? []);
    $newestTime = $lastTime;
    $newestHashes = $state['hashes'] ?? [];

    foreach ($this->ppp->logLoggedOut($idMikrotik) as $entry) {
      if ($entry['time'] === '' || ($lastTime !== null && $entry['time'] < $lastTime)) {
        continue;
      }
      if ($lastTime !== null && $entry['time'] === $lastTime && isset($lastHashes[$entry['hash']])) {
        continue;
      }
      if ($newestTime === null || $entry['time'] > $newestTime) {
        $newestTime = $entry['time'];
        $newestHashes = [$entry['hash']];
      } elseif ($entry['time'] === $newestTime) {
        $newestHashes[] = $entry['hash'];
      }

      if (!$titikAwal && ($p = $byUser->get($entry['user']))) {
        $id = $p->id;
        $deltaIn[$id] = ($deltaIn[$id] ?? 0) + max(0, $entry['in'] - ($lastRx[$id] ?? 0));
        $deltaOut[$id] = ($deltaOut[$id] ?? 0) + max(0, $entry['out'] - ($lastTx[$id] ?? 0));
        $lastRx[$id] = 0;
        $lastTx[$id] = 0;
      }
    }

    // Waktu kursor selalu dari log router, bukan jam server (jam router bisa beda/selisih zona)
    if ($newestTime !== null) {
      $baru = ['time' => $newestTime, 'hashes' => array_values(array_unique($newestHashes))];
      DB::table('lamtim_mikrotiks')->where('id', $idMikrotik)->update(['ppp_log_kursor' => json_encode($baru)]);
      Cache::forget($cacheKey);
    }

    // 2. Hitung pertambahan byte sesi yang sedang aktif dari `/interface/print`
    foreach ($this->ppp->interfacePpp($idMikrotik) as $user => $cnt) {
      if (!($p = $byUser->get($user))) {
        continue;
      }
      $id = $p->id;
      $prevRx = $lastRx[$id] ?? 0;
      $prevTx = $lastTx[$id] ?? 0;
      $deltaIn[$id] = ($deltaIn[$id] ?? 0) + ($cnt['rx'] >= $prevRx ? ($cnt['rx'] - $prevRx) : $cnt['rx']);
      $deltaOut[$id] = ($deltaOut[$id] ?? 0) + ($cnt['tx'] >= $prevTx ? ($cnt['tx'] - $prevTx) : $cnt['tx']);
      $lastRx[$id] = $cnt['rx'];
      $lastTx[$id] = $cnt['tx'];
    }

    // 3. Simpan counter terakhir & akumulasi bulanan
    $bulan = now()->format('Y-m');
    foreach ($pelanggan as $p) {
      $id = $p->id;
      if ($lastRx[$id] !== $origRx[$id] || $lastTx[$id] !== $origTx[$id]) {
        Lamtim_user_mikrotik_details::whereKey($id)->update([
          'ppp_last_rx_byte' => $lastRx[$id],
          'ppp_last_tx_byte' => $lastTx[$id],
        ]);
      }

      $addIn = $deltaIn[$id] ?? 0;
      $addOut = $deltaOut[$id] ?? 0;
      if ($addIn > 0 || $addOut > 0) {
        $row = Lamtim_ppp_traffic_bulanan::firstOrCreate(
          ['id_user_mikrotik_detail' => $id, 'bulan' => $bulan],
          ['bytes_in' => 0, 'bytes_out' => 0]
        );
        $row->increment('bytes_in', $addIn);
        $row->increment('bytes_out', $addOut);
      }
    }
  }

  /** Ambil daftar aktif dan secret; coba sekali lagi setelah jeda (mis. MikroTik sedang reboot). */
  private function ambil(int $idMikrotik): array
  {
    try {
      return [$this->ppp->aktif($idMikrotik), $this->ppp->secretNonaktif($idMikrotik)];
    } catch (\RuntimeException) {
      if (($detik = (int) config('services.ppp_notif.ulang_detik', 30)) > 0) {
        sleep($detik);
      }
      return [$this->ppp->aktif($idMikrotik), $this->ppp->secretNonaktif($idMikrotik)];
    }
  }

  /** Pelanggan yang boleh dikabari: akun aktif, tidak diisolir, secret aktif. */
  private function layak(): Builder
  {
    return Lamtim_user_mikrotik_details::query()
      ->whereHas('user', fn($q) => $q->where('isActive', 1))
      ->where(fn($q) => $q->where('statusIsolir', '!=', 1)->orWhereNull('statusIsolir'))
      ->where('ppp_secret_nonaktif', 0);
  }

  /**
   * Cek ke MikroTik sebelum mengirim; bila tidak terjangkau, lewati pengecekan.
   * - Secret nonaktif: pemilik mengisolir dari Winbox, yang tidak dilaporkan ke billing.
   * - Ternyata aktif: laporan "up" hilang (billing restart, jaringan), jadi bukan offline.
   */
  private function saringDenganMikrotik(Collection $baru): Collection
  {
    foreach ($baru->whereNotNull('idMikrotik')->groupBy('idMikrotik') as $idMikrotik => $grup) {
      try {
        $nonaktif = $this->ppp->secretNonaktif((int) $idMikrotik);
        $aktif = array_flip($this->ppp->aktif((int) $idMikrotik));
      } catch (\RuntimeException) {
        continue;
      }
      try {
        // Log urut lama ke baru: entri terakhir per user = sesi yang barusan putus
        foreach ($this->ppp->logLoggedOut((int) $idMikrotik) as $log) {
          $this->uptime[$log['user']] = $log['uptime'];
        }
      } catch (\Throwable) {
        // Lama online hanya pelengkap laporan
      }
      $isolir = $grup->filter(fn($p) => $nonaktif[$p->namaMikrotikUser] ?? false);
      $online = $grup->filter(fn($p) => isset($aktif[$p->namaMikrotikUser]));
      Lamtim_user_mikrotik_details::whereIn('id', $isolir->pluck('id'))->update(['ppp_secret_nonaktif' => 1]);
      Lamtim_user_mikrotik_details::whereIn('id', $online->pluck('id'))->update(['ppp_online' => 1, 'ppp_offline_sejak' => null]);
      $buang = $isolir->pluck('id')->merge($online->pluck('id'));
      $baru = $baru->reject(fn($p) => $buang->contains($p->id));
    }
    return $baru->values();
  }

  private function kepala(int $offline, int $pulih): string
  {
    return "📡 <b>LAPORAN JARINGAN</b>\n🕒 " . now()->locale('id')->translatedFormat('d M Y · H:i')
      . "\n\n🔴 Offline: <b>$offline</b>   🟢 Pulih: <b>$pulih</b>";
  }

  /** Teks dari database masuk pesan parse_mode HTML: wajib di-escape. */
  private function e(?string $teks): string
  {
    return htmlspecialchars($teks ?? '-', ENT_NOQUOTES);
  }

  private function blokOffline(Collection $baru): string
  {
    if ($baru->isEmpty()) {
      return '';
    }
    $ambang = (int) config('services.ppp_notif.ambang_massal', 3);
    $baris = ['🔴 <b>PELANGGAN OFFLINE</b>'];

    // toBase(): groupBy pada Eloquent Collection mengembalikan Eloquent Collection, dan except()
    // di situ mengira isinya Model (memanggil getKey) → error. Base Collection aman.
    $perOdp = $baru->groupBy(fn($p) => $p->odp->nama ?? '')->toBase()->sortKeys();
    if ($perOdp->has('')) { // "Tanpa ODP" paling akhir
      $perOdp = $perOdp->except('')->put('', $perOdp->get(''));
    }
    foreach ($perOdp as $namaOdp => $grup) {
      $baris[] = '';
      $idOdp = $grup->first()->idOdp;
      // Hitungan massal memakai semua yang sedang offline di ODP itu, termasuk yang sudah dikabari
      $offline = $idOdp ? $this->layak()->where('idOdp', $idOdp)->where('ppp_online', 0)->count() : 0;
      $total = $idOdp ? $this->layak()->where('idOdp', $idOdp)->count() : 0;
      $baris[] = '📍 <b>' . ($namaOdp === '' ? 'Tanpa ODP' : 'ODP ' . $this->e($namaOdp)) . '</b>';
      if ($idOdp && $offline >= $ambang) {
        $baris[] = "⚠️ <i>Kemungkinan gangguan: $offline dari $total offline</i>";
      }
      $baris[] = $this->tabel($grup, fn($p) => [
        'Offline' => $this->lama($p->ppp_offline_sejak),
        'Online' => isset($this->uptime[$p->namaMikrotikUser]) ? $this->durasi($this->uptime[$p->namaMikrotikUser]) : null,
        'Pakai' => $this->infoPemakaian($p->id),
      ]);
    }
    return implode("\n", $baris);
  }

  /**
   * Dugaan putus di jalur atas: ODP induk, ODC (termasuk ODC berinduk ODC), atau OLT.
   * Simpul ditandai bila offline di bawahnya tersebar di ≥ ambang cabang DAN ≥ rasio pelanggannya
   * offline (dua ODP tak berhubungan yang kebetulan mati bersamaan tidak membuat OLT ditandai).
   * Hanya simpul teratas yang dilaporkan: ODC putus tidak diulang di tiap ODP bawahnya.
   */
  private function blokJalur(): string
  {
    $odp = DB::table('lamtim_odps')->whereNull('deleted_at')->get(['id', 'nama', 'idOdp', 'idOdc', 'idOlt'])->keyBy('id');
    $odc = DB::table('lamtim_odcs')->whereNull('deleted_at')->get(['id', 'nama', 'idOdc', 'idOlt'])->keyBy('id');
    $olt = DB::table('lamtim_olts')->whereNull('deleted_at')->pluck('nama', 'id');

    // Induk satu simpul: ODP → ODP induk, lalu ODC, lalu OLT; ODC → ODC induk, lalu OLT
    $induk = function (string $simpul) use ($odp, $odc, $olt): ?string {
      [$jenis, $id] = explode(':', $simpul);
      $baris = $jenis === 'odp' ? $odp->get($id) : ($jenis === 'odc' ? $odc->get($id) : null);
      if (!$baris) {
        return null;
      }
      if ($jenis === 'odp' && $baris->idOdp && $odp->has($baris->idOdp) && $baris->idOdp != $id) {
        return "odp:$baris->idOdp";
      }
      if ($baris->idOdc && $odc->has($baris->idOdc) && !($jenis === 'odc' && $baris->idOdc == $id)) {
        return "odc:$baris->idOdc";
      }
      return $baris->idOlt && $olt->has($baris->idOlt) ? "olt:$baris->idOlt" : null;
    };
    // Rantai dari simpul ke akar; penjaga loop untuk data induk yang melingkar
    $rantai = function (string $simpul) use ($induk): array {
      $jalur = [$simpul];
      while (($atas = $induk(end($jalur))) !== null && !in_array($atas, $jalur, true)) {
        $jalur[] = $atas;
      }
      return $jalur;
    };

    $total = [];
    $mati = [];
    $cabang = [];
    $cache = [];
    $pelanggan = $this->layak()->whereNotNull('idOdp')->get(['id', 'idOdp', 'ppp_online']);
    foreach ($pelanggan as $p) {
      if (!$odp->has($p->idOdp)) {
        continue;
      }
      // "self:" = pelanggan yang langsung menempel di ODP itu, dihitung sebagai satu cabang
      $jalur = $cache[$p->idOdp] ??= array_merge(["self:$p->idOdp"], $rantai("odp:$p->idOdp"));
      $offline = $p->ppp_online !== null && !$p->ppp_online;
      for ($i = 1; $i < count($jalur); $i++) {
        $total[$jalur[$i]] = ($total[$jalur[$i]] ?? 0) + 1;
        if ($offline) {
          $mati[$jalur[$i]] = ($mati[$jalur[$i]] ?? 0) + 1;
          $cabang[$jalur[$i]][$jalur[$i - 1]] = true;
        }
      }
    }

    $ambang = (int) config('services.ppp_notif.ambang_jalur', 2);
    $rasio = (float) config('services.ppp_notif.rasio_jalur', 0.5);
    $tanda = array_filter(array_keys($cabang), fn($s) => count($cabang[$s]) >= $ambang && $mati[$s] / $total[$s] >= $rasio);
    // Buang simpul yang induknya juga ditandai
    $teratas = array_filter($tanda, fn($s) => !array_intersect(array_slice($rantai($s), 1), $tanda));
    if (!$teratas) {
      return '';
    }
    usort($teratas, fn($a, $b) => $mati[$b] <=> $mati[$a]);

    $nama = function (string $simpul) use ($odp, $odc, $olt): string {
      [$jenis, $id] = explode(':', $simpul);
      $teks = match ($jenis) {
        'odp' => $odp->get($id)?->nama,
        'odc' => $odc->get($id)?->nama,
        default => $olt->get($id),
      };
      return strtoupper($jenis) . ' ' . $this->e($teks);
    };
    $baris = ['⚠️ <b>DUGAAN PUTUS JALUR</b>'];
    foreach ($teratas as $s) {
      $baris[] = '📍 <b>' . $nama($s) . "</b>: {$mati[$s]} dari {$total[$s]} pelanggan offline di " . count($cabang[$s]) . ' cabang';
    }
    return implode("\n", $baris);
  }

  private function blokPulih(Collection $pulih): string
  {
    if ($pulih->isEmpty()) {
      return '';
    }
    return "🟢 <b>ONLINE KEMBALI</b>\n" . $this->tabel($pulih, fn($p) => [
      'Offline' => $this->lama($p->ppp_offline_sejak),
      'Pakai' => $this->infoPemakaian($p->id),
    ]);
  }

  /**
   * Daftar pelanggan dalam satu blok monospace: nama dan username sebaris, rincian berlabel rata di bawahnya.
   * @param callable(mixed): array<string,?string> $rincian label => nilai (null = baris dilewati)
   */
  private function tabel(Collection $grup, callable $rincian): string
  {
    $grup = $grup->sortBy(fn($p) => $p->user->name ?? '')->values();
    // Nama dipotong supaya kolom username tetap muat di layar HP
    $nama = $grup->map(fn($p) => mb_strimwidth($p->user->name ?? '-', 0, 16, '…'));
    $lebarNama = $nama->max(fn($n) => mb_strlen($n));
    $lebarNo = strlen((string) $grup->count());
    $indent = str_repeat(' ', $lebarNo + 2);

    $entri = [];
    foreach ($grup as $i => $p) {
      $no = str_pad((string) ($i + 1), $lebarNo, ' ', STR_PAD_LEFT);
      $baris = ["$no. " . $this->e($nama[$i]) . str_repeat(' ', $lebarNama - mb_strlen($nama[$i]) + 2) . $this->e($p->namaMikrotikUser)];
      foreach (array_filter($rincian($p)) as $label => $nilai) {
        $baris[] = $indent . str_pad($label, 7) . " : $nilai";
      }
      $entri[] = implode("\n", $baris);
    }
    // Baris kosong antarpelanggan supaya tidak terlihat menyatu
    return '<pre>' . implode("\n\n", $entri) . '</pre>';
  }

  private function infoPemakaian(int $id): ?string
  {
    return isset($this->pemakaian[$id]) ? $this->ukuran($this->pemakaian[$id]) . ' bulan ini' : null;
  }

  private function ukuran(int $byte): string
  {
    foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3, 'MB' => 1024 ** 2] as $satuan => $besar) {
      if ($byte >= $besar) {
        return number_format($byte / $besar, 1, ',', '.') . " $satuan";
      }
    }
    return number_format($byte / 1024, 0, ',', '.') . ' KB';
  }

  private function lama($sejak): string
  {
    $menit = $sejak ? (int) Carbon::parse($sejak)->diffInMinutes(now()) : 0;
    return $menit < 60 ? "$menit menit" : intdiv($menit, 60) . ' jam ' . ($menit % 60) . ' menit';
  }

  private function durasi(int $detik): string
  {
    $hari = intdiv($detik, 86400);
    $jam = intdiv($detik % 86400, 3600);
    $menit = intdiv($detik % 3600, 60);
    if ($hari > 0) {
      return "$hari hari $jam jam";
    }
    return $jam > 0 ? "$jam jam $menit menit" : "$menit menit";
  }
}
