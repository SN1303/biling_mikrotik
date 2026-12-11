<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Lamtim_setoran;
use App\Models\User;
use App\Repositories\TagihanRepository;
use App\Services\TagihanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;


class TagihanController extends Controller
{
  protected TagihanService $service;

  public function __construct()
  {
    $this->service = new TagihanService(new TagihanRepository());
  }
  /**
   * Display a listing of the resource.
   */
  /**
   * Data dropdown filter tahun/bulan (cache 1 hari, dihapus otomatis saat generate).
   * Tahun berjalan selalu disertakan agar tidak hilang saat pergantian tahun.
   */
  private function getFilterData(): array
  {
    $filterData = Cache::remember('tagihan_filter_data', now()->addDay(), function () {
      $tahun = DB::table('lamtim_tagihans')
        ->select('tahun')
        ->distinct()
        ->orderBy('tahun', 'desc')
        ->pluck('tahun')
        ->toArray();

      $bulan = DB::table('lamtim_tagihans')
        ->select('bulan')
        ->distinct()
        ->orderBy('bulan', 'asc')
        ->pluck('bulan')
        ->toArray();

      return [
        'tahun' => $tahun,
        'bulan' => $bulan
      ];
    });

    $currentYear = (int) date('Y');
    if (!in_array($currentYear, array_map('intval', $filterData['tahun']), true)) {
      $filterData['tahun'][] = $currentYear;
      rsort($filterData['tahun']);
    }

    return $filterData;
  }

  public function index()
  {
    $filterData = $this->getFilterData();

    $currentMonth = (int) date('n');
    $currentYear  = (int) date('Y');

    $pakets = \App\Models\Lamtim_paket::where('isActive', 1)->where('price', '>', 0)->get(['id', 'nama', 'price', 'kode']);

    return view('content.tagihan.tagihan', compact('filterData', 'currentMonth', 'currentYear', 'pakets'));
  }

  public function json(Request $request)
  {
    return $this->service->getDatatablesJson($request);
  }

  public function generate()
  {
    $currentMonth = (int) date('n');
    $currentYear  = (int) date('Y');

    $pelangganAktif = DB::table('users')
      ->where('isActive', 1)
      ->whereIn('idRole', [5])
      ->whereExists(function ($q) {
        $q->select(DB::raw(1))
          ->from('lamtim_user_mikrotik_details')
          ->whereColumn('lamtim_user_mikrotik_details.idUser', 'users.id')
          ->where('statusIsolir', 0);
      })
      ->whereExists(function ($q) {
        $q->select(DB::raw(1))
          ->from('lamtim_user_details')
          ->whereColumn('lamtim_user_details.idUser', 'users.id')
          ->where('statusTagihan', 1);
      })
      ->count();

    $sudahGenerate = DB::table('lamtim_tagihans')
      ->where('bulan', $currentMonth)
      ->where('tahun', $currentYear)
      ->count();

    $belumBayar = DB::table('lamtim_tagihans')
      ->where('bulan', $currentMonth)
      ->where('tahun', $currentYear)
      ->where('statusBayar', 0)
      ->count();

    $sudahBayar = DB::table('lamtim_tagihans')
      ->where('bulan', $currentMonth)
      ->where('tahun', $currentYear)
      ->where('statusBayar', 1)
      ->count();

    $stats = compact('pelangganAktif', 'sudahGenerate', 'belumBayar', 'sudahBayar');

    return view('content.tagihan.generate', compact('stats'));
  }

  public function generateTagihanBulanan()
  {
    return $this->service->generateTagihanBulanan();
  }

  public function pratinjauGenerate()
  {
    return response()->json($this->service->pratinjauGenerate());
  }
  public function lunas()
  {
    $filterData = $this->getFilterData();

    $currentMonth = (int) date('n');
    $currentYear  = (int) date('Y');

    return view('content.tagihan.tagihan_lunas', compact('filterData', 'currentMonth', 'currentYear'));
  }

  public function rekap()
  {
    $tahunDipilih = (int) request('tahun', date('Y'));

    $listTahun = DB::table('lamtim_tagihans')
      ->select('tahun')
      ->distinct()
      ->orderBy('tahun', 'desc')
      ->pluck('tahun')
      ->toArray();

    if (!in_array($tahunDipilih, $listTahun)) {
      $listTahun = array_unique(array_merge([$tahunDipilih], $listTahun));
      rsort($listTahun);
    }

    $rows = DB::table('lamtim_tagihans')
      ->where('tahun', $tahunDipilih)
      ->selectRaw('
        bulan,
        COUNT(*) as total_tagihan,
        SUM(total) as grand_total,
        SUM(CASE WHEN statusBayar = 0 THEN 1 ELSE 0 END) as belum_bayar_count,
        SUM(CASE WHEN statusBayar = 0 THEN GREATEST(total - COALESCE(terbayar, 0), 0) ELSE 0 END) as belum_bayar_total,
        SUM(CASE WHEN statusBayar = 1 THEN 1 ELSE 0 END) as sudah_bayar_count,
        SUM(COALESCE(terbayar, 0)) as sudah_bayar_total
      ')
      ->groupBy('bulan')
      ->get()
      ->keyBy('bulan');

    $namaBulan = [
      1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
      5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
      9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    $rekapBulan = [];
    foreach ($namaBulan as $no => $nama) {
      $row = $rows->get($no);
      $rekapBulan[] = [
        'no'               => $no,
        'nama'             => $nama,
        'total_tagihan'    => $row->total_tagihan ?? 0,
        'grand_total'      => $row->grand_total ?? 0,
        'belum_bayar_count'=> $row->belum_bayar_count ?? 0,
        'belum_bayar_total'=> $row->belum_bayar_total ?? 0,
        'sudah_bayar_count'=> $row->sudah_bayar_count ?? 0,
        'sudah_bayar_total'=> $row->sudah_bayar_total ?? 0,
      ];
    }

    return view('content.tagihan.rekap', compact('rekapBulan', 'listTahun', 'tahunDipilih'));
  }

  /**
   * Rekap uang masuk per petugas (prosesBy) dalam satu bulan.
   * Admin & Bendahara melihat semua petugas; Kolektor hanya miliknya sendiri.
   */
  public function rekapKolektor()
  {
    $user = auth()->user();
    $bisaSemua = $user->hasRole(1, 2, 3);
    $bulan = min(12, max(1, (int) request('bulan', date('n'))));
    $tahun = min(2100, max(2000, (int) request('tahun', date('Y'))));
    $idPetugas = $bisaSemua ? (int) request('petugas', 0) : (int) $user->id;

    $awal = \Carbon\Carbon::create($tahun, $bulan, 1)->startOfDay();

    // Transaksi dibatalkan (soft delete) dan paket gratis (nominal 0) tidak dihitung
    $dasar = DB::table('lamtim_transaksis as t')
      ->whereNull('t.deleted_at')
      ->where(fn ($q) => $q->whereNull('t.metodeBayar')->orWhere('t.metodeBayar', '<>', 'gratis'))
      ->whereBetween('t.tglBayar', [$awal, $awal->copy()->endOfMonth()])
      ->when(!$bisaSemua, fn ($q) => $q->where('t.prosesBy', $user->id));

    // Nama diambil dari users (nama terkini); prosesNama hanya cadangan untuk data lama
    $rekap = (clone $dasar)
      ->leftJoin('users as u', 'u.id', '=', 't.prosesBy')
      ->groupBy('t.prosesBy')
      ->selectRaw("
        t.prosesBy as id,
        COALESCE(MAX(u.name), MAX(t.prosesNama), 'Tanpa Petugas') as nama,
        COUNT(*) as jumlah,
        SUM(CASE WHEN t.metodeBayar = 'cod' THEN t.total ELSE 0 END) as tunai,
        SUM(CASE WHEN t.metodeBayar = 'cod' THEN 0 ELSE t.total END) as non_tunai,
        SUM(t.total) as total
      ")
      ->orderByDesc('total')
      ->get();

    $detail = collect();
    if ($idPetugas > 0) {
      $detail = (clone $dasar)
        ->where('t.prosesBy', $idPetugas)
        ->leftJoin('users as p', 'p.id', '=', 't.idUser')
        ->orderByDesc('t.tglBayar')
        ->get(['t.tglBayar', 'p.name as pelanggan', 't.metodeBayar', 't.total', 't.keterangan']);
    }

    $tahunAwal = (int) (DB::table('lamtim_transaksis')->min(DB::raw('YEAR(tglBayar)')) ?: date('Y'));
    $listTahun = range(max((int) date('Y'), $tahun), min($tahunAwal, $tahun));

    // Saldo belum disetor dihitung sejak awal, tidak terikat filter bulan
    $saldo = Lamtim_setoran::saldoPetugas($bisaSemua ? null : (int) $user->id);
    $setoran = Lamtim_setoran::with('petugas:id,name', 'pencatat:id,name')
      ->whereBetween('tglSetor', [$awal->toDateString(), $awal->copy()->endOfMonth()->toDateString()])
      ->when(!$bisaSemua, fn ($q) => $q->where('idPetugas', $user->id))
      ->when($bisaSemua && $idPetugas > 0, fn ($q) => $q->where('idPetugas', $idPetugas))
      ->orderByDesc('tglSetor')->orderByDesc('id')
      ->get();
    $listPetugas = $bisaSemua ? User::whereIn('idRole', [1, 2, 3, 4, 6, 7])->orderBy('name')->pluck('name', 'id') : collect();

    return view('content.tagihan.rekap_kolektor', compact(
      'rekap', 'detail', 'bulan', 'tahun', 'idPetugas', 'bisaSemua', 'listTahun', 'saldo', 'setoran', 'listPetugas'
    ));
  }

  /** Catat setoran tunai petugas (Admin & Bendahara). Tidak boleh melebihi saldo belum disetor. */
  public function simpanSetoran(Request $request)
  {
    $data = $request->validate([
      'idPetugas' => ['required', 'integer', Rule::exists('users', 'id')->whereIn('idRole', [1, 2, 3, 4, 6, 7])],
      'jumlah' => ['required', 'integer', 'min:1', 'max:1000000000'],
      'tglSetor' => ['required', 'date', 'before_or_equal:today'],
      'catatan' => ['nullable', 'string', 'max:500'],
    ]);

    $saldo = Lamtim_setoran::saldoPetugas((int) $data['idPetugas'])->first()->saldo ?? 0;
    if ($data['jumlah'] > $saldo) {
      return back()->withInput()->withErrors(['jumlah' => 'Melebihi saldo belum disetor (Rp ' . number_format($saldo, 0, ',', '.') . ').']);
    }

    Lamtim_setoran::create($data + ['dicatatOleh' => auth()->id()]);

    return back()->with('sukses', 'Setoran Rp ' . number_format($data['jumlah'], 0, ',', '.') . ' dicatat.');
  }

  /** Batalkan setoran salah catat: disimpan dengan deleted_at + batalOleh. */
  public function batalSetoran(int $id)
  {
    $setoran = Lamtim_setoran::findOrFail($id);
    $setoran->update(['batalOleh' => auth()->user()->name]);
    $setoran->delete();

    return back()->with('sukses', 'Setoran dibatalkan.');
  }
  /**
   * Bayar tagihan
   * Menandai tagihan sebagai lunas.
   * Memperbarui status tagihan di database.
   * Mengembalikan respons sukses atau gagal.
   */
  public function bayar($id, Request $request)
  {
    return $this->service->bayarTagihan($id, $request);
  }

  /**
   * Ganti paket pelanggan dari tagihan (hanya paket aktif & berbayar)
   */
  public function gantiPaket($id, Request $request)
  {
    $request->validate([
      'idPaket' => [
        'required',
        Rule::exists('lamtim_pakets', 'id')->where('isActive', 1)->where(fn($q) => $q->where('price', '>', 0)),
      ],
    ]);

    return $this->service->gantiPaket($id, (int) $request->idPaket);
  }
  /** Cari pelanggan aktif yang ditagih, untuk modal bayar di muka (maks 15 hasil) */
  public function cariPelangganDimuka(Request $request)
  {
    $q = trim((string) $request->query('q', ''));
    if (mb_strlen($q) < 2) {
      return response()->json(['success' => true, 'data' => []]);
    }
    $like = '%' . addcslashes($q, '%_\\') . '%';

    $pelanggan = \App\Models\User::where('idRole', 5)
      ->where('isActive', 1)
      ->whereHas('user_detail', fn ($d) => $d->where('statusTagihan', 1))
      ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('julukan', 'like', $like)->orWhere('wa', 'like', $like))
      ->with('user_mikrotik.paket:id,nama')
      ->withCount(['tagihans as tunggakan' => fn ($t) => $t->where('statusBayar', 0)])
      ->orderBy('name')
      ->limit(15)
      ->get(['id', 'name', 'julukan']);

    return response()->json(['success' => true, 'data' => $pelanggan->map(fn ($u) => [
      'id' => encrypt($u->id),
      'nama' => $u->name,
      'julukan' => $u->julukan,
      'paket' => optional(optional($u->user_mikrotik)->paket)->nama,
      'tunggakan' => (int) $u->tunggakan,
    ])]);
  }

  /** Pratinjau bayar di muka: periode & total yang akan dibuat lunas */
  public function pratinjauBayarDimuka(Request $request)
  {
    $id = $this->decryptIdUser((string) $request->query('id', ''));
    if ($id === null) {
      return response()->json(['success' => false, 'message' => 'ID pelanggan tidak valid'], 404);
    }
    $jumlah = min(max((int) $request->query('jumlah', 1), 1), TagihanService::MAKS_BULAN_DIMUKA);

    return $this->service->pratinjauBayarDimuka($id, $jumlah);
  }

  /** Bayar di muka: buat tagihan bulan-bulan berikutnya langsung lunas */
  public function bayarDimuka(Request $request)
  {
    $id = $this->decryptIdUser((string) $request->input('id', ''));
    if ($id === null) {
      return response()->json(['success' => false, 'message' => 'ID pelanggan tidak valid'], 404);
    }

    return $this->service->bayarDimuka($id, $request);
  }

  private function decryptIdUser(string $idUser): ?int
  {
    try {
      return (int) decrypt($idUser);
    } catch (\Exception $e) {
      return null;
    }
  }

  /**
   * Batal pembayaran tagihan
   */
  public function batalPembayaran($encryptedId)
  {
    return $this->service->batalPembayaran($encryptedId);
  }
  public function destroy(string $id)
  {
    return $this->service->deleteByEncryptedId($id);
  }

  /**
   * Menampilkan detail tagihan tertentu.
   *
   * @param  int  $id
   * @return \Illuminate\Http\Response
   */
  public function show($id)
  {
    try {
      try {
        $decryptedId = decrypt($id);
      } catch (\Exception $e) {
        return response()->json([
          'success' => false,
          'message' => 'ID tagihan tidak valid',
          'data' => null
        ], 404);
      }
      $tagihan = \App\Models\Lamtim_tagihans::with([
        'paket:id,nama,price',
        'user:id,name,wa,julukan'
      ])->find($decryptedId);

      if (!$tagihan) {
        return response()->json([
          'success' => false,
          'message' => 'Tagihan tidak ditemukan',
          'data' => null
        ], 404);
      }

      $rawId = $tagihan->getRawOriginal('id');
      $idUser = $tagihan->idUser;

      // Ambil seluruh tagihan belum lunas milik pelanggan ini (termasuk tagihan ini)
      $allUnpaid = \App\Models\Lamtim_tagihans::where('idUser', $idUser)
        ->where('statusBayar', 0)
        ->with('paket:id,nama,price')
        ->orderBy('tahun', 'asc')
        ->orderBy('bulan', 'asc')
        ->orderBy('id', 'asc')
        ->get();

      $totalTunggakan = $allUnpaid->sum(function ($b) {
        return max(0, (float)$b->total - (float)($b->terbayar ?? 0));
      });

      $tagihanCurrentSisa = max(0, (float)$tagihan->total - (float)($tagihan->terbayar ?? 0));

      return response()->json([
        'success' => true,
        'message' => 'Detail tagihan berhasil diambil',
        'data' => [
          'id' => encrypt($rawId),
          'id_raw' => $rawId,
          'idUser' => encrypt($idUser),
          'user_nama' => optional($tagihan->user)->name,
          'user_wa' => optional($tagihan->user)->wa,
          'user_julukan' => optional($tagihan->user)->julukan,
          'noTagihan' => $tagihan->noTagihan,
          'bulan' => $tagihan->bulan,
          'tahun' => $tagihan->tahun,
          'harga' => (float)$tagihan->harga,
          'ppn' => (float)$tagihan->ppn,
          'diskon' => (float)$tagihan->diskon,
          'total' => (float)$tagihan->total,
          'terbayar' => (float)($tagihan->terbayar ?? 0),
          'sisa' => $tagihanCurrentSisa,
          'tglJatuhTempo' => $tagihan->tglJatuhTempo,
          'paket_nama' => optional($tagihan->paket)->nama,
          'unpaid_count' => $allUnpaid->count(),
          'total_tunggakan' => $totalTunggakan,
          'unpaid_bills' => $allUnpaid->map(function ($b) {
            $bRawId = $b->getRawOriginal('id');
            return [
              'id' => encrypt($bRawId),
              'id_raw' => $bRawId,
              'noTagihan' => $b->noTagihan,
              'bulan' => $b->bulan,
              'tahun' => $b->tahun,
              'paket_nama' => optional($b->paket)->nama,
              'total' => (float)$b->total,
              'terbayar' => (float)($b->terbayar ?? 0),
              'sisa' => max(0, (float)$b->total - (float)($b->terbayar ?? 0)),
            ];
          })
        ]
      ]);
    } catch (\Exception $e) {
      \Illuminate\Support\Facades\Log::error('Gagal mengambil detail tagihan: ' . $e->getMessage());
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail tagihan',
        'data' => null
      ], 500);
    }
  }
}
