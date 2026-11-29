<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserCreationService;
use Illuminate\Console\Command;

/**
 * Crée le super-administrateur de la plateforme (propriétaire du déploiement).
 * Le compte est activé par e-mail : aucun mot de passe n'est saisi ni affiché.
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'sirh:create-super-admin {email} {name}';

    protected $description = 'Crée le compte super-administrateur de la plateforme (activation par e-mail)';

    public function handle(UserCreationService $userCreation): int
    {
        $email = (string) $this->argument('email');
        $name = (string) $this->argument('name');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse e-mail invalide.');
            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Un compte existe déjà avec cette adresse.');
            return self::FAILURE;
        }
        if (User::whereHas('roles', fn($q) => $q->where('name', 'super_admin'))->exists()) {
            $this->warn('Un super-administrateur existe déjà sur cette instance.');
            return self::FAILURE;
        }

        $userCreation->createUser(['name' => $name, 'email' => $email], 'super_admin');
        $this->info("Super-administrateur créé pour {$email}. Il doit activer son compte depuis le lien reçu par e-mail.");

        return self::SUCCESS;
    }
}
