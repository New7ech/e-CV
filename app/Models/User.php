<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_CLIENT = 'client';

    public const ROLE_SECRETARIAT = 'secretariat';

    public const ROLE_ADMIN = 'admin';

    public const ROLES = [self::ROLE_CLIENT, self::ROLE_SECRETARIAT, self::ROLE_ADMIN];

    /**
     * The attributes that are mass assignable.
     *
     * Le rôle n'en fait volontairement pas partie : il est toujours fixé
     * explicitement par le code, jamais à partir d'un formulaire.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'telephone',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * La fiche client liée à ce compte (seulement pour un client).
     */
    public function client()
    {
        return $this->hasOne(Client::class);
    }

    /**
     * La fiche du client, créée à partir du compte si elle n'existe pas encore.
     */
    public function ownClient(): Client
    {
        return $this->client ?? $this->client()->create([
            'nom' => $this->name,
            'email' => $this->email,
            'telephone' => $this->telephone,
        ]);
    }

    public function isClient(): bool
    {
        return $this->role === self::ROLE_CLIENT;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Secrétariat ou administrateur : les personnes de Techné.
     */
    public function isStaff(): bool
    {
        return in_array($this->role, [self::ROLE_SECRETARIAT, self::ROLE_ADMIN], true);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN => 'Administrateur',
            self::ROLE_SECRETARIAT => 'Secrétariat',
            default => 'Client',
        };
    }
}
