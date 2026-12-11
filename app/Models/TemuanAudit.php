<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemuanAudit extends Model
{
    protected $table = 'temuan_audit';

    protected $guarded = ['id'];

    // Relasi ke Unit Kerja
    public function unitKerja()
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    // Relasi ke Standar ISO
    public function standarIso()
    {
        return $this->belongsTo(StandarIso::class, 'standar_iso_id');
    }

    public function klausulIso()
    {
        return $this->belongsTo(KlausulIso::class, 'klausul_iso_id');
    }

    // Relasi ke User / PIC
    public function picUser()
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function latestVerifikasiDokumen()
    {
        return $this->hasOne(VerifikasiDokumen::class, 'temuan_audit_id')->latestOfMany('tanggal_unggah');
    }
}
