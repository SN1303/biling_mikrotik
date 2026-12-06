<?php

use App\Http\Controllers\Mikrotik\OltController;

Route::prefix('olt')->as('olt.')->controller(OltController::class)->group(function () {
  Route::get('/', 'index')->name('index');
  Route::post('/', 'store')->name('store');
  Route::put('/{id}', 'update')->name('update');
  Route::delete('/{id}', 'destroy')->name('destroy');
  Route::get('/data/json', 'json')->name('json');
});
