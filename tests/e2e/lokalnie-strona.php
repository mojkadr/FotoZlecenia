<?php
/**
 * Strona do testu skryptów listy w prawdziwej przeglądarce BEZ WordPressa, bazy i NAS-a (2.21.0): okno zamówienia
 * spoza sklepu ze skryptem znaczka nadawania dostępu, pasek „Zaznaczone” (2.21.1: prawdziwy, z osobnego pliku) ze
 * skryptem sprawdzenia paczki druku, rozwinięty wiersz z oknem wiadomości i szablonami (2.22.0) oraz formularz zakładki
 * „Szablony wiadomości” (2.22.1) — prawdziwe pliki
 * wtyczki, funkcje WordPressa zastąpione atrapami. Odpowiedzi serwera podstawia test (tests/e2e/lokalnie.e2e.js).
 * Uruchomienie:  php tests/e2e/lokalnie-strona.php > strona.html
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/atrapy-wp.php';

$repo = dirname( __DIR__, 2 );
require_once $repo . '/includes/class-pjo-qnap-client.php';
require_once $repo . '/includes/class-pjo-folder-builder.php';
require_once $repo . '/includes/class-fz-zamowienie-reczne.php';
require_once $repo . '/includes/class-fz-wiadomosci.php';
require_once $repo . '/includes/class-fz-szablony.php';
require_once $repo . '/admin/class-fz-zamowienie-reczne-panel.php';
require_once $repo . '/admin/class-fz-zamowienie-reczne-widok.php';
require_once $repo . '/admin/class-fz-druk-sprawdzenie-panel.php';
require_once $repo . '/admin/class-fz-pasek-zaznaczonych.php';
require_once $repo . '/admin/class-fz-wiadomosci-panel.php';
require_once $repo . '/admin/class-fz-szablony-panel.php';

$w_toku = array( 'stan' => 'w_toku', 'opis' => '' );

// Rozwinięty wiersz zamówienia, złożony jak na liście: pozycje po lewej, okno wiadomości po prawej (2.22.0).
$rozwiniety = static function ( int $id ): string {
	$pozycje = '<div class="pjo-line-items-content" data-loaded="1">' . str_repeat( '<div class="pjo-line-item" style="height:98px;">pozycja zamówienia</div>', 6 ) . '</div>';
	return '<tr><td><button type="button" class="pjo-expand-btn" data-order="' . $id . '">−</button> ' . FotoZlecenia_Wiadomosci_Panel::przycisk( (string) $id ) . '</td></tr>'
		. '<tr id="pjo-items-' . $id . '" class="pjo-line-items-row" style="display:table-row;"><td>' . FotoZlecenia_Wiadomosci_Panel::obok( $pozycje, FotoZlecenia_Wiadomosci_Panel::panel( 'woo', $id ) ) . '</td></tr>';
};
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
<?php FotoZlecenia_Pasek_Zaznaczonych::render( array( array( 'number' => '26TZ7', 'file_count' => 75, 'created_at' => '2026-12-14 00:50:12' ) ) ); ?>
<script>document.getElementById('pjo-pack-bar').style.display = 'block'; // Kokpit pokazuje pasek, gdy coś jest zaznaczone — tu zaznaczone są z góry.</script>
<div id="pjo-druk-sprawdzenie" class="pjo-druk-sprawdzenie" data-fz-druk-stan="" style="display:none;"></div>
<div class="wrap" id="fz-lista"><?php // Jak w kokpicie: lista stoi w bloku strony; test poszerza ją ponad szerokość ekranu (2.22.1). ?>
<table class="pjo-orders-table" id="fz-tabela-wiadomosci" style="width:100%;"><tbody>
<?php echo $rozwiniety( 9101 ) . $rozwiniety( 9102 ); // 9101 ma adres klienta, 9102 nie ma (odpowiedzi podstawia test). ?>
</tbody></table>
</div>
<form id="fz-form-szablony"><?php FotoZlecenia_Szablony_Panel::pola( FotoZlecenia_Szablony::lista() ); // Zakładka ustawień: trzy zapisane szablony i pusty wiersz. ?></form>
<?php
FotoZlecenia_Zamowienie_Reczne_Widok::skrypt();
FotoZlecenia_Druk_Sprawdzenie_Panel::skrypt();
FotoZlecenia_Wiadomosci_Panel::skrypt();
?>
</body></html>
