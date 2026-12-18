#!/usr/bin/env bash
# Met à jour la stack du VPS avec la dernière version de la branche suivie par ce clone
# (staging pour la recette, main pour la production). Depuis n'importe quel dossier :
#   ~/booking-staging/deploy/deploy.sh
#
# Étapes : récupère la branche (avance rapide seulement), reconstruit les images, joue les
# migrations, relance la stack, vérifie que le site répond, puis supprime les anciennes images.
# S'arrête à la première erreur ; si la construction ou les migrations échouent, l'ancienne
# version reste en ligne et le dépôt revient sur elle.
set -euo pipefail

fail() {
  echo "Échec : $*" >&2
  exit 1
}

# Tout est dans une fonction, suivie de « exit » : bash lit le script au fil de l'exécution,
# mais analyse une fonction en entier avant de l'appeler, alors que git pull peut remplacer ce
# fichier en cours de route. Ne rien ajouter après la dernière ligne.
main() {
  cd "$(dirname "$0")"

  [[ -f .env && -f backend.env ]] || fail "deploy/.env et deploy/backend.env manquent (voir deploy/README.md)."

  # Une modification ou un fichier ajouté à la main sur le VPS bloquerait la mise à jour
  # (les fichiers ignorés, comme .env, ne comptent pas).
  local changes
  changes=$(git status --porcelain) || fail "git status a échoué (dépôt d'un autre utilisateur ? lancer le script sans sudo)."
  [[ -z $changes ]] || fail "modifications locales dans le dépôt (git status) : les annuler ou les commiter d'abord."

  local branch before after
  branch=$(git symbolic-ref --short -q HEAD) \
    || fail "le dépôt n'est sur aucune branche (HEAD détachée) : git switch staging (ou main) d'abord."
  before=$(git rev-parse --short HEAD)
  echo "→ Récupération de $branch"
  git pull --ff-only --quiet origin "$branch" \
    || fail "impossible d'avancer $branch jusqu'à origin/$branch (historique divergent ?)."
  after=$(git rev-parse --short HEAD)

  # Tant que les conteneurs n'ont pas été remplacés, un échec ramène le dépôt sur la version en
  # ligne : le déploiement suivant repart de la bonne version « avant ».
  abandon() {
    git reset -q --hard "$before"
    fail "$1 La version en ligne ($before) n'a pas été remplacée ; avant tout redémarrage manuel, reconstruire les images : docker compose up -d --build"
  }

  echo "→ Construction des images ($before → $after)"
  docker compose build --pull || abandon "la construction des images a échoué (message ci-dessus)."

  # Migrations d'abord, à part : si elles échouent, les anciens conteneurs continuent de tourner
  # (docker compose up les arrêterait avant de buter sur migrate). Chaque migration est annulée
  # si elle échoue, mais celles déjà passées restent appliquées.
  echo "→ Migrations"
  docker compose run --rm migrate \
    || abandon "les migrations ont échoué (message ci-dessus) ; celles déjà passées restent appliquées."

  # Le conteneur migrate repasse au démarrage : il n'a plus rien à jouer.
  echo "→ Démarrage de la nouvelle version"
  local rollback="cd $(git rev-parse --show-toplevel) && git reset --hard $before && cd deploy && docker compose up -d --build"
  docker compose up -d --remove-orphans \
    || fail "la stack n'a pas démarré (docker compose ps -a, docker compose logs). Revenir à $before : $rollback"

  # Route de santé de Laravel, demandée au nginx de la stack (même chemin qu'un visiteur).
  # 127.0.0.1 et non localhost : nginx n'écoute pas en IPv6.
  echo "→ Vérification du site"
  for _ in $(seq 1 30); do
    if docker compose exec -T web wget -q -O /dev/null http://127.0.0.1/up 2> /dev/null; then
      echo "Déployé : $branch $after (avant : $before)."
      docker image prune -f > /dev/null || echo "Anciennes images non supprimées (docker image prune -f à relancer)." >&2
      return
    fi
    sleep 2
  done

  docker compose logs --tail 50 app web >&2
  fail "le site ne répond pas sur /up après 60 s (journaux ci-dessus). Revenir à $before : $rollback"
}

main "$@"; exit
