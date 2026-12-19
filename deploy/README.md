# Déploiement sur le VPS personnel (ancienne recette)

> **VPS du projet** (recette et production sur `lespetitscoconsdumans.fr`) : suivre
> [`PRODUCTION.md`](PRODUCTION.md), qui renvoie ici pour les réglages communs (Stripe, mise à jour,
> supervision, fail2ban). Les étapes 1 et 2 ci-dessous ne concernent que l'ancien serveur.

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
    # Journaux d'accès du site, lus par fail2ban sur le VPS (« Durcissement du VPS »)
    volumes:
      - /var/log/caddy:/var/log/caddy
networks:
  booking-edge:
    external: true
EOF
```

Puis y ajouter le site, copié depuis ce dépôt, et recréer Caddy (quelques secondes
de coupure pour app-enveloppe) :

```bash
sudo mkdir -p /var/log/caddy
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

Compte super admin (un seul, gère les comptes admin, le journal d'audit et les erreurs, sans
accès aux données du site) : il reçoit un lien pour choisir son mot de passe.

```bash
docker compose exec app php artisan users:create-superadmin <e-mail> --name="Kevin"
```

Double authentification : obligatoire pour l'admin et le super admin, activée à leur première
connexion (QR code à scanner). Téléphone perdu sans code de secours : le super admin la
réinitialise depuis `/admin/securite` ; pour le super admin lui-même, en secours sur le VPS :

```bash
docker compose exec app php artisan users:reset-two-factor <e-mail>
```

Stripe (tableau de bord Stripe, en mode test pour la recette) :

- **Clé restreinte** (`STRIPE_SECRET`, `rk_…`) : droits en écriture sur *Checkout Sessions*,
  *PaymentIntents* (ouverture et fermeture de la page de paiement, débit, annulation, relecture)
  et *Charges and Refunds* (remboursements ; sans ce droit, toute annulation ou tout remboursement
  d'une réservation payée par carte échoue) ; pour la caution, écriture sur *Customers* (client
  créé avec la carte enregistrée, supprimé quand elle ne sert plus) et *PaymentMethods* (carte
  retrouvée au moment du débit).
- **Webhook** : Développeurs → Webhooks → ajouter un endpoint
  `https://<domaine>/api/stripe/webhook` avec exactement ces cinq événements, puis copier son
  secret (`whsec_…`) dans `STRIPE_WEBHOOK_SECRET` :
  `checkout.session.completed`, `checkout.session.expired`, `payment_intent.succeeded`,
  `payment_intent.canceled`, `refund.failed`. Sans `payment_intent.succeeded` et
  `payment_intent.canceled`, une annulation n'est jamais enregistrée et une validation
  interrompue après le débit n'est jamais confirmée ; sans `checkout.session.expired`, un lien de
  paiement de la caution resté impayé bloque tout autre débit ; sans `refund.failed`, un remboursement
  refusé après coup par la banque du voyageur reste affiché comme versé.
- **Remboursements** : toujours depuis la fiche de la réservation, jamais depuis le tableau de
  bord Stripe (l'application ne les verrait pas, et compterait mal les suivants).

Ouvrir `https://staging-bookingthomas.monnetkevin.fr/admin`, se connecter, puis saisir les
logements. Ne relier les vrais calendriers Airbnb / Booking.com à la recette que si c'est voulu :
leurs dates s'y bloqueraient, et la recette exporterait ses propres réservations de test.

## Mise à jour

Après fusion dans `staging` :

```bash
~/booking-staging/deploy/deploy.sh
```

Le script récupère la branche (avance rapide seulement), reconstruit les images, joue les
migrations, relance la stack, vérifie que le site répond sur `/up`, puis supprime les anciennes
images. Il s'arrête à la première erreur et affiche les journaux utiles. Si la construction ou
les migrations échouent, l'ancienne version reste en ligne et le dépôt revient sur elle ; les
migrations déjà passées restent toutefois appliquées : écrire des migrations que l'ancienne
version supporte (ajouts plutôt que renommages ou suppressions). Il refuse de tourner si le
dépôt du VPS a des modifications locales ou n'est sur aucune branche.

Une version qui ajoute un événement Stripe au webhook (liste plus haut) demande de l'ajouter
aussi à l'endpoint existant : Développeurs → Webhooks → l'endpoint → Modifier les événements.

Changer la clé Turnstile publique demande de reconstruire (elle est inscrite dans la SPA) :
relancer le script suffit.

### Revenir à la version précédente

Le script affiche la version déployée et la précédente (`avant : …`), et la commande de retour
si le site ne répond pas après le démarrage. Pour y revenir :

```bash
cd ~/booking-staging && git reset --hard <version précédente>
cd deploy && docker compose up -d --build
```

Les migrations ne sont pas annulées : une version précédente doit fonctionner avec la base
migrée. Le déploiement suivant (`deploy.sh`) revient sur la dernière version de la branche.

## Commandes utiles

```bash
docker compose logs -f app queue scheduler   # erreurs Laravel, e-mails (MAIL_MAILER=log)
docker compose logs -f web                   # accès nginx
docker compose exec app php artisan schedule:list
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
- **Erreurs récentes** : toujours écrites aussi dans `storage/logs/errors-AAAA-MM-JJ.log` (JSON,
  30 jours, volume `storage`), lues par le super admin sous `/admin/securite/erreurs`. Rien à
  configurer : le canal `errors` s'ajoute de lui-même à `LOG_STACK`.
- **Journal de sécurité** : échecs et blocages de connexion, codes de double authentification
  faux, réinitialisations (adresse e-mail, IP, navigateur), dans
  `storage/logs/security-AAAA-MM-JJ.log` (JSON, 90 jours, volume `storage`), lus par le super
  admin sous `/admin/securite/connexions` (30 derniers jours).
- **Sonde externe** : `https://<domaine>/up` répond 200 si Laravel, PostgreSQL et Redis
  répondent, 500 sinon. La surveiller avec un service gratuit (UptimeRobot, Better Stack…),
  contrôle toutes les 5 minutes, alerte par e-mail ; le site entier hors ligne (VPS, Caddy,
  nginx) n'enverrait sinon aucun e-mail.

## Durcissement du VPS

Une seule fois par serveur (recette, puis celui du client), sous Ubuntu 24.04 : SSH par clé
seulement, pare-feu, et bannissement des adresses qui s'acharnent sur la connexion du
back-office ou cherchent des pages au hasard. Rien à changer dans l'application.

> **Ne pas se bloquer dehors.** Garder une session SSH ouverte pendant toute la manipulation, et
> tester chaque changement depuis un **second** terminal avant de fermer le premier. En cas de
> blocage, la console de secours de l'hébergeur (OVH : KVM) permet de revenir en arrière.

Port SSH : 22, celui d'Ubuntu. Pour vérifier celui du serveur : `sudo ss -tlnp | grep sshd`.
S'il est différent, remplacer `OpenSSH` par `<port>/tcp` dans les commandes `ufw` ci-dessous.

### 1. SSH par clé, root interdit

Vérifier d'abord que la connexion par clé fonctionne (`ssh <utilisateur>@<serveur>` sans mot
de passe demandé ; sinon `ssh-copy-id <utilisateur>@<serveur>` depuis son poste). Puis :

```bash
sudo tee /etc/ssh/sshd_config.d/00-durcissement.conf >/dev/null <<'CONF'
# Lu avant 50-cloud-init.conf : sshd garde la première valeur trouvée pour chaque option.
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
CONF
sudo sshd -t && sudo systemctl restart ssh
sudo sshd -T | grep -Ei '^(permitrootlogin|passwordauthentication|kbdinteractiveauthentication)'
# → permitrootlogin no, passwordauthentication no, kbdinteractiveauthentication no
```

Le nom `00-…` compte : l'image cloud d'Ubuntu pose `PasswordAuthentication yes` dans
`50-cloud-init.conf`, qui l'emporterait sur un fichier lu après lui. Tester une nouvelle
connexion dans un second terminal avant de continuer.

### 2. Pare-feu (ufw) : SSH, HTTP, HTTPS

```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow OpenSSH        # AVANT d'activer : sinon la session en cours est coupée
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
sudo ufw status verbose
```

Docker contourne ufw pour les ports qu'il publie : vérifier que seul le Caddy publie des ports
(80 et 443), aucune base ni aucun autre service sur `0.0.0.0` :

```bash
docker ps --format '{{.Names}}\t{{.Ports}}'
```

### 3. Journal d'accès du Caddy

Le site Caddy (`deploy/caddy/*.caddy.example`) écrit un journal JSON dans
`/var/log/caddy/booking-<staging|prod>-access.log`, dossier monté depuis le VPS par le
`docker-compose.override.yml` d'app-enveloppe (§ 2). Sur une installation existante : ajouter
le volume à l'override et le bloc `log` au site, puis :

```bash
sudo mkdir -p /var/log/caddy
cd <dossier deploy d'app-enveloppe> && docker compose up -d --force-recreate web
curl -s -o /dev/null https://staging-bookingthomas.monnetkevin.fr/
sudo tail -n 1 /var/log/caddy/booking-staging-access.log   # une ligne JSON par requête
```

Ce journal contient les adresses IP des visiteurs (Caddy masque cookies et en-têtes
d'authentification) : 5 fichiers de 20 Mo au plus, les plus anciens supprimés.

### 4. fail2ban

Deux prisons, fichiers dans `deploy/fail2ban/` :

| Prison | Déclencheur | Bannissement |
|---|---|---|
| `booking-login` | 10 refus (422/429) sur `POST /api/auth/login` ou `/api/auth/two-factor` en 10 min | 1 h |
| `booking-scan` | 30 pages inexistantes (404) en 1 min, hors `/api/`, `/assets/` et `/storage/` | 24 h |

Le bannissement porte sur la chaîne `DOCKER-USER` : les ports du Caddy, publiés par Docker, ne
passent pas par la chaîne `INPUT` habituelle. TCP et UDP sont bloqués (HTTP/3 passe par UDP 443). La prison `sshd` d'Ubuntu reste active pour SSH.

```bash
sudo apt install -y fail2ban
cd ~/booking-staging/deploy/fail2ban
sudo cp filter-booking-login.conf /etc/fail2ban/filter.d/booking-login.conf
sudo cp filter-booking-scan.conf /etc/fail2ban/filter.d/booking-scan.conf
sudo cp jail-booking.local /etc/fail2ban/jail.d/booking.local
# Facultatif : son adresse IP fixe dans ignoreip (/etc/fail2ban/jail.d/booking.local)

# Les filtres reconnaissent-ils le journal ? (« matched » attendu après quelques refus)
sudo fail2ban-regex /var/log/caddy/booking-staging-access.log /etc/fail2ban/filter.d/booking-login.conf

sudo systemctl enable fail2ban && sudo systemctl restart fail2ban
sudo fail2ban-client status booking-login
sudo fail2ban-client status booking-scan
```

Débannir une adresse (soi-même après trop d'essais, par exemple) :

```bash
sudo fail2ban-client set booking-login unbanip <adresse>
```

Indépendamment de fail2ban, l'application bloque déjà un compte après 5 essais par minute
depuis la même adresse, 20 en 15 minutes toutes adresses confondues, et exige le captcha après
3 échecs depuis une adresse.

## Plus tard

- **Sauvegardes** (#69) : voir [`sauvegarde/README.md`](sauvegarde/README.md).
