<?php
/**
 * Staging `foto.` — 2.16.0: sprawdzenie plików przed budowaniem paczki, poprawianie zamówień spoza sklepu, klucz
 * jednorazowy „Dodaj” (E2E: tests/e2e/druk-edycja.e2e.js). NAS jest wspólny z produkcją — wyłącznie `/MójKadr/_Testy`:
 *   wp eval-file ~/druk-edycja-staging.php prepare → magazyn = `TEST sesja`, folder RAW-ów = `TEST raw`, folder druku =
 *                                                   `TEST druk` (poprzednie ustawienia w kopii); spis magazynu zbudowany
 *                                                   i postarzony o 2 godziny; dwa zamówienia spoza sklepu: BRAK (jedno
 *                                                   zdjęcie z magazynu + pozycja „999_Nie Ma”) i RAW (2 pliki, znacznik
 *                                                   nadanego dostępu) oraz SKLEP — zamówienie bez znacznika „spoza
 *                                                   sklepu” (poprawka ma go nie tknąć). Wypisuje BRAK_ID, RAW_ID, SKLEP_ID.
 *   wp eval-file ~/druk-edycja-staging.php stan    → zamówienia testu (pozycje z id, paczka druku), folder druku na NAS-ie,
 *                                                   klucze jednorazowe w bazie, wiek spisu magazynu
 *   wp eval-file ~/druk-edycja-staging.php cleanup → foldery paczek zbudowanych przez test, ich wpisy, zamówienia,
 *                                                   klucze, ustawienia z kopii
 * Zamówienia zakłada samym WooCommerce (nie kodem wtyczki), więc `prepare` działa też na starszej wersji — próba na
 * niej jest kontrolą negatywną testu. Poza `foto.` skrypt nic nie robi. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage   = (string) ( $args[0] ?? '' );
$prev    = 'fz_e2e_druk_prev';
$magazyn = '/MójKadr/_Testy/TEST sesja';
$surowe  = '/MójKadr/_Testy/TEST raw';
$druk    = '/MójKadr/_Testy/TEST druk';
$zdjecia = $magazyn . '/Żłobek/Młodsza/Zosia K';
$adresy  = array( 'zwykle' => 'fz216-zwykle@example.invalid', 'brak' => 'fz216-brak@example.invalid', 'raw' => 'fz216-raw@example.invalid', 'sklep' => 'fz216-sklep@example.invalid' );
$json    = static fn ( $v ): string => (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

if ( false === strpos( (string) home_url(), 'foto.margol.xce.pl' ) ) {
	echo 'BŁĄD: to nie jest staging foto. — skrypt nic nie robi.' . PHP_EOL;
	return;
}
$zamowienia = static function ( string $adres ): array {
	return (array) wc_get_orders( array( 'billing_email' => $adres, 'limit' => -1, 'status' => array_keys( wc_get_order_statuses() ), 'orderby' => 'ID', 'order' => 'DESC' ) );
};
$paczka = static function ( int $id ) use ( $wpdb ): string {
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT print_batch FROM {$wpdb->prefix}fotozlecenia_order_meta WHERE order_id = %d", $id ) );
};
/** Plik spisu magazynu (metoda prywatna klienta QNAP — test tylko czyta i postarza plik). */
$plik_spisu = static function () use ( $magazyn ): string {
	$metoda = new ReflectionMethod( 'FotoZlecenia_QNAP_Client', 'index_cache_file' );
	$metoda->setAccessible( true );
	return (string) $metoda->invoke( new FotoZlecenia_QNAP_Client(), $magazyn );
};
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

if ( 'prepare' === $stage ) {
	if ( ! has_filter( 'pre_wp_mail' ) ) {
		echo 'BŁĄD: brak blokady maili stagingu (mk-staging.php) — przerywam.' . PHP_EOL;
		return;
	}
	if ( ! defined( 'FotoDostep\Woo\ITEM_FILE' ) ) {
		echo 'BŁĄD: FotoDostęp bez pliku wskazanego przy pozycji (potrzebny 0.3.6) — przerywam.' . PHP_EOL;
		return;
	}
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	add_option( $prev, array( 'fz' => $fz ), '', false ); // Powtórka `prepare` nie nadpisuje kopii oryginału.
	update_option( 'fotozlecenia_settings_qnap', array( 'source_path' => $magazyn, 'raw_path' => $surowe, 'print_build_path' => $druk ) + $fz );
	// 2.17.0: z FotoPanelem foldery czyta się z jego ekranu — test ustawia je tam i osobno zapamiętuje poprzednie.
	if ( class_exists( 'FotoZlecenia_Sciezki' ) && FotoZlecenia_Sciezki::z_fotopanelu() ) {
		add_option( $prev . '_fp', array( 'fotopanel_sessions_folder' => get_option( 'fotopanel_sessions_folder' ), 'fotozlecenia_nas_raw' => get_option( 'fotozlecenia_nas_raw' ), 'fotozlecenia_nas_druk' => get_option( 'fotozlecenia_nas_druk' ) ), '', false );
		FotoZlecenia_Sciezki::ustaw( array( 'magazyn' => $magazyn, 'raw' => $surowe, 'druk' => $druk ) );
	}
	$qnap = new FotoZlecenia_QNAP_Client();
	if ( ! $qnap->login() ) {
		echo 'BŁĄD NAS: ' . $qnap->last_error . PHP_EOL;
		return;
	}
	$spis = $qnap->index_source_files( $magazyn, true );
	$qnap->logout();
	$plik = $plik_spisu();
	touch( $plik, time() - 2 * HOUR_IN_SECONDS );
	clearstatcache( true, $plik );
	echo 'spis magazynu: ' . count( $spis ) . ' nazw, plik sprzed ' . ( is_readable( $plik ) ? (string) ( time() - (int) filemtime( $plik ) ) : 'BRAK PLIKU' ) . ' s' . PHP_EOL;

	$nas   = FotoPanel\Qnap\client();
	$lista = is_wp_error( $nas ) ? $nas : $nas->list_directory( $zdjecia );
	if ( is_wp_error( $lista ) ) {
		echo 'BŁĄD NAS: ' . $lista->get_error_message() . PHP_EOL;
		return;
	}
	$nas->end_session();
	$nazwy = array();
	foreach ( $lista as $wpis ) {
		if ( empty( $wpis['is_folder'] ) && 1 === preg_match( '/\.jpe?g$/i', (string) $wpis['name'] ) ) {
			$nazwy[] = (string) preg_replace( '/\.[^.]+$/', '', (string) $wpis['name'] );
		}
	}
	sort( $nazwy );
	$formaty = array_values( FotoZlecenia_Folder_Builder::known_formats() );
	if ( count( $nazwy ) < 2 || count( $formaty ) < 2 ) {
		echo 'BŁĄD: za mało zdjęć Zosi K (' . count( $nazwy ) . ') albo formatów (' . count( $formaty ) . ') do testu.' . PHP_EOL;
		return;
	}
	$nowe = static function ( string $rodzaj, string $nazwisko, string $adres, array $pozycje ): WC_Order {
		// Jak wtyczka: najpierw puste zamówienie „W trakcie realizacji”, pozycje potem (automat wydania nic nie wysyła).
		$o = wc_create_order( array( 'status' => 'processing', 'created_via' => 'pjo-manual' ) );
		$o->set_billing_first_name( 'E2E' );
		$o->set_billing_last_name( $nazwisko );
		$o->set_billing_email( $adres );
		foreach ( $pozycje as $p ) {
			$item = new WC_Order_Item_Product();
			$item->set_name( $p['nazwa'] );
			$item->set_quantity( 1 );
			if ( isset( $p['sciezka'] ) ) {
				$item->add_meta_data( 'Wersja elektroniczna', 'plik RAW (' . substr( $p['sciezka'], (int) strrpos( $p['sciezka'], '/' ) + 1 ) . ')' );
				$item->add_meta_data( FotoDostep\Woo\ITEM_FILE, $p['sciezka'] );
			} else {
				$item->add_meta_data( 'Wydruk odbitki', $p['format'] );
			}
			$o->add_item( $item );
		}
		$o->set_total( 0 );
		$o->update_meta_data( '_pjo_manual_order', 'yes' );
		$o->update_meta_data( '_fz_rodzaj', $rodzaj );
		return $o;
	};
	$brak = $nowe( 'zwykle', 'Brak-Fz216', $adresy['brak'], array( array( 'nazwa' => $nazwy[0], 'format' => $formaty[0] ), array( 'nazwa' => '999_Nie Ma', 'format' => $formaty[0] ) ) );
	$brak->save();
	$raw = $nowe( 'raw', 'Raw-Fz216', $adresy['raw'], array( array( 'nazwa' => 'TEST_0001', 'sciezka' => $surowe . '/Sesja A/TEST_0001.CR3' ), array( 'nazwa' => 'TEST_0002', 'sciezka' => $surowe . '/Sesja A/TEST_0002.CR3' ) ) );
	// Znacznik „dostęp nadany” i folder klienta wpisane ręcznie (folderu nie ma na NAS-ie): test czyta samą uwagę po zapisie.
	$raw->update_meta_data( '_ada_access_granted', 'yes' );
	$raw->update_meta_data( '_ada_qnap_client_folder', '/MójKadr/_Testy/TEST wydanie/e2e-fz216-nie-istnieje' );
	$raw->save();
	$sklep = $nowe( 'zwykle', 'Sklep-Fz216', $adresy['sklep'], array( array( 'nazwa' => $nazwy[0], 'format' => $formaty[0] ) ) );
	$sklep->delete_meta_data( '_pjo_manual_order' ); // Jak zamówienie ze sklepu: bez znacznika.
	$sklep->delete_meta_data( '_fz_rodzaj' );
	$sklep->save();
	echo 'ZDJECIA=' . $json( array_slice( $nazwy, 0, 3 ) ) . PHP_EOL . 'FORMATY=' . $json( $formaty ) . PHP_EOL;
	echo 'BRAK_ID=' . $brak->get_id() . PHP_EOL . 'RAW_ID=' . $raw->get_id() . PHP_EOL . 'SKLEP_ID=' . $sklep->get_id() . PHP_EOL;
	echo 'wersja FotoZleceń: ' . FOTOZLECENIA_VERSION . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	echo 'ustawienia: magazyn=' . ( $fz['source_path'] ?? '' ) . ' | raw=' . ( $fz['raw_path'] ?? '' ) . ' | druk=' . ( $fz['print_build_path'] ?? '' ) . ' | wersja=' . FOTOZLECENIA_VERSION . PHP_EOL;
	$plik   = $plik_spisu();
	$paczki = array();
	echo 'spis magazynu: ' . ( is_readable( $plik ) ? 'sprzed ' . ( time() - (int) filemtime( $plik ) ) . ' s' : 'brak pliku' ) . PHP_EOL;
	foreach ( $adresy as $rodzaj => $adres ) {
		$lista = $zamowienia( $adres );
		echo PHP_EOL . '== ' . $rodzaj . ': zamówień ' . count( $lista ) . PHP_EOL;
		foreach ( $lista as $o ) {
			$id = (int) $o->get_id();
			$nr = $paczka( $id );
			$paczki[ $nr ] = true;
			echo '  #' . $id . ' status=' . $o->get_status() . ' suma=' . $o->get_total() . ' rodzaj=' . $o->get_meta( '_fz_rodzaj' ) . ' klient=' . $o->get_billing_first_name() . ' ' . $o->get_billing_last_name()
				. ' tel=' . $o->get_billing_phone() . ' uwagi=' . $json( $o->get_customer_note() ) . ' paczka=' . ( '' === $nr ? '(brak)' : $nr ) . PHP_EOL;
			foreach ( $o->get_items() as $item_id => $item ) {
				$meta = array();
				foreach ( $item->get_meta_data() as $m ) {
					$meta[ (string) $m->key ] = (string) $m->value;
				}
				echo '    pozycja ' . $item_id . ' „' . $item->get_name() . '” ×' . $item->get_quantity() . ' ' . $json( $meta ) . PHP_EOL;
			}
			foreach ( wc_get_order_notes( array( 'order_id' => $id, 'limit' => 6, 'orderby' => 'id', 'order' => 'ASC' ) ) as $n ) {
				echo '    notatka: ' . mb_substr( wp_strip_all_tags( (string) $n->content ), 0, 140 ) . PHP_EOL;
			}
		}
	}
	echo PHP_EOL . '== klucze jednorazowe w bazie: ' . (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'fz\\_klucz\\_dodania\\_%'" ) . PHP_EOL;
	echo '== folder druku na NAS-ie (' . $druk . ')' . PHP_EOL;
	$nas = FotoPanel\Qnap\client();
	if ( is_wp_error( $nas ) ) {
		echo '  BŁĄD NAS: ' . $nas->get_error_message() . PHP_EOL;
		return;
	}
	$lista = $nas->exists( $druk ) ? $nas->list_directory( $druk ) : array();
	echo '  podfoldery: ' . $json( is_wp_error( $lista ) ? 'BŁĄD ' . $lista->get_error_message() : array_column( $lista, 'name' ) ) . PHP_EOL;
	foreach ( array_keys( $paczki ) as $nr ) {
		if ( '' !== $nr ) {
			echo '  paczka ' . $nr . ': ' . $json( $pliki_pod( $nas, $druk . '/' . $nr ) ) . PHP_EOL;
		}
	}
	$nas->end_session();
} elseif ( 'cleanup' === $stage ) {
	$testowe = array();
	$paczki  = array();
	foreach ( $adresy as $adres ) {
		foreach ( $zamowienia( $adres ) as $o ) {
			$testowe[ (int) $o->get_id() ] = $o;
			$paczki[ $paczka( (int) $o->get_id() ) ] = true;
		}
	}
	unset( $paczki[''] );
	$nas = FotoPanel\Qnap\client();
	foreach ( array_keys( $paczki ) as $nr ) {
		// Folder paczki kasowany tylko wtedy, gdy paczka składa się wyłącznie z zamówień testu i leży w folderze testowym.
		$wpis  = $wpdb->get_row( $wpdb->prepare( "SELECT qnap_path, order_ids FROM {$wpdb->prefix}fotozlecenia_print_batches WHERE number = %s", $nr ), ARRAY_A );
		$cudze = array_diff( array_filter( array_map( 'intval', explode( ',', (string) ( $wpis['order_ids'] ?? '' ) ) ) ), array_keys( $testowe ) );
		if ( 1 !== preg_match( '/^[0-9A-Za-zÀ-ž]+$/u', (string) $nr ) || array() !== $cudze || is_wp_error( $nas ) ) {
			echo 'paczka ' . $nr . ': ZOSTAWIONA (cudze zamówienia: ' . $json( array_values( $cudze ) ) . ( is_wp_error( $nas ) ? ', NAS: ' . $nas->get_error_message() : '' ) . ')' . PHP_EOL;
			continue;
		}
		$skasowany = $nas->exists( $druk . '/' . $nr ) ? $nas->delete_file( $druk, $nr ) : true;
		$wpdb->delete( $wpdb->prefix . 'fotozlecenia_print_batches', array( 'number' => $nr ) );
		echo 'paczka ' . $nr . ': folder ' . ( true === $skasowany && ! $nas->exists( $druk . '/' . $nr ) ? 'usunięty' : 'ZOSTAŁ' . ( is_wp_error( $skasowany ) ? ' (' . $skasowany->get_error_message() . ')' : '' ) ) . ', wpis usunięty' . PHP_EOL;
	}
	if ( ! is_wp_error( $nas ) ) {
		$nas->end_session();
	}
	foreach ( $testowe as $id => $o ) {
		$o->delete( true );
		$wpdb->delete( $wpdb->prefix . 'fotozlecenia_order_meta', array( 'order_id' => $id ) );
		echo 'zamówienie #' . $id . ': ' . ( wc_get_order( $id ) ? 'ZOSTAŁO' : 'usunięte' ) . PHP_EOL;
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'fz\\_klucz\\_dodania\\_%'" );
	$kopia = get_option( $prev );
	if ( is_array( $kopia ) ) {
		update_option( 'fotozlecenia_settings_qnap', $kopia['fz'] );
		delete_option( $prev );
		foreach ( (array) get_option( $prev . '_fp', array() ) as $opcja => $wartosc ) {
			false === $wartosc ? delete_option( $opcja ) : update_option( $opcja, $wartosc );
		}
		delete_option( $prev . '_fp' );
	}
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	echo 'ustawienia po sprzątaniu: magazyn=' . ( $fz['source_path'] ?? '' ) . ' | raw=' . ( $fz['raw_path'] ?? '(brak)' ) . ' | druk=' . ( $fz['print_build_path'] ?? '(brak)' ) . ' | kopia=' . ( false === get_option( $prev ) ? 'usunięta' : 'ZOSTAŁA' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
