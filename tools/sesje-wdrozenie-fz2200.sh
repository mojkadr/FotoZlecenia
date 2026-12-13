#!/bin/bash
# Wdrożenie rdzenia FotoPanel 0.2.12 (przełącznik „Aktywne / Zakończone” nad listą galerii), FotoWyboru 0.3.0 (jeden
# adres rodzica na kilka folderów i sesji, wspólna kasa; schemat sprzedaży 15, kontrakt zleceń 10) i FotoZleceń 2.20.0
# (zamówienie z kilku sesji: części, jeden dokument na wpłatę) na sesje.mojkadr.eu albo próba na stagingu
# foto.margol.xce.pl. Trzy paczki idą RAZEM: starsze FotoZlecenia przy zamówieniu z dwóch sesji mogłyby nadpisać w druku
# pliki o tej samej nazwie. Schemat FotoWyboru dokłada tabelę rodziców i jedną kolumnę przy pierwszym wczytaniu wtyczki
# (dbDelta, bez zmiany istniejących danych). W katalogu domowym muszą leżeć wszystkie trzy paczki. Każdy etap to osobne
# wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2200.sh <domena> <etap>
#   kopia    → trzy wtyczki do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczek, składnia PHP, stan PO (wczytanie wtyczki robi schemat 15), czyszczenie cache,
#              sumy plików do ~/md5-fz2200.txt (porównanie z repo: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersje, schemat, tabela rodziców, linki z rodzicem, zamówienia z kilku sesji
#   sprzataj → kasuje paczki, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins. Tabela rodziców i kolumna rodzic_id mogą zostać — starsza
# wersja ich nie czyta. UWAGA: zamówienia złożone już z kilku sesji starsze FotoZlecenia pokażą jako osobne wiersze
# z tym samym numerem, bez znacznika części.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FP=~/fotopanel-0.2.12.zip
FW=~/fotowybor-0.3.0.zip
FZ=~/fotozlecenia-2.20.0.zip

# Sam odczyt. Bez danych klientów: same liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
global $wpdb;
$wersja = static fn ( string $plik ): string => is_file( WP_PLUGIN_DIR . $plik ) ? (string) get_file_data( WP_PLUGIN_DIR . $plik, array( 'v' => 'Version' ) )['v'] : '-';
printf( "fotopanel=%s | fotowybor=%s | fotozlecenia=%s | schemat sprzedaży=%s\n", $wersja( '/fotopanel/fotopanel.php' ), $wersja( '/fotowybor/fotowybor.php' ), defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', (string) get_option( 'fotowybor_sprzedaz_db_version' ) );
printf( "kontrakt zleceń FotoWyboru: %s (2.20.0 pokazuje części od 10)\n", defined( 'FotoWybor\\Sprzedaz\\Api\\API_ZLECENIA' ) ? (string) constant( 'FotoWybor\\Sprzedaz\\Api\\API_ZLECENIA' ) : '-' );
printf( "przełącznik „Aktywne / Zakończone” w rdzeniu: %s | części w FotoZleceniach: %s\n", function_exists( 'FotoPanel\\Wizard\\view_switch' ) ? 'jest' : 'BRAK', class_exists( 'FotoZlecenia_Czesci' ) ? 'są' : 'BRAK' );
if ( function_exists( 'FotoWybor\\Sprzedaz\\Db\\table' ) ) {
	$kody    = FotoWybor\Sprzedaz\Db\table( 'codes' );
	$rodzice = FotoWybor\Sprzedaz\Db\table( 'rodzice' );
	$zam     = FotoWybor\Sprzedaz\Db\table( 'sale_orders' );
	$kol     = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$kody}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
	$jest    = $rodzice === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rodzice ) );
	printf( "tabela rodziców: %s | kolumna rodzic_id przy linkach: %s\n", $jest ? 'jest' : 'BRAK', in_array( 'rodzic_id', $kol, true ) ? 'jest' : 'BRAK' );
	if ( $jest && in_array( 'rodzic_id', $kol, true ) ) {
		printf( "rodziców: %d | działających linków z rodzicem: %d | bez rodzica: %d\n", (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rodzice}" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$kody} WHERE zakres <> '' AND rodzic_id > 0 AND status = 'active' AND expires_at > UTC_TIMESTAMP()" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$kody} WHERE zakres <> '' AND rodzic_id = 0 AND status = 'active' AND expires_at > UTC_TIMESTAMP()" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwy tabel z kodu.
	}
	$wiele = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( SELECT 1 FROM {$zam} WHERE kasa <> 'pak' GROUP BY kasa, kasa_order_id HAVING COUNT(*) > 1 ) t" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
	printf( "zamówień w kasie złożonych z kilku sesji: %d\n", $wiele );
}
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
	tar -czf ~/foto-kopie/"$NAZWA"-fotopanel-fotowybor-fotozlecenia-przed-fz2200-"$STAMP".tgz -C wp-content/plugins fotopanel fotowybor fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FP" ] && [ -f "$FW" ] && [ -f "$FZ" ] || { echo "brak paczek w katalogu domowym — nic nie zmieniono"; exit 1; }
	rozpakuj "$FP"
	rozpakuj "$FW"
	rozpakuj "$FZ"
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotopanel wp-content/plugins/fotowybor wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotopanel fotowybor fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2200.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2200.txt)\n' "$(wc -l < ~/md5-fz2200.txt)"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FP" "$FW" "$FZ" ~/md5-fz2200.txt ~/sesje-wdrozenie-fz2200.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2200.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
