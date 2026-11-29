<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EmailNotifier;
use App\Models\AuditLog;
use App\Models\InternshipAgreement;
use App\Models\InternshipApplication;
use App\Models\InternshipOffer;
use App\Models\PartnerCompany;
use App\Models\Student;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Partenaires (entreprises), offres de stage, candidatures étudiantes et conventions.
 */
class InternshipController extends Controller
{
    private const LEVELS = ['L1', 'L2', 'L3', 'M1', 'M2'];

    // ───────── Entreprises partenaires (admin, RH, chef d'UFR) ─────────

    public function companies(): JsonResponse
    {
        return response()->json(['data' => PartnerCompany::withCount('offers')->orderBy('name')->get()]);
    }

    public function storeCompany(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sector' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:30',
        ]);

        $company = PartnerCompany::create($validated + ['status' => 'active']);

        return response()->json(['message' => 'Entreprise ajoutée', 'id' => $company->id], 201);
    }

    public function updateCompany(Request $request, PartnerCompany $company): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'sector' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:30',
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        $company->update($validated);

        return response()->json(['message' => 'Entreprise mise à jour']);
    }

    // ───────── Offres de stage (admin, RH, chef d'UFR) ─────────

    public function offers(): JsonResponse
    {
        $offers = InternshipOffer::with('company')->withCount('applications')->latest()->get();

        return response()->json(['data' => $offers->map(fn($o) => [
            'id' => $o->id,
            'title' => $o->title,
            'company' => $o->company?->name,
            'location' => $o->location,
            'level' => $o->level,
            'duration_weeks' => $o->duration_weeks,
            'status' => $o->status,
            'deadline' => $o->deadline?->toDateString(),
            'applications' => $o->applications_count,
        ])->values()]);
    }

    public function storeOffer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_id' => 'required|integer|exists:partner_companies,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'location' => 'nullable|string|max:255',
            'duration_weeks' => 'required|integer|min:1|max:52',
            'level' => ['nullable', Rule::in(self::LEVELS)],
            'ufr_id' => 'nullable|integer|exists:ufrs,id',
            'deadline' => 'nullable|date|after_or_equal:today',
        ]);

        $offer = InternshipOffer::create($validated + ['status' => 'draft']);

        return response()->json(['message' => 'Offre de stage créée (brouillon)', 'id' => $offer->id], 201);
    }

    public function updateOffer(Request $request, InternshipOffer $offer): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:5000',
            'location' => 'nullable|string|max:255',
            'duration_weeks' => 'sometimes|integer|min:1|max:52',
            'level' => ['nullable', Rule::in(self::LEVELS)],
            'deadline' => 'nullable|date',
            'status' => ['sometimes', Rule::in(['draft', 'open', 'closed'])],
        ]);

        $offer->update($validated);

        return response()->json(['message' => 'Offre mise à jour', 'status' => $offer->status]);
    }

    /** Candidatures à une offre. */
    public function offerApplications(InternshipOffer $offer): JsonResponse
    {
        $applications = InternshipApplication::with(['student.user', 'agreement'])
            ->where('internship_offer_id', $offer->id)
            ->latest()
            ->get();

        return response()->json(['data' => $applications->map(fn($a) => [
            'id' => $a->id,
            'student_name' => $a->student?->user?->name,
            'matricule' => $a->student?->matricule,
            'level' => $a->student?->level,
            'motivation' => $a->motivation,
            'status' => $a->status,
            'agreement' => $a->agreement ? [
                'id' => $a->agreement->id,
                'reference' => $a->agreement->reference,
                'status' => $a->agreement->status,
            ] : null,
        ])->values()]);
    }

    /** Décision de l'entreprise ou de l'établissement sur une candidature. */
    public function decide(Request $request, InternshipApplication $application): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected'])],
        ]);

        if ($application->status !== 'submitted') {
            return response()->json(['message' => 'Cette candidature a déjà été traitée.'], 422);
        }

        $application->update(['status' => $validated['decision'], 'decided_at' => now()]);

        NotificationService::send(
            $application->student->user_id,
            $validated['decision'] === 'accepted' ? 'Stage accepté' : 'Candidature de stage refusée',
            $validated['decision'] === 'accepted'
                ? 'Votre candidature de stage a été acceptée. La scolarité va établir la convention.'
                : 'Votre candidature de stage n\'a pas été retenue.',
            $validated['decision'] === 'accepted' ? 'success' : 'info'
        );

        EmailNotifier::toUser($application->student->user, $validated['decision'] === 'accepted' ? 'Stage accepté' : 'Candidature de stage refusée', $validated['decision'] === 'accepted' ? 'Votre candidature de stage a été acceptée.' : 'Votre candidature de stage n\'a pas été retenue.');

        return response()->json(['message' => 'Décision enregistrée']);
    }

    /** Demande de convention pour une candidature acceptée (scolarité). */
    public function requestAgreement(Request $request, InternshipApplication $application): JsonResponse
    {
        if ($application->status !== 'accepted') {
            return response()->json(['message' => 'La convention ne peut être demandée que pour un stage accepté.'], 422);
        }
        if ($application->agreement()->exists()) {
            return response()->json(['message' => 'Une convention existe déjà pour ce stage.'], 422);
        }

        $agreement = InternshipAgreement::create([
            'internship_application_id' => $application->id,
            'reference' => 'CS-' . now()->format('Y') . '-' . strtoupper(Str::random(6)),
            'status' => 'requested',
            'requested_by' => $request->user()->id,
        ]);

        return response()->json(['message' => 'Convention demandée', 'reference' => $agreement->reference], 201);
    }

    /** Signature de la convention par l'établissement (admin ou chef d'UFR). */
    public function signAgreement(Request $request, InternshipAgreement $agreement): JsonResponse
    {
        if ($agreement->status !== 'requested') {
            return response()->json(['message' => 'Cette convention n\'est pas en attente de signature.'], 422);
        }

        $agreement->update(['status' => 'signed', 'signed_by' => $request->user()->id, 'signed_at' => now()]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'sign',
            'model' => 'internship_agreement',
            'model_id' => $agreement->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        $student = $agreement->application?->student;
        if ($student?->user) {
            EmailNotifier::toUser($student->user, 'Convention de stage signée', 'Votre convention de stage (' . $agreement->reference . ') a été signée par l\'établissement.');
        }

        return response()->json(['message' => 'Convention signée', 'status' => 'signed']);
    }

    // ───────── Espace étudiant ─────────

    /** Offres ouvertes au niveau de l'étudiant, avec son statut de candidature. */
    public function studentOffers(): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $applications = InternshipApplication::where('student_id', $student->id)->get()->keyBy('internship_offer_id');
        $offers = InternshipOffer::with('company')
            ->where('status', 'open')
            ->where(fn($q) => $q->whereNull('level')->orWhere('level', $student->level))
            ->get()
            ->filter(fn($o) => $o->isAcceptingApplications() || $applications->has($o->id))
            ->map(fn($o) => [
                'id' => $o->id,
                'title' => $o->title,
                'company' => $o->company?->name,
                'location' => $o->location,
                'duration_weeks' => $o->duration_weeks,
                'deadline' => $o->deadline?->toDateString(),
                'my_status' => $applications->get($o->id)?->status,
            ])->values();

        return response()->json([
            'in_good_standing' => $student->administrativeStatus()['in_good_standing'],
            'data' => $offers,
        ]);
    }

    /** Candidature de l'étudiant. Réservée aux dossiers en règle. */
    public function studentApply(Request $request, InternshipOffer $offer): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }
        if (!$student->administrativeStatus()['in_good_standing']) {
            return response()->json(['message' => 'Votre dossier doit être en règle pour candidater à un stage.'], 403);
        }
        if (!$offer->isAcceptingApplications()) {
            return response()->json(['message' => "Cette offre n'accepte plus de candidatures."], 422);
        }
        if ($offer->level && $offer->level !== $student->level) {
            return response()->json(['message' => "Cette offre n'est pas ouverte à votre niveau."], 422);
        }

        $validated = $request->validate([
            'motivation' => 'nullable|string|max:3000',
        ]);

        $application = InternshipApplication::firstOrCreate(
            ['internship_offer_id' => $offer->id, 'student_id' => $student->id],
            ['motivation' => $validated['motivation'] ?? null, 'status' => 'submitted']
        );
        if (!$application->wasRecentlyCreated) {
            return response()->json(['message' => 'Vous avez déjà candidaté à cette offre.'], 422);
        }

        return response()->json(['message' => 'Candidature envoyée'], 201);
    }
}
