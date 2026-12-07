<?php
/**
 * 2.14.2: strona bez WooCommerce (same galerie FotoWyboru na Fluent Carcie, np. wkadrze.eu) — raport księgowy i lista
 * zamówień nie wołają funkcji Woo, których nie ma. Wcześniej: fatal „Call to undefined function wc_get_orders()”
 * przy otwarciu „Zamówień” i raportu. Błąd PHP łapiemy i zamieniamy na porażkę testu (fatal przerwałby cały przebieg).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-lista.php';
require_once dirname( __DIR__ ) . '/includes/class-accounting-table-generator.php';
require_once dirname( __DIR__ ) . '/admin/class-pjo-orders-dashboard.php';

$fz_bez_bledu = static function ( callable $f ) {
	try {
		return $f();
	} catch ( Error $e ) {
		return 'błąd PHP: ' . $e->getMessage();
	}
};

t_assert( 'atrapa środowiska: w testach nie ma WooCommerce (inaczej ten plik niczego nie sprawdza)', function_exists( 'wc_get_orders' ) || class_exists( 'WooCommerce' ), false );

t_assert(
	'bez WooCommerce raport: zamówień sklepu brak — pusta lista (galerie i archiwum raport dolicza osobno)',
	$fz_bez_bledu( fn () => FotoZlecenia_Accounting_Table_Generator::get_instance()->get_woo_orders( '2026-12-01', '2026-12-07' ) ),
	array()
);

$fz_strona = new ReflectionMethod( 'FotoZlecenia_Orders_Dashboard', 'pobierz_strone' );
$fz_strona->setAccessible( true );
$fz_panel = ( new ReflectionClass( 'FotoZlecenia_Orders_Dashboard' ) )->newInstanceWithoutConstructor();
t_assert(
	'bez WooCommerce lista: strona bez zamówień sklepu, okno dat bez granic (wszystkie zamówienia z galerii z zakresu na jednej stronie)',
	$fz_bez_bledu( fn () => $fz_strona->invoke( $fz_panel, array( 'per_page' => 50, 'paged' => 1, 'date_from' => '2026-12-01', 'date_to' => '2026-12-07', 'status' => '', 'search' => '' ), false ) ),
	array( array(), 0, null, null )
);
t_assert(
	'error: druga strona bez WooCommerce też pusta i bez granic (żaden adres listy nie kończy się błędem)',
	$fz_bez_bledu( fn () => $fz_strona->invoke( $fz_panel, array( 'per_page' => 50, 'paged' => 3, 'date_from' => '', 'date_to' => '', 'status' => 'wc-processing', 'search' => 'Nowak' ), true ) ),
	array( array(), 0, null, null )
);
