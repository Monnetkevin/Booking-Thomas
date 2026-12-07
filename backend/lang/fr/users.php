<?php

return [
    'errors' => [
        'inactive_account' => 'Ce compte est désactivé : réactivez-le avant de lui envoyer un lien.',
        'superadmin_exists' => 'Un compte super admin existe déjà : il ne peut y en avoir qu’un.',
    ],
    'two_factor' => [
        'already_enabled' => 'La double authentification est déjà activée. Seul le super admin peut la réinitialiser.',
        'not_started' => 'Commencez par afficher le QR code de la double authentification.',
        'not_enabled' => 'La double authentification n’est pas activée sur ce compte.',
        'invalid_code' => 'Ce code n’est pas valable.',
        'setup_required' => 'Activez la double authentification pour accéder à l’administration.',
        'session_expired' => 'La connexion a expiré : saisissez de nouveau votre e-mail et votre mot de passe.',
    ],
    'password' => [
        'invalid_link' => 'Ce lien n’est plus valable. Demandez-en un nouveau à l’administrateur du site.',
    ],
];
