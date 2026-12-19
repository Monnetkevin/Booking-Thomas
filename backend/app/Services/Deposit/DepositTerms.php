<?php

namespace App\Services\Deposit;

use App\Repositories\Contracts\SettingRepositoryInterface;

/**
 * Caution demandée pour un séjour réservé sur le site (réglage de l'hôte, le même pour tous
 * les logements) : rien n'est débité ni bloqué, c'est le plafond de ce que l'hôte pourra
 * débiter en cas de dégât. Copiée dans chaque réservation à sa création.
 */
class DepositTerms
{
    public function __construct(private readonly SettingRepositoryInterface $settings) {}

    /** Montant en centimes ; 0 : pas de caution. */
    public function amount(): int
    {
        return (int) $this->settings->get('booking.deposit_amount', 0);
    }
}
