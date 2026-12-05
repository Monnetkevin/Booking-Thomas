<?php

namespace App\Repositories\Eloquent;

use App\Models\TrustedDevice;
use App\Models\User;
use App\Repositories\Contracts\TrustedDeviceRepositoryInterface;

class TrustedDeviceRepository implements TrustedDeviceRepositoryInterface
{
    public function create(array $attributes): TrustedDevice
    {
        return TrustedDevice::query()->create($attributes);
    }

    public function findValid(User $user, string $tokenHash): ?TrustedDevice
    {
        return TrustedDevice::query()
            ->where('user_id', $user->id)
            ->where('token_hash', $tokenHash)
            ->where('expires_at', '>', now())
            ->first();
    }

    public function touch(TrustedDevice $device): void
    {
        $device->forceFill(['last_used_at' => now()])->save();
    }

    public function deleteForUser(User $user): void
    {
        TrustedDevice::query()->where('user_id', $user->id)->delete();
    }
}
