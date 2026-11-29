<?php

namespace App\Console\Commands;

use App\Models\JobApplication;
use Illuminate\Console\Command;

/**
 * Conservation limitée : supprime les candidatures refusées au-delà de la durée annoncée
 * dans le formulaire (12 mois). À planifier chaque mois.
 */
class PurgeRecruitment extends Command
{
    protected $signature = 'sirh:purge-recruitment {--months=12}';

    protected $description = 'Supprime les candidatures refusées plus anciennes que la durée de conservation';

    public function handle(): int
    {
        $cutoff = now()->subMonths((int) $this->option('months'));

        // Les fichiers CV sont supprimés avec les candidatures
        $deleted = 0;
        JobApplication::where('status', 'rejected')
            ->where('decided_at', '<', $cutoff)
            ->get()
            ->each(function (JobApplication $application) use (&$deleted) {
                if ($application->cv_path) {
                    \Illuminate\Support\Facades\Storage::disk('local')->delete($application->cv_path);
                }
                $application->delete();
                $deleted++;
            });

        $this->info("{$deleted} candidature(s) refusée(s) supprimée(s).");
        return self::SUCCESS;
    }
}
