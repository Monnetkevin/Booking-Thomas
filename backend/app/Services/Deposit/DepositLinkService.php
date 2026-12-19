<?php

namespace App\Services\Deposit;

use App\Enums\AuditAction;
use App\Enums\PaymentStatus;
use App\Exceptions\Deposit\DepositAlreadyChargedException;
use App\Exceptions\Deposit\DepositChargeFailedException;
use App\Exceptions\Deposit\DepositExceededException;
use App\Exceptions\Deposit\DepositNotChargeableException;
use App\Mail\DepositLinkGuest;
use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\Host\DepositLinkNotification;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Booking\BookingLinks;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payment\CheckoutLine;
use App\Services\Payment\CheckoutRequest;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use App\Support\StayDates;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;

/**
 * Lien de paiement envoyé au voyageur quand sa banque refuse le débit de la caution ou demande sa
 * confirmation. Il vaut moins d'un jour (maximum de Stripe) : le débit reste en attente, sans
 * nouvel essai possible, puis le webhook le dit payé ou expiré.
 */
class DepositLinkService
{
    /** Stripe ferme une page de paiement au plus tard après 24 h ; une heure de marge. */
    public const LINK_HOURS = 23;

    /** Clé d'un débit payé par lien, à distinguer d'un débit de la carte (Payment::isDepositLink). */
    public const KEY_PREFIX = 'deposit-link-';

    public function __construct(
        private readonly DepositChargeService $charges,
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly PaymentGateway $gateway,
        private readonly BookingLinks $links,
        private readonly AuditLogger $audit,
        private readonly NotificationDispatcher $notifications,
        private readonly HostNotifier $host,
        private readonly Mailer $mailer,
    ) {}

    /**
     * @param  string  $key  clé de la fenêtre de l'hôte : un double envoi ne crée qu'un lien
     *
     * @throws DepositNotChargeableException|DepositExceededException comme pour un débit
     * @throws DepositAlreadyChargedException un débit de la carte resté sans réponse avait abouti
     * @throws DepositChargeFailedException prestataire injoignable : rien n'est envoyé
     */
    public function send(Booking $booking, int $amount, string $reason, string $key): void
    {
        $found = $this->charges->verifyUncertain($booking);
        if ($found !== null) {
            throw new DepositAlreadyChargedException($found->amount);
        }
        $idempotencyKey = self::KEY_PREFIX.$key;
        $expiresAt = CarbonImmutable::now()->addHours(self::LINK_HOURS);
        $url = DB::transaction(function () use ($booking, $amount, $reason, $idempotencyKey, $expiresAt): ?string {
            $this->availability->lockApartment($booking->apartment_id);
            $this->bookings->loadDetails($booking->refresh());
            /** @var Payment|null $sent */
            $sent = $booking->payments->firstWhere('idempotency_key', $idempotencyKey);
            if ($sent !== null) {
                // Montant changé depuis : le premier lien, déjà envoyé, reste le seul.
                return $sent->amount === $amount ? null : throw new DepositNotChargeableException;
            }
            Deposit::of($booking, CarbonImmutable::today())->ensureChargeable($amount);
            $this->bookings->recordPendingDeposit($booking, $amount, $idempotencyKey, $reason);
            try {
                return $this->gateway->createCheckout($this->request($booking, $amount, $idempotencyKey, $expiresAt))->url;
            } catch (PaymentUnavailableException $e) {
                report($e);

                throw new DepositChargeFailedException;
            }
        });

        if ($url !== null) {
            $this->audit->record(AuditAction::DepositLinkSent, $booking, null, ['requested' => $amount]);
            $this->mailer->to([['email' => $booking->guest_email, 'name' => $booking->guest_name]])
                ->queue(new DepositLinkGuest($booking, $amount, $reason, $url, $expiresAt, $this->host->recipients()[0] ?? null));
        }
    }

    /** Lien payé par le voyageur : débit réussi, hôte prévenu ; false : ce débit n'est pas un lien en attente. */
    public function paid(Booking $booking, string $key, string $paymentIntentId, int $amount): bool
    {
        return $this->settle($booking, $key, PaymentStatus::Succeeded, $amount, $paymentIntentId);
    }

    /** Lien expiré sans paiement : l'hôte peut réessayer la carte ou envoyer un nouveau lien. */
    public function expired(Booking $booking, string $key, int $amount): void
    {
        $this->settle($booking, $key, PaymentStatus::Canceled, $amount);
    }

    private function settle(Booking $booking, string $key, PaymentStatus $status, int $amount, ?string $paymentIntentId = null): bool
    {
        if (! str_starts_with($key, self::KEY_PREFIX)) {
            return false;
        }

        // Ensemble : une notification en échec laisse le lien en attente, pour le nouvel essai du webhook.
        return DB::transaction(function () use ($booking, $key, $status, $amount, $paymentIntentId): bool {
            if (! $this->bookings->settleDeposit($key, $status, $paymentIntentId)) {
                return false;
            }
            $this->notifications->dispatch(new DepositLinkNotification($booking, $amount, $status === PaymentStatus::Succeeded));

            return true;
        });
    }

    private function request(Booking $booking, int $amount, string $key, CarbonImmutable $expiresAt): CheckoutRequest
    {
        $locale = $booking->locale;
        $returnUrl = $this->links->trackingUrl($booking);
        $description = __('payment.checkout.description', [
            'dates' => StayDates::range($booking->arrival, $booking->departure, $locale),
            'reference' => $booking->reference,
        ], $locale);

        return new CheckoutRequest(
            reference: $booking->reference,
            lines: [new CheckoutLine(__('deposit.title', [], $locale), $amount, $description)],
            description: __('deposit.title', [], $locale).' · '.$description,
            notice: __('deposit.link.notice', [], $locale),
            customerEmail: $booking->guest_email,
            locale: $locale,
            successUrl: $returnUrl.'&retour=caution',
            cancelUrl: $returnUrl,
            expiresAt: $expiresAt,
            depositKey: $key,
        );
    }
}
