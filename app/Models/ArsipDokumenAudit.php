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

    public function relatedUnits()
    {
        return $this->belongsToMany(UnitKerja::class, 'arsip_dokumen_unit_kerja', 'arsip_dokumen_audit_id', 'unit_kerja_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }
}
