<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Générateur de CV en Ligne</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        <!-- Styles -->
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-gray-100">
        @include('layouts.nav')
        <div class="container mx-auto px-4">
            @if (session('status'))
                <div class="mt-6 rounded-lg bg-green-100 text-green-800 px-4 py-3">{{ session('status') }}</div>
            @endif
            <header class="py-12 text-center">
                <h1 class="text-4xl font-bold text-gray-800">Créez un CV professionnel en quelques minutes</h1>
                <p class="mt-4 text-lg text-gray-600">Notre outil simple et intuitif vous guide à chaque étape.</p>
            </header>

            <main>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    @foreach ($modeles as $modele)
                        @include('partials.modele-card', [
                            'modele' => $modele,
                            'choisir' => route('demandes.create', ['type' => $modele->type_document, 'modele' => $modele->id]),
                        ])
                    @endforeach
                </div>
                <p class="mt-8 text-center text-gray-600">
                    Vous préférez que le secrétariat de Techné rédige pour vous ? Choisissez un modèle, puis « Je confie la rédaction au secrétariat ».
                    <a href="{{ route('modeles.index', ['type' => 'lettre']) }}" class="text-blue-600 hover:underline">Modèles de lettre de motivation</a>
                </p>
            </main>

            <footer class="py-12 text-center text-gray-600">
                <p>&copy; {{ date('Y') }} Générateur de CV. Tous droits réservés.</p>
            </footer>
        </div>
        <footer class="container mx-auto px-4 pb-8 text-sm text-gray-500">
            e-CV · Techné, Ouagadougou · <a href="{{ route('donnees') }}" class="hover:underline">Données personnelles</a>
        </footer>
    </body>
</html>
