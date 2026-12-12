# Mise en production sur le VPS OVH (#68, #70) — design court

Choix validés par l'utilisateur le 2026-12-12 : installation fermée d'abord, Caddy dans sa propre
stack, back-office gardé sur `/admin`. Les points marqués *(proposé)* restent à confirmer.

## Intention
Installer le site sur son vrai domaine, `lespetitscoconsdumans.fr`, sans l'ouvrir aux voyageurs :
vérifier HTTPS, e-mails, paiement et sauvegardes sans risque, puis ouvrir.

## Point de départ
- VPS OVH dédié : Ubuntu 26.04, 3,7 Go de mémoire, 38 Go de disque, Docker. SSH par clé, ufw et
  fail2ban (SSH) en place. Le domaine et `www` pointent dessus, sans `AAAA`.
- La recette reste sur le VPS personnel, derrière le Caddy d'app-enveloppe : rien n'y change.
- La stack `deploy/` et `deploy.sh` servent déjà à toute branche et à tout nom de projet. Il manque
  un Caddy : ce VPS n'en a pas.

## Objectifs / hors périmètre
- Objectifs : stack Caddy, exemples de configuration de production, guide pas à pas, e-mails
  envoyés depuis le domaine.
- Hors périmètre : sauvegardes (#69, design à part, **obligatoires avant l'ouverture**), clés Stripe
  réelles (#85), déploiement automatique, sous-domaine d'administration.
- Anti-objectifs : modifier le code de l'application ou la stack de recette ; mettre un secret dans
  le dépôt, qui est public.

## Approches
- **Caddy dans sa propre stack** (retenue) : même stack de site en recette et en production, un
  déploiement ne coupe pas Caddy. Deux stacks à démarrer la première fois.
- Caddy dans la stack du site : écartée, la production ne fonctionnerait plus comme la recette.
- Caddy installé sur Ubuntu : écartée, port local à publier et configuration hors du dépôt.
- Back-office sur un sous-domaine : écartée, gain modeste (session, rôle et double authentification
  sont vérifiés par l'API) pour des cookies, liens et tests à revoir.

## Design
### Caddy (`deploy/caddy-prod/`)
- `docker-compose.yml` : image `caddy:2-alpine`, ports 80 et 443 (TCP, et UDP 443 pour HTTP/3), seul
  conteneur du serveur à publier des ports. Réseau externe `booking-edge`. Volume pour les
  certificats, `/var/log/caddy` monté pour fail2ban.
- `conf/Caddyfile`, **dossier** monté et non fichier seul : un fichier remplacé par `git pull` ou un
  éditeur ne serait plus vu par le conteneur.
- `www` redirige vers le domaine nu (301). Le domaine relaie vers `booking-prod-web:80`, avec la même
  limite d'envoi (210 Mo) et le même journal JSON qu'en recette, dans `booking-prod-access.log`.
- Site fermé : mot de passe commun (`basic_auth`) et `X-Robots-Tag: noindex, nofollow`. Restent
  libres `/api/stripe/webhook`, `/ical/*` et `/up`. L'en-tête du mot de passe n'est pas transmis au site.
- `.env` (non versionné) : `SITE_FERME`, identifiant et mot de passe haché, entre apostrophes
  car le hachage contient des `$`. L'ouverture se fait en changeant `SITE_FERME`, puis en
  recréant Caddy (`docker compose up -d`), sans modifier un fichier versionné : `deploy.sh` refuse un dépôt modifié.

### Site
- Clone de `main` dans `~/booking-prod`, `COMPOSE_PROJECT_NAME=booking-prod`, mis à jour par `deploy.sh`.
- `deploy/backend.env.production.example` : `APP_ENV=production`, adresses et cookies du domaine,
  SMTP, clés Stripe de test pendant la fermeture. Vraies clés Turnstile, limitées au domaine.

### E-mails
- Envoi par Brevo, avec un compte propre au site et non le compte personnel de la recette *(proposé)*.
- Expéditeur `reservation@lespetitscoconsdumans.fr` *(proposé)*. Les `MX` restent chez OVH : créer
  cette boîte ou une redirection, sinon les réponses des voyageurs sont perdues.
- DNS : enregistrements DKIM et de vérification donnés par Brevo, puis DMARC en `p=none` au début.
  Un seul enregistrement SPF par domaine : modifier celui d'OVH si Brevo le demande, ne pas en
  ajouter un second.

### fail2ban
Prisons `booking-login` et `booking-scan` existantes, installées après le premier journal de Caddy :
fail2ban ne démarre pas si le fichier manque.

### Guide (`deploy/PRODUCTION.md`)
1. Préparer le serveur (SSH, pare-feu, swap, Docker), testé sur ce VPS le 2026-12-12.
2. Installer le site puis Caddy, créer les comptes, poser fail2ban et la sonde sur `/up`.
3. **Essais** : parcours complet avec Stripe en test, e-mails reçus et non classés en indésirables.
4. **Remise à zéro** de la base de production, avant toute vraie donnée : réservations d'essai,
   statistiques et nuits bloquées disparaissent.
5. Saisie des logements par l'hôte. **Plus aucune réservation d'essai ensuite**, et calendriers Airbnb
   et Booking.com reliés seulement ici : une réservation d'essai y fermerait de vraies nuits.
6. **Ouverture**, si la liste est complète : sauvegarde restaurée avec succès, recette validée, textes
   légaux relus, clés Stripe réelles et webhook (#85), puis `SITE_FERME` désactivé et un paiement
   réel de contrôle, remboursé.

## Livraison
Branche `jalon-10/production`, issue de `jalon-12/paiement-stripe` : la PR #216 doit être fusionnée
d'abord. Puis `develop` → `staging` (recette de Stripe) → `main`, que le VPS installe.

## Vérifié
Dans un conteneur jetable (Caddy 2.11.9, HTTP seul) : accès refusé sans mot de passe, y compris par
`/up/../admin` et `/ical/%2e%2e/admin` ; les trois adresses libres répondent ; plus ni mot de passe ni
`noindex` après l'ouverture. Certificats, e-mails et DNS se vérifient sur le VPS.

## Laissé au constructeur
Écriture de l'interrupteur `SITE_FERME` dans le Caddyfile, découpage du guide, commandes exactes.
