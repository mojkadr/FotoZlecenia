#!/bin/bash
# Wdrożenie FotoZleceń 2.25.2 na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl: „Szukaj” na liście zamówień
# znajduje zamówienia z galerii po nazwisku i e-mailu kupującego. Zmienia się tylko kod FotoZleceń (jedna funkcja), baza
# bez migracji, FotoWybór bez zmian. W katalogu domowym musi leżeć paczka. Każdy etap to osobne wywołanie — następny
# po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2252.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2252-<strona>.txt
#              (porównanie z paczką: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersja i render listy zamówień jako administrator — bez szukania i z szukaniem po e-mailu
#              oraz po nazwisku kupującego najnowszego zamówienia z galerii. Wypisuje tylko liczby wierszy (frazy, HTML
#              i dane klientów zostają na serwerze). PRZED wdrożeniem szukanie daje 0 wierszy z galerii, PO — co najmniej 1.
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
FZ=~/fotozlecenia-2.25.2.zip
SUMY=~/md5-fz2252-"$NAZWA".txt

# Sam odczyt. Bez e-maili, nazwisk i kwot: wersja i liczby wierszy listy.
stan() {
	wp eval-file - 2>&1 <<'PHP' | grep -v -E '^(PHP )?(Warning|Notice|Deprecated)'
<?php
// Render listy jak w kokpicie: pliki panelu FotoZleceń (wczytywane tylko przy is_admin()), administrator, HTML do bufora.
require_once ABSPATH . 'wp-admin/includes/admin.php';
preg_match_all( '/require_once FOTOZLECENIA_PLUGIN_DIR \. \x27([^\x27]+)\x27/', (string) file_get_contents( FOTOZLECENIA_PLUGIN_DIR . 'includes/fotozlecenia-start.php' ), $m );
foreach ( $m[1] as $plik ) {
	require_once FOTOZLECENIA_PLUGIN_DIR . $plik;
}
echo 'fotozlecenia=' . FOTOZLECENIA_VERSION . "\n";
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
$GLOBALS['pagenow']     = 'admin.php';
$_GET['page']           = 'fotopanel-fotozlecenia';
$GLOBALS['plugin_page'] = 'fotopanel-fotozlecenia';
$lista = FotoZlecenia_Galerie::zamowienia( array( 'limit' => 1 ) );
$z     = is_wp_error( $lista ) || array() === $lista ? array( 'id' => 0 ) : $lista[0];
$slowa = preg_split( '/\s+/u', trim( (string) ( $z['kupujacy'] ?? '' ) ) );
$proby = array( 'bez szukania' => '' );
if ( 0 === (int) $z['id'] ) {
	echo "brak zamówień z galerii — szukania nie ma na czym sprawdzić, sam render listy\n";
} else {
	$proby['po e-mailu (część przed @)'] = (string) strtok( (string) ( $z['email'] ?? '' ), '@' );
	$proby['po nazwisku kupującego']     = (string) end( $slowa );
}
foreach ( $proby as $opis => $fraza ) {
	if ( '' === $fraza && 'bez szukania' !== $opis ) {
		echo "szukaj $opis: najnowsze zamówienie nie ma tego pola\n";
		continue;
	}
	$_GET['search'] = $fraza;
	ob_start();
	try {
		FotoZlecenia_FotoPanel::render();
		$html = (string) ob_get_clean();
	} catch ( Throwable $e ) {
		ob_end_clean();
		printf( "szukaj %s: BŁĄD %s @ %s:%d\n", $opis, get_class( $e ), str_replace( ABSPATH, '', $e->getFile() ), $e->getLine() );
		continue;
	}
	printf( "szukaj %s: wierszy z galerii %d, w tym najnowsze zamówienie %s\n", $opis, preg_match_all( '/data-fz-galeria-wiersz="/', $html ), false !== strpos( $html, 'data-fz-galeria-wiersz="' . (int) $z['id'] . '"' ) ? 'tak' : 'NIE' );
}
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2252-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FZ" ] || { echo "brak $FZ — nic nie zmieniono"; exit 1; }
	unzip -oq "$FZ" -d wp-content/plugins || { echo "rozpakowanie $FZ nieudane"; exit 1; }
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
	rm -f "$FZ" ~/md5-fz2252-*.txt ~/sesje-wdrozenie-fz2252.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2252.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
