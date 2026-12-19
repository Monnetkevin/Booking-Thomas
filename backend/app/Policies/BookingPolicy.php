<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

/** Réservations (coordonnées, montants) : administrateur actif seulement. */
class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function view(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function update(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    /** Rembourser le voyageur, en total ou en partie, sans annuler la réservation. */
    public function refund(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    /** Débiter la caution en cas de dégât, ou rembourser un débit. */
    public function manageDeposit(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    /** Écrire au voyageur, avec des pièces jointes. */
    public function messageGuest(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    /** Valider ou refuser une réservation payée (carte autorisée). */
    public function approve(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }

    /** Export et anonymisation des données du voyageur (RGPD). */
    public function managePersonalData(User $user, Booking $booking): bool
    {
        return $user->isActiveAdmin();
    }
}
