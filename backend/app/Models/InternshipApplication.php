<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InternshipApplication extends Model
{
    protected $fillable = ['internship_offer_id', 'student_id', 'motivation', 'status', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime'];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(InternshipOffer::class, 'internship_offer_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function agreement(): HasOne
    {
        return $this->hasOne(InternshipAgreement::class);
    }
}
