#!/usr/bin/env bash
# Tests de produire.sh : docker est remplacé par un double placé en tête du PATH.
set -uo pipefail

ici="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
script="$ici/../produire.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/bin" "$tmp/volume/app/photos" "$tmp/volume/logs"
echo photo > "$tmp/volume/app/photos/a.jpg"
echo log > "$tmp/volume/logs/x.log"

cat > "$tmp/bin/docker" <<'STUB'
#!/usr/bin/env bash
case "$*" in
  "compose -p booking-prod exec -T pgsql pg_dump -Fc -U booking booking")
    [ "${STUB_PG_ECHEC:-0}" = 1 ] && exit 1
    printf 'DUMP-FICTIF'
    ;;
  "volume inspect -f {{.Mountpoint}} booking-prod_storage")
    echo "$STUB_VOLUME"
    ;;
  *) echo "docker : appel inattendu : $*" >&2; exit 2 ;;
esac
STUB
chmod +x "$tmp/bin/docker"

echec=0
resultat() { # $1 = nom, $2 = 0 si réussi
  if [ "$2" = 0 ]; then echo "OK   $1"; else echo "ECHEC $1"; echec=1; fi
}

export PATH="$tmp/bin:$PATH" STUB_VOLUME="$tmp/volume"

# cas_nominal
ok=0
PROJET=booking-prod bash "$script" > "$tmp/out.tgz" 2> "$tmp/err" || ok=1
liste="$(tar -tzf "$tmp/out.tgz" 2>/dev/null)" || ok=1
grep -qx 'booking.dump' <<< "$liste" || ok=1
grep -qx 'app/photos/a.jpg' <<< "$liste" || ok=1
grep -q 'logs/x.log' <<< "$liste" && ok=1
[ "$(tar -xzOf "$tmp/out.tgz" booking.dump 2>/dev/null)" = "DUMP-FICTIF" ] || ok=1
resultat cas_nominal "$ok"

# pg_dump_en_echec
ok=0
if STUB_PG_ECHEC=1 bash "$script" > "$tmp/out2.tgz" 2> "$tmp/err2"; then ok=1; fi
[ ! -s "$tmp/out2.tgz" ] || ok=1
resultat pg_dump_en_echec "$ok"

exit "$echec"
