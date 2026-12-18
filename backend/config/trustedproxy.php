<?php

/*
 * Proxys de confiance, lus par le middleware TrustProxies de Laravel. En recette et en
 * production, le Caddy du VPS relaie au nginx de la stack Docker, qui relaie à PHP-FPM :
 * sans cette confiance, Laravel verrait l'adresse du nginx pour chaque visiteur (limites de
 * débit partagées) et des requêtes en HTTP (liens générés en http://).
 *
 * TRUSTED_PROXIES=* : fait confiance à l'appelant direct (le nginx, seul à joindre PHP-FPM),
 * qui transmet l'en-tête X-Forwarded-For posé par Caddy avec la vraie adresse du visiteur.
 * Vide en local : aucun proxy.
 */
return [
    'proxies' => env('TRUSTED_PROXIES'),
];
