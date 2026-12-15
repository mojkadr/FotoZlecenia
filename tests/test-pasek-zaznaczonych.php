<?php
/**
 * Pasek „Zaznaczone” nad listą zamówień (2.21.1): pozycje listy folderów druku, szkielet paska, na którym wiszą
 * skrypty kokpitu i sprawdzenia paczki, oraz to, czy wtyczka w ogóle wczytuje klasy, które kokpit woła.
 * Zachowanie w przeglądarce (wyróżniony przycisk idzie za wyborem folderu): tests/e2e/lokalnie.e2e.js.
 */

declare(strict_types=1);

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

$P = 'FotoZlecenia_Pasek_Zaznaczonych';

/* --- pozycja listy folderów druku */
t_assert( 'folder na liście: numer, liczba plików i dzień utworzenia', $P::opis_paczki( array( 'number' => '26TZ7', 'file_count' => '75', 'created_at' => '2026-12-14 00:50:12' ) ), '26TZ7 · 75 plik. · 14.12' );
t_assert(
	'error: folder bez daty, z nieczytelną datą albo bez liczby plików → bez zmyślonego dnia, zero plików',
	array( $P::opis_paczki( array( 'number' => '26TZ8', 'created_at' => '' ) ), $P::opis_paczki( array( 'number' => '26TZ9', 'file_count' => 3, 'created_at' => 'wczoraj' ) ) ),
	array( '26TZ8 · 0 plik.', '26TZ9 · 3 plik.' )
);

/* --- szkielet paska */
ob_start();
$P::render( array(
	array( 'number' => '26TZ7', 'file_count' => 75, 'created_at' => '2026-12-14 00:50:12' ),
	array( 'number' => '26"><b>X', 'file_count' => 1, 'created_at' => '2026-12-01 10:00:00' ),
) );
$html  = (string) ob_get_clean();
$tag   = static fn ( string $id ): string => 1 === preg_match( '/<[a-z]+\b[^>]*\bid="' . $id . '"[^>]*>/', $html, $m ) ? $m[0] : '';
$klasy = static fn ( string $id ): array => 1 === preg_match( '/\bclass="([^"]*)"/', $tag( $id ), $m ) ? explode( ' ', $m[1] ) : array();
$atr   = static fn ( string $id, string $nazwa ): ?string => 1 === preg_match( '/\b' . $nazwa . '="([^"]*)"/', $tag( $id ), $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : null;

$ids = array( 'pjo-pack-bar', 'pjo-pack-count', 'pjo-pack-build', 'pjo-append-batch', 'pjo-pack-append', 'pjo-pack-link', 'pjo-usun', 'pjo-pack-result' );
t_assert( 'pasek ma wszystkie elementy, na których wiszą skrypty kokpitu i sprawdzenia paczki (brakujące)', array_values( array_filter( $ids, static fn ( string $id ): bool => '' === $tag( $id ) ) ), array() );
t_assert( 'pasek startuje ukryty — kokpit pokazuje go dopiero, gdy coś jest zaznaczone', false !== strpos( $tag( 'pjo-pack-bar' ), 'display:none' ), true );
t_assert( 'na starcie (żaden folder nie wybrany) wyróżniony jest „Zbuduj NOWY”, a „Dodaj” nie', array( in_array( 'button-primary', $klasy( 'pjo-pack-build' ), true ), in_array( 'button-primary', $klasy( 'pjo-pack-append' ), true ) ), array( true, false ) );
t_assert( '„Dodaj” niesie oba napisy dla skryptu: bez folderu i z numerem folderu', array( $atr( 'pjo-pack-append', 'data-fz-tekst' ), $atr( 'pjo-pack-append', 'data-fz-tekst-do' ) ), array( '+ Dodaj', '+ Dodaj do %s' ) );
t_assert( 'przycisk usuwania ma znacznik, po którym szukają go skrypt i testy listy', false !== strpos( $tag( 'pjo-usun' ), 'data-fz-usun' ), true );

preg_match_all( '/<option value="([^"]*)">([^<]*)<\/option>/', $html, $opcje );
t_assert( 'lista folderów: najpierw pusta pozycja, potem foldery w podanej kolejności; wartość to numer folderu', array_map( static fn ( string $w ): string => html_entity_decode( $w, ENT_QUOTES, 'UTF-8' ), $opcje[1] ), array( '', '26TZ7', '26"><b>X' ) );
t_assert( 'lista folderów: przy numerze liczba plików i dzień', html_entity_decode( $opcje[2][1] ?? '', ENT_QUOTES, 'UTF-8' ), '26TZ7 · 75 plik. · 14.12' );
t_assert( 'error: numer folderu ze znakami HTML nie rozbija paska (ani w wartości, ani w napisie)', substr_count( $html, '<b>' ), 0 );

/* --- wtyczka wczytuje klasy, które kokpit woła (brak wczytania = błąd krytyczny na liście zamówień) */
$repo   = dirname( __DIR__ );
$start  = (string) file_get_contents( $repo . '/includes/fotozlecenia-start.php' );
$kokpit = (string) file_get_contents( $repo . '/admin/class-pjo-orders-dashboard.php' );
preg_match_all( "/require_once FOTOZLECENIA_PLUGIN_DIR \\. '([^']+)'/", $start, $wczytane );
$znane = array();
foreach ( $wczytane[1] as $plik ) {
	preg_match_all( '/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/m', (string) file_get_contents( $repo . '/' . $plik ), $k );
	$znane = array_merge( $znane, $k[1] );
}
preg_match_all( '/\b(FotoZlecenia_\w+)::/', $kokpit, $wolane );
$wolane = array_values( array_unique( $wolane[1] ) );
t_assert( 'kokpit woła pasek „Zaznaczone” z osobnej klasy', in_array( $P, $wolane, true ), true );
t_assert( 'error: każda klasa wołana przez kokpit jest w pliku, który wtyczka wczytuje (niewczytane)', array_values( array_diff( $wolane, $znane ) ), array() );
