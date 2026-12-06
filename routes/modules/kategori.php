<?php

use App\Http\Controllers\Master\KategoriController;

Route::prefix('kategori')->as('kategori.')->controller(KategoriController::class)->group(function () {
  Route::get('/', 'index')->name('index');
  Route::post('/', 'store')->name('store');
  Route::put('/{id}', 'update')->name('update');
  Route::delete('/{id}', 'destroy')->name('destroy');
  Route::get('/data/json', 'json')->name('json');
});
