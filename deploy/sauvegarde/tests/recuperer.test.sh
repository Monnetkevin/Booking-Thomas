#!/usr/bin/env bash
# Tests de recuperer.sh : ssh et curl sont remplacés par des doubles placés en tête du PATH.
set -uo pipefail

ici="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
script="$ici/../recuperer.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/bin" "$tmp/contenu/app"
echo DUMP > "$tmp/contenu/booking.dump"
echo photo > "$tmp/contenu/app/a.jpg"
echo autre > "$tmp/autre.txt"
tar -czf "$tmp/valide.tgz" -C "$tmp/contenu" booking.dump app
tar -czf "$tmp/sans-app.tgz" -C "$tmp/contenu" booking.dump
tar -czf "$tmp/sans-dump.tgz" -C "$tmp/contenu" app

# ssh : note ses arguments, puis renvoie l'archive choisie par STUB_MODE.
cat > "$tmp/bin/ssh" <<'STUB'
#!/usr/bin/env bash
echo "$*" >> "$STUB_SSH_APPELS"
case "${STUB_MODE:-valide}" in
  valide) cat "$STUB_ARCHIVES/valide.tgz" ;;
  vide) : ;;
  sans_dump) cat "$STUB_ARCHIVES/sans-dump.tgz" ;;
  sans_app) cat "$STUB_ARCHIVES/sans-app.tgz" ;;
  echec) cat "$STUB_ARCHIVES/valide.tgz"; exit 255 ;;
esac
STUB
cat > "$tmp/bin/curl" <<'STUB'
#!/usr/bin/env bash
echo "$*" >> "$STUB_CURL_APPELS"
STUB
chmod +x "$tmp/bin/ssh" "$tmp/bin/curl"

export PATH="$tmp/bin:$PATH" STUB_ARCHIVES="$tmp" STUB_SSH_APPELS="$tmp/ssh.log" STUB_CURL_APPELS="$tmp/curl.log"
export AUJOURDHUI=2026-12-17

echec=0
resultat() { # $1 = nom, $2 = 0 si réussi
  if [ "$2" = 0 ]; then echo "OK   $1"; else echo "ECHEC $1"; echec=1; fi
}

# nouveau_cas : prépare un dossier vide et un fichier de configuration.
nouveau_cas() {
  cas="$tmp/cas-$1"; dossier="$cas/sauvegardes"
  mkdir -p "$dossier"; : > "$tmp/ssh.log"; : > "$tmp/curl.log"
  cat > "$cas/config.env" <<CFG
SOURCE=sauvegarde@hote.exemple
DOSSIER=$dossier
HEALTHCHECK_URL=https://hc.exemple/ping/abc
${2:-}
CFG
}
lancer() { bash "$script" "$cas/config.env" > "$cas/out" 2> "$cas/err"; }
nb_archives() { find "$dossier" -maxdepth 1 -name 'booking-????-??-??.tar.gz' | wc -l; }
nb_curl() { wc -l < "$tmp/curl.log"; }
sans_part() { [ -z "$(find "$dossier" -name '*.part')" ]; }

# cas_nominal
nouveau_cas nominal; ok=0
lancer || ok=1
f="$dossier/booking-2026-12-17.tar.gz"
[ -f "$f" ] || ok=1
[ "$(stat -c %a "$f" 2>/dev/null)" = 600 ] || ok=1
[ "$(stat -c %a "$dossier")" = 700 ] || ok=1
tar -tzf "$f" 2>/dev/null | grep -qx booking.dump || ok=1
[ "$(nb_curl)" = 1 ] && grep -q 'https://hc.exemple/ping/abc' "$tmp/curl.log" || ok=1
grep -q 'BatchMode=yes' "$tmp/ssh.log" && grep -q 'sauvegarde@hote.exemple' "$tmp/ssh.log" || ok=1
grep -q -- '-i ' "$tmp/ssh.log" && ok=1
resultat cas_nominal "$ok"

# cle_ssh
nouveau_cas cle "SSH_CLE=/chemin/cle"; ok=0
lancer || ok=1
grep -q -- '-i /chemin/cle' "$tmp/ssh.log" || ok=1
resultat cle_ssh "$ok"

# sans_healthcheck
nouveau_cas sanshc "HEALTHCHECK_URL="; ok=0
lancer || ok=1
[ "$(nb_curl)" = 0 ] || ok=1
resultat sans_healthcheck "$ok"

# echecs : archive vide, sans dump, ssh en erreur -> rien de nouveau, ancien intact, pas de signal
for mode in vide sans_dump sans_app echec; do
  nouveau_cas "$mode"; ok=0
  echo ancien > "$dossier/booking-2026-12-17.tar.gz"
  echo ancien > "$dossier/booking-2026-12-16.tar.gz"
  STUB_MODE=$mode lancer && ok=1
  [ "$(cat "$dossier/booking-2026-12-17.tar.gz")" = ancien ] || ok=1
  [ "$(cat "$dossier/booking-2026-12-16.tar.gz")" = ancien ] || ok=1
  [ "$(nb_archives)" = 2 ] || ok=1
  sans_part || ok=1
  [ "$(nb_curl)" = 0 ] || ok=1
  resultat "archive_$mode" "$ok"
done

# garder_invalide : valeurs refusées avant tout appel ssh
ok=0
for valeur in 0 00 08; do
  nouveau_cas "garderko$valeur" "GARDER=$valeur"
  echo ancien > "$dossier/booking-2026-12-16.tar.gz"
  lancer && ok=1
  [ -s "$cas/err" ] || ok=1
  [ "$(cat "$dossier/booking-2026-12-16.tar.gz")" = ancien ] || ok=1
  [ "$(nb_archives)" = 1 ] || ok=1
  [ ! -s "$tmp/ssh.log" ] || ok=1
done
resultat garder_invalide "$ok"

# rotation : 32 sauvegardes + celle du jour -> les 30 plus récentes
nouveau_cas rotation; ok=0
for i in $(seq 1 32); do : > "$dossier/booking-$(date -d "2026-10-31 +$i days" +%F).tar.gz"; done
avant="$(nb_archives)"
lancer || ok=1
[ "$(nb_archives)" = 30 ] || ok=1
[ -f "$dossier/booking-2026-12-17.tar.gz" ] || ok=1
[ ! -f "$dossier/booking-2026-11-01.tar.gz" ] || ok=1
[ ! -f "$dossier/booking-2026-11-03.tar.gz" ] || ok=1
[ -f "$dossier/booking-2026-11-04.tar.gz" ] || ok=1
[ -f "$dossier/booking-2026-12-02.tar.gz" ] || ok=1
[ "$avant" -gt 30 ] || ok=1
resultat rotation "$ok"

# garder_configurable
nouveau_cas garder "GARDER=2"; ok=0
for j in 01 02 03; do : > "$dossier/booking-2026-12-$j.tar.gz"; done
lancer || ok=1
[ "$(nb_archives)" = 2 ] && [ -f "$dossier/booking-2026-12-17.tar.gz" ] && [ -f "$dossier/booking-2026-12-03.tar.gz" ] || ok=1
resultat garder_configurable "$ok"

# moins_de_30
nouveau_cas moins; ok=0
for j in 01 02 03; do : > "$dossier/booking-2026-12-$j.tar.gz"; done
lancer || ok=1
[ "$(nb_archives)" = 4 ] || ok=1
resultat moins_de_30 "$ok"

# meme_jour
nouveau_cas memejour; ok=0
echo ancien > "$dossier/booking-2026-12-17.tar.gz"
lancer || ok=1
[ "$(nb_archives)" = 1 ] || ok=1
tar -tzf "$dossier/booking-2026-12-17.tar.gz" 2>/dev/null | grep -qx booking.dump || ok=1
resultat meme_jour "$ok"

# part_ancien et fichiers étrangers
nouveau_cas part; ok=0
: > "$dossier/booking-2026-12-01.tar.gz.part"
cp "$tmp/autre.txt" "$dossier/notes.txt"
lancer || ok=1
sans_part || ok=1
[ "$(nb_archives)" = 1 ] || ok=1
[ -f "$dossier/notes.txt" ] || ok=1
resultat part_ancien "$ok"

# configuration absente ou incomplète
nouveau_cas config; ok=0
if bash "$script" "$cas/inexistant.env" > /dev/null 2> "$cas/err"; then ok=1; fi
[ -s "$cas/err" ] || ok=1
resultat config_absente "$ok"

ok=0
printf 'SOURCE=x@y\n' > "$cas/incomplet.env"
if bash "$script" "$cas/incomplet.env" > /dev/null 2> "$cas/err"; then ok=1; fi
grep -q DOSSIER "$cas/err" || ok=1
resultat dossier_manquant "$ok"

ok=0
printf 'DOSSIER=%s\n' "$cas/d" > "$cas/incomplet2.env"
if bash "$script" "$cas/incomplet2.env" > /dev/null 2> "$cas/err"; then ok=1; fi
grep -q SOURCE "$cas/err" || ok=1
resultat source_manquante "$ok"

exit "$echec"
