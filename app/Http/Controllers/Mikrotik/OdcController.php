<?php

namespace App\Http\Controllers\Mikrotik;

use App\Http\Controllers\Controller;
use App\Models\Lamtim_odc;
use App\Models\Lamtim_odp;
use App\Models\Lamtim_user_mikrotik_details;
use App\SendRespon\LamtimResponse;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class OdcController extends Controller
{
  protected BaseService $service;

  public function __construct()
  {
    $this->service = new BaseService(new Lamtim_odc());
  }
  /**
   * Display a listing of the resource.
   */
  public function index()
  {
    return view('content.server.odc');
  }


  /**
   * Store a newly created resource in storage.
   */
  public function store(Request $request)
  {

    $validated = $request->validate([
      'olt' => 'required|string|exists:lamtim_olts,id',
      'nama' => 'required|string|max:255',
      'kode' => 'required|string|max:255|unique:lamtim_odcs,kode',
      'port' => 'required|numeric',
      'sisa' => 'required|numeric',
      'portolt' => 'required|numeric',
    ]);
    if ((int)$validated['sisa'] > (int)$validated['port']) {
      return response()->json(['message' => 'Port sisa tidak boleh lebih dari total port.'], 422);
    }
    $data = [
      'idOlt' => $validated['olt'],
      'nama' => $validated['nama'],
      'kode' => strtoupper($validated['kode']),
      'port' => (int) $validated['port'],
      'portSisa' => (int) $validated['sisa'], #untuk + - jika port sudah terpakai oleh odp
      'portOlt' => (int) $validated['portolt'],
    ];
    return $this->service->store($data);
  }

  /**
   * Update the specified resource in storage.
   */
  public function update(Request $request, string $id)
  {
    $validated = $request->validate([
      'olt' => 'required|string|exists:lamtim_olts,id',
      'nama' => 'required|string|max:255',
      'kode' => 'required|string|max:255|unique:lamtim_odcs,kode,' . $this->idDari($id),
      'port' => 'required|numeric',
      'sisa' => 'required|numeric',
      'portolt' => 'required|numeric',
    ]);
    if ((int)$validated['sisa'] > (int)$validated['port']) {
      return response()->json(['message' => 'Port sisa tidak boleh lebih dari total port.'], 422);
    }
    $data = [
      'idOlt' => $validated['olt'],
      'nama' => $validated['nama'],
      'kode' => strtoupper($validated['kode']),
      'port' => (int) $validated['port'],
      'portSisa' => (int) $validated['port'],
      'portOlt' => (int) $validated['portolt'],

    ];
    return $this->service->update($data, $id);
  }

  /**
   * Remove the specified resource from storage.
   */
  public function destroy(string $id)
  {
    $idOdc = $this->idDari($id);
    if (!$idOdc) {
      return LamtimResponse::badRequest('ID tidak valid.');
    }
    // Sama dengan GoogleMapController::deleteODC
    $child = Lamtim_odc::where('idOdc', $idOdc)->count();
    $odp = Lamtim_odp::where('idOdc', $idOdc)->count();
    $pelanggan = Lamtim_user_mikrotik_details::where('idOdc', $idOdc)->count();
    if ($child > 0 || $odp > 0 || $pelanggan > 0) {
      $bagian = [];
      if ($child > 0) $bagian[] = "{$child} ODC turunan";
      if ($odp > 0) $bagian[] = "{$odp} ODP";
      if ($pelanggan > 0) $bagian[] = "{$pelanggan} pelanggan";
      return LamtimResponse::badRequest('ODC tidak bisa dihapus, masih ada ' . implode(', ', $bagian) . ' yang terhubung.');
    }
    return $this->service->deleteByEncryptedId($id);
  }
  /** ID terenkripsi dari route -> int, null bila tidak valid */
  private function idDari(string $id): ?int
  {
    try {
      return (int) decrypt($id);
    } catch (\Throwable $e) {
      return null;
    }
  }

  public function json(Request $request)
  {
    \App\Services\PortUsageService::recalculateAll();
    $columns = [
      'id',
      'idOlt',
      'kode',
      'nama',
      'port',
      'portSisa',
      'portOlt',
      'created_at'
    ];
    $callbacks = [
      'created_at' => function ($row) {
        return Carbon::parse($row->created_at)->format('d-m-Y H:i:s');
      },
      'olt' => function ($row) {
        return optional($row->olt)->nama;
      },
      'id' => function ($row) {
        return encrypt($row->id);
      },
    ];
    $with = [
      'olt:id,nama' // hanya ambil kolom id dan nama dari relasi olt
    ];
    return $this->service->getDatatablesJson($columns, $callbacks, $with);
  }
}
