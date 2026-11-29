<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamIncident extends Model
{
    public const SEVERITIES = ['info', 'warning', 'critical'];

    protected $fillable = ['schedule_id', 'reported_by', 'severity', 'description', 'occurred_at'];

    protected $casts = ['occurred_at' => 'datetime'];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
