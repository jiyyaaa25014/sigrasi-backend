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
use Illuminate\Support\Carbon;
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
                'recommendation' => $item->rekomendasi_perbaikan,
                'uploadedAt' => $item->tanggal_unggah,
                'uploader' => $item->pengunggah?->nama ?: $item->pengunggah_label,
                'status' => $this->displayStatus($item->status_verifikasi),
                'note' => $item->catatan_spi,
                'dueDateRevision' => $item->due_date_revisi ? substr((string) $item->due_date_revisi, 0, 10) : null,
                'fileName' => $hasFile ? basename($item->file_path) : null,
                'fileUrl' => $hasFile ? url('/api/verifikasi/'.$item->id.'/file') : null,
            ];
        });

        return response()->json(['success' => true, 'data' => $documents]);
    }

    public function store(Request $request)
    {
        abort_unless(! in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim ISO yang dapat mengunggah dokumen tindak lanjut.');

        $validated = $request->validate([
            'temuan_audit_id' => 'required|integer|exists:temuan_audit,id',
            'verifikasi_id' => 'nullable|integer|exists:verifikasi_dokumen,id',
            'nama_dokumen' => 'required|string|max:255',
            'rekomendasi_perbaikan' => 'required|string|max:5000',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx|max:20480',
        ]);

        $finding = TemuanAudit::findOrFail($validated['temuan_audit_id']);
        abort_unless($request->user()->unit_kerja_id && $finding->unit_kerja_id === $request->user()->unit_kerja_id, 403, 'Dokumen hanya dapat diunggah untuk temuan di unit kerja Anda.');
        $existingDocument = null;
        if (! empty($validated['verifikasi_id'])) {
            $existingDocument = VerifikasiDokumen::findOrFail($validated['verifikasi_id']);
            abort_unless((int) $existingDocument->temuan_audit_id === (int) $finding->id, 422, 'Dokumen revisi tidak cocok dengan temuan yang dipilih.');
            abort_unless(in_array($existingDocument->status_verifikasi, ['Revisi / Ditolak', 'Ditolak', 'Revisi'], true), 422, 'Hanya dokumen yang ditolak yang dapat dikirim sebagai revisi.');
        }
        $unitCode = UnitKerja::whereKey($finding->unit_kerja_id)->value('kode_unit');
        $path = $request->file('file')->store('verifikasi/'.$unitCode, 'public');
        if ($existingDocument) {
            $previousPath = $existingDocument->file_path;
            $revision = VerifikasiDokumen::where('temuan_audit_id', $validated['temuan_audit_id'])->max('revisi_ke') + 1;
            $existingDocument->update([
                'nama_dokumen' => $validated['nama_dokumen'],
                'rekomendasi_perbaikan' => $validated['rekomendasi_perbaikan'],
                'pengunggah_id' => $request->user()->id,
                'revisi_ke' => $revision,
                'file_path' => $path,
                'tanggal_unggah' => now(),
                'status_verifikasi' => 'Menunggu Verifikasi',
                'catatan_spi' => null,
                'due_date_revisi' => null,
                'verifikator_id' => null,
            ]);
            if ($previousPath && $previousPath !== $path) {
                Storage::disk('public')->delete($previousPath);
            }
            $document = $existingDocument->fresh();
            $activity = 'Mengirim revisi dokumen '.$document->nama_dokumen;
        } else {
            $revision = VerifikasiDokumen::where('temuan_audit_id', $validated['temuan_audit_id'])->max('revisi_ke') + 1;
            $document = VerifikasiDokumen::create([
                'temuan_audit_id' => $validated['temuan_audit_id'],
                'nama_dokumen' => $validated['nama_dokumen'],
                'rekomendasi_perbaikan' => $validated['rekomendasi_perbaikan'],
                'pengunggah_id' => $request->user()->id,
                'revisi_ke' => $revision,
                'file_path' => $path,
                'tanggal_unggah' => now(),
                'status_verifikasi' => 'Menunggu Verifikasi',
            ]);
            $activity = 'Mengunggah dokumen '.$document->nama_dokumen;
        }
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'upload', 'object' => 'followup', 'detail' => $activity]);
        User::whereIn('role', ['SPI', 'Admin'])->get()->each(fn ($user) => SigrasiNotification::create([
            'user_id' => $user->id, 'title' => 'Dokumen menunggu verifikasi',
            'subject_type' => 'document', 'subject_id' => $document->id,
            'read_at' => $finding->status === 'Closed' ? now() : null,
            'detail' => 'Dokumen '.$document->nama_dokumen.' untuk temuan '.$finding->kode_temuan.' menunggu verifikasi.',
        ]));

        return response()->json(['success' => true, 'data' => $document], $existingDocument ? 200 : 201);
    }

    public function verify(Request $request, int $id)
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat memverifikasi dokumen.');

        $validated = $request->validate([
            'status_verifikasi' => 'required|in:Approved,Diterima,Revisi / Ditolak,Ditolak',
            'catatan_spi' => 'required_if:status_verifikasi,Revisi / Ditolak,Ditolak|nullable|string|max:5000',
            'due_date_revisi' => 'required_if:status_verifikasi,Revisi / Ditolak,Ditolak|nullable|date_format:Y-m-d|after_or_equal:today',
        ]);
        if (in_array($validated['status_verifikasi'], ['Revisi / Ditolak', 'Ditolak'], true) && blank($validated['catatan_spi'] ?? null)) {
            return response()->json(['message' => 'Harap isi catatan alasan penolakan agar Tim ISO mengetahui bagian yang harus diperbaiki', 'errors' => ['catatan_spi' => ['Catatan SPI wajib diisi saat dokumen ditolak.']]], 422);
        }
        $document = VerifikasiDokumen::findOrFail($id);
        $approved = in_array($validated['status_verifikasi'], ['Approved', 'Diterima'], true);
        $storedStatus = $approved ? 'Approved' : 'Revisi / Ditolak';
        $document->update([
            'status_verifikasi' => $storedStatus,
            'catatan_spi' => $validated['catatan_spi'] ?? null,
            'due_date_revisi' => $approved ? null : $validated['due_date_revisi'],
            'verifikator_id' => $request->user()->id,
        ]);
        SigrasiNotification::where('subject_type', 'document')->where('subject_id', $document->id)
            ->where('title', 'Dokumen menunggu verifikasi')->whereNull('read_at')->update(['read_at' => now()]);
        $finding = $document->temuanAudit;
        if (! $approved && $finding) {
            $finding->update(['due_date' => $validated['due_date_revisi']]);
        }
        $note = trim($validated['catatan_spi'] ?? '');
        $decision = $approved ? 'Approved' : 'Revisi / Ditolak';
        $revisionDate = ! $approved ? Carbon::parse($validated['due_date_revisi'])->format('d-m-Y') : null;
        $revisionDeadline = $revisionDate ? '. Batas revisi: '.$revisionDate : '';
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => $approved ? 'approve' : 'reject', 'object' => 'followup', 'detail' => 'Dokumen '.$document->nama_dokumen.' '.$decision.($note !== '' ? '. Catatan SPI: '.$note : '').$revisionDeadline]);
        $recipients = User::where('unit_kerja_id', $finding?->unit_kerja_id)
            ->whereNotIn('role', ['SPI', 'Admin'])
            ->pluck('id');
        if ($document->pengunggah_id) {
            $recipients->push($document->pengunggah_id);
        }
        $recipients->unique()->each(fn ($userId) => SigrasiNotification::create([
            'user_id' => $userId,
            'subject_type' => 'document', 'subject_id' => $document->id,
            'title' => $approved ? 'Dokumen tindak lanjut disetujui' : 'Dokumen tindak lanjut perlu revisi',
            'detail' => 'Dokumen '.$document->nama_dokumen.' berstatus '.$decision.($note !== '' ? '. Catatan SPI: '.$note : '').$revisionDeadline.'.',
        ]));

        return response()->json(['success' => true, 'data' => $document->fresh()]);
    }

    public function file(Request $request, int $id)
    {
        $document = VerifikasiDokumen::with('temuanAudit')->findOrFail($id);
        $user = $request->user();
        if (! in_array(strtolower($user->role), ['spi', 'admin'], true)) {
            abort_unless($user->unit_kerja_id && $document->temuanAudit?->unit_kerja_id === $user->unit_kerja_id, 403, 'Dokumen bukan milik unit kerja Anda.');
        }
        abort_unless(Storage::disk('public')->exists($document->file_path), 404, 'File tindak lanjut tidak ditemukan.');
        $path = Storage::disk('public')->path($document->file_path);
        $name = basename($document->file_path);

        return $request->boolean('download')
            ? response()->download($path, $name)
            : response()->file($path, ['Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    private function displayStatus(?string $status): string
    {
        return match ($status) {
            'Diterima', 'Approved', 'Verified' => 'Approved',
            'Ditolak', 'Revisi', 'Revisi / Ditolak' => 'Revisi / Ditolak',
            default => 'Menunggu Verifikasi',
        };
    }
}
