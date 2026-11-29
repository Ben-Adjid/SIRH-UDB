<?php

namespace Tests\Concerns;

use App\Models\Student;
use App\Models\StudentDocument;

/**
 * Dossier d'inscription complet et validé pour un étudiant de test.
 */
trait CompletesDossier
{
    protected function completeDossier(Student $student): void
    {
        foreach (StudentDocument::REQUIRED as $type) {
            StudentDocument::create([
                'student_id' => $student->id,
                'type' => $type,
                'file_path' => 'dossiers/test/' . $type . '.pdf',
                'original_name' => $type . '.pdf',
                'mime' => 'application/pdf',
                'size' => 10,
                'status' => 'validated',
                'reviewed_at' => now(),
            ]);
        }
    }
}
