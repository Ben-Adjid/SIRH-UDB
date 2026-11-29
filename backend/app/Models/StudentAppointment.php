<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAppointment extends Model
{
    public const PURPOSES = ['reenrollment' => 'Inscription / réinscription', 'payment' => 'Régularisation de paiement', 'other' => 'Autre'];

    protected $fillable = ['student_id', 'purpose', 'requested_date', 'slot_at', 'status', 'note', 'handled_by'];

    protected $casts = ['requested_date' => 'date', 'slot_at' => 'datetime'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
