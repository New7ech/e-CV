<?php

use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CvController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\PdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Comptes : inscription, connexion, mot de passe oublié
Route::middleware('guest')->group(function () {
    Route::get('/inscription', [RegisterController::class, 'create'])->name('register');
    Route::post('/inscription', [RegisterController::class, 'store']);
    Route::get('/connexion', [LoginController::class, 'create'])->name('login');
    Route::post('/connexion', [LoginController::class, 'store']);
    Route::get('/mot-de-passe-oublie', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/mot-de-passe-oublie', [ForgotPasswordController::class, 'store'])->name('password.email');
    Route::get('/nouveau-mot-de-passe/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/nouveau-mot-de-passe', [ResetPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [LoginController::class, 'destroy'])->name('logout');

    // Tableau de bord : « Mes documents » pour le client, liste des clients pour le secrétariat
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/cv/create/{template?}', [CvController::class, 'create'])->name('cv.create');
    Route::post('/cv', [CvController::class, 'store'])->name('cv.store');
    Route::get('/cv/{cv}/pdf', [PdfController::class, 'generate'])->name('cv.pdf');

    Route::get('/letter/create', [LetterController::class, 'create'])->name('letter.create');
    Route::post('/letter', [LetterController::class, 'store'])->name('letter.store');

    // Secrétariat et administrateur
    Route::middleware('role:secretariat,admin')->group(function () {
        Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
        Route::get('/clients/nouveau', [ClientController::class, 'create'])->name('clients.create');
        Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
        Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::post('/clients/{client}/rattacher', [ClientController::class, 'attach'])->name('clients.attach');
    });

    // Administrateur seulement
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/secretariat', [StaffController::class, 'index'])->name('staff.index');
        Route::post('/secretariat', [StaffController::class, 'store'])->name('staff.store');
        Route::delete('/secretariat/{user}', [StaffController::class, 'destroy'])->name('staff.destroy');
    });
});
