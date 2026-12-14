# Recette et production sur le VPS OVH (#68, #70) — design court

Choix validés par l'utilisateur le 2026-12-12 : installation fermée d'abord, Caddy dans sa propre
stack, back-office gardé sur `/admin`, recette déplacée sur ce VPS, compte Brevo du VPS déjà créé. Les points marqués *(proposé)* restent à confirmer.

## Intention
Réunir recette et production sur le VPS du projet. La recette s'installe d'abord et sert de
répétition : HTTPS, e-mails et paiement de test y sont vérifiés. La production s'installe ensuite de
la même façon sur `lespetitscoconsdumans.fr`, fermée aux voyageurs jusqu'à l'ouverture.

## Point de départ
- VPS OVH dédié : Ubuntu 26.04, 3,7 Go de mémoire, 2 Go de swap, 38 Go de disque, Docker. SSH par clé, ufw et
  fail2ban (SSH) en place. Le domaine et `www` pointent dessus, sans `AAAA`.
- Recette actuelle sur le VPS personnel, derrière le Caddy d'app-enveloppe. Sa stack occupe environ
  200 Mo de mémoire au repos : deux stacks tiennent sur le nouveau VPS. Les construire l'une après l'autre.
- La stack `deploy/` et `deploy.sh` servent déjà à toute branche et à tout nom de projet. Il manque
  un Caddy : ce VPS n'en a pas.

## Objectifs / hors périmètre
- Objectifs : stack Caddy, exemples de configuration de production, guide pas à pas, e-mails
  envoyés depuis le domaine.
- Hors périmètre : sauvegardes (#69, design à part, **obligatoires avant l'ouverture**), clés Stripe
  réelles (#85), déploiement automatique, sous-domaine d'administration.
- Anti-objectifs : modifier le code de l'application ou la stack du site ; mettre un secret dans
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
- Trois adresses : `staging.lespetitscoconsdumans.fr` → `booking-staging-web:80`, le domaine nu →
  `booking-prod-web:80`, et `www` → domaine nu (301). Limite d'envoi (210 Mo) et journal JSON
  actuels gardés, un journal par site.
- Recette : mot de passe et `noindex` en permanence *(proposé)*, pour qu'aucun voyageur n'y réserve.
- Production fermée, mêmes règles jusqu'à l'ouverture : mot de passe commun (`basic_auth`) et `X-Robots-Tag: noindex, nofollow`. Restent
  libres `/api/stripe/webhook`, `/ical/*`, `/up` et `/images/logo-email.jpg` (logo des e-mails). L'en-tête du mot de passe n'est pas transmis au site.
- Production fermée, visiteurs : page « site en construction » (`conf/construction/`), servie par Caddy même
  sans application, à la place de la demande de mot de passe. L'hôte entre par `/admin`.
- `.env` (non versionné) : `SITE_FERME`, identifiant et mot de passe haché, entre apostrophes
  car le hachage contient des `$`. L'ouverture se fait en changeant `SITE_FERME`, puis en
  recréant Caddy (`docker compose up -d`), sans modifier un fichier versionné : `deploy.sh` refuse un dépôt modifié.

### Recette
- Clone de `staging` dans `~/booking-staging`, installation neuve *(proposé)* : ni base ni photos
  reprises de l'ancienne recette. Clés Stripe de test, Turnstile de test.
- Stripe (test) : nouvel endpoint webhook vers la nouvelle adresse, l'ancien supprimé.
- L'ancienne recette n'est arrêtée sur le VPS personnel qu'une fois la nouvelle validée ;
  app-enveloppe n'est pas touchée.

### Production
- Clone de `main` dans `~/booking-prod`, `COMPOSE_PROJECT_NAME=booking-prod`, mis à jour par `deploy.sh`.
- `deploy/backend.env.production.example` : `APP_ENV=production`, adresses du domaine, SMTP,
  vraies clés Turnstile limitées au domaine. Stripe vide jusqu'à l'ouverture, puis clés réelles.
- `SESSION_DOMAIN=null` : le cookie reste propre au domaine nu. Sinon il serait aussi envoyé à
  `staging.`, qui porte le même nom de cookie, et les connexions des deux sites se gêneraient.

### E-mails
- Envoi par le compte Brevo du VPS, pour les deux sites ; une clé SMTP par site.
- Expéditeur `reservation@lespetitscoconsdumans.fr` *(proposé)*. Les `MX` restent chez OVH : créer
  cette boîte ou une redirection, sinon les réponses des voyageurs sont perdues.
- DNS : enregistrements DKIM et de vérification donnés par Brevo, puis DMARC en `p=none` au début.
  Un seul enregistrement SPF par domaine : modifier celui d'OVH si Brevo le demande, ne pas en
  ajouter un second.

### fail2ban
Prisons `booking-login` et `booking-scan` existantes, installées après le premier journal de Caddy :
fail2ban ne démarre pas si le fichier manque.

### Guide (`deploy/PRODUCTION.md`)
1. Préparer le serveur (SSH, pare-feu, swap, Docker), suivi sur ce VPS le 2026-12-12.
2. Démarrer Caddy et la recette, créer les comptes, poser fail2ban.
3. **Essais en recette** : parcours complet avec Stripe en test, e-mails reçus et non classés en
   indésirables. Puis arrêt de l'ancienne recette.
4. Installer la production, fermée, et la sonde sur `/up`. L'hôte saisit ses vrais logements et relie
   Airbnb et Booking.com. **Aucune réservation d'essai en production** : elle fermerait de vraies
   nuits ; les essais se font toujours en recette, sans les vrais calendriers.
5. **Ouverture**, si la liste est complète : sauvegarde restaurée avec succès, recette validée, textes
   légaux relus, clés Stripe réelles et webhook (#85), puis `SITE_FERME` désactivé et un paiement
   réel de contrôle, remboursé.

## Livraison
Branche `jalon-10/production`, issue de `develop` (jalon 12 compris, déjà fusionné dans `staging`).
Puis `develop` → `staging`, installé en recette ; `staging` → `main` une fois la recette validée, pour
installer la production.

## Vérifié
Dans un conteneur jetable (Caddy 2.11.9, HTTP seul) : accès refusé sans mot de passe, y compris par
`/up/../admin` et `/ical/%2e%2e/admin` ; les trois adresses libres répondent ; plus ni mot de passe ni
`noindex` après l'ouverture. Certificats, e-mails et DNS se vérifient sur le VPS.

## Laissé au constructeur
Écriture de l'interrupteur `SITE_FERME` dans le Caddyfile, découpage du guide, commandes exactes.
