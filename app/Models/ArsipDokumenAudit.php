<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArsipDokumenAudit extends Model
{
    protected $table = 'arsip_dokumen_audit';

    protected $guarded = ['id'];

    public function standarIso()
    {
        return $this->belongsTo(StandarIso::class, 'standar_iso_id');
    }

    public function klausulIso()
    {
        return $this->belongsTo(KlausulIso::class, 'klausul_iso_id');
    }

    public function unitKerja()
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    public function picUser()
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }
}
