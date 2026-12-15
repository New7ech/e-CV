<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules;

/**
 * Crée le compte administrateur, ou donne le rôle administrateur
 * à un compte qui existe déjà.
 *
 *   php artisan ecv:admin
 */
class CreateAdmin extends Command
{
    protected $signature = 'ecv:admin {--email= : Adresse e-mail du compte} {--name= : Nom complet}';

    protected $description = 'Crée le compte administrateur d\'e-CV (ou promeut un compte existant)';

    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Adresse e-mail de l\'administrateur');

        if (Validator::make(['email' => $email], ['email' => 'required|email'])->fails()) {
            $this->error('Adresse e-mail invalide.');

            return self::FAILURE;
        }

        $email = strtolower($email);
        $existing = User::where('email', $email)->first();

        if ($existing) {
            if ($existing->isAdmin()) {
                $this->info("{$email} est déjà administrateur.");

                return self::SUCCESS;
            }

            if (! $this->confirm("Le compte {$email} existe déjà ({$existing->roleLabel()}). Le passer administrateur ?", true)) {
                $this->warn('Rien n\'a changé.');

                return self::FAILURE;
            }

            $existing->role = User::ROLE_ADMIN;
            $existing->save();
            $this->info("{$email} est maintenant administrateur.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: $this->ask('Nom complet');
        $password = $this->secret('Mot de passe (8 caractères au moins)');
        $confirmation = $this->secret('Retapez le mot de passe');

        $validator = Validator::make(
            ['name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'confirmed', Rules\Password::defaults()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->role = User::ROLE_ADMIN;
        $user->email_verified_at = now();
        $user->save();

        $this->info("Compte administrateur créé pour {$email}.");

        return self::SUCCESS;
    }
}
