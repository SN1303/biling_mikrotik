<?php

namespace Modules\Setting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    public function index()
    {
        return view('setting::index');
    }

    public function hapusBersih(Request $request)
    {
        $request->validate([
            'password' => 'required|current_password',
            'groups' => 'required|array|min:1',
            'groups.*' => 'string|in:pelanggan,tagihan,layanan,infrastruktur,pemetaan,logs',
        ], [
            'password.required' => 'Masukkan password akun Anda untuk melanjutkan.',
            'password.current_password' => 'Password salah. Data tidak dihapus.',
            'groups.required' => 'Pilih minimal satu kelompok data yang akan dihapus.',
            'groups.*.in' => 'Kelompok data tidak dikenal.',
        ]);

        $groups = $request->groups;
        $deletedTables = [];

        // Jejak audit ditulis SEBELUM data dihapus (password tidak ikut dicatat)
        Log::warning('Hapus bersih data dimulai', [
            'oleh' => $request->user()->id,
            'email' => $request->user()->email,
            'ip' => $request->ip(),
            'groups' => $groups,
        ]);

        try {
            // Catatan: Truncate di MySQL adalah DDL dan menyebabkan implicit commit, 
            // sehingga tidak bisa dibungkus dalam transaction secara efektif.
            Schema::disableForeignKeyConstraints();

            if (in_array('pelanggan', $groups)) {
                $this->safeTruncate('lamtim_user_mikrotik_details');
                $this->safeTruncate('lamtim_user_details');
                DB::table('users')->where('idRole', 5)->delete();
                $deletedTables[] = 'Data Pelanggan';
            }

            if (in_array('tagihan', $groups)) {
                $this->safeTruncate('lamtim_tagihans');
                $this->safeTruncate('lamtim_transaksis');
                $this->safeTruncate('lamtim_diskons');
                $this->safeTruncate('lamtim_payment_metodes');
                $deletedTables[] = 'Data Tagihan & Transaksi';
            }

            if (in_array('layanan', $groups)) {
                $this->safeTruncate('lamtim_pakets');
                $this->safeTruncate('lamtim_kategoris');
                $deletedTables[] = 'Data Layanan (Paket & Kategori)';
            }

            if (in_array('infrastruktur', $groups)) {
                $this->safeTruncate('lamtim_mikrotiks');
                $this->safeTruncate('lamtim_olts');
                $this->safeTruncate('lamtim_odcs');
                $this->safeTruncate('lamtim_odps');
                $this->safeTruncate('lamtim_ip_pools');
                $this->safeTruncate('lamtim_address_lists');
                $deletedTables[] = 'Data Infrastruktur (Mikrotik, OLT, ODC, ODP, IP Pool, Address List)';
            }

            if (in_array('pemetaan', $groups)) {
                $this->safeTruncate('lamtim_areas');
                $this->hapusFileFoto();
                $this->safeTruncate('lamtim_fotos');
                $deletedTables[] = 'Data Pemetaan (Area, Foto)';
            }

            if (in_array('logs', $groups)) {
                $this->safeTruncate('lamtim_logs');
                $deletedTables[] = 'Data Log Sistem';
            }

            Log::warning('Hapus bersih data selesai', ['oleh' => $request->user()->id, 'dihapus' => $deletedTables]);

            return response()->json([
                'success' => true,
                'message' => 'Berhasil menghapus: ' . implode(', ', $deletedTables)
            ]);

        } catch (\Throwable $e) {
            Log::error('Hapus bersih data gagal: ' . $e->getMessage(), ['oleh' => $request->user()->id]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data. Periksa log server.'
            ], 500);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * Hapus file foto di disk 'public' sebelum barisnya dihapus, supaya tidak jadi file yatim.
     */
    private function hapusFileFoto(): void
    {
        if (!Schema::hasTable('lamtim_fotos')) {
            return;
        }
        DB::table('lamtim_fotos')->whereNotNull('foto')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                if (\App\Models\Lamtim_foto::pathAman($row->foto)) {
                    Storage::disk(\App\Models\Lamtim_foto::DISK)->delete($row->foto);
                    Storage::disk(\App\Models\Lamtim_foto::DISK_LAMA)->delete($row->foto);
                }
            }
        });
    }

    private function safeTruncate($table)
    {
        if (Schema::hasTable($table)) {
            DB::table($table)->truncate();
        }
    }
}
