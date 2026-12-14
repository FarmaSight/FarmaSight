<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

if (config('farmasight.public_demo')) {
    Route::redirect('/', '/ringkasan');
    Route::post('/demo/reset', function (Request $request) {
        $request->session()->invalidate();

        return redirect()->route('ringkasan');
    })->name('demo.reset');

    require __DIR__.'/farmasight.php';

    return;
}

// Menggantikan routes/web.php bawaan Breeze: halaman depan langsung ke Ringkasan,
// dan /dashboard (tujuan redirect bawaan Breeze setelah login) diarahkan ke Ringkasan.
Route::redirect('/', '/ringkasan');
Route::redirect('/dashboard', '/ringkasan')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/farmasight.php';
require __DIR__.'/auth.php';
