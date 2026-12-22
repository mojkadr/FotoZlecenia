#!/bin/bash
# Wdrożenie FotoZleceń 2.27.1 na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl: przycisk „📲 Wyślij wersję
# elektroniczną” z tym samym wcięciem co pozycje zamówienia (sam CSS). FotoDostęp 0.3.9 bez zmian, baza bez migracji.
# W katalogu domowym musi leżeć paczka. Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2271.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, cache, sumy plików do ~/md5-fz2271-<strona>.txt
#              (porównanie z paczką: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersje, render listy zamówień jako administrator — ile przycisków i czy w stronie jest
#              nowa reguła wcięcia. Bez e-maili, nazwisk i kwot.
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
FZ=~/fotozlecenia-2.27.1.zip
SUMY=~/md5-fz2271-"$NAZWA".txt

# Sam odczyt: wersje, tak/nie, liczby.
stan() {
	wp eval-file - 2>&1 <<'PHP' | grep -v -E '^(PHP )?(Warning|Notice|Deprecated)'
<?php
$tn = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
printf( "fotozlecenia=%s | fotodostep=%s | wydanie na prośbę: %s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', defined( 'FOTODOSTEP_VERSION' ) ? FOTODOSTEP_VERSION : '-', $tn( function_exists( 'FotoDostep\Wydanie\deliver_on_request' ) ) );
// Render listy jak w kokpicie: pliki panelu FotoZleceń (wczytywane tylko przy is_admin()), administrator, HTML do bufora.
require_once ABSPATH . 'wp-admin/includes/admin.php';
preg_match_all( '/require_once FOTOZLECENIA_PLUGIN_DIR \. \x27([^\x27]+)\x27/', (string) file_get_contents( FOTOZLECENIA_PLUGIN_DIR . 'includes/fotozlecenia-start.php' ), $m );
foreach ( $m[1] as $plik ) {
	require_once FOTOZLECENIA_PLUGIN_DIR . $plik;
}
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
$GLOBALS['pagenow']     = 'admin.php';
$_GET['page']           = 'fotopanel-fotozlecenia';
$GLOBALS['plugin_page'] = 'fotopanel-fotozlecenia';
ob_start();
try {
	FotoZlecenia_FotoPanel::render();
	$html = (string) ob_get_clean();
} catch ( Throwable $e ) {
	ob_end_clean();
	printf( "render listy: BŁĄD %s @ %s:%d\n", get_class( $e ), str_replace( ABSPATH, '', $e->getFile() ), $e->getLine() );
	return;
}
printf( "render listy: OK, %d kB | wierszy z galerii %d | przycisków „Wyślij wersję elektroniczną” %d | wcięcie przycisku jak pozycje (2.27.1): %s\n", (int) round( strlen( $html ) / 1024 ), preg_match_all( '/data-fz-galeria-wiersz="/', $html ), preg_match_all( '/<button[^>]*data-fz-cyfrowa-wyslij="\d+"/', $html ), $tn( str_contains( $html, '.fz-cyfrowa { margin:0 24px 12px;' ) ) );
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2271-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
	rm -f "$FZ" ~/md5-fz2271-*.txt ~/sesje-wdrozenie-fz2271.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2271.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
