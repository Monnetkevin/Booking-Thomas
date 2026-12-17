#!/usr/bin/env bash
# Récupère la sauvegarde de production depuis le VPS personnel (lancé par cron).
# Usage : recuperer.sh [fichier-de-config]   (défaut : ~/.config/booking-sauvegarde.env)
# Variables : SOURCE, DOSSIER, GARDER (30), HEALTHCHECK_URL (facultatif), SSH_CLE (facultatif).
set -euo pipefail
umask 077

config="${1:-$HOME/.config/booking-sauvegarde.env}"
if [ ! -f "$config" ]; then
  echo "recuperer.sh : fichier de configuration introuvable : $config" >&2
  exit 1
fi
# shellcheck disable=SC1090
. "$config"

: "${SOURCE:?recuperer.sh : SOURCE manquante dans $config}"
: "${DOSSIER:?recuperer.sh : DOSSIER manquant dans $config}"
GARDER="${GARDER:-30}"
HEALTHCHECK_URL="${HEALTHCHECK_URL:-}"
SSH_CLE="${SSH_CLE:-}"
case "$GARDER" in
  ''|*[!0-9]*|0*) echo "recuperer.sh : GARDER doit être un entier supérieur ou égal à 1 (reçu : $GARDER)" >&2; exit 1 ;;
esac
jour="${AUJOURDHUI:-$(date +%F)}"

mkdir -p "$DOSSIER"
chmod 700 "$DOSSIER"

final="$DOSSIER/booking-$jour.tar.gz"
partiel="$final.part"
# Le fichier partiel ne survit jamais, même en cas d'échec.
trap 'rm -f "$partiel"' EXIT
rm -f "$DOSSIER"/*.part

options=(-o BatchMode=yes -o ConnectTimeout=30 -o ServerAliveInterval=30 -o ServerAliveCountMax=3)
[ -n "$SSH_CLE" ] && options+=(-i "$SSH_CLE")

# timeout 2h : un serveur distant bloqué ne bloque jamais le cron ; échec (code non nul) = pas de ping.
timeout 2h ssh "${options[@]}" "$SOURCE" > "$partiel"

# Vérification : archive lisible, avec la base et le dossier app/.
contenu="$(tar -tzf "$partiel")" || { echo "recuperer.sh : archive illisible" >&2; exit 1; }
if ! grep -qx 'booking.dump' <<< "$contenu"; then
  echo "recuperer.sh : booking.dump absent de l'archive" >&2
  exit 1
fi
if ! grep -q '^app/' <<< "$contenu"; then
  echo "recuperer.sh : app/ absent de l'archive" >&2
  exit 1
fi

mv -f "$partiel" "$final"

# Rotation : on ne garde que les GARDER sauvegardes les plus récentes (le nom porte la date).
anciennes=()
for f in "$DOSSIER"/booking-????-??-??.tar.gz; do
  [ -e "$f" ] && anciennes+=("$f")
done
if [ "${#anciennes[@]}" -gt "$GARDER" ]; then
  rm -f -- "${anciennes[@]:0:${#anciennes[@]}-GARDER}"
fi

if [ -n "$HEALTHCHECK_URL" ]; then
  curl -fsS -m 10 --retry 3 "$HEALTHCHECK_URL" > /dev/null
fi
