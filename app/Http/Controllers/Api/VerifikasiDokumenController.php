<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SigrasiNotification;
use App\Models\TemuanAudit;
use App\Models\UnitKerja;
use App\Models\User;
use App\Models\VerifikasiDokumen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class VerifikasiDokumenController extends Controller
{
    public function index(Request $request)
    {
        $query = VerifikasiDokumen::with(['temuanAudit.unitKerja', 'pengunggah']);
        if (! in_array(strtolower($request->user()->role), ['spi', 'admin'], true)) {
            $query->whereHas('temuanAudit', fn ($finding) => $finding->where('unit_kerja_id', $request->user()->unit_kerja_id));
        }
        $documents = $query->latest('tanggal_unggah')->get()->map(function ($item) {
            $hasFile = Storage::disk('public')->exists($item->file_path);

            return [
                'id' => $item->id,
                'findingId' => $item->temuan_audit_id,
                'department' => $item->temuanAudit?->unitKerja?->nama_unit,
                'document' => $item->nama_dokumen,
                'uploadedAt' => $item->tanggal_unggah,
                'uploader' => $item->pengunggah?->nama ?: $item->pengunggah_label,
                'status' => $item->status_verifikasi,
                'note' => $item->catatan_spi,
                'fileName' => $hasFile ? basename($item->file_path) : null,
                'fileUrl' => $hasFile ? Storage::disk('public')->url($item->file_path) : null,
            ];
        });

        return response()->json(['success' => true, 'data' => $documents]);
    }

    public function store(Request $request)
    {
        abort_unless(! in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim ISO yang dapat mengunggah dokumen tindak lanjut.');

        $validated = $request->validate([
            'temuan_audit_id' => 'required|integer|exists:temuan_audit,id',
            'nama_dokumen' => 'required|string|max:255',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480',
        ]);

        $finding = TemuanAudit::findOrFail($validated['temuan_audit_id']);
        abort_unless($request->user()->unit_kerja_id && $finding->unit_kerja_id === $request->user()->unit_kerja_id, 403, 'Dokumen hanya dapat diunggah untuk temuan di unit kerja Anda.');
        $unitCode = UnitKerja::whereKey($finding->unit_kerja_id)->value('kode_unit');
        $path = $request->file('file')->store('verifikasi/'.$unitCode, 'public');
        $revision = VerifikasiDokumen::where('temuan_audit_id', $validated['temuan_audit_id'])->max('revisi_ke') + 1;
        $document = VerifikasiDokumen::create([
            'temuan_audit_id' => $validated['temuan_audit_id'],
            'nama_dokumen' => $validated['nama_dokumen'],
            'pengunggah_id' => $request->user()->id,
            'revisi_ke' => $revision,
            'file_path' => $path,
            'tanggal_unggah' => now(),
            'status_verifikasi' => 'Menunggu Verifikasi',
        ]);
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'upload', 'object' => 'followup', 'detail' => 'Mengunggah dokumen '.$document->nama_dokumen]);
        User::whereIn('role', ['SPI', 'Admin'])->get()->each(fn ($user) => SigrasiNotification::create([
            'user_id' => $user->id, 'title' => 'Dokumen menunggu verifikasi',
            'detail' => 'Dokumen '.$document->nama_dokumen.' untuk temuan '.$finding->kode_temuan.' menunggu verifikasi.',
        ]));

        return response()->json(['success' => true, 'data' => $document], 201);
    }

    public function verify(Request $request, int $id)
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat memverifikasi dokumen.');

        $validated = $request->validate([
            'status_verifikasi' => 'required|in:Diterima,Ditolak',
            'catatan_spi' => 'nullable|string',
        ]);
        $document = VerifikasiDokumen::findOrFail($id);
        $document->update([
            ...$validated,
            'verifikator_id' => $request->user()->id,
        ]);
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'verify', 'object' => 'followup', 'detail' => 'Memverifikasi dokumen '.$document->nama_dokumen.': '.$validated['status_verifikasi']]);
        if ($document->pengunggah_id) {
            SigrasiNotification::create([
                'user_id' => $document->pengunggah_id, 'title' => 'Status dokumen diperbarui',
                'detail' => 'Dokumen '.$document->nama_dokumen.' berstatus '.$validated['status_verifikasi'].'.',
            ]);
        }

        return response()->json(['success' => true, 'data' => $document->fresh()]);
    }
}
