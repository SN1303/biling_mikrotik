<?php

use App\Http\Controllers\Settings\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('settings')->as('settings.')->group(function () {
    Route::prefix('sync')->as('sync.')->controller(SyncController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/tarik', 'tarik')->name('tarik');
        Route::post('/terapkan', 'terapkan')->name('terapkan');
    });
});
