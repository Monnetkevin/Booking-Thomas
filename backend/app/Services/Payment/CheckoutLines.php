<?php

namespace App\Services\Payment;

use App\Models\Booking;
use App\Support\Money;
use App\Support\StayDates;

/**
 * Détail du prix pour la page de paiement, repris des lignes figées dans la réservation :
 * séjour, ménage, chaque option, taxe de séjour. Le prestataire refuse les lignes négatives :
 * la réduction est déduite des lignes qu'elle vise et nommée sous chacune. Si la somme des
 * lignes n'est pas le total de la réservation, une seule ligne porte ce total.
 */
class CheckoutLines
{
    /** @return list<CheckoutLine> */
    public function for(Booking $booking): array
    {
        $locale = $booking->locale;
        $name = trans_choice('payment.checkout.stay', $booking->nights(), [
            'apartment' => $booking->apartment->getTranslation('name', $locale),
            'count' => $booking->nights(),
        ], $locale);
        $description = __('payment.checkout.description', [
            'dates' => StayDates::range($booking->arrival, $booking->departure, $locale),
            'reference' => $booking->reference,
        ], $locale);

        /** @var list<array{type: string, label: string, amount: int, extra_id?: int|null}> $breakdown */
        $breakdown = $booking->price_breakdown['lines'] ?? [];
        $lines = [['name' => $name, 'amount' => 0, 'notes' => [$description], 'extra_id' => null]];
        $discount = null;
        foreach ($breakdown as $line) {
            match ($line['type']) {
                'accommodation' => $lines[0]['amount'] += $line['amount'],
                'discount' => $discount = $line,
                default => $lines[] = ['name' => $line['label'], 'amount' => $line['amount'], 'notes' => [], 'extra_id' => $line['extra_id'] ?? null],
            };
        }

        // Part de la réduction retirée de chaque ligne : sa part sur les options d'abord à
        // l'option du code, le reste au séjour, puis au ménage et aux lignes suivantes.
        $cuts = array_fill(0, count($lines), 0);
        $take = function (int $i, int $amount) use (&$cuts, $lines): int {
            $taken = max(0, min($amount, $lines[$i]['amount'] - $cuts[$i]));
            $cuts[$i] += $taken;

            return $taken;
        };
        if ($discount !== null) {
            $left = -$discount['amount'];
            $target = array_search($discount['extra_id'] ?? null, array_column($lines, 'extra_id'), true);
            if (is_int($target) && $target > 0) {
                $left -= $take($target, $booking->extras_discount_amount);
            }
            foreach (array_keys($lines) as $i) {
                $left -= $take($i, $left);
            }
        }

        $result = [];
        foreach ($lines as $i => $line) {
            $amount = $line['amount'] - $cuts[$i];
            if ($cuts[$i] > 0 && $discount !== null) {
                $line['notes'][] = $amount === 0
                    ? __('payment.checkout.free', ['label' => $discount['label']], $locale)
                    : __('payment.checkout.discounted', ['label' => $discount['label'], 'amount' => Money::format($cuts[$i], $locale)], $locale);
            }
            $result[] = new CheckoutLine($line['name'], $amount, implode(' · ', $line['notes']) ?: null);
        }

        if (array_sum(array_map(fn (CheckoutLine $line) => $line->amount, $result)) !== $booking->total_amount) {
            return [new CheckoutLine($name, $booking->total_amount, $description)];
        }

        return $result;
    }
}
