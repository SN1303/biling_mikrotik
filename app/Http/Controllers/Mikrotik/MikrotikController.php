<?php

namespace App\Http\Controllers\Mikrotik;

use App\Http\Controllers\Controller;
use App\Models\Lamtim_mikrotik;
use App\Models\Lamtim_user_mikrotik_details;
use App\SendRespon\LamtimResponse;
use App\Models\User;
use App\Services\MikrotikService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


class MikrotikController extends Controller
{
  protected $mikrotikService;

  // Profile PPPoE untuk isolir (bisa disesuaikan)
  const ISOLIR_PROFILE = MikrotikService::ISOLIR_PROFILE;

  public function __construct(MikrotikService $mikrotikService)
  {
    $this->mikrotikService = $mikrotikService;
  }
  /**
   * Display a listing of the resource.
   */
  public function index()
  {
    return view('content.server.mikrotik');
  }

  /**
   * Show the form for creating a new resource.
   */
  public function create()
  {
    //
  }

  /**
   * Store a newly created resource in storage.
   */
  public function store(Request $request)
  {
    $validated = $request->validate([
      'nama' => 'required|string|max:255',
      'kode' => 'required|string|max:255',
      'username' => 'required|string',
      'password' => 'required|string',
      'ip' => 'required|ip',
      'port' => 'required|numeric',
      'isActive' => 'required|boolean',
    ]);
    return $this->mikrotikService->store($validated);
  }
  /**
   * Update the specified resource in storage.
   */
  public function update(Request $request, string $id)
  {
    $validated = $request->validate([
      'nama' => 'required|string|max:255',
      'kode' => 'required|string|max:255',
      'username' => 'required|string',
      'password' => 'nullable|string', // kosong = password lama tetap dipakai
      'ip' => 'required|ip',
      'port' => 'required|numeric',
      'isActive' => 'required|boolean',
    ]);
    if (empty($validated['password'])) {
      unset($validated['password']);
    }
    return $this->mikrotikService->update($validated, $id);
  }

  /**
   * Display the specified resource.
   */
  public function show(string $id)
  {
    //
  }

  /**
   * Show the form for editing the specified resource.
   */
  public function edit(string $id) {}



  /**
   * Remove the specified resource from storage.
   */
  public function destroy(string $id)
  {
    try {
      $idRouter = (int) decrypt($id);
    } catch (\Throwable $e) {
      return LamtimResponse::badRequest('ID tidak valid.');
    }
    // Router yang masih dipakai pelanggan tidak boleh dihapus (pelanggan kehilangan acuan server)
    $jumlahPelanggan = Lamtim_user_mikrotik_details::where('idMikrotik', $idRouter)->count();
    if ($jumlahPelanggan > 0) {
      return LamtimResponse::badRequest("MikroTik tidak bisa dihapus, masih ada {$jumlahPelanggan} pelanggan yang terhubung. Pindahkan atau hapus pelanggannya terlebih dahulu.");
    }
    return $this->mikrotikService->deleteByEncryptedId($id);
  }
  public function json(Request $request)
  {
    return $this->mikrotikService->getDatatablesJson($request);
  }

  // === Cek Koneksi ===

  public function connectionCheck()
  {
    return view('content.server.connection-check');
  }

  public function testConnection(int $id)
  {
    $result = $this->mikrotikService->checkConnection($id);
    return response()->json(['error' => !$result['connected'], 'data' => $result]);
  }

  public function testAllConnections()
  {
    $servers = Lamtim_mikrotik::where('isActive', 1)->get();
    $results = [];

    foreach ($servers as $server) {
      $check = $this->mikrotikService->checkConnection($server->id);
      $results[] = [
        'id'        => $server->id,
        'nama'      => $server->nama,
        'ip'        => $server->ip,
        'port'      => $server->port,
        'connected' => $check['connected'],
        'message'   => $check['message'],
        'identity'  => $check['identity'] ?? null,
      ];
    }

    return response()->json(['error' => false, 'data' => $results]);
  }

  // === Kelola PPPoE ===

  public function pppoeManage()
  {
    return view('content.server.pppoe-manage');
  }

  public function getPppoeUsers(int $idMikrotik)
  {
    $result = $this->mikrotikService->getPppoeUsers($idMikrotik);

    if (!$result['success']) {
      return response()->json([
        'error'   => true,
        'message' => 'Gagal mengambil data PPPoE: ' . ($result['message'] ?? ''),
      ], 500);
    }

    return response()->json(['error' => false, 'data' => $result['data']]);
  }

  public function disablePppoe(Request $request)
  {
    $validated = $request->validate([
      'idMikrotik' => 'required|integer|exists:lamtim_mikrotiks,id',
      'username'   => 'required|string',
    ]);

    $result = $this->mikrotikService->disablePppoeUser($validated['idMikrotik'], $validated['username']);
    return response()->json(['error' => !$result['success'], 'message' => $result['message']], $result['success'] ? 200 : 422);
  }

  public function enablePppoe(Request $request)
  {
    $validated = $request->validate([
      'idMikrotik' => 'required|integer|exists:lamtim_mikrotiks,id',
      'username'   => 'required|string',
    ]);

    $result = $this->mikrotikService->enablePppoeUser($validated['idMikrotik'], $validated['username']);
    return response()->json(['error' => !$result['success'], 'message' => $result['message']], $result['success'] ? 200 : 422);
  }

  // === Sinkron Pelanggan ===

  public function syncCustomers()
  {
    return view('content.server.sync-customers');
  }

  public function fetchSecretsForSync(int $idMikrotik)
  {
    // Router dengan ribuan secret bisa melewati batas default 30 detik
    set_time_limit(600);
    $result = $this->mikrotikService->fetchSecretsForSync($idMikrotik);

    if (!$result['success']) {
      return response()->json([
        'error'   => true,
        'message' => 'Gagal mengambil data secrets: ' . ($result['message'] ?? ''),
      ], 500);
    }

    return response()->json(['error' => false, 'data' => $result['data'], 'orphans' => $result['orphans']]);
  }

  public function executeSyncCustomers(Request $request)
  {
    $validated = $request->validate([
      'idMikrotik' => 'required|integer|exists:lamtim_mikrotiks,id',
      'secrets'    => 'required|array|max:500',
      'secrets.*.mikrotik_id'  => 'required|string',
      'secrets.*.name'         => 'required|string|max:255',
      'secrets.*.password'     => 'nullable|string|max:255',
      'secrets.*.service'      => 'nullable|string|max:50',
      'secrets.*.profile'      => 'nullable|string|max:255',
      'secrets.*.remote_address' => 'nullable|string|max:50',
      'secrets.*.status'       => 'required|in:new,existing',
      'secrets.*.db_id'        => 'nullable|integer',
      'secrets.*.disabled'     => 'nullable', // JSON boolean atau "true"/"false" dari form; diparse di service
    ]);

    $result = $this->mikrotikService->executeSyncCustomers(
      $validated['idMikrotik'],
      $validated['secrets']
    );

    return response()->json($result);
  }

  // === Kelola Isolir ===

  public function kelolaIsolir()
  {
    return view('content.server.kelola-isolir');
  }

  public function getIsolirData(Request $request)
  {
    try {
      $query = User::with(['user_detail', 'user_mikrotik.mikrotik', 'user_mikrotik.paket', 'user_mikrotik.kategori'])
        ->whereHas('user_mikrotik')
        ->select('users.*');

      // Filter by status isolir (dari lamtim_user_mikrotik_details)
      if ($request->filled('status')) {
        $status = (int) $request->status;
        $query->whereHas('user_mikrotik', function ($q) use ($status) {
          $q->where('statusIsolir', $status);
        });
      }

      // Filter by mikrotik
      if ($request->filled('mikrotik')) {
        $mikrotikId = (int) $request->mikrotik;
        $query->whereHas('user_mikrotik', function ($q) use ($mikrotikId) {
          $q->where('idMikrotik', $mikrotikId);
        });
      }

      // Search
      if ($request->filled('search')) {
        $search = $request->search;
        $query->where(function ($q) use ($search) {
          $q->where('name', 'like', "%{$search}%")
            ->orWhere('wa', 'like', "%{$search}%")
            ->orWhereHas('user_mikrotik', function ($q2) use ($search) {
              $q2->where('namaMikrotikUser', 'like', "%{$search}%");
            });
        });
      }

      // Clone query untuk stats sebelum pagination
      $statsQuery = clone $query;

      // Pagination
      $perPage = max(1, min((int) $request->get('per_page', 20), 100));
      $page = $request->get('page', 1);

      $users = $query->orderBy('name')->paginate($perPage, ['*'], 'page', $page);

      $data = $users->getCollection()->map(function ($user) {
        $detail = $user->user_detail;
        $mikrotik = $user->user_mikrotik;

        return [
          'id' => $user->id,
          'name' => $user->name,
          'wa' => $user->wa,
          'pppoe_username' => $mikrotik->namaMikrotikUser ?? '-',
          'mikrotik_id' => $mikrotik->idMikrotik ?? null,
          'mikrotik_nama' => $mikrotik->mikrotik->nama ?? '-',
          'paket' => $mikrotik->paket->nama ?? '-',
          'kategori' => $mikrotik->kategori->nama ?? '-',
          'status_isolir' => $mikrotik->statusIsolir ?? 0,
          'jatuh_tempo' => $detail->tglJatuhTempo ?? null,
          'tgl_isolir' => $mikrotik->tglDiIsolir ?? null,
          'tgl_buka' => $mikrotik->tglDiBuka ?? null,
          'profile_mikrotik' => $mikrotik->profileMikrotikUser ?? '-',
        ];
      })->values();

      // Statistics (dari semua data, bukan hanya halaman saat ini)
      // Hitung lewat query (tanpa memuat semua user ke memori)
      $totalUsers = (clone $statsQuery)->count();
      $totalIsolir = (clone $statsQuery)->whereHas('user_mikrotik', fn($q) => $q->where('statusIsolir', 1))->count();
      $totalAktif = $totalUsers - $totalIsolir;

      return response()->json([
        'error' => false,
        'data' => $data,
        'stats' => [
          'total' => $totalUsers,
          'isolir' => $totalIsolir,
          'aktif' => $totalAktif,
        ],
        'pagination' => [
          'current_page' => $users->currentPage(),
          'last_page' => $users->lastPage(),
          'per_page' => $users->perPage(),
          'total' => $users->total(),
          'from' => $users->firstItem(),
          'to' => $users->lastItem(),
        ]
      ]);
    } catch (\Exception $e) {
      Log::error('Error getting isolir data: ' . $e->getMessage());
      return response()->json(['error' => true, 'message' => 'Gagal memuat data isolir.'], 500);
    }
  }

  /**
   * Isolir satu pelanggan: router dulu, baru DB (tanpa transaksi terbuka selama panggilan router).
   * Bila DB gagal setelah router sukses, dicatat critical supaya bisa dikoreksi manual.
   *
   * @param array<int,string> $routerMati idMikrotik => alasan; diisi bila router tidak terjangkau
   * @return array{ok:bool,message:string,status:int}
   */
  private function prosesIsolir(User $user, array &$routerMati = []): array
  {
    $mikrotik = $user->user_mikrotik;
    $tambahan = '';
    $profileIsolir = self::ISOLIR_PROFILE;

    if ($mikrotik && $mikrotik->idMikrotik && $mikrotik->namaMikrotikUser) {
      if (isset($routerMati[$mikrotik->idMikrotik])) {
        return ['ok' => false, 'status' => 422, 'message' => $routerMati[$mikrotik->idMikrotik]];
      }

      $result = $this->mikrotikService->isolirPppoeUser(
        $mikrotik->idMikrotik,
        $mikrotik->namaMikrotikUser,
        self::ISOLIR_PROFILE
      );

      if (!$result['success']) {
        if (!empty($result['unreachable'])) {
          $routerMati[$mikrotik->idMikrotik] = "dilewati: router ID {$mikrotik->idMikrotik} tidak terjangkau.";
        }
        return ['ok' => false, 'status' => 422, 'message' => 'Gagal isolir di Mikrotik: ' . $result['message']];
      }
      $profileIsolir = $result['isolir_profile'] ?? $profileIsolir;
      if (empty($result['session_kicked'])) {
        $tambahan = ' Sesi aktif gagal diputus, pelanggan harus reconnect agar isolir berlaku.';
      } elseif (!empty($result['already'])) {
        $tambahan = ' (di router sudah berstatus isolir, database disamakan)';
      }
    }

    if ($mikrotik) {
      try {
        $mikrotik->update([
          'statusIsolir' => 1,
          'tglDiIsolir' => now(),
        ]);
      } catch (\Throwable $e) {
        Log::critical("Isolir: router sudah diisolir tapi DB gagal diperbarui (user #{$user->id}, pppoe '{$mikrotik->namaMikrotikUser}', router #{$mikrotik->idMikrotik}): " . $e->getMessage());
        return ['ok' => false, 'status' => 500, 'message' => 'Router sudah diisolir tetapi database gagal diperbarui. Hubungi admin untuk menyamakan data.'];
      }
    }

    return ['ok' => true, 'status' => 200, 'message' => "User {$user->name} berhasil diisolir (profile diubah ke " . $profileIsolir . ")" . $tambahan];
  }

  /**
   * Aktifkan satu pelanggan (kebalikan prosesIsolir).
   *
   * @param array<int,string> $routerMati idMikrotik => alasan
   * @return array{ok:bool,message:string,status:int}
   */
  private function prosesAktifkan(User $user, array &$routerMati = []): array
  {
    $mikrotik = $user->user_mikrotik;
    $tambahan = '';

    // Profile asli (bukan ISOLIR) yang dipasang kembali di router
    $originalProfile = $this->mikrotikService->profileAktif($mikrotik);

    if ($mikrotik && $mikrotik->idMikrotik && $mikrotik->namaMikrotikUser) {
      if (isset($routerMati[$mikrotik->idMikrotik])) {
        return ['ok' => false, 'status' => 422, 'message' => $routerMati[$mikrotik->idMikrotik]];
      }
      if (!$originalProfile) {
        return ['ok' => false, 'status' => 422, 'message' => "Profile asli {$user->name} tidak diketahui. Atur paket pelanggan ini dulu."];
      }

      $result = $this->mikrotikService->aktifkanPppoeUser(
        $mikrotik->idMikrotik,
        $mikrotik->namaMikrotikUser,
        $originalProfile
      );

      if (!$result['success']) {
        if (!empty($result['unreachable'])) {
          $routerMati[$mikrotik->idMikrotik] = "dilewati: router ID {$mikrotik->idMikrotik} tidak terjangkau.";
        }
        return ['ok' => false, 'status' => 422, 'message' => 'Gagal aktifkan di Mikrotik: ' . $result['message']];
      }
      if (empty($result['session_kicked'])) {
        $tambahan = ' Sesi aktif gagal diputus, pelanggan harus reconnect.';
      } elseif (!empty($result['already'])) {
        $tambahan = ' (di router sudah memakai profile tersebut, database disamakan)';
      }
    }

    if ($mikrotik) {
      try {
        $mikrotik->update(array_filter([
          'statusIsolir' => 0,
          'tglDiBuka' => now(),
          'profileMikrotikUser' => $originalProfile,
        ], fn($v) => $v !== null));
      } catch (\Throwable $e) {
        Log::critical("Aktifkan: router sudah diaktifkan tapi DB gagal diperbarui (user #{$user->id}, pppoe '{$mikrotik->namaMikrotikUser}', router #{$mikrotik->idMikrotik}): " . $e->getMessage());
        return ['ok' => false, 'status' => 500, 'message' => 'Router sudah diaktifkan tetapi database gagal diperbarui. Hubungi admin untuk menyamakan data.'];
      }
    }

    return ['ok' => true, 'status' => 200, 'message' => "User {$user->name} berhasil diaktifkan (profile dikembalikan ke {$originalProfile})" . $tambahan];
  }

  public function isolirUser(Request $request)
  {
    $validated = $request->validate([
      'user_id' => 'required|integer',
    ]);

    try {
      $user = User::with(['user_detail', 'user_mikrotik.mikrotik'])->find($validated['user_id']);

      if (!$user) {
        return response()->json(['error' => true, 'message' => 'User tidak ditemukan'], 404);
      }

      $hasil = $this->prosesIsolir($user);
      return response()->json(['error' => !$hasil['ok'], 'message' => $hasil['message']], $hasil['status']);
    } catch (\Exception $e) {
      Log::error('Error isolir user: ' . $e->getMessage());
      return response()->json(['error' => true, 'message' => 'Gagal isolir user. Coba lagi.'], 500);
    }
  }

  public function aktifkanUser(Request $request)
  {
    $validated = $request->validate([
      'user_id' => 'required|integer',
    ]);

    try {
      $user = User::with(['user_detail', 'user_mikrotik.mikrotik'])->find($validated['user_id']);

      if (!$user) {
        return response()->json(['error' => true, 'message' => 'User tidak ditemukan'], 404);
      }

      $hasil = $this->prosesAktifkan($user);
      return response()->json(['error' => !$hasil['ok'], 'message' => $hasil['message']], $hasil['status']);
    } catch (\Exception $e) {
      Log::error('Error aktifkan user: ' . $e->getMessage());
      return response()->json(['error' => true, 'message' => 'Gagal aktifkan user. Coba lagi.'], 500);
    }
  }

  public function bulkIsolir(Request $request)
  {
    return $this->bulk($request, 'prosesIsolir', 'isolir');
  }

  public function bulkAktifkan(Request $request)
  {
    return $this->bulk($request, 'prosesAktifkan', 'aktifkan');
  }

  /** Proses massal: user dimuat sekali (whereIn), router yang tidak terjangkau dilewati untuk sisa user-nya. */
  private function bulk(Request $request, string $proses, string $label)
  {
    $validated = $request->validate([
      'user_ids' => 'required|array|max:500',
      'user_ids.*' => 'integer',
    ]);

    $ids = array_values(array_unique($validated['user_ids']));
    $users = User::with(['user_detail', 'user_mikrotik.mikrotik'])->whereIn('id', $ids)->get()->keyBy('id');

    $success = 0;
    $failed = 0;
    $errors = [];
    $routerMati = [];

    foreach ($ids as $userId) {
      $user = $users->get($userId);

      if (!$user) {
        $failed++;
        $errors[] = "User ID {$userId}: tidak ditemukan.";
        continue;
      }

      try {
        $hasil = $this->$proses($user, $routerMati);
      } catch (\Throwable $e) {
        Log::error("Bulk {$label} user #{$userId}: " . $e->getMessage());
        $failed++;
        $errors[] = "{$user->name}: gagal diproses (lihat log server).";
        continue;
      }

      if ($hasil['ok']) {
        $success++;
      } else {
        $failed++;
        $errors[] = "{$user->name}: {$hasil['message']}";
      }
    }

    return response()->json([
      'error' => false,
      'message' => "Berhasil {$label} {$success} user" . ($failed > 0 ? ", gagal {$failed} user" : ""),
      'success' => $success,
      'failed' => $failed,
      'errors' => $errors,
    ]);
  }
}
