@auth
    @if (auth()->user()->isStaff())
        <a href="{{ route('dashboard') }}" class="{{ $lien }}">Tableau de bord</a>
        <a href="{{ route('clients.index') }}" class="{{ $lien }}">Clients</a>
        <a href="{{ route('clients.create') }}" class="{{ $lien }}">Nouveau client</a>
        <a href="{{ route('demandes.index') }}" class="{{ $lien }}">Demandes</a>
        @if (auth()->user()->isAdmin())
            <a href="{{ route('admin.modeles.index') }}" class="{{ $lien }}">Modèles</a>
            <a href="{{ route('admin.tarifs.index') }}" class="{{ $lien }}">Tarifs</a>
            <a href="{{ route('admin.staff.index') }}" class="{{ $lien }}">Comptes du secrétariat</a>
        @endif
    @else
        <a href="{{ route('dashboard') }}" class="{{ $lien }}">Mes documents</a>
        <a href="{{ route('fiche.edit') }}" class="{{ $lien }}">Ma fiche</a>
        <a href="{{ route('modeles.index') }}" class="{{ $lien }}">Nouvelle demande</a>
    @endif

    <a href="{{ route('compte.show') }}" class="{{ $lien }}">Mon compte <span class="font-normal @hasSection('sombre') text-zinc-500 @else text-gray-500 @endif">({{ auth()->user()->name }} · {{ auth()->user()->roleLabel() }})</span></a>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="block py-2 md:py-0 @hasSection('sombre') text-rose-400 hover:text-rose-300 @else text-red-600 hover:text-red-800 @endif font-semibold">Se déconnecter</button>
    </form>
@else
    <a href="{{ route('modeles.index') }}" class="{{ $lien }}">Modèles</a>
    <a href="{{ route('login') }}" class="{{ $lien }}">Se connecter</a>
    <a href="{{ route('register') }}" class="inline-block mt-2 md:mt-0 bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Créer un compte</a>
@endauth
