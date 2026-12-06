<?php

/**
 * Tempat khusus untuk menyimpan dan mengelola query database.
 * Mengakses database (Model, Query Builder, dll)
 * Menyediakan data mentah ke Service
 * Menyembunyikan kompleksitas query dari controller
 */

namespace App\Repositories;

use App\Models\Lamtim_diskon;
use App\Models\Lamtim_tagihans;
use App\Models\Lamtim_transaksi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Yajra\DataTables\DataTables;

class TagihanRepository
{
  protected $model;

  public function __construct()
  {
    $this->model = new Lamtim_tagihans();
  }

  public function getAll()
  {
    return $this->model::all(); // atau with() kalau butuh relasi
  }

  public function create(array $data)
  {
    return $this->model::create($data);
  }
  public function update(array $data, string $id)
  {
    $mikrotik = $this->model::findOrFail($id);
    $mikrotik->update($data);
    return $mikrotik;
  }
  public function deleteById(int $id): bool
  {
    $tagihan = $this->model::find($id);

    if (!$tagihan) {
      return false;
    }

    return $tagihan->delete();
  }

  public function find($id)
  {
    return $this->model::find($id);
  }

  public function findByIdWithLock($id)
  {
    return $this->model->with('paket:id,nama', 'user:id,name')->where('id', $id)->lockForUpdate()->first();
  }


  /**
   * Query (belum dieksekusi) untuk tabel tagihan. Paging, cari & urut dikerjakan database.
   * $adaUangMasuk = true: lunas + cicilan berjalan (halaman Lunas); false: hanya pakai $where.
   */
  public function queryTagihan(array $where = [], bool $adaUangMasuk = false)
  {
    $query = $this->model::query()
      ->select('lamtim_tagihans.*')
      ->with([
        'paket:id,nama,price',
        'user:id,name,julukan,wa,email',
        'transaksis:id,idTagihan,idUser,total,metodeBayar,tglBayar,prosesNama,keterangan'
      ]);

    if ($adaUangMasuk) {
      $query->where(function ($q) {
        $q->where('statusBayar', 1)
          ->orWhere(fn ($sub) => $sub->where('statusBayar', 0)->where('terbayar', '>', 0));
      });
    }

    if (!empty($where)) {
      $query->where($where);
    }

    return $query;
  }

  /**
   * Prabayar: tagihan periode X jatuh tempo di bulan X juga, pada tanggal milik pelanggan
   * (hanya tanggalnya yang dipakai). Tanggal 29–31 dibatasi ke hari terakhir bulan pendek.
   */
  public static function jatuhTempo($tglPelanggan, Carbon $periode): Carbon
  {
    $hari = $tglPelanggan
      ? Carbon::parse($tglPelanggan)->day
      : config('billing.jatuh_tempo_default', 10);

    return $periode->copy()->startOfMonth()->day(min($hari, $periode->daysInMonth));
  }

  /**
   * PPN dihitung dari harga setelah diskon (DPP). Hasil: [ppn, total], total tidak pernah negatif.
   */
  public static function hitungTotal(float $harga, float $diskon, float $persenPpn): array
  {
    $dpp = max(0, $harga - $diskon);
    $ppn = round($dpp * $persenPpn / 100);

    return [$ppn, $dpp + $ppn];
  }

  /**
   * Pelanggan yang ditagih pada generate bulan $now (dipakai generate & pratinjau, supaya hitungannya sama).
   * $diisolir = true mengembalikan pelanggan yang lolos syarat lain tapi dilewati karena sedang diisolir.
   */
  private function queryPelangganDitagih(Carbon $now, bool $diisolir = false)
  {
    return User::where('idRole', 5)
      ->where('isActive', 1)
      ->whereHas('user_mikrotik', function ($q) use ($diisolir) {
        // Disengaja (keputusan pemilik, Des 2026): pelanggan yang sedang diisolir
        // saat tagihan dibuat tidak ditagih untuk bulan itu.
        $q->where('statusIsolir', $diisolir ? 1 : 0);
      })
      ->whereHas('user_detail', function ($q) use ($now) {
        $q->where('statusTagihan', 1)
          // pelanggan baru dilewati sampai bulan "mulai ditagih" (masa PSB)
          ->where(fn ($m) => $m->whereNull('mulaiTagih')->orWhere('mulaiTagih', '<=', $now->copy()->startOfMonth()->toDateString()));
      });
  }

  /** Pratinjau generate bulan berjalan: berapa tagihan akan dibuat & berapa dilewati */
  public function pratinjauGenerate(): array
  {
    $now = Carbon::now();
    $ditagih = $this->queryPelangganDitagih($now)->pluck('id');
    $sudahAda = $this->model::where('bulan', $now->month)
      ->where('tahun', $now->year)
      ->whereIn('idUser', $ditagih)
      ->count();

    return [
      'bulan' => $now->month,
      'tahun' => $now->year,
      'akan_dibuat' => $ditagih->count() - $sudahAda,
      'sudah_ada' => $sudahAda,
      'isolir' => $this->queryPelangganDitagih($now, true)->count(),
    ];
  }

  /**
   * Rincian tagihan pelanggan untuk satu periode (dipakai generate & bayar di muka, supaya hitungannya sama).
   * Butuh relasi user_mikrotik.paket.kategori dan user_detail. Mengembalikan ['error' => ...] bila tidak bisa ditagih.
   */
  public function rincianTagihan(User $user, Carbon $periode): array
  {
    // Diskon khusus periode ini — harus cocok bulan DAN tahun, dan belum dihapus
    $diskonPeriode = Lamtim_diskon::where('idUser', $user->id)
      ->where('bulan', $periode->month)
      ->where('tahun', $periode->year)
      ->whereNull('deleted_at')
      ->first();
    // Diskon periode menggantikan diskon tetap pelanggan
    $nilaiDiskon = $diskonPeriode
      ? (float) $diskonPeriode->nominal
      : (float) ($user->user_mikrotik->diskon ?? 0);

    $paketUser = $user->user_mikrotik->paket ?? null;
    $hargaPaket = (float) ($paketUser->price ?? 0);

    // Pengaman: paket berbayar yang harganya 0 (mis. ter-reset oleh sinkron MikroTik
    // atau belum diatur) jangan sampai jadi tagihan "gratis/lunas" otomatis.
    $isKategoriGratis = $paketUser && (
      stripos((string) optional($paketUser->kategori)->nama, 'gratis') !== false
      || stripos((string) $paketUser->nama, 'gratis') !== false
    );
    if ($hargaPaket <= 0 && !$isKategoriGratis) {
      return ['error' => 'Dilewati: harga paket "' . ($paketUser->nama ?? '-') . '" masih Rp 0. Atur harganya di menu Paket Internet.'];
    }

    // PPN hanya dikenakan jika statusPpn pada profil pelanggan bernilai 1 (Aktif)
    $isPpnActive = (int) optional($user->user_detail)->statusPpn === 1;
    [$ppn, $total] = self::hitungTotal($hargaPaket, $nilaiDiskon, $isPpnActive ? config('billing.ppn', 11) : 0);

    return [
      'harga' => $hargaPaket,
      'diskon' => $nilaiDiskon,
      'ppn' => $ppn,
      'total' => $total,
      'idPaket' => $user->user_mikrotik->idPaket ?? null,
      'namaPaket' => $paketUser->nama ?? 'Paket Internet',
    ];
  }

  /**
   * Rencana bayar di muka: periode berikutnya setelah tagihan terakhir pelanggan
   * (paling awal bulan berjalan / bulan mulai ditagih), sebanyak $jumlah bulan.
   * Mengembalikan ['error' => ...] atau ['user' => User, 'periode' => [[bulan, tahun, rincian...], ...]].
   */
  public function rencanaBayarDimuka(int $idUser, int $jumlah, bool $kunci = false): array
  {
    $query = User::with(['user_mikrotik.paket.kategori', 'user_detail'])->where('id', $idUser);
    $user = $kunci ? $query->lockForUpdate()->first() : $query->first();

    if (!$user || (int) $user->idRole !== 5 || (int) $user->isActive !== 1) {
      return ['error' => 'Pelanggan tidak ditemukan atau tidak aktif'];
    }
    if ((int) optional($user->user_detail)->statusTagihan !== 1) {
      return ['error' => 'Pelanggan ini tidak ditagih (status tagihan nonaktif)'];
    }
    if (!$user->user_mikrotik) {
      return ['error' => 'Pelanggan belum punya paket internet'];
    }
    // Sama dengan generate: pelanggan yang sedang diisolir tidak ditagih
    if ((int) $user->user_mikrotik->statusIsolir === 1) {
      return ['error' => 'Pelanggan sedang diisolir. Aktifkan dulu sebelum bayar di muka.'];
    }
    if ($this->model::where('idUser', $idUser)->where('statusBayar', 0)->exists()) {
      return ['error' => 'Pelanggan masih punya tagihan belum lunas. Lunasi tunggakan dulu sebelum bayar di muka.'];
    }

    $awal = Carbon::now()->startOfMonth();
    $terakhir = $this->model::where('idUser', $idUser)->orderByDesc('tahun')->orderByDesc('bulan')->first(['bulan', 'tahun']);
    if ($terakhir) {
      $setelahTerakhir = Carbon::create($terakhir->tahun, $terakhir->bulan, 1)->addMonth();
      if ($setelahTerakhir->gt($awal)) $awal = $setelahTerakhir;
    }
    $mulaiTagih = optional($user->user_detail)->mulaiTagih;
    if ($mulaiTagih && Carbon::parse($mulaiTagih)->startOfMonth()->gt($awal)) {
      $awal = Carbon::parse($mulaiTagih)->startOfMonth();
    }

    $periode = [];
    for ($i = 0; $i < $jumlah; $i++) {
      $p = $awal->copy()->addMonths($i);
      $rincian = $this->rincianTagihan($user, $p);
      if (isset($rincian['error'])) return $rincian;
      if ($rincian['total'] <= 0) {
        return ['error' => 'Paket pelanggan ini gratis, tidak perlu bayar di muka'];
      }
      $periode[] = ['bulan' => $p->month, 'tahun' => $p->year, 'tglJatuhTempo' => self::jatuhTempo(optional($user->user_detail)->tglJatuhTempo, $p)] + $rincian;
    }

    return ['user' => $user, 'periode' => $periode];
  }

  /**
   * Bayar di muka: buat tagihan periode berikutnya langsung LUNAS + transaksinya.
   * Generate bulanan otomatis melewati periode ini karena tagihannya sudah ada.
   */
  public function bayarDimuka(int $idUser, int $jumlah, string $metode, ?string $keterangan, float $totalDisetujui): array
  {
    return DB::transaction(function () use ($idUser, $jumlah, $metode, $keterangan, $totalDisetujui) {
      $rencana = $this->rencanaBayarDimuka($idUser, $jumlah, true);
      if (isset($rencana['error'])) return $rencana;

      // Total harus sama dengan yang sudah dikonfirmasi kasir (harga/periode bisa berubah sejak pratinjau)
      if (abs(collect($rencana['periode'])->sum('total') - $totalDisetujui) > 0.5) {
        return ['error' => 'Nominal berubah sejak pratinjau (harga paket atau tagihan baru saja diperbarui). Periksa ulang lalu proses lagi.'];
      }

      $now = Carbon::now();
      foreach ($rencana['periode'] as $p) {
        $tagihan = $this->model::create([
          'idUser' => $idUser,
          'idPaket' => $p['idPaket'],
          'noTagihan' => strtoupper($idUser . '-' . $p['bulan'] . $p['tahun'] . '-' . uniqid()),
          'bulan' => $p['bulan'],
          'tahun' => $p['tahun'],
          'tglJatuhTempo' => $p['tglJatuhTempo'],
          'create_by' => Auth::id(),
          'statusBayar' => 1,
          'terbayar' => $p['total'],
          'tglBayar' => $now,
          'prosesBy' => Auth::id(),
          'prosesNama' => Auth::user()->name,
          'metode' => $metode,
          'aksi' => 'Bayar Dimuka',
          'harga' => $p['harga'],
          'ppn' => $p['ppn'],
          'diskon' => $p['diskon'],
          'total' => $p['total'],
        ]);

        Lamtim_transaksi::create([
          'idUser' => $idUser,
          'idTagihan' => $tagihan->getRawOriginal('id'),
          'metodeBayar' => $metode,
          'namaPaket' => $p['namaPaket'],
          'tglBayar' => $now,
          'prosesBy' => Auth::id(),
          'prosesNama' => Auth::user()->name,
          'harga' => $p['harga'],
          'ppn' => $p['ppn'],
          'diskon' => $p['diskon'],
          'total' => $p['total'],
          'keterangan' => $keterangan ?: "Bayar di muka periode {$p['bulan']}/{$p['tahun']}",
        ]);
      }

      return $rencana;
    });
  }

  public function generateTagihanBulananRepo()
  {
    $result = [
      'inserted' => 0,
      'gratis' => 0,
      'skipped' => 0,
      'errors' => [],
      //'processed_users' => [],
    ];

    // Waktu diambil sekali agar periode & tanggal konsisten sepanjang proses
    $now = Carbon::now();

    $users = $this->queryPelangganDitagih($now)
      ->with(['user_mikrotik:id,idUser,idPaket,diskon'])
      ->with(['user_mikrotik.paket:id,idKategori,nama,price'])
      ->with(['user_mikrotik.paket.kategori:id,nama'])
      ->with(['user_detail:id,idUser,statusPpn,statusTagihan,tglJatuhTempo'])
      ->get(['id', 'name', 'isActive']);

    // Tagihan periode ini yang sudah ada, dimuat sekali (hindari query per pelanggan)
    $sudahAda = array_flip($this->model::where('bulan', $now->month)
      ->where('tahun', $now->year)
      ->pluck('idUser')
      ->all());

    foreach ($users as $user) {

      try {
        if (isset($sudahAda[$user->id])) {
          $result['skipped']++;
          continue;
        }

        $rincian = $this->rincianTagihan($user, $now);
        if (isset($rincian['error'])) {
          $result['errors'][] = ['user_id' => $user->id, 'message' => $rincian['error']];
          continue;
        }
        ['harga' => $hargaPaket, 'diskon' => $nilaiDiskon, 'ppn' => $ppn, 'total' => $finalTotal] = $rincian;

        // Opsi B User Gratisan: Jika total <= 0, otomatis langsung berstatus LUNAS (Gratis)
        $isGratis = ($finalTotal <= 0);

        DB::beginTransaction();

        $tagihan = $this->model::create([
          'idUser' => $user->id,
          'idPaket' => $user->user_mikrotik->idPaket,
          'noTagihan' => strtoupper($user->id . '-' . $now->month . $now->year . '-' . uniqid()),
          'bulan' => $now->month,
          'tahun' => $now->year,
          'tglJatuhTempo' => self::jatuhTempo(optional($user->user_detail)->tglJatuhTempo, $now),
          'create_by' => Auth::id() ?? 1,
          'statusBayar' => $isGratis ? 1 : 0,
          'terbayar' => 0,
          'tglBayar' => $isGratis ? $now : null,
          'prosesBy' => $isGratis ? (Auth::id() ?? 1) : null,
          'prosesNama' => $isGratis ? (Auth::check() ? Auth::user()->name : 'Sistem') : null,
          'metode' => $isGratis ? 'gratis' : null,
          'aksi' => $isGratis ? 'Gratis' : 'Penagihan',
          'harga' => $hargaPaket,
          'ppn' => $ppn,
          'diskon' => $nilaiDiskon,
          'total' => $finalTotal,
        ]);

        if ($isGratis) {
          $rawTagihanId = $tagihan->getRawOriginal('id');
          Lamtim_transaksi::create([
            'idUser' => $user->id,
            'idTagihan' => $rawTagihanId,
            'metodeBayar' => 'gratis',
            'namaPaket' => optional($user->user_mikrotik->paket)->nama ?? 'Paket Gratis',
            'tglBayar' => $now,
            'prosesBy' => Auth::id() ?? 1,
            'prosesNama' => Auth::check() ? Auth::user()->name : 'Sistem',
            'harga' => $hargaPaket,
            'ppn' => $ppn,
            'diskon' => $nilaiDiskon,
            'total' => 0,
            'keterangan' => 'Paket Gratis / Bebas Biaya',
          ]);
          $result['gratis'] = ($result['gratis'] ?? 0) + 1;
        }

        DB::commit();
        $result['inserted']++;
        //$result['processed_users'][] = $user->id;
      } catch (QueryException $e) {
        DB::rollBack();
        // MySQL 1062 = duplicate key (idUser, bulan, tahun): tagihan sudah dibuat
        // oleh proses generate lain yang berjalan bersamaan → anggap dilewati.
        // Error 23000 lain (FK, NOT NULL) tetap dicatat sebagai error.
        if (($e->errorInfo[1] ?? null) === 1062) {
          $result['skipped']++;
          continue;
        }
        $result['errors'][] = [
          'user_id' => $user->id,
          'message' => 'Gagal menyimpan tagihan',
        ];
        Log::error("Generate tagihan user {$user->id} gagal: " . $e->getMessage());
      } catch (\Exception $e) {
        if (DB::transactionLevel() > 0) DB::rollBack();
        $result['errors'][] = [
          'user_id' => $user->id,
          'message' => 'Gagal menyimpan tagihan',
        ];
        Log::error("Generate tagihan user {$user->id} gagal: " . $e->getMessage());
      }
    }

    return $result;
  }
}
