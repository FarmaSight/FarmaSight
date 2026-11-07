<?php

use App\Http\Controllers\CuacaController;
use App\Http\Controllers\ImporController;
use App\Http\Controllers\KeterkaitanController;
use App\Http\Controllers\ObatController;
use App\Http\Controllers\PemesananController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\PesananController;
use App\Http\Controllers\PrediksiController;
use App\Http\Controllers\RingkasanController;
use App\Http\Controllers\SimulasiController;
use App\Http\Controllers\StokController;
use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\FarmaSightAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', FarmaSightAccess::class])->group(function () {
    // Analitik
    Route::get('/ringkasan', RingkasanController::class)->name('ringkasan');
    Route::get('/prediksi', PrediksiController::class)->name('prediksi');
    Route::get('/cuaca', CuacaController::class)->name('cuaca');
    Route::post('/cuaca/perbarui', [CuacaController::class, 'refresh'])->name('cuaca.perbarui');
    Route::get('/pemesanan', [PemesananController::class, 'show'])->name('pemesanan');
    Route::post('/pemesanan/{code}/keputusan', [PemesananController::class, 'store'])->name('pemesanan.keputusan');
    Route::get('/keterkaitan', KeterkaitanController::class)->name('keterkaitan');
    Route::get('/simulasi', [SimulasiController::class, 'show'])->name('simulasi');
    Route::post('/simulasi/jalankan', [SimulasiController::class, 'run'])->name('simulasi.jalankan');

    // Stok
    Route::get('/obat', [ObatController::class, 'index'])->name('obat.index');
    Route::get('/obat/baru', [ObatController::class, 'create'])->name('obat.create');
    Route::post('/obat', [ObatController::class, 'store'])->name('obat.store');
    Route::get('/obat/{drug}', [ObatController::class, 'show'])->name('obat.show');
    Route::get('/obat/{drug}/ubah', [ObatController::class, 'edit'])->name('obat.edit');
    Route::put('/obat/{drug}', [ObatController::class, 'update'])->name('obat.update');

    Route::get('/stok/terima', [StokController::class, 'terimaForm'])->name('stok.terima');
    Route::post('/stok/terima', [StokController::class, 'terima'])->name('stok.terima.simpan');
    Route::get('/stok/pemakaian', [StokController::class, 'pemakaianForm'])->name('stok.pemakaian');
    Route::post('/stok/pemakaian', [StokController::class, 'pemakaian'])->name('stok.pemakaian.simpan');
    Route::get('/stok/penyesuaian', [StokController::class, 'penyesuaianForm'])->name('stok.penyesuaian');
    Route::post('/stok/penyesuaian', [StokController::class, 'penyesuaian'])->name('stok.penyesuaian.simpan');
    Route::post('/stok/batch/{batch}/hapus-buku', [StokController::class, 'hapusBuku'])->name('stok.hapusbuku');
    Route::get('/stok/riwayat', [StokController::class, 'riwayat'])->name('stok.riwayat');
    Route::post('/stok/riwayat/{group}/batal', [StokController::class, 'batalkan'])->whereUuid('group')->name('stok.batal');

    Route::get('/pesanan', [PesananController::class, 'index'])->name('pesanan.index');
    Route::post('/pesanan', [PesananController::class, 'store'])->name('pesanan.store');
    Route::post('/pesanan/{order}/batal', [PesananController::class, 'cancel'])->name('pesanan.batal');

    // Admin
    Route::middleware(AdminOnly::class)->group(function () {
        Route::get('/impor', [ImporController::class, 'index'])->name('impor.index');
        Route::get('/impor/templat/{type}', [ImporController::class, 'template'])->name('impor.templat');
        Route::post('/impor', [ImporController::class, 'store'])->name('impor.store');

        Route::get('/pengaturan', [PengaturanController::class, 'show'])->name('pengaturan');
        Route::put('/pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.simpan');
        Route::post('/pengaturan/bmkg/uji', [PengaturanController::class, 'probe'])->name('pengaturan.bmkg.uji');
        Route::post('/pengaturan/bmkg/perbarui', [PengaturanController::class, 'refreshBmkg'])->name('pengaturan.bmkg.perbarui');
        Route::post('/pengaturan/token', [PengaturanController::class, 'tokenStore'])->name('pengaturan.token');
        Route::delete('/pengaturan/token/{token}', [PengaturanController::class, 'tokenRevoke'])->name('pengaturan.token.cabut');

        Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
        Route::post('/pengguna', [PenggunaController::class, 'store'])->name('pengguna.store');
        Route::put('/pengguna/{user}', [PenggunaController::class, 'update'])->name('pengguna.update');
    });
});
