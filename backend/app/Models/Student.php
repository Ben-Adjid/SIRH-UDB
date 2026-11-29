<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use SoftDeletes;

    public const FINANCIAL_STATUSES = [
        'non_renseigne' => 'Non renseigné',
        'a_jour' => 'À jour',
        'partiel' => 'Paiement partiel',
        'impaye' => 'Impayé',
    ];

    protected $fillable = [
        'user_id', 'matricule', 'level', 'ufr_id', 'status',
        'financial_status', 'financial_note', 'financial_updated_at',
    ];

    protected $casts = [
        'financial_updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ufr(): BelongsTo
    {
        return $this->belongsTo(Ufr::class);
    }

    public function reenrollments(): HasMany
    {
        return $this->hasMany(ReenrollmentRequest::class);
    }

    /**
     * Statut administratif : l'étudiant est « en règle » si son dossier est actif,
     * sa scolarité est à jour et sa réinscription est validée pour l'année active.
     */
    public function administrativeStatus(): array
    {
        $reasons = [];

        if ($this->status !== 'active') {
            $reasons[] = 'Dossier ' . $this->status;
        }
        if ($this->financial_status !== 'a_jour') {
            $reasons[] = 'Scolarité : ' . (self::FINANCIAL_STATUSES[$this->financial_status] ?? $this->financial_status);
        }

        $year = AcademicYear::where('is_active', true)->first();
        $reenrolled = $year && $this->reenrollments()
            ->where('academic_year_id', $year->id)
            ->where('status', 'approved')
            ->exists();
        if (!$reenrolled) {
            $reasons[] = 'Réinscription non validée pour l\'année en cours';
        }

        return [
            'in_good_standing' => empty($reasons),
            'reasons' => $reasons,
            'academic_year' => $year?->name,
        ];
    }
}
