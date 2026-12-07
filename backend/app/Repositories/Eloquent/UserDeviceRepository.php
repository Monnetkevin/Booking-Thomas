<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Models\UserDevice;
use App\Repositories\Contracts\UserDeviceRepositoryInterface;

class UserDeviceRepository implements UserDeviceRepositoryInterface
{
    public function find(User $user, string $tokenHash): ?UserDevice
    {
        return UserDevice::query()->where('user_id', $user->id)->where('token_hash', $tokenHash)->first();
    }

    public function create(array $attributes): UserDevice
    {
        return UserDevice::query()->create($attributes);
    }

    public function update(UserDevice $device, array $attributes): void
    {
        $device->forceFill($attributes)->save();
    }

    public function rehash(string $fromHash, string $toHash): void
    {
        UserDevice::query()->where('token_hash', $fromHash)->update(['token_hash' => $toHash]);
    }

    public function revokeTrust(User $user): void
    {
        UserDevice::query()->where('user_id', $user->id)->update(['trusted_until' => null]);
    }
}
