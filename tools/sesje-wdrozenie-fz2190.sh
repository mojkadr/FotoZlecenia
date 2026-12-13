#!/bin/bash
# Wdrożenie FotoWyboru 0.2.24 (wiadomość z linkiem dla rodzica, „Szablony wiadomości”, schemat 13) i FotoZleceń 2.19.0
# (do druku tylko zamówienia z odbitkami) na sesje.mojkadr.eu albo próba na stagingu foto.margol.xce.pl. Schemat
# FotoWyboru dokłada dwie kolumny przy pierwszym wczytaniu wtyczki (dbDelta, bez zmiany istniejących danych).
# W katalogu domowym muszą leżeć obie paczki. Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2190.sh <domena> <etap>
#   kopia    → obie wtyczki do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczek, składnia PHP, stan PO (wczytanie wtyczki robi schemat 13), czyszczenie cache,
#              sumy plików do ~/md5-fz2190.txt (porównanie: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersje, schemat, linki dla rodziców (ile da się wysłać), znaczniki „w paczce” bez odbitek
#   sprzataj → kasuje paczki, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins (kolumny schematu 13 mogą zostać — stara wersja ich nie czyta).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FW=~/fotowybor-0.2.24.zip
FZ=~/fotozlecenia-2.19.0.zip

# Sam odczyt. Bez danych klientów: liczby i numery zamówień.
stan() {
	wp eval-file - <<'PHP'
<?php
global $wpdb;
$fw = get_file_data( WP_PLUGIN_DIR . '/fotowybor/fotowybor.php', array( 'v' => 'Version' ) )['v'];
printf( "fotowybor=%s | fotozlecenia=%s | schemat sprzedaży=%s\n", $fw, defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', (string) get_option( 'fotowybor_sprzedaz_db_version' ) );
if ( function_exists( 'FotoWybor\\Sprzedaz\\Db\\table' ) ) {
	$t    = FotoWybor\Sprzedaz\Db\table( 'codes' );
	$kol  = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
	$nowe = in_array( 'code_enc', $kol, true ) && in_array( 'sent_at', $kol, true );
	printf( "kolumny code_enc i sent_at: %s\n", $nowe ? 'są' : 'BRAK' );
	if ( $nowe ) {
		$w = $wpdb->get_row( "SELECT SUM(code_enc <> '') AS do_wyslania, SUM(code_enc = '') AS sprzed, SUM(sent_at IS NOT NULL) AS wyslane FROM {$t} WHERE zakres <> '' AND status = 'active' AND expires_at > UTC_TIMESTAMP()", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nazwa tabeli z kodu.
		printf( "działające linki dla rodziców: do wysłania=%d | sprzed 0.2.24 (wydać nowe, żeby wysłać)=%d | wysłane=%d\n", (int) $w['do_wyslania'], (int) $w['sprzed'], (int) $w['wyslane'] );
	}
}
printf( "szablon wiadomości: %s\n", false === get_option( 'fotowybor_szablony_wiadomosci' ) ? 'domyślny' : 'zapisany' );
if ( class_exists( 'FotoZlecenia_Galerie_Druk' ) && method_exists( 'FotoZlecenia_Galerie_Druk', 'z_odbitkami' ) ) {
	$mapa = FotoZlecenia_Galerie_Druk::zbudowane();
	$ids  = array_slice( array_keys( $mapa ), -500 ); // Kontrakt oddaje najwyżej 500 zamówień na wywołanie — najnowsze.
	$zam  = array() === $ids ? array() : FotoZlecenia_Galerie::zamowienia( array( 'ids' => $ids, 'status' => 'all', 'limit' => count( $ids ) ) );
	$zam  = is_wp_error( $zam ) ? array() : $zam;
	$z    = array_column( FotoZlecenia_Galerie_Druk::z_odbitkami( $zam ), 'numer' );
	$bez  = array_diff( array_column( $zam, 'numer' ), $z );
	printf( "zamówienia z galerii ze znacznikiem „w paczce”: %d (sprawdzone %d), w tym bez odbitek (oznaczone przed 2.19.0): %d%s\n", count( $mapa ), count( $zam ), count( $bez ), array() === $bez ? '' : ' — nr ' . implode( ', ', $bez ) );
} else {
	echo "FotoZlecenia bez filtra odbitek (przed 2.19.0)\n";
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
	tar -czf ~/foto-kopie/"$NAZWA"-fotowybor-fotozlecenia-przed-fz2190-"$STAMP".tgz -C wp-content/plugins fotowybor fotozlecenia || exit 1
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
	( cd wp-content/plugins && find fotowybor fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2190.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2190.txt)\n' "$(wc -l < ~/md5-fz2190.txt)"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FW" "$FZ" ~/md5-fz2190.txt ~/sesje-wdrozenie-fz2190.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2190.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
