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
        'body' => ':guest, :dates, :guests voyageur(s), :total autorisés sur sa carte. Validez ou refusez sous :hours h : sans réponse, elle sera refusée sans frais.',
    ],
    'late_payment' => [
        'title' => 'Paiement reçu après expiration : :reference',
        'reinstated' => ':guest a payé :total pour :apartment (:dates) après l’expiration de sa réservation. Les nuits étaient libres : elles sont de nouveau bloquées et la réservation est à valider.',
        'canceled' => ':guest a payé :total pour :apartment (:dates) après l’expiration de sa réservation, mais les nuits ont été prises entre-temps. L’autorisation est annulée : rien n’est débité.',
    ],
    'booking_confirmed' => [
        'title' => 'Nouvelle réservation : :apartment',
        'body' => ':guest, :dates, :guests voyageur(s), :total.',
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
