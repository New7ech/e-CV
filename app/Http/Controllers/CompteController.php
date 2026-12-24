<?php

namespace App\Http\Controllers;

use App\Models\Historique;
use App\Models\Paiement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Mon compte : la page sur les données personnelles et la suppression du compte.
 */
class CompteController extends Controller
{
    public function donnees()
    {
        $contact = (string) config('mail.from.address');

        // Tant que l'adresse n'est pas réglée dans .env, on ne donne pas celle d'exemple.
        return view('compte.donnees', ['contact' => str_ends_with($contact, '@example.com') ? null : $contact]);
    }

    public function show(Request $request)
    {
        return view('compte.show', ['user' => $request->user()]);
    }

    /** Chacun change son mot de passe, par exemple celui, provisoire, donné par l'administrateur. */
    public function motDePasse(Request $request)
    {
        $data = $request->validateWithBag('motdepasse', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'current_password.required' => 'Entrez votre mot de passe actuel.',
            'current_password.current_password' => 'Le mot de passe actuel ne correspond pas.',
        ]);

        $request->user()->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();

        return redirect()->route('compte.show')->with('status', 'Votre mot de passe est changé.');
    }

    /**
     * Le client supprime son compte. Ses documents (CV, lettres, mémoires et
     * leurs images), sa fiche et son historique sont effacés. Les paiements
     * restent pour la comptabilité de Techné, sans nom ni numéro de téléphone.
     */
    public function destroy(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isClient(), 403, 'Un compte du secrétariat se supprime par l\'administrateur.');

        $request->validateWithBag('suppression', [
            'password' => ['required', 'current_password'],
        ], [
            'password.required' => 'Entrez votre mot de passe pour confirmer.',
            'password.current_password' => 'Le mot de passe ne correspond pas.',
        ]);

        // Déconnexion d'abord : après la suppression, elle réenregistrerait le compte.
        Auth::guard('web')->logout();

        DB::transaction(function () use ($user) {
            $client = $user->client;

            if ($client) {
                foreach ($client->memoires as $memoire) {
                    Storage::disk('local')->deleteDirectory('memoires/'.$memoire->id);
                    $memoire->delete();
                }
                $client->cvs()->each(fn ($cv) => $cv->delete());
                $client->lettres()->each(fn ($lettre) => $lettre->delete());
                $client->experiences()->delete();
                $client->educations()->delete();
                $client->skills()->delete();

                $demandes = $client->demandes()->pluck('id');
                $client->demandes()->update(['consignes' => null]);
                Paiement::whereIn('demande_id', $demandes)->update(['telephone' => null]);
                $client->historiques()->delete();

                $client->forceFill(array_fill_keys($client->getFillable(), null))->forceFill([
                    'nom' => 'Client supprimé',
                    'user_id' => null,
                ])->save();

                Historique::log(null, 'compte.supprime', 'Le client a supprimé son compte et ses documents.', $client);
            }

            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', 'Votre compte et vos documents sont supprimés.');
    }
}
