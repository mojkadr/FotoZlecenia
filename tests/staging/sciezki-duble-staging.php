<?php
/**
 * Staging `foto.` — 2.17.0: foldery na NAS-ie w FotoPanelu i duble zamówień (E2E: tests/e2e/sciezki-duble.e2e.js).
 *   wp eval-file ~/sciezki-duble-staging.php prepare → automat dubli wyłączony (poprzednia wartość w kopii), świeże
 *                                                     zamówienia testu; wypisuje IDS=… dla testu w przeglądarce
 *   wp eval-file ~/sciezki-duble-staging.php stan    → foldery (opcja własna, FotoPanel, obowiązujące), automat dubli,
 *                                                     status i notatki [PJO] każdego zamówienia testu
 *   wp eval-file ~/sciezki-duble-staging.php cleanup → zamówienia testu (na stałe), rekord paczki TEST217, automat z kopii
 * Zamówienia testu (pozycje identyczne, o ile nie napisano inaczej):
 *   klient „Dubelski”:   P (oczekujące — test je opłaca), A (wstrzymane), B (oczekujące), C (wstrzymane, inna ilość),
 *                        E (wstrzymane, już w paczce druku TEST217)
 *   klient „Innowski”:   D (wstrzymane) — inny klient, te same pozycje
 *   klient „Wylaczony”:  W1 (oczekujące — test opłaca je przy WYŁĄCZONYM automacie), W2 (wstrzymane)
 *   klient „Nowokomplet”: N1 (opłacone godzinę temu), N2 (wstrzymane, założone teraz = drugi komplet, nie dubel)
 * Pozycje wskazują ukryty produkt testu (zwykły, niewirtualny): tylko wtedy WooCommerce zapisuje datę wpłaty przy
 * przejściu na „w trakcie realizacji” — tak jak w prawdziwym sklepie. Bez produktu data powstaje dopiero przy „zakończone”.
 * Zamówienia zakłada samym WooCommerce, więc `prepare` działa też na 2.16.0 — próba na niej jest kontrolą negatywną.
 * Ścieżek skrypt nie zmienia (robi to test w przeglądarce i sam je przywraca). Poza `foto.` nic nie robi.
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage  = (string) ( $args[0] ?? '' );
$prev   = 'fz_e2e_217_prev';
$spis   = 'fz_e2e_217_ids';
$paczka = 'TEST217';
$auto   = 'fotozlecenia_duble_auto';
$towar  = 'fz_e2e_217_produkt';
$ludzie = array(
	'dubel' => array( 'Dubelski', 'fz217-dubel@example.invalid' ),
	'inny'  => array( 'Innowski', 'fz217-inny@example.invalid' ),
	'wyl'   => array( 'Wylaczony', 'fz217-wyl@example.invalid' ),
	'nowy'  => array( 'Nowokomplet', 'fz217-nowy@example.invalid' ),
);
$pokaz  = static fn ( $v ): string => false === $v ? '(brak)' : (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

if ( false === strpos( (string) home_url(), 'foto.margol.xce.pl' ) ) {
	echo 'BŁĄD: to nie jest staging foto. — skrypt nic nie robi.' . PHP_EOL;
	return;
}

$foldery = static function () use ( $pokaz, $auto ): void {
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	printf( "wersja=%s | foldery w FotoPanelu: %s\n", defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-', class_exists( 'FotoZlecenia_Sciezki' ) ? ( FotoZlecenia_Sciezki::z_fotopanelu() ? 'tak' : 'nie' ) : '(wersja bez tej funkcji)' );
	printf( "opcja własna: magazyn=%s raw=%s druk=%s\n", $pokaz( $fz['source_path'] ?? false ), $pokaz( $fz['raw_path'] ?? false ), $pokaz( $fz['print_build_path'] ?? false ) );
	printf( "FotoPanel: sesje=%s | fz_raw=%s | fz_druk=%s | przeniesione=%s\n", $pokaz( get_option( 'fotopanel_sessions_folder' ) ), $pokaz( get_option( 'fotozlecenia_nas_raw' ) ), $pokaz( get_option( 'fotozlecenia_nas_druk' ) ), $pokaz( get_option( 'fotozlecenia_sciezki_w_fotopanelu' ) ) );
	if ( class_exists( 'FotoZlecenia_Sciezki' ) ) {
		printf( "obowiązuje: %s\n", $pokaz( FotoZlecenia_Sciezki::odczyt() ) );
	}
	printf( "automat dubli: %s\n", $pokaz( get_option( $auto ) ) );
};

$usun = static function () use ( $spis, $wpdb, $paczka, $towar ): int {
	$n = 0;
	foreach ( (array) get_option( $spis, array() ) as $id ) {
		$o = wc_get_order( (int) $id );
		if ( $o ) {
			$o->delete( true );
			++$n;
		}
	}
	delete_option( $spis );
	wp_delete_post( (int) get_option( $towar, 0 ), true );
	delete_option( $towar );
	$wpdb->delete( $wpdb->prefix . 'fotozlecenia_print_batches', array( 'number' => $paczka ) );
	return $n;
};

/** Zamówienie testu: [nazwa, format, ile] na pozycję; `$wiek` = ile sekund temu powstało. */
$nowe = static function ( string $kto, string $status, int $ile_pierwszej = 2, int $wiek = 0 ) use ( $ludzie, $towar ): int {
	if ( ! wc_get_product( (int) get_option( $towar, 0 ) ) ) {
		$p = new WC_Product_Simple();
		$p->set_name( 'FZ217 produkt testu' );
		$p->set_status( 'private' );
		$p->set_catalog_visibility( 'hidden' );
		$p->set_regular_price( '10' );
		update_option( $towar, $p->save(), false );
	}
	$o = wc_create_order( array( 'status' => 'pending', 'created_via' => 'fz217-test' ) );
	$o->set_billing_first_name( 'Test' );
	$o->set_billing_last_name( $ludzie[ $kto ][0] );
	$o->set_billing_email( $ludzie[ $kto ][1] );
	foreach ( array( array( 'FZ217_IMG_0412', '15x23', $ile_pierwszej ), array( 'FZ217_IMG_0500', '10x15', 1 ) ) as $p ) {
		$item = new WC_Order_Item_Product();
		$item->set_product_id( (int) get_option( $towar, 0 ) );
		$item->set_name( $p[0] );
		$item->set_quantity( $p[2] );
		$item->add_meta_data( 'Wydruk odbitki', $p[1] );
		$o->add_item( $item );
	}
	if ( $wiek > 0 ) {
		$o->set_date_created( time() - $wiek );
	}
	$o->save();
	if ( 'pending' !== $status ) {
		$o->set_status( $status );
		$o->save();
	}
	return (int) $o->get_id();
};

if ( 'prepare' === $stage ) {
	if ( ! has_filter( 'pre_wp_mail' ) ) {
		echo 'BŁĄD: brak blokady maili stagingu (mk-staging.php) — przerywam.' . PHP_EOL;
		return;
	}
	add_option( $prev, array( 'auto' => get_option( $auto ) ), '', false ); // Powtórka `prepare` nie nadpisuje kopii oryginału.
	update_option( $auto, '0' );
	printf( "usunięte poprzednie zamówienia testu: %d\n", $usun() );
	$ids = array(
		'P'  => $nowe( 'dubel', 'pending' ),
		'A'  => $nowe( 'dubel', 'on-hold' ),
		'B'  => $nowe( 'dubel', 'pending' ),
		'C'  => $nowe( 'dubel', 'on-hold', 3 ),
		'E'  => $nowe( 'dubel', 'on-hold' ),
		'D'  => $nowe( 'inny', 'on-hold' ),
		'W1' => $nowe( 'wyl', 'pending' ),
		'W2' => $nowe( 'wyl', 'on-hold' ),
		'N1' => $nowe( 'nowy', 'processing', 2, 7200 ),
		'N2' => $nowe( 'nowy', 'on-hold' ),
	);
	update_option( $spis, $ids, false );
	$n1 = wc_get_order( $ids['N1'] );
	$n1->set_date_paid( time() - 3600 ); // Wpłata godzinę temu: N2 (założone teraz) powstało po niej.
	$n1->save();
	FotoZlecenia_Print_Batch::append_record( $paczka, array( $ids['E'] ), 0, '/MójKadr/_Testy/TEST druk/' . $paczka );
	delete_transient( 'fotozlecenia_duble_zalegle' );
	delete_transient( 'fotozlecenia_dup_clusters' );
	$foldery();
	echo 'IDS=' . implode( ',', array_map( static fn ( $k, $v ) => $k . '=' . $v, array_keys( $ids ), $ids ) ) . PHP_EOL;
	return;
}

if ( 'stan' === $stage ) {
	$foldery();
	foreach ( (array) get_option( $spis, array() ) as $etykieta => $id ) {
		$o = wc_get_order( (int) $id );
		if ( ! $o ) {
			printf( "%-2s #%d: NIE MA\n", $etykieta, $id );
			continue;
		}
		$notatki = array_values( array_filter( array_map( static fn ( $n ) => (string) $n->content, wc_get_order_notes( array( 'order_id' => (int) $id, 'limit' => 20 ) ) ), static fn ( $t ) => 0 === strpos( $t, '[PJO] ' ) && false !== stripos( $t, 'dub' ) ) );
		printf( "%-2s #%d: %s | wpłata: %s | notatki o dublach: %d%s\n", $etykieta, $id, $o->get_status(), $o->get_date_paid() ? 'tak' : 'nie', count( $notatki ), empty( $notatki ) ? '' : ' — ' . implode( ' ‖ ', array_map( static fn ( $t ) => mb_substr( $t, 0, 95 ), $notatki ) ) );
	}
	printf( "rekord paczki %s: %s\n", $paczka, $pokaz( $wpdb->get_var( $wpdb->prepare( "SELECT order_ids FROM {$wpdb->prefix}fotozlecenia_print_batches WHERE number = %s", $paczka ) ) ?? false ) );
	// Kosz ma być cichy: w dzienniku maili stagingu nie może być wiadomości do klientów testu o usunięciu ani anulowaniu.
	$dziennik = dirname( ABSPATH ) . '/staging-maile.log';
	$maile    = array_values( array_filter( is_readable( $dziennik ) ? (array) file( $dziennik, FILE_IGNORE_NEW_LINES ) : array(), static fn ( $l ) => false !== strpos( (string) $l, 'fz217-' ) ) );
	printf( "dziennik maili stagingu: %s | wiadomości do klientów testu: %d\n", is_readable( $dziennik ) ? 'jest' : 'BRAK PLIKU', count( $maile ) );
	$tematy = array_count_values( array_map( static fn ( $l ) => (string) ( json_decode( (string) $l, true )['temat'] ?? '(nieczytelna linia)' ), $maile ) );
	foreach ( $tematy as $temat => $ile ) {
		printf( "  %d× %s\n", $ile, $temat );
	}
	return;
}

if ( 'cleanup' === $stage ) {
	printf( "usunięte zamówienia testu: %d\n", $usun() );
	$kopia = get_option( $prev );
	if ( is_array( $kopia ) ) {
		if ( false === $kopia['auto'] ) {
			delete_option( $auto );
		} else {
			update_option( $auto, $kopia['auto'] );
		}
		delete_option( $prev );
	}
	delete_transient( 'fotozlecenia_duble_zalegle' );
	delete_transient( 'fotozlecenia_dup_clusters' );
	$foldery();
	return;
}

echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
