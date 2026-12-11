<?php

namespace App\Services\Payment;

/**
 * Remboursement déjà fait chez le prestataire avec la même clé, pour un autre montant : il n'est
 * pas refait. L'argent est déjà rendu ; un nouveau remboursement le rendrait une seconde fois.
 */
class RefundAlreadyMadeException extends PaymentUnavailableException {}
