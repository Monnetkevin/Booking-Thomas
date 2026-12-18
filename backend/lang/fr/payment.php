<?php

return [
    'checkout' => [
        'stay' => '{1} :apartment · 1 nuit|[2,*] :apartment · :count nuits',
        'free' => 'Offert (:label)',
        'discounted' => ':label : − :amount',
        'description' => ':dates · réservation :reference',
        'notice' => 'Votre carte est seulement autorisée : l’hôte valide votre réservation sous 24 h au plus, avant votre arrivée, et le montant n’est débité qu’à son acceptation. Sans validation, l’autorisation est annulée, sans frais.',
    ],
    'errors' => [
        'unavailable' => 'Le paiement est momentanément indisponible. Réessayez dans quelques minutes.',
    ],
];
