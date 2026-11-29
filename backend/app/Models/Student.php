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

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(StudentPayment::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(StudentAppointment::class);
    }

    /** Frais de scolarité du niveau, ou null si non configurés (la situation reste alors saisie à la main). */
    public function feeForLevel(): ?float
    {
        $fee = AppSetting::get('tuition.fee.' . $this->level);
        return ($fee !== null && (float) $fee > 0) ? (float) $fee : null;
    }

    public function totalPaid(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    /** Situation financière : calculée à partir des paiements quand les frais sont configurés. */
    public function effectiveFinancialStatus(): string
    {
        $fee = $this->feeForLevel();
        if ($fee === null) {
            return $this->financial_status;
        }

        $paid = $this->totalPaid();
        if ($paid >= $fee) {
            return 'a_jour';
        }
        return $paid > 0 ? 'partiel' : 'impaye';
    }

    /** Met la colonne financière en accord avec les paiements (pour les tableaux de bord). */
    public function syncFinancialStatus(): void
    {
        if ($this->feeForLevel() !== null) {
            $this->update(['financial_status' => $this->effectiveFinancialStatus(), 'financial_updated_at' => now()]);
        }
    }

    /** Dernière pièce de chaque type : ce qui manque, ce qui attend une décision. */
    public function dossierStatus(): array
    {
        $latest = $this->documents()->orderByDesc('id')->get()->unique('type')->keyBy('type');

        $missing = [];
        $pending = [];
        foreach (StudentDocument::REQUIRED as $type) {
            $doc = $latest->get($type);
            if (!$doc || $doc->status === 'rejected') {
                $missing[] = $type;
            } elseif ($doc->status === 'submitted') {
                $pending[] = $type;
            }
        }

        return [
            'complete' => empty($missing) && empty($pending),
            'missing' => $missing,
            'pending' => $pending,
        ];
    }

    /**
     * Statut administratif : en règle si le dossier est actif, la scolarité à jour
     * et la réinscription validée pour l'année active.
     */
    public function administrativeStatus(): array
    {
        $reasons = [];

        if ($this->status !== 'active') {
            $reasons[] = 'Dossier ' . $this->status;
        }
        $financial = $this->effectiveFinancialStatus();
        if ($financial !== 'a_jour') {
            $reasons[] = 'Scolarité : ' . (self::FINANCIAL_STATUSES[$financial] ?? $financial);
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
