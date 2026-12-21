<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SigrasiNotification;
use App\Models\StandarIso;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminDataController extends Controller
{
    public function users(Request $request)
    {
        $this->authorizeSpi($request);

        return response()->json(['success' => true, 'data' => User::with('unitKerja')->orderBy('nama')->get()->map(fn (User $user) => $this->userData($user))]);
    }

    public function storeUser(Request $request)
    {
        $this->authorizeSpi($request);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|alpha_dash|max:100|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:spi,iso',
            'departmentId' => 'nullable|integer|exists:unit_kerja,id',
        ]);

        $user = User::create([
            'nama' => $validated['name'], 'username' => $validated['username'],
            'email' => $validated['email'], 'password' => Hash::make($validated['password']),
            'role' => $validated['role'] === 'spi' ? 'SPI' : 'Auditee',
            'unit_kerja_id' => $validated['departmentId'] ?? null, 'is_active' => true,
        ]);

        return response()->json(['success' => true, 'data' => $this->userData($user->load('unitKerja'))], 201);
    }

    public function updateUser(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $user = User::findOrFail($id);
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'username' => 'sometimes|required|string|alpha_dash|max:100|unique:users,username,'.$id,
            'email' => 'sometimes|required|email|max:255|unique:users,email,'.$id,
            'password' => 'sometimes|nullable|string|min:8',
            'role' => 'sometimes|required|in:spi,iso',
            'departmentId' => 'sometimes|nullable|integer|exists:unit_kerja,id',
            'active' => 'sometimes|boolean',
        ]);
        $changes = [];
        foreach (['name' => 'nama', 'username' => 'username', 'email' => 'email', 'departmentId' => 'unit_kerja_id', 'active' => 'is_active'] as $input => $column) {
            if (array_key_exists($input, $validated)) {
                $changes[$column] = $validated[$input];
            }
        }
        if (isset($validated['role'])) {
            $changes['role'] = $validated['role'] === 'spi' ? 'SPI' : 'Auditee';
        }
        if (filled($validated['password'] ?? null)) {
            $changes['password'] = Hash::make($validated['password']);
        }
        $user->update($changes);
        if (array_key_exists('is_active', $changes) && ! $changes['is_active']) {
            $user->tokens()->delete();
        }

        return response()->json(['success' => true, 'data' => $this->userData($user->fresh('unitKerja'))]);
    }

    public function standards(Request $request)
    {
        $this->authorizeSpi($request);

        return response()->json(['success' => true, 'data' => StandarIso::with('klausulIso:id,standar_iso_id,nomor_klausul,nama_klausul')->orderBy('kode_standar')->get()->map(fn (StandarIso $standard) => [
            'id' => $standard->id, 'code' => $standard->kode_standar,
            'name' => $standard->nama_standar, 'active' => (bool) $standard->is_active,
            'clauses' => $standard->klausulIso->map(fn ($clause) => ['id' => $clause->id, 'number' => $clause->nomor_klausul, 'name' => $clause->nama_klausul]),
        ])]);
    }

    public function storeStandard(Request $request)
    {
        $this->authorizeSpi($request);
        $validated = $request->validate(['code' => 'required|string|max:100|unique:standar_iso,kode_standar', 'name' => 'required|string|max:255']);
        $standard = StandarIso::create(['kode_standar' => $validated['code'], 'nama_standar' => $validated['name'], 'is_active' => true]);

        return response()->json(['success' => true, 'data' => ['id' => $standard->id, 'code' => $standard->kode_standar, 'name' => $standard->nama_standar, 'active' => true]], 201);
    }

    public function updateStandard(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $standard = StandarIso::findOrFail($id);
        $validated = $request->validate([
            'code' => 'sometimes|required|string|max:100|unique:standar_iso,kode_standar,'.$id,
            'name' => 'sometimes|required|string|max:255', 'active' => 'sometimes|boolean',
        ]);
        $standard->update(array_filter([
            'kode_standar' => $validated['code'] ?? null,
            'nama_standar' => $validated['name'] ?? null,
            'is_active' => $validated['active'] ?? null,
        ], fn ($value) => $value !== null));

        return response()->json(['success' => true, 'data' => ['id' => $standard->id, 'code' => $standard->kode_standar, 'name' => $standard->nama_standar, 'active' => (bool) $standard->is_active]]);
    }

    public function departments(Request $request)
    {
        $this->authorizeSpi($request);

        return response()->json(['success' => true, 'data' => UnitKerja::orderBy('nama_unit')->get()->map(fn (UnitKerja $unit) => [
            'id' => $unit->id, 'code' => $unit->kode_unit, 'name' => $unit->nama_unit, 'head' => $unit->kepala_unit,
        ])]);
    }

    public function storeDepartment(Request $request)
    {
        $this->authorizeSpi($request);
        $validated = $request->validate(['code' => 'nullable|string|max:50|unique:unit_kerja,kode_unit', 'name' => 'required|string|max:255', 'head' => 'nullable|string|max:255']);
        $unit = UnitKerja::create([
            'kode_unit' => $validated['code'] ?: Str::upper(Str::slug($validated['name'], '-')),
            'nama_unit' => $validated['name'], 'kepala_unit' => $validated['head'] ?? null,
        ]);

        return response()->json(['success' => true, 'data' => ['id' => $unit->id, 'code' => $unit->kode_unit, 'name' => $unit->nama_unit, 'head' => $unit->kepala_unit]], 201);
    }

    public function updateDepartment(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $unit = UnitKerja::findOrFail($id);
        $validated = $request->validate([
            'code' => 'sometimes|nullable|string|max:50|unique:unit_kerja,kode_unit,'.$id,
            'name' => 'sometimes|required|string|max:255', 'head' => 'sometimes|nullable|string|max:255',
        ]);
        $unit->update(array_filter([
            'kode_unit' => $validated['code'] ?? null,
            'nama_unit' => $validated['name'] ?? null,
            'kepala_unit' => $validated['head'] ?? null,
        ], fn ($value) => $value !== null));

        return response()->json(['success' => true, 'data' => ['id' => $unit->id, 'code' => $unit->kode_unit, 'name' => $unit->nama_unit, 'head' => $unit->kepala_unit]]);
    }

    public function activities(Request $request)
    {
        $this->authorizeSpi($request);

        return response()->json(['success' => true, 'data' => ActivityLog::with('actor')->latest()->limit(200)->get()->map(fn (ActivityLog $activity) => [
            'id' => $activity->id, 'userId' => $activity->user_id,
            'user' => $activity->actor?->username ?? $activity->actor?->nama ?? 'Pengguna',
            'action' => $activity->action, 'object' => $activity->object,
            'detail' => $activity->detail, 'date' => $activity->created_at?->toISOString(),
        ])]);
    }

    public function storeActivity(Request $request)
    {
        $this->authorizeSpi($request);
        $validated = $request->validate(['action' => 'required|string|max:100', 'object' => 'required|string|max:100', 'detail' => 'nullable|string|max:1000']);
        $activity = ActivityLog::create(['user_id' => $request->user()->id, ...$validated]);

        return response()->json(['success' => true, 'data' => $activity], 201);
    }

    public function notifications(Request $request)
    {
        return response()->json(['success' => true, 'data' => SigrasiNotification::where('user_id', $request->user()->id)->latest()->get()->map(fn (SigrasiNotification $notification) => [
            'id' => $notification->id, 'userId' => $notification->user_id,
            'title' => $notification->title, 'detail' => $notification->detail,
            'subjectType' => $notification->subject_type, 'subjectId' => $notification->subject_id,
            'date' => $notification->created_at?->toISOString(), 'read' => $notification->read_at !== null,
        ])]);
    }

    public function updateNotification(Request $request, int $id)
    {
        $validated = $request->validate(['read' => 'required|boolean']);
        $notification = SigrasiNotification::where('user_id', $request->user()->id)->findOrFail($id);
        $notification->update(['read_at' => $validated['read'] ? now() : null]);

        return response()->json(['success' => true]);
    }

    public function deleteNotification(Request $request, int $id)
    {
        $notification = SigrasiNotification::where('user_id', $request->user()->id)->findOrFail($id);
        $notification->delete();

        return response()->json(['success' => true]);
    }

    public function readAllNotifications(Request $request)
    {
        SigrasiNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }

    private function authorizeSpi(Request $request): void
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat mengelola data ini.');
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->nama, 'username' => $user->username,
            'email' => $user->email, 'role' => in_array(strtolower($user->role), ['spi', 'admin'], true) ? 'spi' : 'iso',
            'departmentId' => $user->unit_kerja_id, 'department' => $user->unitKerja?->nama_unit,
            'active' => (bool) $user->is_active,
        ];
    }
}
