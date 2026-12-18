# Sauvegardes de la production — plan de mise en œuvre

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** sauvegarder chaque nuit la base et les fichiers de `booking-prod` sur le VPS personnel, qui va les chercher, avec alerte et procédure de restauration.

**Architecture:** trois scripts bash dans `deploy/sauvegarde/` : `produire.sh` (VPS OVH, lancé par une clé SSH limitée) écrit une archive sur sa sortie ; `recuperer.sh` (VPS personnel, cron) la récupère, la vérifie, fait tourner les anciennes et signale la réussite ; `restaurer-essai.sh` restaure une archive dans un PostgreSQL jetable. Un README décrit l'installation sur les deux serveurs.

**Tech Stack:** bash, Docker, PostgreSQL 17 (`pg_dump -Fc` / `pg_restore`), OpenSSH, cron, Healthchecks.io.

**Spec:** `docs/superpowers/specs/2026-12-17-sauvegardes-design.md`

## Global Constraints

- Langue : français (noms, commentaires, messages, documentation).
- Scripts : `#!/usr/bin/env bash` et `set -euo pipefail` ; code de sortie non nul à la moindre erreur.
- Archive : `tar.gz` contenant `booking.dump` (`pg_dump -Fc -U booking booking`, conteneur `pgsql` du projet `booking-prod`) et `app/` (dossier `app` du volume `booking-prod_storage`).
- Nom des sauvegardes : `booking-AAAA-MM-JJ.tar.gz` ; on garde les 30 plus récentes.
- Signal Healthchecks.io seulement après une réussite ; aucune donnée envoyée.
- Jamais de restauration en recette.
- Tests : scripts bash sans dépendance (`deploy/sauvegarde/tests/*.sh`), commandes externes (`docker`, `ssh`, `curl`) remplacées par des doubles placés en tête du `PATH`.
- Livraison : un seul commit « Closes #69 » sur `jalon-10/sauvegardes` (les tâches ne commitent pas séparément), PR vers `develop`.

## Review Focus

- Archive vide ou tronquée (coupure SSH, `pg_dump` en échec) : jamais renommée en `.tar.gz`, anciennes sauvegardes intactes, pas de signal Healthchecks → test dans la tâche 2.
- Échec de `pg_dump` en plein flux : `produire.sh` doit sortir en erreur, pas émettre une archive partielle avec code 0 → test dans la tâche 1.
- Deux sauvegardes le même jour (relance à la main) : la seconde remplace la première, la rotation reste à 30 → test dans la tâche 2.
- Moins de 30 sauvegardes : la rotation ne supprime rien → test dans la tâche 2.
- Fichiers `.part` laissés par un échec précédent : supprimés au passage suivant, jamais comptés dans la rotation → test dans la tâche 2.

---

### Task 1: `produire.sh` (VPS OVH)

**Files:**
- Create: `deploy/sauvegarde/produire.sh` (exécutable)
- Test: `deploy/sauvegarde/tests/produire.test.sh`

**Interfaces:**
- Produces: `produire.sh` sans argument → archive `tar.gz` sur la sortie standard, code 0 ; messages d'erreur sur la sortie d'erreur. Variables d'environnement (pour les tests) : `PROJET` (défaut `booking-prod`).

- [ ] **Step 1: Écrire le test** : double `docker` dans un dossier temporaire en tête du `PATH` : `docker compose -p booking-prod exec -T pgsql pg_dump …` écrit `DUMP-FICTIF` ; `docker volume inspect -f '{{.Mountpoint}}' booking-prod_storage` renvoie un dossier temporaire contenant `app/photos/a.jpg` et `logs/x.log`. Assertions :
  - `cas_nominal` : code 0 ; `tar -tzf` liste `booking.dump` et `app/photos/a.jpg`, pas `logs/x.log` ; `booking.dump` contient `DUMP-FICTIF`.
  - `pg_dump_en_echec` : le double sort en 1 → `produire.sh` sort en code non nul.
- [ ] **Step 2: Lancer** `bash deploy/sauvegarde/tests/produire.test.sh` → échec (script absent).
- [ ] **Step 3: Écrire `produire.sh`** : dump dans un dossier temporaire (`mktemp -d`, supprimé par `trap`) d'abord, puis seulement `tar -czf - -C "$tmp" booking.dump -C "$mountpoint" app`. Le dump n'est pas envoyé en flux direct : un échec doit arrêter le script avant tout envoi.
- [ ] **Step 4: Relancer le test** → tous les cas passent.

### Task 2: `recuperer.sh` (VPS personnel)

**Files:**
- Create: `deploy/sauvegarde/recuperer.sh` (exécutable), `deploy/sauvegarde/recuperer.env.example`
- Test: `deploy/sauvegarde/tests/recuperer.test.sh`

**Interfaces:**
- Consumes: la commande SSH forcée de la tâche 1 (`ssh "$SOURCE"` renvoie l'archive).
- Produces: `recuperer.sh [fichier-de-config]` (défaut `~/.config/booking-sauvegarde.env`). Variables : `SOURCE` (ex. `sauvegarde@<IP OVH>`), `DOSSIER`, `GARDER` (défaut 30), `HEALTHCHECK_URL` (vide = pas de signal), `SSH_CLE` (facultatif). Variable de test : `AUJOURDHUI` (défaut `date +%F`).

- [ ] **Step 1: Écrire le test** : doubles `ssh` (écrit une archive valide contenant `booking.dump`, ou rien, ou un `tar.gz` sans `booking.dump`, selon une variable) et `curl` (note son appel dans un fichier). Assertions :
  - `cas_nominal` : `DOSSIER/booking-2026-12-17.tar.gz` existe, droits `600`, dossier `700` ; `curl` appelé une fois avec `HEALTHCHECK_URL`.
  - `archive_vide` et `archive_sans_dump` : code non nul, aucun nouveau `.tar.gz`, aucun `.part` restant, sauvegardes existantes intactes, `curl` non appelé.
  - `rotation` : 32 sauvegardes datées présentes → après passage, il en reste 30, les 30 plus récentes.
  - `moins_de_30` : 3 présentes → 4 après passage.
  - `meme_jour` : une sauvegarde du jour existe déjà → remplacée, un seul fichier pour ce jour.
  - `part_ancien` : un `booking-2026-12-01.tar.gz.part` présent → supprimé, non compté.
- [ ] **Step 2: Lancer** `bash deploy/sauvegarde/tests/recuperer.test.sh` → échec.
- [ ] **Step 3: Écrire `recuperer.sh`** : `umask 077`, `ssh -o BatchMode=yes` vers `.part`, vérification `tar -tzf … | grep -qx booking.dump`, `mv` vers le nom final, rotation par tri des noms `booking-*.tar.gz` (le nom de fichier porte la date), puis `curl -fsS -m 10 --retry 3 "$HEALTHCHECK_URL"` si défini. Écrire `recuperer.env.example` avec les quatre variables commentées.
- [ ] **Step 4: Relancer le test** → tous les cas passent.

### Task 3: restauration et documentation

**Files:**
- Create: `deploy/sauvegarde/restaurer-essai.sh` (exécutable), `deploy/sauvegarde/README.md`
- Modify: `deploy/PRODUCTION.md` (étape 6, case #69 : lien vers `sauvegarde/README.md`), `deploy/README.md` (« Plus tard » : remplacer la ligne Sauvegardes par un lien)

**Interfaces:**
- Consumes: archive des tâches 1 et 2.
- Produces: `restaurer-essai.sh <archive.tar.gz>` : démarre `postgres:17-alpine` jetable (nom `booking-restauration-essai`, sans port publié), `pg_restore --no-owner`, affiche le nombre de lignes de `users`, `apartments`, `bookings`, et de fichiers dans `app/`, puis supprime le conteneur (`trap`), même en cas d'échec.

- [ ] **Step 1: Écrire `restaurer-essai.sh`.**
- [ ] **Step 2: Vérifier en local** avec une vraie base : `docker compose exec -T pgsql pg_dump -Fc -U <utilisateur local> <base locale> > /tmp/…/booking.dump`, archive avec un dossier `app/` factice, puis `deploy/sauvegarde/restaurer-essai.sh <archive>` → comptes affichés égaux à ceux de la base locale (`select count(*)`), conteneur supprimé (`docker ps -a` ne le montre plus). Base locale lue seulement, jamais modifiée.
- [ ] **Step 3: Écrire `deploy/sauvegarde/README.md`** : schéma (le VPS personnel tire), installation OVH (utilisateur `sauvegarde` sans mot de passe, `install -m 755 produire.sh /usr/local/bin/booking-sauvegarde`, ligne `sudoers` via `visudo -f /etc/sudoers.d/booking-sauvegarde` : `sauvegarde ALL=(root) NOPASSWD: /usr/local/bin/booking-sauvegarde`, ligne `authorized_keys` : `restrict,command="sudo /usr/local/bin/booking-sauvegarde" ssh-ed25519 …`) ; installation VPS personnel (clé `ssh-keygen -t ed25519` dédiée, config, cron `0 3 * * *`, premier lancement à la main) ; Healthchecks.io (période 1 jour, délai de grâce 1 h, alerte e-mail) ; restauration : essai avec `restaurer-essai.sh`, sinistre en production (`pg_restore --clean --if-exists` dans `booking-prod`, copie de `app/` dans le volume, `deploy.sh`) ; avertissement « jamais en recette » et durée de conservation (30 jours, données des voyageurs).
- [ ] **Step 4: Mettre à jour `PRODUCTION.md` et `deploy/README.md`.**
- [ ] **Step 5: Tout vérifier et commiter**

```bash
bash deploy/sauvegarde/tests/produire.test.sh && bash deploy/sauvegarde/tests/recuperer.test.sh
git add deploy/sauvegarde deploy/README.md docs/superpowers/specs/2026-12-17-sauvegardes-design.md docs/superpowers/plans/2026-12-17-sauvegardes.md
git add -p deploy/PRODUCTION.md   # seulement le lien #69, pas les cases cochées de l'utilisateur
git commit   # « Sauvegardes de la production : le VPS personnel récupère chaque nuit la base et les photos », Closes #69
```
