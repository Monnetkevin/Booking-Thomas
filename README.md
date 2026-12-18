# Booking Thomas

Site vitrine et gestion d'appartements en location courte durée : réservation directe avec paiement Stripe,
synchronisation des calendriers Airbnb par iCal et back-office pour l'hôte.

- **Spécifications** : voir `docs/` et la spec technique partagée.
- **Backlog** : [issues GitHub](https://github.com/Monnetkevin/Booking-Thomas/issues), regroupées en 9 jalons.

## Structure du dépôt

| Dossier     | Contenu                                                                  |
|-------------|--------------------------------------------------------------------------|
| `backend/`  | API JSON Laravel (PHP 8.4, Sanctum, PostgreSQL, Redis)                   |
| `frontend/` | SPA React + TypeScript (Vite, Tailwind, React Router, TanStack Query) : site public et `/admin` |
| `infra/`    | Docker de développement, images et nginx de recette/production |
| `deploy/`   | Stack Docker du VPS (recette, production) : voir `deploy/README.md` |
| `docs/`     | Documentation technique et décisions                                     |

## Démarrage en local

Prérequis : Docker (avec Compose), Node.js 22+ et npm.

```bash
# 1. API : dépendances PHP et clé, puis services (PHP, PostgreSQL, Redis, Mailpit)
cp backend/.env.example backend/.env
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d                                  # API, base, Redis, Mailpit et SPA (Vite)
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan storage:link   # photos publiques
docker compose exec app php artisan db:seed --class=DemoSeeder   # facultatif : 5 logements de démonstration

# Site : http://localhost:5173 (le service frontend installe ses dépendances au premier démarrage)
# Pour lancer Vite hors Docker à la place : cd frontend && npm install && npm run dev
```

| Service                  | URL                       |
|--------------------------|---------------------------|
| SPA (Vite)               | http://localhost:5173     |
| API Laravel              | http://localhost:8000/api |
| Mailpit (e-mails reçus)  | http://localhost:8025     |
| Aperçu des e-mails et du PDF | http://localhost:8000/dev/mails (local uniquement) |

Le service `queue` traite les tâches de fond (conversions des photos en WebP et AVIF, e-mails).
Le service `scheduler` lance les tâches planifiées (expiration des réservations non payées au bout de 30 minutes…).
| PostgreSQL               | localhost:5432            |

Un port déjà pris par un autre projet ? Créez un fichier `.env` à la racine (à côté de `docker-compose.yml`) avec par exemple `MAILPIT_UI_PORT=8027` ; variables disponibles : `APP_PORT`, `FRONTEND_PORT`, `PGSQL_PORT`, `REDIS_PORT`, `MAILPIT_UI_PORT`.

Vite relaie `/api` et `/sanctum` vers Laravel : la SPA et l'API partagent la même origine, sans CORS.

Compte admin créé par le seeder : variables `ADMIN_EMAIL` et `ADMIN_PASSWORD` de `backend/.env`.

## Commandes utiles

```bash
# Backend
docker compose exec app php artisan test     # tests Pest (sur PostgreSQL)
docker compose exec app vendor/bin/pint      # style
docker compose exec app vendor/bin/phpstan   # analyse statique (Larastan)
# Réservation de bout en bout : clés Stripe de test (STRIPE_SECRET, STRIPE_WEBHOOK_SECRET),
# webhooks relayés par `stripe listen --forward-to localhost:8000/api/stripe/webhook`, carte de test,
# puis validation par l'admin dans le back-office (jamais de confirmation sans paiement).

# Frontend
npm run lint && npm run typecheck && npm test && npm run build
```

## Façon de travailler

| Branche | Rôle | Alimentée par |
|---|---|---|
| `jalon-N/<nom>` | Travail d'un jalon, un commit par issue (`Closes #12`) | — |
| `develop` | Intégration, branche par défaut | PR depuis les branches de jalon |
| `staging` | Recette avec le client (environnement de test, clés Stripe de test) — créée au moment de la recette | PR depuis `develop` |
| `main` | Production | PR depuis `staging` (ou `develop` avant la recette) |

`develop`, `staging` et `main` sont protégées : pull request obligatoire et CI verte.
