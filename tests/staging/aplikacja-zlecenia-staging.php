<?php
/**
 * Staging `foto.` — dane i dowód z bazy do tests/e2e/aplikacja-zlecenia.e2e.js (aplikacja 2.14.0: pakowanie
 * i wiadomości). Zamówienie testowe zakłada wcześniej pakowanie-staging.php prepare (sesja „TEST PAKOWANIE E2E”,
 * odbitki 2 + 1, JPG, pudełko); ten skrypt:
 *   wp eval-file ~/aplikacja-zlecenia-staging.php oplac <id zamówienia sprzedaży>
 *        → zamówienie opłacone, w historii wiadomość ze sklepu i nieprzeczytana odpowiedź klienta, blokada maili
 *          strony na czas testu (mu-plugin: treść do pliku w prywatnym magazynie rdzenia, poczta „przyjmuje”)
 *   wp eval-file ~/aplikacja-zlecenia-staging.php stan <id>
 *        → wiadomości zamówienia (ile, od kogo, ile nieprzeczytanych) i mail wysłany z telefonu (temat, treść)
 *   wp eval-file ~/aplikacja-zlecenia-staging.php cleanup <id>
 *        → historia zamówienia, blokada maili, log, urządzenia testowe („iPhone E2E”)
 * Adresy @example.com. Bez declare(strict_types) — eval-file.
 */

global $wpdb;
$stage = (string) ( $args[0] ?? '' );
$id    = (int) ( $args[1] ?? 0 );
$email = 'fz-e2e-pakowanie@example.com';
$mu    = WPMU_PLUGIN_DIR . '/fz-e2e-aplikacja-maile.php';
$log   = rtrim( FotoPanel\Storage\base_dir(), '/' ) . '/fz-e2e-aplikacja-maile.log';
$wiad  = FotoZlecenia_Wiadomosci::tabela();

if ( 'oplac' === $stage && $id > 0 ) {
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( $mu, "<?php\n// TYMCZASOWE — test E2E aplikacji FotoZleceń 2.14.0; kasuje `aplikacja-zlecenia-staging.php cleanup`.\nadd_filter( 'pre_wp_mail', static function ( \$wynik, \$atts ) {\n\tfile_put_contents( " . var_export( $log, true ) . ", wp_json_encode( array( 'to' => \$atts['to'], 'subject' => \$atts['subject'], 'message' => \$atts['message'] ) ) . \"\\n\", FILE_APPEND | LOCK_EX );\n\treturn true;\n}, 10, 2 );\n" );
	$teraz = time();
	$wpdb->update( FotoWybor\Sprzedaz\Db\table( 'sale_orders' ), array( 'status' => 'paid', 'paid_at' => gmdate( 'Y-m-d H:i:s', $teraz - 3 * HOUR_IN_SECONDS ) ), array( 'id' => $id ) );
	$z     = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
	$numer = is_array( $z ) && $z ? (string) $z[0]['numer'] : '';
	$wpdb->delete( $wiad, array( 'galeria_id' => $id ) );
	FotoZlecenia_Realizacja::zapomnij( array( $id ) );
	if ( is_file( $log ) ) {
		unlink( $log );
	}
	$wpdb->insert( $wiad, array( 'galeria_id' => $id, 'numer' => $numer, 'email' => $email, 'tresc' => "Dzień dobry,\n\nzamówienie jest w przygotowaniu.", 'autor' => get_current_user_id(), 'wyslano' => gmdate( 'Y-m-d H:i:s', $teraz - 2 * HOUR_IN_SECONDS ), 'ok' => 1 ) );
	$wpdb->insert( $wiad, array( 'galeria_id' => $id, 'numer' => $numer, 'email' => $email, 'tresc' => 'Dziękuję! Czy mogę jeszcze dopisać jedną odbitkę?', 'autor' => 0, 'wyslano' => gmdate( 'Y-m-d H:i:s', $teraz - HOUR_IN_SECONDS ), 'ok' => 1, 'od_klienta' => 1, 'nowa' => 1, 'message_id' => '<fz-e2e-aplikacja-' . $id . '@example.com>' ) );
	printf( "status=%s numer=%s wiadomosci=%d nowe=%d blokada_maili=%d wersja=%s trasy=%d\n", is_array( $z ) && $z ? $z[0]['status'] : 'brak', $numer, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wiad} WHERE galeria_id = %d", $id ) ), (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wiad} WHERE galeria_id = %d AND nowa = 1", $id ) ), (int) is_file( $mu ), FOTOZLECENIA_VERSION, count( array_filter( array_keys( rest_get_server()->get_routes() ), static fn ( $r ) => 1 === preg_match( '#^/fotozlecenia/v1/app/(pakowanie|wiadomosci)#', $r ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
} elseif ( 'stan' === $stage && $id > 0 ) {
	$w = (array) $wpdb->get_results( $wpdb->prepare( "SELECT od_klienta, nowa, ok, autor, tresc FROM {$wiad} WHERE galeria_id = %d ORDER BY id", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$z = end( $w );
	printf( "wiadomosci=%d od_klienta=%d nieprzeczytane=%d ostatnia: od_sklepu=%d przyjeta=%d autor_ustawiony=%d tresc=%s\n", count( $w ), count( array_filter( $w, static fn ( $r ) => '1' === (string) $r['od_klienta'] ) ), count( array_filter( $w, static fn ( $r ) => '1' === (string) $r['nowa'] ) ), (int) ( '0' === (string) $z['od_klienta'] ), (int) $z['ok'], (int) ( (int) $z['autor'] > 0 ), wp_json_encode( (string) $z['tresc'], JSON_UNESCAPED_UNICODE ) );
	$maile = array_map( static fn ( $l ) => (array) json_decode( $l, true ), is_file( $log ) ? file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() );
	$m     = (array) end( $maile );
	$z_tel = array_values( array_filter( $maile, static fn ( $x ) => str_contains( (string) ( $x['message'] ?? '' ), 'Test z telefonu' ) ) );
	$t     = (array) end( $z_tel );
	printf( "maile=%d z_telefonu: do_klienta_testowego=%d temat=%s tresc_bez_html_z_formularza=%d tresc_w_mailu=%d\n", count( $maile ), (int) in_array( $email, (array) ( $t['to'] ?? array() ), true ), wp_json_encode( (string) ( $t['subject'] ?? '' ), JSON_UNESCAPED_UNICODE ), (int) ! str_contains( (string) ( $t['message'] ?? '' ), '<b>5' ), (int) str_contains( (string) ( $t['message'] ?? '' ), 'Test z telefonu &lt;b&gt;5 &lt; 6&lt;/b&gt; ąęł' ) );
	printf( "realizacja: status=%s wiadomosc_o_realizacji_w_historii=%d mail_o_realizacji=%d\n", FotoZlecenia_Realizacja::statusy( array( $id ) )[ $id ] ?? '(wyliczony)', count( array_filter( $w, static fn ( $r ) => str_contains( (string) $r['tresc'], 'zostało zrealizowane' ) ) ), count( array_filter( $maile, static fn ( $x ) => str_contains( (string) ( $x['message'] ?? '' ), 'zostało zrealizowane' ) ) ) );
} elseif ( 'cleanup' === $stage ) {
	$wpdb->delete( $wiad, array( 'galeria_id' => $id ) );
	FotoZlecenia_Realizacja::zapomnij( array( $id ) );
	foreach ( array( $mu, $log ) as $plik ) {
		if ( is_file( $plik ) ) {
			unlink( $plik );
		}
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . FotoZlecenia_Aplikacja_Urzadzenia::tabela() . ' WHERE nazwa = %s', 'iPhone E2E' ) );
	printf( "wiadomosci=%d blokada_maili=%d log=%d urzadzenia_testowe=%d\n", (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wiad} WHERE galeria_id = %d", $id ) ), (int) is_file( $mu ), (int) is_file( $log ), (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoZlecenia_Aplikacja_Urzadzenia::tabela() . ' WHERE nazwa = %s', 'iPhone E2E' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
} else {
	echo 'użycie: oplac <id> | stan <id> | cleanup <id>' . PHP_EOL;
}
