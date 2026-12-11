<?php

namespace App\Http\Controllers\Master;

use App\Exports\UserExport;
use App\Http\Controllers\Controller;
use App\Models\Lamtim_odp;
use App\Models\User;
use App\Services\GoogleMapsService;
use App\Services\MikrotikMulti;
use App\Services\PppoeService;
use App\Services\UserService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;


class UserController extends Controller
{
  protected $service;

  public function __construct(UserService $service)
  {
    $this->service = $service;
  }



  /**
   * Decrypt ID dari URL/form; gagal = 404 (bukan 500).
   */
  private function decryptAtau404(string $nilai)
  {
    try {
      return decrypt($nilai);
    } catch (\Throwable $e) {
      abort(404);
    }
  }

  /**
   * Ambil pelanggan (idRole 5) dari ID terenkripsi; tidak ada/ bukan pelanggan = 404.
   */
  private function pelangganAtau404(string $idTerenkripsi, array $with = []): User
  {
    $pelanggan = $this->service->findPelanggan($this->decryptAtau404($idTerenkripsi), $with);
    abort_if(!$pelanggan, 404);
    return $pelanggan;
  }

  /**
   * Display a listing of the resource.
   */
  public function index()
  {
    return view('content.user.index');
  }
  public function mapping()
  {
    return view('content.user.mapping');
  }

  /**
   * Show the form for creating a new resource.
   */
  public function create()
  {
    return view('content.user.add');
  }

  /**
   * AJAX endpoint untuk generate username & password PPPoE secara real-time.
   */
  public function generateCredentials(Request $request): JsonResponse
  {
    $name = $request->query('name', '');
    $odp = $request->query('odp', '');

    $credentials = PppoeService::generateCredentials($name, $odp);

    return response()->json($credentials);
  }

  /**
   * AJAX endpoint untuk ekstrak koordinat dari URL Google Maps.
   */
  public function extractMaps(Request $request): JsonResponse
  {
    $url = $request->input('url', '');
    $coords = GoogleMapsService::extractCoordinates($url);

    return response()->json([
      'success'   => $coords['lat'] !== null,
      'latitude'  => $coords['lat'],
      'longitude' => $coords['lng'],
    ]);
  }

  /**
   * Store a newly created resource in storage (Unified All-in-One Pelanggan + PPPoE).
   */
  public function store(Request $request)
  {

    // Deteksi apakah form menggunakan mode unified (dilengkapi kredensial PPPoE dan Mikrotik)
    $isUnified = $request->filled('pppoe_username') || $request->filled('id_mikrotik');

    $rules = [
      'nama'            => ['required', 'string', 'max:100'],
      'wa'              => ['required', 'string', 'max:100'],
      'password'        => ['nullable', 'string', 'min:6'],
      'area'            => ['required', 'string'],
      'status_isolir'   => ['required', 'in:0,1'],
      'tgl_daftar'      => ['required', 'date'],
      'jatuh_tempo'     => ['required', 'date'],
      'mulai_tagih'     => ['nullable', 'date_format:Y-m'],
      'status_ppn'      => ['required', 'in:0,1'],
      'status_tagihan'  => ['required', 'in:0,1'],
      'jenis_bayar'     => ['required', 'in:1,2'],
      'google_map_url'  => ['nullable', 'string', 'url', 'regex:/^https?:\/\//i'],
      'jenis_kelamin'   => ['required', 'in:L,P'],
      'jenis_identitas' => ['required', 'in:KTP,KK,SIM,PASPOR,KARTU_PELAJAR,KARTU_MAHASISWA,NPWP,BPJS,LAINNYA'],
      'no_identitas'    => ['required', 'string', 'max:100'],
      'alamat'          => ['nullable', 'string'],
      'keterangan'      => ['nullable', 'string'],
    ];

    if ($isUnified) {
      $rules['id_mikrotik']    = ['required', 'not_in:00,0'];
      $rules['id_odp']         = ['required', 'not_in:00,0'];
      $rules['port_odp']       = ['nullable', 'integer', 'min:1', 'max:64'];
      $rules['id_kategori']    = ['required', 'not_in:00,0'];
      $rules['id_paket']       = ['required', 'not_in:00,0'];
      $rules['pppoe_username'] = ['required', 'string', 'max:100'];
      $rules['pppoe_password'] = ['required', 'string', 'max:100'];
      $rules['ont_sn']         = ['nullable', 'string', 'max:100'];
      $rules['latitude']       = ['nullable', 'numeric'];
      $rules['longitude']      = ['nullable', 'numeric'];
    }

    $validated = $request->validate($rules);

    // Kosong = password acak; pelanggan belum bisa login sampai password diset
    $plainPassword = ($validated['password'] ?? '') ?: \Illuminate\Support\Str::random(32);

    // Resolusi Area
    $idArea = null;
    try {
      $idArea = decrypt($validated['area']);
    } catch (\Throwable $e) {
      $idArea = $validated['area'];
    }

    // Ekstraksi otomatis koordinat jika belum diisi namun Google Map URL tersedia
    $latitude = $validated['latitude'] ?? null;
    $longitude = $validated['longitude'] ?? null;
    if ((empty($latitude) || empty($longitude)) && !empty($validated['google_map_url'])) {
      $coords = GoogleMapsService::extractCoordinates($validated['google_map_url']);
      if ($coords['lat'] !== null) {
        $latitude = $coords['lat'];
        $longitude = $coords['lng'];
      }
    }

    $userData = [
      'name'     => $validated['nama'],
      'wa'       => $validated['wa'],
      'password' => bcrypt($plainPassword),
      'idRole'   => 5,
    ];

    $userDetailData = [
      'idArea'        => $idArea,
      'tglDafatar'    => $validated['tgl_daftar'],
      'tglJatuhTempo' => $validated['jatuh_tempo'],
      'mulaiTagih'    => !empty($validated['mulai_tagih'])
        ? $validated['mulai_tagih'] . '-01'
        : \App\Models\Lamtim_user_details::mulaiTagihDefault($validated['tgl_daftar']),
      'statusPpn'     => $validated['status_ppn'],
      'statusTagihan' => $validated['status_tagihan'],
      'jenisBayar'    => $validated['jenis_bayar'],
      'googleMap'     => $validated['google_map_url'],
      'js'            => $validated['jenis_kelamin'],
      'identitas'     => $validated['jenis_identitas'],
      'noIdentitas'   => $validated['no_identitas'],
      'alamat'        => $validated['alamat'],
      'keterangan'    => $validated['keterangan'],
    ];

    if ($isUnified) {
      $idMikrotik = $validated['id_mikrotik'];
      $paket = $this->service->findPaket($validated['id_paket']);
      $odp = $this->service->getOdpOdcOlt($validated['id_odp']);

      $odpLabel = $odp->nama ?? $odp->kode ?? 'ODP';
      $profileName = $paket->kode ?? 'default';

      // Eksekusi API RouterOS MikroTik untuk menambah PPP Secret
      $arraySecret = [
        'name'     => $validated['pppoe_username'],
        'password' => $validated['pppoe_password'],
        'service'  => 'pppoe',
        'profile'  => $profileName,
        'disabled' => 'false',
        'comment'  => "Pelanggan: {$validated['nama']} - ODP: {$odpLabel}",
      ];

      $idMikrotikUser = null;
      $messageApi = null;
      try {
        $responseApi = MikrotikMulti::commandApi2($idMikrotik, '/ppp/secret/add', $arraySecret);

        if (is_array($responseApi) && isset($responseApi['after']['ret']) && !empty($responseApi['after']['ret'])) {
          $idMikrotikUser = $responseApi['after']['ret'];
          $messageApi = 'Secret PPPoE berhasil disinkronkan ke Router MikroTik.';
          Log::info('PPPoE secret berhasil dibuat di MikroTik', [
            'ret_id'   => $idMikrotikUser,
            'username' => $validated['pppoe_username'],
            'router'   => $idMikrotik,
          ]);
        } else {
          $messageApi = '⚠️ Router MikroTik offline/tidak merespon, akun tetap tersimpan di database.';
          Log::warning('MikroTik API secret add tidak mengembalikan ret ID', ['response' => $responseApi]);
        }
      } catch (\Throwable $e) {
        $messageApi = '⚠️ Koneksi API MikroTik gagal, akun tetap tersimpan di database.';
        Log::error('Mikrotik API connection error saat tambah user: ' . $e->getMessage());
      }

      $userMikrotikData = [
        'idKategori'          => $validated['id_kategori'],
        'idPaket'             => $validated['id_paket'],
        'idMikrotik'          => $idMikrotik,
        'idMikrotikUser'      => $idMikrotikUser,
        'namaMikrotikUser'    => $validated['pppoe_username'],
        'password'            => $validated['pppoe_password'],
        'serviceMikrotikUser' => 'pppoe',
        'profileMikrotikUser' => $profileName,
        'statusIsolir'        => $validated['status_isolir'],
        'idOlt'               => $odp->idOlt ?? null,
        'idOdc'               => $odp->idOdc ?? null,
        'idOdp'               => $validated['id_odp'],
        'portOdp'             => $validated['port_odp'] ?? null,
        'latitude'            => $latitude,
        'longitude'           => $longitude,
        'ont_sn'              => $validated['ont_sn'] ?? null,
        'status'              => 'active',
      ];

      return $this->service->storeUnifiedCustomer($userData, $userDetailData, $userMikrotikData, $messageApi);
    }

    return $this->service->storeUserAndUserDetail($userData, $userDetailData);
  }

  /**
   * Display the specified resource.
   */
  public function show(string $id)
  {
    //
  }

  /**
   * Show foto page for user
   */
  public function showFoto(string $id)
  {
    $query = $this->pelangganAtau404($id, ['fotos']);
    return view('content.user.foto', compact('id', 'query'));
  }

  /**
   * Show the form for editing the specified resource.
   */
  public function edit(string $id)
  {
    $query = $this->pelangganAtau404($id, ['user_detail', 'user_mikrotik']);
    return view('content.user.edit', compact('id', 'query'));
  }

  /**
   * Update the specified resource in storage.
   */
  public function update(Request $request, string $id)
  {
    // Hanya pelanggan (idRole 5) yang boleh diubah lewat sini; staf/admin = 404
    $pelanggan = $this->pelangganAtau404($id);

    $validated = $request->validate([
      'nama' => ['required', 'string', 'max:100'],
      'julukan' => ['nullable', 'string', 'max:100'],
      'status_user' => ['required', 'in:0,1'],
      'wa' => ['required', 'string', 'max:100'],
      'password' => ['nullable', 'string', 'min:8'], // kosong = password lama dipertahankan
      // Pelanggan hasil sinkron MikroTik belum punya area / nomor identitas: boleh kosong
      'area' => ['nullable', 'string'],
      'status_isolir' => ['required', 'in:0,1'],
      'tgl_daftar' => ['required', 'date'],
      'jatuh_tempo' => ['required', 'date'],
      'mulai_tagih' => ['nullable', 'date_format:Y-m'],
      'status_ppn' => ['required', 'in:0,1'],
      'status_tagihan' => ['required', 'in:0,1'],
      'jenis_bayar' => ['required', 'in:1,2'],
      'google_map_url' => ['nullable', 'url', 'regex:/^https?:\/\//i'],
      'jenis_kelamin' => ['required', 'in:L,P'],
      //'telegram' => ['nullable', 'string', 'max:100'],
      'jenis_identitas' => ['required', 'in:KTP,KK,SIM,PASPOR,KARTU_PELAJAR,KARTU_MAHASISWA,NPWP,BPJS,LAINNYA'],
      'no_identitas' => ['nullable', 'string', 'max:100'],
      'alamat' => ['nullable', 'string'],
      'keterangan' => ['nullable', 'string'],
    ]);

    $arataArray = [
      'name'          => $validated['nama'],
      'julukan'       => $validated['julukan'] ?? null,
      'isActive'      => $validated['status_user'],
      'wa'            => $validated['wa'],
      'idRole'        => 5,
    ];
    // Password diisi = ganti. Di-hash otomatis oleh cast 'hashed' di model User (jangan bcrypt di sini).
    if (!empty($validated['password'])) {
      $arataArray['password'] = $validated['password'];
    }
    $arataArrayDetail = [
      'idArea'        => !empty($validated['area']) ? $this->decryptAtau404($validated['area']) : null,
      'tglDafatar'    => $validated['tgl_daftar'],
      'tglJatuhTempo' => $validated['jatuh_tempo'],
      'statusPpn'     => $validated['status_ppn'],
      'statusTagihan' => $validated['status_tagihan'],
      'jenisBayar'    => $validated['jenis_bayar'],
      'googleMap'     => $validated['google_map_url'],
      'js'            => $validated['jenis_kelamin'],
      //'telegram'      => $validated['telegram'],
      // 'fotoProfile'  => $validated['area'],
      // 'email'  => $validated['area'],
      // 'qrcode'  => $validated['area'],
      'identitas'     => $validated['jenis_identitas'],
      'noIdentitas'   => $validated['no_identitas'],
      'alamat'        => $validated['alamat'],
      'keterangan'    => $validated['keterangan'],
    ];
    // kosong = biarkan nilai lama (pelanggan lama tetap NULL = sudah ditagih)
    if (!empty($validated['mulai_tagih'])) {
      $arataArrayDetail['mulaiTagih'] = $validated['mulai_tagih'] . '-01';
    }
    $decryptedId = $pelanggan->id;
    $response = $this->service->updateUserMikrotik($arataArray, $arataArrayDetail, $decryptedId);

    // Update statusIsolir di tabel lamtim_user_mikrotik_details
    \App\Models\Lamtim_user_mikrotik_details::where('idUser', $decryptedId)
      ->update(['statusIsolir' => $validated['status_isolir']]);

    return $response;
  }

  /**
   * Lengkapi data lapangan oleh Teknisi: WA, alamat, lokasi, ODP & port.
   * Paket, harga, tagihan, dan PPPoE tetap hanya lewat Edit (Admin).
   */
  public function lengkapi(string $id)
  {
    $query = $this->pelangganAtau404($id, ['user_detail', 'user_mikrotik']);
    $odps = Lamtim_odp::orderBy('nama')->get(['id', 'nama']);
    return view('content.user.lengkapi', compact('id', 'query', 'odps'));
  }

  public function simpanLengkapi(Request $request, string $id)
  {
    $pelanggan = $this->pelangganAtau404($id, ['user_detail', 'user_mikrotik']);

    $v = $request->validate([
      'wa' => ['nullable', 'string', 'max:100'],
      'alamat' => ['nullable', 'string', 'max:1000'],
      'google_map_url' => ['nullable', 'url', 'regex:/^https?:\/\//i', 'max:500'],
      'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
      'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
      'odp' => ['nullable', 'integer', 'exists:lamtim_odps,id'],
      'port' => ['nullable', 'integer', 'min:0', 'max:255'],
    ]);
    // Kolom kosong = data lama dipertahankan; menghapus data hanya lewat Edit (Admin)
    $isi = fn (array $kolom) => array_filter($kolom, fn ($x) => $x !== null && $x !== '');

    DB::transaction(function () use ($pelanggan, $v, $isi) {
      $pelanggan->update($isi(['wa' => $v['wa'] ?? null]));
      $pelanggan->user_detail?->update($isi(['alamat' => $v['alamat'] ?? null, 'googleMap' => $v['google_map_url'] ?? null]));

      $um = $pelanggan->user_mikrotik;
      if ($um) {
        $data = $isi([
          'latitude' => $v['latitude'] ?? null,
          'longitude' => $v['longitude'] ?? null,
          'idOdp' => $v['odp'] ?? null,
          'portOdp' => $v['port'] ?? null,
        ]);
        // OLT & ODC mengikuti ODP yang dipilih
        if (isset($data['idOdp']) && $data['idOdp'] != $um->idOdp) {
          $odp = Lamtim_odp::find($data['idOdp']);
          $data += ['idOlt' => $odp->idOlt, 'idOdc' => $odp->idOdc];
        }
        $um->update($data);
      }
    });

    return redirect()->route('user.lengkapi', $id)->with('sukses', 'Data pelanggan disimpan.');
  }

  /**
   * Remove the specified resource from storage.
   */
  public function destroy(string $id)
  {

    // FK tagihan & transaksi = ON DELETE CASCADE: menghapus pelanggan akan ikut
    // menghapus riwayat pembayarannya. Blokir jika sudah pernah ada uang masuk.
    try {
      $rawId = decrypt($id);
    } catch (\Exception $e) {
      return \App\SendRespon\LamtimResponse::badRequest('ID tidak valid.');
    }
    if (!$this->service->findPelanggan($rawId)) {
      return \App\SendRespon\LamtimResponse::notFound('Pelanggan tidak ditemukan.');
    }
    if (\App\Models\Lamtim_transaksi::where('idUser', $rawId)->where('total', '>', 0)->exists()) {
      return \App\SendRespon\LamtimResponse::badRequest('Pelanggan ini sudah memiliki riwayat pembayaran sehingga tidak bisa dihapus. Nonaktifkan pelanggan saja agar riwayat keuangan tetap tersimpan.');
    }

    return $this->service->deleteByEncryptedId($id);
  }

  /**
   * Export seluruh data pelanggan ke Excel (termasuk detail paket, mikrotik, dsb).
   */
  public function export()
  {
    return Excel::download(new UserExport, 'data-pelanggan-' . now()->format('Y-m-d_His') . '.xlsx');
  }

  public function json(Request $request)
  {
    $columns = ['id', 'idRole', 'name', 'email', 'wa', 'created_at'];

    $callbacks = [
      'created_at' => fn($row) => Carbon::parse($row->created_at)->format('d-m-Y H:i:s'),
      'id' => fn($row) => encrypt($row->id),
    ];
    $bulanIni = now()->format('Y-m');
    $with = [
      'user_detail:id,idUser,idArea,tglDafatar,tglJatuhTempo,statusPpn,statusTagihan,jenisBayar,googleMap,js,identitas,noIdentitas,alamat,keterangan',
      'user_mikrotik.mikrotik:id,nama',
      'user_mikrotik.paket:id,nama',
      'user_mikrotik.odp:id,nama',
      'user_mikrotik.trafficBulanan' => fn($q) => $q->where('bulan', $bulanIni),
      'fotos:id,idPelanggan,foto,extensi,ukuran,created_at'
    ];
    $where = ['idRole' => 5];

    $query = \App\Models\User::select($columns)->with($with)->where($where)->get();

    // Bendahara & Kolektor tidak boleh melihat nomor identitas (KTP dll). Password PPPoE sudah di-$hidden di model.
    if (in_array((int) auth()->user()?->idRole, [3, 6], true)) {
      $query->each(fn($u) => $u->user_detail?->makeHidden('noIdentitas'));
    }
    $datatable = \Yajra\DataTables\Facades\DataTables::of($query);

    // Tambahkan callback untuk kolom yang ada
    if (!empty($callbacks)) {
      foreach ($callbacks as $column => $callback) {
        $datatable->editColumn($column, $callback);
      }
    }

    // Tambahkan kolom virtual
    $datatable->addColumn('tglDafatar', function ($row) {
      return $row->user_detail ? Carbon::parse($row->user_detail->tglDafatar)->format('d-m-Y') : '-';
    });

    $datatable->addColumn('mikrotik', function ($row) {
      $um = $row->user_mikrotik;
      if (!$um) {
        return '<span class="text-muted">-</span>';
      }

      $namaMt = e($um->mikrotik->nama ?? '-');
      $badges = '';
      // null = status belum diketahui → tanpa badge. Cast int supaya "1"/1/true & "0"/0/false sama-sama terbaca.
      if ($um->ppp_online !== null && (int) $um->ppp_online === 1) {
        $badges .= '<span class="badge bg-label-success ms-1" style="font-size:0.65rem;">Online</span>';
      } elseif ($um->ppp_online !== null && (int) $um->ppp_online === 0) {
        $badges .= '<span class="badge bg-label-danger ms-1" style="font-size:0.65rem;">Offline</span>';
      }
      if ((int) ($um->statusIsolir ?? 0) === 1) {
        $badges .= '<span class="badge bg-label-warning ms-1" style="font-size:0.65rem;">Isolir</span>';
      }

      $info = array_filter([
        $um->namaMikrotikUser ? e($um->namaMikrotikUser) : null,
        $um->odp?->nama ? e($um->odp->nama) : null,
        $um->localAdress ? e($um->localAdress) : null,
      ]);
      $sub = $info ? '<div class="small text-muted">' . implode(' · ', $info) . '</div>' : '';

      return '<div><div class="fw-semibold text-dark">' . $namaMt . $badges . '</div>' . $sub . '</div>';
    });

    $datatable->addColumn('paket', function ($row) {
      $isPpn = (int) optional($row->user_detail)->statusPpn === 1;
      $badgePpn = $isPpn
        ? '<span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 0.68rem;"><i class="mdi mdi-percent me-1"></i>PPN 11%</span>'
        : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle" style="font-size: 0.68rem;">Non-PPN</span>';

      if ($row->user_mikrotik && $row->user_mikrotik->paket) {
        $namaPaket = e($row->user_mikrotik->paket->nama ?? '-');
        return '<div><div class="fw-semibold text-dark mb-1">' . $namaPaket . '</div><div>' . $badgePpn . '</div></div>';
      }
      return '<div><span class="text-muted d-block mb-1">-</span><div>' . $badgePpn . '</div></div>';
    });

    $datatable->addColumn('pemakaian', function ($row) {
      $t = $row->user_mikrotik?->trafficBulanan?->first();
      if (!$t || ($t->bytes_in + $t->bytes_out) <= 0) {
        return '<span class="text-muted">-</span>';
      }
      $total = \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes((int) $t->bytes_in + (int) $t->bytes_out);
      $down = \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes((int) $t->bytes_out);
      $up = \App\Models\Lamtim_ppp_traffic_bulanan::formatBytes((int) $t->bytes_in);
      return '<div><div class="fw-semibold text-dark">' . e($total) . '</div><small class="text-muted">↓ ' . e($down) . ' · ↑ ' . e($up) . '</small></div>';
    });

    $datatable->addColumn('googleMap', function ($row) {
      if ($row->user_detail && $row->user_detail->googleMap && preg_match('#^https?://#i', $row->user_detail->googleMap)) {
        return '<a href="' . e($row->user_detail->googleMap) . '" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary"><i class="mdi mdi-map-marker"></i> Lihat</a>';
      }
      return '<span class="text-muted">-</span>';
    });

    $datatable->addColumn('foto', function ($row) {
      $hasFoto = $row->fotos && $row->fotos->count() > 0;
      $encryptedId = encrypt($row->id);
      if ($hasFoto) {
        return '<a href="/user/' . e($encryptedId) . '/foto" class="btn btn-sm btn-primary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">
          <i class="mdi mdi-camera"></i>
        </a>';
      }
      return '<span class="text-muted">-</span>';
    });

    return $datatable->rawColumns(['mikrotik', 'paket', 'pemakaian', 'googleMap', 'foto'])->make(true);
  }

  #mapping -------------------------------------------------------------------------------------------
  public function jsonMapping()
  {
    $columns = ['id', 'idRole', 'name', 'email', 'wa', 'created_at'];

    $callbacks = [
      'created_at' => fn($row) => Carbon::parse($row->created_at)->format('d-m-Y H:i:s'),
      'id' => fn($row) => encrypt($row->id),
    ];
    $with = [
      'user_detail:id,idUser,tglDafatar,tglJatuhTempo',
    ];
    $where = ['idRole' => 5];
    return $this->service->getDatatablesJson($columns, $callbacks, $with, $where);
  }
  /**
   * Tampilkan halaman edit mapping untuk user tertentu berdasarkan ID.
   *
   * @param  int  $id  ID user yang ingin diedit mapping-nya
   * @return \Illuminate\View\View
   */
  public function editMapping($id)
  {
    $query = $this->pelangganAtau404($id, ['user_mikrotik', 'user_detail']);

    // Prepare data untuk JavaScript (hindari PHP di blade)
    $dariDb = $query->user_mikrotik->namaMikrotikUser ?? '';
    $hasUserMikrotik = $query->user_mikrotik?->id !== null;
    $hasNamaMikrotikUser = !empty($query->user_mikrotik?->namaMikrotikUser);
    
    return view('content.mapping.mp-user', compact('id', 'query', 'dariDb', 'hasUserMikrotik', 'hasNamaMikrotikUser'));
  }

  /**
   * Menyimpan data mapping user berdasarkan input form AJAX.
   *
   * Method ini menerima data dari request berbasis AJAX, melakukan validasi input,
   * menyimpan data ke dalam database (jika valid), dan mengembalikan respons JSON.
   * Jika terjadi kesalahan validasi atau error server, akan mengembalikan respon
   * dengan kode status dan pesan yang sesuai.
   *
   * @param  \Illuminate\Http\Request  $request  Objek request yang berisi data form
   * @return \Illuminate\Http\JsonResponse       Respon JSON berisi status dan pesan hasil penyimpanan
   */
  public function storeMapping(Request $request): JsonResponse
  {
    try {
      $aksi = $request->input('aksi');

      $rules = [
        'aksi'       => 'required|in:1,2',
        'idd'        => 'required|string',
        'kategori'   => 'required|not_in:00',
        'paket'      => 'required|not_in:00',
        'idmikrotik' => 'required|not_in:00',
        'odp'        => 'required|not_in:00',
        'latitude'   => 'nullable|string',
        'longitude'  => 'nullable|string',
        'id_olt'     => 'nullable|integer',
        'id_odc'     => 'nullable|integer',
        'port'       => 'nullable|integer',
      ];

      #jika 1 berati dia mode manual, dan harus insert juga ke api mikrotik
      if ($aksi == '1') {
        // Manual input
        $rules['secretapi'] = 'required|string';
        $rules['password']  = 'required|string';
      } elseif ($aksi == '2') {
        // Ambil dari API
        $rules['secretapi']     = 'nullable|string';
        $rules['id_api']        = 'required|string';
        $rules['service_api']   = 'required|string';
        $rules['profile_api']   = 'required|string';
        $rules['password']      = 'required|string';
      }

      $validated = $request->validate($rules);
      $odp = $this->service->getOdpOdcOlt($validated['odp']);
      $idd = $validated['idd'];
      $pelanggan = $this->pelangganAtau404($idd);
      $dataArray = [
        'idUser'              => $pelanggan->id,
        'idKategori'          => $validated['kategori'],
        'idPaket'             => $validated['paket'],
        'idMikrotik'          => $validated['idmikrotik'],
        'idOlt'               => $odp->idOlt ?? null,
        'idOdc'               => $odp->idOdc ?? null,
        'idOdp'               => $validated['odp'],
        'portOdp'             => $validated['port'],
        'latitude'            => $validated['latitude'] ?? null,
        'longitude'           => $validated['longitude'] ?? null,
      ];
      $paket = $this->service->findPaket($validated['paket']);
      // Tambahkan isian mikrotik berdasarkan aksi
      if ($aksi == '1') {
        // Manual input
        //$dataArray['idMikrotikUser']      = $validated['idd'];
        //$dataArray['namaMikrotikUser']    = $validated['secretapi'];

        if (!empty($validated['secretapi'])) {
          $dataArray['namaMikrotikUser'] = $validated['secretapi'];
        }
        $dataArray['serviceMikrotikUser'] = 'pppoe';
        $dataArray['profileMikrotikUser'] = $paket->kode;
        $dataArray['password']            = $validated['password'] ?? null;
      } elseif ($aksi == '2') {
        // Dari API
        $dataArray['idMikrotikUser']      = $validated['id_api'] ?? null;
        if (!empty($validated['secretapi'])) {
          $dataArray['namaMikrotikUser']  = $validated['secretapi'];
        }
        //$dataArray['namaMikrotikUser']    = $validated['secretapi'];
        $dataArray['serviceMikrotikUser'] = $validated['service_api'];
        $dataArray['profileMikrotikUser'] = $validated['profile_api'];
        $dataArray['password']            = $validated['password'] ?? null;
      }
      $find = $this->service->exisUserMikrotikByIdUser($idd);
      $messageApi  = '';
      if ($aksi == '1') {
        /**
         * proses isert data ke api mikrotik
         */
        $arraySecret = [
          'name'     => $validated['secretapi'],
          'password' => $validated['password'],
          'service'  => 'pppoe',
          'profile'  => $paket->kode,
          'disabled' => 'false', #no Aktif → pengguna bisa login PPPoE, yes Nonaktif → pengguna tidak bisa login meskipun username dan password
          'comment'  => 'oleh sistem ' . now()->format('Y-m-d H:i:s'),
        ];

        $responseApi = MikrotikMulti::commandApi2($validated['idmikrotik'], '/ppp/secret/add', $arraySecret);

        if (is_array($responseApi) && isset($responseApi['after']['ret']) && !empty($responseApi['after']['ret'])) {
          $messageApi = 'PPP secret berhasil ditambahkan.';
          Log::info($messageApi, [
            'ret_id'  => $responseApi['after']['ret'],
            'command' => '/ppp/secret/add',
            'data'    => Arr::except($validated, ['password', 'secretapi'])
          ]);

          $dataArray['idMikrotikUser'] = $responseApi['after']['ret'];  // Tambahkan ke dataArray
        } else {
          $messageApi = '❌ Gagal menambahkan PPP secret ke Mikrotik.';
          Log::warning($messageApi, [
            'response' => $responseApi,
            'command'  => '/ppp/secret/add',
            'data'     => Arr::except($validated, ['password', 'secretapi'])
          ]);
        }
      }
      if ($find) {
        return $this->service->updateMikrotikUserWhere($dataArray, $idd, $messageApi);
      } else {
        return $this->service->storeUserMikrotik($dataArray, $messageApi);
      }
    } catch (\Throwable $e) {
      // Log error untuk debugging
      if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
        throw $e;
      }
      Log::error('Gagal menyimpan mapping: ' . $e->getMessage());

      return response()->json([
        'status' => false,
        'message' => 'Terjadi kesalahan pada server',
      ], 500);
    }
  }

  public function showMapping()
  {
    return view('content.mapping.mp-show-user');
  }
}
