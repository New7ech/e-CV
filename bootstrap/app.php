<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
        ]);

        // Les avis du service de paiement arrivent sans session ni jeton CSRF :
        // c'est le pilote qui vérifie qu'ils sont authentiques.
        $middleware->validateCsrfTokens(except: ['paiements/notification/*']);

        // Le texte d'un mémoire arrive de l'éditeur en morceaux : une espace en fin
        // de morceau ou un retour à la ligne seul comptent, il ne faut ni les couper
        // ni les changer en null.
        $texteDeMemoire = fn ($request) => $request->isMethod('PUT') && $request->is('memoire/*/parties/*');
        $middleware->trimStrings(except: [$texteDeMemoire]);
        $middleware->convertEmptyStringsToNull(except: [$texteDeMemoire]);

        // Signal lu par la page de soutenance pour savoir que le fichier est prêt (aucune donnée sensible).
        $middleware->encryptCookies(except: ['soutenance_prete']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
