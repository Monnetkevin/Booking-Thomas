<?php

return [
    'errors' => [
        'not_awaiting_approval' => 'Cette réservation n’attend plus de validation : déjà validée, refusée (nuits prises sur une plateforme) ou délai de validation dépassé (elle sera refusée sans frais).',
        'coupon_limit_reached' => 'Le code promo de cette réservation a atteint sa limite d’utilisations (au total ou pour cet e-mail) : refusez la demande, le voyageur ne sera pas débité.',
        'capture_failed' => 'La carte du voyageur n’a pas pu être débitée : la réservation reste à valider. Réessayez, ou refusez-la.',
        'refund_failed' => 'La carte du voyageur n’a pas pu être remboursée : rien n’a été enregistré. Réessayez plus tard avec le même montant : s’il était déjà parti, il ne sera pas versé deux fois. Si l’échec continue, remboursez hors application (virement).',
        'refund_already_made' => 'Un remboursement d’un autre montant a déjà été fait pour cette demande (sa réponse s’était perdue) : il n’a pas été refait. Vérifiez le tableau de bord Stripe avant tout nouveau remboursement, l’argent est peut-être déjà rendu.',
        'refund_exceeds_paid' => 'Ce montant dépasse ce qui reste encaissé sur la réservation.',
        'not_cancellable_guest' => 'Cette réservation ne peut plus être annulée en ligne. Écrivez à l’hôte depuis la page contact.',
        'refund_failed_guest' => 'Le remboursement n’a pas pu être fait : votre réservation reste confirmée. Réessayez plus tard ; si cela continue, écrivez à l’hôte depuis la page contact.',
        'refund_changed' => 'Le montant remboursé a changé depuis l’ouverture de la page : vérifiez le nouveau montant avant de confirmer.',
        'no_guest_email' => 'L’e-mail du voyageur n’a pas été saisi : ajoutez-le dans la fiche pour lui écrire.',
        'no_rate' => 'Aucun tarif ne couvre toutes ces nuits : indiquez le prix total convenu.',
        'free_stay' => 'Une réservation a toujours un montant : pour un séjour sans montant (usage personnel, logement prêté), fermez plutôt les dates.',
        'not_cancellable' => 'Seule une réservation confirmée peut être annulée.',
        'not_confirmed' => 'Cette réservation n’est pas confirmée : il n’y a pas de confirmation à renvoyer.',
        'block_already_removed' => 'Ce blocage a déjà été retiré.',
        'guest_stay_in_progress' => 'Ce voyageur a un séjour en cours ou à venir : ses données servent encore à la réservation. Anonymisez-le après son départ.',
        'block_not_removable' => 'Seul un blocage manuel peut être retiré : une réservation s’annule, un séjour importé suit sa plateforme.',
    ],
    'dates_unavailable' => 'Ces dates ne sont plus disponibles. Merci d’en choisir d’autres.',
    'captcha_failed' => 'La vérification anti-robot a échoué. Merci de réessayer.',
    'check_out_time' => [
        'not_confirmed' => 'Seule une réservation confirmée peut avoir un départ tardif.',
        'out_of_range' => 'Le départ tardif doit avoir lieu après :check_out et avant l’heure d’arrivée du logement (:check_in).',
    ],
    'sources' => [
        'direct' => 'Site',
        'manual' => 'Saisie à la main',
    ],
    'statuses' => [
        'pending' => 'Paiement en cours',
        'awaiting_approval' => 'À valider',
        'confirmed' => 'Confirmée',
        'completed' => 'Terminée',
        'cancelled' => 'Annulée',
        'expired' => 'Expirée',
        'declined' => 'Refusée',
    ],
];
