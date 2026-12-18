<?php

namespace App\Enums;

/**
 * Onglets de la liste des réservations : à valider (payées, en attente de l'hôte), à venir,
 * en cours, terminées (séjours vendus, selon les dates du jour) et annulées. Les réservations
 * en attente de paiement, expirées ou refusées n'apparaissent que dans « Toutes ».
 */
enum BookingStage: string
{
    case ToApprove = 'to_approve';
    case Upcoming = 'upcoming';
    case Ongoing = 'ongoing';
    case Past = 'past';
    case Cancelled = 'cancelled';
}
