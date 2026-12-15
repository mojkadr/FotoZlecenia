#!/bin/bash
# Wdrożenie FotoZleceń 2.22.0 (okno wiadomości po prawej stronie rozwiniętego wiersza, szablony wiadomości do klienta)
# na sesje.mojkadr.eu albo próba na stagingu foto.margol.xce.pl. Paczka zawiera też 2.21.1 (pasek „Zaznaczone”),
# więc 2.21.1 nie trzeba wdrażać osobno.
# Zmienia się tylko kod wtyczki (dochodzą dwa pliki): baza bez migracji; szablony zapisuje dopiero fotograf w ustawieniach
# (opcja fotozlecenia_szablony_wiadomosci). W katalogu domowym musi leżeć paczka.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2220.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2220-<strona>.txt
#              (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy; porównanie z paczką:
#              tools/md5-paczka-serwer.py)
#   proba    → TYLKO staging: zapis dwóch próbnych szablonów drogą formularza ustawień, odczyt z bazy, lista wyboru,
#              formularz zakładki — i powrót do stanu sprzed próby. Na produkcji odmawia.
#   stan     → sam odczyt: wersja, pliki szablonów, zakładka i jej zapis, dwie części rozwiniętego wiersza,
#              ile szablonów zapisano (bez treści)
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego, także pozostałości
#              niedokończonego wdrożenia 2.21.1 (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins i skasować includes/class-fz-szablony.php oraz
# admin/class-fz-szablony-panel.php (przy kopii sprzed 2.21.1 także admin/class-fz-pasek-zaznaczonych.php).
# Zapisane szablony zostają w bazie — starsza wersja ich nie czyta.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.22.0.zip
SUMY=~/md5-fz2220-"$NAZWA".txt

# Sam odczyt. Bez danych klientów i bez treści szablonów: wersja, pliki, liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
$katalog = defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ? FOTOZLECENIA_PLUGIN_DIR : '';
$jest    = static fn ( string $rel ): bool => '' !== $katalog && is_readable( $katalog . $rel );
$ma      = static fn ( string $rel, string $fraza ): bool => $jest( $rel ) && false !== strpos( (string) file_get_contents( $katalog . $rel ), $fraza );
$tn      = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
$pliki   = $jest( 'includes/class-fz-szablony.php' ) && $jest( 'admin/class-fz-szablony-panel.php' );
printf(
	"fotozlecenia=%s | pliki szablonów: %s | wtyczka je wczytuje: %s | zakładka w ustawieniach: %s, jej zapis: %s\n",
	defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-',
	$pliki ? 'są' : 'BRAK',
	$tn( $ma( 'includes/fotozlecenia-start.php', "'includes/class-fz-szablony.php'" ) && $ma( 'includes/fotozlecenia-start.php', "'admin/class-fz-szablony-panel.php'" ) ),
	$tn( $ma( 'admin/class-pjo-settings.php', "'szablony' => " ) ),
	$tn( $ma( 'admin/class-pjo-settings.php', "case 'szablony':" ) )
);
printf(
	"rozwinięty wiersz z dwóch części: zamówienia sklepu %s, zamówienia z galerii %s | pasek „Zaznaczone” z 2.21.1: %s\n",
	$tn( $ma( 'admin/class-pjo-orders-dashboard.php', 'FotoZlecenia_Wiadomosci_Panel::obok(' ) ),
	$tn( $ma( 'admin/class-fz-lista-galerie.php', 'FotoZlecenia_Wiadomosci_Panel::obok(' ) ),
	$jest( 'admin/class-fz-pasek-zaznaczonych.php' ) && $ma( 'admin/class-pjo-orders-dashboard.php', 'FotoZlecenia_Pasek_Zaznaczonych::render(' ) ? 'jest' : 'BRAK'
);
if ( ! $pliki || ! class_exists( 'FotoZlecenia_Szablony' ) ) {
	echo "szablony: wersja sprzed 2.22.0 — okno wiadomości pod pozycjami, bez listy szablonów\n";
	return;
}
foreach ( array( 'FotoZlecenia_Wiadomosci_Panel' => 'admin/class-fz-wiadomosci-panel.php', 'FotoZlecenia_Szablony_Panel' => 'admin/class-fz-szablony-panel.php' ) as $klasa => $rel ) {
	if ( ! class_exists( $klasa, false ) ) {
		require_once $katalog . $rel; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
	}
}
$szablony = FotoZlecenia_Szablony::lista();
$wybor    = FotoZlecenia_Wiadomosci_Panel::wybor_szablonu( $szablony );
ob_start();
FotoZlecenia_Wiadomosci_Panel::skrypt();
$js = (string) ob_get_clean();
ob_start();
FotoZlecenia_Szablony_Panel::pola( $szablony );
$formularz = (string) ob_get_clean();
printf(
	"szablonów zapisanych: %d | lista wyboru w oknie wiadomości: %s | formularz zakładki: %d pól treści (zapisane + pusty na nowy)\n",
	count( $szablony ),
	'' === $wybor ? 'brak (pojawi się po zapisaniu pierwszego szablonu)' : ( substr_count( $wybor, '<option value="' ) - 1 ) . ' szablonów',
	substr_count( $formularz, '<textarea' )
);
printf(
	"okno wiadomości: dwie części wiersza: %s | dwie kolumny od 1101 px: %s | wybór szablonu w skrypcie: %s | skrypt cały: %s\n",
	$tn( false !== strpos( FotoZlecenia_Wiadomosci_Panel::obok( 'L', 'P' ), 'fz-rozwin-prawa' ) ),
	$tn( false !== strpos( $js, '@media (min-width:1101px)' ) && false !== strpos( $js, 'grid-template-columns' ) ),
	$tn( false !== strpos( $js, 'data-fz-wiad-szablon' ) && false !== strpos( $js, 'var szablony = ' ) ),
	$tn( 1 === substr_count( $js, '</script>' ) )
);
PHP
}

# Zapis na stagingu drogą formularza ustawień (bez przeglądarki) i powrót do stanu sprzed próby. Treści zmyślone.
proba() {
	wp eval-file - <<'PHP'
<?php
$katalog = FOTOZLECENIA_PLUGIN_DIR;
foreach ( array( 'FotoZlecenia_Wiadomosci_Panel' => 'admin/class-fz-wiadomosci-panel.php', 'FotoZlecenia_Szablony_Panel' => 'admin/class-fz-szablony-panel.php' ) as $klasa => $rel ) {
	if ( ! class_exists( $klasa, false ) ) {
		require_once $katalog . $rel; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
	}
}
$tn     = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
$opcja  = FotoZlecenia_Szablony::OPCJA;
$brak   = '__fz_brak_zapisu__';
$przed  = get_option( $opcja, $brak );
// Cudzysłów, apostrof, ukośnik wsteczny, znacznik i zamknięcie skryptu — wszystko, co po drodze lubi się zepsuć.
$trudna = 'Cena "za komplet" to 50 zł, rodzeństwo ' . chr( 39 ) . 'razem' . chr( 39 ) . ', folder C:' . chr( 92 ) . 'zdjęcia, <b>znacznik</b> i </script>' . "\n" . 'Druga linia — ąęśćżź';
$dane   = array(
	array( 'nazwa' => 'Próba: odbiór', 'tresc' => "Dzień dobry,\r\nzdjęcia są do odbioru." ),
	array( 'nazwa' => '', 'tresc' => $trudna ),
	array( 'nazwa' => 'Próba: do usunięcia', 'tresc' => 'x', 'usun' => '1' ),
	array( 'nazwa' => 'Próba: bez treści', 'tresc' => '  ' ),
);
$_POST['fz_szablony'] = wp_slash( $dane ); // WordPress podaje pola formularza z ukośnikami — zapis musi je zdjąć.
$wynik = FotoZlecenia_Szablony_Panel::zapisz();
unset( $_POST['fz_szablony'] );
wp_cache_delete( $opcja, 'options' ); // Odczyt ma iść z bazy, nie z pamięci tego przebiegu.
$po    = FotoZlecenia_Szablony::lista();
printf(
	"zapis: %s | po odczycie z bazy szablonów: %d (ma być 2) | zgodne z wysłanymi: %s | treść ze znakami specjalnymi dosłownie: %s\n",
	$wynik ? 'przyjęty' : 'ODRZUCONY',
	count( $po ),
	$tn( $po === FotoZlecenia_Szablony::oczysc( $dane ) ),
	$tn( ( $po[1]['tresc'] ?? '' ) === $trudna )
);
$wybor = FotoZlecenia_Wiadomosci_Panel::wybor_szablonu( $po );
ob_start();
FotoZlecenia_Wiadomosci_Panel::skrypt();
$js = (string) ob_get_clean();
ob_start();
FotoZlecenia_Szablony_Panel::pola( $po );
$formularz = (string) ob_get_clean();
printf(
	"lista wyboru: %d szablonów (ma być 2) | skrypt cały mimo zamknięcia skryptu w treści: %s | formularz: %d pól treści (ma być 3), znacznik z treści jako tekst: %s\n",
	substr_count( $wybor, '<option value="' ) - 1,
	$tn( 1 === substr_count( $js, '</script>' ) ),
	substr_count( $formularz, '<textarea' ),
	$tn( false === strpos( $formularz, '<b>znacznik</b>' ) )
);
// Powrót do stanu sprzed próby.
if ( $brak === $przed ) {
	delete_option( $opcja );
} else {
	update_option( $opcja, $przed, false );
}
wp_cache_delete( $opcja, 'options' );
printf(
	"powrót do stanu sprzed próby (%s): %s\n",
	$brak === $przed ? 'bez zapisanych szablonów' : count( (array) $przed ) . ' szablonów',
	$tn( get_option( $opcja, $brak ) === $przed )
);
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2220-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
proba)
	[ "$DOMENA" = "foto.margol.xce.pl" ] || { echo "próba zapisu tylko na stagingu (foto.margol.xce.pl) — na produkcji nic nie zapisuję"; exit 1; }
	proba
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FZ" ~/md5-fz2220-*.txt ~/sesje-wdrozenie-fz2220.sh ~/fotozlecenia-2.21.1.zip ~/md5-fz2211-*.txt ~/sesje-wdrozenie-fz2211.sh
	echo "posprzątane (także pozostałości 2.21.1); kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2220.sh <domena> <kopia|wgraj|proba|stan|sprzataj>"; exit 1 ;;
esac
