<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerifikasiDokumen extends Model
{
    protected $table = 'verifikasi_dokumen';

    protected $guarded = ['id'];

    public function temuanAudit()
    {
        return $this->belongsTo(TemuanAudit::class, 'temuan_audit_id');
    }

    public function pengunggah()
    {
        return $this->belongsTo(User::class, 'pengunggah_id');
    }
}
