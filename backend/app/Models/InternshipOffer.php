<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InternshipOffer extends Model
{
    protected $fillable = [
        'company_id', 'title', 'description', 'location', 'duration_weeks', 'level', 'ufr_id', 'status', 'deadline',
    ];

    protected $casts = ['deadline' => 'date'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(PartnerCompany::class, 'company_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(InternshipApplication::class);
    }

    public function isAcceptingApplications(): bool
    {
        return $this->status === 'open' && (!$this->deadline || $this->deadline->endOfDay()->isFuture());
    }
}
