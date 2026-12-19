<?php

namespace App\Services\Deposit;

use App\Enums\AuditAction;
use App\Enums\PaymentType;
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
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\HostNotifier;
use App\Services\Payment\CardDeclinedException;
use App\Services\Payment\CardRefunder;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;

/**
 * Débit de la caution par l'hôte en cas de dégât, sur la carte enregistrée, et remboursement d'un
 * débit. Tout se fait sous le verrou du logement, l'appel à Stripe en dernier : un refus
 * n'enregistre rien. Réponse de Stripe perdue : le webhook du débit l'enregistre (record).
 */
class DepositChargeService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly PaymentGateway $gateway,
        private readonly CardRefunder $cardRefunder,
        private readonly AuditLogger $audit,
        private readonly HostNotifier $host,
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
     * @throws DepositNotChargeableException avant l'arrivée, délai passé, séjour annulé, carte retirée
     * @throws DepositExceededException plus que ce qui reste de la caution
     * @throws DepositDeclinedException refus de la banque, ou confirmation du voyageur demandée
     * @throws DepositChargeFailedException prestataire injoignable
     */
    public function charge(Booking $booking, int $amount, string $reason, string $key): Booking
    {
        $idempotencyKey = "deposit-$key";
        $recorded = DB::transaction(function () use ($booking, $amount, $reason, $idempotencyKey): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking->refresh());
            if ($booking->payments->contains('idempotency_key', $idempotencyKey)) {
                return false;
            }
            $deposit = Deposit::of($booking, CarbonImmutable::today());
            if (! $deposit->chargeable()) {
                throw new DepositNotChargeableException;
            }
            if ($amount > $deposit->remaining()) {
                throw new DepositExceededException;
            }
            try {
                $paymentIntentId = $this->gateway->chargeSavedCard((string) $booking->stripe_customer_id, $amount, $booking->reference, $idempotencyKey);
            } catch (CardDeclinedException) {
                throw new DepositDeclinedException;
            } catch (PaymentUnavailableException $e) {
                report($e);

                throw new DepositChargeFailedException;
            }

            return $this->bookings->recordDepositCharge($booking, $paymentIntentId, $amount, $idempotencyKey, $reason);
        });

        if ($recorded) {
            $this->charged($booking, $amount, $reason);
        }

        return $booking->refresh();
    }

    /**
     * Débit annoncé par le webhook : déjà enregistré, sauf si la réponse de Stripe s'est perdue. Le
     * verrou laisse finir le débit en cours, qui l'enregistre avec son motif.
     */
    public function record(Booking $booking, string $paymentIntentId, int $amount, string $key): void
    {
        $recorded = DB::transaction(function () use ($booking, $paymentIntentId, $amount, $key): bool {
            $this->availability->lockApartment($booking->apartment_id);

            return $this->bookings->recordDepositCharge($booking, $paymentIntentId, $amount, $key);
        });
        if ($recorded) {
            $this->charged($booking, $amount, null);
        }
    }

    /**
     * Rend $amount centimes d'un débit de la caution, sur la carte débitée.
     *
     * @throws RefundExceedsPaidException plus que ce qui reste de ce débit, ou autre mouvement
     * @throws RefundFailedException carte non remboursée : rien n'est enregistré
     */
    public function refund(Booking $booking, int $paymentId, int $amount, string $key): Booking
    {
        $idempotencyKey = "deposit-refund-$key";
        $refunded = DB::transaction(function () use ($booking, $paymentId, $amount, $idempotencyKey): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking);
            if ($booking->payments->contains('idempotency_key', $idempotencyKey)) {
                return false;
            }
            /** @var Payment|null $charge */
            $charge = $booking->payments->firstWhere('id', $paymentId);
            if ($charge === null || $amount > Deposit::refundable($booking, $charge)) {
                throw new RefundExceedsPaidException;
            }
            $this->cardRefunder->refund($booking, (string) $charge->stripe_payment_intent_id, $amount, $idempotencyKey, type: PaymentType::DepositRefund);

            return true;
        });

        if ($refunded) {
            $this->audit->record(AuditAction::DepositRefunded, $booking, null, ['refunded' => $amount]);
            $this->mail($booking, new RefundIssuedGuest($booking, $amount, true, __('deposit.refund_message', [], $booking->locale), $this->host->recipients()[0] ?? null));
        }

        return $booking->refresh();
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
