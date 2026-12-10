<?php
/**
 * Staging `foto.` — zamówienie spoza sklepu: zwykłe, prywatne i pliki RAW (2.15.0, E2E: tests/e2e/zamowienie-reczne.e2e.js).
 * NAS jest wspólny z produkcją, więc test pracuje wyłącznie na folderach `/MójKadr/_Testy`:
 *   wp eval-file ~/zamowienie-reczne-staging.php prepare → magazyn zdjęć = `TEST sesja`, folder RAW-ów = `TEST raw`
 *                                                       (4 pliki RAW + 1 JPG w `Sesja A`), folder klientów FotoDostępu =
 *                                                       `TEST wydanie`, link ważny 1 dzień; poprzednie ustawienia w kopii
 *   wp eval-file ~/zamowienie-reczne-staging.php stan    → odczyt z bazy, z NAS-a i z dziennika maili: trzy zamówienia
 *                                                       (po adresie `fz215-…@example.invalid`), raport księgowy, folder
 *                                                       i pliki wydania RAW, mail do klienta
 *   wp eval-file ~/zamowienie-reczne-staging.php cleanup → folder wydania na NAS-ie, zamówienia, ustawienia z kopii
 * Maile na stagingu idą do pliku (mu-plugin `mk-staging.php`); bez niego `prepare` odmawia. Poza `foto.` skrypt nie rusza.
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

$stage   = (string) ( $args[0] ?? '' );
$prev    = 'fz_e2e_reczne_prev';
$magazyn = '/MójKadr/_Testy/TEST sesja';
$surowe  = '/MójKadr/_Testy/TEST raw';
$wydania = '/MójKadr/_Testy/TEST wydanie';
$adresy  = array( 'zwykle' => 'fz215-zwykle@example.invalid', 'prywatne' => 'fz215-prywatne@example.invalid', 'raw' => 'fz215-raw@example.invalid' );
$json    = static fn ( $v ): string => (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

if ( false === strpos( (string) home_url(), 'foto.margol.xce.pl' ) ) {
	echo 'BŁĄD: to nie jest staging foto. — skrypt nic nie robi.' . PHP_EOL;
	return;
}
$zamowienia = static function ( string $adres ): array {
	return (array) wc_get_orders( array( 'billing_email' => $adres, 'limit' => -1, 'status' => array_keys( wc_get_order_statuses() ), 'orderby' => 'ID', 'order' => 'DESC' ) );
};
/** Folder zamówienia w folderze wydań (nazwa kończy się albo zaczyna numerem zamówienia — zależnie od układu). */
$folder_zamowienia = static function ( $nas, int $id ) use ( $wydania ): string {
	$lista = $nas->list_directory( $wydania );
	foreach ( is_wp_error( $lista ) ? array() : $lista as $wpis ) {
		if ( ! empty( $wpis['is_folder'] ) && 1 === preg_match( '/(^|_)' . $id . '(_|$)/', (string) $wpis['name'] ) ) {
			return (string) $wpis['name'];
		}
	}
	return '';
};

if ( 'prepare' === $stage ) {
	if ( ! has_filter( 'pre_wp_mail' ) ) {
		echo 'BŁĄD: brak blokady maili stagingu (mk-staging.php) — przerywam.' . PHP_EOL;
		return;
	}
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	$fd = (array) get_option( 'fotodostep_woo', array() );
	add_option( $prev, array( 'fz' => $fz, 'fd' => $fd ), '', false ); // Powtórka `prepare` nie nadpisuje kopii oryginału.
	update_option( 'fotozlecenia_settings_qnap', array( 'source_path' => $magazyn, 'raw_path' => $surowe ) + $fz );
	// 2.17.0: z FotoPanelem foldery czyta się z jego ekranu — test ustawia je tam i osobno zapamiętuje poprzednie.
	if ( class_exists( 'FotoZlecenia_Sciezki' ) && FotoZlecenia_Sciezki::z_fotopanelu() ) {
		add_option( $prev . '_fp', array( 'fotopanel_sessions_folder' => get_option( 'fotopanel_sessions_folder' ), 'fotozlecenia_nas_raw' => get_option( 'fotozlecenia_nas_raw' ), 'fotozlecenia_nas_druk' => get_option( 'fotozlecenia_nas_druk' ) ), '', false );
		FotoZlecenia_Sciezki::ustaw( array( 'magazyn' => $magazyn, 'raw' => $surowe ) );
	}
	update_option( 'fotodostep_woo', array( 'clients_path' => $wydania, 'naming' => 'date_lastname_id', 'expire_days' => 1 ) + $fd );
	$nas = FotoPanel\Qnap\client();
	if ( is_wp_error( $nas ) ) {
		echo 'BŁĄD NAS: ' . $nas->get_error_message() . PHP_EOL;
		return;
	}
	$raw = $nas->list_directory( $surowe . '/Sesja A' );
	$nas->end_session();
	echo 'magazyn=' . $magazyn . PHP_EOL . 'raw=' . $surowe . PHP_EOL . 'wydania=' . $wydania . PHP_EOL;
	echo 'pliki w TEST raw/Sesja A: ' . ( is_wp_error( $raw ) ? 'BŁĄD ' . $raw->get_error_message() : $json( array_column( $raw, 'name' ) ) ) . PHP_EOL;
	echo 'FotoDostęp zna plik wskazany: ' . ( defined( 'FotoDostep\Woo\ITEM_FILE' ) ? 'tak' : 'NIE' ) . ' | wersje: FotoZlecenia ' . FOTOZLECENIA_VERSION . ', FotoDostęp ' . ( defined( 'FOTODOSTEP_VERSION' ) ? FOTODOSTEP_VERSION : 'brak' ) . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	$fd = FotoDostep\Woo\settings();
	echo 'ustawienia: magazyn=' . ( $fz['source_path'] ?? '' ) . ' | raw=' . ( $fz['raw_path'] ?? '' ) . ' | klienci=' . $fd['clients_path'] . ' | układ=' . $fd['naming'] . ' | dni=' . $fd['expire_days'] . PHP_EOL;
	$raport = array();
	foreach ( FotoZlecenia_Accounting_Table_Generator::get_instance()->get_woo_orders( wp_date( 'Y-m-01' ), wp_date( 'Y-m-d' ) ) as $w ) {
		$raport[] = (string) ( $w['order_number'] ?? '' );
	}
	$nas = FotoPanel\Qnap\client();
	foreach ( $adresy as $rodzaj => $adres ) {
		$lista = $zamowienia( $adres );
		echo PHP_EOL . '== ' . $rodzaj . ': zamówień ' . count( $lista ) . PHP_EOL;
		foreach ( $lista as $o ) {
			$id = (int) $o->get_id();
			echo '  #' . $id . ' status=' . $o->get_status() . ' suma=' . $o->get_total() . ' via=' . $o->get_created_via() . ' reczne=' . $o->get_meta( '_pjo_manual_order' ) . ' rodzaj=' . $o->get_meta( '_fz_rodzaj' )
				. ' klient=' . $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() . ' tel=' . $o->get_billing_phone() . ' w_raporcie=' . ( in_array( (string) $o->get_order_number(), $raport, true ) ? 'TAK' : 'nie' ) . PHP_EOL;
			foreach ( $o->get_items() as $item_id => $item ) {
				$meta = array();
				foreach ( $item->get_meta_data() as $m ) {
					$meta[ (string) $m->key ] = in_array( (string) $m->key, array( '_ada_access_url', '_ada_access_password' ), true ) ? ( '' === (string) $m->value ? '' : '(jest)' ) : (string) $m->value;
				}
				echo '    pozycja „' . $item->get_name() . '” ×' . $item->get_quantity() . ' ' . $json( $meta ) . PHP_EOL;
			}
			if ( 'raw' !== $rodzaj ) {
				continue;
			}
			echo '    dostęp=' . $o->get_meta( '_ada_access_granted' ) . ' link=' . ( '' === (string) $o->get_meta( '_ada_qnap_share_url' ) ? 'BRAK' : 'jest' ) . ' kod=' . ( '' === (string) $o->get_meta( '_ada_qnap_access_code' ) ? 'BRAK' : 'jest' )
				. ' wygasa=' . ( (int) $o->get_meta( '_ada_qnap_expires_at' ) > 0 ? wp_date( 'Y-m-d H:i', (int) $o->get_meta( '_ada_qnap_expires_at' ) ) : 'nigdy' ) . PHP_EOL;
			foreach ( wc_get_order_notes( array( 'order_id' => $id, 'limit' => 8, 'orderby' => 'id', 'order' => 'ASC' ) ) as $n ) {
				echo '    notatka: ' . mb_substr( preg_replace( '#https?://\S+#', '(link)', wp_strip_all_tags( (string) $n->content ) ), 0, 150 ) . PHP_EOL;
			}
			if ( is_wp_error( $nas ) ) {
				echo '    NAS: BŁĄD ' . $nas->get_error_message() . PHP_EOL;
				continue;
			}
			$folder = $folder_zamowienia( $nas, $id );
			$pliki  = '' === $folder ? array() : $nas->list_directory( $wydania . '/' . $folder );
			echo '    NAS: folder=' . ( '' === $folder ? 'BRAK' : $folder ) . ' pliki=' . ( is_wp_error( $pliki ) ? 'BŁĄD ' . $pliki->get_error_message() : $json( array_column( $pliki, 'name' ) ) ) . PHP_EOL;
		}
	}
	if ( ! is_wp_error( $nas ) ) {
		$nas->end_session();
	}
	echo PHP_EOL . '== maile (dziennik stagingu)' . PHP_EOL;
	$dziennik = dirname( ABSPATH ) . '/staging-maile.log';
	foreach ( is_readable( $dziennik ) ? (array) file( $dziennik, FILE_IGNORE_NEW_LINES ) : array() as $linia ) {
		if ( false !== strpos( (string) $linia, 'fz215-' ) ) {
			echo '  ' . $linia . PHP_EOL;
		}
	}
} elseif ( 'cleanup' === $stage ) {
	$nas = FotoPanel\Qnap\client();
	foreach ( $adresy as $rodzaj => $adres ) {
		foreach ( $zamowienia( $adres ) as $o ) {
			$id     = (int) $o->get_id();
			$folder = 'raw' === $rodzaj && ! is_wp_error( $nas ) ? $folder_zamowienia( $nas, $id ) : '';
			if ( '' !== $folder ) {
				$skasowany = $nas->delete_file( $wydania, $folder );
				echo 'folder ' . $folder . ': ' . ( true === $skasowany && ! $nas->exists( $wydania . '/' . $folder ) ? 'usunięty' : 'ZOSTAŁ' . ( is_wp_error( $skasowany ) ? ' (' . $skasowany->get_error_message() . ')' : '' ) ) . PHP_EOL;
			}
			$o->delete( true );
			echo 'zamówienie #' . $id . ' (' . $rodzaj . '): ' . ( wc_get_order( $id ) ? 'ZOSTAŁO' : 'usunięte' ) . PHP_EOL;
		}
	}
	if ( ! is_wp_error( $nas ) ) {
		$nas->end_session();
	}
	$kopia = get_option( $prev );
	if ( is_array( $kopia ) ) {
		update_option( 'fotozlecenia_settings_qnap', $kopia['fz'] );
		update_option( 'fotodostep_woo', $kopia['fd'] );
		delete_option( $prev );
		foreach ( (array) get_option( $prev . '_fp', array() ) as $opcja => $wartosc ) {
			false === $wartosc ? delete_option( $opcja ) : update_option( $opcja, $wartosc );
		}
		delete_option( $prev . '_fp' );
	}
	$fz = (array) get_option( 'fotozlecenia_settings_qnap', array() );
	$fd = FotoDostep\Woo\settings();
	echo 'ustawienia po sprzątaniu: magazyn=' . ( $fz['source_path'] ?? '' ) . ' | raw=' . ( $fz['raw_path'] ?? '(brak)' ) . ' | klienci=' . $fd['clients_path'] . ' | układ=' . $fd['naming'] . ' | dni=' . $fd['expire_days'] . ' | kopia=' . ( false === get_option( $prev ) ? 'usunięta' : 'ZOSTAŁA' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
