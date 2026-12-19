<?php

namespace App\Services\Deposit;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Exceptions\Deposit\DepositExceededException;
use App\Exceptions\Deposit\DepositNotChargeableException;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * État de la caution d'une réservation (paiements chargés) : ce qui a été débité, ce qui peut
 * l'être encore, et jusqu'à quand. Débit possible du jour d'arrivée au dernier jour du délai
 * après le départ, inclus, sur la carte enregistrée.
 */
final readonly class Deposit
{
    private function __construct(
        /** Montant accepté par le voyageur, en centimes : plafond de tous les débits. */
        public int $amount,
        /** Débité, remboursements déduits. */
        public int $charged,
        public CarbonImmutable $opensOn,
        public CarbonImmutable $deadline,
        private bool $stayConfirmed,
        private bool $paid,
        private bool $hasCard,
        /** Lien de paiement actif : un seul débit à la fois. */
        private bool $linkPending,
        /** Tout débit en attente, sur la carte ou par lien. */
        private bool $chargePending,
        private CarbonImmutable $today,
    ) {}

    public static function of(Booking $booking, CarbonImmutable $today): self
    {
        $charged = $booking->payments
            ->filter(fn (Payment $payment) => $payment->status === PaymentStatus::Succeeded)
            ->sum(fn (Payment $payment) => match ($payment->type) {
                PaymentType::Deposit => $payment->amount,
                PaymentType::DepositRefund => -$payment->amount,
                default => 0,
            });

        return new self(
            amount: $booking->deposit_amount,
            charged: (int) $charged,
            opensOn: $booking->arrival,
            deadline: $booking->departure->addDays(DepositTerms::CLAIM_DAYS),
            stayConfirmed: $booking->anonymized_at === null && in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true),
            paid: in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed, BookingStatus::Cancelled, BookingStatus::Declined], true),
            hasCard: $booking->stripe_customer_id !== null,
            linkPending: $booking->payments->contains(fn (Payment $payment) => $payment->isActiveDepositLink()),
            chargePending: $booking->payments->contains(fn (Payment $payment) => $payment->type === PaymentType::Deposit && $payment->status === PaymentStatus::Pending),
            today: $today->startOfDay(),
        );
    }

    /** Ce que l'hôte peut encore débiter, en centimes. */
    public function remaining(): int
    {
        return max(0, $this->amount - $this->charged);
    }

    public function chargeable(): bool
    {
        return $this->stayConfirmed && $this->hasCard && ! $this->linkPending && $this->remaining() > 0
            && $this->today->betweenIncluded($this->opensOn, $this->deadline);
    }

    /**
     * À appeler sous verrou, débits sans réponse déjà vérifiés : un débit encore en attente vient d'être
     * lancé ailleurs (autre onglet), un second pourrait dépasser la caution.
     *
     * @throws DepositNotChargeableException avant l'arrivée, délai passé, séjour annulé, carte retirée, débit en attente
     * @throws DepositExceededException plus que ce qui reste de la caution
     */
    public function ensureChargeable(int $amount): void
    {
        if (! $this->chargeable() || $this->chargePending) {
            throw new DepositNotChargeableException;
        }
        if ($amount > $this->remaining()) {
            throw new DepositExceededException;
        }
    }

    /** Carte retirée de Stripe : plus aucun débit possible (réservation payée, jamais avant). */
    public function cardRemoved(): bool
    {
        return $this->paid && ! $this->hasCard;
    }

    /**
     * @return array{amount: int, charged: int, remaining: int, deadline: string, chargeable: bool, card_removed: bool}
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'charged' => $this->charged,
            'remaining' => $this->remaining(),
            'deadline' => $this->deadline->toDateString(),
            'chargeable' => $this->chargeable(),
            'card_removed' => $this->cardRemoved(),
        ];
    }

    /** Ce qui peut encore être rendu sur un débit de la caution ; 0 pour tout autre mouvement. */
    public static function refundable(Booking $booking, Payment $charge): int
    {
        if ($charge->type !== PaymentType::Deposit || $charge->status !== PaymentStatus::Succeeded) {
            return 0;
        }
        $refunded = (int) $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::DepositRefund && $payment->status === PaymentStatus::Succeeded
                && $payment->stripe_payment_intent_id === $charge->stripe_payment_intent_id)
            ->sum('amount');

        return max(0, $charge->amount - $refunded);
    }
}
