# Recette et production sur le VPS du projet

Ubuntu 26.04, Docker, trois stacks indépendantes :

```
visiteur ──HTTPS──▶ booking-caddy      deploy/caddy-prod, seul à publier des ports (80, 443)
                     └─ réseau booking-edge
                         ├─▶ booking-staging   ~/booking-staging, branche staging
                         └─▶ booking-prod      ~/booking-prod, branche main
```

| Adresse | Site | Accès |
|---|---|---|
| `staging.lespetitscoconsdumans.fr` | Recette | Toujours par mot de passe |
| `lespetitscoconsdumans.fr` | Production | Page « site en construction » jusqu'à l'ouverture ; mot de passe par `/admin` |
| `www.lespetitscoconsdumans.fr` | Redirigé vers la production | |
| `jeu.lespetitscoconsdumans.fr` | Quiz du réveillon (`deploy/jeu`) | Régie et télé par jeton, voir [`jeu/README.md`](../jeu/README.md) |

Prérequis : SSH par clé, pare-feu (22, 80, 443), swap et Docker installés ; les trois adresses ont un
enregistrement `A` vers le VPS, sans `AAAA`.

## 1. Caddy

```bash
git clone -b staging https://github.com/Monnetkevin/Booking-Thomas.git ~/booking-staging
docker network create booking-edge
sudo mkdir -p /var/log/caddy        # doit appartenir à root, sinon Caddy ne démarre pas

cd ~/booking-staging/deploy/caddy-prod
cp .env.example .env && chmod 600 .env
docker run --rm -it caddy:2-alpine caddy hash-password    # mot de passe d'accès aux sites fermés
nano .env                           # coller le résultat dans ACCES_HACHE, entre les apostrophes
docker compose up -d
docker compose logs -f              # « certificate obtained successfully » pour les trois adresses
```

`https://staging.lespetitscoconsdumans.fr` demande le mot de passe, puis répond 502 tant que la
recette n'est pas démarrée : c'est normal.

Le Caddy des deux sites est lancé depuis le clone de la recette. Après une mise à jour de ses
fichiers : `docker compose up -d --force-recreate` dans ce dossier.

### Page « site en construction »

`conf/construction/index.html`, lue directement par Caddy : un déploiement de la recette la met à
jour sans redémarrage. Compte à rebours jusqu'au 24 décembre à 21 h (heure du serveur), puis une
surprise que seul le client ouvre, en scannant son QR code (`https://lespetitscoconsdumans.fr/#<code>`)
ou en saisissant son code. Le message est chiffré dans la page avec ce code : le dépôt étant public,
ni le code ni le message en clair ne sont versionnés. Pour changer l'un ou l'autre :

```bash
node deploy/caddy-prod/sceller-surprise.mjs --message ~/surprise.html [--code ABCD-EFGH-JKLM]
```

Le script affiche le code et l'adresse du QR code ; committer ensuite `index.html`. Ne pas ouvrir la
production (`SITE_FERME=non`) avant la révélation : la page ne serait plus servie.

### Quiz du réveillon

Stack à part (`deploy/jeu`, projet `booking-jeu`) sur le réseau `booking-edge`. Les questions et les
médias sont dans `/srv/quiz-cocons`, hors du dépôt. Installation, format des questions et liste du
soir : [`jeu/README.md`](../jeu/README.md).

## 2. Recette

```bash
cd ~/booking-staging/deploy
cp .env.example .env
cp backend.env.example backend.env
chmod 600 .env backend.env
openssl rand -hex 24                # → POSTGRES_PASSWORD dans .env
nano .env

docker compose build
docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show   # → APP_KEY
nano backend.env                    # APP_KEY, ADMIN_EMAIL, ADMIN_PASSWORD, MAIL_*, STRIPE_*

docker compose up -d
docker compose ps -a                # migrate « Exited (0) », les autres « running »
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan users:create-superadmin <e-mail> --name="Kevin"
```

- **E-mails** : domaine authentifié dans Brevo (enregistrements à copier dans la zone DNS d'OVH).
  Un seul enregistrement SPF par domaine : compléter celui d'OVH, ne pas en ajouter un second.
  Créer chez OVH la boîte ou la redirection `reservation@`, sinon les réponses sont perdues.
- **Stripe** : clé restreinte et webhook en mode **test**, décrits dans [`README.md`](README.md)
  (« Premier déploiement »), avec l'adresse
  `https://staging.lespetitscoconsdumans.fr/api/stripe/webhook`.

## 3. fail2ban du site

Seulement après l'étape 1, une fois `https://lespetitscoconsdumans.fr` visité : les prisons lisent
les journaux de Caddy, et fail2ban ne démarre pas s'ils manquent.

```bash
sudo ls -l /var/log/caddy           # booking-staging-access.log et booking-prod-access.log
cd ~/booking-staging/deploy/fail2ban
sudo cp filter-booking-login.conf /etc/fail2ban/filter.d/booking-login.conf
sudo cp filter-booking-scan.conf /etc/fail2ban/filter.d/booking-scan.conf
sudo cp jail-booking.local /etc/fail2ban/jail.d/booking.local
sudo fail2ban-client -t && sudo systemctl restart fail2ban
sudo fail2ban-client status         # booking-login, booking-scan, sshd
```

## 4. Essais en recette

- [x] Connexion à `/admin` et double authentification
- [x] Un logement de test avec photos
- [x] Réservation payée avec une carte de test, validée, puis remboursée
- [ ] E-mails reçus, hors du dossier indésirables ; une réponse arrive bien à `reservation@`

Puis arrêter l'ancienne recette sur le VPS personnel et supprimer son webhook de test dans Stripe.

## 5. Production, fermée

Une fois la recette validée et `staging` fusionnée dans `main` :

```bash
git clone -b main https://github.com/Monnetkevin/Booking-Thomas.git ~/booking-prod
cd ~/booking-prod/deploy
cp .env.example .env
cp backend.env.production.example backend.env
chmod 600 .env backend.env
```

Dans `.env` : `COMPOSE_PROJECT_NAME=booking-prod`, un **autre** mot de passe PostgreSQL et la vraie
clé Turnstile publique. La suite est celle de l'étape 2, depuis `docker compose build`, avec une
nouvelle `APP_KEY` et une clé SMTP Brevo propre à la production.

Surveiller `https://lespetitscoconsdumans.fr/up` (UptimeRobot, Better Stack…).

L'hôte saisit ensuite ses logements et relie Airbnb et Booking.com. **Aucune réservation d'essai en
production** : elle fermerait de vraies nuits sur ces plateformes. Les essais se font en recette,
sans y relier les vrais calendriers.

## 6. Ouverture

- [ ] Une sauvegarde a été restaurée avec succès ([`sauvegarde/README.md`](sauvegarde/README.md), #69)
- [ ] Textes légaux relus, logements et prix vérifiés par l'hôte
- [ ] Clés Stripe **réelles** et webhook `https://lespetitscoconsdumans.fr/api/stripe/webhook` dans
      `~/booking-prod/deploy/backend.env`, puis `docker compose up -d` (#85)

```bash
cd ~/booking-staging/deploy/caddy-prod
nano .env                           # SITE_FERME=non
docker compose up -d
curl -sI https://lespetitscoconsdumans.fr | grep -iE '^HTTP|x-robots-tag'   # 200, sans X-Robots-Tag
```

Faire aussitôt un paiement réel de contrôle, puis le rembourser depuis la fiche de la réservation.
Pour refermer : `SITE_FERME=oui`, puis `docker compose up -d`.

## Mise à jour

`~/booking-staging/deploy/deploy.sh` ou `~/booking-prod/deploy/deploy.sh`, l'un après l'autre (voir
[`README.md`](README.md), « Mise à jour »).
