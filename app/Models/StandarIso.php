<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StandarIso extends Model
{
    protected $table = 'standar_iso';

    protected $guarded = ['id'];

    public function klausulIso()
    {
        return $this->hasMany(KlausulIso::class, 'standar_iso_id')->orderBy('nomor_klausul');
    }
}
