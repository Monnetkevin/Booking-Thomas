<?php

namespace App\Services\Payment;

/**
 * Autorisation impossible à annuler : le montant est déjà débité. État définitif, inutile de
 * réessayer ; le webhook du débit alerte l'hôte, qui décide du remboursement.
 */
class PaymentAlreadyCapturedException extends PaymentUnavailableException {}
