<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Notifications par e-mail. Un échec d'envoi ne bloque jamais l'action métier :
 * la notification reste disponible dans l'application.
 */
class EmailNotifier
{
    /** Envoi à un compte, sauf si l'utilisateur a désactivé les e-mails. */
    public static function toUser(User $user, string $subject, string $message, ?string $actionUrl = null): bool
    {
        if (!$user->email || !$user->email_notifications) {
            return false;
        }
        return self::deliver($user->email, $user->name, $subject, $message, $actionUrl);
    }

    /** Envoi transactionnel à une adresse sans compte (ex. candidat). */
    public static function toAddress(string $email, string $subject, string $message): bool
    {
        return self::deliver($email, null, $subject, $message, null);
    }

    private static function deliver(string $email, ?string $name, string $subject, string $message, ?string $actionUrl): bool
    {
        try {
            $establishment = AppSetting::get('establishment.name', 'SIRH');
            $html = self::render($establishment, $message, $actionUrl);
            Mail::html($html, function ($mail) use ($email, $name, $subject) {
                $mail->to($email, $name)->subject($subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::warning('[EmailNotifier] Envoi impossible', ['subject' => $subject, 'error' => $e->getMessage()]);
            return false;
        }
    }

    private static function render(string $establishment, string $message, ?string $actionUrl): string
    {
        $paragraphs = collect(preg_split('/\R/', trim($message)))
            ->filter(fn($line) => trim($line) !== '')
            ->map(fn($line) => '<p style="margin:0 0 12px">' . e($line) . '</p>')
            ->implode('');

        $action = $actionUrl
            ? '<p style="margin:24px 0"><a href="' . e($actionUrl) . '" style="background:#0d9488;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold">Ouvrir le SIRH</a></p>'
            : '';

        return '<div style="font-family:system-ui,sans-serif;color:#0f172a;max-width:560px">'
            . $paragraphs . $action
            . '<hr style="border:none;border-top:1px solid #e2e8f0;margin:24px 0"><p style="font-size:12px;color:#64748b">'
            . e($establishment) . ' · message automatique, merci de ne pas y répondre.</p></div>';
    }
}
