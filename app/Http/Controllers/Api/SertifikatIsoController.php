<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SertifikatIso;
use App\Models\StandarIso;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class SertifikatIsoController extends Controller
{
    public function index(Request $request)
    {
        $query = SertifikatIso::with(['standarIso', 'unitKerja'])->orderBy('tanggal_kedaluwarsa');
        if (strtolower($request->user()->role) === 'auditee') {
            $query->where(function ($query) use ($request) {
                $query->where('unit_kerja_id', $request->user()->unit_kerja_id)
                    ->orWhereNull('unit_kerja_id');
            });
        }

        $certificates = $query->get()->map(function ($certificate) {
            $hasFile = $certificate->file_path && Storage::disk('public')->exists($certificate->file_path);

            return [
                'id' => $certificate->id,
                'standard' => $certificate->standarIso?->kode_standar,
                'department' => $certificate->unitKerja?->nama_unit,
                'title' => $certificate->nama_sertifikat,
                'number' => $certificate->nomor_sertifikat,
                'issuer' => $certificate->penerbit,
                'issueDate' => $certificate->tanggal_terbit,
                'expiryDate' => $certificate->tanggal_kedaluwarsa,
                'fileName' => $hasFile ? basename($certificate->file_path) : null,
                'fileUrl' => $hasFile ? Storage::disk('public')->url($certificate->file_path) : null,
            ];
        });

        return response()->json(['success' => true, 'data' => $certificates]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $isIso = strtolower($user->role) === 'auditee';
        abort_unless($isIso || in_array(strtolower($user->role), ['spi', 'admin'], true), 403, 'Akses sertifikat tidak diizinkan.');
        abort_if($isIso && ! $user->unit_kerja_id, 422, 'Akun Tim ISO belum terhubung ke unit kerja.');
        $validated = $request->validate([
            'standard' => 'required|string', 'title' => 'required|string|max:255',
            'number' => 'required|string|max:255|unique:sertifikat_iso,nomor_sertifikat',
            'issuer' => 'required|string|max:255', 'issueDate' => 'required|date', 'expiryDate' => 'required|date|after_or_equal:issueDate',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
        ]);
        $standardId = StandarIso::where('kode_standar', $validated['standard'])->value('id');
        abort_unless($standardId, 422, 'Standar ISO tidak ditemukan.');
        $unitId = $isIso ? $user->unit_kerja_id : null;
        $unitCode = UnitKerja::whereKey($unitId)->value('kode_unit') ?: 'shared';
        $path = $request->file('file')?->store('certificates/'.$unitCode, 'public');
        $certificate = SertifikatIso::create([
            'standar_iso_id' => $standardId, 'unit_kerja_id' => $unitId, 'uploaded_by' => $user->id,
            'nama_sertifikat' => $validated['title'],
            'nomor_sertifikat' => $validated['number'], 'penerbit' => $validated['issuer'],
            'tanggal_terbit' => $validated['issueDate'], 'tanggal_kedaluwarsa' => $validated['expiryDate'],
            'status' => $this->expiryStatus($validated['expiryDate']), 'file_path' => $path,
        ]);

        return response()->json(['success' => true, 'data' => $certificate], 201);
    }

    public function update(Request $request, int $id)
    {
        $user = $request->user();
        $isIso = strtolower($user->role) === 'auditee';
        abort_unless($isIso || in_array(strtolower($user->role), ['spi', 'admin'], true), 403, 'Akses sertifikat tidak diizinkan.');
        abort_if($isIso && ! $user->unit_kerja_id, 422, 'Akun Tim ISO belum terhubung ke unit kerja.');
        $query = SertifikatIso::query();
        if ($isIso) {
            $query->where('unit_kerja_id', $user->unit_kerja_id);
        }
        $certificate = $query->findOrFail($id);
        $validated = $request->validate([
            'standard' => 'sometimes|required|string|exists:standar_iso,kode_standar', 'title' => 'sometimes|required|string|max:255',
            'number' => 'sometimes|required|string|max:255|unique:sertifikat_iso,nomor_sertifikat,'.$id,
            'issuer' => 'sometimes|required|string|max:255', 'issueDate' => 'sometimes|required|date',
            'expiryDate' => 'sometimes|required|date', 'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
        ]);
        $expiry = $validated['expiryDate'] ?? $certificate->tanggal_kedaluwarsa;
        $unitId = $isIso ? $user->unit_kerja_id : $certificate->unit_kerja_id;
        $unitCode = UnitKerja::whereKey($unitId)->value('kode_unit') ?: 'shared';
        $newPath = $request->file('file')?->store('certificates/'.$unitCode, 'public');
        $path = $newPath ?: $certificate->file_path;
        if ($newPath && $certificate->file_path && $certificate->file_path !== $newPath) {
            Storage::disk('public')->delete($certificate->file_path);
        }
        $certificate->update([
            'standar_iso_id' => isset($validated['standard']) ? StandarIso::where('kode_standar', $validated['standard'])->value('id') : $certificate->standar_iso_id,
            'unit_kerja_id' => $unitId,
            'uploaded_by' => $certificate->uploaded_by ?: $user->id,
            'nama_sertifikat' => $validated['title'] ?? $certificate->nama_sertifikat,
            'nomor_sertifikat' => $validated['number'] ?? $certificate->nomor_sertifikat,
            'penerbit' => $validated['issuer'] ?? $certificate->penerbit,
            'tanggal_terbit' => $validated['issueDate'] ?? $certificate->tanggal_terbit,
            'tanggal_kedaluwarsa' => $expiry,
            'status' => $this->expiryStatus($expiry), 'file_path' => $path,
        ]);

        return response()->json(['success' => true, 'data' => $certificate->fresh()]);
    }

    private function expiryStatus(string $date): string
    {
        $days = Carbon::today()->diffInDays(Carbon::parse($date), false);

        return $days < 0 ? 'Kedaluwarsa' : ($days <= 90 ? 'Akan Kedaluwarsa' : 'Aktif');
    }
}
