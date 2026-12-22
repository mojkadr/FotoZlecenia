#!/bin/bash
# E2E FotoZleceń na stagingu foto. z Git Basha (polecenia dla serwera tylko z Basha — PowerShell 5.1 gubi cudzysłowy
# w argumentach plink/pscp). Odpowiednik e2e-zlecenia.ps1: token bramki z serwera do zmiennej środowiskowej (nie jest
# wypisywany), plik tokenu kasowany po teście. Bez ciasteczka bramki każdy adres foto. przekierowuje na produkcję.
#   bash tests/staging/e2e-zlecenia.sh <test> <argumenty testu…>      np. cyfrowa <ciasteczka> <zrzuty> <dane.json> [edge|firefox]
set -u
TEST="${1:-}"
[ -n "$TEST" ] || { echo "podaj nazwę testu (tests/e2e/<test>.e2e.js)"; exit 1; }
shift
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
PLIK="$REPO/tests/e2e/$TEST.e2e.js"
[ -f "$PLIK" ] || { echo "nie ma testu $PLIK"; exit 1; }
SP="$(cygpath -m "${TEMP:-/tmp}")/fotozlecenia-e2e" # C:/… — ścieżka zrozumiała i dla Basha, i dla pscp.exe
mkdir -p "$SP"
TF="$SP/stg.tok"
if [ ! -f "$TF" ]; then
	MSYS_NO_PATHCONV=1 "C:/Program Files/PuTTY/pscp.exe" -batch -q -P 64321 -i C:/Users/margo/.ssh/hostido.ppk host820499@host820499.hostido.net.pl:/home/host820499/foto-staging-token "$TF"
fi
[ -s "$TF" ] || { echo "brak tokenu bramki — test nie ruszył"; rm -f "$TF"; exit 1; }
FOTO_STAGING_TOKEN="$(tr -d '[:space:]' < "$TF")"
rm -f "$TF" # Plik tokenu nie zostaje na dysku.
echo "token bramki: ${#FOTO_STAGING_TOKEN} znaków"
cd "$REPO" || exit 1
FOTO_STAGING_TOKEN="$FOTO_STAGING_TOKEN" NODE_PATH="D:/CLAUDE/node-tools/node_modules" node "$PLIK" "$@"
