<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $table = 'activity_logs';

    protected $guarded = ['id'];

    public function actor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
