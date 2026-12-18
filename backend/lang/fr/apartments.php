<?php

return [
    'errors' => [
        'upcoming_stays' => 'Ce logement a des séjours à venir : il ne peut pas être supprimé.',
        'upcoming_stays_unpublish' => 'Ce logement a des séjours à venir : il ne peut pas repasser en brouillon tant qu’ils ne sont pas terminés ou annulés.',
        'not_found' => 'Ce logement n’existe pas ou a été supprimé.',
        'not_publishable' => 'Ce logement ne peut pas encore être publié.',
        'too_many_photos' => 'Un logement peut avoir au plus :max photos.',
        'invalid_photo_order' => 'L’ordre envoyé doit contenir toutes les photos de ce logement, une seule fois.',
        'amenity_in_use' => '{1} Cet équipement est coché sur un logement : décochez-le avant de le supprimer.|[2,*] Cet équipement est coché sur :count logements : décochez-le avant de le supprimer.',
    ],
    'missing' => [
        'description' => 'Ajoutez une description en français.',
        'photos' => 'Ajoutez au moins une photo.',
        'rates' => 'Ajoutez au moins une période tarifaire à venir.',
    ],
];
