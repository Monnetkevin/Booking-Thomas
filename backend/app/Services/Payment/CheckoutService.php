<?php

namespace App\Services\Payment;

use App\Exceptions\Payment\CheckoutUnavailableException;
use App\Models\Booking;
use App\Services\Booking\BookingLinks;
use App\Services\Booking\BookingService;
use App\Services\Deposit\DepositTerms;
use App\Support\StayDates;

/**
 * Paiement d'une réservation directe en attente : ouvre la page de paiement du prestataire
 * pour le montant calculé par le serveur, avec la référence de la réservation (le webhook de
 * paiement la retrouvera avec). L'hôte valide ensuite la réservation, ce qui débite la carte.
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
        private readonly BookingService $bookingService,
        private readonly BookingLinks $links,
        private readonly CheckoutLines $lines,
    ) {}

    /**
     * @throws CheckoutUnavailableException prestataire injoignable : réservation expirée
     */
    public function start(Booking $booking): CheckoutSession
    {
        try {
            return $this->gateway->createCheckout($this->request($booking));
        } catch (PaymentUnavailableException $e) {
            report($e);
            // Pas de paiement possible : la demande n'attend pas pour rien.
            $this->bookingService->expire($booking);

            throw new CheckoutUnavailableException;
        }
    }

    private function request(Booking $booking): CheckoutRequest
    {
        $locale = $booking->locale;
        $returnUrl = $this->links->trackingUrl($booking);
        $description = __('payment.checkout.description', [
            'dates' => StayDates::range($booking->arrival, $booking->departure, $locale),
            'reference' => $booking->reference,
        ], $locale);

        return new CheckoutRequest(
            reference: $booking->reference,
            lines: $this->lines->for($booking, $description),
            description: $description,
            notice: implode(' ', array_filter([__('payment.checkout.notice', [], $locale), DepositTerms::notice($booking->deposit_amount, $locale)])),
            customerEmail: $booking->guest_email,
            locale: $locale,
            // Retour après paiement : la page de suivi annonce « confirmation en cours » le temps du webhook.
            successUrl: $returnUrl.'&retour=paiement',
            cancelUrl: $returnUrl,
            expiresAt: now()->addMinutes(self::SESSION_MINUTES),
            saveCard: $booking->deposit_amount > 0,
        );
    }
}
