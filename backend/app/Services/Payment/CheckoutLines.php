<?php

namespace App\Services\Payment;

use App\Models\Booking;
use App\Support\Money;

/**
 * Détail du prix pour la page de paiement, repris des lignes figées dans la réservation :
 * séjour, ménage, chaque option, taxe de séjour. La réduction est déduite de la ligne qu'elle
 * vise, et nommée dessous : sa part sur les options de l'option du code, le reste du séjour.
 * Le prestataire refuse les lignes négatives : si une ligne le devient, ou si la somme des
 * lignes n'est pas le total de la réservation, une seule ligne porte ce total.
 */
class CheckoutLines
{
    /**
     * @param  string  $description  dates du séjour et référence, sous la ligne du séjour
     * @return list<CheckoutLine>
     */
    public function for(Booking $booking, string $description): array
    {
        $locale = $booking->locale;
        $name = trans_choice('payment.checkout.stay', $booking->nights(), [
            'apartment' => $booking->apartment->getTranslation('name', $locale),
            'count' => $booking->nights(),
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

        // Part de la réduction retirée de chaque ligne (0 : la ligne du séjour).
        $cuts = array_fill(0, count($lines), 0);
        if ($discount !== null) {
            $target = array_search($discount['extra_id'] ?? null, array_column($lines, 'extra_id'), true);
            $target = is_int($target) && $target > 0 ? $target : 0;
            $onExtra = $target > 0 ? $booking->extras_discount_amount : 0;
            $cuts[$target] += $onExtra;
            $cuts[0] += -$discount['amount'] - $onExtra;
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

        $amounts = array_map(fn (CheckoutLine $line) => $line->amount, $result);
        if (min($amounts) < 0 || array_sum($amounts) !== $booking->total_amount) {
            return [new CheckoutLine($name, $booking->total_amount, $description)];
        }

        return $result;
    }
}
