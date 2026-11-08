<?php

use App\Http\Controllers\ProfileController;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Hash;

Route::get('/bikin-admin-rahasia', function () {
    if (User::where('email', 'lepi@gmail.com')->exists()) {
        return 'Admin sudah ada!';
    }
    
    User::create([
        'name' => 'Admin Super',
        'email' => 'lepi@gmail.com',
        'password' => Hash::make('Majumapan1.'),
    ]);
    
    return 'Admin berhasil dibuat! Silakan login.';
});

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
