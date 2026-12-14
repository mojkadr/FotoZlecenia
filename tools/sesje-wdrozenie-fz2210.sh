#!/bin/bash
# Wdrożenie FotoZleceń 2.21.0 (znaczek „dostęp nadany” zostaje po przeładowaniu i mówi, kiedy wyszedł mail; druk
# zamówienia z galerii bez wpłaty po zatwierdzeniu) na sesje.mojkadr.eu albo próba na stagingu foto.margol.xce.pl.
# Zmienia się tylko kod wtyczki: baza bez zmian, żadnej migracji. W katalogu domowym musi leżeć paczka.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2210.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2210-<strona>.txt
#              (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy; porównanie z paczką:
#              tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersja, numeracja paczek druku (licznik, numer startowy, wydane numery), napis znaczka przy
#              ostatnich zamówieniach z nadawaniem dostępu, próba druku bez wpłaty na zamówieniach czekających na wpłatę
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins (starsza wersja nie czyta nowych pól zapisu nadania).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.21.0.zip
SUMY=~/md5-fz2210-"$NAZWA".txt

# Sam odczyt. Bez danych klientów: numery zamówień i paczek, daty, liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
global $wpdb;
printf( "fotozlecenia=%s | ślad nadania dostępu: %s | druk bez wpłaty: %s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', class_exists( 'FotoZlecenia_Wydanie' ) ? 'jest' : 'BRAK', method_exists( 'FotoZlecenia_Galerie_Druk', 'idzie_do_druku' ) ? 'jest' : 'BRAK' );

// Numeracja paczek druku: licznik jest jeden na całą stronę i nigdy się nie cofa — każde „Zbuduj NOWY” bierze następny numer.
printf( "licznik paczek (ostatni wydany numer): %s | numer startowy z ustawień: %s\n", (string) get_option( 'fotozlecenia_print_batch_seq', 'brak' ), (string) get_option( 'fotozlecenia_print_start_number', 'brak (czyli 1)' ) );
$paczki = $wpdb->prefix . 'fotozlecenia_print_batches';
if ( $paczki === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $paczki ) ) ) {
	printf( "zapisanych paczek: %d (od najnowszej, najwyżej 60)\n", (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$paczki}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
	foreach ( (array) $wpdb->get_results( "SELECT number, qnap_path, file_count, created_at FROM {$paczki} ORDER BY id DESC LIMIT 60", ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
		printf( "  %s | %s | plików %d | %s\n", $p['number'], $p['created_at'], (int) $p['file_count'], $p['qnap_path'] );
	}
}
$mapa = array_count_values( array_map( 'strval', (array) get_option( 'fotozlecenia_galerie_wydruki', array() ) ) );
printf( "zamówienia z galerii ze znacznikiem „w paczce”: %s\n", array() === $mapa ? 'brak' : implode( ', ', array_map( static fn ( $n, $ile ) => "{$n}: {$ile}", array_keys( $mapa ), $mapa ) ) );

// Znaczek nadania dostępu przy ostatnich zamówieniach, którym nadawano dostęp przyciskiem 🔓 (sam napis: daty, bez adresów).
if ( function_exists( 'wc_get_orders' ) && defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ) {
	if ( ! class_exists( 'FotoZlecenia_Zamowienie_Reczne_Panel' ) ) {
		require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-fz-zamowienie-reczne-panel.php'; // Poza panelem (WP-CLI) wtyczka tej klasy nie wczytuje.
	}
	$nadane = (array) wc_get_orders( array( 'limit' => 8, 'meta_key' => '_fz_wydanie_w_tle', 'meta_compare' => 'EXISTS', 'status' => array_keys( wc_get_order_statuses() ), 'orderby' => 'ID', 'order' => 'DESC' ) );
	printf( "zamówienia z zapisem nadawania dostępu, ostatnie %d:\n", count( $nadane ) );
	foreach ( $nadane as $o ) {
		$s = method_exists( 'FotoZlecenia_Zamowienie_Reczne_Panel', 'stan_zamowienia' )
			? FotoZlecenia_Zamowienie_Reczne_Panel::stan_zamowienia( $o )
			: FotoZlecenia_Zamowienie_Reczne::stan_wydania( $o->get_meta( '_fz_wydanie_w_tle' ), time() );
		printf( "  #%d: %s\n", $o->get_id(), (string) ( $s['tekst'] ?? 'stan „' . $s['stan'] . '” — bez napisu (wersja sprzed 2.21.0: po przeładowaniu znaczka nie widać)' ) );
	}
}

// Druk bez wpłaty na prawdziwych danych, samym odczytem: bez zatwierdzenia czekające na wpłatę nie idzie do druku,
// po zatwierdzeniu idzie — także przez zapytanie, którego używa budowanie paczki.
if ( method_exists( 'FotoZlecenia_Galerie_Druk', 'do_druku' ) && FotoZlecenia_Galerie::dostepne() ) {
	$czeka = FotoZlecenia_Galerie::zamowienia( array( 'status' => 'pending', 'limit' => 20 ) );
	$czeka = is_wp_error( $czeka ) ? array() : FotoZlecenia_Galerie_Druk::z_odbitkami( $czeka );
	if ( array() === $czeka ) {
		echo "próba druku bez wpłaty: brak zamówień z galerii z odbitkami czekających na wpłatę — nie ma na czym sprawdzić\n";
	} else {
		$id = (int) $czeka[0]['id'];
		printf(
			"próba druku bez wpłaty (%d czekających z odbitkami): bez zatwierdzenia do druku idzie %d (ma być 0), po zatwierdzeniu jednego %d (ma być co najmniej 1) | zapytanie budowania: bez zatwierdzenia %s (ma być puste), z zatwierdzeniem %s (ma być pełne)\n",
			count( $czeka ),
			count( FotoZlecenia_Galerie_Druk::do_druku( $czeka, array() ) ),
			count( FotoZlecenia_Galerie_Druk::do_druku( $czeka, array( $id ) ) ),
			array() === FotoZlecenia_Galerie_Druk::kontekst_dla( array( $id ), array() ) ? 'puste' : 'PEŁNE',
			array() === FotoZlecenia_Galerie_Druk::kontekst_dla( array( $id ), array( $id ) ) ? 'PUSTE' : 'pełne'
		);
	}
}
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2210-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
	rm -f "$FZ" ~/md5-fz2210-*.txt ~/sesje-wdrozenie-fz2210.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2210.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
