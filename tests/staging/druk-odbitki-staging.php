<?php
/**
 * Staging `foto.` — 2.19.0: do druku tylko zamówienia z odbitkami (E2E: tests/e2e/druk-odbitki.e2e.js). NAS jest wspólny
 * z produkcją — test pisze wyłącznie pod `/MójKadr/_Testy`:
 *   wp eval-file ~/druk-odbitki-staging.php prepare → magazyn = `TEST sesja`, folder RAW-ów = `TEST raw`, folder druku =
 *                                                    `TEST druk` (poprzednie ustawienia w kopii), spis magazynu, sesja
 *                                                    „TEST DRUK ODBITKI” i cztery zamówienia: ODB (z galerii, opłacone:
 *                                                    odbitka 15×23 + JPG), JPG (z galerii, opłacone: same JPG), CZEKA
 *                                                    (z galerii, nieopłacone: odbitka) i RAW (spoza sklepu: 2 pliki RAW).
 *                                                    2.19.1: piąte, STARY (spoza sklepu: odbitka 15×23), ma już numer
 *                                                    wydruku E2EFZ2191 — jak zamówienie wysłane w poprzedniej paczce.
 *                                                    Wypisuje <NAZWA>_ID i <NAZWA>_NUMER każdego.
 *   wp eval-file ~/druk-odbitki-staging.php stan    → numer wydruku każdego zamówienia, rekordy paczek, pliki paczek na NAS-ie
 *   wp eval-file ~/druk-odbitki-staging.php cleanup → foldery i rekordy paczek testu, znaczniki „w paczce”, zamówienia,
 *                                                    sesja, ustawienia z kopii
 * Zamówienia zakłada bez kodu FotoZleceń, więc `prepare` działa na starszej wersji — próba na niej to kontrola negatywna.
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage   = (string) ( $args[0] ?? '' );
$nazwa   = 'TEST DRUK ODBITKI — sesja 2026';
$magazyn = '/MójKadr/_Testy/TEST sesja';
$surowe  = '/MójKadr/_Testy/TEST raw';
$druk    = '/MójKadr/_Testy/TEST druk';
$prev    = 'fz_e2e_odbitki_prev';
$stary_nr = 'E2EFZ2191'; // 2.19.1: numer wydruku „poprzedniej paczki” zamówienia STARY (paczki o tym numerze nie ma).
$klucz   = 'fz_e2e_odbitki_ids';
$tab     = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$teraz   = gmdate( 'Y-m-d H:i:s' );
$paczka_woo = static fn ( int $id ): string => (string) $wpdb->get_var( $wpdb->prepare( "SELECT print_batch FROM {$wpdb->prefix}fotozlecenia_order_meta WHERE order_id = %d", $id ) );
/** Pliki pod folderem na NAS-ie, ścieżki względne (najwyżej 4 poziomy). */
$pliki_pod = static function ( $nas, string $dir, string $prefiks = '', int $poziom = 0 ) use ( &$pliki_pod ): array {
	$lista = $nas->list_directory( $dir );
	$out   = array();
	foreach ( is_wp_error( $lista ) ? array() : $lista as $wpis ) {
		$nazwa = (string) $wpis['name'];
		if ( empty( $wpis['is_folder'] ) ) {
			$out[] = $prefiks . $nazwa;
		} elseif ( $poziom < 4 ) {
			$out = array_merge( $out, $pliki_pod( $nas, $dir . '/' . $nazwa, $prefiks . $nazwa . '/', $poziom + 1 ) );
		}
	}
	return $out;
};

if ( false === strpos( (string) home_url(), 'foto.margol.xce.pl' ) ) {
	echo 'BŁĄD: to nie jest staging foto. — skrypt nic nie robi.' . PHP_EOL;
	return;
}

if ( 'prepare' === $stage ) {
	if ( ! has_filter( 'pre_wp_mail' ) ) {
		echo 'BŁĄD: brak blokady maili stagingu (mk-staging.php) — przerywam.' . PHP_EOL;
		return;
	}
	if ( is_array( get_option( $klucz ) ) ) {
		echo 'BŁĄD: dane poprzedniego przebiegu — najpierw cleanup.' . PHP_EOL;
		return;
	}
	add_option( $prev, array( 'fz' => (array) get_option( 'fotozlecenia_settings_qnap', array() ), 'fp' => array( 'fotopanel_sessions_folder' => get_option( 'fotopanel_sessions_folder' ), 'fotozlecenia_nas_raw' => get_option( 'fotozlecenia_nas_raw' ), 'fotozlecenia_nas_druk' => get_option( 'fotozlecenia_nas_druk' ) ) ), '', false );
	update_option( 'fotozlecenia_settings_qnap', array( 'source_path' => $magazyn, 'raw_path' => $surowe, 'print_build_path' => $druk ) + (array) get_option( 'fotozlecenia_settings_qnap', array() ) );
	if ( class_exists( 'FotoZlecenia_Sciezki' ) && FotoZlecenia_Sciezki::z_fotopanelu() ) {
		FotoZlecenia_Sciezki::ustaw( array( 'magazyn' => $magazyn, 'raw' => $surowe, 'druk' => $druk ) );
	}
	$qnap = new FotoZlecenia_QNAP_Client();
	echo 'spis magazynu: ' . ( $qnap->login() ? count( $qnap->index_source_files( $magazyn, true ) ) . ' nazw' : 'BŁĄD NAS ' . $qnap->last_error ) . PHP_EOL;
	$qnap->logout();

	$r = FotoWybor\Sprzedaz\create_session( $nazwa, $magazyn );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$g     = (int) $r['id'];
	$zosia = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE gallery_id = %d AND filename LIKE %s ORDER BY filename LIMIT 2', $g, 'Żłobek/Młodsza/Zosia K/%' ) ) );
	if ( count( $zosia ) < 2 ) {
		echo 'BŁĄD: w folderze testowym brak 2 zdjęć Zosi K' . PHP_EOL;
		return;
	}
	$dziecko = 'Żłobek/Młodsza/Zosia K';
	$galeria = static function ( array $linie, string $status, int $kasa_id ) use ( $wpdb, $tab, $g, $teraz, $dziecko ): int {
		$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => $g, 'code_id' => 0, 'status' => 'ordered', 'total' => 3500 * count( $linie ), 'created_at' => $teraz ) );
		$kosz = (int) $wpdb->insert_id;
		foreach ( $linie as $l ) {
			$wpdb->insert( $tab( 'basket_lines' ), array( 'basket_id' => $kosz, 'child' => $dziecko, 'item_id' => 0, 'kind' => $l[0], 'name' => $l[1], 'qty' => 1, 'first_price' => 3500, 'next_price' => 3500, 'amount' => 3500, 'photos' => wp_json_encode( array( $l[2] => 1 ) ) ) );
		}
		// Numer kasy fikcyjny: lista i paczka czytają tylko kontrakt zamówień FotoWyboru (jak lista-staging.php).
		$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => $kosz, 'gallery_id' => $g, 'kasa' => 'fc', 'kasa_order_id' => $kasa_id, 'status' => $status, 'paid_at' => 'paid' === $status ? $teraz : null, 'created_at' => $teraz ) );
		return (int) $wpdb->insert_id;
	};
	$ids = array(
		'sesja' => $g,
		'odb'   => $galeria( array( array( 'odbitka', 'Odbitka 15×23', $zosia[0] ), array( 'cyfrowa', 'JPG', $zosia[1] ) ), 'paid', 990301 ),
		'jpg'   => $galeria( array( array( 'cyfrowa', 'JPG', $zosia[0] ) ), 'paid', 990302 ),
		'czeka' => $galeria( array( array( 'odbitka', 'Odbitka 15×23', $zosia[1] ) ), 'pending', 990303 ),
	);
	// RAW — jak „Dodaj zamówienie spoza sklepu” → „Pliki RAW”: pozycje bez wydruku, plik RAW w ukrytym polu.
	$plik_raw = defined( 'FotoDostep\Woo\ITEM_FILE' ) ? constant( 'FotoDostep\Woo\ITEM_FILE' ) : '_fotodostep_plik';
	$raw      = wc_create_order( array( 'status' => 'processing', 'created_via' => 'pjo-manual' ) );
	$raw->set_billing_first_name( 'E2E' );
	$raw->set_billing_last_name( 'Raw-Fz219' );
	$raw->set_billing_email( 'fz219-raw@example.invalid' );
	foreach ( array( 'TEST_0001', 'TEST_0002' ) as $plik ) {
		$item = new WC_Order_Item_Product();
		$item->set_name( $plik );
		$item->set_quantity( 1 );
		$item->add_meta_data( 'Wersja elektroniczna', 'plik RAW (' . $plik . '.CR3)' );
		$item->add_meta_data( $plik_raw, $surowe . '/Sesja A/' . $plik . '.CR3' );
		$raw->add_item( $item );
	}
	$raw->set_total( 0 );
	$raw->update_meta_data( '_pjo_manual_order', 'yes' );
	$raw->update_meta_data( '_fz_rodzaj', 'raw' );
	$raw->save();
	$ids['raw'] = (int) $raw->get_id();
	// STARY (2.19.1) — spoza sklepu, odbitka zdjęcia z magazynu testu, z numerem wydruku jak po poprzedniej paczce.
	$plik_zosi = pathinfo( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT filename FROM ' . FotoPanel\Data\table( 'photos' ) . ' WHERE id = %d', $zosia[0] ) ), PATHINFO_FILENAME );
	$stary     = wc_create_order( array( 'status' => 'processing', 'created_via' => 'pjo-manual' ) );
	$stary->set_billing_first_name( 'E2E' );
	$stary->set_billing_last_name( 'Stary-Fz2191' );
	$stary->set_billing_email( 'fz2191-stary@example.invalid' );
	$item = new WC_Order_Item_Product();
	$item->set_name( $plik_zosi );
	$item->set_quantity( 1 );
	$item->add_meta_data( 'Wydruk odbitki', '15x23cm' );
	$stary->add_item( $item );
	$stary->set_total( 0 );
	$stary->update_meta_data( '_pjo_manual_order', 'yes' );
	$stary->update_meta_data( '_fz_rodzaj', 'prywatne' ); // Poza raportem księgowym i przychodem.
	$stary->save();
	$ids['stary'] = (int) $stary->get_id();
	$meta_tab     = $wpdb->prefix . 'fotozlecenia_order_meta';
	$jest         = $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$meta_tab} WHERE order_id = %d", $ids['stary'] ) );
	$jest ? $wpdb->update( $meta_tab, array( 'print_batch' => $stary_nr ), array( 'order_id' => $ids['stary'] ) ) : $wpdb->insert( $meta_tab, array( 'order_id' => $ids['stary'], 'print_batch' => $stary_nr ) );
	update_option( $klucz, $ids, false );

	$numery = array();
	foreach ( FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $ids['odb'], $ids['jpg'], $ids['czeka'] ), 'status' => 'all', 'limit' => 3 ) ) as $z ) {
		$numery[ (int) $z['id'] ] = (string) $z['numer'];
	}
	foreach ( array( 'odb', 'jpg', 'czeka' ) as $k ) {
		echo strtoupper( $k ) . '_ID=' . $ids[ $k ] . PHP_EOL . strtoupper( $k ) . '_NUMER=' . ( $numery[ $ids[ $k ] ] ?? '?' ) . PHP_EOL;
	}
	echo 'RAW_ID=' . $ids['raw'] . PHP_EOL . 'RAW_NUMER=' . $raw->get_order_number() . PHP_EOL;
	echo 'STARY_ID=' . $ids['stary'] . PHP_EOL . 'STARY_NUMER=' . $stary->get_order_number() . PHP_EOL . 'STARY numer wydruku: ' . $paczka_woo( $ids['stary'] ) . PHP_EOL . 'wersja FotoZleceń: ' . FOTOZLECENIA_VERSION . PHP_EOL;
} elseif ( 'stan' === $stage || 'cleanup' === $stage ) {
	$ids = get_option( $klucz );
	if ( ! is_array( $ids ) ) {
		echo 'brak danych testu' . PHP_EOL;
		return;
	}
	$mapa   = FotoZlecenia_Galerie_Druk::zbudowane();
	$numery = array(
		'odb'   => (string) ( $mapa[ $ids['odb'] ] ?? '' ),
		'jpg'   => (string) ( $mapa[ $ids['jpg'] ] ?? '' ),
		'czeka' => (string) ( $mapa[ $ids['czeka'] ] ?? '' ),
		'raw'   => $paczka_woo( $ids['raw'] ),
		'stary' => $paczka_woo( (int) ( $ids['stary'] ?? 0 ) ),
	);
	// Paczki testu: z numerów zamówień i z rekordów, w których są zamówienia testu (stara wersja zapisuje i RAW, i JPG).
	// Numer „poprzedniej paczki” STARY to nie paczka (nie ma rekordu ani folderu).
	$nasze  = array( 'G' . $ids['odb'], 'G' . $ids['jpg'], 'G' . $ids['czeka'], (string) $ids['raw'], (string) ( $ids['stary'] ?? '' ) );
	$paczki = array_fill_keys( array_diff( array_filter( $numery ), array( $stary_nr ) ), true );
	foreach ( $wpdb->get_results( "SELECT number, order_ids, file_count, qnap_path FROM {$wpdb->prefix}fotozlecenia_print_batches ORDER BY id DESC LIMIT 50", ARRAY_A ) as $p ) {
		if ( array_intersect( $nasze, explode( ',', (string) $p['order_ids'] ) ) ) {
			$paczki[ (string) $p['number'] ] = $p;
		}
	}
	$nas = FotoPanel\Qnap\client();
	if ( 'stan' === $stage ) {
		echo 'wersja FotoZleceń: ' . FOTOZLECENIA_VERSION . PHP_EOL;
		foreach ( $numery as $k => $nr ) {
			echo '  ' . strtoupper( $k ) . ': numer wydruku = ' . ( '' === $nr ? '(brak)' : $nr ) . PHP_EOL;
		}
		foreach ( $paczki as $nr => $p ) {
			$p     = is_array( $p ) ? $p : (array) FotoZlecenia_Print_Batch::get_by_number( $nr );
			$lista = is_wp_error( $nas ) ? $nas : $pliki_pod( $nas, $druk . '/' . $nr );
			echo '  paczka ' . $nr . ': zamówienia=' . ( $p['order_ids'] ?? '?' ) . ' plików=' . ( $p['file_count'] ?? '?' ) . PHP_EOL;
			echo '    na NAS-ie: ' . ( is_wp_error( $lista ) ? 'BŁĄD ' . $lista->get_error_message() : wp_json_encode( $lista, JSON_UNESCAPED_UNICODE ) ) . PHP_EOL;
		}
		echo '  paczek testu: ' . count( $paczki ) . PHP_EOL;
	} else {
		foreach ( array_keys( $paczki ) as $nr ) {
			$p     = (array) FotoZlecenia_Print_Batch::get_by_number( $nr );
			$cudze = array_diff( array_filter( explode( ',', (string) ( $p['order_ids'] ?? '' ) ) ), $nasze );
			if ( array() !== $cudze || 1 !== preg_match( '/^[0-9A-Za-zÀ-ž]+$/u', (string) $nr ) ) {
				echo 'paczka ' . $nr . ': ZOSTAWIONA (cudze zamówienia ' . wp_json_encode( array_values( $cudze ) ) . ')' . PHP_EOL;
				continue;
			}
			$usun = is_wp_error( $nas ) || ! $nas->exists( $druk . '/' . $nr ) ? true : $nas->delete_file( $druk, $nr );
			$wpdb->delete( $wpdb->prefix . 'fotozlecenia_print_batches', array( 'number' => $nr ) );
			echo 'paczka ' . $nr . ': folder ' . ( true === $usun ? 'usunięty' : 'ZOSTAŁ' ) . ', wpis usunięty' . PHP_EOL;
		}
		update_option( FotoZlecenia_Galerie_Druk::BUILT_OPTION, array_diff_key( $mapa, array_flip( array( $ids['odb'], $ids['jpg'], $ids['czeka'] ) ) ), false );
		foreach ( array( (int) $ids['raw'], (int) ( $ids['stary'] ?? 0 ) ) as $oid ) {
			$o = $oid ? wc_get_order( $oid ) : false;
			if ( $o ) {
				$o->delete( true );
			}
			$wpdb->delete( $wpdb->prefix . 'fotozlecenia_order_meta', array( 'order_id' => $oid ) );
		}
		FotoWybor\Sprzedaz\delete_session( (int) $ids['sesja'] );
		$kopia = get_option( $prev );
		if ( is_array( $kopia ) ) {
			update_option( 'fotozlecenia_settings_qnap', $kopia['fz'] );
			foreach ( $kopia['fp'] as $opcja => $wartosc ) {
				false === $wartosc ? delete_option( $opcja ) : update_option( $opcja, $wartosc );
			}
			delete_option( $prev );
		}
		delete_option( $klucz );
		$sesja = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s', $nazwa ) );
		echo 'zamówienia RAW i STARY: ' . ( wc_get_order( $ids['raw'] ) || wc_get_order( (int) ( $ids['stary'] ?? 0 ) ) ? 'ZOSTAŁY' : 'usunięte' ) . ', sesja: ' . ( $sesja ? 'ZOSTAŁA' : 'usunięta' ) . ', kopia ustawień: ' . ( false === get_option( $prev ) ? 'przywrócona' : 'ZOSTAŁA' ) . PHP_EOL;
	}
	if ( ! is_wp_error( $nas ) ) {
		$nas->end_session();
	}
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
