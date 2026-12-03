<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        if (! $plainToken) {
            return response()->json([
                'message' => 'Sesi login tidak ditemukan. Silakan masuk kembali.',
            ], 401);
        }

        $hash = hash('sha256', $plainToken);

        $token = ApiToken::query()
            ->with('user')
            ->where('token_hash', $hash)
            ->first();

        if (! $token || ! $token->user) {
            return response()->json([
                'message' => 'Token autentikasi tidak valid.',
            ], 401);
        }

        if ($token->expires_at && $token->expires_at->isPast()) {
            $token->delete();

            return response()->json([
                'message' => 'Sesi login telah berakhir. Silakan masuk kembali.',
            ], 401);
        }

        // Perbarui last_used_at maksimal sekali per 5 menit untuk menekan penulisan DB SQLite
        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::setUser($token->user);
        $request->setUserResolver(static fn () => $token->user);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
