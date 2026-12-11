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

        return new RefundProposal($days, $percent, $byPolicy, $this->paid($booking), $this->cardPayment($booking), $this->cardRemaining($booking));
    }

    /** Paiement débité sur la carte (Stripe), le dernier s'il y en a plusieurs : c'est sur lui que le remboursement est rendu. */
    public function cardPayment(Booking $booking): ?string
    {
        return $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::Payment
                && $payment->status === PaymentStatus::Succeeded
                && $payment->stripe_payment_intent_id !== null)
            ->sortByDesc('id')
            ->first()?->stripe_payment_intent_id;
    }

    /**
     * Ce qui reste du débit de la carte (paiements chargés) : seul montant que Stripe peut encore
     * rendre ; 0 sans paiement par carte.
     */
    public function cardRemaining(Booking $booking): int
    {
        $card = $this->cardPayment($booking);
        $amount = fn (PaymentType $type) => (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === $type && $payment->status === PaymentStatus::Succeeded && $payment->stripe_payment_intent_id === $card)
            ->sum('amount');

        return $card === null ? 0 : max(0, $amount(PaymentType::Payment) - $amount(PaymentType::Refund));
    }

    /** Remboursé : remboursements réussis (paiements chargés). */
    public function refunded(Booking $booking): int
    {
        return (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::Refund && $payment->status === PaymentStatus::Succeeded)
            ->sum('amount');
    }

    /** Encaissé : paiements réussis moins remboursements réussis (paiements chargés). */
    public function paid(Booking $booking): int
    {
        return (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->status === PaymentStatus::Succeeded)
            ->sum(fn (Payment $payment) => $payment->type === PaymentType::Refund ? -$payment->amount : $payment->amount);
    }
}
