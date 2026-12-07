<?php

namespace App\Services\Payment;

use Carbon\CarbonInterface;

/** Paiement d'une réservation à ouvrir chez le prestataire, montant calculé par le serveur. */
final readonly class CheckoutRequest
{
    public function __construct(
        /** Référence de la réservation (BT-…), aussi clé d'idempotence de la demande. */
        public string $reference,
        /** Montant total en centimes d'euro. */
        public int $amount,
        /** Ligne du récapitulatif : nom du logement. */
        public string $label,
        /** Sous la ligne : dates du séjour et référence. */
        public string $description,
        /** Message affiché au-dessus du bouton de paiement (validation par l'hôte). */
        public string $notice,
        public ?string $customerEmail,
        public string $locale,
        public string $successUrl,
        public string $cancelUrl,
        /** Fermeture de la page de paiement, avant la libération des nuits. */
        public CarbonInterface $expiresAt,
    ) {}
}
