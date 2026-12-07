<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string|max:100',
            'password' => 'required',
        ]);

        $user = User::with('unitKerja')->where('username', $request->username)->first();
        $storedPassword = (string) ($user?->password ?? '');
        $usesLegacyBcrypt = str_starts_with($storedPassword, '$2a$');
        $passwordMatches = $user && ($usesLegacyBcrypt
            ? password_verify($request->password, $storedPassword)
            : Hash::check($request->password, $storedPassword));

        if (! $user || ! $user->is_active || ! $passwordMatches) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
            ], 401);
        }

        if ($usesLegacyBcrypt) {
            $user->forceFill(['password' => Hash::make($request->password)])->save();
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        ActivityLog::create(['user_id' => $user->id, 'action' => 'login', 'object' => 'user', 'detail' => 'Pengguna berhasil login']);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->nama,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $this->frontendRole($user->role),
                'departmentId' => $user->unit_kerja_id,
                'departmentName' => $user->unitKerja?->nama_unit,
            ],
        ]);
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|alpha_dash|max:100|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'nama' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'Auditee',
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat. Silakan masuk.',
            'user' => ['id' => $user->id, 'name' => $user->nama, 'username' => $user->username, 'email' => $user->email, 'role' => $this->frontendRole($user->role)],
        ], 201);
    }

    public function me(Request $request)
    {
        abort_unless($request->user()->is_active, 401, 'Akun ini sudah dinonaktifkan.');
        $user = $request->user()->load('unitKerja');

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->nama,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $this->frontendRole($user->role),
                'departmentId' => $user->unit_kerja_id,
                'departmentName' => $user->unitKerja?->nama_unit,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'message' => 'Berhasil logout']);
    }

    private function frontendRole(string $role): string
    {
        return in_array(strtolower($role), ['spi', 'admin'], true) ? 'spi' : 'iso';
    }
}
