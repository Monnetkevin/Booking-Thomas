#!/usr/bin/env bash
# Essai de restauration : vérifie qu'une archive de sauvegarde est exploitable.
# Usage : restaurer-essai.sh <archive.tar.gz>
# Démarre un PostgreSQL jetable (sans port publié), y restaure booking.dump, affiche le nombre
# de lignes de quelques tables et de fichiers dans app/, puis supprime tout (même en cas d'échec).
# À lancer sur un poste ou un VPS de confiance, JAMAIS sur la recette : l'archive contient les
# données personnelles des voyageurs.
set -euo pipefail

nom="booking-restauration-essai"
archive="${1:-}"

if [ -z "$archive" ] || [ ! -f "$archive" ]; then
  echo "Usage : $0 <archive.tar.gz>" >&2
  exit 1
fi

if [ -n "$(docker ps -aq -f "name=^${nom}\$")" ]; then
  echo "restaurer-essai.sh : le conteneur $nom existe déjà (essai en cours ou resté en place)." >&2
  echo "  Le supprimer s'il ne sert plus : docker rm -f $nom" >&2
  exit 1
fi

tmp="$(mktemp -d)"
nettoyer() {
  docker rm -f "$nom" > /dev/null 2>&1 || true
  rm -rf "$tmp"
}
trap nettoyer EXIT

tar -xzf "$archive" -C "$tmp"
if [ ! -f "$tmp/booking.dump" ] || [ ! -d "$tmp/app" ]; then
  echo "restaurer-essai.sh : archive incomplète (booking.dump ou app/ absent)" >&2
  exit 1
fi

mot_de_passe="$(head -c 24 /dev/urandom | base64 | tr -d '/+=')"
docker run -d --name "$nom" \
  -e POSTGRES_USER=booking -e POSTGRES_DB=booking -e POSTGRES_PASSWORD="$mot_de_passe" \
  postgres:17-alpine > /dev/null

echo "Attente de PostgreSQL…"
pret=0
for _ in $(seq 1 60); do
  if docker exec "$nom" pg_isready -U booking -d booking -h 127.0.0.1 > /dev/null 2>&1; then
    pret=1
    break
  fi
  sleep 1
done
if [ "$pret" -ne 1 ]; then
  echo "restaurer-essai.sh : PostgreSQL n'a pas démarré en 60 s" >&2
  exit 1
fi

docker exec -i "$nom" pg_restore --no-owner -U booking -d booking < "$tmp/booking.dump"

echo "Restauration réussie. Contenu :"
for table in users apartments bookings; do
  nombre="$(docker exec "$nom" psql -U booking -d booking -tA -c "select count(*) from $table")"
  echo "  $table : $nombre"
done
echo "  fichiers dans app/ : $(find "$tmp/app" -type f | wc -l)"
