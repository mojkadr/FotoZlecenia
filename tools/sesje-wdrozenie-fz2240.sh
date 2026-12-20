#!/bin/bash
# Wdrożenie FotoZleceń 2.24.0 (raport miesięczny według daty wpłaty z wyciągu MT940 — karta na ekranie Kwitek →
# „Raport księgowy”; zamówienia z galerii czekające na wpłatę, choć klient zapłacił już za nowe — znaczek na liście
# i komunikat nad nią) na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl.
# Zmienia się tylko kod wtyczki (8 nowych plików w includes/ i admin/), baza bez migracji — jedna nowa opcja
# (`fotozlecenia_raport_zwroty`) powstaje przy pierwszym raporcie. W katalogu domowym musi leżeć paczka.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2240.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2240-<strona>.txt
#              (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy; porównanie z paczką:
#              tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersja, karta raportu, tryb zwrotów, numery zamówień z galerii oznaczonych jako zastąpione
#              (same numery — bez e-maili, nazwisk i kwot)
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins (nowe pliki zostaną, nieużywane).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.24.0.zip
SUMY=~/md5-fz2240-"$NAZWA".txt

# Sam odczyt. Bez e-maili, nazwisk i kwot: wersja, obecność klas, tak/nie, numery zamówień.
stan() {
	wp eval-file - <<'PHP'
<?php
$katalog = defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ? FOTOZLECENIA_PLUGIN_DIR : '';
$tn      = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
printf( "fotozlecenia=%s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-' );
$karta = $katalog . 'admin/class-fz-raport-miesieczny-strona.php';
if ( '' === $katalog || ! is_file( $karta ) ) {
	echo "raport miesięczny: brak (wersja sprzed 2.24.0)\n";
	return;
}
require_once $karta; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
printf(
	"raport miesięczny: karta %s | czytnik MT940 %s | zwroty: %s\n",
	$tn( class_exists( 'FotoZlecenia_Raport_Miesieczny_Strona', false ) ),
	$tn( class_exists( 'FotoZlecenia_Wyciag_Mt940' ) && class_exists( 'FotoZlecenia_Raport_Miesieczny_Eksport' ) ),
	FotoZlecenia_Raport_Miesieczny_Strona::tryb_zwrotow( (string) get_option( FotoZlecenia_Raport_Miesieczny_Strona::OPCJA, 'osobno' ) )
);
$lista = class_exists( 'FotoZlecenia_Galerie' ) ? FotoZlecenia_Galerie::zamowienia( array( 'limit' => 500 ) ) : new WP_Error( 'brak', 'brak FotoZlecenia_Galerie' );
if ( is_wp_error( $lista ) ) {
	echo 'zamówienia z galerii: ' . $lista->get_error_message() . "\n";
	return;
}
$zastapione = FotoZlecenia_Zastapione::do_komunikatu( $lista, FotoZlecenia_Zastapione::wykryj( $lista ) );
printf( "zamówienia z galerii: %d | czeka na wpłatę: %d | zastąpione nowym: %d\n", count( $lista ), count( array_filter( $lista, static fn ( $z ) => 'pending' === $z['status'] ) ), count( $zastapione ) );
foreach ( $zastapione as $numer => $info ) {
	printf( "  #%s → #%s (%s)\n", $numer, implode( ', #', $info['numery'] ), $info['ta_sama_sesja'] ? 'ta sama sesja' : 'inna sesja' );
}
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2240-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
	rm -f "$FZ" ~/md5-fz2240-*.txt ~/sesje-wdrozenie-fz2240.sh ~/fotozlecenia-2.23.1.zip ~/md5-fz2231-*.txt ~/sesje-wdrozenie-fz2231.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2240.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
