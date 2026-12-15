<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;

/**
 * Gestion des comptes du secrétariat, réservée à l'administrateur.
 */
class StaffController extends Controller
{
    public function index()
    {
        return view('admin.staff', [
            'staff' => User::whereIn('role', [User::ROLE_SECRETARIAT, User::ROLE_ADMIN])
                ->orderBy('role')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'telephone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = new User($data);
        $user->role = User::ROLE_SECRETARIAT;
        $user->save();

        return redirect()->route('admin.staff.index')
            ->with('status', 'Compte secrétariat créé pour '.$user->name.'.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->role !== User::ROLE_SECRETARIAT) {
            abort(403, 'Seuls les comptes du secrétariat peuvent être supprimés ici.');
        }

        $user->delete();

        return redirect()->route('admin.staff.index')
            ->with('status', 'Compte de '.$user->name.' supprimé.');
    }
}
