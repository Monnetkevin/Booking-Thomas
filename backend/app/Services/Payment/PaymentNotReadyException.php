<?php

namespace App\Services\Payment;

use RuntimeException;

/** Événement de paiement arrivé trop tôt (dans le désordre) : à traiter de nouveau plus tard. */
class PaymentNotReadyException extends RuntimeException {}
