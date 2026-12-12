#!/bin/bash
# Wdrożenie FotoWyboru 0.2.21 (imię i nazwisko w kasie) i FotoZleceń 2.18.0 (dokumenty z Kwitka) na sesje.mojkadr.eu
# albo próba na stagingu foto.margol.xce.pl. Kolejność ma znaczenie: FotoZlecenia 2.18.0 czytają API zleceń 9.
# W katalogu domowym muszą leżeć obie paczki. Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2180.sh <domena> <etap>
#   kopia    → obie wtyczki i ustawienie pól kasy do ~/foto-kopie/ (poza webrootem), stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczek, składnia PHP, aktualizacja bazy (jedna nowa tabela), pola imienia i nazwiska w kasie,
#              stan PO, czyszczenie cache, sumy plików do ~/md5-fz2180.txt (porównanie: tools/md5-paczka-serwer.py)
#   stan     → odczyt: wersje, pola kasy, tabela dokumentów, Kwitek (nazwa firmy, nigdy klucz), kolejka, cron
#   sprzataj → kasuje paczki, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
# Dokumenty ruszają dopiero po wklejeniu klucza w FotoZlecenia → Ustawienia → Kwitek (dokumenty).
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins; pola kasy — poprzednie ustawienie jest w pliku .json obok
# (opcja FC `_fc_checkout_fields`). Nowa tabela może zostać, starsza wersja jej nie czyta.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FW=~/fotowybor-0.2.21.zip
FZ=~/fotozlecenia-2.18.0.zip

# Sam odczyt.
stan() {
	wp eval-file - <<'PHP'
<?php
global $wpdb;
$api = defined( 'FotoWybor\Sprzedaz\Api\API_ZLECENIA' ) ? constant( 'FotoWybor\Sprzedaz\Api\API_ZLECENIA' ) : '-';
$fw  = get_file_data( WP_PLUGIN_DIR . '/fotowybor/fotowybor.php', array( 'v' => 'Version' ) )['v'];
printf( "fotowybor=%s (API zleceń %s) | fotozlecenia=%s | baza FotoZleceń=%s\n", $fw, $api, defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', get_option( 'fotozlecenia_db_version', '-' ) );
$pola = (array) ( ( (array) fluent_cart_get_option( '_fc_checkout_fields', array() ) )['basic_info'] ?? array() );
$pole = static function ( $n ) use ( $pola ) {
	$p = (array) ( $pola[ $n ] ?? array() );
	return 'yes' === ( $p['enabled'] ?? '' ) ? ( 'yes' === ( $p['required'] ?? '' ) ? 'wymagane' : 'nieobowiązkowe' ) : 'nie ma';
};
printf( "pola kasy: imię=%s | nazwisko=%s | jedno pole „Imię i nazwisko”=%s\n", $pole( 'first_name' ), $pole( 'last_name' ), array() === $pola ? 'domyślne FC' : $pole( 'full_name' ) );
$tabela = $wpdb->prefix . 'fotozlecenia_dokumenty';
$jest   = $tabela === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabela ) );
printf( "tabela dokumentów: %s\n", $jest ? 'jest' : 'nie ma' );
if ( $jest && class_exists( 'FotoZlecenia_Kwitek' ) ) {
	$u = FotoZlecenia_Kwitek::ustawienia();
	printf( "Kwitek: %s | firma: %s | dokumenty od (GMT): %s | faktura w kasie: %s\n", FotoZlecenia_Kwitek::wlaczone() ? 'klucz zapisany' : 'niepodłączony', '' === $u['firma'] ? '-' : $u['firma'], '' === $u['od'] ? '-' : $u['od'], FotoZlecenia_Kwitek::faktura_w_kasie() ? 'tak' : 'nie' );
	$l = FotoZlecenia_Dokumenty_Baza::licznik();
	printf( "kolejka: czeka=%d do_poprawy=%d\n", $l['czeka'], $l['blad'] );
}
printf( "WP-Cron przy wejściach na stronę: %s\n", defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'wyłączony — musi go uruchamiać cron serwera' : 'włączony' );
$zalegle = 0;
foreach ( (array) _get_cron_array() as $kiedy => $haki ) {
	$zalegle += (int) $kiedy < time() - 1800 ? count( (array) $haki ) : 0;
}
printf( "zadania crona spóźnione o ponad pół godziny: %d%s\n", $zalegle, $zalegle > 0 ? ' — UWAGA: cron nie chodzi, dokumenty by się nie wystawiały' : '' );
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
	tar -czf ~/foto-kopie/"$NAZWA"-fotowybor-fotozlecenia-przed-fz2180-"$STAMP".tgz -C wp-content/plugins fotowybor fotozlecenia || exit 1
	wp eval 'echo wp_json_encode( fluent_cart_get_option( "_fc_checkout_fields", array() ) );' > ~/foto-kopie/"$NAZWA"-pola-kasy-przed-fz2180-"$STAMP".json || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FW" ] && [ -f "$FZ" ] || { echo "brak paczek w katalogu domowym — nic nie zmieniono"; exit 1; }
	rozpakuj "$FW"
	rozpakuj "$FZ"
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotowybor wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	# Wtyczka sama włącza te pola przy pierwszym wejściu do kasy; tu od razu, żeby „stan” pokazał efekt.
	wp eval '$s = (array) \FluentCart\App\Services\Renderer\CheckoutFieldsSchema::getFieldsSettings(); fluent_cart_update_option( "_fc_checkout_fields", \FotoWybor\Sprzedaz\FluentCart\pola_z_imieniem( $s ) );'
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotowybor fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2180.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2180.txt)\n' "$(wc -l < ~/md5-fz2180.txt)"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FW" "$FZ" ~/md5-fz2180.txt ~/sesje-wdrozenie-fz2180.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2180.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
