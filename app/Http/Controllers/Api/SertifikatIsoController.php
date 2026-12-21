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
        $this->authorizeViewer($request);
        $query = SertifikatIso::with(['standarIso', 'unitKerja'])->orderBy('tanggal_kedaluwarsa');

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
                'fileUrl' => $hasFile ? url('/api/sertifikat/'.$certificate->id.'/file') : null,
                'updatedAt' => $certificate->updated_at?->toISOString(),
            ];
        });

        return response()->json(['success' => true, 'data' => $certificates]);
    }

    public function store(Request $request)
    {
        $this->authorizeSpi($request);
        $user = $request->user();
        $validated = $request->validate([
            'standard' => 'required|string', 'title' => 'required|string|max:255',
            'number' => 'required|string|max:255|unique:sertifikat_iso,nomor_sertifikat',
            'issuer' => 'required|string|max:255', 'issueDate' => 'required|date', 'expiryDate' => 'required|date|after_or_equal:issueDate',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
        ]);
        $standardId = StandarIso::where('kode_standar', $validated['standard'])->value('id');
        abort_unless($standardId, 422, 'Standar ISO tidak ditemukan.');
        $unitId = null;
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

    public function file(Request $request, int $id)
    {
        $this->authorizeViewer($request);
        $certificate = SertifikatIso::findOrFail($id);
        $disk = Storage::disk('public');
        abort_unless($certificate->file_path && $disk->exists($certificate->file_path), 404, 'Berkas sertifikat tidak tersedia.');

        return response()->file($disk->path($certificate->file_path), [
            'Content-Type' => $disk->mimeType($certificate->file_path) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $certificate = SertifikatIso::findOrFail($id);
        $path = $certificate->file_path;
        $certificate->delete();
        if ($path && ! SertifikatIso::where('file_path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }

        return response()->json(['success' => true]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $user = $request->user();
        $certificate = SertifikatIso::findOrFail($id);
        $validated = $request->validate([
            'standard' => 'sometimes|required|string|exists:standar_iso,kode_standar', 'title' => 'sometimes|required|string|max:255',
            'number' => 'sometimes|required|string|max:255|unique:sertifikat_iso,nomor_sertifikat,'.$id,
            'issuer' => 'sometimes|required|string|max:255', 'issueDate' => 'sometimes|required|date',
            'expiryDate' => 'sometimes|required|date', 'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:20480',
        ]);
        $expiry = $validated['expiryDate'] ?? $certificate->tanggal_kedaluwarsa;
        $unitId = $certificate->unit_kerja_id;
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

    private function authorizeSpi(Request $request): void
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat mengelola sertifikat.');
    }

    private function authorizeViewer(Request $request): void
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin', 'auditee', 'iso'], true), 403, 'Akun tidak memiliki akses ke sertifikat ISO.');
    }
}
