<?php

namespace App\Services\Deposit;

use App\Models\Booking;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use Carbon\CarbonImmutable;

/**
 * Carte enregistrée chez Stripe pour la caution : un client Stripe par réservation, qui ne
 * contient que cette carte. Le supprimer retire la carte et les coordonnées du voyageur ; les
 * paiements déjà faits restent remboursables.
 */
class SavedCardService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * Tâche quotidienne : retire les cartes qui ne servent plus (délai pour débiter dépassé, séjour
     * refusé ou annulé, voyageur anonymisé). Échec du prestataire : signalé,
     * et repris le lendemain (la réservation garde son client).
     *
     * @return int nombre de cartes retirées
     */
    public function removeUnused(): int
    {
        return $this->bookings->withUnusedCard(CarbonImmutable::today()->subDays(DepositTerms::CLAIM_DAYS))->filter(fn (Booking $booking) => $this->remove($booking))->count();
    }

    /**
     * Page de paiement expirée sans paiement : Stripe a pu créer le client au premier essai de carte
     * refusé. Échec du prestataire : l'événement est traité de nouveau plus tard.
     *
     * @throws PaymentUnavailableException
     */
    public function discard(string $customerId): void
    {
        $this->gateway->deleteCustomer($customerId);
    }

    private function remove(Booking $booking): bool
    {
        try {
            $this->gateway->deleteCustomer((string) $booking->stripe_customer_id);
        } catch (PaymentUnavailableException $e) {
            report($e);

            return false;
        }
        $this->bookings->update($booking, ['stripe_customer_id' => null]);

        return true;
    }
}
