#!/bin/sh
# Démarrage des conteneurs PHP (app, queue, scheduler, migrate) : configuration, routes,
# événements et vues mis en cache d'après les variables d'environnement du conteneur.
set -e
php artisan optimize --no-ansi > /dev/null
exec "$@"
