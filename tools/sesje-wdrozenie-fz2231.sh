#!/bin/bash
# Wdrożenie FotoZleceń 2.23.1 („Kwitek” jako osobna pozycja w menu FotoPanelu, nad FotoDostępem: zakładki „Ustawienia”
# i „Raport księgowy”; z FotoZleceń znikają raport i zakładka Ustawienia → „Kwitek (dokumenty)”)
# na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl. Zastępuje niewdrożone na produkcję 2.23.0 (na stagingu stało
# 2.23.0 z „Kwitkiem” na końcu menu) — `sprzataj` kasuje też pliki wdrożenia 2.23.0.
# Zmienia się tylko kod wtyczki (jeden nowy plik: admin/class-fz-kwitek-strona.php), baza bez migracji — ustawienia
# Kwitka i kolejka dokumentów zostają w tych samych opcjach. W katalogu domowym musi leżeć paczka.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2231.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2231-<strona>.txt
#              (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy; porównanie z paczką:
#              tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersja, zakładki Kwitka i FotoZleceń, czy Kwitek podłączony, ile dokumentów czeka
#              (bez klucza, bez nazwy firmy, bez danych klientów)
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins (plik class-fz-kwitek-strona.php zostanie, nieużywany).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.23.1.zip
SUMY=~/md5-fz2231-"$NAZWA".txt

# Sam odczyt. Bez klucza, nazwy firmy i danych klientów: wersja, obecność ekranów, tak/nie, liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
$katalog = defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ? FOTOZLECENIA_PLUGIN_DIR : '';
$tn      = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
printf( "fotozlecenia=%s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-' );
if ( '' === $katalog || ! class_exists( 'FotoZlecenia_Kwitek' ) ) {
	echo "Kwitek: wersja sprzed 2.18.0 — tego skryptu nie używać\n";
	return;
}
$strona = $katalog . 'admin/class-fz-kwitek-strona.php';
if ( is_file( $strona ) && ! class_exists( 'FotoZlecenia_Kwitek_Strona', false ) ) {
	require_once $strona; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
}
$ustawienia = (string) file_get_contents( $katalog . 'admin/class-pjo-settings.php' );
if ( class_exists( 'FotoZlecenia_Kwitek_Strona', false ) ) {
	printf(
		"pozycja „Kwitek”: zakładki %s | w zakładkach FotoZleceń raport: %s | w Ustawieniach FotoZleceń zakładka Kwitka: %s\n",
		implode( ', ', FotoZlecenia_Kwitek_Strona::ZAKLADKI ),
		$tn( in_array( 'Raport księgowy', FotoZlecenia_FotoPanel::ZAKLADKI, true ) ),
		$tn( false !== strpos( $ustawienia, "'kwitek'" ) )
	);
} else {
	echo "pozycja „Kwitek”: brak (wersja sprzed 2.23.1)\n";
}
$licznik = class_exists( 'FotoZlecenia_Dokumenty_Baza' ) ? FotoZlecenia_Dokumenty_Baza::licznik() : array( 'czeka' => -1, 'blad' => -1 );
printf(
	"Kwitek podłączony: %s | faktura w kasie: %s | dokumenty w kolejce: %d, do poprawy: %d\n",
	$tn( FotoZlecenia_Kwitek::wlaczone() ),
	$tn( ! empty( FotoZlecenia_Kwitek::ustawienia()['faktura_w_kasie'] ) ),
	(int) $licznik['czeka'],
	(int) $licznik['blad']
);
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2231-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
	rm -f "$FZ" ~/md5-fz2231-*.txt ~/sesje-wdrozenie-fz2231.sh ~/fotozlecenia-2.23.0.zip ~/md5-fz2230-*.txt ~/sesje-wdrozenie-fz2230.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2231.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
