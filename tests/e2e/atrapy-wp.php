<?php
/**
 * Atrapy funkcji WordPressa dla stron testowych składanych bez WordPressa (tests/e2e/*-strona.php).
 */

declare(strict_types=1);

function __( string $tekst, string $domena = '' ): string {
	return $tekst;
}
function esc_html( $tekst ): string {
	return htmlspecialchars( (string) $tekst, ENT_QUOTES, 'UTF-8' );
}
function esc_html_e( string $tekst, string $domena = '' ): void {
	echo esc_html( $tekst );
}
function esc_html__( string $tekst, string $domena = '' ): string {
	return esc_html( $tekst );
}
function esc_attr( $tekst ): string {
	return htmlspecialchars( (string) $tekst, ENT_QUOTES, 'UTF-8' );
}
function esc_attr__( string $tekst, string $domena = '' ): string {
	return esc_attr( $tekst );
}
function esc_textarea( $tekst ): string {
	return htmlspecialchars( (string) $tekst, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $adres ): string {
	return htmlspecialchars( (string) $adres, ENT_QUOTES, 'UTF-8' );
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
// Surowiej niż WordPress: ukośniki bez zabezpieczenia, więc „</script>” w danych rozbija stronę, gdy kod nie poda flag.
function wp_json_encode( $dane, int $flagi = 0 ) {
	return json_encode( $dane, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | $flagi );
}
// Szablony wiadomości „z ustawień”; trzeci ma znaki, które bez zabezpieczenia rozbijają stronę albo skrypt.
function get_option( string $nazwa, $domyslna = false ) {
	if ( 'fotozlecenia_szablony_wiadomosci' !== $nazwa ) {
		return $domyslna;
	}
	return array(
		array( 'nazwa' => 'Zdjęcia do odbioru', 'tresc' => "Dzień dobry,\nzdjęcia są gotowe do odbioru.\n\nPozdrawiam" ),
		array( 'nazwa' => 'Przypomnienie o wpłacie', 'tresc' => "Dzień dobry,\nprzypominam o wpłacie za zamówienie." ),
		array( 'nazwa' => 'Znaki <specjalne>', 'tresc' => 'Tekst z </script> i <b>znacznikiem</b> & "cudzysłowem"' ),
	);
}
function apply_filters( string $filtr, $wartosc ) {
	return $wartosc;
}
