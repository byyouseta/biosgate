<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SmpkSatuSehatComposition extends Model
{
    protected $guarded = [];

    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
        'composition_date' => 'datetime',
        'last_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function smpkCase()
    {
        return $this->belongsTo(
            SmpkSatuSehatCase::class,
            'smpk_case_id',
            'id'
        );
    }
}
