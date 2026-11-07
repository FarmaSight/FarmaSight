<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiToken extends Model
{
    protected $guarded = [];

    protected $casts = ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];

    /** Buat token baru. Teks token hanya dikembalikan sekali; yang disimpan hanya hash-nya. */
    public static function issue(string $name, ?int $userId): array
    {
        $plain = 'fs_'.bin2hex(random_bytes(24));
        $row = static::create(['name' => $name, 'user_id' => $userId, 'token_hash' => hash('sha256', $plain)]);

        return [$row, $plain];
    }

    public static function findValid(string $plain): ?self
    {
        return static::where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->first();
    }
}
