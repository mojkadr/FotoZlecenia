<?php
/**
 * Strona do testu skryptów listy w prawdziwej przeglądarce BEZ WordPressa, bazy i NAS-a (2.21.0): okno zamówienia
 * spoza sklepu ze skryptem znaczka nadawania dostępu oraz pasek „Zaznaczone” ze skryptem sprawdzenia paczki druku —
 * prawdziwe pliki wtyczki, funkcje WordPressa zastąpione atrapami. Odpowiedzi serwera podstawia test
 * (tests/e2e/lokalnie.e2e.js). Uruchomienie:  php tests/e2e/lokalnie-strona.php > strona.html
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

function __( string $tekst, string $domena = '' ): string {
	return $tekst;
}
function esc_html( $tekst ): string {
	return htmlspecialchars( (string) $tekst, ENT_QUOTES, 'UTF-8' );
}
function esc_html_e( string $tekst, string $domena = '' ): void {
	echo esc_html( $tekst );
}
function disabled( $stan, $wzor = true ): void {
	echo $stan === $wzor ? ' disabled="disabled"' : '';
}
function wp_create_nonce( string $akcja ): string {
	return 'nonce-testu';
}
function admin_url( string $sciezka = '' ): string {
	return '/wp-admin/' . $sciezka;
}
function wp_json_encode( $dane ) {
	return json_encode( $dane, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}
function get_option( string $nazwa, $domyslna = false ) {
	return $domyslna;
}
function apply_filters( string $filtr, $wartosc ) {
	return $wartosc;
}

$repo = dirname( __DIR__, 2 );
require_once $repo . '/includes/class-pjo-qnap-client.php';
require_once $repo . '/includes/class-pjo-folder-builder.php';
require_once $repo . '/includes/class-fz-zamowienie-reczne.php';
require_once $repo . '/admin/class-fz-zamowienie-reczne-panel.php';
require_once $repo . '/admin/class-fz-zamowienie-reczne-widok.php';
require_once $repo . '/admin/class-fz-druk-sprawdzenie-panel.php';

$w_toku = array( 'stan' => 'w_toku', 'opis' => '' );
?>
<!doctype html>
<html lang="pl"><head><meta charset="utf-8"><title>FotoZlecenia — test lokalny</title></head>
<body>
<?php FotoZlecenia_Zamowienie_Reczne_Widok::okno(); ?>
<table class="pjo-orders-table"><tbody>
	<tr><td><input type="checkbox" class="pjo-pack-cb" value="9001"></td><td>#9001 <?php echo FotoZlecenia_Zamowienie_Reczne::znaczek_wydania( $w_toku, 9001 ); ?></td></tr>
	<tr><td><input type="checkbox" class="pjo-pack-cb" value="9002"></td><td>#9002 <?php echo FotoZlecenia_Zamowienie_Reczne::znaczek_wydania( $w_toku, 9002 ); ?></td></tr>
	<tr><td><input type="checkbox" class="pjo-pack-cb" value="" data-galeria="12" checked></td><td>#122</td></tr>
	<tr><td><input type="checkbox" class="pjo-pack-cb" value="" data-galeria="40" checked></td><td>#144</td></tr>
	<tr><td><input type="checkbox" class="pjo-pack-cb" value="" data-galeria="41" checked></td><td>#145</td></tr>
</tbody></table>
<button type="button" id="pjo-pack-build">Zbuduj NOWY folder druku</button>
<select id="pjo-append-batch"><option value=""></option></select>
<button type="button" id="pjo-pack-append">Dodaj</button>
<div id="pjo-druk-sprawdzenie" class="pjo-druk-sprawdzenie" data-fz-druk-stan="" style="display:none;"></div>
<?php
FotoZlecenia_Zamowienie_Reczne_Widok::skrypt();
FotoZlecenia_Druk_Sprawdzenie_Panel::skrypt();
?>
</body></html>
