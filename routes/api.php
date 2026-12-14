<?php

use App\Http\Controllers\Api\IntegrationController;
use App\Http\Middleware\ApiTokenAuth;
use Illuminate\Support\Facades\Route;

if (config('farmasight.public_demo')) {
    return;
}

// API integrasi untuk sistem stok/SIMRS lain. Dimuat oleh bootstrap/app.php (awalan "api", grup middleware "api":
// tanpa sesi dan tanpa CSRF), jadi URL akhirnya /api/v1/... Otentikasi: header "Authorization: Bearer <token>".
Route::prefix('v1')->middleware([ApiTokenAuth::class, 'throttle:120,1'])->group(function () {
    Route::get('/drugs', [IntegrationController::class, 'drugs']);
    Route::put('/drugs/{code}', [IntegrationController::class, 'upsertDrug']);
    Route::post('/stock/receipts', [IntegrationController::class, 'receipt']);
    Route::post('/stock/dispenses', [IntegrationController::class, 'dispense']);
    Route::post('/stock/snapshot', [IntegrationController::class, 'snapshot']);
    Route::get('/predictions', [IntegrationController::class, 'predictions']);
});
