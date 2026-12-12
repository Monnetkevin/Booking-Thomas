<?php

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Booking\RefundCalculator;
use Carbon\CarbonImmutable;

/** Réservation en mémoire, au barème modéré : 100 % jusqu'à 5 jours avant l'arrivée, puis 50 %. */
function refundBooking(array $attributes = [], array $payments = []): Booking
{
    $booking = new Booking([
        'arrival' => '2026-12-20', 'departure' => '2026-12-23',
        'accommodation_amount' => 33333, 'cleaning_fee' => 4000, 'extras_amount' => 0, 'tourist_tax' => 600,
        'discount_amount' => 0, 'extras_discount_amount' => 0,
        'cancellation_policy' => ['policy' => 'moderate', 'tiers' => [
            ['days_before' => 0, 'refund_percent' => 50],
            ['days_before' => 5, 'refund_percent' => 100],
        ]],
        ...$attributes,
    ]);
    $booking->setRelation('payments', collect($payments)->map(fn (array $payment) => new Payment($payment)));

    return $booking;
}

it('applique le palier atteint, pile au seuil compris', function (string $today, int $days, int $percent, int $refund) {
    $proposal = (new RefundCalculator)->propose(refundBooking(), CarbonImmutable::parse($today));

    expect($proposal->toArray())->toMatchArray(['days_before_arrival' => $days, 'percent' => $percent, 'by_policy' => $refund]);
})->with([
    '10 jours avant : 100 %' => ['2026-12-10 09:00', 10, 100, 33333 + 4000 + 600],
    'pile 5 jours avant : 100 %' => ['2026-12-15 23:59', 5, 100, 33333 + 4000 + 600],
    '4 jours avant : 50 %, arrondi au centime' => ['2026-12-16 08:00', 4, 50, 16667 + 4000 + 600],
    'le jour de l’arrivée : 50 %' => ['2026-12-20 18:00', 0, 50, 16667 + 4000 + 600],
    'séjour commencé : rien selon le barème' => ['2026-12-21 10:00', -1, 0, 0],
]);

it('ne rend pas le ménage couvert par une réduction plus grande que l’hébergement', function () {
    // 350 € de réduction sur 333,33 € d'hébergement : 16,67 € pris sur le ménage, jamais payés.
    // Rendu : 0 d'hébergement + 23,33 € de ménage + la taxe de séjour.
    $booking = refundBooking(['discount_amount' => 35000]);

    expect((new RefundCalculator)->propose($booking, CarbonImmutable::parse('2026-12-01'))->byPolicy)->toBe(2333 + 600);
});

it('compte l’encaissé : paiements réussis moins remboursements réussis', function () {
    $booking = refundBooking(payments: [
        ['type' => PaymentType::Payment, 'amount' => 37933, 'status' => PaymentStatus::Succeeded],
        ['type' => PaymentType::Payment, 'amount' => 37933, 'status' => PaymentStatus::Failed],
        ['type' => PaymentType::Refund, 'amount' => 5000, 'status' => PaymentStatus::Succeeded],
    ]);

    expect((new RefundCalculator)->propose($booking, CarbonImmutable::parse('2026-12-01'))->refundable->paid)->toBe(32933);
});
