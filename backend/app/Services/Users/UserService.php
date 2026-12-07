<?php

namespace App\Services\Users;

use App\Enums\AuditAction;
use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Exceptions\Users\AccountLockoutException;
use App\Exceptions\Users\SuperAdminExistsException;
use App\Mail\AccountPasswordLink;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Security\DeviceService;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Comptes du back-office : un compte est créé par invitation (lien pour choisir son mot de
 * passe, valable 24 h), activé ou désactivé par le rôle qui le gère (l'admin pour le ménage,
 * le super admin pour les admins), qui peut aussi envoyer un lien de réinitialisation. Le mot
 * de passe n'est jamais choisi ni vu par celui qui gère le compte.
 */
class UserService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly PasswordBrokerFactory $brokers,
        private readonly Mailer $mailer,
        private readonly AuditLogger $audit,
        private readonly NotificationRepositoryInterface $notifications,
        private readonly DeviceService $devices,
    ) {}

    /**
     * Comptes que cet utilisateur voit : le ménage pour l'admin ; les admins et le ménage pour le
     * super admin (il ne gère que les admins, mais réinitialise la double authentification de tous).
     *
     * @return Collection<int, User>
     */
    public function list(User $actor): Collection
    {
        return $this->users->byRoles($actor->role->visibleRoles());
    }

    /** Nouveau compte, actif, sans mot de passe utilisable avant l'invitation. */
    public function invite(string $name, string $email, UserRole $role): User
    {
        $user = $this->users->create([
            'name' => $name,
            'email' => $email,
            'password' => Str::password(40),
            'role' => $role,
            'is_active' => true,
        ]);
        $this->sendPasswordLink($user, invitation: true);
        // Ni nom ni e-mail dans le journal (conservé un an) : le compte visé suffit.
        $this->audit->record(AuditAction::UserInvited, $user, after: ['role' => $user->role->value]);

        return $user;
    }

    /**
     * Compte super admin, créé uniquement en ligne de commande sur le serveur : il reçoit un
     * lien pour choisir son mot de passe. Un seul compte (index unique en base). Relancée avec
     * l'adresse du super admin existant, elle lui renvoie un lien (invitation expirée, mot de
     * passe perdu) : aucun autre rôle ne gère ce compte.
     *
     * @throws SuperAdminExistsException un autre super admin existe déjà, actif ou non
     */
    public function createSuperAdmin(string $name, string $email): User
    {
        $existing = $this->users->findByEmail($email);
        if ($existing?->role === UserRole::SuperAdmin) {
            $this->sendPasswordReset($existing);

            return $existing;
        }
        if ($this->users->existsWithRole(UserRole::SuperAdmin)) {
            throw new SuperAdminExistsException;
        }

        return $this->invite($name, $email, UserRole::SuperAdmin);
    }

    /**
     * Les droits (rôle visé, jamais son propre compte) sont vérifiés par {@see UserPolicy}
     * et le rôle attribué par la validation : le super admin peut désactiver le seul admin et le
     * réactiver ensuite, personne ne reste bloqué.
     *
     * @param  array{name?: string, is_active?: bool, role?: UserRole}  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $before = array_intersect_key(['name' => $user->name, 'is_active' => $user->is_active, 'role' => $user->role->value], $data);
            $after = array_map(fn (mixed $value) => $value instanceof UserRole ? $value->value : $value, $data);
            $roleChanged = isset($data['role']) && $data['role'] !== $user->role;
            $user = $this->users->update($user, $data);
            if ($roleChanged) {
                // Les notifications reçues sous l'ancien rôle ne restent pas visibles : un compte
                // passé au ménage ne doit jamais voir noms, coordonnées ou montants.
                $types = NotificationType::for($user->role);
                $this->notifications->deleteOtherTypes($user, $types);
                $this->users->update($user, ['notification_preferences' => null]);
            }
            if ($before !== $after) {
                $this->audit->record(AuditAction::UserUpdated, $user, $before, $after);
            }

            return $user;
        });
    }

    /**
     * @throws AccountLockoutException compte désactivé (le lien serait refusé)
     */
    public function sendPasswordReset(User $user): void
    {
        if (! $user->is_active) {
            throw AccountLockoutException::inactive();
        }
        $this->sendPasswordLink($user, invitation: false);
        $this->audit->record(AuditAction::UserPasswordLinkSent, $user);
    }

    /**
     * Mot de passe choisi depuis le lien reçu par e-mail. Le lien ne sert qu'une fois.
     *
     * @throws ValidationException lien inconnu, expiré ou déjà utilisé, ou compte désactivé
     */
    public function resetPassword(string $email, string $token, string $password): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || ! $user->is_active || ! $this->broker()->tokenExists($user, $token)) {
            throw ValidationException::withMessages(['token' => __('users.password.invalid_link', [], 'fr')]);
        }

        // Nouveau mot de passe : les sessions ouvertes sont fermées à leur prochaine requête
        // (AuthenticateSession de Sanctum) et les cookies « se souvenir de moi » ne valent plus.
        // Les appareils perdent leur confiance (double authentification) mais restent connus : pas d'alerte.
        $this->users->updatePassword($user, $password);
        $this->devices->revokeTrust($user);
        $this->broker()->deleteToken($user);
    }

    private function sendPasswordLink(User $user, bool $invitation): void
    {
        $token = $this->broker()->createToken($user);
        $this->mailer->to($user)->queue(new AccountPasswordLink($user, $token, $invitation));
    }

    private function broker(): PasswordBroker
    {
        /** @var PasswordBroker */
        return $this->brokers->broker();
    }
}
