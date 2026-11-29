<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EmailNotifier;
use App\Models\ApplicationScore;
use App\Models\AuditLog;
use App\Models\JobApplication;
use App\Models\JobCriterion;
use App\Models\JobOffer;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\UserCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Recrutement : offres publiques, candidatures en ligne, grille d'évaluation,
 * pipeline de décision et embauche (création du compte RH).
 */
class RecruitmentController extends Controller
{
    public function __construct(private UserCreationService $userCreation)
    {
    }

    // ───────── Public ─────────

    /** Offres ouvertes, visibles sans connexion. */
    public function publicOffers(): JsonResponse
    {
        $offers = JobOffer::with('ufr')
            ->where('status', 'open')
            ->where(fn($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', now()->toDateString()))
            ->orderBy('deadline')
            ->get();

        return response()->json(['data' => $offers->map(fn($o) => [
            'id' => $o->id,
            'title' => $o->title,
            'description' => $o->description,
            'contract_type' => $o->contract_type,
            'ufr' => $o->ufr?->name,
            'location' => $o->location,
            'deadline' => $o->deadline?->toDateString(),
        ])->values()]);
    }

    /** Candidature en ligne. Le consentement au traitement des données est obligatoire. */
    public function apply(Request $request, JobOffer $offer): JsonResponse
    {
        if (!$offer->isAcceptingApplications()) {
            return response()->json(['message' => "Cette offre n'accepte plus de candidatures."], 422);
        }

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'cv_link' => 'nullable|url|max:500',
            'cv' => 'nullable|file|mimes:pdf,doc,docx|max:5120',
            'motivation' => 'nullable|string|max:3000',
            'consent' => 'accepted',
        ]);

        $alreadyApplied = JobApplication::where('job_offer_id', $offer->id)
            ->where('email', $validated['email'])
            ->whereNot('status', 'rejected')
            ->exists();
        if ($alreadyApplied) {
            return response()->json(['message' => 'Une candidature est déjà enregistrée avec cette adresse pour cette offre.'], 422);
        }

        $application = JobApplication::create([
            'reference' => $this->newReference(),
            'job_offer_id' => $offer->id,
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'cv_link' => $validated['cv_link'] ?? null,
            'cv_path' => $request->file('cv') ? \Illuminate\Support\Facades\Storage::disk('local')->putFile('cv', $request->file('cv')) : null,
            'motivation' => $validated['motivation'] ?? null,
            'status' => 'received',
            'consent_at' => now(),
        ]);

        return response()->json([
            'message' => 'Candidature enregistrée. Conservez votre référence.',
            'reference' => $application->reference,
        ], 201);
    }

    private function newReference(): string
    {
        do {
            $reference = 'REC-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
        } while (JobApplication::where('reference', $reference)->exists());

        return $reference;
    }

    // ───────── Gestion (admin, RH) ─────────

    public function offers(): JsonResponse
    {
        $offers = JobOffer::with('ufr')->withCount('applications')->latest()->get();

        return response()->json(['data' => $offers->map(fn($o) => [
            'id' => $o->id,
            'title' => $o->title,
            'contract_type' => $o->contract_type,
            'ufr_id' => $o->ufr_id,
            'ufr' => $o->ufr?->name,
            'location' => $o->location,
            'status' => $o->status,
            'deadline' => $o->deadline?->toDateString(),
            'applications' => $o->applications_count,
        ])->values()]);
    }

    public function storeOffer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'contract_type' => ['required', Rule::in(JobOffer::CONTRACTS)],
            'ufr_id' => 'nullable|integer|exists:ufrs,id',
            'location' => 'nullable|string|max:255',
            'deadline' => 'nullable|date|after_or_equal:today',
        ]);

        $offer = JobOffer::create($validated + ['status' => 'draft', 'created_by' => $request->user()->id]);

        return response()->json(['message' => 'Offre créée (brouillon)', 'id' => $offer->id], 201);
    }

    public function updateOffer(Request $request, JobOffer $offer): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:5000',
            'contract_type' => ['sometimes', Rule::in(JobOffer::CONTRACTS)],
            'ufr_id' => 'nullable|integer|exists:ufrs,id',
            'location' => 'nullable|string|max:255',
            'deadline' => 'nullable|date',
            'status' => ['sometimes', Rule::in(['draft', 'open', 'closed'])],
        ]);

        if (($validated['status'] ?? null) === 'open' && $offer->criteria()->count() === 0 && !$request->has('criteria')) {
            return response()->json(['message' => 'Définissez au moins un critère d\'évaluation avant de publier l\'offre.'], 422);
        }

        $offer->update($validated);

        return response()->json(['message' => 'Offre mise à jour', 'status' => $offer->status]);
    }

    /** Grille d'évaluation : remplace la liste des critères (libellé et poids 1 à 5). */
    public function setCriteria(Request $request, JobOffer $offer): JsonResponse
    {
        $validated = $request->validate([
            'criteria' => 'required|array|min:1|max:20',
            'criteria.*.label' => 'required|string|max:255',
            'criteria.*.weight' => 'required|integer|min:1|max:5',
        ]);

        DB::transaction(function () use ($offer, $validated) {
            $offer->criteria()->delete();
            foreach ($validated['criteria'] as $c) {
                JobCriterion::create(['job_offer_id' => $offer->id, 'label' => $c['label'], 'weight' => $c['weight']]);
            }
        });

        return response()->json(['message' => 'Grille d\'évaluation enregistrée']);
    }

    /** Téléchargement du CV (RH et administration uniquement, stockage privé). */
    public function downloadCv(JobApplication $application)
    {
        if (!$application->cv_path || !\Illuminate\Support\Facades\Storage::disk('local')->exists($application->cv_path)) {
            return response()->json(['message' => 'Aucun CV téléversé pour cette candidature.'], 404);
        }

        $extension = pathinfo($application->cv_path, PATHINFO_EXTENSION);
        $name = 'CV-' . $application->reference . '.' . $extension;

        return \Illuminate\Support\Facades\Storage::disk('local')->download($application->cv_path, $name);
    }
    /** Candidatures d'une offre, avec la note pondérée sur 100. */
    public function applications(JobOffer $offer): JsonResponse
    {
        $criteria = $offer->criteria()->get();
        $applications = JobApplication::where('job_offer_id', $offer->id)
            ->with('scores')
            ->latest()
            ->get();

        return response()->json([
            'offer' => ['id' => $offer->id, 'title' => $offer->title],
            'criteria' => $criteria->map(fn($c) => ['id' => $c->id, 'label' => $c->label, 'weight' => $c->weight])->values(),
            'data' => $applications->map(fn($a) => [
                'id' => $a->id,
                'reference' => $a->reference,
                'full_name' => $a->full_name,
                'email' => $a->email,
                'phone' => $a->phone,
                'cv_link' => $a->cv_link,
                'has_cv' => (bool) $a->cv_path,
                'motivation' => $a->motivation,
                'status' => $a->status,
                'score' => $this->weightedScore($a, $criteria),
                'my_scores' => $a->scores->where('evaluator_id', auth()->id())->mapWithKeys(fn($s) => [
                    $s->job_criterion_id => ['score' => $s->score, 'comment' => $s->comment],
                ]),
            ])->values(),
        ]);
    }

    /** Moyenne par critère (tous évaluateurs), pondérée par le poids, ramenée sur 100. */
    private function weightedScore(JobApplication $application, $criteria): ?float
    {
        $weighted = 0;
        $weights = 0;
        foreach ($criteria as $criterion) {
            $scores = $application->scores->where('job_criterion_id', $criterion->id);
            if ($scores->isEmpty()) {
                continue;
            }
            $average = $scores->avg('score');
            $weighted += ($average / 5) * 100 * $criterion->weight;
            $weights += $criterion->weight;
        }

        return $weights > 0 ? round($weighted / $weights, 1) : null;
    }

    /** Notes saisies par l'évaluateur connecté pour une candidature. */
    public function scoreApplication(Request $request, JobApplication $application): JsonResponse
    {
        $validated = $request->validate([
            'scores' => 'required|array|min:1',
            'scores.*.criterion_id' => 'required|integer|exists:job_criteria,id',
            'scores.*.score' => 'required|integer|min:0|max:5',
            'scores.*.comment' => 'nullable|string|max:1000',
        ]);

        $validCriteria = JobCriterion::where('job_offer_id', $application->job_offer_id)->pluck('id')->all();
        foreach ($validated['scores'] as $row) {
            if (!in_array((int) $row['criterion_id'], $validCriteria, true)) {
                return response()->json(['message' => 'Critère hors de la grille de cette offre.'], 422);
            }
        }

        foreach ($validated['scores'] as $row) {
            ApplicationScore::updateOrCreate(
                [
                    'job_application_id' => $application->id,
                    'job_criterion_id' => $row['criterion_id'],
                    'evaluator_id' => $request->user()->id,
                ],
                ['score' => $row['score'], 'comment' => $row['comment'] ?? null]
            );
        }

        return response()->json(['message' => 'Évaluation enregistrée']);
    }

    /** Pipeline : reçu → présélectionné → entretien → refusé. L'embauche passe par « hire ». */
    public function setStatus(Request $request, JobApplication $application): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['received', 'shortlisted', 'interview', 'rejected'])],
        ]);

        if ($application->status === 'hired') {
            return response()->json(['message' => 'Candidature déjà suivie d\'une embauche.'], 422);
        }

        $application->update(['status' => $validated['status'], 'decided_at' => now()]);

        if (in_array($validated['status'], ['interview', 'rejected'], true)) {
            EmailNotifier::toAddress($application->email, $validated['status'] === 'interview' ? 'Votre candidature : invitation à un entretien' : 'Votre candidature', $validated['status'] === 'interview' ? 'Votre candidature (référence ' . $application->reference . ') retient notre attention : nous vous invitons à un entretien.' : 'Nous vous remercions pour votre candidature (référence ' . $application->reference . '). Elle n\'a pas été retenue.');
        }

        return response()->json(['message' => 'Statut mis à jour', 'status' => $application->status]);
    }

    /** Embauche : crée le compte du collaborateur (activation par e-mail) et clôt la candidature. */
    public function hire(Request $request, JobApplication $application): JsonResponse
    {
        if (!in_array($application->status, ['shortlisted', 'interview'], true)) {
            return response()->json(['message' => 'Seule une candidature présélectionnée ou en entretien peut être embauchée.'], 422);
        }
        if (User::where('email', $application->email)->exists()) {
            return response()->json(['message' => 'Un compte existe déjà avec cette adresse e-mail.'], 422);
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(['teacher', 'hr_manager', 'accountant', 'academic_manager'])],
            'ufr_id' => 'required_if:role,teacher|nullable|integer|exists:ufrs,id',
        ]);

        $teacherData = $validated['role'] === 'teacher' ? ['ufr_id' => $validated['ufr_id']] : null;

        try {
            $result = $this->userCreation->createUser(
                ['name' => $application->full_name, 'email' => $application->email, 'phone' => $application->phone],
                $validated['role'],
                $teacherData
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $application->update([
            'status' => 'hired',
            'hired_user_id' => $result['user']->id,
            'decided_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'hire',
            'model' => 'job_application',
            'model_id' => $application->id,
            'new_values' => ['role' => $validated['role'], 'user_id' => $result['user']->id],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['message' => 'Collaborateur créé. Un e-mail d\'activation lui a été envoyé.'], 201);
    }
}
