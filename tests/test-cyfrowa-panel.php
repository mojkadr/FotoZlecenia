<?php
/**
 * 2.27.0 — „📲 Wyślij wersję elektroniczną” w rozwiniętym wierszu zamówienia z galerii: przycisk tylko przy opłaconym
 * z wydrukiem, wyłączony z powodem na ekranie, gdy wysłać się nie da, pytanie z adresem i liczbą zdjęć, stan wydania.
 * Żądanie AJAX i wydanie: staging (tests/e2e/cyfrowa.e2e.js).
 */

declare(strict_types=1);

foreach ( array( 'esc_html', 'esc_attr', 'esc_html__', 'esc_attr__' ) as $fn ) {
	if ( ! function_exists( $fn ) ) {
		eval( "function {$fn}( \$t, \$d = '' ) { return htmlspecialchars( (string) \$t, ENT_QUOTES, 'UTF-8' ); }" ); // phpcs:ignore Squiz.PHP.Eval -- atrapy funkcji WordPressa w teście.
	}
}
if ( ! function_exists( '__' ) ) {
	function __( string $t, string $d = '' ): string { return $t; }
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $a, $b = true, $echo = true ) { return (string) $a === (string) $b ? " disabled='disabled'" : ''; }
}
require_once __DIR__ . '/../includes/class-fz-cyfrowa.php';
require_once __DIR__ . '/../admin/class-fz-cyfrowa-panel.php';

$zam = array(
	'id'      => 142,
	'numer'   => '139',
	'status'  => 'paid',
	'email'   => 'klient@example.com',
	'wydanie' => '',
	'linie'   => array( array( 'rodzaj' => 'odbitka', 'dziecko' => 'Motylki/Franciszek M', 'zdjecia' => array( array( 'id' => 11, 'plik' => 'a.jpg' ), array( 'id' => 12, 'plik' => 'b.jpg' ) ) ) ),
);

$html = FotoZlecenia_Cyfrowa_Panel::panel( $zam );
t_assert( 'bez FotoDostępu 0.3.9: przycisk wyłączony, powód widać pod nim', array( str_contains( $html, "data-fz-cyfrowa-wyslij=\"142\" data-fz-pytanie=" ), str_contains( $html, "disabled='disabled'" ), str_contains( $html, 'zaktualizuj go w FotoPanelu.</p>' ) ), array( true, true, true ) );
t_assert( 'pytanie przed wysyłką: adres, numer zamówienia z kasy i liczba zdjęć', str_contains( $html, 'Wysłać na klient@example.com wersję elektroniczną zdjęć z zamówienia #139 (2 zdj.)?' ), true );
t_assert( 'error: nieopłacone, same JPG → bez panelu', array( FotoZlecenia_Cyfrowa_Panel::panel( array( 'status' => 'pending' ) + $zam ), FotoZlecenia_Cyfrowa_Panel::panel( array( 'linie' => array( array( 'rodzaj' => 'cyfrowa' ) + $zam['linie'][0] ) ) + $zam ) ), array( '', '' ) );
$zly = FotoZlecenia_Cyfrowa_Panel::panel( array( 'email' => '"><script>x</script>' ) + $zam );
t_assert( 'error: adres z kasy z cudzysłowem i znacznikiem nie wychodzi z atrybutu', array( str_contains( $zly, '<script>' ), str_contains( $zly, '&quot;&gt;&lt;script&gt;' ) ), array( false, true ) );

if ( ! function_exists( 'FotoDostep\Wydanie\deliver_on_request' ) ) {
	eval( 'namespace FotoDostep\Wydanie; function deliver_on_request( string $m, int $o, array $p, string $l ): array { return array(); }' ); // phpcs:ignore Squiz.PHP.Eval -- FotoDostęp 0.3.9 obecny.
}
$html = FotoZlecenia_Cyfrowa_Panel::panel( array( 'wydanie' => 'done' ) + $zam );
t_assert( 'z FotoDostępem: przycisk czynny, bez powodu odmowy, stan „wysłana”', array( str_contains( $html, 'disabled' ), str_contains( $html, '<p data-fz-cyfrowa-komunikat></p>' ), str_contains( $html, 'Wersja elektroniczna: wysłana' ) ), array( false, true, true ) );
t_assert( 'error: z FotoDostępem, ale bez adresu klienta — wyłączony z powodem', str_contains( FotoZlecenia_Cyfrowa_Panel::panel( array( 'email' => '' ) + $zam ), "disabled='disabled'>📲" ), true );
