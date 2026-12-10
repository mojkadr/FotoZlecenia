<?php
/**
 * Pomiar pod automatyczne usuwanie dubli (2.17.0) — TYLKO ODCZYT, wypisuje same liczby (żadnych danych klientów).
 *   wp eval-file ~/duble-pomiar.php
 * Para = dwa zamówienia sklepu tego samego klienta (ten sam e-mail albo te same imię i nazwisko), z których drugie
 * powstało, zanim pierwsze zostało opłacone, i nie później niż 60 dni po pierwszym. Dla każdej pary: jak mają się do
 * siebie pozycje (identyczne / wspólne zdjęcie / rozłączne) i czym się skończyła (oba opłacone / jedno / żadne).
 * „Oba opłacone” = to nie był dubel — automat, który usunąłby drugie po wpłacie za pierwsze, skasowałby prawdziwe zamówienie.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$statusy = array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) );
$ids     = wc_get_orders( array( 'limit' => -1, 'status' => $statusy, 'type' => 'shop_order', 'return' => 'ids', 'orderby' => 'date', 'order' => 'ASC' ) );
$wiersze = array();
foreach ( $ids as $id ) {
	$o = wc_get_order( $id );
	if ( ! $o || ! $o->get_date_created() ) {
		continue;
	}
	$pozycje = array();
	$nazwy   = array();
	foreach ( $o->get_items() as $item ) {
		$meta = array();
		foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
			$meta[] = $m->key . '=' . wp_strip_all_tags( (string) $m->value );
		}
		sort( $meta );
		$pozycje[] = $item->get_name() . '|' . implode( ';', $meta ) . '|' . $item->get_quantity();
		$nazwy[]   = $item->get_name();
	}
	sort( $pozycje );
	$email     = strtolower( trim( (string) $o->get_billing_email() ) );
	$nazwisko  = preg_replace( '/\s+/u', ' ', mb_strtolower( trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ) );
	$wiersze[] = array(
		'klient'   => '' !== $email ? 'e:' . $email : ( '' !== $nazwisko ? 'n:' . $nazwisko : '' ),
		'nazwisko' => $nazwisko,
		'od'       => $o->get_date_created()->getTimestamp(),
		'wplata'   => $o->get_date_paid() ? $o->get_date_paid()->getTimestamp() : 0,
		'oplacone' => (bool) $o->get_date_paid() || in_array( $o->get_status(), array( 'processing', 'completed' ), true ),
		'status'   => $o->get_status(),
		'reczne'   => 'yes' === $o->get_meta( '_pjo_manual_order' ),
		'pozycje'  => $pozycje,
		'nazwy'    => array_values( array_unique( $nazwy ) ),
	);
}

$grupy = array();
foreach ( $wiersze as $i => $w ) {
	if ( '' !== $w['klient'] ) {
		$grupy[ $w['klient'] ][] = $i;
	}
}

$wynik   = array();
$statusy = array();
$odstep  = array( 'do 10 min' => 0, 'do 1 dnia' => 0, 'do 7 dni' => 0, 'do 60 dni' => 0 );
$par     = 0;
foreach ( $grupy as $lista ) {
	$n = count( $lista );
	for ( $a = 0; $a < $n; $a++ ) {
		for ( $b = $a + 1; $b < $n; $b++ ) {
			$p = $wiersze[ $lista[ $a ] ];
			$d = $wiersze[ $lista[ $b ] ];
			if ( $d['od'] - $p['od'] > 60 * DAY_IN_SECONDS || ( $p['wplata'] > 0 && $d['od'] >= $p['wplata'] ) ) {
				continue; // Drugie powstało po wpłacie za pierwsze albo dużo później — to kolejne zamówienie, nie dubel.
			}
			++$par;
			$tresc = $p['pozycje'] === $d['pozycje'] ? 'identyczne' : ( array_intersect( $p['nazwy'], $d['nazwy'] ) ? 'wspólne zdjęcie' : 'rozłączne' );
			$final = ( $p['oplacone'] && $d['oplacone'] ) ? 'oba opłacone' : ( ( $p['oplacone'] || $d['oplacone'] ) ? 'jedno opłacone' : 'żadne' );
			$wynik[ $tresc ][ $final ] = ( $wynik[ $tresc ][ $final ] ?? 0 ) + 1;
			if ( 'jedno opłacone' === $final ) {
				$drugi = $p['oplacone'] ? $d['status'] : $p['status'];
				$statusy[ $tresc ][ $drugi ] = ( $statusy[ $tresc ][ $drugi ] ?? 0 ) + 1;
			}
			$sek = $d['od'] - $p['od'];
			++$odstep[ $sek <= 600 ? 'do 10 min' : ( $sek <= DAY_IN_SECONDS ? 'do 1 dnia' : ( $sek <= 7 * DAY_IN_SECONDS ? 'do 7 dni' : 'do 60 dni' ) ) ];
		}
	}
}

$wg_statusu = array();
foreach ( $wiersze as $w ) {
	$wg_statusu[ $w['status'] ] = ( $wg_statusu[ $w['status'] ] ?? 0 ) + 1;
}
echo 'zamówień: ' . count( $wiersze ) . ' (ręcznych: ' . count( array_filter( array_column( $wiersze, 'reczne' ) ) ) . '), klientów: ' . count( $grupy ) . ', par otwartych naraz: ' . $par . PHP_EOL;
echo 'statusy: ' . wp_json_encode( $wg_statusu ) . PHP_EOL;
foreach ( array( 'identyczne', 'wspólne zdjęcie', 'rozłączne' ) as $tresc ) {
	$w = $wynik[ $tresc ] ?? array();
	printf( "%-16s oba opłacone: %d | jedno opłacone: %d | żadne: %d\n", $tresc, $w['oba opłacone'] ?? 0, $w['jedno opłacone'] ?? 0, $w['żadne'] ?? 0 );
	echo '                 status nieopłaconego z pary: ' . wp_json_encode( $statusy[ $tresc ] ?? array() ) . PHP_EOL;
}
echo 'odstęp między zamówieniami pary: ' . wp_json_encode( $odstep, JSON_UNESCAPED_UNICODE ) . PHP_EOL;
