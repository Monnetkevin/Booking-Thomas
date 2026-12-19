<?php

return [
    'title' => 'Caution',
    'notice' => 'Caution de :amount : rien n’est débité ni bloqué. Votre carte, enregistrée par Stripe, n’est débitée qu’en cas de dégât, de ce montant au plus et jusqu’à :days jours après votre départ.',
    'refund_message' => 'Il s’agit du remboursement d’un débit de votre caution.',
    'mail' => [
        'subject' => 'Débit de votre caution (:reference)',
        'title' => 'Votre caution a été débitée',
        'intro' => 'Bonjour :name, l’hôte a débité :amount sur la carte enregistrée pour la caution de votre réservation :reference (caution de :deposit au plus).',
        'reason' => 'Motif :',
        'dispute' => 'Vous n’êtes pas d’accord, ou vous avez une question ? Répondez simplement à cet e-mail : toute somme débitée à tort vous est remboursée.',
    ],
    'link' => [
        'notice' => 'Paiement demandé au titre de la caution de votre séjour. Le montant est débité tout de suite.',
        'subject' => 'Paiement demandé pour votre caution (:reference)',
        'title' => 'Un paiement vous est demandé',
        'intro' => 'Bonjour :name, l’hôte vous demande :amount au titre de la caution de votre réservation :reference. Votre banque n’a pas accepté le débit de la carte enregistrée : vous pouvez payer ce montant en ligne, avec la carte de votre choix.',
        'button' => 'Payer :amount',
        'expiry' => 'Ce lien est valable jusqu’au :until (heure de Paris).',
        'dispute' => 'Vous n’êtes pas d’accord, ou vous avez une question ? Répondez simplement à cet e-mail avant de payer.',
    ],
    'errors' => [
        'not_chargeable' => 'La caution ne peut pas être débitée : séjour pas encore commencé, délai après le départ dépassé, réservation annulée, caution déjà débitée en entier, débit ou lien de paiement en attente, ou carte retirée.',
        'exceeded' => 'Ce montant dépasse ce qui reste de la caution.',
        'declined' => 'La carte n’a pas pu être débitée (refus de la banque, confirmation demandée au voyageur ou carte indisponible) : rien n’a été débité.',
        'charge_failed' => 'Stripe n’a pas répondu. Réessayez dans deux minutes : un débit déjà fait sera retrouvé, jamais refait.',
        'already_charged' => 'Le débit précédent de :amount avait bien abouti : il est maintenant enregistré. Vérifiez la fiche avant d’en demander un autre.',
        'not_accepted' => 'Merci d’accepter la caution pour réserver.',
        'changed' => 'Le montant de la caution vient de changer (:amount) : acceptez-le de nouveau pour réserver.',
    ],
];
