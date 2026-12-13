#!/bin/bash
# Wdrożenie FotoWyboru 0.2.25 („Wyślij ponownie…” z adresem ostatniej wysyłki, schemat 14) i FotoZleceń 2.19.1
# (zamówienie z numerem wydruku innej paczki nie wchodzi drugi raz) na sesje.mojkadr.eu albo próba na stagingu
# foto.margol.xce.pl. Schemat FotoWyboru dokłada jedną kolumnę przy pierwszym wczytaniu wtyczki (dbDelta, bez zmiany
# istniejących danych). W katalogu domowym muszą leżeć obie paczki. Każdy etap to osobne wywołanie — następny po wyniku
# poprzedniego.
#   bash ~/sesje-wdrozenie-fz2191.sh <domena> <etap>
#   kopia    → obie wtyczki do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczek, składnia PHP, stan PO (wczytanie wtyczki robi schemat 14), czyszczenie cache,
#              sumy plików do ~/md5-fz2191.txt (porównanie: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersje, schemat, linki dla rodziców, zamówienia z numerem wydruku (pomijane przy „Zbuduj NOWY”)
#   sprzataj → kasuje paczki, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins (kolumna schematu 14 może zostać — stara wersja jej nie czyta).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FW=~/fotowybor-0.2.25.zip
FZ=~/fotozlecenia-2.19.1.zip

# Sam odczyt. Bez danych klientów: same liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
global $wpdb;
$fw = get_file_data( WP_PLUGIN_DIR . '/fotowybor/fotowybor.php', array( 'v' => 'Version' ) )['v'];
printf( "fotowybor=%s | fotozlecenia=%s | schemat sprzedaży=%s\n", $fw, defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', (string) get_option( 'fotowybor_sprzedaz_db_version' ) );
if ( function_exists( 'FotoWybor\\Sprzedaz\\Db\\table' ) ) {
	$t   = FotoWybor\Sprzedaz\Db\table( 'codes' );
	$kol = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
	printf( "kolumna sent_to (adres ostatniej wysyłki): %s\n", in_array( 'sent_to', $kol, true ) ? 'jest' : 'BRAK' );
	if ( in_array( 'code_enc', $kol, true ) ) {
		$w = $wpdb->get_row( "SELECT SUM(code_enc <> '') AS do_wyslania, SUM(code_enc = '') AS sprzed, SUM(sent_at IS NOT NULL) AS wyslane FROM {$t} WHERE zakres <> '' AND status = 'active' AND expires_at > UTC_TIMESTAMP()", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
		printf( "działające linki dla rodziców: do wysłania=%d | sprzed 0.2.24 (wydać nowe, żeby wysłać)=%d | wysłane=%d\n", (int) $w['do_wyslania'], (int) $w['sprzed'], (int) $w['wyslane'] );
	}
}
$sklep   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}fotozlecenia_order_meta WHERE print_batch <> ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
$galeria = class_exists( 'FotoZlecenia_Galerie_Druk' ) ? count( FotoZlecenia_Galerie_Druk::zbudowane() ) : 0;
$pomija  = class_exists( 'FotoZlecenia_Druk_Sprawdzenie' ) && method_exists( 'FotoZlecenia_Druk_Sprawdzenie', 'w_innej_paczce' );
printf( "zamówienia z numerem wydruku: sklep i spoza sklepu=%d | z galerii=%d — %s\n", $sklep, $galeria, $pomija ? '„Zbuduj NOWY” je pomija (2.19.1)' : 'przed 2.19.1: „Zbuduj NOWY” bierze je drugi raz' );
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
	tar -czf ~/foto-kopie/"$NAZWA"-fotowybor-fotozlecenia-przed-fz2191-"$STAMP".tgz -C wp-content/plugins fotowybor fotozlecenia || exit 1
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
	( cd wp-content/plugins && find fotowybor fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2191.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2191.txt)\n' "$(wc -l < ~/md5-fz2191.txt)"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FW" "$FZ" ~/md5-fz2191.txt ~/sesje-wdrozenie-fz2191.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2191.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
