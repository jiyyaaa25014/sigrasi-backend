<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SertifikatIso extends Model
{
    protected $table = 'sertifikat_iso';

    protected $guarded = ['id'];

    public function standarIso()
    {
        return $this->belongsTo(StandarIso::class, 'standar_iso_id');
    }

    public function unitKerja()
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }
}
