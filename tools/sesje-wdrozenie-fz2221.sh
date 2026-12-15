#!/bin/bash
# Wdrożenie FotoZleceń 2.22.1 (rozwinięty wiersz trzyma się widocznej części listy — otwarcie okna wiadomości nie
# przesuwa widoku; lista „Szablon:” w linii adresu, bez szablonów odnośnik do ustawień; przycisk „+ Dodaj kolejny szablon”)
# na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl.
# Zmienia się tylko kod wtyczki, nowych plików nie ma, baza bez migracji. W katalogu domowym musi leżeć paczka.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2221.sh <domena> <etap>
#   kopia    → wtyczka fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie paczki, składnia PHP, stan PO, czyszczenie cache, sumy plików do ~/md5-fz2221-<strona>.txt
#              (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy; porównanie z paczką:
#              tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersja, okno wiadomości, lista szablonów, formularz zakładki, ile szablonów zapisano
#              (bez treści)
#   sprzataj → raz, na końcu: kasuje paczkę, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować .tgz z ~/foto-kopie/ do wp-content/plugins. Zapisane szablony zostają w bazie.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FZ=~/fotozlecenia-2.22.1.zip
SUMY=~/md5-fz2221-"$NAZWA".txt

# Sam odczyt. Bez danych klientów i bez treści szablonów: wersja, obecność funkcji, liczby.
stan() {
	wp eval-file - <<'PHP'
<?php
$katalog = defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ? FOTOZLECENIA_PLUGIN_DIR : '';
$tn      = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
printf( "fotozlecenia=%s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-' );
if ( '' === $katalog || ! class_exists( 'FotoZlecenia_Szablony' ) ) {
	echo "szablony: wersja sprzed 2.22.0 — tego skryptu nie używać\n";
	return;
}
foreach ( array( 'FotoZlecenia_Wiadomosci_Panel' => 'admin/class-fz-wiadomosci-panel.php', 'FotoZlecenia_Szablony_Panel' => 'admin/class-fz-szablony-panel.php' ) as $klasa => $rel ) {
	if ( ! class_exists( $klasa, false ) ) {
		require_once $katalog . $rel; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
	}
}
$szablony = FotoZlecenia_Szablony::lista();
$okno     = FotoZlecenia_Wiadomosci_Panel::panel( 'woo', 1 );
$bez      = html_entity_decode( FotoZlecenia_Wiadomosci_Panel::wybor_szablonu( array() ), ENT_QUOTES, 'UTF-8' );
ob_start();
FotoZlecenia_Wiadomosci_Panel::skrypt();
$js = (string) ob_get_clean();
ob_start();
FotoZlecenia_Szablony_Panel::pola( $szablony );
$formularz = (string) ob_get_clean();
$ustawienia = (string) file_get_contents( $katalog . 'admin/class-pjo-settings.php' );
printf(
	"rozwinięty wiersz w widocznej części listy (także po przewinięciu w bok): styl %s, pomiar w skrypcie %s | lista „Szablon:” w linii adresu: %s | skrypt cały: %s\n",
	$tn( false !== strpos( $js, 'max-width:var(--fz-widok' ) && false !== strpos( $js, 'position:sticky; left:var(--fz-lewa' ) ),
	$tn( false !== strpos( $js, 'ResizeObserver' ) && false !== strpos( $js, "setProperty('--fz-widok'" ) && false !== strpos( $js, "setProperty('--fz-lewa'" ) ),
	$tn( false !== strpos( $okno, '<div class="fz-wiad-nad-polem"><p class="fz-wiad-do" data-fz-wiad-do></p><p class="fz-wiad-szablony"' ) ),
	$tn( 1 === substr_count( $js, '</script>' ) )
);
printf(
	"bez szablonów — odnośnik do zakładki ustawień: %s, strona ustawień o tym adresie istnieje: %s\n",
	$tn( false !== strpos( $bez, admin_url( 'admin.php?page=fotozlecenia-settings&tab=szablony' ) ) ),
	$tn( false !== strpos( $ustawienia, "'fotozlecenia-settings'" ) && false !== strpos( $ustawienia, "'szablony' => " ) )
);
printf(
	"szablonów zapisanych: %d | w oknie wiadomości: %s | formularz zakładki: %d pól treści, przycisk „+ Dodaj kolejny szablon”: %s\n",
	count( $szablony ),
	array() === $szablony ? 'bez listy — szablonów jeszcze nie ma' : 'lista z ' . count( $szablony ) . ' szablonami',
	substr_count( $formularz, '<textarea' ),
	$tn( false !== strpos( $formularz, 'data-fz-szablon-dodaj' ) && false !== strpos( $formularz, 'data-fz-szablony-max=' ) )
);
$kokpit   = (string) file_get_contents( $katalog . 'admin/class-pjo-orders-dashboard.php' );
$archiwum = (string) file_get_contents( $katalog . 'admin/class-fz-lista-archiwum.php' );
printf(
	"lista mieści się w oknie: przyciski akcji się zawijają %s, lista statusu do 150 px %s, długi e-mail się łamie %s | okno wiadomości do 420 px: %s, od kolumny „Kwota”: %s\n",
	$tn( false !== strpos( $kokpit, '<td class="pjo-akcje">' ) && false === strpos( $kokpit, '<td style="white-space:nowrap;">' ) ),
	$tn( false !== strpos( $kokpit, 'select.pjo-inline-edit { max-width:150px; }' ) ),
	$tn( false !== strpos( $kokpit, '.fz-lamliwe { overflow-wrap:anywhere; }' ) && false !== strpos( $archiwum, '<span class="fz-lamliwe">' ) ),
	$tn( false !== strpos( $js, 'padding:12px 24px; max-width:420px; }' ) ),
	$tn( false !== strpos( $kokpit, ' data-fz-kol-kwota>' ) && false !== strpos( $js, 'grid-template-columns:var(--fz-kol, minmax(0,1fr))' ) && false !== strpos( $js, "setProperty('--fz-kol'" ) )
);
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2221-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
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
	rm -f "$FZ" ~/md5-fz2221-*.txt ~/sesje-wdrozenie-fz2221.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2221.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
