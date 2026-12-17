# Sauvegardes de la production (#69)

## Intention

Avant l'ouverture aux voyageurs (24/12/2026), la production doit être sauvegardée chaque nuit hors
du VPS OVH, et une sauvegarde doit avoir été restaurée avec succès (condition de
`deploy/PRODUCTION.md`, étape 6).

## Objectifs, non-objectifs

- Objectifs : une sauvegarde par nuit de la base `booking` et des fichiers de `storage/app`
  (photos, PDF) de `booking-prod` ; copie sur le VPS personnel ; alerte si elle manque ; procédure
  de restauration écrite et essayée.
- Non-objectifs : sauvegarder la recette, Redis, les journaux ou le cache ; supervision de `/up`
  (traitée à part).
- Anti-objectifs : un pirate de la production qui pourrait lire ou effacer les sauvegardes ; des
  données de voyageurs restaurées en recette (elle pourrait leur envoyer des e-mails).

## Approches

- **A. Le VPS personnel va chercher la sauvegarde (retenue).** La production n'a aucun accès au
  VPS personnel ; la clé du VPS personnel ne peut lancer qu'une commande sur la production.
- B. La production envoie la sauvegarde. Écartée : la production aurait une clé vers le VPS
  personnel, et il faudrait un envoi en « ajout seul » pour protéger les anciennes sauvegardes.

## Conception

**VPS OVH (production)**
- Utilisateur `sauvegarde` sans mot de passe, clé SSH dans `authorized_keys` avec
  `restrict,command="sudo /usr/local/bin/booking-sauvegarde"`.
- `sudoers` : `sauvegarde` ne peut lancer que `/usr/local/bin/booking-sauvegarde` (root, pas de
  groupe docker : il équivaut à root sans limite).
- Le script écrit sur sa sortie une archive `tar.gz` : `booking.dump` (`pg_dump -Fc` dans le
  conteneur `pgsql` de `booking-prod`) et `storage/app` (volume `booking-prod_storage`).
  Code de sortie non nul à la moindre erreur.

**VPS personnel**
- Tâche planifiée à 3 h : `ssh sauvegarde@<VPS OVH>` vers un fichier `.part`, vérification
  (`tar -tzf` et présence de `booking.dump`), puis renommage en `booking-AAAA-MM-JJ.tar.gz`. Un échec
  laisse les sauvegardes précédentes intactes.
- Conservation : 30 dernières sauvegardes ; dossier et fichiers lisibles par un seul utilisateur,
  sans chiffrement supplémentaire.
- Après une réussite seulement, signal à Healthchecks.io (aucune donnée envoyée) ; e-mail
  d'alerte de Healthchecks.io sans signal depuis 25 h.

**Restauration**
- Procédure écrite : base dans un PostgreSQL 17 jetable sur le VPS personnel (`pg_restore`),
  contrôle de quelques comptes de lignes ; en cas de sinistre, restauration dans `booking-prod`.
- Jamais en recette.

**Livraison** : scripts et procédure dans `deploy/sauvegarde/`, lien depuis `PRODUCTION.md`,
branche `jalon-10/sauvegardes`, PR vers `develop` fermant #69.

## Laissé au constructeur

Noms exacts des fichiers, chemin du dossier de sauvegardes sur le VPS personnel, emplacement de la
clé SSH, forme du test des scripts.
