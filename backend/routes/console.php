<?php

use App\Exceptions\Users\AccountLockoutException;
use App\Exceptions\Users\SuperAdminExistsException;
use App\Jobs\SyncIcalFeed;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\IcalSyncLog;
use App\Models\Notification;
use App\Models\UserDevice;
use App\Repositories\Contracts\IcalFeedRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Apartment\ApartmentService;
use App\Services\Booking\BookingApprovalService;
use App\Services\Booking\BookingService;
use App\Services\Deposit\DepositChargeService;
use App\Services\Deposit\SavedCardService;
use App\Services\Housekeeping\HousekeepingNotifier;
use App\Services\Privacy\GuestPrivacyService;
use App\Services\Review\ReviewInvitationService;
use App\Services\Security\TwoFactor\TwoFactorService;
use App\Services\Users\UserService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Compte super admin (un seul) : uniquement depuis le serveur, il reçoit un lien pour choisir son mot
// de passe ; relancée avec son adresse, la commande lui renvoie un lien.
Artisan::command('users:create-superadmin {email} {--name=Super admin}', function (UserService $users, string $email) {
    $email = mb_strtolower(trim($email));
    // L'adresse du super admin existant est acceptée : la commande lui renvoie alors un lien.
    $validator = Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->whereNot('role', 'superadmin')]]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first('email'));

        return 1;
    }

    try {
        $users->createSuperAdmin((string) $this->option('name'), $email);
    } catch (SuperAdminExistsException|AccountLockoutException $exception) {
        // Autre super admin déjà créé, ou super admin désactivé (aucun lien envoyé).
        $this->error($exception->getMessage());

        return 1;
    }
    $this->info("Lien pour choisir le mot de passe du super admin envoyé à $email.");

    return 0;
})->purpose('Crée le compte super admin (un seul) ou lui renvoie un lien de mot de passe');

// Secours : efface la double authentification d'un compte (super admin bloqué, téléphone perdu).
Artisan::command('users:reset-two-factor {email}', function (UserRepositoryInterface $users, TwoFactorService $twoFactor, string $email) {
    $user = $users->findByEmail($email);
    if ($user === null) {
        $this->error("Aucun compte pour $email.");

        return 1;
    }
    $twoFactor->reset($user);
    $this->info("Double authentification réinitialisée pour $email : elle sera redemandée à la prochaine connexion.");

    return 0;
})->purpose('Réinitialise la double authentification d’un compte');

Artisan::command('apartments:geocode', function (ApartmentService $apartments) {
    $count = $apartments->geocodeMissing();
    $this->info("Calcul de position programmé pour $count logement(s).");
})->purpose('Calcule la position sur la carte des logements qui n’en ont pas encore');

Artisan::command('bookings:expire', function (BookingService $bookings, BookingApprovalService $approvals) {
    $count = $bookings->expireOverdue();
    $this->info("$count réservation(s) expirée(s).");
    $reminded = $approvals->remindDueApprovals();
    $declined = $approvals->declineOverdueApprovals();
    $this->info("$reminded rappel(s) de validation, $declined réservation(s) refusée(s) faute de réponse.");
})->purpose('Expire les réservations non payées à temps ; rappelle puis refuse les réservations restées sans validation');

Artisan::command('reviews:invite', function (ReviewInvitationService $reviews) {
    $completed = $reviews->completeDepartedStays();
    $invited = $reviews->sendDueInvitations();
    $this->info("$completed séjour(s) terminé(s), $invited invitation(s) à laisser un avis envoyée(s).");
})->purpose('Termine les séjours passés et invite les voyageurs partis la veille à laisser un avis');

Artisan::command('deposits:remove-cards', function (DepositChargeService $charges, SavedCardService $cards) {
    $charges->verifyAllUncertain();
    $this->info("{$cards->removeUnused()} carte(s) retirée(s) de Stripe.");
})->purpose('Vérifie les débits de caution restés sans réponse, puis retire de Stripe les cartes enregistrées pour la caution qui ne servent plus');

Artisan::command('privacy:anonymize', function (GuestPrivacyService $privacy) {
    $count = $privacy->anonymizeExpired(CarbonImmutable::now());
    $this->info("$count réservation(s) anonymisée(s) (départ il y a plus de ".GuestPrivacyService::KEEP_YEARS.' ans).');
})->purpose('Anonymise les voyageurs partis depuis plus de 3 ans (RGPD)');

Artisan::command('ical:sync', function (IcalFeedRepositoryInterface $feeds) {
    $importable = $feeds->importable();
    $importable->each(fn ($feed) => SyncIcalFeed::dispatch($feed));
    $this->info("Synchronisation programmée pour {$importable->count()} calendrier(s).");
})->purpose('Relit les calendriers des plateformes (Airbnb) de tous les logements');

Artisan::command('notifications:housekeeping-summary', function (HousekeepingNotifier $housekeeping) {
    $count = $housekeeping->sendDailySummaries(CarbonImmutable::now());
    $this->info("Récapitulatif du lendemain envoyé à $count compte(s) ménage.");
})->purpose('Envoie aux comptes ménage, à leur heure, les départs et arrivées du lendemain');

// Réservations Airbnb bloquées sur le site 15 minutes au plus après leur création.
// Verrou de 30 minutes (24 h par défaut) : un conteneur tué en pleine synchro ne la bloque pas.
Schedule::command('ical:sync')->everyFifteenMinutes()->withoutOverlapping(30);

// Journal des synchronisations conservé 30 jours, notifications lues 90 jours, journal d'audit
// et messages de contact un an.
Schedule::command('model:prune', ['--model' => [IcalSyncLog::class, Notification::class, AuditLog::class, ContactMessage::class, UserDevice::class]])->daily();

// RGPD : voyageurs partis depuis plus de 3 ans anonymisés, le 1er de chaque mois.
Schedule::command('privacy:anonymize')->monthlyOn(1, '03:00');

// Cartes enregistrées pour la caution : retirées de Stripe dès qu'elles ne servent plus.
Schedule::command('deposits:remove-cards')->dailyAt('04:00')->withoutOverlapping(30);

// Récapitulatif du ménage : chaque heure pile, aux comptes dont c'est l'heure choisie.
Schedule::command('notifications:housekeeping-summary')->hourly();

// Paiement non finalisé dans les 40 minutes : réservation expirée dans la minute qui suit.
// Verrou de 5 minutes (24 h par défaut) : un conteneur tué en cours ne bloque pas les expirations.
Schedule::command('bookings:expire')->everyMinute()->withoutOverlapping(5);

// Séjours terminés et invitations à laisser un avis, le lendemain du départ.
Schedule::command('reviews:invite')->dailyAt('10:00')->withoutOverlapping(30);
