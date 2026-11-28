# Documentation

- [Spécifications techniques](https://claude.ai/artifact/Ra1hBHiuU4Cx6hdkW8rdqV) : document de référence (architecture, modèle de données, règles de prix, iCal, Stripe).
- [Maquette](https://claude.ai/artifact/9po5xhZyae3mjDVyJM6mor) : écrans publics et back-office.
- [Backlog](https://github.com/Monnetkevin/Booking-Thomas/issues) : issues regroupées en 9 jalons.
- [API (OpenAPI 3.1)](openapi.json) : routes publiques et admin, générées par Scramble (voir ci-dessous).

## Documentation de l'API

Générée par [Scramble](https://scramble.dedoc.co) à partir des routes, FormRequests et Resources :
la documentation suit le code, rien n'est écrit à la main.

- Consulter : http://localhost:8000/docs/api (en local seulement ; fermée en recette et en production).
- Mettre à jour le fichier versionné après une modification de l'API :

  ```sh
  docker compose exec app php artisan scramble:export --path=storage/app/openapi.json && mv backend/storage/app/openapi.json docs/openapi.json
  ```

Les deux avertissements de l'export (préférences de notification, recherche rapide) sont connus :
le type exact n'est pas déduit, la route reste documentée.

## Conventions

- Dates de séjour en `date` (sans heure) ; un séjour occupe `[arrivée, départ[`.
- Montants en entiers, en centimes d'euro.
- Toute nuit occupée est une ligne de `availability_blocks` ; PostgreSQL refuse deux blocs actifs qui se recouvrent.
- Les prix sont toujours calculés par le serveur (`PriceCalculator`), jamais par le navigateur.
