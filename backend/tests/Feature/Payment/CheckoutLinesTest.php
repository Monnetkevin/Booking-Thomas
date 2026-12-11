<?php

use App\Models\Booking;
use App\Services\Payment\CheckoutLines;
use App\Support\Money;

/** @param  list<array<string, mixed>>  $lines */
function checkoutLines(array $lines, int $total, int $discount = 0, int $extrasDiscount = 0): array
{
    $booking = Booking::factory()->create([
        'arrival' => '2026-12-18', 'departure' => '2026-12-22',
        'total_amount' => $total, 'discount_amount' => $discount, 'extras_discount_amount' => $extrasDiscount,
        'price_breakdown' => ['lines' => $lines],
    ]);
    $booking->apartment->setTranslation('name', 'fr', 'Le Loft')->save();

    return array_map(fn ($line) => [$line->name, $line->amount, $line->description], app(CheckoutLines::class)->for($booking, 'ven. 18 déc. 2026 → mar. 22 déc. 2026 · réservation BT-LIGNES01'));
}

it('détaille le séjour, le ménage, chaque option et la taxe de séjour', function () {
    expect(checkoutLines([
        ['type' => 'accommodation', 'label' => '2 nuits × 95 €', 'amount' => 19000],
        ['type' => 'accommodation', 'label' => '2 nuits × 110 €', 'amount' => 22000],
        ['type' => 'cleaning', 'label' => 'Frais de ménage', 'amount' => 4000],
        ['type' => 'extra', 'extra_id' => 7, 'label' => '2 × Petit-déjeuner', 'amount' => 2400],
        ['type' => 'tourist_tax', 'label' => 'Taxe de séjour', 'amount' => 660],
    ], 48060))->toBe([
        ['Le Loft · 4 nuits', 41000, 'ven. 18 déc. 2026 → mar. 22 déc. 2026 · réservation BT-LIGNES01'],
        ['Frais de ménage', 4000, null],
        ['2 × Petit-déjeuner', 2400, null],
        ['Taxe de séjour', 660, null],
    ]);
});

it('déduit la réduction des lignes qu’elle vise : l’option offerte, le reste du séjour', function () {
    $lines = checkoutLines([
        ['type' => 'accommodation', 'label' => '4 nuits', 'amount' => 40000],
        ['type' => 'cleaning', 'label' => 'Frais de ménage', 'amount' => 4000],
        ['type' => 'extra', 'extra_id' => 3, 'label' => 'Petit-déjeuner', 'amount' => 2400],
        ['type' => 'extra', 'extra_id' => 9, 'label' => 'Champagne', 'amount' => 4500],
        ['type' => 'discount', 'extra_id' => 9, 'label' => 'Code LOFT4', 'amount' => -8500],
    ], 42400, 8500, 4500);

    expect(array_column($lines, 1))->toBe([36000, 4000, 2400, 0])
        ->and($lines[0][2])->toEndWith('· Code LOFT4 : − '.Money::format(4000))
        ->and($lines[3][2])->toBe('Offert (Code LOFT4)')
        ->and($lines[2][2])->toBeNull();
});

it('garde une seule ligne au total si le détail ne tombe pas juste', function () {
    $single = fn (int $total) => [['Le Loft · 4 nuits', $total, 'ven. 18 déc. 2026 → mar. 22 déc. 2026 · réservation BT-LIGNES01']];

    expect(checkoutLines([
        ['type' => 'agreed', 'label' => 'Prix convenu', 'amount' => 30000],
    ], 31000))->toBe($single(31000))
        // Réduction plus grande que l'hébergement (elle porte aussi sur le ménage) : pas de ligne négative.
        ->and(checkoutLines([
            ['type' => 'accommodation', 'label' => '4 nuits', 'amount' => 10000],
            ['type' => 'cleaning', 'label' => 'Frais de ménage', 'amount' => 4000],
            ['type' => 'discount', 'label' => 'Code AMI', 'amount' => -12000],
        ], 2000, 12000))->toBe($single(2000));
});
