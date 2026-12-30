<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class SmpkSatuSehatCase extends Model
{
    protected $fillable = [
        'no_rawat',
        'no_rkm_medis',
        'patient_id',
        'encounter_id',
        'deceased_at',
        'death_location',
        'status',
        'attempts',
        'last_attempt_at',
        'sent_at',
        'last_error',
        'source_snapshot',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'attempted_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'deceased_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function smpkObservation()
    {
        return $this->hasMany(
            'App\SmpkSatuSehatObservation',
            'smpk_case_id',
            'id'
        );
    }

    public function smpkComposition()
    {
        return $this->hasOne(
            SmpkSatuSehatComposition::class,
            'smpk_case_id',
            'id'
        );
    }
}
