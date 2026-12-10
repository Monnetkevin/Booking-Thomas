<?php

namespace App\Exceptions\Payment;

use App\Exceptions\DomainException;

/**
 * Page de paiement impossible à ouvrir (prestataire injoignable) : la réservation en
 * attente a expiré (elle ne bloquait aucune nuit), le voyageur peut réessayer.
 */
class CheckoutUnavailableException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('payment.errors.unavailable'));
    }

    protected function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'payment_unavailable';
    }
}
