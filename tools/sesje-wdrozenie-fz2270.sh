#!/bin/bash
# Wdrożenie FotoZleceń 2.27.0 razem z FotoDostępem 0.3.9 na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl:
# „📲 Wyślij wersję elektroniczną” przy opłaconym zamówieniu z galerii z odbitkami (klient, który nie odbierze odbitek
# na czas, dostaje mailem link do tych zdjęć — bez opłaty). Zmienia się tylko kod obu wtyczek, baza bez migracji
# (tabela wydań FotoDostępu bez zmian). W katalogu domowym muszą leżeć obie paczki.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2270.sh <domena> <etap>
#   kopia    → wtyczki fotodostep i fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie obu paczek (najpierw FotoDostęp), składnia PHP, stan PO, cache, sumy plików do
#              ~/md5-fz2270-<strona>.txt (porównanie z paczkami: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersje, czy FotoDostęp umie wydać na prośbę, wydania wg stanu (liczby), folder wydań,
#              render listy zamówień jako administrator — ile przycisków, ile wyłączonych, czy jest skrypt przycisku.
#              Bez e-maili, nazwisk i kwot.
#   sprzataj → raz, na końcu: kasuje paczki, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować oba .tgz z ~/foto-kopie/ do wp-content/plugins (nowe pliki zostaną, nieużywane).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FD=~/fotodostep-0.3.9.zip
FZ=~/fotozlecenia-2.27.0.zip
SUMY=~/md5-fz2270-"$NAZWA".txt

# Sam odczyt: wersje, tak/nie, liczby.
stan() {
	wp eval-file - 2>&1 <<'PHP' | grep -v -E '^(PHP )?(Warning|Notice|Deprecated)'
<?php
global $wpdb;
$tn = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
printf( "fotozlecenia=%s | fotodostep=%s | wydanie na prośbę (deliver_on_request): %s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', defined( 'FOTODOSTEP_VERSION' ) ? FOTODOSTEP_VERSION : '-', $tn( function_exists( 'FotoDostep\Wydanie\deliver_on_request' ) ) );
if ( function_exists( 'FotoDostep\Wydanie\Db\table' ) ) {
	$stany = (array) $wpdb->get_results( 'SELECT status, COUNT(*) AS ile FROM ' . FotoDostep\Wydanie\Db\table() . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- nazwa tabeli z kodu.
	echo 'wydania wg stanu: ' . ( array() === $stany ? 'brak' : implode( ', ', array_map( static fn ( $r ) => $r['status'] . '=' . $r['ile'], $stany ) ) ) . "\n";
	echo 'folder wydań na NAS-ie: ' . FotoDostep\Wydanie\cyfrowe_folder() . "\n";
}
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
$przyciski = preg_match_all( '/<button[^>]*data-fz-cyfrowa-wyslij="\d+"[^>]*>/', $html, $b );
$wylaczone = count( array_filter( $b[0], static fn ( $t ) => str_contains( $t, 'disabled' ) ) );
printf( "render listy: OK, %d kB | wierszy z galerii %d | przycisków „Wyślij wersję elektroniczną” %d (wyłączonych %d) | skrypt przycisku %s\n", (int) round( strlen( $html ) / 1024 ), preg_match_all( '/data-fz-galeria-wiersz="/', $html ), $przyciski, $wylaczone, $tn( str_contains( $html, 'fotozlecenia_wyslij_cyfrowa' ) ) );
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotodostep-przed-fz2270-"$STAMP".tgz -C wp-content/plugins fotodostep || exit 1
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2270-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FD" ] && [ -f "$FZ" ] || { echo "brak $FD albo $FZ — nic nie zmieniono"; exit 1; }
	unzip -oq "$FD" -d wp-content/plugins || { echo "rozpakowanie $FD nieudane — FotoZleceń nie ruszono"; exit 1; }
	unzip -oq "$FZ" -d wp-content/plugins || { echo "rozpakowanie $FZ nieudane (FotoDostęp już nowy — działa też ze starymi FotoZleceniami)"; exit 1; }
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotodostep wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotodostep fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > "$SUMY"
	printf 'plików na serwerze: %s (sumy w %s)\n' "$(wc -l < "$SUMY")" "$SUMY"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FD" "$FZ" ~/md5-fz2270-*.txt ~/sesje-wdrozenie-fz2270.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2270.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
