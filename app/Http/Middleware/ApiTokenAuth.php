<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Otentikasi API sistem lain: header "Authorization: Bearer fs_...". Token dibuat admin di menu Pengaturan. */
class ApiTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();
        $token = $plain !== '' ? ApiToken::findValid($plain) : null;
        if (! $token) {
            return response()->json(['message' => 'Token API tidak valid atau sudah dicabut.'], 401);
        }
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
