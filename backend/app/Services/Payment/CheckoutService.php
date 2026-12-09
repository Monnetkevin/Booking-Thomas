<?php

namespace App\Services\Payment;

use App\Enums\IcalSyncTrigger;
use App\Exceptions\DatesUnavailableException;
use App\Exceptions\Payment\CheckoutUnavailableException;
use App\Models\Booking;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingLinks;
use App\Services\Booking\BookingService;
use App\Services\Ical\IcalImportService;
use App\Support\StayDates;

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
     * met quelques instants à arriver), et moins que le délai d'expiration de la demande
     * (BookingService::HOLD_MINUTES) : jamais expirée tant que le voyageur peut encore payer.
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
     * @throws CheckoutUnavailableException prestataire injoignable : réservation expirée
     */
    public function start(Booking $booking): CheckoutSession
    {
        // Calendriers des plateformes relus : nuits prises entre-temps, pas de page de paiement.
        $this->imports->refreshApartment($booking->apartment_id, IcalSyncTrigger::Payment);
        if (! $this->bookingService->nightsFree($booking)) {
            $this->bookingService->expire($booking);

            throw DatesUnavailableException::taken();
        }

        try {
            $session = $this->gateway->createCheckout($this->request($booking));
        } catch (PaymentUnavailableException $e) {
            report($e);
            // Pas de paiement possible : la demande n'attend pas pour rien.
            $this->bookingService->expire($booking);

            throw new CheckoutUnavailableException;
        }

        $this->bookings->update($booking, ['stripe_checkout_session_id' => $session->id]);

        return $session;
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
