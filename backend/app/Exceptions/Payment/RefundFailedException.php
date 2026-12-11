<?php

namespace App\Exceptions\Payment;

use App\Exceptions\DomainException;

/** Carte impossible à rembourser (annulation, remboursement par l'hôte) : rien n'est modifié. */
class RefundFailedException extends DomainException
{
    /**
     * @param  bool  $byGuest  voyageur sur sa page de suivi : message pour lui, dans sa langue
     * @param  bool  $alreadyMade  déjà rendu pour un autre montant (réponse perdue) : à ne pas refaire
     */
    public function __construct(bool $byGuest = false, bool $alreadyMade = false)
    {
        parent::__construct(match (true) {
            $byGuest => __('booking.errors.refund_failed_guest'),
            $alreadyMade => __('booking.errors.refund_already_made', [], 'fr'),
            default => __('booking.errors.refund_failed', [], 'fr'),
        });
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
