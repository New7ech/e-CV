<?php

use App\Http\Controllers\Admin\ModeleController as AdminModeleController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\TarifController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CompteController;
use App\Http\Controllers\CvController;
use App\Http\Controllers\CvRedactionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemandeController;
use App\Http\Controllers\FicheController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\MemoireBibliographieController;
use App\Http\Controllers\MemoireController;
use App\Http\Controllers\SoutenanceController;
use App\Http\Controllers\MemoireRedactionController;
use App\Http\Controllers\ModeleController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\PdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome', [
        'modeles' => \App\Models\Modele::actifs()->ofType(\App\Models\Modele::TYPE_CV)->ordered()->get(),
    ]);
});

// Ce que nous faisons des données personnelles, visible sans compte
Route::get('/donnees-personnelles', [CompteController::class, 'donnees'])->name('donnees');

// Galerie des modèles, visible sans compte
Route::get('/modeles', [ModeleController::class, 'index'])->name('modeles.index');

// Avis envoyés par le service de paiement en ligne (sans compte)
Route::post('/paiements/notification/{pilote}', [PaiementController::class, 'notification'])
    ->middleware('throttle:60,1')->name('paiements.notification');

// Comptes : inscription, connexion, mot de passe oublié
Route::middleware('guest')->group(function () {
    Route::get('/inscription', [RegisterController::class, 'create'])->name('register');
    Route::post('/inscription', [RegisterController::class, 'store']);
    Route::get('/connexion', [LoginController::class, 'create'])->name('login');
    Route::post('/connexion', [LoginController::class, 'store']);
    Route::get('/mot-de-passe-oublie', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/mot-de-passe-oublie', [ForgotPasswordController::class, 'store'])->middleware('throttle:10,1')->name('password.email');
    Route::get('/nouveau-mot-de-passe/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/nouveau-mot-de-passe', [ResetPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [LoginController::class, 'destroy'])->name('logout');

    // Mon compte : informations et suppression du compte (client)
    Route::get('/compte', [CompteController::class, 'show'])->name('compte.show');
    Route::put('/compte/mot-de-passe', [CompteController::class, 'motDePasse'])->middleware('throttle:10,1')->name('compte.motdepasse');
    Route::delete('/compte', [CompteController::class, 'destroy'])->name('compte.destroy');

    // Tableau de bord : « Mes documents » pour le client, liste des clients pour le secrétariat
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Ma fiche (client) : état civil, contacts, parcours
    Route::get('/fiche', [FicheController::class, 'editOwn'])->name('fiche.edit');
    Route::put('/fiche', [FicheController::class, 'updateOwn'])->name('fiche.update');

    // Demandes : choix du type et du modèle, qui rédige, état
    Route::get('/demandes', [DemandeController::class, 'index'])->name('demandes.index');
    Route::get('/demandes/nouvelle', [DemandeController::class, 'create'])->name('demandes.create');
    Route::post('/demandes', [DemandeController::class, 'store'])->name('demandes.store');
    Route::get('/demandes/{demande}', [DemandeController::class, 'show'])->name('demandes.show');
    Route::post('/demandes/{demande}/etat', [DemandeController::class, 'updateStatus'])->name('demandes.status');

    // Paiement : en ligne par le client, au comptoir par le secrétariat, reçu
    Route::controller(PaiementController::class)->group(function () {
        Route::post('/documents/{type}/{id}/paiement', 'document')->whereIn('type', ['cv', 'lettre', 'memoire'])->whereNumber('id')->name('paiements.document');
        Route::post('/demandes/{demande}/paiements', 'enLigne')->middleware('throttle:10,1')->name('paiements.store');
        Route::post('/demandes/{demande}/paiements/comptoir', 'comptoir')->middleware('role:secretariat,admin')->name('paiements.comptoir');
        Route::get('/paiements/{paiement}/retour', 'retour')->name('paiements.retour');
        Route::get('/paiements/{paiement}/simulation', 'simulation')->name('paiements.simulation');
        Route::post('/paiements/{paiement}/simulation', 'simuler')->name('paiements.simuler');
        Route::get('/paiements/{paiement}/recu', 'recu')->name('paiements.recu');
        Route::post('/paiements/{paiement}/annulation', 'annuler')->middleware('role:admin')->name('paiements.annuler');
    });

    Route::get('/cv/create/{template?}', [CvController::class, 'create'])->name('cv.create');
    Route::post('/cv', [CvController::class, 'store'])->name('cv.store');
    Route::post('/cv/rediger/profil', [CvRedactionController::class, 'profil'])->middleware('throttle:20,1')->name('cv.rediger.profil');
    Route::post('/cv/rediger/taches', [CvRedactionController::class, 'taches'])->middleware('throttle:20,1')->name('cv.rediger.taches');
    Route::get('/cv/{cv}/modifier', [CvController::class, 'edit'])->name('cv.edit');
    Route::put('/cv/{cv}', [CvController::class, 'update'])->name('cv.update');
    Route::get('/cv/{cv}/pdf', [PdfController::class, 'generate'])->name('cv.pdf');
    Route::get('/cv/{cv}/word', [PdfController::class, 'word'])->name('cv.word');

    Route::get('/letter/create', [LetterController::class, 'create'])->name('letter.create');
    Route::post('/letter', [LetterController::class, 'store'])->name('letter.store');
    Route::post('/letter/rediger', [LetterController::class, 'rediger'])->middleware('throttle:20,1')->name('letter.rediger');
    Route::get('/letter/{lettre}/modifier', [LetterController::class, 'edit'])->name('letter.edit');
    Route::put('/letter/{lettre}', [LetterController::class, 'update'])->name('letter.update');
    Route::get('/letter/{lettre}/pdf', [LetterController::class, 'pdf'])->name('letter.pdf');
    Route::get('/letter/{lettre}/word', [LetterController::class, 'word'])->name('letter.word');

    // Mémoire : page de garde et squelette Word, au format du modèle choisi
    Route::get('/memoire/nouveau', [MemoireController::class, 'create'])->name('memoire.create');
    Route::post('/memoire', [MemoireController::class, 'store'])->name('memoire.store');
    Route::get('/memoire/{memoire}/modifier', [MemoireController::class, 'edit'])->name('memoire.edit');
    Route::put('/memoire/{memoire}', [MemoireController::class, 'update'])->name('memoire.update');
    Route::get('/memoire/{memoire}/word', [MemoireController::class, 'word'])->name('memoire.word');
    Route::get('/memoire/{memoire}/pdf', [MemoireController::class, 'pdf'])->name('memoire.pdf');
    Route::get('/memoire/{memoire}/soutenance', [SoutenanceController::class, 'create'])->name('memoire.soutenance');
    Route::post('/memoire/{memoire}/soutenance', [SoutenanceController::class, 'generer'])->name('memoire.soutenance.generer')->middleware('throttle:10,1');

    Route::controller(MemoireBibliographieController::class)->prefix('/memoire/{memoire}/bibliographie')->name('memoire.')->scopeBindings()->group(function () {
        Route::get('/', 'index')->name('bibliographie');
        Route::post('/', 'store')->name('references.store');
        Route::put('/{reference}', 'update')->name('references.update');
        Route::delete('/{reference}', 'destroy')->name('references.destroy');
        Route::post('/{reference}/deplacer', 'deplacer')->name('references.deplacer');
    });

    // Rédaction du mémoire par chapitres
    Route::controller(MemoireRedactionController::class)->prefix('/memoire/{memoire}')->name('memoire.')->scopeBindings()->group(function () {
        Route::get('/redaction', 'show')->name('redaction');
        Route::post('/redaction/session', 'commencer')->name('redaction.commencer');
        Route::delete('/redaction/session', 'terminer')->name('redaction.terminer');
        Route::post('/parties', 'ajouterChapitre')->name('parties.store');
        Route::post('/importer-word', 'importerWord')->name('importer');
        Route::put('/parties/{partie}', 'sauver')->name('parties.update');
        Route::post('/parties/{partie}/deplacer', 'deplacer')->name('parties.deplacer');
        Route::delete('/parties/{partie}', 'supprimer')->name('parties.destroy');
        Route::post('/images', 'ajouterImage')->name('images.store');
        Route::get('/images/{fichier}', 'image')->where('fichier', '[A-Za-z0-9]{40}\.(png|jpg)')->name('image');
        Route::post('/commentaires', 'commenter')->name('commentaires.store');
        Route::patch('/commentaires/{commentaire}', 'resoudre')->name('commentaires.update');
        Route::delete('/commentaires/{commentaire}', 'supprimerCommentaire')->name('commentaires.destroy');
    });

    // Secrétariat et administrateur
    Route::middleware('role:secretariat,admin')->group(function () {
        Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
        Route::get('/clients/nouveau', [ClientController::class, 'create'])->name('clients.create');
        Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
        Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::post('/clients/{client}/rattacher', [ClientController::class, 'attach'])->name('clients.attach');
        Route::get('/clients/{client}/fiche', [FicheController::class, 'edit'])->name('clients.fiche.edit');
        Route::put('/clients/{client}/fiche', [FicheController::class, 'update'])->name('clients.fiche.update');
    });

    // Administrateur seulement
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/secretariat', [StaffController::class, 'index'])->name('staff.index');
        Route::post('/secretariat', [StaffController::class, 'store'])->name('staff.store');
        Route::delete('/secretariat/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');

        Route::get('/tarifs', [TarifController::class, 'index'])->name('tarifs.index');
        Route::put('/tarifs', [TarifController::class, 'update'])->name('tarifs.update');

        Route::get('/modeles', [AdminModeleController::class, 'index'])->name('modeles.index');
        Route::get('/modeles/nouveau', [AdminModeleController::class, 'create'])->name('modeles.create');
        Route::get('/modeles/vignette', [AdminModeleController::class, 'vignette'])->name('modeles.vignette');
        Route::match(['post', 'put'], '/modeles/exemple', [AdminModeleController::class, 'exemple'])->name('modeles.exemple');
        Route::post('/modeles', [AdminModeleController::class, 'store'])->name('modeles.store');
        Route::get('/modeles/{modele}/modifier', [AdminModeleController::class, 'edit'])->name('modeles.edit');
        Route::put('/modeles/{modele}', [AdminModeleController::class, 'update'])->name('modeles.update');
        Route::delete('/modeles/{modele}', [AdminModeleController::class, 'destroy'])->name('modeles.destroy');
    });
});
