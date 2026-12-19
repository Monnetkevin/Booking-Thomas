<?php

namespace App\Services\Deposit;

use App\Enums\AuditAction;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Exceptions\Deposit\DepositAlreadyChargedException;
use App\Exceptions\Deposit\DepositChargeFailedException;
use App\Exceptions\Deposit\DepositDeclinedException;
use App\Exceptions\Deposit\DepositExceededException;
use App\Exceptions\Deposit\DepositNotChargeableException;
use App\Exceptions\Payment\RefundFailedException;
use App\Exceptions\Refund\RefundExceedsPaidException;
use App\Mail\DepositChargedGuest;
use App\Mail\RefundIssuedGuest;
use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\Host\DepositLinkNotification;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payment\CardDeclinedException;
use App\Services\Payment\CardRefunder;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;

/**
 * Débit de la caution par l'hôte en cas de dégât, sur la carte enregistrée, et remboursement d'un
 * débit, sous le verrou du logement. La demande est enregistrée « en attente » avant l'appel à
 * Stripe : réussie, effacée si la banque refuse. Sans réponse, elle reste en attente jusqu'au
 * webhook (record) ou à la vérification faite avant tout autre débit (verifyUncertain).
 */
class DepositChargeService
{
    /** Au-delà, un débit introuvable chez Stripe n'a pas eu lieu. */
    private const ANSWER_MINUTES = 2;

    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly PaymentGateway $gateway,
        private readonly CardRefunder $cardRefunder,
        private readonly AuditLogger $audit,
        private readonly HostNotifier $host,
        private readonly NotificationDispatcher $notifications,
        private readonly Mailer $mailer,
    ) {}

    /** État de la caution (paiements chargés) ; null : réservation sans caution. */
    public function status(Booking $booking): ?Deposit
    {
        return $booking->deposit_amount > 0 ? Deposit::of($booking, CarbonImmutable::today()) : null;
    }

    /**
     * @param  string  $key  clé de la fenêtre de l'hôte : un double envoi ne débite qu'une fois
     *
     * @throws DepositNotChargeableException avant l'arrivée, délai passé, séjour annulé, carte retirée, lien en attente
     * @throws DepositExceededException plus que ce qui reste de la caution
     * @throws DepositAlreadyChargedException un débit resté sans réponse avait abouti
     * @throws DepositDeclinedException refus de la banque, ou confirmation du voyageur demandée
     * @throws DepositChargeFailedException prestataire sans réponse : débit à vérifier
     */
    public function charge(Booking $booking, int $amount, string $reason, string $key): void
    {
        $idempotencyKey = "deposit-$key";
        $found = $this->verifyUncertain($booking);
        if ($found !== null && $found->idempotency_key !== $idempotencyKey) {
            throw new DepositAlreadyChargedException($found->amount);
        }

        $payment = DB::transaction(function () use ($booking, $amount, $reason, $idempotencyKey): ?Payment {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking->refresh());
            /** @var Payment|null $recorded */
            $recorded = $booking->payments->firstWhere('idempotency_key', $idempotencyKey);
            if ($recorded !== null) {
                return $recorded->amount === $amount ? null : throw new DepositAlreadyChargedException($recorded->amount);
            }
            Deposit::of($booking, CarbonImmutable::today())->ensureChargeable($amount);

            return $this->bookings->recordPendingDeposit($booking, $amount, $idempotencyKey, $reason);
        });

        if ($payment !== null && $this->chargeCard($booking, $payment)) {
            $this->charged($booking, $amount, $reason);
        }
    }

    /** Débite la carte, sous verrou ; false si le webhook ou un autre envoi s'en est déjà chargé. */
    private function chargeCard(Booking $booking, Payment $payment): bool
    {
        $key = (string) $payment->idempotency_key;
        try {
            return DB::transaction(function () use ($booking, $payment, $key): bool {
                $this->availability->lockApartment($booking->apartment_id);
                if ($payment->fresh()?->status !== PaymentStatus::Pending) {
                    return false;
                }
                $paymentIntentId = $this->gateway->chargeSavedCard((string) $booking->stripe_customer_id, $payment->amount, $booking->reference, $key, $payment->id);

                return $this->bookings->settleDeposit($key, PaymentStatus::Succeeded, $paymentIntentId);
            });
        } catch (CardDeclinedException) {
            $this->bookings->discardPendingDeposit($key);

            throw new DepositDeclinedException;
        } catch (PaymentUnavailableException $e) {
            report($e);

            throw new DepositChargeFailedException;
        }
    }

    /**
     * Débit de la carte resté sans réponse, ou lien fermé sans annonce du webhook : cherché chez
     * Stripe avant tout autre débit. Abouti, il est enregistré, annoncé et rendu ; sinon (null) la
     * demande est effacée, ou le lien marqué expiré et l'hôte prévenu.
     *
     * @throws DepositChargeFailedException prestataire injoignable, ou débit peut-être encore en cours : rien ne change
     */
    public function verifyUncertain(Booking $booking): ?Payment
    {
        $expired = null;
        $found = DB::transaction(function () use ($booking, &$expired): ?Payment {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking->refresh());
            /** @var Payment|null $payment */
            $payment = $booking->payments->first(fn (Payment $payment) => $payment->type === PaymentType::Deposit
                && $payment->status === PaymentStatus::Pending && ! $payment->isActiveDepositLink());
            if ($payment === null) {
                return null;
            }
            $key = (string) $payment->idempotency_key;
            try {
                $paymentIntentId = $payment->isDepositLink()
                    ? $this->gateway->findCheckoutPayment((string) $payment->stripe_checkout_session_id)
                    : $this->gateway->findDepositCharge((string) $booking->stripe_customer_id, $key);
            } catch (PaymentUnavailableException $e) {
                report($e);

                throw new DepositChargeFailedException;
            }
            if ($paymentIntentId === null && $payment->isDepositLink()) {
                $expired = $this->bookings->settleDeposit($key, PaymentStatus::Canceled) ? $payment : null;

                return null;
            }
            if ($paymentIntentId === null) {
                // Demande toute récente : la banque peut encore répondre, un autre débit ferait double.
                if ($payment->created_at?->gt(now()->subMinutes(self::ANSWER_MINUTES))) {
                    throw new DepositChargeFailedException;
                }
                $this->bookings->discardPendingDeposit($key);

                return null;
            }

            return $this->bookings->settleDeposit($key, PaymentStatus::Succeeded, $paymentIntentId) ? $payment : null;
        });
        if ($expired !== null) {
            $this->notifications->dispatch(new DepositLinkNotification($booking, $expired->amount, false));
        }
        if ($found !== null) {
            $found->isDepositLink()
                ? $this->notifications->dispatch(new DepositLinkNotification($booking, $found->amount, true))
                : $this->charged($booking, $found->amount, $found->reason);
        }

        return $found;
    }

    /** Tâche quotidienne : débits sans réponse et liens fermés que rien n'a réglés ; Stripe injoignable : repris le lendemain. */
    public function verifyAllUncertain(): void
    {
        $this->bookings->withUncertainDeposit()->each(function (Booking $booking): void {
            try {
                $this->verifyUncertain($booking);
            } catch (DepositChargeFailedException) {
                // Déjà signalé (verifyUncertain).
            }
        });
    }

    /**
     * Débit annoncé par le webhook : déjà enregistré, sauf si la réponse de Stripe s'est perdue. Le
     * verrou laisse finir le débit en cours.
     */
    public function record(Booking $booking, string $paymentIntentId, int $amount, string $key): void
    {
        $reason = null;
        $recorded = DB::transaction(function () use ($booking, $paymentIntentId, $amount, $key, &$reason): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking->refresh());
            $reason = $booking->payments->firstWhere('idempotency_key', $key)?->reason;

            return $this->bookings->settleDeposit($key, PaymentStatus::Succeeded, $paymentIntentId)
                || $this->bookings->recordDepositCharge($booking, $paymentIntentId, $amount, $key);
        });
        if ($recorded) {
            $this->charged($booking, $amount, $reason);
        }
    }

    /**
     * Rend $amount centimes d'un débit de la caution, sur la carte débitée ou hors application.
     *
     * @param  bool  $offline  versé par l'hôte (virement, espèces), par exemple si la carte est fermée
     *
     * @throws RefundExceedsPaidException plus que ce qui reste de ce débit, ou autre mouvement
     * @throws RefundFailedException carte non remboursée : rien n'est enregistré
     */
    public function refund(Booking $booking, int $paymentId, int $amount, bool $offline, string $key): void
    {
        $idempotencyKey = "deposit-refund-$key";
        $refunded = DB::transaction(function () use ($booking, $paymentId, $amount, $offline, $idempotencyKey): ?int {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking);
            if ($booking->payments->contains('idempotency_key', $idempotencyKey)) {
                return null;
            }
            /** @var Payment|null $charge */
            $charge = $booking->payments->firstWhere('id', $paymentId);
            if ($charge === null || $amount > Deposit::refundable($booking, $charge)) {
                throw new RefundExceedsPaidException;
            }
            $paymentIntentId = (string) $charge->stripe_payment_intent_id;
            if (! $offline) {
                // Clé Stripe selon le rang du remboursement, pas la fenêtre : fenêtre rouverte après une
                // réponse perdue, le remboursement déjà fait est repris, jamais doublé.
                $rank = $booking->payments->where('type', PaymentType::DepositRefund)->where('stripe_payment_intent_id', $paymentIntentId)->count();

                return $this->cardRefunder->refund($booking, $paymentIntentId, $amount, $idempotencyKey, type: PaymentType::DepositRefund, stripeKey: "deposit-refund-{$charge->id}-$rank");
            }
            $this->bookings->recordRefund($booking, $amount, $paymentIntentId, key: $idempotencyKey, type: PaymentType::DepositRefund);

            return $amount;
        });

        if ($refunded !== null) {
            $this->audit->record(AuditAction::DepositRefunded, $booking, null, ['refunded' => $refunded, 'by_card' => ! $offline]);
            $this->mail($booking, new RefundIssuedGuest($booking, $refunded, ! $offline, __('deposit.refund_message', [], $booking->locale), $this->host->recipients()[0] ?? null));
        }
    }

    /** Débit enregistré : journal (sans le motif, qui peut contenir des données personnelles) et voyageur prévenu. */
    private function charged(Booking $booking, int $amount, ?string $reason): void
    {
        $this->audit->record(AuditAction::DepositCharged, $booking, null, ['charged' => $amount]);
        $this->mail($booking, new DepositChargedGuest($booking, $amount, $reason, $this->host->recipients()[0] ?? null));
    }

    private function mail(Booking $booking, DepositChargedGuest|RefundIssuedGuest $mail): void
    {
        if (filled($booking->guest_email)) {
            $this->mailer->to([['email' => $booking->guest_email, 'name' => $booking->guest_name]])->queue($mail);
        }
    }
}
