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
            'data' => StandarIso::where('is_active', true)->get(),
        ]);
    }
}
