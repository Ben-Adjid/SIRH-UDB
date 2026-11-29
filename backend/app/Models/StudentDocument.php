<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDocument extends Model
{
    /** Pièces exigées pour une inscription ou une réinscription. */
    public const REQUIRED = ['piece_identite', 'acte_naissance', 'diplome', 'photo'];

    public const TYPES = [
        'piece_identite' => 'Pièce d\'identité',
        'acte_naissance' => 'Acte de naissance',
        'diplome' => 'Diplôme ou attestation du niveau précédent',
        'photo' => 'Photo d\'identité',
        'releve_bac' => 'Relevé du baccalauréat',
        'certificat_medical' => 'Certificat médical',
        'autre' => 'Autre pièce',
    ];

    protected $fillable = [
        'student_id', 'type', 'file_path', 'original_name', 'mime', 'size',
        'status', 'review_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
