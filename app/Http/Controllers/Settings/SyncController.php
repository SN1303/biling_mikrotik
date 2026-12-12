<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sync\TarikSyncRequest;
use App\Http\Requests\Sync\TerapkanSyncRequest;
use App\Models\Lamtim_kategori;
use App\Models\Lamtim_mikrotik;
use App\Services\SinkronMikrotikService;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SyncController extends Controller
{
    public function __construct(private SinkronMikrotikService $sinkron)
    {
    }

    public function index()
    {
        $mikrotiks = Lamtim_mikrotik::where('isActive', 1)->get(['id', 'nama', 'ip']);
        $kategoris = Lamtim_kategori::where('isActive', 1)->get(['id', 'nama']);
        return view('content.settings.sync', compact('mikrotiks', 'kategoris'));
    }

    /** Baca router + bandingkan dengan DB. Tidak menulis DB. */
    public function tarik(TarikSyncRequest $request)
    {
        // Router dengan ribuan akun bisa melewati batas default 30 detik
        set_time_limit(600);

        return $this->jalankan(fn() => $this->sinkron->tarik(
            (int) $request->user()->id,
            Lamtim_mikrotik::findOrFail($request->validated('id_mikrotik'))
        ));
    }

    /** Terapkan pilihan admin dari snapshot hasil tarik. */
    public function terapkan(TerapkanSyncRequest $request)
    {
        set_time_limit(600);

        return $this->jalankan(fn() => $this->sinkron->terapkan((int) $request->user()->id, $request->validated()));
    }

    /** Kesalahan yang diharapkan (410/409/422) jadi {message}; sisanya dicatat, pesan awam ke user. */
    private function jalankan(\Closure $aksi)
    {
        try {
            return response()->json($aksi());
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            // Pesan QueryException memuat SQL + binding (termasuk password PPPoE): jangan ditulis ke log
            Log::error('Sinkron MikroTik gagal: ' . ($e instanceof \Illuminate\Database\QueryException ? 'QueryException ' . $e->getCode() : $e->getMessage()));
            return response()->json(['message' => 'Proses sinkron gagal (detail di log server).'], 500);
        }
    }
}
