<?php

namespace App\Services\Payment;

use Carbon\CarbonInterface;

/** Paiement d'une réservation à ouvrir chez le prestataire, montant calculé par le serveur. */
final readonly class CheckoutRequest
{
    public function __construct(
        /** Référence de la réservation (BT-…), retrouvée par le webhook dans les métadonnées. */
        public string $reference,
        /** @var list<CheckoutLine> récapitulatif, de somme le total calculé par le serveur */
        public array $lines,
        /** Dates du séjour et référence (paiement vu par l'hôte chez le prestataire). */
        public string $description,
        /** Message affiché au-dessus du bouton de paiement (validation par l'hôte, caution). */
        public string $notice,
        public ?string $customerEmail,
        public string $locale,
        public string $successUrl,
        public string $cancelUrl,
        /** Fermeture de la page de paiement, avant la libération des nuits. */
        public CarbonInterface $expiresAt,
        /** Enregistre la carte pour un débit ultérieur (caution) ; sans caution, rien n'est gardé. */
        public bool $saveCard = false,
    ) {}
}
