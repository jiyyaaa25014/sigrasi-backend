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
        $query = ArsipDokumenAudit::with(['standarIso', 'klausulIso', 'unitKerja', 'picUser']);
        if (strtolower($request->user()->role) === 'auditee') {
            $query->where(function ($query) use ($request) {
                $query->where('unit_kerja_id', $request->user()->unit_kerja_id)
                    ->orWhereNull('unit_kerja_id');
            });
        }

        $archives = $query->latest()->get()->map(function ($item) {
            $hasFile = $item->file_path && Storage::disk('public')->exists($item->file_path);

            return [
                'id' => $item->id,
                'standard' => $item->standarIso?->kode_standar,
                'clause' => $item->klausulIso?->nomor_klausul,
                'title' => $item->nama_dokumen,
                'department' => $item->unitKerja?->nama_unit ?: 'Umum',
                'pic' => $item->picUser?->nama ?: $item->pic_label,
                'availability' => $item->ketersediaan,
                'note' => $item->keterangan,
                'fileName' => $hasFile ? basename($item->file_path) : null,
                'fileUrl' => $hasFile ? Storage::disk('public')->url($item->file_path) : null,
            ];
        });

        return response()->json(['success' => true, 'data' => $archives]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $isIso = strtolower($user->role) === 'auditee';
        abort_unless($isIso || in_array(strtolower($user->role), ['spi', 'admin'], true), 403, 'Akses arsip tidak diizinkan.');
        abort_if($isIso && ! $user->unit_kerja_id, 422, 'Akun Tim ISO belum terhubung ke unit kerja.');
        $validated = $request->validate([
            'standard' => 'required|string', 'clause' => 'nullable|string|max:255',
            'title' => 'required|string|max:255', 'department' => 'nullable|string',
            'pic' => 'nullable|string|max:255', 'availability' => 'required|in:Ada,Perlu Diperbarui,Belum Tersedia,Tidak Ada',
            'note' => 'nullable|string', 'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480',
        ]);
        $standardId = StandarIso::where('kode_standar', $validated['standard'])->value('id');
        abort_unless($standardId, 422, 'Standar ISO tidak ditemukan.');
        $clauseId = $validated['clause'] ? KlausulIso::where('standar_iso_id', $standardId)->where('nomor_klausul', $validated['clause'])->value('id') : null;
        $unitId = $isIso ? $user->unit_kerja_id : (filled($validated['department'] ?? null) ? UnitKerja::where('nama_unit', $validated['department'])->value('id') : null);
        $pic = $isIso ? $user->nama : ($validated['pic'] ?? null);
        $picId = $isIso ? $user->id : (filled($pic) ? User::where('nama', $pic)->value('id') : null);
        $unitCode = UnitKerja::whereKey($unitId)->value('kode_unit') ?: 'shared';
        $path = $request->file('file')?->store('archives/'.$unitCode, 'public');
        $item = ArsipDokumenAudit::create([
            'standar_iso_id' => $standardId, 'klausul_iso_id' => $clauseId, 'unit_kerja_id' => $unitId,
            'pic_user_id' => $picId, 'pic_label' => $pic,
            'nama_dokumen' => $validated['title'], 'ketersediaan' => $validated['availability'],
            'keterangan' => $validated['note'] ?? null, 'file_path' => $path,
        ]);

        return response()->json(['success' => true, 'data' => $item], 201);
    }

    public function update(Request $request, int $id)
    {
        $user = $request->user();
        $isIso = strtolower($user->role) === 'auditee';
        abort_unless($isIso || in_array(strtolower($user->role), ['spi', 'admin'], true), 403, 'Akses arsip tidak diizinkan.');
        abort_if($isIso && ! $user->unit_kerja_id, 422, 'Akun Tim ISO belum terhubung ke unit kerja.');
        $query = ArsipDokumenAudit::query();
        if ($isIso) {
            $query->where('unit_kerja_id', $user->unit_kerja_id);
        }
        $item = $query->findOrFail($id);
        $validated = $request->validate([
            'standard' => 'sometimes|required|string', 'clause' => 'sometimes|nullable|string|max:255',
            'title' => 'sometimes|required|string|max:255', 'department' => 'sometimes|nullable|string',
            'pic' => 'sometimes|nullable|string|max:255', 'availability' => 'sometimes|required|in:Ada,Perlu Diperbarui,Belum Tersedia,Tidak Ada',
            'note' => 'sometimes|nullable|string', 'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480',
        ]);
        $standardId = isset($validated['standard']) ? StandarIso::where('kode_standar', $validated['standard'])->value('id') : $item->standar_iso_id;
        abort_unless($standardId, 422, 'Standar ISO tidak ditemukan.');
        $clauseNumber = $validated['clause'] ?? ($item->klausulIso?->nomor_klausul);
        $unitName = $isIso ? null : ($validated['department'] ?? ($item->unitKerja?->nama_unit));
        $unitId = $isIso ? $user->unit_kerja_id : ($unitName ? UnitKerja::where('nama_unit', $unitName)->value('id') : null);
        $pic = $isIso ? $user->nama : ($validated['pic'] ?? ($item->picUser?->nama ?: $item->pic_label));
        $unitCode = UnitKerja::whereKey($unitId)->value('kode_unit') ?: 'shared';
        $newPath = $request->file('file')?->store('archives/'.$unitCode, 'public');
        $path = $newPath ?: $item->file_path;
        if ($newPath && $item->file_path && $item->file_path !== $newPath) {
            Storage::disk('public')->delete($item->file_path);
        }
        $item->update([
            'standar_iso_id' => $standardId,
            'klausul_iso_id' => $clauseNumber ? KlausulIso::where('standar_iso_id', $standardId)->where('nomor_klausul', $clauseNumber)->value('id') : null,
            'unit_kerja_id' => $unitId,
            'pic_user_id' => $isIso ? $user->id : ($pic ? User::where('nama', $pic)->value('id') : null),
            'pic_label' => $pic,
            'nama_dokumen' => $validated['title'] ?? $item->nama_dokumen,
            'ketersediaan' => $validated['availability'] ?? $item->ketersediaan,
            'keterangan' => $validated['note'] ?? $item->keterangan,
            'file_path' => $path,
        ]);

        return response()->json(['success' => true, 'data' => $item->fresh()]);
    }
}
