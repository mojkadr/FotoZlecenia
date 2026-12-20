<?php
/**
 * „Anuluj zaznaczone” na liście zamówień (2.25.0): zamówienie, którego nikt nie opłaci (zwykle zastąpione nowym), zostaje
 * w kasie i na liście jako „Anulowane” zamiast znikać. Zamówienia sklepu — tylko czekające na wpłatę; zamówienia z galerii
 * anuluje FotoWybór (API zleceń 11). Tu: komunikat po anulowaniu, decyzja dla zamówień sklepu i przycisk w pasku.
 * Przebieg w przeglądarce: tests/e2e/anulowanie.e2e.js.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/admin/class-fz-anulowanie.php';

$A = 'FotoZlecenia_Anulowanie';

/* --- komunikat po anulowaniu */
t_assert(
	'anulowane: sklep i galeria osobno, z liczbą',
	$A::podsumowanie( 2, array(), array( 'anulowane' => array( 5, 6, 7 ), 'bledy' => array() ) ),
	'Anulowane zamówienia sklepu: 2. Anulowane zamówienia z galerii: 3. Zostają na liście ze statusem „Anulowane”.'
);
t_assert(
	'error: każda odmowa z numerem i powodem (opłacone, kasa nie działa)',
	$A::podsumowanie( 0, array( 2350 => 'ma status „W trakcie realizacji” — anulować można tylko czekające na wpłatę.' ), array( 'anulowane' => array(), 'bledy' => array( '29' => 'Zamówienie jest opłacone — anulować można tylko nieopłacone. Zwrot całości w kasie anuluje je sam.', 'id 99' => 'Nie ma takiego zamówienia z galerii.' ) ) ),
	'Nie anulowano #2350: ma status „W trakcie realizacji” — anulować można tylko czekające na wpłatę. Nie anulowano zamówienia z galerii #29: Zamówienie jest opłacone — anulować można tylko nieopłacone. Zwrot całości w kasie anuluje je sam. Nie anulowano zamówienia z galerii #id 99: Nie ma takiego zamówienia z galerii.'
);
t_assert( 'nic nie przeszło i nic nie odmówiło → „Nic nie anulowano.”', $A::podsumowanie( 0, array(), array( 'anulowane' => array(), 'bledy' => array() ) ), 'Nic nie anulowano.' );

/* --- zamówienie sklepu: co wolno anulować */
t_assert(
	'sklep: czeka na wpłatę (oczekujące, wstrzymane, nieudane) albo już anulowane → wolno',
	array_map( static fn ( string $s ): ?string => $A::odmowa_woo( $s, 'x' ), array( 'pending', 'on-hold', 'failed', 'cancelled' ) ),
	array( null, null, null, null )
);
t_assert(
	'error: sklep: opłacone, zrealizowane albo zwrócone → odmowa z nazwą statusu',
	array( $A::odmowa_woo( 'processing', 'W trakcie realizacji' ), $A::odmowa_woo( 'refunded', 'Zwrócone' ) ),
	array( 'ma status „W trakcie realizacji” — anulować można tylko czekające na wpłatę (opłacone cofa zwrot w WooCommerce).', 'ma status „Zwrócone” — anulować można tylko czekające na wpłatę (opłacone cofa zwrot w WooCommerce).' )
);
t_assert( 'error: sklep: zamówienia nie ma (usunięte w międzyczasie)', $A::odmowa_woo( '', '' ), 'Nie ma takiego zamówienia.' );

/* --- przycisk w pasku „Zaznaczone” */
if ( ! function_exists( '__' ) ) {
	function __( string $t, string $d = '' ): string { return $t; }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( string $t, string $d = '' ): void { echo esc_html( $t ); }
}
require_once dirname( __DIR__ ) . '/admin/class-fz-pasek-zaznaczonych.php';
ob_start();
FotoZlecenia_Pasek_Zaznaczonych::render( array() );
$pasek = (string) ob_get_clean();
preg_match( '/<button[^>]*\bid="pjo-anuluj"[^>]*>([^<]*)</', $pasek, $anuluj );
t_assert( 'pasek: „Anuluj zaznaczone” ze znacznikiem dla skryptu i testów', array( false !== strpos( $anuluj[0] ?? '', 'data-fz-anuluj' ), trim( $anuluj[1] ?? '' ) ), array( true, '⊘ Anuluj zaznaczone' ) );
t_assert( 'pasek: „Anuluj” stoi tuż przed „Usuń” (najpierw łagodniejsza akcja)', 1 === preg_match( '/id="pjo-anuluj"[^>]*>[^<]*<\/button>\s*<button[^>]*id="pjo-usun"/', $pasek ), true );

/* --- kokpit wpina obie akcje na wspólnej funkcji */
$kokpit = (string) file_get_contents( dirname( __DIR__ ) . '/admin/class-pjo-orders-dashboard.php' );
t_assert(
	'kokpit: „Usuń” i „Anuluj” idą do swoich akcji AJAX, wynik pod swoim znacznikiem',
	array( 1 === preg_match( "/akcjaZaznaczonych\\('pjo-usun', 'fotozlecenia_usun_zamowienia',.*'data-fz-usun-wynik'\\);/", $kokpit ), 1 === preg_match( "/akcjaZaznaczonych\\('pjo-anuluj', 'fotozlecenia_anuluj_zamowienia',.*'data-fz-anuluj-wynik'\\);/", $kokpit ) ),
	array( true, true )
);
$start = (string) file_get_contents( dirname( __DIR__ ) . '/includes/fotozlecenia-start.php' );
t_assert( 'wtyczka wczytuje klasę i wpina akcję AJAX', array( false !== strpos( $start, "'admin/class-fz-anulowanie.php'" ), false !== strpos( $start, 'FotoZlecenia_Anulowanie::boot();' ) ), array( true, true ) );

/* --- klient nie dostaje maila WooCommerce o anulowaniu (zachowanie w żądaniu: tests/e2e/anulowanie.e2e.js) */
$ajax = new ReflectionMethod( 'FotoZlecenia_Anulowanie', 'ajax' );
$cialo = implode( '', array_slice( file( $ajax->getFileName() ), $ajax->getStartLine() - 1, $ajax->getEndLine() - $ajax->getStartLine() + 1 ) );
$filtr = strpos( $cialo, "add_filter( self::MAIL_KLIENTA, '__return_false' );" );
t_assert(
	'mail Woo do klienta wyłączony w żądaniu, zanim cokolwiek się anuluje (sklep i galeria w kasie Woo)',
	array( FotoZlecenia_Anulowanie::MAIL_KLIENTA, false !== $filtr && $filtr < strpos( $cialo, 'self::anuluj_woo(' ) && $filtr < strpos( $cialo, 'FotoZlecenia_Galerie::anuluj(' ) ),
	array( 'woocommerce_email_enabled_customer_cancelled_order', true )
);
