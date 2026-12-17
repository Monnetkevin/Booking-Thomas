#!/usr/bin/env bash
# Produit sur la sortie standard une archive tar.gz de la production :
#   booking.dump : dump PostgreSQL (format custom)
#   app/         : dossier app du volume storage (photos téléversées…)
# Installé sur le VPS sous /usr/local/bin/booking-sauvegarde, exécuté en root.
# La sortie standard est réservée à l'archive ; les messages vont sur la sortie d'erreur.
set -euo pipefail

projet="${PROJET:-booking-prod}"

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# Le dump passe d'abord par un fichier : un échec arrête le script avant tout envoi.
docker compose -p "$projet" exec -T pgsql pg_dump -Fc -U booking booking > "$tmp/booking.dump"

point_montage="$(docker volume inspect -f '{{.Mountpoint}}' "${projet}_storage")"
if [ ! -d "$point_montage/app" ]; then
  echo "produire.sh : dossier introuvable : $point_montage/app" >&2
  exit 1
fi

tar -czf - -C "$tmp" booking.dump -C "$point_montage" app
