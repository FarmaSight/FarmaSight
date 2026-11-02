<?php

use App\Http\Controllers\CuacaController;
use App\Http\Controllers\KeterkaitanController;
use App\Http\Controllers\PemesananController;
use App\Http\Controllers\PrediksiController;
use App\Http\Controllers\RingkasanController;
use App\Http\Controllers\SimulasiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/ringkasan', RingkasanController::class)->name('ringkasan');
    Route::get('/prediksi', PrediksiController::class)->name('prediksi');
    Route::get('/cuaca', CuacaController::class)->name('cuaca');
    Route::get('/pemesanan', [PemesananController::class, 'show'])->name('pemesanan');
    Route::post('/pemesanan/{code}/keputusan', [PemesananController::class, 'store'])->name('pemesanan.keputusan');
    Route::get('/keterkaitan', KeterkaitanController::class)->name('keterkaitan');
    Route::get('/simulasi', [SimulasiController::class, 'show'])->name('simulasi');
    Route::post('/simulasi/jalankan', [SimulasiController::class, 'run'])->name('simulasi.jalankan');
});
