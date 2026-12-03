<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['nullable', 'string'],
            'username' => ['nullable', 'string'],
            'password' => ['required', 'string'],
            'portal' => ['nullable', 'in:sales,cashier'],
        ]);

        $login = trim((string) ($validated['email'] ?? $validated['username'] ?? ''));

        if ($login === '') {
            return response()->json(['message' => 'Email atau username wajib diisi.'], 422);
        }

        $needle = mb_strtolower($login);

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$needle])
            ->orWhereRaw('LOWER(username) = ?', [$needle])
            ->orWhereRaw('LOWER(code) = ?', [$needle])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Email/username atau kata sandi tidak valid.',
            ], 401);
        }

        return $this->issueTokenResponse($user, $validated['portal'] ?? 'pos');
    }

    public function demoLogin(Request $request): JsonResponse
    {
        if (! config('pos.allow_demo_login', true)) {
            return response()->json(['message' => 'Demo login dinonaktifkan.'], 403);
        }

        $portal = $request->input('portal', 'sales');
        $defaultEmail = $portal === 'cashier' ? 'kasir1@quarza.id' : 'firman@quarza.com';

        $user = User::query()->where('email', $defaultEmail)->first()
            ?? User::query()->where('role', $portal === 'cashier' ? 'cashier' : 'sales')->first()
            ?? User::query()->first();

        if (! $user) {
            return response()->json(['message' => 'Akun demo belum tersedia.'], 404);
        }

        return $this->issueTokenResponse($user, (string) $portal);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => $user->toFrontendArray(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var ApiToken|null $token */
        $token = $request->attributes->get('api_token');
        $token?->delete();

        return response()->json(['message' => 'Berhasil keluar dari sesi.']);
    }

    private function issueTokenResponse(User $user, string $portal): JsonResponse
    {
        $plainToken = Str::random(64);
        $ttlDays = max(1, (int) config('pos.token_ttl_days', 30));

        ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => $portal,
            'token_hash' => hash('sha256', $plainToken),
            'last_used_at' => now(),
            'expires_at' => now()->addDays($ttlDays),
        ]);

        return response()->json([
            'token' => $plainToken,
            'user' => $user->toFrontendArray(),
        ]);
    }
}
