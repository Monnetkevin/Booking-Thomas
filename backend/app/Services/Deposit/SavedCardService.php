<?php

namespace App\Services\Deposit;

use App\Models\Booking;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;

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
     * Tâche quotidienne : retire les cartes qui ne servent plus. Échec du prestataire : signalé,
     * et repris le lendemain (la réservation garde son client).
     *
     * @return int nombre de cartes retirées
     */
    public function removeUnused(): int
    {
        return $this->bookings->withUnusedCard()->filter(fn (Booking $booking) => $this->remove($booking))->count();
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
