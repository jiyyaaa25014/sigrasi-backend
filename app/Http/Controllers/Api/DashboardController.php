<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SertifikatIso;
use App\Models\StandarIso;
use App\Models\TemuanAudit;
use App\Models\UnitKerja;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $year = $request->get('year', date('Y'));
        $isSpi = in_array(strtolower($request->user()->role), ['spi', 'admin'], true);
        $findings = fn () => TemuanAudit::query()
            ->when(! $isSpi, fn ($query) => $query->where('unit_kerja_id', $request->user()->unit_kerja_id));

        // 1. Counter Status Temuan
        $open = $findings()->where('status', 'Open')->whereYear('created_at', $year)->count();
        $onProgress = $findings()->where('status', 'On Progress')->whereYear('created_at', $year)->count();
        $closed = $findings()->where('status', 'Closed')->whereYear('created_at', $year)->count();
        $overdue = $findings()->whereYear('created_at', $year)->where('status', '!=', 'Closed')
            ->where('due_date', '<', now()->toDateString())
            ->count();

        // 2. Temuan Per Standar ISO
        $standards = StandarIso::where('is_active', true)->select('id', 'kode_standar as code', 'nama_standar as name')
            ->get()
            ->map(function ($std) use ($year, $findings) {
                $std->total = $findings()->where('standar_iso_id', $std->id)
                    ->whereYear('created_at', $year)
                    ->count();

                return $std;
            });

        // 3. Unit Kerja / Area (Denah)
        $departmentsWithFindings = UnitKerja::all()->map(function ($unit) use ($year, $findings) {
            return [
                'id' => $unit->id,
                'name' => $unit->nama_unit,
                'total' => $findings()->where('unit_kerja_id', $unit->id)
                    ->whereYear('created_at', $year)
                    ->count(),
            ];
        })->filter(fn ($d) => $d['total'] > 0)->values();

        // 4. Temuan Terbaru
        $recentFindings = $findings()->whereYear('created_at', $year)
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'number' => $item->kode_temuan,
                    'status' => $item->status,
                    'createdAt' => $item->created_at->toISOString(),
                ];
            });

        // 5. Sertifikat ISO
        $certificateQuery = SertifikatIso::with(['standarIso', 'unitKerja']);
        if (! $isSpi) {
            $certificateQuery->where(function ($query) use ($request) {
                $query->where('unit_kerja_id', $request->user()->unit_kerja_id)
                    ->orWhereNull('unit_kerja_id');
            });
        }
        $certificates = $certificateQuery->orderBy('tanggal_kedaluwarsa', 'asc')
            ->take(5)
            ->get()
            ->map(function ($cert) {
                return [
                    'id' => $cert->id,
                    'standard' => $cert->standarIso?->kode_standar,
                    'department' => $cert->unitKerja?->nama_unit,
                    'title' => $cert->nama_sertifikat,
                    'expiryDate' => $cert->tanggal_kedaluwarsa,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => [
                    'open' => $open,
                    'on_progress' => $onProgress,
                    'closed' => $closed,
                    'overdue' => $overdue,
                ],
                'standards' => $standards,
                'departmentsWithFindings' => $departmentsWithFindings,
                'recentFindings' => $recentFindings,
                'certificates' => $certificates,
            ],
        ]);
    }
}
