<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! $this->isAdmin($request)) {
            return response()->json(['message' => 'Hanya admin yang dapat mengelola data user.'], 403);
        }

        $role = trim((string) $request->query('role', 'all'));
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $query = User::query()->orderByRaw("CASE WHEN role = 'admin' THEN 0 WHEN role = 'supervisor' THEN 1 WHEN role = 'cashier' THEN 2 ELSE 3 END")->orderBy('id');

        if ($role !== '' && $role !== 'all') {
            $query->where('role', $role);
        }

        $users = $query->get()
            ->filter(function (User $u) use ($search): bool {
                if ($search === '') {
                    return true;
                }
                $haystack = mb_strtolower(implode(' ', [
                    $u->name,
                    $u->username ?? '',
                    $u->email,
                    $u->code ?? '',
                    $u->role,
                ]));

                return str_contains($haystack, $search);
            })
            ->map(fn (User $u) => $u->toFrontendArray())
            ->values();

        return response()->json(['data' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->isAdmin($request)) {
            return response()->json(['message' => 'Hanya admin yang dapat menambahkan user.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:4', 'max:100'],
            'role' => ['required', 'in:sales,cashier'],
            'code' => ['nullable', 'string', 'max:60'],
            'outlet_name' => ['nullable', 'string', 'max:150'],
            'outlet_code' => ['nullable', 'string', 'max:50'],
        ]);

        $username = mb_strtolower(trim($validated['username']));
        $email = mb_strtolower(trim($validated['email']));

        $conflict = User::query()
            ->whereRaw('LOWER(username) = ?', [$username])
            ->orWhereRaw('LOWER(email) = ?', [$email])
            ->exists();

        if ($conflict) {
            return response()->json(['message' => 'Username atau email sudah digunakan.'], 422);
        }

        $defaultCode = $validated['role'] === 'cashier' ? 'Kasir' : 'Sales';

        $user = User::query()->create([
            'name' => trim($validated['name']),
            'username' => $username,
            'email' => $email,
            'password' => $validated['password'],
            'role' => $validated['role'],
            'code' => trim((string) ($validated['code'] ?? '')) ?: $defaultCode,
            'outlet_name' => trim((string) ($validated['outlet_name'] ?? '')) ?: config('pos.store.branch'),
            'outlet_code' => trim((string) ($validated['outlet_code'] ?? '')) ?: 'QZ-JKT-01',
        ]);

        return response()->json([
            'message' => 'User baru berhasil ditambahkan.',
            'data' => $user->toFrontendArray(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (! $this->isAdmin($request)) {
            return response()->json(['message' => 'Hanya admin yang dapat mengubah user.'], 403);
        }

        $user = User::query()->find($id);
        if (! $user) {
            return response()->json(['message' => 'User tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'username' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'role' => ['sometimes', 'required', 'in:sales,cashier,supervisor,admin'],
            'code' => ['nullable', 'string', 'max:60'],
            'outlet_name' => ['nullable', 'string', 'max:150'],
        ]);

        if (isset($validated['username'])) {
            $uName = mb_strtolower(trim($validated['username']));
            $dup = User::query()->where('id', '!=', $id)->whereRaw('LOWER(username) = ?', [$uName])->exists();
            if ($dup) {
                return response()->json(['message' => 'Username sudah digunakan user lain.'], 422);
            }
            $validated['username'] = $uName;
        }

        if (isset($validated['email'])) {
            $uMail = mb_strtolower(trim($validated['email']));
            $dup = User::query()->where('id', '!=', $id)->whereRaw('LOWER(email) = ?', [$uMail])->exists();
            if ($dup) {
                return response()->json(['message' => 'Email sudah digunakan user lain.'], 422);
            }
            $validated['email'] = $uMail;
        }

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        // Jaga agar user utama admin tidak kehilangan role admin
        if ($user->username === 'admin' && isset($validated['role']) && $validated['role'] !== 'admin') {
            return response()->json(['message' => 'Role akun admin utama tidak dapat diubah.'], 422);
        }

        $user->fill($validated);
        $user->save();

        return response()->json([
            'message' => 'Data user berhasil diperbarui.',
            'data' => $user->toFrontendArray(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! $this->isAdmin($request)) {
            return response()->json(['message' => 'Hanya admin yang dapat menghapus user.'], 403);
        }

        $user = User::query()->find($id);
        if (! $user) {
            return response()->json(['message' => 'User tidak ditemukan.'], 404);
        }

        if ($user->id === $request->user()?->id || $user->username === 'admin') {
            return response()->json(['message' => 'Akun admin utama / sesi aktif tidak dapat dihapus.'], 422);
        }

        $user->apiTokens()->delete();
        $user->delete();

        return response()->json(['message' => 'User berhasil dihapus.']);
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()?->role === 'admin';
    }
}
