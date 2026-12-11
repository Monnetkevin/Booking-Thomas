<?php

namespace App\Services\Payment;

use App\Exceptions\Payment\RefundFailedException;
use App\Repositories\Contracts\BookingRepositoryInterface;

/**
 * Remboursement sur la carte, à appeler juste après avoir enregistré le remboursement, dans la
 * même transaction : Stripe reçoit le total des remboursements enregistrés sur ce paiement et
 * ne verse que ce qui manque. Un geste déjà rendu n'est donc ni perdu ni versé deux fois, et un
 * nouvel essai après une réponse perdue ne rembourse rien de plus. Les remboursements ne se
 * font que depuis l'application (jamais depuis le tableau de bord Stripe) : les deux totaux
 * restent égaux ; un remboursement refusé après coup est marqué échoué (webhook refund.failed).
 */
class CardRefunder
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * @param  bool  $byGuest  demandé par le voyageur : message d'erreur dans sa langue
     *
     * @throws RefundFailedException remboursement refusé ou prestataire injoignable
     */
    public function settle(string $paymentIntentId, bool $byGuest = false): void
    {
        try {
            $this->gateway->refund($paymentIntentId, $this->bookings->cardRefunded($paymentIntentId));
        } catch (PaymentUnavailableException $e) {
            report($e);

            throw new RefundFailedException(byGuest: $byGuest);
        }
    }
}
