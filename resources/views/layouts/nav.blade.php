<nav class="bg-white shadow">
    <div class="container mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ url('/') }}" class="text-xl font-bold text-gray-800">e-CV</a>

        <div class="flex flex-wrap items-center gap-4 text-sm">
            @auth
                @if (auth()->user()->isStaff())
                    <a href="{{ route('clients.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Clients</a>
                    <a href="{{ route('clients.create') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Nouveau client</a>
                    <a href="{{ route('demandes.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Demandes</a>
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('admin.modeles.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Modèles</a>
                        <a href="{{ route('admin.tarifs.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Tarifs</a>
                        <a href="{{ route('admin.staff.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Comptes du secrétariat</a>
                    @endif
                @else
                    <a href="{{ route('dashboard') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Mes documents</a>
                    <a href="{{ route('fiche.edit') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Ma fiche</a>
                    <a href="{{ route('modeles.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Nouvelle demande</a>
                @endif

                <span class="text-gray-500">{{ auth()->user()->name }} · {{ auth()->user()->roleLabel() }}</span>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="text-red-600 hover:text-red-800 font-semibold">Se déconnecter</button>
                </form>
            @else
                <a href="{{ route('modeles.index') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Modèles</a>
                <a href="{{ route('login') }}" class="text-gray-700 hover:text-blue-600 font-semibold">Se connecter</a>
                <a href="{{ route('register') }}" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Créer un compte</a>
            @endauth
        </div>
    </div>
</nav>
