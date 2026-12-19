<?php

namespace App\Services\Payment;

use RuntimeException;

/** Banque qui refuse un débit sans le voyageur, ou demande sa confirmation (3D Secure) : rien n'est débité. */
class CardDeclinedException extends RuntimeException {}
