<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Lamtim_foto;
use App\SendRespon\LamtimResponse;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FotoController extends Controller
{
    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'idUser' => 'required|string',
                'fotos' => 'required|array|min:1',
                'fotos.*' => 'required|image|mimes:jpeg,png,jpg,gif|max:5120', // max 5MB per file
            ]);

            $idUser = decrypt($request->idUser);

            // Foto hanya boleh dilampirkan ke pelanggan (idRole 5) yang benar-benar ada
            if (!User::where('idRole', 5)->whereKey($idUser)->exists()) {
                return LamtimResponse::notFound('Pelanggan tidak ditemukan.');
            }
            $uploadedFiles = [];

            DB::beginTransaction();
            try {
                foreach ($request->file('fotos') as $file) {
                    // Ekstensi diambil dari isi file (jpg/png/gif), bukan dari nama kiriman pengguna,
                    // supaya file "gambar.php" tidak tersimpan sebagai skrip yang bisa dijalankan
                    $extension = $file->extension();
                    $filename = time() . '_' . uniqid() . '.' . $extension;
                    
                    // Disimpan di disk privat; hanya bisa dibuka staf lewat route foto.lihat
                    $path = $file->storeAs('fotos/user/' . $idUser, $filename, Lamtim_foto::DISK);
                    
                    // Get file size
                    $fileSize = $file->getSize();
                    $fileSizeFormatted = $this->formatFileSize($fileSize);
                    
                    // Save to database
                    $foto = Lamtim_foto::create([
                        'idPelanggan' => $idUser,
                        'idJenis' => 1, // Default jenis foto
                        'foto' => $path,
                        'extensi' => $extension,
                        'ukuran' => $fileSizeFormatted,
                        'ukuran2' => $fileSize
                    ]);
                    
                    $uploadedFiles[] = $foto;
                }

                DB::commit();
                
                return LamtimResponse::accept('Foto berhasil diupload.', [
                    'fotos' => $uploadedFiles
                ]);
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return LamtimResponse::badRequest('Validasi gagal: ' . implode(', ', Arr::flatten($e->errors())));
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return LamtimResponse::badRequest('ID pelanggan tidak valid.');
        } catch (\Exception $e) {
            Log::error('Gagal upload foto: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return LamtimResponse::internalServerError('Gagal upload foto.');
        }
    }

    /**
     * Get all photos by user ID
     */
    public function getByUser(Request $request, $id)
    {
        try {
            $idUser = decrypt($id);
            $fotos = Lamtim_foto::where('idPelanggan', $idUser)
                ->whereHas('user', fn($q) => $q->where('idRole', 5))
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'status' => true,
                'data' => $fotos->map(function($foto) {
                    $idTerenkripsi = encrypt($foto->id);
                    return [
                        'id' => $idTerenkripsi,
                        'path' => route('foto.lihat', $idTerenkripsi),
                        'nama' => $foto->foto ? basename($foto->foto) : '-',
                        'created_at' => $foto->created_at ? $foto->created_at->format('d-m-Y H:i:s') : '-'
                    ];
                })
            ]);
        } catch (\Exception $e) {
            Log::error('Gagal mengambil foto: ' . $e->getMessage());
            return LamtimResponse::internalServerError('Gagal mengambil foto.');
        }
    }

    /**
     * Tampilkan file foto pelanggan (hanya staf yang login; file tidak lagi di URL publik)
     */
    public function lihat(string $id)
    {
        try {
            $fotoId = decrypt($id);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            abort(404);
        }

        $foto = Lamtim_foto::whereKey($fotoId)
            ->whereHas('user', fn($q) => $q->where('idRole', 5))
            ->first();
        $disk = $foto?->diskFile();
        if (!$disk) {
            abort(404);
        }

        return Storage::disk($disk)->response($foto->foto, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function formatFileSize($bytes)
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' bytes';
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        if (auth()->user()->isBendahara()) abort(403, 'Akses ditolak');
        try {
            $fotoId = decrypt($id);
            // Hanya foto milik pelanggan (role 5) yang boleh dihapus lewat sini
            $foto = Lamtim_foto::whereKey($fotoId)
                ->whereHas('user', fn($q) => $q->where('idRole', 5))
                ->first();
            if (!$foto) {
                return LamtimResponse::notFound('Foto tidak ditemukan.');
            }

            // Hapus file (disk privat & disk lama); path di luar fotos/user/ tidak disentuh
            $foto->hapusFile();
            
            // Delete from database
            $foto->delete();

            Log::info('Foto pelanggan dihapus', [
                'foto_id' => $foto->id,
                'idPelanggan' => $foto->idPelanggan,
                'path' => $foto->foto,
                'oleh' => auth()->id(),
            ]);
            
            return LamtimResponse::accept('Foto berhasil dihapus.');
        } catch (\Exception $e) {
            Log::error('Gagal menghapus foto: ' . $e->getMessage());
            return LamtimResponse::internalServerError('Gagal menghapus foto.');
        }
    }
}
