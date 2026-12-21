<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\KlausulIso;
use App\Models\SigrasiNotification;
use App\Models\TemuanAudit;
use App\Models\User;
use App\Models\VerifikasiDokumen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TemuanAuditController extends Controller
{
    // GET /api/temuan (Dengan pencarian & filter)
    public function index(Request $request)
    {
        $query = TemuanAudit::with(['unitKerja', 'standarIso', 'klausulIso', 'picUser', 'latestVerifikasiDokumen']);

        $user = $request->user();
        if (! in_array(strtolower($user->role), ['spi', 'admin'], true)) {
            abort_unless($user->unit_kerja_id, 403, 'Akun Tim ISO belum ditautkan ke unit kerja. Hubungi Tim SPI untuk memperbarui unit akun.');
            $query->where('unit_kerja_id', $user->unit_kerja_id);
        }

        if ($request->filled('search')) {
            $query->where(function ($query) use ($request) {
                $query->where('judul_temuan', 'like', '%'.$request->search.'%')
                    ->orWhere('kode_temuan', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->filled('unit_kerja_id')) {
            $query->where('unit_kerja_id', $request->unit_kerja_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $temuan = $query->orderBy('created_at', 'desc')->get()->map(function ($item) {
            $hasDocumentation = $item->dokumentasi_path && Storage::disk('public')->exists($item->dokumentasi_path);

            return [
                'id' => $item->id,
                'number' => $item->kode_temuan,
                'title' => $item->judul_temuan,
                'clause' => $item->klausulIso?->nomor_klausul,
                'auditDate' => $item->tanggal_temuan,
                'description' => $item->deskripsi,
                'location' => $item->lokasi_spesifik,
                'pic' => $item->picUser?->nama ?: $item->pic_label,
                'dueDate' => $item->due_date,
                'followupStatus' => $item->latestVerifikasiDokumen ? $this->followupDisplayStatus($item->latestVerifikasiDokumen->status_verifikasi) : null,
                'followupNote' => $item->latestVerifikasiDokumen?->catatan_spi,
                'dueDateRevision' => $item->latestVerifikasiDokumen?->due_date_revisi ? substr((string) $item->latestVerifikasiDokumen->due_date_revisi, 0, 10) : null,
                'status' => $item->status,
                'standardId' => $item->standar_iso_id,
                'standard' => $item->standarIso?->kode_standar,
                'standardName' => $item->standarIso?->nama_standar,
                'departmentId' => $item->unit_kerja_id,
                'department' => $item->unitKerja?->nama_unit,
                'createdAt' => $item->created_at?->toISOString(),
                'verificationDate' => $item->tanggal_verifikasi,
                'documentationFileName' => $hasDocumentation ? basename($item->dokumentasi_path) : null,
                'documentationUrl' => $hasDocumentation ? url('/api/temuan/'.$item->id.'/file') : null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $temuan,
        ]);
    }

    private function followupDisplayStatus(?string $status): ?string
    {
        return match ($status) {
            'Diterima', 'Approved', 'Verified' => 'Approved',
            'Ditolak', 'Revisi', 'Revisi / Ditolak' => 'Revisi / Ditolak',
            'Menunggu Verifikasi' => 'Menunggu Verifikasi',
            default => null,
        };
    }

    // POST /api/temuan (Tambah temuan baru)
    public function store(Request $request)
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat menambahkan temuan.');

        $validated = $request->validate([
            'judul_temuan' => 'required|string|max:255',
            'standar_iso_id' => 'required|integer|exists:standar_iso,id',
            'unit_kerja_id' => 'required|integer|exists:unit_kerja,id',
            'pic' => 'nullable|string|max:255',
            'clause' => 'nullable|string|max:255',
            'auditDate' => 'nullable|date',
            'due_date' => 'nullable|date',
            'deskripsi' => 'required|string',
            'lokasi_spesifik' => 'nullable|string|max:500',
            'dokumentasi' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx|max:20480',
        ]);

        $photo = $request->file('dokumentasi');
        unset($validated['dokumentasi']);
        $validated['dokumentasi_path'] = $photo?->store('findings/'.$validated['unit_kerja_id'], 'public');

        $validated['klausul_iso_id'] = filled($validated['clause'] ?? null)
            ? KlausulIso::where('standar_iso_id', $validated['standar_iso_id'])->where('nomor_klausul', $validated['clause'])->value('id')
            : null;
        $validated['pic_user_id'] = filled($validated['pic'] ?? null)
            ? User::where('nama', $validated['pic'])->value('id')
            : null;
        $validated['pic_label'] = $validated['pic'] ?? null;
        $validated['tanggal_temuan'] = $validated['auditDate'] ?? null;
        unset($validated['clause'], $validated['pic'], $validated['auditDate']);

        $validated['kode_temuan'] = 'SPI-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(2)));
        $validated['status'] = 'On Progress';

        $temuan = TemuanAudit::create($validated);
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'create', 'object' => 'finding', 'detail' => 'Membuat temuan '.$temuan->kode_temuan]);
        User::where('unit_kerja_id', $temuan->unit_kerja_id)->where('role', 'Auditee')->get()->each(fn ($user) => SigrasiNotification::create([
            'user_id' => $user->id, 'title' => 'Temuan audit baru',
            'subject_type' => 'finding', 'subject_id' => $temuan->id,
            'detail' => 'Temuan '.$temuan->kode_temuan.' ditugaskan ke unit Anda.',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Temuan berhasil ditambahkan',
            'data' => $temuan,
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        abort_unless(in_array(strtolower($request->user()->role), ['spi', 'admin'], true), 403, 'Hanya Tim SPI yang dapat mengubah temuan.');

        $finding = TemuanAudit::findOrFail($id);
        $validated = $request->validate([
            'judul_temuan' => 'sometimes|required|string|max:255',
            'standar_iso_id' => 'sometimes|required|integer|exists:standar_iso,id',
            'unit_kerja_id' => 'sometimes|required|integer|exists:unit_kerja,id',
            'due_date' => 'nullable|date',
            'auditDate' => 'sometimes|nullable|date',
            'clause' => 'sometimes|nullable|string|max:255',
            'pic' => 'sometimes|nullable|string|max:255',
            'deskripsi' => 'sometimes|required|string',
            'lokasi_spesifik' => 'sometimes|nullable|string|max:500',
            'status' => 'sometimes|required|in:Open,On Progress,Closed',
            'dokumentasi' => 'sometimes|nullable|file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx|max:20480',
        ]);
        if (array_key_exists('clause', $validated)) {
            $validated['klausul_iso_id'] = filled($validated['clause'])
                ? KlausulIso::where('standar_iso_id', $validated['standar_iso_id'] ?? $finding->standar_iso_id)->where('nomor_klausul', $validated['clause'])->value('id')
                : null;
            unset($validated['clause']);
        }
        if (array_key_exists('pic', $validated)) {
            $validated['pic_user_id'] = filled($validated['pic']) ? User::where('nama', $validated['pic'])->value('id') : null;
            $validated['pic_label'] = $validated['pic'] ?: null;
            unset($validated['pic']);
        }
        if (array_key_exists('auditDate', $validated)) {
            $validated['tanggal_temuan'] = $validated['auditDate'];
            unset($validated['auditDate']);
        }
        $oldDocumentationPath = null;
        if ($request->hasFile('dokumentasi')) {
            $oldDocumentationPath = $finding->dokumentasi_path;
            $unitId = $validated['unit_kerja_id'] ?? $finding->unit_kerja_id;
            $validated['dokumentasi_path'] = $request->file('dokumentasi')->store('findings/'.$unitId, 'public');
        }
        unset($validated['dokumentasi']);
        $finding->update($validated);
        if (($validated['status'] ?? null) === 'Closed') {
            $documentIds = VerifikasiDokumen::where('temuan_audit_id', $finding->id)->pluck('id');
            SigrasiNotification::where('title', 'Dokumen menunggu verifikasi')->whereNull('read_at')
                ->where(function ($query) use ($finding, $documentIds) {
                    $query->where(fn ($q) => $q->where('subject_type', 'finding')->where('subject_id', $finding->id))
                        ->orWhere(fn ($q) => $q->where('subject_type', 'document')->whereIn('subject_id', $documentIds));
                })->update(['read_at' => now()]);
        }
        if ($oldDocumentationPath && $oldDocumentationPath !== $finding->dokumentasi_path) {
            Storage::disk('public')->delete($oldDocumentationPath);
        }
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'update', 'object' => 'finding', 'detail' => 'Memperbarui temuan '.$finding->kode_temuan]);

        return response()->json(['success' => true, 'data' => $finding->fresh()]);
    }

    public function file(Request $request, int $id)
    {
        $finding = TemuanAudit::findOrFail($id);
        $user = $request->user();
        if (! in_array(strtolower($user->role), ['spi', 'admin'], true)) {
            abort_unless($user->unit_kerja_id && $finding->unit_kerja_id === $user->unit_kerja_id, 403, 'Lampiran bukan milik unit kerja Anda.');
        }
        abort_unless($finding->dokumentasi_path && Storage::disk('public')->exists($finding->dokumentasi_path), 404, 'Lampiran dokumentasi temuan tidak ditemukan.');
        $path = Storage::disk('public')->path($finding->dokumentasi_path);
        $name = basename($finding->dokumentasi_path);

        return $request->boolean('download')
            ? response()->download($path, $name)
            : response()->file($path, ['Content-Disposition' => 'inline; filename="'.$name.'"']);
    }
}
