<?php

namespace App\Listeners;

use App\Enums\UserRole;
use App\Events\NewDeviceLogin;
use App\Mail\NewDeviceLoginMail;
use App\Notifications\Security\HousekeepingNewDeviceNotification;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\Mail;

/** E-mail au titulaire du compte ; pour un compte ménage, l'administrateur est aussi notifié. */
class AlertNewDeviceLogin
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function handle(NewDeviceLogin $event): void
    {
        Mail::to($event->user->email, $event->user->name)->queue(new NewDeviceLoginMail($event->user, $event->userAgent, $event->ip, $event->at));

        if ($event->user->role === UserRole::Housekeeping) {
            $this->notifications->dispatch(new HousekeepingNewDeviceNotification($event->user, $event->userAgent, $event->ip));
        }
    }
}
