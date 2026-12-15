#!/bin/bash
# Wdrożenie FotoZleceń 2.21.1 (czytelniejszy pasek „Zaznaczone”: wyróżniony przycisk druku idzie za wyborem folderu)
# na sesje.mojkadr.eu albo próba na stagingu foto.margol.xce.pl.
# Zmienia się tylko kod wtyczki (dochodzi jeden plik): baza bez zmian, żadnej migracji. W katalogu domowym musi leżeć paczka.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2211.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2211-<strona>.txt
#              (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy; porównanie z paczką:
#              tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersja, czy wtyczka wczytuje plik paska i czy kokpit go woła, pasek złożony z prawdziwej
#              listy folderów druku (ile folderów, który przycisk wyróżniony na starcie)
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins i skasować admin/class-fz-pasek-zaznaczonych.php.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.21.1.zip
SUMY=~/md5-fz2211-"$NAZWA".txt

# Sam odczyt. Bez danych klientów: numery paczek, daty, liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
$katalog = defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ? FOTOZLECENIA_PLUGIN_DIR : '';
$pasek   = $katalog . 'admin/class-fz-pasek-zaznaczonych.php';
$jest    = '' !== $katalog && is_readable( $pasek );
$ma      = static fn ( string $rel, string $fraza ): bool => '' !== $katalog && is_readable( $katalog . $rel ) && false !== strpos( (string) file_get_contents( $katalog . $rel ), $fraza );
printf(
	"fotozlecenia=%s | plik paska: %s | wtyczka go wczytuje: %s | kokpit go woła: %s\n",
	defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-',
	$jest ? 'jest' : 'BRAK',
	$ma( 'includes/fotozlecenia-start.php', "'admin/class-fz-pasek-zaznaczonych.php'" ) ? 'tak' : 'NIE',
	$ma( 'admin/class-pjo-orders-dashboard.php', 'FotoZlecenia_Pasek_Zaznaczonych::render(' ) ? 'tak' : 'NIE'
);
if ( ! $jest ) {
	echo "pasek: wersja sprzed 2.21.1 — pasek jest jeszcze w pliku kokpitu, wyróżniony zawsze „Zbuduj NOWY”\n";
	return;
}
if ( ! class_exists( 'FotoZlecenia_Pasek_Zaznaczonych' ) ) {
	require_once $pasek; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
}
// Pasek złożony tak, jak składa go kokpit: z ostatnich folderów druku tej strony.
$paczki = class_exists( 'FotoZlecenia_Print_Batch' ) ? FotoZlecenia_Print_Batch::recent( 25 ) : array();
ob_start();
FotoZlecenia_Pasek_Zaznaczonych::render( $paczki );
$html  = (string) ob_get_clean();
$nowy  = false !== strpos( $html, 'class="button button-primary" id="pjo-pack-build"' );
$dodaj = false !== strpos( $html, 'class="button" id="pjo-pack-append"' );
printf(
	"pasek: %d znaków | folderów na liście: %d (zapisanych paczek, najwyżej 25: %d) | na starcie wyróżniony: %s\n",
	strlen( $html ),
	substr_count( $html, '<option value="' ) - 1,
	count( $paczki ),
	$nowy && $dodaj ? '„Zbuduj NOWY” (dobrze)' : 'ŹLE — sprawdź przyciski'
);
foreach ( array_slice( $paczki, 0, 5 ) as $p ) {
	printf( "  na liście: %s\n", FotoZlecenia_Pasek_Zaznaczonych::opis_paczki( $p ) );
}
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2211-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
	rm -f "$FZ" ~/md5-fz2211-*.txt ~/sesje-wdrozenie-fz2211.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2211.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
