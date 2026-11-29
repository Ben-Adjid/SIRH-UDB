<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InternshipAgreement extends Model
{
    protected $fillable = ['internship_application_id', 'reference', 'status', 'requested_by', 'signed_by', 'signed_at'];

    protected $casts = ['signed_at' => 'datetime'];

    public function application(): BelongsTo
    {
        return $this->belongsTo(InternshipApplication::class, 'internship_application_id');
    }
}
