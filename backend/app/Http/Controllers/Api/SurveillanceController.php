<?php

namespace App\Http\Controllers\Api;

use App\Services\EmailNotifier;
use AppServicesmailNotifier;

use App\Http\Controllers\Controller;
use App\Models\ExamIncident;
use App\Models\ExamInvigilator;
use App\Models\ExamSeat;
use App\Models\Schedule;
use App\Models\Ufr;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Surveillance sur site : pointage d'arrivée du surveillant, plan de salle
 * et signalement d'incidents pendant l'examen.
 */
class SurveillanceController extends Controller
{
    /** Pointage autorisé de 30 min avant le début jusqu'à la fin de l'épreuve, le jour de l'examen. */
    private const EARLY_MINUTES = 30;

    private function isInvigilator(User $user, Schedule $exam): bool
    {
        return ExamInvigilator::where('schedule_id', $exam->id)->where('user_id', $user->id)->exists();
    }

    private function canSeeExam(User $user, Schedule $exam): bool
    {
        if ($this->isInvigilator($user, $exam)) {
            return true;
        }
        if ($user->hasRole('admin')) {
            return true;
        }
        if ($user->hasRole('academic_manager')) {
            return in_array($exam->subject?->ufr_id, Ufr::where('head_id', $user->id)->pluck('id')->all(), true);
        }
        return false;
    }

    /** Tableau de bord du surveillant : ses examens, la salle, les places et les incidents. */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $exams = Schedule::with(['subject', 'classroom'])
            ->where('type', 'exam')
            ->where('is_archived', false)
            ->whereIn('id', ExamInvigilator::where('user_id', $user->id)->pluck('schedule_id'))
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->get();

        $checkIns = ExamInvigilator::where('user_id', $user->id)->pluck('checked_in_at', 'schedule_id');

        return response()->json([
            'data' => $exams->map(function (Schedule $exam) use ($checkIns) {
                $date = $exam->start_date?->toDateString();
                return [
                    'id' => $exam->id,
                    'subject' => $exam->subject?->name,
                    'exam_type' => $exam->exam_type,
                    'date' => $date,
                    'start_time' => substr((string) $exam->start_time, 0, 5),
                    'end_time' => substr((string) $exam->end_time, 0, 5),
                    'room' => $exam->classroom?->name,
                    'checked_in_at' => $checkIns->get($exam->id),
                    'can_check_in' => $this->checkInOpen($exam),
                    'seated' => ExamSeat::where('schedule_id', $exam->id)->count(),
                    'incidents' => ExamIncident::where('schedule_id', $exam->id)->count(),
                ];
            })->values(),
        ]);
    }

    private function checkInOpen(Schedule $exam): bool
    {
        if (!$exam->start_date || !$exam->start_date->isToday()) {
            return false;
        }
        $start = Carbon::parse($exam->start_date->toDateString() . ' ' . $exam->start_time)->subMinutes(self::EARLY_MINUTES);
        $end = Carbon::parse($exam->start_date->toDateString() . ' ' . $exam->end_time);
        return now()->between($start, $end);
    }

    /** Liste des places dans la salle de l'examen (pour le contrôle d'identité). */
    public function seats(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->canSeeExam($request->user(), $exam)) {
            return response()->json(['message' => 'Examen hors de votre périmètre.'], 403);
        }

        $seats = ExamSeat::with('student.user')
            ->where('schedule_id', $exam->id)
            ->orderBy('seat_number')
            ->get()
            ->map(fn($s) => [
                'seat' => $s->seat_number,
                'name' => $s->student?->user?->name,
                'matricule' => $s->student?->matricule,
            ])->values();

        return response()->json(['data' => $seats]);
    }

    /** Pointage d'arrivée sur site du surveillant. */
    public function checkIn(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->isInvigilator($request->user(), $exam)) {
            return response()->json(['message' => "Vous n'êtes pas surveillant de cet examen."], 403);
        }
        if (!$this->checkInOpen($exam)) {
            return response()->json(['message' => "Le pointage n'est ouvert que le jour de l'examen, 30 minutes avant et jusqu'à la fin de l'épreuve."], 422);
        }

        $updated = ExamInvigilator::where('schedule_id', $exam->id)
            ->where('user_id', $request->user()->id)
            ->whereNull('checked_in_at')
            ->update(['checked_in_at' => now()]);

        return response()->json(['message' => $updated ? 'Arrivée enregistrée' : 'Arrivée déjà enregistrée']);
    }

    /** Signalement d'un incident. Les critiques sont notifiées au chef d'UFR et aux administrateurs. */
    public function reportIncident(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->isInvigilator($request->user(), $exam)) {
            return response()->json(['message' => "Vous n'êtes pas surveillant de cet examen."], 403);
        }

        $validated = $request->validate([
            'severity' => ['required', Rule::in(ExamIncident::SEVERITIES)],
            'description' => 'required|string|min:5|max:2000',
        ]);

        $incident = ExamIncident::create([
            'schedule_id' => $exam->id,
            'reported_by' => $request->user()->id,
            'severity' => $validated['severity'],
            'description' => $validated['description'],
            'occurred_at' => now(),
        ]);

        if ($validated['severity'] === 'critical') {
            $recipients = User::whereHas('roles', fn($q) => $q->where('name', 'admin'))->pluck('id')->all();
            $headId = Ufr::find($exam->subject?->ufr_id)?->head_id;
            if ($headId) {
                $recipients[] = $headId;
            }
            User::whereIn('id', $recipients)->get()->each(fn($admin) => EmailNotifier::toUser($admin, 'Incident critique pendant un examen', $exam->subject?->name . ' : ' . mb_substr($validated['description'], 0, 300)));
            NotificationService::sendBulk(
                array_values(array_unique($recipients)),
                'Incident critique pendant un examen',
                $exam->subject?->name . ' (' . $exam->start_date?->toDateString() . ') : ' . mb_substr($validated['description'], 0, 200),
                'error'
            );
        }

        return response()->json(['message' => 'Incident signalé', 'id' => $incident->id], 201);
    }

    /** Incidents d'un examen (surveillants de l'examen, admin, chef d'UFR concerné). */
    public function incidents(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->canSeeExam($request->user(), $exam)) {
            return response()->json(['message' => 'Examen hors de votre périmètre.'], 403);
        }

        $incidents = ExamIncident::with('reporter:id,name')
            ->where('schedule_id', $exam->id)
            ->latest('occurred_at')
            ->get()
            ->map(fn($i) => [
                'id' => $i->id,
                'severity' => $i->severity,
                'description' => $i->description,
                'reporter' => $i->reporter?->name,
                'occurred_at' => $i->occurred_at?->toDateTimeString(),
            ])->values();

        return response()->json(['data' => $incidents]);
    }
}
