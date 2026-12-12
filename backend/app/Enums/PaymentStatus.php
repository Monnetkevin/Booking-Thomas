<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    /** Montant autorisé sur la carte, pas encore débité (validation par l'hôte). */
    case Authorized = 'authorized';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    /** Autorisation annulée : rien n'a été débité. */
    case Canceled = 'canceled';
}
