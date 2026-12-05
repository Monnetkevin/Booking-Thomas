<?php

namespace App\Notifications\Security;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\BackOfficeNotification;
use App\Support\UserAgent;

/** Compte ménage connecté depuis un appareil inconnu : l'administrateur en est informé. */
class HousekeepingNewDeviceNotification extends BackOfficeNotification
{
    public function __construct(
        public readonly User $account,
        public readonly ?string $userAgent,
        public readonly ?string $ip,
    ) {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::NewDeviceLogin;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Info;
    }

    public function title(): string
    {
        return __('notifications.new_device_login.title', ['name' => $this->account->name], 'fr');
    }

    public function body(): string
    {
        return __('notifications.new_device_login.body', ['device' => UserAgent::describe($this->userAgent), 'ip' => $this->ip ?? '?'], 'fr');
    }

    public function link(): string
    {
        return '/admin/utilisateurs';
    }
}
