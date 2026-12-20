#!/bin/bash
# Wdrożenie FotoZleceń 2.25.0 razem z FotoWyborem 0.3.2 na sesje.mojkadr.eu albo na stagingu foto.margol.xce.pl:
# zestawienie transakcji z wyciągu w układzie księgowej, „Anuluj zaznaczone” na liście zamówień (FotoWybór 0.3.2:
# API zleceń 11, adapter `anuluj` w obu kasach, FotoWybór słyszy anulowanie w panelu Fluent Carta), wyszukiwanie kilku
# zamówień naraz. Zmienia się tylko kod obu wtyczek, baza bez migracji. W katalogu domowym muszą leżeć obie paczki.
# Każdy etap to osobne wywołanie — następny po wyniku poprzedniego.
#   bash ~/sesje-wdrozenie-fz2250.sh <domena> <etap>
#   kopia    → wtyczki fotowybor i fotozlecenia do ~/foto-kopie/ (poza webrootem) i stan PRZED. Na stronie bez zmian.
#   wgraj    → rozpakowanie obu paczek (najpierw FotoWybór), składnia PHP, stan PO, czyszczenie cache, sumy plików do
#              ~/md5-fz2250-<strona>.txt (osobny plik na stronę — staging i produkcja mają wspólny katalog domowy;
#              porównanie z paczkami: tools/md5-paczka-serwer.py)
#   stan     → sam odczyt: wersje, API zleceń, czy kasy umieją anulować, hak anulowania Fluent Carta, liczby zamówień
#              z galerii (czeka / anulowane), numery zastąpionych i numery anulowanych w Fluent Carcie, które w galerii
#              dalej czekają (przed 0.3.2 FotoWybór tego nie słyszał) — same numery, bez e-maili, nazwisk i kwot
#   sprzataj → raz, na końcu: kasuje paczki, sumy obu stron i ten skrypt z katalogu domowego (kopie zostają)
# Powrót: rozpakować oba .tgz z ~/foto-kopie/ do wp-content/plugins (nowe pliki zostaną, nieużywane).
set -u
DOMENA="${1:-}"
ETAP="${2:-}"
case "$DOMENA" in
sesje.mojkadr.eu|foto.margol.xce.pl) ;;
*) echo "podaj domenę: sesje.mojkadr.eu albo foto.margol.xce.pl"; exit 1 ;;
esac
cd ~/domains/"$DOMENA"/public_html || exit 1
NAZWA="${DOMENA%%.*}"
FW=~/fotowybor-0.3.2.zip
FZ=~/fotozlecenia-2.25.0.zip
SUMY=~/md5-fz2250-"$NAZWA".txt

# Sam odczyt. Bez e-maili, nazwisk i kwot: wersje, tak/nie, liczby, numery zamówień.
stan() {
	wp eval-file - <<'PHP'
<?php
$tn = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
printf(
	"fotozlecenia=%s | fotowybor=%s | API zleceń=%s\n",
	defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-',
	defined( 'FOTOWYBOR_VERSION' ) ? FOTOWYBOR_VERSION : '-',
	defined( 'FotoWybor\Sprzedaz\Api\API_ZLECENIA' ) ? (string) \FotoWybor\Sprzedaz\Api\API_ZLECENIA : '-'
);
foreach ( function_exists( 'FotoWybor\Sprzedaz\kasa_registry' ) ? \FotoWybor\Sprzedaz\kasa_registry() : array() as $kasa => $adapter ) {
	printf( "kasa %s: anuluje %s\n", $kasa, $tn( isset( $adapter['anuluj'] ) ) );
}
if ( function_exists( 'WC' ) ) {
	$maile  = WC()->mailer()->get_emails();
	$odklad = class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) && \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'deferred_transactional_emails' ); // Domyślna wartość jak w WC_Emails.
	printf( "WooCommerce: mail do klienta o anulowaniu włączony %s | odkładanie maili %s (którekolwiek „NIE” = klient nic nie dostaje)\n", $tn( isset( $maile['WC_Email_Customer_Cancelled_Order'] ) && $maile['WC_Email_Customer_Cancelled_Order']->is_enabled() ), $tn( (bool) apply_filters( 'woocommerce_defer_transactional_emails', $odklad ) ) );
}
if ( class_exists( 'FluentCart\App\Models\Order' ) ) {
	printf( "anulowanie w panelu Fluent Carta słyszane: %s\n", $tn( false !== has_action( 'fluent_cart/order_status_changed_to_canceled', 'FotoWybor\Sprzedaz\FluentCart\on_order_cancelled' ) ) );
}
$katalog = defined( 'FOTOZLECENIA_PLUGIN_DIR' ) ? FOTOZLECENIA_PLUGIN_DIR : '';
if ( '' === $katalog || ! is_file( $katalog . 'admin/class-fz-anulowanie.php' ) ) {
	echo "„Anuluj zaznaczone”: brak (wersja sprzed 2.25.0)\n";
	return;
}
require_once $katalog . 'admin/class-fz-anulowanie.php'; // Poza panelem (WP-CLI) wtyczka klas panelu nie wczytuje.
printf( "„Anuluj zaznaczone”: klasa %s | zamówienia z galerii %s\n", $tn( class_exists( 'FotoZlecenia_Anulowanie', false ) ), $tn( method_exists( 'FotoZlecenia_Galerie', 'anuluj' ) && function_exists( 'FotoWybor\Sprzedaz\Api\anuluj_w_galerii' ) ) );
$lista = class_exists( 'FotoZlecenia_Galerie' ) ? FotoZlecenia_Galerie::zamowienia( array( 'limit' => 500 ) ) : new WP_Error( 'brak', 'brak FotoZlecenia_Galerie' );
if ( is_wp_error( $lista ) ) {
	echo 'zamówienia z galerii: ' . $lista->get_error_message() . "\n";
	return;
}
$ile        = static fn ( string $status ): int => count( array_filter( $lista, static fn ( $z ) => $status === $z['status'] ) );
$zastapione = FotoZlecenia_Zastapione::do_komunikatu( $lista, FotoZlecenia_Zastapione::wykryj( $lista ) );
printf( "zamówienia z galerii: %d | czeka na wpłatę: %d | anulowane: %d | zastąpione nowym: %d\n", count( $lista ), $ile( 'pending' ), $ile( 'cancelled' ), count( $zastapione ) );
foreach ( $zastapione as $numer => $info ) {
	printf( "  #%s → #%s (%s)\n", $numer, implode( ', #', $info['numery'] ), $info['ta_sama_sesja'] ? 'ta sama sesja' : 'inna sesja' );
}
if ( ! class_exists( 'FluentCart\App\Models\Order' ) ) {
	return;
}
// Numer zamówienia z kasy „fc” to numer zamówienia w Fluent Carcie (kontrakt FotoWyboru) — jedno zapytanie na całą listę.
$fc      = array_unique( array_map( 'intval', array_column( array_filter( $lista, static fn ( $z ) => 'pending' === $z['status'] && 'fc' === $z['kasa'] ), 'numer' ) ) );
$rozjazd = array();
if ( array() !== $fc ) {
	foreach ( \FluentCart\App\Models\Order::query()->whereIn( 'id', array_values( $fc ) )->where( 'status', 'canceled' )->get() as $o ) {
		$rozjazd[] = '#' . (int) $o->id;
	}
}
printf( "anulowane w Fluent Carcie, w galerii dalej czekają: %d%s\n", count( $rozjazd ), array() === $rozjazd ? '' : ' (' . implode( ', ', $rozjazd ) . ' — „Anuluj zaznaczone” je wyrówna)' );
PHP
}

case "$ETAP" in
kopia)
	STAMP=$(date +%Y%m%d-%H%M%S)
	mkdir -p ~/foto-kopie
	tar -czf ~/foto-kopie/"$NAZWA"-fotowybor-przed-fz2250-"$STAMP".tgz -C wp-content/plugins fotowybor || exit 1
	tar -czf ~/foto-kopie/"$NAZWA"-fotozlecenia-przed-fz2250-"$STAMP".tgz -C wp-content/plugins fotozlecenia || exit 1
	ls -l ~/foto-kopie/ | grep "$STAMP"
	stan
	;;
wgraj)
	[ -f "$FW" ] && [ -f "$FZ" ] || { echo "brak $FW albo $FZ — nic nie zmieniono"; exit 1; }
	unzip -oq "$FW" -d wp-content/plugins || { echo "rozpakowanie $FW nieudane — FotoZleceń nie ruszono"; exit 1; }
	unzip -oq "$FZ" -d wp-content/plugins || { echo "rozpakowanie $FZ nieudane (FotoWybór już nowy — działa też ze starymi FotoZleceniami)"; exit 1; }
	echo "składnia (puste = bez błędów):"
	find wp-content/plugins/fotowybor wp-content/plugins/fotozlecenia -name '*.php' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors"
	stan
	if wp plugin is-active litespeed-cache 2>/dev/null; then
		wp litespeed-purge all
	fi
	( cd wp-content/plugins && find fotowybor fotozlecenia -type f -print0 | LC_ALL=C sort -z | xargs -0 md5sum ) > "$SUMY"
	printf 'plików na serwerze: %s (sumy w %s)\n' "$(wc -l < "$SUMY")" "$SUMY"
	;;
stan)
	stan
	;;
sprzataj)
	rm -f "$FW" "$FZ" ~/md5-fz2250-*.txt ~/sesje-wdrozenie-fz2250.sh ~/fotozlecenia-2.24.0.zip ~/md5-fz2240-*.txt ~/sesje-wdrozenie-fz2240.sh
	echo "posprzątane; kopie zostają w ~/foto-kopie/"
	;;
*)
	echo "użycie: bash ~/sesje-wdrozenie-fz2250.sh <domena> <kopia|wgraj|stan|sprzataj>"; exit 1 ;;
esac
