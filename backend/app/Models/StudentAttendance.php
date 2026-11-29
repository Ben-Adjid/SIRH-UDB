<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendance extends Model
{
    public const STATUSES = ['present', 'late', 'absent', 'excused'];

    protected $fillable = [
        'schedule_id', 'student_id', 'attendance_date', 'status',
        'justification_status', 'justification_note', 'review_note', 'recorded_by', 'justified_at',
    ];

    protected $casts = [
        'attendance_date' => 'date',
        'justified_at' => 'datetime',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
