<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StandarIso;
use App\Models\UnitKerja;

class MasterDataController extends Controller
{
    public function unitKerja()
    {
        return response()->json([
            'success' => true,
            'data' => UnitKerja::all(),
        ]);
    }

    public function standarIso()
    {
        return response()->json([
            'success' => true,
            'data' => StandarIso::with(['klausulIso:id,standar_iso_id,nomor_klausul,nama_klausul'])->where('is_active', true)->get()->map(fn ($standard) => [
                'id' => $standard->id,
                'kode_standar' => $standard->kode_standar,
                'nama_standar' => $standard->nama_standar,
                'klausul' => $standard->klausulIso->map(fn ($clause) => [
                    'id' => $clause->id,
                    'nomor_klausul' => $clause->nomor_klausul,
                    'nama_klausul' => $clause->nama_klausul,
                ]),
            ]),
        ]);
    }
}
