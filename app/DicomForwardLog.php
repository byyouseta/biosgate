<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class DicomForwardLog extends Model
{
    protected $guarded = [];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo('App\User', 'user_id');
    }
}
