<?php

return [
    'ical_conflict' => [
        'title' => 'Conflit de dates : :apartment',
        'body' => ':provider a transmis un séjour (:dates) qui recouvre :count réservation(s) du site. Annulez l’une des deux sans attendre.',
    ],
    'ical_feed_failing' => [
        'title' => 'Calendrier :provider en échec : :apartment',
        'body' => ':failures lectures de suite ont échoué : les nuits de ce logement ne sont plus à jour. Dernière erreur : :error',
    ],
    'ical_empty_calendar_refused' => [
        'title' => 'Calendrier :provider vide refusé : :apartment',
        'body' => 'Le calendrier reçu est vide alors que des nuits étaient bloquées : il est ignoré par précaution. S’il est bien vide chez :provider, confirmez-le depuis l’écran de synchronisation.',
    ],
    'ical_feed_recovered' => [
        'title' => 'Calendrier :provider de nouveau à jour : :apartment',
        'body' => 'La lecture du calendrier fonctionne à nouveau ; les nuits du logement sont à jour.',
    ],
    'booking_awaiting_approval' => [
        'title' => 'Réservation à valider : :apartment',
        'body' => ':guest, :dates, :guests voyageur(s), :total autorisés sur sa carte. Validez ou refusez avant le :deadline : sans réponse, elle sera refusée sans frais.',
    ],
    'approval_reminder' => [
        'title' => 'Rappel : réservation à valider, :apartment',
        'body' => ':guest, :dates, :total autorisés. Sans réponse avant le :deadline, elle sera refusée automatiquement, sans frais pour le voyageur.',
    ],
    'unexpected_capture' => [
        'title' => 'Paiement débité sans réservation : :apartment',
        'body' => 'La carte de :guest a été débitée de :total (:dates) alors que sa réservation n’est plus à valider (refusée ou expirée). Remboursez-le depuis la fiche de la réservation, ou reprenez contact avec lui.',
    ],
    'refund_failed' => [
        'title' => 'Remboursement refusé par la banque : :apartment',
        'body' => 'Le remboursement de :amount à :guest (:dates) a été refusé par sa banque (carte fermée ou expirée, par exemple) : l’argent est revenu sur votre compte Stripe. Contactez le voyageur pour le lui rendre autrement.',
    ],
    'deposit_link' => [
        'paid_title' => 'Caution payée par le voyageur : :apartment',
        'paid' => ':guest (:dates) a payé :amount avec le lien de paiement de la caution.',
        'expired_title' => 'Lien de la caution expiré : :apartment',
        'expired' => ':guest (:dates) n’a pas payé les :amount demandés : le lien a expiré. Depuis la fiche de la réservation, vous pouvez débiter la carte ou envoyer un nouveau lien, si le délai après le départ n’est pas dépassé.',
    ],
    'booking_declined' => [
        'title' => 'Réservation refusée automatiquement : :apartment',
        'timeout' => 'La demande de :guest (:dates) n’a pas été validée dans le délai : elle est refusée, l’autorisation est annulée et les nuits libérées.',
        'platform_stay' => 'Un séjour d’une plateforme occupe les nuits demandées par :guest (:dates) : sa demande est refusée, l’autorisation est annulée.',
        'authorization_canceled' => 'L’autorisation de carte de :guest (:dates) a été annulée chez Stripe : la demande est refusée et les nuits libérées.',
        'host' => 'La demande de :guest (:dates) est refusée.',
        'late_payment' => 'Le paiement de :guest (:dates) n’est pas retenu : nuits prises entre-temps (autre paiement, plateforme), logement retiré du site ou heure d’arrivée passée. L’autorisation est annulée, rien n’est débité.',
    ],
    'booking_cancelled' => [
        'title' => 'Réservation annulée par le voyageur : :apartment',
        'body' => ':guest a annulé son séjour (:dates) depuis sa page de suivi. Remboursé selon le barème : :refunded. Les nuits sont libérées et le ménage est prévenu.',
    ],
    'review_submitted' => [
        'title' => 'Avis à modérer : :apartment',
        'body' => ':name, :rating/5 : « :excerpt »',
    ],
    'contact_message' => [
        'title' => 'Message de :name',
        'body' => ':excerpt',
    ],
    'stay' => [
        'added' => 'Nouveau séjour : :apartment',
        'cancelled' => 'Séjour annulé : :apartment',
        'moved' => 'Séjour déplacé : :apartment',
        'departure_time' => 'Heure de départ changée : :apartment',
        'departure_time_value' => 'Départ à :time.',
        'dates' => 'Arrivée :arrival, départ :departure.',
        'previous' => 'Avant : arrivée :arrival, départ :departure.',
        'guests' => ':count voyageur(s).',
        'turnover' => 'Départ et arrivée le même jour : ménage entre les deux séjours.',
    ],
    'new_device_login' => [
        'title' => 'Connexion de :name depuis un nouvel appareil',
        'body' => ':device, adresse IP :ip.',
    ],
    'daily_summary' => [
        'title' => 'Demain, :date : :count mouvement(s)',
        'body' => 'Départs et arrivées de demain, par logement.',
        'departure' => ':apartment : départ avant :time',
        'arrival' => ':apartment : arrivée à partir de :time:guests',
        'arrival_guests' => ', :count voyageur(s)',
        'blocked' => ':apartment : fermé à partir de demain, pas d’arrivée',
        'occupied' => ':apartment : occupé par des proches à partir de demain',
        'occupied_end' => ':apartment : fin d’occupation par des proches, ménage à prévoir',
    ],
];
