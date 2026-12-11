<?php

namespace App\Services\Payment;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * Événement de paiement arrivé trop tôt (dans le désordre) : à traiter de nouveau plus tard.
 * Cas normal, jamais signalé comme une erreur.
 */
class PaymentNotReadyException extends RuntimeException implements ShouldntReport {}
