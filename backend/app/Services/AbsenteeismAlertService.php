<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Règle d'alerte d'absentéisme : un enseignant est signalé quand son taux d'absence
 * sur la période dépasse le seuil, avec un nombre minimal de pointages pour être significatif.
 */
class AbsenteeismAlertService
{
    /**
     * @return array<int, array{teacher_id:int, name:string|null, ufr:string|null, records:int, absent:int, rate:float}>
     */
    public static function compute(int $days = 30, float $threshold = 20.0, int $minRecords = 5): array
    {
        $from = Carbon::today()->subDays($days)->toDateString();
        $to = Carbon::today()->toDateString();

        $rows = DB::table('attendances')
            ->join('teachers', 'teachers.id', '=', 'attendances.teacher_id')
            ->join('users', 'users.id', '=', 'teachers.user_id')
            ->leftJoin('ufrs', 'ufrs.id', '=', 'teachers.ufr_id')
            ->whereNull('attendances.deleted_at')
            ->whereBetween('attendances.attendance_date', [$from, $to])
            ->whereIn('attendances.status', ['present', 'late', 'absent', 'half_day'])
            ->selectRaw('teachers.id as teacher_id, users.name as name, ufrs.name as ufr, count(*) as records, sum(case when attendances.status = ? then 1 else 0 end) as absent', ['absent'])
            ->groupBy('teachers.id', 'users.name', 'ufrs.name')
            ->get();

        return $rows
            ->filter(fn($r) => $r->records >= $minRecords)
            ->map(fn($r) => [
                'teacher_id' => (int) $r->teacher_id,
                'name' => $r->name,
                'ufr' => $r->ufr,
                'records' => (int) $r->records,
                'absent' => (int) $r->absent,
                'rate' => round($r->absent * 100 / $r->records, 1),
            ])
            ->filter(fn($r) => $r['rate'] >= $threshold)
            ->sortByDesc('rate')
            ->values()
            ->all();
    }

    /** Une seule notification par semaine et par enseignant, pour éviter le bruit. */
    public static function shouldNotify(int $teacherId): bool
    {
        $key = 'absenteeism_alert:' . $teacherId . ':' . Carbon::now()->format('o-W');
        return Cache::add($key, true, now()->endOfWeek()->addDay());
    }
}
