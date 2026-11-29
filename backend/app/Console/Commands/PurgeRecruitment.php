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

        $deleted = JobApplication::where('status', 'rejected')
            ->where('decided_at', '<', $cutoff)
            ->delete();

        $this->info("{$deleted} candidature(s) refusée(s) supprimée(s).");
        return self::SUCCESS;
    }
}
