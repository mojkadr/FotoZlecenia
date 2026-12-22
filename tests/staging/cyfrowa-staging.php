<?php
/**
 * Staging `foto.` — wersja elektroniczna do zamówienia z wydrukiem (FotoZlecenia 2.27.0 + FotoDostęp 0.3.9, E2E:
 * tests/e2e/cyfrowa.e2e.js). Zamówienie zakłada pakowanie-staging.php prepare (odbitki dwóch zdjęć + JPG trzeciego),
 * opłaca je aplikacja-zlecenia-staging.php oplac (bez ogłaszania wpłaty, maile do pliku blokady); ten skrypt:
 *   wp eval-file ~/cyfrowa-staging.php dane         → ~/cyfrowa-dane.json z id i numerem zamówienia testu (dla E2E)
 *   wp eval-file ~/cyfrowa-staging.php stan <id>    → wydanie zamówienia (stan, zdjęcia, link), maile „w wersji cyfrowej”
 *                                                   z pliku blokady (ile, czy z linkiem wydania), pliki na NAS-ie
 *   wp eval-file ~/cyfrowa-staging.php cleanup <id> → link zdjęty z NAS-a, pliki wydania skasowane, wiersz wydania
 *                                                   zapomniany (resztę sprzątają cleanup obu skryptów wyżej)
 * Bez <id> bierze zamówienie zapisane przez pakowanie-staging.php prepare. Opakowanie: tests/staging/cyfrowa-e2e.sh.
 * Same liczby i tak/nie — bez adresów. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage = (string) ( $args[0] ?? '' );
$id    = (int) ( $args[1] ?? ( (array) get_option( 'fz_e2e_pakowanie_ids', array() ) )['sid'] ?? 0 );
$log   = rtrim( FotoPanel\Storage\base_dir(), '/' ) . '/fz-e2e-aplikacja-maile.log';
$tn    = static fn ( bool $b ): string => $b ? 'tak' : 'NIE';
$wyd   = $id > 0 ? FotoDostep\Wydanie\delivery( 'fotowybor', $id ) : null;

if ( 'dane' === $stage && $id > 0 ) {
	$z     = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'status' => 'all', 'limit' => 1 ) );
	$numer = is_array( $z ) && $z ? (string) $z[0]['numer'] : '';
	file_put_contents( getenv( 'HOME' ) . '/cyfrowa-dane.json', wp_json_encode( array( 'id' => $id, 'numer' => $numer ) ) );
	printf( "dane testu: id=%d numer=%s status=%s wydanie=%s\n", $id, $numer, is_array( $z ) && $z ? $z[0]['status'] : 'brak', null === $wyd ? 'brak' : $wyd['status'] );
} elseif ( 'stan' === $stage && $id > 0 ) {
	if ( null === $wyd ) {
		echo "wydanie: brak\n";
	} else {
		printf( "wydanie: stan=%s zdjęć=%d prób=%d błąd=%s link=%s termin=%s\n", $wyd['status'], count( (array) json_decode( (string) $wyd['photo_ids'], true ) ), (int) $wyd['attempts'], '' === (string) $wyd['error'] ? '-' : (string) $wyd['error'], $tn( '' !== (string) $wyd['share_url'] ), (string) $wyd['expires_at'] );
	}
	$maile = array();
	foreach ( is_file( $log ) ? (array) file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $linia ) {
		$m = json_decode( (string) $linia, true );
		if ( is_array( $m ) && str_contains( (string) $m['subject'], 'w wersji cyfrowej' ) ) {
			$maile[] = $m;
		}
	}
	$z_linkiem = null !== $wyd && '' !== (string) $wyd['share_url'] ? count( array_filter( $maile, static fn ( $m ) => str_contains( (string) $m['message'], (string) $wyd['share_url'] ) ) ) : 0;
	printf( "maile „w wersji cyfrowej”: %d (z linkiem wydania: %d)\n", count( $maile ), $z_linkiem );
	if ( null === $wyd || '' === (string) $wyd['folder'] ) {
		return;
	}
	$pliki  = $wpdb->get_col( 'SELECT filename FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE id IN (' . implode( ',', array_map( 'intval', (array) json_decode( (string) $wyd['photo_ids'], true ) ) ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- id przez intval.
	$client = FotoPanel\Qnap\client();
	if ( is_wp_error( $client ) ) {
		echo 'NAS: ' . $client->get_error_message() . "\n";
		return;
	}
	$sa = count( array_filter( $pliki, static fn ( $p ) => $client->exists( $wyd['folder'] . '/' . basename( (string) $p ) ) ) );
	$client->end_session();
	printf( "pliki w folderze wydania na NAS-ie: %d z %d (folder pod %s)\n", $sa, count( $pliki ), FotoDostep\Wydanie\cyfrowe_folder() );
} elseif ( 'cleanup' === $stage && $id > 0 ) {
	if ( null === $wyd ) {
		echo "wydania nie ma — nic do sprzątania\n";
		return;
	}
	FotoDostep\Wydanie\on_order_cancelled( 'fotowybor', $id ); // Zdejmuje link z NAS-a.
	$client = FotoPanel\Qnap\client();
	$skasowane = 0;
	if ( ! is_wp_error( $client ) && '' !== (string) $wyd['folder'] ) {
		foreach ( $wpdb->get_col( 'SELECT filename FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE id IN (' . implode( ',', array_map( 'intval', (array) json_decode( (string) $wyd['photo_ids'], true ) ) ) . ')' ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- id przez intval.
			$skasowane += (int) ( true === $client->delete_file( (string) $wyd['folder'], basename( (string) $p ) ) );
		}
		$client->end_session();
	}
	FotoDostep\Wydanie\on_orders_forgotten( 'fotowybor', array( $id ) );
	printf( "posprzątane: link zdjęty, plików skasowanych %d, wydanie %s (pusty folder %s zostaje na NAS-ie)\n", $skasowane, null === FotoDostep\Wydanie\delivery( 'fotowybor', $id ) ? 'zapomniane' : 'ZOSTAŁO', basename( (string) $wyd['folder'] ) );
} else {
	echo 'użycie: dane | stan [<id>] | cleanup [<id>] (bez zamówienia z pakowanie-staging.php prepare podaj <id>)' . PHP_EOL;
}
