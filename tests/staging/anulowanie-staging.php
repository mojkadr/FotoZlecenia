<?php
/**
 * Staging `foto.` — „Anuluj zaznaczone” na liście zamówień (2.25.0, FotoWybór 0.3.2; E2E: tests/e2e/anulowanie-staging.e2e.js)
 * z prawdziwym Fluent Cartem i WooCommerce (lokalny test tests/e2e/anulowanie.e2e.js ma atrapę kasy):
 *   wp eval-file ~/anulowanie-staging.php prepare → sesja „TEST ANULOWANIE E2E” i zamówienia (znacznik `_fz_e2e_anuluj`):
 *     F + F2 = dwie części jednego zamówienia Fluent Carta w trybie TESTOWYM, czeka na wpłatę (FC je anuluje, obie części
 *     razem), M = zamówienie FC z wpłatą w kasie, a w galerii jeszcze „czeka” (FC musi odmówić), A = z galerii w kasie
 *     Woo (nieudane), W = sklep (nieudane), S = sklep w realizacji (odmowa). Woo „nieudane” → „anulowane” nie wysyła
 *     żadnego maila (ani do sklepu, ani do klienta), zamówienia nie mają adresu klienta. Wypisuje identyfikatory
 *     i zapisuje je do ~/anulowanie-dane.json (dla tests/e2e/anulowanie-staging.e2e.js — bez danych klientów).
 *   wp eval-file ~/anulowanie-staging.php stan    → odczyt z bazy: statusy Woo, Fluent Carta i FotoWyboru
 *   wp eval-file ~/anulowanie-staging.php cleanup → wszystko z tej serii (Woo na stałe, FC, sesja)
 * Nie rusza innych zamówień na stagingu. Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
add_filter( 'pre_wp_mail', '__return_true', 1 );
$stage = (string) ( $args[0] ?? '' );
$nazwa = 'TEST ANULOWANIE E2E — sesja 2026';
$znak  = '_fz_e2e_anuluj';
$ids   = 'fz_e2e_anuluj_ids';
$tab   = static fn ( string $t ): string => FotoWybor\Sprzedaz\Db\table( $t );
$sesja = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoPanel\Data\table( 'galleries' ) . ' WHERE name = %s ORDER BY id DESC LIMIT 1', $nazwa ) );
$gmt   = static fn ( int $h ): string => gmdate( 'Y-m-d H:i:s', time() - $h * HOUR_IN_SECONDS );
$woo   = static function ( string $kto, string $status, int $h ) use ( $znak ): WC_Order {
	$o = wc_create_order();
	$o->set_billing_first_name( 'E2E' );
	$o->set_billing_last_name( $kto );
	$fee = new WC_Order_Item_Fee();
	$fee->set_name( 'Test anulowania' );
	$fee->set_total( '25' );
	$o->add_item( $fee );
	$o->calculate_totals( false );
	$o->set_status( $status );
	$o->set_date_created( time() - $h * HOUR_IN_SECONDS );
	$o->update_meta_data( $znak, '1' );
	$o->save();
	return $o;
};
$fc  = static fn ( string $mode, string $status, string $platnosc ): int => (int) \FluentCart\App\Models\Order::query()->create( array( 'status' => $status, 'payment_status' => $platnosc, 'mode' => $mode, 'type' => 'payment', 'currency' => 'PLN', 'subtotal' => 2500, 'total_amount' => 2500, 'total_paid' => 'paid' === $platnosc ? 2500 : 0, 'customer_id' => 0, 'payment_method' => 'offline_payment', 'uuid' => wp_generate_uuid4(), 'note' => $znak ) )->id;
$zam = static function ( int $g, string $kasa, int $kasa_id, string $status, int $h ) use ( $wpdb, $tab, $gmt ): int {
	$wpdb->insert( $tab( 'baskets' ), array( 'gallery_id' => $g, 'code_id' => 0, 'status' => 'ordered', 'total' => 2500, 'created_at' => $gmt( $h ) ) );
	$wpdb->insert( $tab( 'sale_orders' ), array( 'basket_id' => (int) $wpdb->insert_id, 'gallery_id' => $g, 'kasa' => $kasa, 'kasa_order_id' => $kasa_id, 'status' => $status, 'paid_at' => null, 'created_at' => $gmt( $h ) ) );
	return (int) $wpdb->insert_id;
};

if ( 'prepare' === $stage ) {
	$r = FotoWybor\Sprzedaz\create_session( $nazwa, '/MójKadr/_Testy/TEST sesja' );
	if ( is_wp_error( $r ) ) {
		echo 'BŁĄD sesji: ' . $r->get_error_message() . PHP_EOL;
		return;
	}
	$g    = (int) $r['id'];
	$f_fc = $fc( 'test', 'on-hold', 'pending' );
	$m_fc = $fc( 'test', 'on-hold', 'paid' );
	$a    = $woo( 'Anulowanie Galeria Woo', 'failed', 3 );
	$w    = $woo( 'Anulowanie Sklep', 'failed', 4 );
	$s    = $woo( 'Anulowanie Sklep Opłacony', 'processing', 5 );
	$i    = array(
		'f_fc'   => $f_fc,
		'f_gal'  => $zam( $g, 'fc', $f_fc, 'pending', 1 ),
		'f2_gal' => $zam( $g, 'fc', $f_fc, 'pending', 1 ),
		'm_fc'   => $m_fc,
		'm_gal'  => $zam( $g, 'fc', $m_fc, 'pending', 2 ),
		'a_woo'  => $a->get_id(),
		'a_gal'  => $zam( $g, 'woo', $a->get_id(), 'pending', 3 ),
		'w_woo'  => $w->get_id(),
		's_woo'  => $s->get_id(),
		'g'      => $g,
	);
	update_option( $ids, $i, false );
	file_put_contents( getenv( 'HOME' ) . '/anulowanie-dane.json', wp_json_encode( $i ) );
	foreach ( $i as $k => $v ) {
		echo strtoupper( $k ) . '=' . $v . PHP_EOL;
	}
} elseif ( 'stan' === $stage ) {
	$i   = (array) get_option( $ids, array() );
	$wst = static fn ( int $id ): string => ( $o = wc_get_order( $id ) ) ? $o->get_status() : 'brak';
	$so  = static fn ( int $id ): string => ( $o = FotoWybor\Sprzedaz\sale_order( $id ) ) ? (string) $o['status'] : 'brak';
	$fco = static fn ( int $id ): string => ( $o = \FluentCart\App\Models\Order::query()->find( $id ) ) ? $o->status . '/' . $o->payment_status : 'brak';
	echo 'F fc=' . $fco( (int) $i['f_fc'] ) . ' fotowybor=' . $so( (int) $i['f_gal'] ) . ',' . $so( (int) $i['f2_gal'] ) . ' | M fc=' . $fco( (int) $i['m_fc'] ) . ' fotowybor=' . $so( (int) $i['m_gal'] ) . ' | A woo=' . $wst( (int) $i['a_woo'] ) . ' fotowybor=' . $so( (int) $i['a_gal'] ) . ' | W woo=' . $wst( (int) $i['w_woo'] ) . ' | S woo=' . $wst( (int) $i['s_woo'] ) . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	$i = (array) get_option( $ids, array() );
	foreach ( wc_get_orders( array( 'limit' => -1, 'meta_key' => $znak, 'meta_value' => '1', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ) ) ) as $o ) {
		$o->delete( true );
	}
	$fc_ids = array_filter( array( (int) ( $i['f_fc'] ?? 0 ), (int) ( $i['m_fc'] ?? 0 ) ) );
	if ( array() !== $fc_ids ) {
		\FluentCart\App\Models\Order::query()->whereIn( 'id', $fc_ids )->delete();
	}
	$g = $sesja();
	if ( $g ) {
		FotoWybor\Sprzedaz\delete_session( $g );
	}
	delete_option( $ids );
	echo 'posprzątane: Woo ze znacznikiem = ' . count( wc_get_orders( array( 'limit' => -1, 'meta_key' => $znak, 'meta_value' => '1', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ) ) ) ) . ', sesja ' . ( $sesja() ? 'ZOSTAŁA' : 'usunięta' ) . PHP_EOL;
} else {
	echo 'użycie: prepare | stan | cleanup' . PHP_EOL;
}
