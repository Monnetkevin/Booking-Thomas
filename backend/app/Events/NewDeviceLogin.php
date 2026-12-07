<?php

namespace App\Events;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/** Un compte du back-office vient de se connecter depuis un appareil qu'il n'avait jamais utilisé. */
class NewDeviceLogin
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly ?string $userAgent,
        public readonly ?string $ip,
        public readonly CarbonImmutable $at,
    ) {}
}
