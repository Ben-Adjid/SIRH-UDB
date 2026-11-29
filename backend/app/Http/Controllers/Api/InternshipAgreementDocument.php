<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\InternshipAgreement;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Données de la convention de stage pour l'impression (établissement, entreprise,
 * étudiant, stage). Accessible à la scolarité et à l'étudiant concerné uniquement.
 */
class InternshipAgreementDocument extends Controller
{
    public function show(Request $request, InternshipAgreement $agreement): JsonResponse
    {
        $user = $request->user();
        $application = $agreement->application()->with(['student.user', 'student.ufr', 'offer.company'])->firstOrFail();
        $isOwner = $application->student?->user_id === $user->id;
        $isManager = $user->hasAnyRole(['admin', 'hr_manager', 'academic_manager']);

        if (!$isOwner && !$isManager) {
            return response()->json(['message' => 'Document non accessible.'], 403);
        }

        $establishment = AppSetting::establishment();
        $offer = $application->offer;
        $student = $application->student;

        return response()->json([
            'reference' => $agreement->reference,
            'status' => $agreement->status,
            'signed_at' => $agreement->signed_at?->toDateString(),
            'establishment' => ['name' => $establishment['name'], 'address' => $establishment['address'], 'contact' => $establishment['support_email']],
            'company' => ['name' => $offer?->company?->name, 'address' => $offer?->company?->address, 'contact' => $offer?->company?->contact_name],
            'student' => ['name' => $student?->user?->name, 'matricule' => $student?->matricule, 'level' => $student?->level, 'ufr' => $student?->ufr?->name],
            'internship' => [
                'title' => $offer?->title,
                'location' => $offer?->location,
                'duration_weeks' => $offer?->duration_weeks,
                'deadline' => $offer?->deadline?->toDateString(),
            ],
        ]);
    }

    /** Conventions de l'étudiant connecté (pour les consulter et les imprimer). */
    public function studentAgreements(): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $agreements = InternshipAgreement::with('application.offer.company')
            ->whereHas('application', fn($q) => $q->where('student_id', $student->id))
            ->get()
            ->map(fn($a) => [
                'id' => $a->id,
                'reference' => $a->reference,
                'status' => $a->status,
                'offer' => $a->application?->offer?->title,
                'company' => $a->application?->offer?->company?->name,
            ])->values();

        return response()->json(['data' => $agreements]);
    }
}
