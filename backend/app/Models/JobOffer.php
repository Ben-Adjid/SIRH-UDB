<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOffer extends Model
{
    public const CONTRACTS = ['contrat_enseignant', 'contrat_administratif', 'vacation'];

    protected $fillable = ['title', 'description', 'contract_type', 'ufr_id', 'location', 'status', 'deadline', 'created_by'];

    protected $casts = ['deadline' => 'date'];

    public function ufr(): BelongsTo
    {
        return $this->belongsTo(Ufr::class);
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(JobCriterion::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /** Ouverte : statut « open » et date limite non dépassée. */
    public function isAcceptingApplications(): bool
    {
        return $this->status === 'open' && (!$this->deadline || $this->deadline->endOfDay()->isFuture());
    }
}
