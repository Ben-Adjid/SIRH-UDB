<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\StudentDocument;
use App\Models\StudentPayment;
use App\Services\EmailNotifier;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Dossier d'inscription, paiements au guichet et rendez-vous à la scolarité.
 * Côté étudiant : dépôt des pièces, suivi des paiements, demande de rendez-vous.
 * Côté scolarité : vérification des pièces, enregistrement des paiements, planification.
 */
class RegistrationController extends Controller
{
    private const LEVELS = ['L1', 'L2', 'L3', 'M1', 'M2'];

    private function studentOfUser(): ?Student
    {
        return Student::where('user_id', auth()->id())->first();
    }

    private function documentView(StudentDocument $doc): array
    {
        return [
            'id' => $doc->id,
            'type' => $doc->type,
            'label' => StudentDocument::TYPES[$doc->type] ?? $doc->type,
            'original_name' => $doc->original_name,
            'status' => $doc->status,
            'review_note' => $doc->review_note,
            'uploaded_at' => $doc->created_at?->toDateTimeString(),
            'reviewed_at' => $doc->reviewed_at?->toDateTimeString(),
        ];
    }

    /** Pièces : la plus récente de chaque type, avec les pièces exigées en tête. */
    private function dossierPayload(Student $student): array
    {
        $latest = $student->documents()->orderByDesc('id')->get()->unique('type')->values();
        $required = collect(StudentDocument::REQUIRED)->map(function ($type) use ($latest) {
            $doc = $latest->firstWhere('type', $type);
            return ['type' => $type, 'label' => StudentDocument::TYPES[$type], 'required' => true, 'document' => $doc ? $this->documentView($doc) : null];
        });
        $optional = $latest->reject(fn($d) => in_array($d->type, StudentDocument::REQUIRED, true))
            ->map(fn($d) => ['type' => $d->type, 'label' => StudentDocument::TYPES[$d->type] ?? $d->type, 'required' => false, 'document' => $this->documentView($d)])
            ->values();

        return ['items' => $required->concat($optional)->values(), 'status' => $student->dossierStatus()];
    }

    private function paymentsPayload(Student $student): array
    {
        $fee = $student->feeForLevel();
        $paid = $student->totalPaid();

        return [
            'level' => $student->level,
            'fee' => $fee,
            'paid' => $paid,
            'balance' => $fee !== null ? max(0, $fee - $paid) : null,
            'financial_status' => $student->effectiveFinancialStatus(),
            'history' => $student->payments()->orderByDesc('paid_at')->get()->map(fn($p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'method' => StudentPayment::METHODS[$p->method] ?? $p->method,
                'reference' => $p->reference,
                'paid_at' => $p->paid_at?->toDateString(),
            ])->values(),
        ];
    }

    private function appointmentView(StudentAppointment $a): array
    {
        return [
            'id' => $a->id,
            'student_id' => $a->student_id,
            'student_name' => $a->student?->user?->name,
            'matricule' => $a->student?->matricule,
            'purpose' => StudentAppointment::PURPOSES[$a->purpose] ?? $a->purpose,
            'requested_date' => $a->requested_date?->toDateString(),
            'slot_at' => $a->slot_at?->format('Y-m-d H:i'),
            'status' => $a->status,
            'note' => $a->note,
        ];
    }

    // ───────── Étudiant ─────────

    public function myDossier(): JsonResponse
    {
        $student = $this->studentOfUser();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }
        return response()->json(['dossier' => $this->dossierPayload($student), 'payments' => $this->paymentsPayload($student)]);
    }

    /** Dépôt d'une pièce (PDF, JPG ou PNG, 5 Mo maximum). Stockage privé. */
    public function uploadDocument(Request $request): JsonResponse
    {
        $student = $this->studentOfUser();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(StudentDocument::TYPES))],
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $file = $request->file('file');
        $path = Storage::disk('local')->putFile('dossiers/' . $student->id, $file);

        $doc = StudentDocument::create([
            'student_id' => $student->id,
            'type' => $validated['type'],
            'file_path' => $path,
            'original_name' => substr($file->getClientOriginalName(), 0, 250),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'status' => 'submitted',
        ]);

        return response()->json(['message' => 'Pièce déposée, en attente de vérification par la scolarité', 'document' => $this->documentView($doc)], 201);
    }

    public function myPayments(): JsonResponse
    {
        $student = $this->studentOfUser();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }
        return response()->json($this->paymentsPayload($student));
    }

    public function myAppointments(): JsonResponse
    {
        $student = $this->studentOfUser();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }
        return response()->json(['data' => $student->appointments()->orderByDesc('id')->get()->map(fn($a) => $this->appointmentView($a))->values()]);
    }

    /** Demande de rendez-vous à la scolarité (la date est proposée, la scolarité confirme le créneau). */
    public function requestAppointment(Request $request): JsonResponse
    {
        $student = $this->studentOfUser();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $validated = $request->validate([
            'purpose' => ['required', Rule::in(array_keys(StudentAppointment::PURPOSES))],
            'requested_date' => 'required|date|after_or_equal:today|before_or_equal:' . now()->addMonths(3)->toDateString(),
            'note' => 'nullable|string|max:255',
        ]);

        $pending = $student->appointments()->whereIn('status', ['requested', 'scheduled'])->exists();
        if ($pending) {
            return response()->json(['message' => 'Vous avez déjà un rendez-vous en cours.'], 422);
        }

        StudentAppointment::create($validated + ['student_id' => $student->id, 'status' => 'requested']);

        return response()->json(['message' => 'Demande de rendez-vous envoyée à la scolarité'], 201);
    }

    // ───────── Scolarité ─────────

    /** Dossier complet d'un étudiant : pièces, paiements, rendez-vous, demandes. */
    public function dossier(Student $student): JsonResponse
    {
        $student->load(['user', 'ufr']);
        return response()->json([
            'student' => ['id' => $student->id, 'name' => $student->user?->name, 'matricule' => $student->matricule, 'level' => $student->level, 'ufr' => $student->ufr?->name],
            'dossier' => $this->dossierPayload($student),
            'payments' => $this->paymentsPayload($student),
            'appointments' => $student->appointments()->orderByDesc('id')->get()->map(fn($a) => $this->appointmentView($a))->values(),
            'standing' => $student->administrativeStatus(),
        ]);
    }

    /** Pièce : téléchargement pour vérification (scolarité uniquement). */
    public function documentFile(StudentDocument $document)
    {
        if (!Storage::disk('local')->exists($document->file_path)) {
            return response()->json(['message' => 'Fichier introuvable.'], 404);
        }
        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function reviewDocument(Request $request, StudentDocument $document): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['validate', 'reject'])],
            'note' => 'required_if:decision,reject|nullable|string|max:500',
        ]);

        $document->update([
            'status' => $validated['decision'] === 'validate' ? 'validated' : 'rejected',
            'review_note' => $validated['note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $user = $document->student()->first()?->user_id;
        if ($user) {
            NotificationService::send(
                $user,
                $validated['decision'] === 'validate' ? 'Pièce validée' : 'Pièce à reprendre',
                (StudentDocument::TYPES[$document->type] ?? $document->type) . ($validated['decision'] === 'validate' ? ' a été validée.' : ' a été refusée. Motif : ' . $validated['note'] . '. Déposez une nouvelle version.'),
                $validated['decision'] === 'validate' ? 'success' : 'warning'
            );
        }

        return response()->json(['message' => $validated['decision'] === 'validate' ? 'Pièce validée' : 'Pièce refusée']);
    }

    /** Encaissement au guichet. La situation financière est recalculée. */
    public function recordPayment(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1|max:100000000',
            'method' => ['required', Rule::in(array_keys(StudentPayment::METHODS))],
            'reference' => 'nullable|string|max:100',
            'paid_at' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
        ]);

        $payment = StudentPayment::create($validated + ['student_id' => $student->id, 'recorded_by' => $request->user()->id]);
        $student->syncFinancialStatus();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'create',
            'model' => 'student_payment',
            'model_id' => $payment->id,
            'new_values' => ['student_id' => $student->id, 'amount' => $validated['amount'], 'method' => $validated['method']],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        if ($student->user_id) {
            EmailNotifier::toUser($student->user, 'Paiement enregistré', 'Nous avons enregistré votre paiement de ' . number_format((float) $validated['amount'], 0, ',', ' ') . ' FCFA. Consultez votre espace étudiant pour votre solde.');
        }

        return response()->json(['message' => 'Paiement enregistré', 'payments' => $this->paymentsPayload($student->fresh())]);
    }

    /** Rendez-vous de la scolarité : liste, avec filtre par statut. */
    public function appointments(Request $request): JsonResponse
    {
        $validated = $request->validate(['status' => 'nullable|string|in:requested,scheduled,done,cancelled']);
        $query = StudentAppointment::with('student.user')->orderBy('requested_date')->orderBy('id');
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        return response()->json(['data' => $query->limit(300)->get()->map(fn($a) => $this->appointmentView($a))->values()]);
    }

    /** Planifier un créneau, marquer le rendez-vous comme honoré ou annulé. */
    public function updateAppointment(Request $request, StudentAppointment $appointment): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['schedule', 'done', 'cancel'])],
            'slot_at' => 'required_if:action,schedule|nullable|date|after:now',
        ]);

        if (in_array($appointment->status, ['done', 'cancelled'], true)) {
            return response()->json(['message' => 'Ce rendez-vous est déjà clos.'], 422);
        }

        $status = ['schedule' => 'scheduled', 'done' => 'done', 'cancel' => 'cancelled'][$validated['action']];
        $appointment->update([
            'status' => $status,
            'slot_at' => $validated['action'] === 'schedule' ? $validated['slot_at'] : $appointment->slot_at,
            'handled_by' => $request->user()->id,
        ]);

        $user = $appointment->student()->first()?->user_id;
        if ($user) {
            $text = match ($status) {
                'scheduled' => 'Votre rendez-vous à la scolarité est fixé le ' . $appointment->slot_at?->format('d/m/Y à H:i') . '. Pensez à apporter vos pièces et votre paiement.',
                'cancelled' => 'Votre rendez-vous à la scolarité a été annulé. Vous pouvez en demander un nouveau.',
                default => 'Votre rendez-vous à la scolarité est clos.',
            };
            NotificationService::send($user, 'Rendez-vous scolarité', $text, 'info');
        }

        return response()->json(['message' => 'Rendez-vous mis à jour', 'status' => $status]);
    }

    /** Frais de scolarité par niveau (0 = non configuré). */
    public function fees(): JsonResponse
    {
        $fees = [];
        foreach (self::LEVELS as $level) {
            $value = AppSetting::get('tuition.fee.' . $level);
            $fees[$level] = $value !== null ? (float) $value : 0;
        }
        return response()->json(['fees' => $fees]);
    }

    public function updateFees(Request $request): JsonResponse
    {
        $validated = $request->validate(['fees' => 'required|array']);
        foreach (self::LEVELS as $level) {
            if (array_key_exists($level, $validated['fees'])) {
                $value = (float) $validated['fees'][$level];
                if ($value < 0 || $value > 100000000) {
                    return response()->json(['message' => 'Montant de frais invalide pour ' . $level . '.'], 422);
                }
                AppSetting::put('tuition.fee.' . $level, (string) $value);
                Student::where('level', $level)->get()->each->syncFinancialStatus();
            }
        }
        return response()->json(['message' => 'Frais de scolarité enregistrés']);
    }
}
