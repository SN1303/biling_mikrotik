<?php

use App\Http\Controllers\Master\GoogleMapClientController;
use App\Http\Controllers\Master\GoogleMapController;

Route::prefix('google-map')->as('google-map.')->controller(GoogleMapController::class)->group(function () {
    // Views
    Route::get('/', 'index')->name('index');
    Route::get('/standalone', 'standalone')->name('standalone');

    // Data endpoints
    Route::get('/data', 'getMapData')->name('data');
    Route::get('/select-options', 'getSelectOptions')->name('select-options');

    // === POSITION & WAYPOINTS ===
    Route::put('/position/{type}/{id}', 'updatePosition')->name('position.update');
    Route::put('/route-waypoints/{type}/{id}', 'updateRouteWaypoints')->name('route-waypoints.update');

    // === DEVICE CRUD ===
    // OLT
    Route::get('/olts', 'getOLTs')->name('olts');
    Route::get('/olt/{id}', 'getOLT')->name('olt.show');
    // OLT (perangkat inti) dan tambah/hapus pelanggan: hanya Admin. Teknisi cukup melihat dan mengubah lokasi.
    Route::post('/olt', 'createOLT')->name('olt.create')->middleware('role:1,2');
    Route::put('/olt/{id}', 'updateOLT')->name('olt.update')->middleware('role:1,2');
    Route::delete('/olt/{id}', 'deleteOLT')->name('olt.delete')->middleware('role:1,2');

    // ODC (hapus: hanya Admin)
    Route::get('/odcs', 'getODCs')->name('odcs');
    Route::get('/odc/{id}', 'getODC')->name('odc.show');
    Route::post('/odc', 'createODC')->name('odc.create');
    Route::put('/odc/{id}', 'updateODC')->name('odc.update');
    Route::delete('/odc/{id}', 'deleteODC')->name('odc.delete')->middleware('role:1,2');

    // ODP
    Route::get('/odps', 'getODPs')->name('odps');
    Route::get('/odp/{id}', 'getODP')->name('odp.show');
    Route::post('/odp', 'createODP')->name('odp.create');
    Route::put('/odp/{id}', 'updateODP')->name('odp.update');
    Route::delete('/odp/{id}', 'deleteODP')->name('odp.delete')->middleware('role:1,2');

    // Client
    Route::get('/clients', [GoogleMapClientController::class, 'getClients'])->name('clients');
    Route::get('/client/{id}', [GoogleMapClientController::class, 'getClient'])->name('client.show');
    Route::post('/client', [GoogleMapClientController::class, 'createClient'])->name('client.create')->middleware('role:1,2');
    Route::put('/client/{id}', [GoogleMapClientController::class, 'updateClient'])->name('client.update');
    Route::delete('/client/{id}', [GoogleMapClientController::class, 'deleteClient'])->name('client.delete')->middleware('role:1,2');

    // === IMPORT ===
    Route::get('/unmapped-items', 'getUnmappedItems')->name('unmapped-items');
    Route::post('/set-coordinates', 'setItemCoordinates')->name('set-coordinates');

    // === AREA ===
    Route::post('/area', 'createArea')->name('area.create');
    Route::put('/area/{id}', 'updateArea')->name('area.update');
    Route::delete('/area/{id}', 'deleteArea')->name('area.delete')->middleware('role:1,2');
});
