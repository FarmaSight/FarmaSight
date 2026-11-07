<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Shell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PenggunaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Pengguna/Index', Shell::props() + [
            'users' => User::orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'active' => (bool) $u->active,
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(['admin', 'petugas'])], 'password' => ['required', Password::min(8)],
        ], ['email.unique' => 'Email ini sudah terdaftar.']);

        $u = new User();
        $u->forceFill([
            'name' => $d['name'], 'email' => $d['email'], 'password' => Hash::make($d['password']), 'role' => $d['role'],
            'active' => true, 'email_verified_at' => now(),
        ])->save();

        return back()->with('success', 'Pengguna ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $d = $request->validate([
            'role' => ['required', Rule::in(['admin', 'petugas'])], 'active' => ['required', 'boolean'],
            'password' => ['nullable', Password::min(8)],
        ]);
        $demoted = $d['role'] !== 'admin' || ! $d['active'];
        if ($demoted && $user->role === 'admin' && User::where('role', 'admin')->where('active', true)->count() <= 1) {
            return back()->with('error', 'Harus ada minimal satu admin aktif.');
        }
        if ($user->id === $request->user()->id && $demoted) {
            return back()->with('error', 'Anda tidak bisa menurunkan atau menonaktifkan akun Anda sendiri.');
        }
        $user->forceFill(['role' => $d['role'], 'active' => $d['active']]);
        if (! empty($d['password'])) {
            $user->password = Hash::make($d['password']);
        }
        $user->save();

        return back()->with('success', 'Pengguna diperbarui.');
    }
}
