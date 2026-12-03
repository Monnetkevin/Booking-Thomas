# Déploiement sur le VPS (recette, puis production)

Stack Docker distincte du `docker-compose.yml` de développement à la racine. Le VPS héberge
déjà une autre application (app-enveloppe) dont le **Caddy occupe les ports 80/443** : cette
stack ne publie aucun port, et ce Caddy lui relaie le domaine par un réseau Docker partagé.

```
visiteur ──HTTPS──▶ Caddy d'app-enveloppe (certificats Let's Encrypt)
                     └─ réseau booking-edge ─▶ web   nginx : SPA, photos, en-têtes de sécurité
                                                └─▶ app   PHP-FPM (Laravel)
                    réseau interne : migrate (au démarrage), queue, scheduler, pgsql, redis
```

Recette : `https://staging-bookingthomas.monnetkevin.fr`, branche `staging`, jamais indexée
(`X-Robots-Tag`), e-mails écrits dans les logs, Turnstile en clés de test Cloudflare.

## 1. DNS

Enregistrement `A` de `staging-bookingthomas.monnetkevin.fr` vers l'IPv4 du VPS, **avant** de
relancer Caddy (sinon il ne peut pas obtenir le certificat). Pas d'`AAAA`.

```bash
dig +short staging-bookingthomas.monnetkevin.fr   # doit renvoyer l'IP du VPS
```

## 2. Réseau partagé et site Caddy (une seule fois)

```bash
git clone -b staging https://github.com/Monnetkevin/Booking-Thomas.git ~/booking-staging
docker network create booking-edge
```

Dans `app-enveloppe/deploy/`, relier son Caddy à ce réseau par un fichier propre au VPS
(chargé automatiquement par `docker compose`, à ne pas commiter dans app-enveloppe) :

```bash
cat > docker-compose.override.yml <<'EOF'
# Réseau partagé avec la stack Booking Thomas (booking-thomas/deploy/README.md)
services:
  web:
    networks: [default, booking-edge]
networks:
  booking-edge:
    external: true
EOF
```

Puis y ajouter le site, copié depuis ce dépôt, et recréer Caddy (quelques secondes
de coupure pour app-enveloppe) :

```bash
cp ~/booking-staging/deploy/caddy/booking-staging.caddy.example sites/booking-staging.caddy
docker compose up -d --force-recreate web
```

Tant que la stack Booking n'est pas démarrée, l'adresse répond 502 : c'est normal.

## 3. Premier déploiement

Prérequis : Docker et le plugin compose (déjà là pour app-enveloppe).

```bash
cd ~/booking-staging/deploy

cp .env.example .env               # COMPOSE_PROJECT_NAME, POSTGRES_PASSWORD, clé Turnstile publique
cp backend.env.example backend.env # Laravel : APP_KEY, compte admin…
chmod 600 .env backend.env

docker compose build
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
# → copier la valeur dans APP_KEY de backend.env ; renseigner aussi POSTGRES_PASSWORD (.env),
#   ADMIN_EMAIL et ADMIN_PASSWORD (backend.env)

docker compose up -d
docker compose ps -a                         # migrate « Exited (0) », les autres « running »
docker compose exec app php artisan db:seed --force   # compte admin, réglages, équipements
```

Ouvrir `https://staging-bookingthomas.monnetkevin.fr/admin`, se connecter, puis saisir les
logements. Ne relier les vrais calendriers Airbnb / Booking.com à la recette que si c'est voulu :
leurs dates s'y bloqueraient, et la recette exporterait ses propres réservations de test.

## Mise à jour

Après fusion dans `staging` :

```bash
cd ~/booking-staging && git pull
cd deploy && docker compose up -d --build   # migrations jouées par le conteneur migrate
docker image prune -f
```

Changer la clé Turnstile publique demande `--build` (elle est inscrite dans la SPA).

## Commandes utiles

```bash
docker compose logs -f app queue scheduler   # erreurs Laravel, e-mails (MAIL_MAILER=log)
docker compose logs -f web                   # accès nginx
docker compose exec app php artisan schedule:list
docker compose exec app php artisan bookings:confirm BT-…   # confirmer sans paiement (avant Stripe)
docker compose up -d                         # après modification de backend.env
```

## Supervision

- **Erreurs par e-mail** : avec `LOG_STACK=stderr,alerte` (voir `backend.env.example`), chaque
  erreur du serveur (site, file d'attente, tâches planifiées) part par e-mail à `ALERT_EMAIL`, ou
  à `ADMIN_EMAIL` s'il est vide, au plus une fois par heure pour la même erreur (même exception
  au même endroit). Tant que `MAIL_MAILER=log`, aucune alerte ne part : l'erreur est seulement
  dans `docker compose logs`. Un envoi qui échoue n'empêche jamais le site de répondre. Sur une installation
  existante, reporter `LOG_CHANNEL=stack`, `LOG_STACK=stderr,alerte` et `ALERT_EMAIL=` dans
  `backend.env`, puis `docker compose up -d`.
- **Sonde externe** : `https://<domaine>/up` répond 200 si Laravel, PostgreSQL et Redis
  répondent, 500 sinon. La surveiller avec un service gratuit (UptimeRobot, Better Stack…),
  contrôle toutes les 5 minutes, alerte par e-mail ; le site entier hors ligne (VPS, Caddy,
  nginx) n'enverrait sinon aucun e-mail.

## Plus tard

- **E-mails** : SMTP Brevo dans `backend.env` (voir les commentaires), puis `docker compose up -d`.
- **Sauvegardes** (#69) : volumes `booking-staging_pgsql-data` (base) et `booking-staging_storage`
  (photos).
- **Production** : second clone sur la branche `main` avec `COMPOSE_PROJECT_NAME=booking-prod`,
  son domaine dans `backend.env`, les vraies clés Turnstile et un site Caddy
  `reverse_proxy booking-prod-web:80` sans `X-Robots-Tag`.
