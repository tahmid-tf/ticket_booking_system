<?php

use App\Http\Controllers\Api\Scanner\ScannerController;
use Illuminate\Support\Facades\Route;

/*
| Gate scanner API, authenticated by per-device Sanctum tokens.
*/
Route::middleware(['feature:device_scanner', 'auth:sanctum', 'scanner.device', 'throttle:240,1'])->prefix('scanner')->name('api.scanner.')->group(function () {
    Route::get('/events', [ScannerController::class, 'events'])->name('events');
    Route::get('/events/{event:ulid}/manifest', [ScannerController::class, 'manifest'])->name('manifest');
    Route::post('/events/{event:ulid}/scans', [ScannerController::class, 'sync'])->name('sync');
});
