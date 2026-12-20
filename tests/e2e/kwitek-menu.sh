#!/usr/bin/env bash
# 2.23.0 — stawia lokalny WordPress (Playground CLI, PHP 8.1 jak u Izy, SQLite, bez Woo) z paczkami FotoPanelu,
# FotoWyboru, FotoDostępu i FotoZleceń, puszcza tests/e2e/kwitek-menu.e2e.js w Edge i Firefoksie, gasi serwer.
# 2.24.0: przed nim tests/e2e/raport-miesieczny.e2e.js (raport miesięczny według wpłat — zanim menu test wyłącza moduły).
# 2.25.0: i tests/e2e/anulowanie.e2e.js — z atrapą kasy „fc” (tests/e2e/atrapa-kasy, wtyczka tylko w tym WordPressie).
#   bash tests/e2e/kwitek-menu.sh                                   → paczka z VERSION; kod 1 przy FAIL
#   bash tests/e2e/kwitek-menu.sh releases/fotozlecenia-2.22.1.zip  → kontrola negatywna: stara paczka MUSI paść
# Paczki rdzenia: ../fotopanel/dist (wersje jak na sesje.). Zrzuty: katalog roboczy wypisany na końcu.
set -euo pipefail

sciezka() { (cd "$1" && (pwd -W 2>/dev/null || pwd)); }
FZ="$(sciezka "$(dirname "$0")/../..")"
FP="$(sciezka "$FZ/../fotopanel")"
PACZKA="${1:-$FZ/releases/fotozlecenia-$(tr -d '[:space:]' < "$FZ/VERSION").zip}"
PORT="${KWITEK_PORT:-9431}"
[ -f "$PACZKA" ] || { echo "FAIL: nie ma paczki $PACZKA (python build-zip.py)"; exit 1; }

ROB="$(cygpath -m "$(mktemp -d)" 2>/dev/null || mktemp -d)"
mkdir -p "$ROB/wtyczki" "$ROB/zrzuty" "$ROB/gotowe"
for Z in "$FP/dist/fotopanel-0.2.12.zip" "$FP/dist/fotowybor-0.3.2.zip" "$FP/dist/fotodostep-0.3.6.zip" "$PACZKA"; do
	unzip -qo "$Z" -d "$ROB/wtyczki"
done
cat > "$ROB/blueprint.json" <<'JSON'
{
  "steps": [
    { "step": "activatePlugin", "pluginPath": "fotopanel/fotopanel.php" },
    { "step": "activatePlugin", "pluginPath": "fotowybor/fotowybor.php" },
    { "step": "activatePlugin", "pluginPath": "fotodostep/fotodostep.php" },
    { "step": "activatePlugin", "pluginPath": "fotozlecenia/fotozlecenia.php" },
    { "step": "activatePlugin", "pluginPath": "fz-e2e-atrapa-kasy/atrapa-kasy.php" },
    { "step": "runPHP", "code": "<?php require '/wordpress/wp-load.php'; file_put_contents( '/gotowe/aktywne.txt', implode( ' ', get_option( 'active_plugins' ) ) );" }
  ]
}
JSON

MONTAZ=()
for W in fotopanel fotowybor fotodostep fotozlecenia; do
	MONTAZ+=(--mount-dir "$ROB/wtyczki/$W" "/wordpress/wp-content/plugins/$W")
done
ATRAPA=(--mount-dir "$(sciezka "$FZ/tests/e2e/atrapa-kasy")" /wordpress/wp-content/plugins/fz-e2e-atrapa-kasy)
# Serwer Playgroundu słucha na wszystkich interfejsach, a testowy WordPress ma hasło admin/password — wiązanie z 127.0.0.1
# przez `node --require` (Zasoby/Wtyczki WordPress/Proba-wtyczki-na-lokalnym-WordPressie-Playground.md). `kill` na
# powłoce nie zabija procesu node pod Windows — gaszenie po porcie.
LOKALNIE="$(sciezka "$FZ/../../lukruk33/margol-bloki/narzedzia")/tylko-lokalnie.cjs"
[ -f "$LOKALNIE" ] || { echo "FAIL: brak $LOKALNIE — bez niego serwer widzi cała sieć"; exit 1; }
nasluchuje() { netstat -ano | grep -E "[:.]$PORT[[:space:]].*LISTENING"; }
zgas() { for P in $(nasluchuje | awk '{print $NF}' | sort -u); do taskkill //PID "$P" //T //F > /dev/null 2>&1 || true; done; }
[ -z "$(nasluchuje)" ] || { echo "FAIL: port $PORT zajęty (inny serwer?) — ustaw KWITEK_PORT"; exit 1; }
NODE_OPTIONS="--require=$LOKALNIE" MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.63 server --php=8.1 --port="$PORT" \
	--blueprint="$ROB/blueprint.json" "${MONTAZ[@]}" "${ATRAPA[@]}" --mount-dir "$ROB/gotowe" /gotowe > "$ROB/serwer.log" 2>&1 &
SERWER=$!
trap 'zgas' EXIT

# Serwer odpowiada, zanim blueprint skończy aktywacje (zmierzone: Edge zastał FotoZlecenia jeszcze wyłączone) —
# czekamy na plik z ostatniego kroku blueprintu, nie na odpowiedź HTTP.
for _ in $(seq 1 120); do
	[ -s "$ROB/gotowe/aktywne.txt" ] && break
	kill -0 "$SERWER" 2>/dev/null || { tail -20 "$ROB/serwer.log"; echo "FAIL: serwer padł"; exit 1; }
	sleep 2
done
[ -s "$ROB/gotowe/aktywne.txt" ] || { tail -20 "$ROB/serwer.log"; echo "FAIL: blueprint nie doszedł do końca"; exit 1; }
for W in fotopanel/fotopanel fotowybor/fotowybor fotodostep/fotodostep fotozlecenia/fotozlecenia fz-e2e-atrapa-kasy/atrapa-kasy; do
	grep -q "$W.php" "$ROB/gotowe/aktywne.txt" || { echo "FAIL: $W nie jest włączony: $(cat "$ROB/gotowe/aktywne.txt")"; exit 1; }
done
curl -fsS -o /dev/null "http://127.0.0.1:$PORT/wp-login.php" || { tail -20 "$ROB/serwer.log"; echo "FAIL: serwer nie odpowiada"; exit 1; }
nasluchuje | grep -qvE "127\.0\.0\.1:$PORT[[:space:]]" && { nasluchuje; echo "FAIL: serwer słucha poza 127.0.0.1"; exit 1; }
echo "serwer: $(nasluchuje | awk '{print $2}' | sort -u | tr '\n' ' ')"

echo "paczka: $PACZKA"
ZLE=0
for TEST in raport-miesieczny anulowanie kwitek-menu; do
	for SILNIK in edge firefox; do
		echo "== $TEST ($SILNIK)"
		NODE_PATH="${NODE_PATH:-D:/CLAUDE/node-tools/node_modules}" node "$FZ/tests/e2e/$TEST.e2e.js" "http://127.0.0.1:$PORT" "$ROB/zrzuty" "$SILNIK" || ZLE=1
	done
done
grep -iE 'PHP (Fatal|Warning|Deprecated)' "$ROB/serwer.log" && { echo "FAIL: ostrzeżenia PHP w logu serwera"; ZLE=1; }
zgas
[ -z "$(nasluchuje)" ] || { echo "FAIL: serwer na porcie $PORT dalej działa"; ZLE=1; }

# Część PHP etapu `stan` skryptu wdrożenia — na tym samym zestawie wtyczek, zanim pójdzie na serwer.
mkdir -p "$ROB/stan"
sed -n '/^<?php$/,/^PHP$/p' "$FZ/tools/sesje-wdrozenie-fz2250.sh" | sed '$d' > "$ROB/stan/stan.php"
[ -s "$ROB/stan/stan.php" ] || { echo "FAIL: nie wyciąłem części PHP z tools/sesje-wdrozenie-fz2250.sh"; exit 1; }
cat > "$ROB/stan/uruchom.php" <<'PHP'
<?php
require '/wordpress/wp-load.php';
set_error_handler( static function ( $nr, $tekst, $plik, $linia ) { echo "OSTRZEŻENIE PHP: $tekst ($plik:$linia)\n"; return true; } );
ob_start( static function ( string $t ): string { file_put_contents( '/stan/wynik.txt', $t, FILE_APPEND ); return ''; } );
require '/stan/stan.php';
PHP
cat > "$ROB/stan/blueprint.json" <<'JSON'
{
  "steps": [
    { "step": "activatePlugin", "pluginPath": "fotopanel/fotopanel.php" },
    { "step": "activatePlugin", "pluginPath": "fotowybor/fotowybor.php" },
    { "step": "activatePlugin", "pluginPath": "fotodostep/fotodostep.php" },
    { "step": "activatePlugin", "pluginPath": "fotozlecenia/fotozlecenia.php" },
    { "step": "runPHP", "code": "<?php require '/stan/uruchom.php';" }
  ]
}
JSON
NODE_OPTIONS="--require=$LOKALNIE" MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.63 run-blueprint --php=8.1 --blueprint="$ROB/stan/blueprint.json" \
	"${MONTAZ[@]}" --mount-dir "$ROB/stan" /stan > "$ROB/stan/playground.log" 2>&1 || true
echo "--- etap „stan” skryptu wdrożenia:"
if [ -s "$ROB/stan/wynik.txt" ]; then
	cat "$ROB/stan/wynik.txt"
	grep -qE '^OSTRZEŻENIE PHP' "$ROB/stan/wynik.txt" && { echo "FAIL: etap stan z ostrzeżeniem"; ZLE=1; }
else
	tail -5 "$ROB/stan/playground.log"; echo "FAIL: brak wyniku etapu stan"; ZLE=1
fi
echo "zrzuty: $ROB/zrzuty"
exit "$ZLE"
