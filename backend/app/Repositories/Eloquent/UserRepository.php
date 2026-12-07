<?php

namespace App\Repositories\Eloquent;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class UserRepository implements UserRepositoryInterface
{
    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', mb_strtolower(trim($email)))->first();
    }

    public function find(int $id): ?User
    {
        return User::query()->find($id);
    }

    public function byRoles(array $roles): Collection
    {
        return User::query()->whereIn('role', array_map(fn (UserRole $role) => $role->value, $roles))->orderBy('name')->get()
            ->sortBy(fn (User $user) => array_search($user->role, $roles, true))->values();
    }

    public function activeByRole(UserRole $role): Collection
    {
        return User::query()->where('role', $role->value)->where('is_active', true)->get();
    }

    public function activeByRoles(array $roles): Collection
    {
        return User::query()->whereIn('role', array_map(fn (UserRole $role) => $role->value, $roles))->where('is_active', true)->get();
    }

    public function existsWithRole(UserRole $role): bool
    {
        return User::query()->where('role', $role->value)->exists();
    }

    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function update(User $user, array $attributes): User
    {
        $user->update($attributes);

        return $user;
    }

    public function updateTwoFactor(User $user, array $attributes): User
    {
        $user->forceFill(array_intersect_key($attributes, array_flip(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'remember_token'])))->save();

        return $user;
    }

    public function touchLastLogin(User $user): void
    {
        $user->timestamps = false;
        $user->forceFill(['last_login_at' => now()])->save();
        $user->timestamps = true;
    }

    public function updatePassword(User $user, string $password): User
    {
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        return $user;
    }
}
