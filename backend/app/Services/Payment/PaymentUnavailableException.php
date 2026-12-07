<?php

namespace App\Services\Payment;

use RuntimeException;

/** Le prestataire de paiement n'a pas pu traiter la demande (réseau, clé, paramètres). */
class PaymentUnavailableException extends RuntimeException {}
