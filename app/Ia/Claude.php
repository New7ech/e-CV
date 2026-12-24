<?php

namespace App\Ia;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Appel minimal à l'API Messages d'Anthropic (Claude).
 *
 * La clé se règle dans .env (ANTHROPIC_API_KEY) ; sans clé, disponible() renvoie
 * false et l'application propose un brouillon sans IA. Rien n'est enregistré ici :
 * le texte renvoyé est toujours relu par une personne avant d'être gardé.
 */
class Claude
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    private const VERSION = '2023-06-01';

    public static function disponible(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * Le modèle réfléchit avant d'écrire et cette réflexion compte dans $maxTokens :
     * un plafond trop bas couperait le texte.
     *
     * @throws IaIndisponible si la clé manque ou si l'appel échoue.
     */
    public static function ecrire(string $systeme, string $consigne, int $maxTokens = 8000, ?int $timeout = null): string
    {
        if (! self::disponible()) {
            throw new IaIndisponible('La rédaction par l\'IA n\'est pas configurée (clé ANTHROPIC_API_KEY absente).');
        }

        try {
            $reponse = Http::withHeaders([
                'x-api-key' => config('services.anthropic.key'),
                'anthropic-version' => self::VERSION,
            ])
                ->acceptJson()
                ->timeout($timeout ?? (int) config('services.anthropic.timeout', 90))
                ->post(self::URL, [
                    'model' => config('services.anthropic.model'),
                    'max_tokens' => $maxTokens,
                    'output_config' => ['effort' => 'low'],
                    'system' => $systeme,
                    'messages' => [['role' => 'user', 'content' => $consigne]],
                ]);
        } catch (ConnectionException $e) {
            throw new IaIndisponible('Impossible de joindre le service d\'IA. Vérifiez la connexion internet.', 0, $e);
        }

        if (! $reponse->successful()) {
            report(new IaIndisponible('API Claude : HTTP '.$reponse->status().' '.mb_substr($reponse->body(), 0, 300)));

            throw new IaIndisponible($reponse->status() === 401
                ? 'La clé de l\'IA est refusée : vérifiez ANTHROPIC_API_KEY.'
                : 'Le service d\'IA n\'a pas répondu correctement. Réessayez dans un instant.');
        }

        // Un texte coupé en route ou refusé ne doit pas passer pour un texte fini.
        if (in_array($reponse->json('stop_reason'), ['max_tokens', 'refusal'], true)) {
            throw new IaIndisponible('Le service d\'IA n\'a pas pu terminer le texte. Réessayez.');
        }

        $texte = collect($reponse->json('content', []))
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');

        if (trim($texte) === '') {
            throw new IaIndisponible('Le service d\'IA a renvoyé une réponse vide. Réessayez.');
        }

        return trim($texte);
    }
}
