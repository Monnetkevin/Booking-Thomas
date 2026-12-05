<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property string $email
 * @property UserRole $role
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property array<string, mixed>|null $notification_preferences e-mail par type, récapitulatif du ménage
 * @property string|null $two_factor_secret secret TOTP (chiffré), présent dès le début de l'activation
 * @property list<string>|null $two_factor_recovery_codes codes de secours restants (chiffrés)
 * @property Carbon|null $two_factor_confirmed_at double authentification active depuis
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'notification_preferences'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'notification_preferences' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * E-mails enregistrés en minuscules : la connexion ne dépend pas de la casse.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtolower(trim($value)));
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** Administrateur dont le compte est actif : seul autorisé à gérer le site. */
    public function isActiveAdmin(): bool
    {
        return $this->is_active && $this->isAdmin();
    }

    /** Super admin dont le compte est actif : seul autorisé à gérer les admins et la sécurité. */
    public function isActiveSuperAdmin(): bool
    {
        return $this->is_active && $this->role === UserRole::SuperAdmin;
    }

    /** Compte actif dont le rôle gère celui du compte visé ({@see UserRole::manageableRoles()}). */
    public function canManage(User $account): bool
    {
        return $this->is_active && in_array($account->role, $this->role->manageableRoles(), true);
    }

    /** Double authentification activée (premier code confirmé). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Rôle qui exige la double authentification, pas encore activée : seul l'écran d'activation lui est ouvert. */
    public function needsTwoFactorSetup(): bool
    {
        return $this->role->requiresTwoFactor() && ! $this->hasTwoFactor();
    }

    public function isHousekeeping(): bool
    {
        return $this->role === UserRole::Housekeeping;
    }

    /**
     * Notifications du back-office (modèle propre au site : niveau, regroupement, purge).
     *
     * @return MorphMany<Notification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }
}
