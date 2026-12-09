<?php

namespace App\Services\Payment;

use App\Enums\BookingStatus;
use App\Enums\IcalSyncTrigger;
use App\Exceptions\DatesUnavailableException;
use App\Exceptions\Payment\CheckoutUnavailableException;
use App\Models\Booking;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingLinks;
use App\Services\Booking\BookingService;
use App\Services\Ical\IcalImportService;
use App\Support\StayDates;
use Carbon\CarbonImmutable;

/**
 * Paiement d'une réservation directe en attente : relit les calendriers des plateformes, puis
 * ouvre la page de paiement du prestataire
 * pour le montant calculé par le serveur, et garde l'identifiant de la session (le webhook
 * de paiement retrouvera la réservation avec). L'hôte valide ensuite la réservation, ce qui
 * débite la carte.
 */
class CheckoutService
{
    /**
     * Durée de la page de paiement : 30 minutes au moins pour Stripe (une de plus, la demande
     * met quelques instants à arriver), et moins que la retenue des nuits
     * (BookingService::HOLD_MINUTES) : les nuits ne sont jamais libérées tant que le
     * voyageur peut encore payer.
     */
    public const SESSION_MINUTES = 31;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $bookingService,
        private readonly BookingLinks $links,
        private readonly IcalImportService $imports,
    ) {}

    /**
     * @throws DatesUnavailableException nuits prises entre-temps sur une plateforme : réservation expirée
     * @throws CheckoutUnavailableException prestataire injoignable : réservation expirée, nuits libérées
     */
    public function start(Booking $booking): CheckoutSession
    {
        // Calendriers des plateformes relus : un séjour pris sur ces nuits expire la réservation
        // (IcalCalendarMerger), aucune page de paiement n'est alors ouverte.
        $this->imports->refreshApartment($booking->apartment_id, IcalSyncTrigger::Payment);
        if ($booking->refresh()->status !== BookingStatus::Pending) {
            throw DatesUnavailableException::taken();
        }

        try {
            $session = $this->gateway->createCheckout($this->request($booking));
        } catch (PaymentUnavailableException $e) {
            report($e);
            // Pas de paiement possible : les nuits ne restent pas bloquées pour rien.
            $this->bookingService->expire($booking);

            throw new CheckoutUnavailableException;
        }

        $this->bookings->update($booking, ['stripe_checkout_session_id' => $session->id, 'stripe_checkout_url' => $session->url]);

        return $session;
    }

    /**
     * Fermeture de la page de paiement : SESSION_MINUTES après son ouverture, faite à la création
     * de la réservation, dont les nuits sont retenues HOLD_MINUTES (expires_at).
     */
    public function closesAt(Booking $booking): ?CarbonImmutable
    {
        if ($booking->status !== BookingStatus::Pending || $booking->expires_at === null) {
            return null;
        }

        return CarbonImmutable::instance($booking->expires_at)->subMinutes(BookingService::HOLD_MINUTES - self::SESSION_MINUTES);
    }

    /** Page de paiement que le voyageur peut reprendre : en attente de paiement et encore ouverte. */
    public function resumableUrl(Booking $booking): ?string
    {
        return $this->closesAt($booking)?->isFuture() ? $booking->stripe_checkout_url : null;
    }

    private function request(Booking $booking): CheckoutRequest
    {
        $locale = $booking->locale;
        $returnUrl = $this->links->trackingUrl($booking);

        return new CheckoutRequest(
            reference: $booking->reference,
            amount: $booking->total_amount,
            label: $booking->apartment->getTranslation('name', $locale),
            description: __('payment.checkout.description', [
                'dates' => StayDates::range($booking->arrival, $booking->departure, $locale),
                'reference' => $booking->reference,
            ], $locale),
            notice: __('payment.checkout.notice', [], $locale),
            customerEmail: $booking->guest_email,
            locale: $locale,
            // Retour après paiement : la page de suivi annonce « confirmation en cours » le temps du webhook.
            successUrl: $returnUrl.'&retour=paiement',
            cancelUrl: $returnUrl,
            expiresAt: now()->addMinutes(self::SESSION_MINUTES),
        );
    }
}
