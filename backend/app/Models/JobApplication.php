<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplication extends Model
{
    public const STATUSES = ['received', 'shortlisted', 'interview', 'rejected', 'hired'];

    protected $fillable = [
        'reference', 'job_offer_id', 'full_name', 'email', 'phone', 'cv_link', 'cv_path', 'motivation',
        'status', 'consent_at', 'hired_user_id', 'decided_at',
    ];

    protected $casts = ['consent_at' => 'datetime', 'decided_at' => 'datetime'];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(ApplicationScore::class);
    }
}
