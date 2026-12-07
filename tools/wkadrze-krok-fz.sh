#!/bin/bash
# Krótkie wywołania wdrożenia FotoZleceń u Izy (i próby na stagingu) z laptopa — Łukasz wkleja je do czatu Claude Code
# (Git Bash), jedno na raz; długie polecenia pscp/plink siedzą tutaj.
#   bash D:/CLAUDE/GitHub/mojkadr/PhotoJob-Organizer/tools/wkadrze-krok-fz.sh wyslij           → paczka, próba i skrypt
#                                                                                              do ~/ na Hostido + SHA-256
#   bash D:/CLAUDE/GitHub/mojkadr/PhotoJob-Organizer/tools/wkadrze-krok-fz.sh <domena> <etap>  → etap skryptu na serwerze
set -u
export MSYS_NO_PATHCONV=1 # Git Bash nie przerabia „host:/home/…” na ścieżkę Windows; ścieżki lokalne same w formie D:/…
REPO="$(cd "$(dirname "$0")/.." && pwd -W)"
HOST="host820499@host820499.hostido.net.pl"
KEY="C:/Users/margo/.ssh/hostido.ppk"
PLINK="/c/Program Files/PuTTY/plink.exe"
PSCP="/c/Program Files/PuTTY/pscp.exe"
ZIP="fotozlecenia-2.14.2.zip"

na_serwerze() {
	"$PLINK" -ssh -i "$KEY" -P 64321 -batch "$HOST" "$1"
}

case "${1:-}" in
wyslij)
	[ -f "$REPO/releases/$ZIP" ] || { echo "brak $REPO/releases/$ZIP — najpierw python build-zip.py"; exit 1; }
	"$PSCP" -P 64321 -i "$KEY" -batch -q "$REPO/releases/$ZIP" "$REPO/tests/staging/bez-woo-staging.php" "$REPO/tools/wkadrze-wdrozenie-fz.sh" "$HOST:/home/host820499/" || exit 1
	echo "laptop:"; ( cd "$REPO/releases" && sha256sum "$ZIP" )
	echo "serwer:"; na_serwerze "cd ~ && sha256sum $ZIP"
	;;
wkadrze.eu|foto.margol.xce.pl)
	[ -n "${2:-}" ] || { echo "podaj etap: kopia|wgraj|proba|sprzataj"; exit 1; }
	na_serwerze "bash ~/wkadrze-wdrozenie-fz.sh $1 $2"
	;;
*)
	echo "użycie: wkadrze-krok-fz.sh wyslij | <wkadrze.eu|foto.margol.xce.pl> <etap>"; exit 1 ;;
esac
