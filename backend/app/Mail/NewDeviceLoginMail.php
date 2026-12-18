<?php

namespace App\Mail;

use App\Models\User;
use App\Support\UserAgent;
use Carbon\CarbonImmutable;

/** Alerte au titulaire du compte : connexion depuis un appareil inconnu (date, IP, navigateur). */
class NewDeviceLoginMail extends TransactionalMail
{
    public function __construct(
        public readonly User $user,
        public readonly ?string $userAgent,
        public readonly ?string $ip,
        public readonly CarbonImmutable $at,
    ) {
        $this->prepare('fr');
    }

    protected function markdownView(): string
    {
        return 'mail.new-device-login';
    }

    protected function subjectLine(): string
    {
        return __('security.new_device.subject');
    }

    protected function reason(): string
    {
        return __('security.new_device.reason');
    }

    protected function viewData(): array
    {
        return [
            'name' => $this->user->name,
            'date' => $this->at->timezone((string) config('app.timezone'))->locale('fr')->isoFormat('dddd D MMMM YYYY [à] HH:mm'),
            'device' => UserAgent::describe($this->userAgent),
            'ip' => $this->ip ?? '?',
        ];
    }
}
