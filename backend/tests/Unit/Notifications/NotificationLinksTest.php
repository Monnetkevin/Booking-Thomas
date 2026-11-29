<?php

use App\Models\Apartment;
use App\Models\Booking;
use App\Notifications\Host\BookingConfirmedNotification;
use App\Notifications\Host\IcalConflictNotification;
use App\Notifications\Housekeeping\DailySummaryNotification;
use App\Notifications\Housekeeping\StayChangedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/*
 * Lien suivi au clic sur une notification de l'admin : la page de l'élément concerné,
 * pas une page générique (tableau de bord, liste des notifications).
 */

it('ouvre la réservation confirmée', function () {
    $booking = (new Booking)->forceFill(['reference' => 'BT-2026-0042']);

    expect((new BookingConfirmedNotification($booking))->link())->toBe('/admin/reservations/BT-2026-0042');
});

it('ouvre le planning à la date du conflit de calendrier', function () {
    $block = memoryBlock(1, '2026-12-18', '2026-12-21')
        ->setRelation('apartment', (new Apartment)->forceFill(['id' => 1])->setTranslation('name', 'fr', 'Le Cocon'));

    expect((new IcalConflictNotification($block, new Collection))->link())->toBe('/admin/planning?date=2026-12-18');
});

it('ouvre le planning du ménage pour le récapitulatif et les séjours modifiés', function () {
    $stayChanged = (new ReflectionClass(StayChangedNotification::class))->newInstanceWithoutConstructor();

    expect((new DailySummaryNotification(CarbonImmutable::parse('2026-12-18'), []))->link())->toBe('/admin/menage')
        ->and($stayChanged->link())->toBe('/admin/menage');
});
