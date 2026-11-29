<?php

namespace App\Console\Commands;

use App\Services\EmailNotifier;
use AppServicesmailNotifier;

use App\Models\User;
use App\Services\AbsenteeismAlertService;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Calcule les alertes d'absentéisme et prévient la direction et l'administration.
 * À planifier (cron) une fois par semaine : php artisan sirh:absenteeism-alerts
 */
class AbsenteeismAlerts extends Command
{
    protected $signature = 'sirh:absenteeism-alerts {--days=30} {--threshold=20}';

    protected $description = 'Signale les enseignants dont le taux d\'absence dépasse le seuil';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $threshold = (float) $this->option('threshold');
        $alerts = AbsenteeismAlertService::compute($days, $threshold);

        if (empty($alerts)) {
            $this->info('Aucune alerte d\'absentéisme.');
            return self::SUCCESS;
        }

        $recipients = User::whereHas('roles', fn($q) => $q->whereIn('name', ['admin', 'executive']))
            ->where('status', 'active')
            ->pluck('id')
            ->all();

        $notified = 0;
        foreach ($alerts as $alert) {
            $this->line("{$alert['name']} ({$alert['ufr']}) : {$alert['rate']} % sur {$alert['records']} pointages");
            if ($recipients && AbsenteeismAlertService::shouldNotify($alert['teacher_id'])) {
                NotificationService::sendBulk(
                    $recipients,
                    'Alerte d\'absentéisme',
                    "{$alert['name']} : {$alert['rate']} % d'absences sur les {$days} derniers jours.",
                    'warning'
                );
                User::whereIn('id', $recipients)->get()->each(fn($u) => EmailNotifier::toUser($u, 'Alerte d\'absentéisme', "{$alert['name']} : {$alert['rate']} % d'absences sur les {$days} derniers jours."));
                $notified++;
            }
        }

        $this->info(count($alerts) . " alerte(s), {$notified} notification(s) envoyée(s).");
        return self::SUCCESS;
    }
}
