#!/bin/bash
# Wdrożenie FotoZleceń 2.25.1 na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl: bez starego formularza raportu
# księgowego (Kwitek → „Raport księgowy” ma tylko zestawienie z wyciągu MT940). Zmienia się tylko kod FotoZleceń, baza
# bez migracji, FotoWybór bez zmian. W katalogu domowym musi leżeć paczka. Każdy etap to osobne wywołanie — następny
# po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2251.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, usunięcie dwóch plików, których w 2.25.1 już nie ma (rozpakowanie ich nie kasuje),
#              składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2251-<strona>.txt (porównanie
#              z paczką: tools/md5-paczka-serwer.py — „tylko na serwerze 0” = nic starego nie zostało)
#   stan     → sam odczyt: wersja, czy usunięte pliki zniknęły, puste pliki .php we wtyczkach (ślad uszkodzenia),
#              render ekranów jako administrator — lista zamówień i raport księgowy (rozmiar i znaczniki, HTML
#              odrzucony: bez danych klientów)
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.25.1.zip
SUMY=~/md5-fz2251-"$NAZWA".txt
USUNIETE="wp-content/plugins/fotozlecenia/includes/class-excel-exporter.php wp-content/plugins/fotozlecenia/admin/js/admin-scripts.js"

# Sam odczyt. Bez e-maili, nazwisk i kwot: wersja, tak/nie, rozmiary, ścieżki plików wtyczek.
stan() {
	printf 'fotozlecenia=%s\n' "$(wp eval 'echo defined( "FOTOZLECENIA_VERSION" ) ? FOTOZLECENIA_VERSION : "-";' 2>/dev/null)"
	for f in $USUNIETE; do
		[ -e "$f" ] && echo "plik starego raportu JEST: $f" || echo "plik starego raportu usunięty: ${f##*/}"
	done
	echo "puste pliki .php we wtyczkach (fluentformpro/…/receipt/body.php jest pusty w samej paczce):"
	find wp-content/plugins -name '*.php' -size 0 -printf '  %TY-%Tm-%Td %TH:%TM %p\n' | sort
	wp eval-file - 2>&1 <<'PHP' | grep -v -E '^(PHP )?(Warning|Notice|Deprecated)'
<?php
// Render ekranów jak w kokpicie: pliki panelu FotoZleceń (wczytywane tylko przy is_admin()), administrator, HTML do bufora.
require_once ABSPATH . 'wp-admin/includes/admin.php';
preg_match_all( '/require_once FOTOZLECENIA_PLUGIN_DIR \. \x27([^\x27]+)\x27/', (string) file_get_contents( FOTOZLECENIA_PLUGIN_DIR . 'includes/fotozlecenia-start.php' ), $m );
foreach ( $m[1] as $plik ) {
	require_once FOTOZLECENIA_PLUGIN_DIR . $plik;
}
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
$GLOBALS['pagenow'] = 'admin.php';
$ekrany = array(
	'lista zamówień'  => array( 'fotopanel-fotozlecenia', static fn () => FotoZlecenia_FotoPanel::render() ),
	'raport księgowy' => array( 'fotozlecenia-accounting-report', static fn () => FotoZlecenia_Accounting_Report_Page::get_instance()->render() ),
);
foreach ( $ekrany as $nazwa => list( $strona, $render ) ) {
	$_GET['page']           = $strona;
	$GLOBALS['plugin_page'] = $strona;
	ob_start();
	try {
		$render();
		$html = (string) ob_get_clean();
	} catch ( Throwable $e ) {
		ob_end_clean();
		printf( "render %s: BŁĄD %s: %s @ %s:%d\n", $nazwa, get_class( $e ), substr( $e->getMessage(), 0, 300 ), str_replace( ABSPATH, '', $e->getFile() ), $e->getLine() );
		continue;
	}
	$znaczniki = 'raport księgowy' === $nazwa
		? sprintf( ' | zestawienie z wyciągu %s | stary formularz %s', false !== strpos( $html, 'data-fz-raport-miesieczny' ) ? 'jest' : 'BRAK', false !== strpos( $html, 'fotozlecenia_export_accounting' ) ? 'JEST' : 'brak' )
		: sprintf( ' | pasek „Anuluj zaznaczone” %s', false !== strpos( $html, 'data-fz-anuluj' ) ? 'jest' : 'BRAK' );
	printf( "render %s: OK, %d kB%s\n", $nazwa, (int) round( strlen( $html ) / 1024 ), $znaczniki );
}
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2251-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FZ" ] || { echo "brak $FZ — nic nie zmieniono"; exit 1; }
	unzip -oq "$FZ" -d wp-content/plugins || { echo "rozpakowanie $FZ nieudane"; exit 1; }
	for f in $USUNIETE; do
		rm -f "$f"
	done
	rmdir wp-content/plugins/fotozlecenia/admin/js 2>/dev/null
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > "$SUMY"
	printf 'plików na serwerze: %s (sumy w %s)\n' "$(wc -l < "$SUMY")" "$SUMY"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FZ" ~/md5-fz2251-*.txt ~/sesje-wdrozenie-fz2251.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2251.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
