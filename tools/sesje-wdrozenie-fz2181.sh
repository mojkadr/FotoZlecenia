#!/bin/bash
# Wdrożenie FotoWyboru 0.2.22 i FotoZleceń 2.18.1 (zwrot części kwoty nie anuluje zamówienia) na sesje.mojkadr.eu
# albo próba na stagingu foto.margol.xce.pl. Bez zmian w bazie. W katalogu domowym muszą leżeć obie paczki.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2181.sh <domena> <etap>
#   kopia    → obie wtyczki do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczek, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2181.txt
#              (porównanie: tools/md5-paczka-serwer.py)
#   stan     → odczyt: wersje, haki zwrotu, kolejka dokumentów i zamówienia anulowane po zwrocie części (sam odczyt)
#   sprzataj → kasuje paczki, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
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
FW=~/fotowybor-0.2.22.zip
FZ=~/fotozlecenia-2.18.1.zip

# Sam odczyt. Zamówienia pokazuje tylko numerami — bez danych klientów.
stan() {
	wp eval-file - <<'PHP'
<?php
global $wpdb;
$fw = get_file_data( WP_PLUGIN_DIR . '/fotowybor/fotowybor.php', array( 'v' => 'Version' ) )['v'];
printf( "fotowybor=%s | fotozlecenia=%s\n", $fw, defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-' );
$ns = 'FotoWybor\\Sprzedaz\\FluentCart\\';
printf( "haki FC: anuluje przy order_refunded=%s | przy order_fully_refunded=%s | zwrot części=%s | FotoZlecenia słuchają zwrotu części=%s\n",
	false === has_action( 'fluent_cart/order_refunded', $ns . 'on_order_cancelled' ) ? 'nie' : 'TAK (błąd)',
	false === has_action( 'fluent_cart/order_fully_refunded', $ns . 'on_order_cancelled' ) ? 'nie' : 'tak',
	false === has_action( 'fluent_cart/order_partially_refunded', $ns . 'on_order_partially_refunded' ) ? 'nie' : 'tak',
	has_action( 'fotowybor_zwrot_czesciowy' ) ? 'tak' : 'nie' );
if ( class_exists( 'FotoZlecenia_Dokumenty_Baza' ) ) {
	$l = FotoZlecenia_Dokumenty_Baza::licznik();
	printf( "kolejka dokumentów: czeka=%d do_poprawy=%d\n", $l['czeka'], $l['blad'] );
}
if ( ! function_exists( 'FotoWybor\\Sprzedaz\\Db\\table' ) || ! class_exists( '\\FluentCart\\App\\Models\\Order' ) ) {
	echo "zamówienia po zwrocie części: brak FotoWyboru albo Fluent Carta\n";
	return;
}
// Skutki błędu do 0.2.21: zamówienie anulowane u nas, a w kasie tylko częściowo zwrócone.
$anulowane = (array) $wpdb->get_results( 'SELECT id, kasa_order_id FROM ' . FotoWybor\Sprzedaz\Db\table( 'sale_orders' ) . " WHERE kasa = 'fc' AND status = 'cancelled'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- stałe.
$fc        = array() === $anulowane ? array() : \FluentCart\App\Models\Order::query()->whereIn( 'id', array_map( 'intval', array_column( $anulowane, 'kasa_order_id' ) ) )->where( 'payment_status', 'partially_refunded' )->pluck( 'id' )->all();
$zle       = array_filter( $anulowane, static fn ( $w ) => in_array( (int) $w['kasa_order_id'], array_map( 'intval', $fc ), true ) );
printf( "zamówienia anulowane po zwrocie części (do przejrzenia): %d%s\n", count( $zle ), array() === $zle ? '' : ' — nasz nr / nr w kasie: ' . implode( ', ', array_map( static fn ( $w ) => $w['id'] . '/' . $w['kasa_order_id'], $zle ) ) );
PHP
}

rozpakuj() {
	[ -f "$1" ] || { echo "brak $1 — nic nie zmieniono"; exit 1; }
	unzip -oq "$1" -d wp-content/plugins || { echo "rozpakowanie $1 nieudane"; exit 1; }
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotowybor-fotozlecenia-przed-fz2181-"$STAMP".tgz -C wp-content/plugins fotowybor fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FW" ] && [ -f "$FZ" ] || { echo "brak paczek w katalogu domowym — nic nie zmieniono"; exit 1; }
	rozpakuj "$FW"
	rozpakuj "$FZ"
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotowybor wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotowybor fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2181.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2181.txt)\n' "$(wc -l < ~/md5-fz2181.txt)"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FW" "$FZ" ~/md5-fz2181.txt ~/sesje-wdrozenie-fz2181.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2181.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
