<?php

namespace App\Exceptions\Payment;

use App\Exceptions\DomainException;

/** Carte impossible à rembourser (annulation, remboursement par l'hôte) : rien n'est modifié. */
class RefundFailedException extends DomainException
{
    /** @param  bool  $byGuest  voyageur sur sa page de suivi : message pour lui, dans sa langue */
    public function __construct(bool $byGuest = false)
    {
        parent::__construct($byGuest ? __('booking.errors.refund_failed_guest') : __('booking.errors.refund_failed', [], 'fr'));
    }

    protected function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'refund_failed';
    }
}
