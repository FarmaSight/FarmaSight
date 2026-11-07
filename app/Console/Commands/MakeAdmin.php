<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeAdmin extends Command
{
    protected $signature = 'farmasight:make-admin {email} {--name=Admin} {--password= : Kosongkan untuk diminta di layar}';

    protected $description = 'Buat (atau jadikan admin) akun pengguna untuk masuk ke FarmaSight';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::where('email', $email)->first();
        $password = (string) $this->option('password');
        if (! $user && $password === '') {
            $password = (string) $this->secret('Kata sandi (min. 8 karakter)');
        }
        if (! $user && strlen($password) < 8) {
            $this->error('Kata sandi minimal 8 karakter.');

            return self::FAILURE;
        }

        $user ??= new User();
        $user->forceFill(['role' => 'admin', 'active' => true]);
        if (! $user->exists) {
            $user->forceFill(['name' => $this->option('name'), 'email' => $email, 'password' => Hash::make($password), 'email_verified_at' => now()]);
        } elseif ($password !== '') {
            $user->password = Hash::make($password);
        }
        $user->save();
        $this->info("Admin siap: $email");

        return self::SUCCESS;
    }
}
