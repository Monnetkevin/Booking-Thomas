<?php

return [
    'title' => 'Caution',
    'notice' => 'Caution de :amount : rien n’est débité ni bloqué. Votre carte, enregistrée par Stripe, n’est débitée qu’en cas de dégât, de ce montant au plus et jusqu’à :days jours après votre départ.',
    'errors' => [
        'not_accepted' => 'Merci d’accepter la caution pour réserver.',
        'changed' => 'Le montant de la caution vient de changer (:amount) : acceptez-le de nouveau pour réserver.',
    ],
];
