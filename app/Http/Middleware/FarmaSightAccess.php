<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Menolak akun yang dinonaktifkan dan membagikan props umum (peran, pesan) ke semua halaman. */
class FarmaSightAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // getAttribute null = model baru dibuat di memori (kolom belum dimuat): bukan berarti nonaktif.
        if ($user && $user->getAttribute('active') !== null && ! $user->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Akun ini dinonaktifkan. Hubungi admin.']);
        }

        Inertia::share([
            'isAdmin' => $user?->role === 'admin',
            'importResult' => fn () => $request->session()->get('importResult'),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);

        return $next($request);
    }
}
