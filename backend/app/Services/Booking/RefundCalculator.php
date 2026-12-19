<?php

namespace App\Services\Booking;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * Montant à rembourser si l'on annule aujourd'hui, d'après le barème copié dans la
 * réservation à sa création : premier palier dont le délai est atteint (« jusqu'à N jours
 * avant l'arrivée → X % »). Séjour commencé : rien selon le barème.
 */
class RefundCalculator
{
    public function propose(Booking $booking, CarbonImmutable $today): RefundProposal
    {
        $days = (int) $today->startOfDay()->diffInDays($booking->arrival, false);
        $tiers = $booking->cancellation_policy['tiers'];
        usort($tiers, fn (array $a, array $b) => $b['days_before'] <=> $a['days_before']);

        $percent = 0;
        if ($days >= 0) {
            foreach ($tiers as $tier) {
                if ($days >= $tier['days_before']) {
                    $percent = $tier['refund_percent'];
                    break;
                }
            }
        }

        // La réduction se partage entre les options (part figée à la réservation) et le séjour :
        // celle du séjour porte d'abord sur l'hébergement, puis sur le ménage. Un ménage remisé,
        // jamais payé, n'est pas rendu.
        $stayDiscount = $booking->discount_amount - $booking->extras_discount_amount;
        $stayPart = max(0, $booking->accommodation_amount - $stayDiscount)
            + max(0, $booking->extras_amount - $booking->extras_discount_amount);
        $cleaning = max(0, $booking->cleaning_fee - max(0, $stayDiscount - $booking->accommodation_amount));
        $byPolicy = $days >= 0
            ? (int) round($stayPart * $percent / 100) + $cleaning + $booking->tourist_tax
            : 0;

        return new RefundProposal($days, $percent, $byPolicy, $this->refundable($booking));
    }

    /**
     * Ce qui peut encore être rendu (paiements chargés) : l'encaissé net, et sur la carte (un
     * seul débit par réservation, à la validation) ce qui reste de son débit, au plus l'encaissé.
     */
    public function refundable(Booking $booking): Refundable
    {
        $paid = max(0, $this->paid($booking));
        $card = $booking->payments->first(fn (Payment $payment) => $payment->type === PaymentType::Payment
            && $payment->status === PaymentStatus::Succeeded && $payment->stripe_payment_intent_id !== null);
        if ($card === null) {
            return new Refundable($paid);
        }
        $cardRefunded = (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::Refund && $payment->status === PaymentStatus::Succeeded && $payment->stripe_payment_intent_id !== null)
            ->sum('amount');

        return new Refundable($paid, $card->stripe_payment_intent_id, min($paid, max(0, $card->amount - $cardRefunded)));
    }

    /** Remboursé : remboursements réussis (paiements chargés). */
    public function refunded(Booking $booking): int
    {
        return (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::Refund && $payment->status === PaymentStatus::Succeeded)
            ->sum('amount');
    }

    /** Encaissé du séjour : paiements réussis moins remboursements réussis, sans la caution (paiements chargés). */
    private function paid(Booking $booking): int
    {
        return (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->status === PaymentStatus::Succeeded)
            ->sum(fn (Payment $payment) => match ($payment->type) {
                PaymentType::Payment => $payment->amount,
                PaymentType::Refund => -$payment->amount,
                default => 0,
            });
    }
}
