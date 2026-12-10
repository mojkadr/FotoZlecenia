#!/bin/bash
# Wdrożenie FotoZleceń 2.17.0 (foldery na NAS-ie w FotoPanelu, duble zamówień sprzątane po wpłacie)
# na sesje.mojkadr.eu albo próba na stagingu foto.margol.xce.pl.
# W katalogu domowym musi leżeć fotozlecenia-2.17.0.zip. Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2170.sh <domena> <etap>
#   kopia       → katalog wtyczki do ~/foto-kopie/ (poza webrootem) i stan PRZED: wersja, foldery w obu miejscach.
#                 Na stronie nic się nie zmienia. Gdy magazyn w FotoZleceniach różni się od „Folderu z sesjami”
#                 FotoPanelu, wypisuje UWAGĘ — po aktualizacji obowiązuje FotoPanel, więc najpierw to wyrównaj.
#   wgraj       → rozpakowanie paczki, składnia PHP, stan PO (pierwsze uruchomienie przenosi foldery do FotoPanelu),
#                 czyszczenie cache, sumy plików do ~/md5-fz2170.txt (porównanie z paczką: tools/md5-paczka-serwer.py)
#   stan        → odczyt: wersja, foldery (dawne miejsce, FotoPanel, obowiązujące), automat dubli, zaległe duble
#   duble-wlacz → włącza automat „po wpłacie nieopłacone duble do kosza” (wyłączenie: Ustawienia → Firma)
#   sprzataj    → kasuje paczkę, sumy i ten skrypt z katalogu domowego (kopia w ~/foto-kopie/ zostaje)
# Wersja nie zmienia struktury bazy; dopisuje opcje folderów (fotozlecenia_nas_raw, fotozlecenia_nas_druk, znacznik
# przeniesienia) i wypełnia pusty „Folder z sesjami” FotoPanelu. Dawne wartości zostają w fotozlecenia_settings_qnap.
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
PACZKA=~/fotozlecenia-2.17.0.zip

# Odczyt; jedyny zapis to pamięć podręczna listy zaległych dubli (ta sama, którą odświeża wejście na listę zamówień).
stan() {
	wp eval-file - <<'PHP'
<?php
$pokaz  = static function ( $v ) {
	return false === $v || null === $v ? '(brak)' : '"' . $v . '"';
};
$wlasne = (array) get_option( 'fotozlecenia_settings_qnap', array() );
$sesje  = get_option( 'fotopanel_sessions_folder' );
printf( "fotozlecenia=%s | zamówienia w tabelach HPOS: %s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) ? 'tak' : 'nie' );
printf( "ustawienia FotoZleceń (dawne miejsce): magazyn=%s raw=%s druk=%s\n", $pokaz( $wlasne['source_path'] ?? false ), $pokaz( $wlasne['raw_path'] ?? false ), $pokaz( $wlasne['print_build_path'] ?? false ) );
printf( "FotoPanel → Połączenie z NAS: sesje=%s | RAW=%s | druk=%s | przeniesione=%s\n", $pokaz( $sesje ), $pokaz( get_option( 'fotozlecenia_nas_raw' ) ), $pokaz( get_option( 'fotozlecenia_nas_druk' ) ), $pokaz( get_option( 'fotozlecenia_sciezki_w_fotopanelu' ) ) );
$ekran = function_exists( 'FotoPanel\Qnap\folder_fields' ) && function_exists( 'FotoPanel\Qnap\sessions_folder' );
if ( class_exists( 'FotoZlecenia_Sciezki' ) ) {
	printf( "obowiązuje (źródło: %s): magazyn=%s raw=%s druk=%s\n", FotoZlecenia_Sciezki::z_fotopanelu() ? 'FotoPanel' : 'ustawienia FotoZleceń', $pokaz( FotoZlecenia_Sciezki::magazyn() ), $pokaz( FotoZlecenia_Sciezki::raw() ), $pokaz( FotoZlecenia_Sciezki::druk() ) );
} else {
	printf( "obowiązuje: ustawienia FotoZleceń (wersja sprzed 2.17.0); ekran folderów w FotoPanelu: %s\n", $ekran ? 'jest' : 'NIE MA — po aktualizacji nic się nie przeniesie' );
}
$magazyn = (string) ( $wlasne['source_path'] ?? '' );
if ( $ekran && '' !== $magazyn && '' !== (string) $sesje && $magazyn !== (string) $sesje ) {
	printf( "UWAGA: magazyn w FotoZleceniach (%s) różni się od „Folderu z sesjami” FotoPanelu (%s) — z wersją 2.17.0 obowiązuje FotoPanel.\n", $pokaz( $magazyn ), $pokaz( $sesje ) );
}
if ( ! class_exists( 'FotoZlecenia_Duble_Baza' ) ) {
	return;
}
$z    = FotoZlecenia_Duble_Baza::zalegle( true );
$pary = static function ( array $p ) {
	return empty( $p ) ? '' : ' — ' . implode( ', ', array_map( static function ( $dubel, $oplacone ) {
		return '#' . $dubel . ' (opłacone: #' . $oplacone . ')';
	}, array_keys( $p ), $p ) );
};
printf( "automat dubli: %s\n", FotoZlecenia_Duble_Baza::wlaczone() ? 'włączony' : 'wyłączony' );
printf( "zaległe duble (bez wpłaty, a identyczne zamówienie klienta jest opłacone): %d%s\n", count( $z['kosz'] ), $pary( $z['kosz'] ) );
printf( "duble w paczce druku (zostają do ręcznej decyzji): %d%s\n", count( $z['pominiete'] ), $pary( $z['pominiete'] ) );
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2170-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$PACZKA" ] || { echo "brak $PACZKA — nic nie zmieniono"; exit 1; }
	unzip -oq "$PACZKA" -d wp-content/plugins || { echo "rozpakowanie FotoZleceń nieudane"; exit 1; }
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > ~/md5-fz2170.txt
	printf 'plików na serwerze: %s (sumy w ~/md5-fz2170.txt)\n' "$(wc -l < ~/md5-fz2170.txt)"
	;;
stan)
	stan
	;;
duble-wlacz)
	wp eval 'if ( ! class_exists( "FotoZlecenia_Duble_Baza" ) ) { echo "najpierw etap wgraj (wersja 2.17.0)\n"; exit( 1 ); } update_option( FotoZlecenia_Duble::OPCJA, "1" ); echo "automat dubli: " . ( FotoZlecenia_Duble_Baza::wlaczone() ? "włączony" : "NIE WŁĄCZYŁ SIĘ" ) . "\n";'
	;;
sprzataj)
	rm -f "$PACZKA" ~/md5-fz2170.txt ~/sesje-wdrozenie-fz2170.sh
	echo "posprzątane; kopia zostaje w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2170.sh <domena> <kopia|wgraj|stan|duble-wlacz|sprzataj>"; exit 1 ;;
esac
