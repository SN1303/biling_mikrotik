<?php

use App\Http\Controllers\Master\TagihanController;

Route::prefix('tagihan')->as('tagihan.')->controller(TagihanController::class)->group(function () {
  Route::get('/', 'index')->name('index');
  Route::get('/lunas', 'lunas')->name('lunas');

  // Khusus Super Admin, Admin, Bendahara (role 1, 2, 3)
  Route::middleware('role:1,2,3')->group(function () {
    Route::get('/rekap', 'rekap')->name('rekap');
    Route::get('/generate', 'generate')->name('generate');
    Route::post('/generate-tagihan-bulanan', 'generateTagihanBulanan')->name('generate-tagihan-bulanan');
    Route::get('/generate-pratinjau', 'pratinjauGenerate')->name('generate-pratinjau');

    // Pembatalan pembayaran hanya oleh Super Admin, Admin, Bendahara
    Route::post('/batal-pembayaran/{id}', 'batalPembayaran')->name('batal-pembayaran');

    // Setoran tunai kolektor dicatat oleh Admin/Bendahara, bukan oleh kolektor sendiri
    Route::post('/setoran', 'simpanSetoran')->name('setoran.simpan');
    Route::delete('/setoran/{id}', 'batalSetoran')->whereNumber('id')->name('setoran.batal');
  });

  // Hapus tagihan hanya Super Admin & Admin (role 1, 2)
  Route::middleware('role:1,2')->group(function () {
    Route::delete('/destroy/{id}', 'destroy')->name('destroy');
  });

  Route::get('/data/json', 'json')->name('json');

  // Kolektor (6, 7) hanya melihat rekap miliknya sendiri; dibatasi di controller
  Route::get('/rekap-kolektor', 'rekapKolektor')->name('rekap-kolektor');

  // Kasir: semua role penagihan (1, 2, 3, 6, 7)
  Route::post('/bayar/{id}', 'bayar')->name('bayar');
  Route::post('/ganti-paket/{id}', 'gantiPaket')->name('ganti-paket');
  Route::get('/bayar-dimuka/cari-pelanggan', 'cariPelangganDimuka')->name('bayar-dimuka.cari');
  // id pelanggan (terenkripsi) dikirim di query/body: hasil encrypt() bisa berisi "/" yang merusak path
  Route::get('/bayar-dimuka/pratinjau', 'pratinjauBayarDimuka')->name('bayar-dimuka.pratinjau');
  Route::post('/bayar-dimuka', 'bayarDimuka')->name('bayar-dimuka');

  Route::get('/{id}', 'show')->name('show');
});
