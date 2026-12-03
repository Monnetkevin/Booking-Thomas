#!/usr/bin/env bash
# Met à jour la stack du VPS avec la dernière version de la branche suivie par ce clone
# (staging pour la recette, main pour la production). Depuis n'importe quel dossier :
#   ~/booking-staging/deploy/deploy.sh
#
# Étapes : récupère la branche (avance rapide seulement), reconstruit les images, joue les
# migrations, relance la stack, vérifie que le site répond, puis supprime les anciennes images.
# S'arrête à la première erreur ; si les migrations échouent, l'ancienne version reste en ligne.
set -euo pipefail

fail() {
  echo "Échec : $*" >&2
  exit 1
}

# Tout est dans une fonction : bash lit le script en entier avant de l'exécuter, alors que
# git pull peut remplacer ce fichier en cours de route.
main() {
  cd "$(dirname "$0")"

  [[ -f .env && -f backend.env ]] || fail "deploy/.env et deploy/backend.env manquent (voir deploy/README.md)."

  # Une modification faite à la main sur le VPS serait écrasée ou bloquerait la mise à jour.
  git diff --quiet HEAD -- .. || fail "modifications locales dans le dépôt (git status) : les annuler ou les commiter d'abord."

  local branch before after
  branch=$(git rev-parse --abbrev-ref HEAD)
  before=$(git rev-parse --short HEAD)
  echo "→ Récupération de $branch"
  git pull --ff-only --quiet origin "$branch" \
    || fail "impossible d'avancer $branch jusqu'à origin/$branch (historique divergent ?)."
  after=$(git rev-parse --short HEAD)

  echo "→ Construction des images ($before → $after)"
  docker compose build --pull

  # Migrations d'abord, à part : si elles échouent, la version en ligne continue de tourner
  # (docker compose up arrêterait les anciens conteneurs avant de buter sur migrate).
  echo "→ Migrations"
  docker compose run --rm migrate \
    || fail "les migrations ont échoué (message ci-dessus) : la version en ligne n'a pas été remplacée."

  # Le conteneur migrate repasse au démarrage : il n'a plus rien à jouer.
  echo "→ Démarrage de la nouvelle version"
  docker compose up -d --remove-orphans || fail "la stack n'a pas démarré (docker compose ps -a, docker compose logs)."

  # Route de santé de Laravel, demandée au nginx de la stack (même chemin qu'un visiteur).
  # 127.0.0.1 et non localhost : nginx n'écoute pas en IPv6.
  echo "→ Vérification du site"
  for _ in $(seq 1 30); do
    if docker compose exec -T web wget -q -O /dev/null http://127.0.0.1/up 2> /dev/null; then
      docker image prune -f > /dev/null
      echo "Déployé : $branch $after (avant : $before)."
      return
    fi
    sleep 2
  done

  docker compose logs --tail 50 app web >&2
  fail "le site ne répond pas sur /up après 60 s (journaux ci-dessus). Revenir en arrière : voir deploy/README.md."
}

main "$@"
