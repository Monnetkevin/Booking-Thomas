# Sauvegardes de la production (#69)

Chaque nuit, le **VPS personnel va chercher** la base et les photos sur le VPS OVH. Le VPS de
production n'a aucun accès au VPS personnel : si l'un est compromis, l'autre n'ouvre pas la porte.

```
VPS personnel (cron 3 h) ──ssh, commande forcée──▶ VPS OVH : sudo booking-sauvegarde (produire.sh)
        │                                              └─ archive tar.gz sur la sortie standard
        ├─ ~/sauvegardes-booking/booking-AAAA-MM-JJ.tar.gz  (30 dernières, le reste est supprimé)
        └─ ping Healthchecks.io après chaque réussite (alerte e-mail s'il manque)
```

L'archive contient `booking.dump` (base, `pg_dump -Fc`) et `app/` (photos téléversées, volume
`booking-prod_storage`). **Elle contient les données personnelles des voyageurs** : dossier en
`700`, jamais de copie sur un service partagé, 30 jours de conservation (`GARDER=30`).

## 1. VPS OVH (production), une seule fois

Il faut de la place pour un dump temporaire dans `/tmp` (quelques Mo ; il disparaît à la fin).

```bash
sudo adduser --disabled-password --gecos "" sauvegarde       # sans mot de passe
sudo install -m 755 ~/booking-prod/deploy/sauvegarde/produire.sh /usr/local/bin/booking-sauvegarde
sudo visudo -f /etc/sudoers.d/booking-sauvegarde
# → sauvegarde ALL=(root) NOPASSWD: /usr/local/bin/booking-sauvegarde
```

Clé publique du VPS personnel (§ 2), limitée à cette seule commande :

```bash
sudo -u sauvegarde mkdir -m 700 -p /home/sauvegarde/.ssh
sudo -u sauvegarde nano /home/sauvegarde/.ssh/authorized_keys   # une seule ligne :
# restrict,command="sudo /usr/local/bin/booking-sauvegarde" ssh-ed25519 AAAA… sauvegarde-booking
sudo chmod 600 /home/sauvegarde/.ssh/authorized_keys
```

Après une mise à jour de `produire.sh`, réinstaller le script avec la commande `install` ci-dessus.

## 2. VPS personnel, une seule fois

```bash
ssh-keygen -t ed25519 -f ~/.ssh/booking_sauvegarde -N "" -C sauvegarde-booking
cat ~/.ssh/booking_sauvegarde.pub          # à coller dans authorized_keys côté OVH (§ 1)

git clone -b main https://github.com/Monnetkevin/Booking-Thomas.git ~/booking-sauvegarde
mkdir -p ~/.config
cp ~/booking-sauvegarde/deploy/sauvegarde/recuperer.env.example ~/.config/booking-sauvegarde.env
chmod 600 ~/.config/booking-sauvegarde.env
nano ~/.config/booking-sauvegarde.env      # SOURCE, DOSSIER, SSH_CLE, HEALTHCHECK_URL
```

À faire une fois `staging` fusionnée dans `main` (les scripts doivent exister sur `main`).

Accepter l'empreinte du serveur une première fois (la suite tourne sans question) et lancer à la
main :

```bash
ssh -i ~/.ssh/booking_sauvegarde sauvegarde@<ip-ovh> > /dev/null   # accepte l'empreinte du serveur et lance une sauvegarde d'essai (sortie jetée)
~/booking-sauvegarde/deploy/sauvegarde/recuperer.sh
ls -lh ~/sauvegardes-booking/
```

Puis le cron (`crontab -e`) :

```
MAILTO=""
0 3 * * * $HOME/booking-sauvegarde/deploy/sauvegarde/recuperer.sh >> $HOME/sauvegardes-booking.log 2>&1
```

## 3. Healthchecks.io

Créer un check « booking-prod » : période 1 jour, délai de grâce 1 h, alerte par e-mail. Copier
son URL de ping dans `HEALTHCHECK_URL`. Le script ne signale que les réussites : une nuit sans
sauvegarde déclenche l'alerte. Une fois le check créé et `HEALTHCHECK_URL` renseignée, relancer
`recuperer.sh` à la main et vérifier que le check passe « up » (un check jamais pingué n'alerte jamais).

Si un fichier de `app/` change pendant la lecture de 3 h, `tar` peut échouer cette nuit-là : l'alerte
Healthchecks le signale, relancer `recuperer.sh` à la main.

## 4. Restaurer

### Essai (à faire après la première sauvegarde, puis de temps en temps)

Sur le VPS personnel ou un poste de confiance avec Docker :

```bash
~/booking-sauvegarde/deploy/sauvegarde/restaurer-essai.sh ~/sauvegardes-booking/booking-AAAA-MM-JJ.tar.gz
```

Il démarre un PostgreSQL jetable (`booking-restauration-essai`, aucun port publié), restaure la
base, affiche le nombre de lignes de `users`, `apartments`, `bookings` et de fichiers dans
`app/`, puis supprime le conteneur. Comparer ces nombres à ceux de la production (depuis `~/booking-prod/deploy`) :

```bash
docker compose exec -T pgsql psql -U booking -d booking -c "select count(*) from users; select count(*) from apartments; select count(*) from bookings;"
```

> **Jamais dans la recette.** Elle enverrait des e-mails, des webhooks et des rappels aux vrais
> voyageurs, et y copierait leurs données personnelles. L'essai se fait uniquement avec le
> conteneur jetable.

### Sinistre en production

Copier d'abord l'archive du VPS personnel vers OVH, depuis le poste ou le VPS personnel, avec
votre propre compte (pas la clé restreinte `sauvegarde`) :

```bash
scp ~/sauvegardes-booking/booking-AAAA-MM-JJ.tar.gz <votre-compte>@<ip-ovh>:/tmp/
```

Puis sur le VPS OVH (supprimer `/tmp/restauration` et l'archive après) :

```bash
mkdir -m 700 /tmp/restauration && tar -xzf /tmp/booking-AAAA-MM-JJ.tar.gz -C /tmp/restauration
cd ~/booking-prod/deploy
docker compose stop app queue scheduler web        # plus aucune écriture ; pgsql reste démarré
docker compose exec -T pgsql pg_restore --clean --if-exists --no-owner -U booking -d booking \
  < /tmp/restauration/booking.dump
# Photos : copier app/ dans le volume storage
docker run --rm -v booking-prod_storage:/storage -v /tmp/restauration/app:/src:ro alpine \
  sh -c 'mkdir -p /storage/app && cp -a /src/. /storage/app/ && chown -R 33:33 /storage/app'
./deploy.sh                                        # redémarre et vérifie /up
rm -rf /tmp/restauration /tmp/booking-AAAA-MM-JJ.tar.gz
```

Le propriétaire des fichiers (`33:33`, www-data de l'image PHP-FPM Debian) est à confirmer avec
`docker compose exec app ls -ln storage/app` avant de lancer la copie.

Rapprocher ensuite le tableau de bord Stripe : paiements et remboursements faits entre la
sauvegarde et l'incident.

### Secrets et VPS perdu

`APP_KEY` (et les autres secrets de `~/booking-prod/deploy/backend.env` et `.env`) doit être
conservée dans un gestionnaire de mots de passe **hors du VPS** : `two_factor_secret` et
`two_factor_recovery_codes` (User) et `import_url` (IcalFeed) sont chiffrés avec elle. La
sauvegarde ne la contient volontairement pas.

VPS perdu : réinstaller selon `deploy/PRODUCTION.md` (section production) avec l'`APP_KEY`
d'origine, démarrer seulement la base (`docker compose up -d pgsql`), puis suivre la procédure
de restauration ci-dessus.
