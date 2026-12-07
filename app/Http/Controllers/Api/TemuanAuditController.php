<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\KlausulIso;
use App\Models\SigrasiNotification;
use App\Models\TemuanAudit;
use App\Models\User;
use Illuminate\Http\Request;

class TemuanAuditController extends Controller
{
    // GET /api/temuan (Dengan pencarian & filter)
    public function index(Request $request)
    {
        $query = TemuanAudit::with(['unitKerja', 'standarIso', 'klausulIso', 'picUser']);

        if (! in_array(strtolower($request->user()->role), ['spi', 'admin'], true)) {
            $query->where('unit_kerja_id', $request->user()->unit_kerja_id);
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

        $temuan = $query->orderBy('created_at', 'desc')->get()->map(fn ($item) => [
            'id' => $item->id,
            'number' => $item->kode_temuan,
            'title' => $item->judul_temuan,
            'clause' => $item->klausulIso?->nomor_klausul,
            'auditDate' => $item->tanggal_temuan,
            'description' => $item->deskripsi,
            'pic' => $item->picUser?->nama ?: $item->pic_label,
            'dueDate' => $item->due_date,
            'status' => $item->status,
            'standardId' => $item->standar_iso_id,
            'standard' => $item->standarIso?->kode_standar,
            'standardName' => $item->standarIso?->nama_standar,
            'departmentId' => $item->unit_kerja_id,
            'department' => $item->unitKerja?->nama_unit,
            'createdAt' => $item->created_at?->toISOString(),
            'verificationDate' => $item->tanggal_verifikasi,
        ]);

        return response()->json([
            'success' => true,
            'data' => $temuan,
        ]);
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
        ]);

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
        $validated['status'] = 'Open';

        $temuan = TemuanAudit::create($validated);
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'create', 'object' => 'finding', 'detail' => 'Membuat temuan '.$temuan->kode_temuan]);
        User::where('unit_kerja_id', $temuan->unit_kerja_id)->where('role', 'Auditee')->get()->each(fn ($user) => SigrasiNotification::create([
            'user_id' => $user->id, 'title' => 'Temuan audit baru',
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
            'status' => 'sometimes|required|in:Open,On Progress,Closed',
            'verificationDate' => 'sometimes|nullable|date',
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
        if (array_key_exists('verificationDate', $validated)) {
            $validated['tanggal_verifikasi'] = $validated['verificationDate'];
            unset($validated['verificationDate']);
        }
        $finding->update($validated);
        ActivityLog::create(['user_id' => $request->user()->id, 'action' => 'update', 'object' => 'finding', 'detail' => 'Memperbarui temuan '.$finding->kode_temuan]);

        return response()->json(['success' => true, 'data' => $finding->fresh()]);
    }
}
