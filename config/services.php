<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Export PDF des mémoires : LibreOffice convertit le fichier Word (voir le README).
    'libreoffice' => [
        // Le programme soffice (soffice.exe sous Windows), ou son chemin complet.
        'binary' => env('LIBREOFFICE_BINARY', 'soffice'),
        // Un Python qui connaît le module « uno » : python3 avec python3-uno sous Linux,
        // ou le program\\python.exe livré avec LibreOffice sous Windows.
        'python' => env('LIBREOFFICE_PYTHON', 'python3'),
        // Durée maximale d'une conversion, en secondes.
        'timeout' => (int) env('LIBREOFFICE_TIMEOUT', 180),
    ],

    // Rédaction assistée (lettres, mémoires) avec l'API Claude d'Anthropic.
    // Sans clé, e-CV propose un brouillon construit à partir du CV, sans IA.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 90),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
