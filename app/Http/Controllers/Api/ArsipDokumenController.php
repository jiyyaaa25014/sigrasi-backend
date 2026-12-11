<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArsipDokumenAudit;
use App\Models\KlausulIso;
use App\Models\StandarIso;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ArsipDokumenController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeArchiveViewer($request);
        $query = ArsipDokumenAudit::with(['standarIso', 'klausulIso', 'unitKerja', 'relatedUnits', 'picUser', 'uploader']);

        $archives = $query->latest()->get()->map(function (ArsipDokumenAudit $item) {
            $hasFile = $item->file_path && Storage::disk('public')->exists($item->file_path);
            $departments = $item->relatedUnits->pluck('nama_unit')->values();
            if ($departments->isEmpty() && $item->unitKerja) {
                $departments = collect([$item->unitKerja->nama_unit]);
            }

            return [
                'id' => $item->id,
                'standard' => $item->standarIso?->kode_standar,
                'standardName' => $item->standarIso?->nama_standar,
                'clause' => $item->klausulIso?->nomor_klausul,
                'clauseName' => $item->klausulIso?->nama_klausul,
                'title' => $item->nama_dokumen,
                'department' => $departments->implode(', ') ?: 'Umum',
                'departments' => $departments,
                'pic' => $item->picUser?->nama ?: $item->pic_label,
                'availability' => $item->ketersediaan,
                'status' => match ($item->ketersediaan) {
                    // Availability means a file is present; it does not imply formal approval.
                    'Ada' => 'Tersedia',
                    'Belum Tersedia', 'Tidak Ada' => 'Draft',
                    default => $item->ketersediaan,
                },
                'note' => $item->keterangan,
                'fileName' => $hasFile ? basename($item->file_path) : null,
                'fileUrl' => $hasFile ? url('/api/arsip/'.$item->id.'/file') : null,
                'uploadedAt' => $item->created_at?->toISOString(),
                'uploader' => $item->uploader?->nama ?: $item->uploader?->username ?: $item->picUser?->nama ?: $item->pic_label ?: '—',
            ];
        });

        return response()->json(['success' => true, 'data' => $archives]);
    }

    public function store(Request $request)
    {
        $this->authorizeSpi($request);
        $this->normalizeDepartments($request);
        $validated = $request->validate([
            'standard' => 'required|string', 'clause' => 'nullable|string|max:255',
            'title' => 'required|string|max:255', 'department' => 'nullable|string',
            'departments' => 'sometimes|array', 'departments.*' => 'string|exists:unit_kerja,nama_unit',
            'pic' => 'nullable|string|max:255', 'availability' => 'required|in:Ada,Perlu Diperbarui,Belum Tersedia,Tidak Ada',
            'note' => 'nullable|string', 'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480',
        ]);
        $standardId = StandarIso::where('kode_standar', $validated['standard'])->value('id');
        abort_unless($standardId, 422, 'Standar ISO tidak ditemukan.');
        $clauseId = filled($validated['clause'] ?? null)
            ? KlausulIso::where('standar_iso_id', $standardId)->where('nomor_klausul', $validated['clause'])->value('id')
            : null;
        if (filled($validated['clause'] ?? null)) {
            abort_unless($clauseId, 422, 'Klausul tidak ditemukan pada standar yang dipilih.');
        }
        $unitNames = $validated['departments'] ?? (filled($validated['department'] ?? null) ? [$validated['department']] : []);
        $unitIds = UnitKerja::whereIn('nama_unit', $unitNames)->pluck('id');
        $unitId = $unitIds->first();
        $pic = $validated['pic'] ?? null;
        $path = $request->file('file')?->store('archives/'.(UnitKerja::whereKey($unitId)->value('kode_unit') ?: 'shared'), 'public');
        $item = ArsipDokumenAudit::create([
            'standar_iso_id' => $standardId, 'klausul_iso_id' => $clauseId, 'unit_kerja_id' => $unitId,
            'pic_user_id' => filled($pic) ? User::where('nama', $pic)->value('id') : null, 'pic_label' => $pic,
            'nama_dokumen' => $validated['title'], 'ketersediaan' => $validated['availability'],
            'keterangan' => $validated['note'] ?? null, 'file_path' => $path, 'uploaded_by_id' => $request->user()->id,
        ]);
        $item->relatedUnits()->sync($unitIds);

        return response()->json(['success' => true, 'data' => $item->fresh()], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $this->normalizeDepartments($request);
        $item = ArsipDokumenAudit::with(['unitKerja', 'relatedUnits', 'klausulIso'])->findOrFail($id);
        $validated = $request->validate([
            'standard' => 'sometimes|required|string', 'clause' => 'sometimes|nullable|string|max:255',
            'title' => 'sometimes|required|string|max:255', 'department' => 'sometimes|nullable|string',
            'departments' => 'sometimes|array', 'departments.*' => 'string|exists:unit_kerja,nama_unit',
            'pic' => 'sometimes|nullable|string|max:255', 'availability' => 'sometimes|required|in:Ada,Perlu Diperbarui,Belum Tersedia,Tidak Ada',
            'note' => 'sometimes|nullable|string', 'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480',
        ]);
        $standardId = isset($validated['standard']) ? StandarIso::where('kode_standar', $validated['standard'])->value('id') : $item->standar_iso_id;
        abort_unless($standardId, 422, 'Standar ISO tidak ditemukan.');
        $clauseNumber = array_key_exists('clause', $validated) ? $validated['clause'] : $item->klausulIso?->nomor_klausul;
        $clauseId = $clauseNumber ? KlausulIso::where('standar_iso_id', $standardId)->where('nomor_klausul', $clauseNumber)->value('id') : null;
        abort_unless(! $clauseNumber || $clauseId, 422, 'Klausul tidak ditemukan pada standar yang dipilih.');
        $unitNames = $validated['departments'] ?? (array_key_exists('department', $validated)
            ? (filled($validated['department']) ? [$validated['department']] : [])
            : $item->relatedUnits->pluck('nama_unit')->all());
        if (! array_key_exists('departments', $validated) && ! array_key_exists('department', $validated) && ! $unitNames && $item->unitKerja) {
            $unitNames = [$item->unitKerja->nama_unit];
        }
        $unitIds = UnitKerja::whereIn('nama_unit', $unitNames)->pluck('id');
        $unitId = $unitIds->first();
        $pic = $validated['pic'] ?? ($item->picUser?->nama ?: $item->pic_label);
        $newPath = $request->file('file')?->store('archives/'.(UnitKerja::whereKey($unitId)->value('kode_unit') ?: 'shared'), 'public');
        if ($newPath && $item->file_path) {
            Storage::disk('public')->delete($item->file_path);
        }
        $item->update([
            'standar_iso_id' => $standardId, 'klausul_iso_id' => $clauseId, 'unit_kerja_id' => $unitId,
            'pic_user_id' => filled($pic) ? User::where('nama', $pic)->value('id') : null, 'pic_label' => $pic,
            'nama_dokumen' => $validated['title'] ?? $item->nama_dokumen,
            'ketersediaan' => $validated['availability'] ?? $item->ketersediaan,
            'keterangan' => $validated['note'] ?? $item->keterangan, 'file_path' => $newPath ?: $item->file_path,
        ]);
        if (array_key_exists('departments', $validated) || array_key_exists('department', $validated)) {
            $item->relatedUnits()->sync($unitIds);
        }

        return response()->json(['success' => true, 'data' => $item->fresh()]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeSpi($request);
        $item = ArsipDokumenAudit::findOrFail($id);
        if ($item->file_path) {
            Storage::disk('public')->delete($item->file_path);
        }
        $item->delete();

        return response()->json(['success' => true]);
    }

    public function file(Request $request, int $id)
    {
        $this->authorizeArchiveViewer($request);
        $item = ArsipDokumenAudit::findOrFail($id);
        abort_unless($item->file_path && Storage::disk('public')->exists($item->file_path), 404, 'File arsip tidak ditemukan.');
        $path = Storage::disk('public')->path($item->file_path);

        return $request->boolean('download')
            ? response()->download($path, basename($item->file_path))
            : response()->file($path, ['Content-Disposition' => 'inline; filename="'.basename($item->file_path).'"']);
    }

    private function authorizeSpi(Request $request): void
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat mengelola arsip dokumen.');
    }

    private function authorizeArchiveViewer(Request $request): void
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin', 'auditee', 'iso'], true), 403, 'Akun tidak memiliki akses ke arsip dokumen ISO.');
    }

    private function normalizeDepartments(Request $request): void
    {
        if (! is_string($request->input('departments'))) {
            return;
        }

        $departments = json_decode($request->input('departments'), true);
        if (is_array($departments)) {
            $request->merge(['departments' => $departments]);
        }
    }
}
