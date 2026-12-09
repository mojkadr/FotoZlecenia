#!/bin/bash
# Wdrożenie FotoZleceń 2.15.0 razem z FotoDostępem 0.3.6 na sesje.mojkadr.eu (żywy sklep) albo próba na stagingu
# foto.margol.xce.pl. W katalogu domowym muszą leżeć fotozlecenia-2.15.0.zip i fotodostep-0.3.6.zip.
# Każdy etap to osobne wywołanie — następny dopiero po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz215.sh <domena> <etap>
#   kopia    → baza i katalogi obu wtyczek do ~/foto-kopie/ (poza webrootem); na stronie nic się nie zmienia
#   wgraj    → rozpakowanie obu paczek (FotoDostęp pierwszy), składnia PHP, wersje z żywego WordPressa, liczba wydań
#              i zamówień archiwum przed i po, czyszczenie cache, sumy plików do ~/md5-fz215.txt (porównanie z paczkami)
#   uklad    → „Nazwa folderu klienta” w FotoDostępie na {data}_{nazwisko}_{nr}; wypisuje wartość przed i po.
#              Dotyczy folderów tworzonych od teraz (zamówienia sklepu i pliki RAW) — istniejących nie rusza
#   stan     → tylko odczyt: wersje, układ nazwy, folder klientów, folder RAW-ów, czy zamówienie RAW da się wydać
#   sprzataj → kasuje paczki, sumy i ten skrypt z katalogu domowego (kopie w ~/foto-kopie/ zostają)
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
P=$(wp db prefix --skip-plugins --skip-themes 2>/dev/null)

liczby() {
	wp db query --skip-plugins --skip-themes --skip-column-names "SELECT CONCAT('wydania=', (SELECT COUNT(*) FROM ${P}fotodostep_deliveries), ' archiwum=', (SELECT COUNT(*) FROM ${P}fotodostep_archive))"
}
stan() {
	wp eval '
		$fd = function_exists( "FotoDostep\\Woo\\settings" ) ? FotoDostep\Woo\settings() : array();
		$fz = (array) get_option( "fotozlecenia_settings_qnap", array() );
		printf( "fotozlecenia=%s fotodostep=%s\n", defined( "FOTOZLECENIA_VERSION" ) ? FOTOZLECENIA_VERSION : "-", defined( "FOTODOSTEP_VERSION" ) ? FOTODOSTEP_VERSION : "-" );
		printf( "układ nazwy folderu=%s | folder klientów=%s\n", $fd["naming"] ?? "-", $fd["clients_path"] ?? "-" );
		printf( "folder RAW-ów=%s\n", "" === (string) ( $fz["raw_path"] ?? "" ) ? "(nieustawiony — Ustawienia → QNAP)" : $fz["raw_path"] );
		printf( "zamówienie RAW da się wydać: %s\n", defined( "FotoDostep\\Woo\\ITEM_FILE" ) && has_action( "woocommerce_order_action_fotodostep_force_grant" ) ? "tak" : "NIE" );
	'
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	wp db export ~/foto-kopie/"$NAZWA"-przed-fz215-"$STAMP".sql --quiet || exit 1
	chmod 600 ~/foto-kopie/"$NAZWA"-przed-fz215-"$STAMP".sql
	tar -czf ~/foto-kopie/"$NAZWA"-wtyczki-przed-fz215-"$STAMP".tgz -C wp-content/plugins fotozlecenia fotodostep || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	liczby
	;;
wgraj)
	for paczka in ~/fotodostep-0.3.6.zip ~/fotozlecenia-2.15.0.zip; do
		[ -f "$paczka" ] || { echo "brak $paczka — nic nie zmieniono"; exit 1; }
	done
	PRZED=$(liczby)
	unzip -oq ~/fotodostep-0.3.6.zip -d wp-content/plugins || { echo "rozpakowanie FotoDostępu nieudane"; exit 1; }
	unzip -oq ~/fotozlecenia-2.15.0.zip -d wp-content/plugins || { echo "rozpakowanie FotoZleceń nieudane"; exit 1; }
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotodostep wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	echo "przed: $PRZED"
	echo "po:    $(liczby)"
	wp plugin is-active litespeed-cache 2>/dev/null && wp litespeed-purge all
	( cd wp-content/plugins && find fotozlecenia fotodostep -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz215.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz215.txt)\n' "$(wc -l < ~/md5-fz215.txt)"
	;;
uklad)
	wp eval '
		$o = (array) get_option( "fotodostep_woo", array() );
		echo "przed: " . ( $o["naming"] ?? "(brak)" ) . PHP_EOL;
		$o["naming"] = "date_lastname_id";
		update_option( "fotodostep_woo", $o );
		echo "po:    " . FotoDostep\Woo\settings()["naming"] . PHP_EOL;
	'
	;;
stan)
	stan
	liczby
	;;
sprzataj)
	rm -f ~/fotodostep-0.3.6.zip ~/fotozlecenia-2.15.0.zip ~/md5-fz215.txt ~/sesje-wdrozenie-fz215.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz215.sh <domena> <kopia|wgraj|uklad|stan|sprzataj>"; exit 1 ;;
esac
