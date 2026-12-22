<?php
/**
 * Staging `foto.` — odbiór odbitek (FotoWybór 0.3.4 + FotoZlecenia 2.26.0, E2E: tests/e2e/odbior.e2e.js). Sesję
 * testową i zamówienie zakłada pakowanie-staging.php prepare, opłaca je (z blokadą maili do pliku)
 * aplikacja-zlecenia-staging.php oplac; ten skrypt:
 *   wp eval-file ~/odbior-staging.php zapamietaj → kopia listy sposobów odbioru (test dopisuje swój), GALERIA=id sesji
 *   wp eval-file ~/odbior-staging.php mail <id>  → mail po „Zrealizowane” z pliku blokady: dzień, miejsce, zdjęcie
 *                                                oddziału (plik z biblioteki mediów pobrany przez HTTP za bramką), wpis
 *                                                w historii
 *   wp eval-file ~/odbior-staging.php cleanup    → lista sposobów jak przed testem (ustawienia sesji kasuje
 *                                                pakowanie-staging.php cleanup razem z sesją)
 * Bez declare(strict_types) — eval-file.
 */

global $wpdb;
$stage = (string) ( $args[0] ?? '' );
$id    = (int) ( $args[1] ?? 0 );
$kopia = 'fz_e2e_odbior_kopia';
$opcja = FotoWybor\Sprzedaz\ODBIOR_SPOSOBY_OPTION;
$log   = rtrim( FotoPanel\Storage\base_dir(), '/' ) . '/fz-e2e-aplikacja-maile.log';
$email = 'fz-e2e-pakowanie@example.com';
$kiedy = 'wtorek, 12 stycznia 2027';

if ( 'zapamietaj' === $stage ) {
	$teraz = get_option( $opcja, null );
	update_option( $kopia, array( 'bylo' => null !== $teraz, 'wartosc' => $teraz ), false );
	$g = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', 'TEST PAKOWANIE E2E — sesja 2026' ) );
	printf( "GALERIA=%d\nsposoby: %s, %d na liście; oddziały sesji: %s\n", $g, null === $teraz ? 'domyślne (bez opcji)' : 'zapisane', count( FotoWybor\Sprzedaz\sposoby_odbioru()['lista'] ), implode( ', ', FotoWybor\Sprzedaz\oddzialy_sesji( $g ) ) );
} elseif ( 'mail' === $stage && $id > 0 ) {
	$maile = array_map( static fn ( $l ) => (array) json_decode( $l, true ), is_file( $log ) ? file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() );
	$m     = (array) end( $maile );
	$tresc = (string) ( $m['message'] ?? '' );
	preg_match( '/<img src="([^"]+)"[^>]*data-fz-mail-zdjecie/', $tresc, $img );
	$src   = html_entity_decode( (string) ( $img[1] ?? '' ) );
	$r     = '' === $src ? null : wp_remote_get( $src, array( 'timeout' => 30, 'sslverify' => false, 'redirection' => 0, 'headers' => array( 'Cookie' => 'mk_staging=' . trim( (string) file_get_contents( '/home/host820499/foto-staging-token' ) ) ) ) ); // Bramka stagingu; token nie trafia na ekran.
	$jpg   = null === $r || is_wp_error( $r ) ? false : @getimagesizefromstring( (string) wp_remote_retrieve_body( $r ) );
	$hist  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT tresc FROM ' . FotoZlecenia_Wiadomosci::tabela() . ' WHERE galeria_id = %d AND od_klienta = 0 ORDER BY id DESC LIMIT 1', $id ) );
	printf( "maile=%d ostatni: do_klienta_testowego=%d temat=%s dzien=%d miejsce=%d zwykla_wiadomosc=%d skroty_doslownie=%d\n", count( $maile ), (int) in_array( $email, (array) ( $m['to'] ?? array() ), true ), wp_json_encode( (string) ( $m['subject'] ?? '' ), JSON_UNESCAPED_UNICODE ), (int) str_contains( $tresc, $kiedy ), (int) str_contains( $tresc, 'Sala E2E, 14:00–16:00' ), (int) str_contains( $tresc, 'zostało zrealizowane' ), (int) preg_match( '/\{[a-z_]+\}/', $tresc ) );
	printf( "zdjecie_oddzialu: w_mailu=%d z_biblioteki_mediow=%d http=%s obraz=%s\n", substr_count( $tresc, 'data-fz-mail-zdjecie' ), (int) str_contains( $src, '/wp-content/uploads/' ), null === $r ? 'brak' : ( is_wp_error( $r ) ? 'błąd' : (string) wp_remote_retrieve_response_code( $r ) ), false === $jpg ? 'brak' : $jpg['mime'] . ' ' . $jpg[0] . ' px' );
	printf( "historia: dzien=%d znacznik_zdjecia=%d skrot_doslownie=%d\n", (int) str_contains( $hist, $kiedy ), (int) str_contains( $hist, '[zdjęcie oddziału]' ), (int) str_contains( $hist, '{zdjecie_oddzialu}' ) );
} elseif ( 'cleanup' === $stage ) {
	$k = get_option( $kopia, null );
	if ( is_array( $k ) ) {
		$k['bylo'] ? update_option( $opcja, $k['wartosc'], false ) : delete_option( $opcja );
	}
	delete_option( $kopia );
	printf( "sposoby: %s, kopia testu: %s\n", is_array( $k ) && get_option( $opcja, null ) == $k['wartosc'] ? 'jak przed testem' : 'INNE NIŻ PRZED TESTEM', null === get_option( $kopia, null ) ? 'usunięta' : 'ZOSTAŁA' );
} else {
	echo 'użycie: zapamietaj | mail <id> | cleanup' . PHP_EOL;
}
