<?php
/**
 * 2.14.2: strona bez WooCommerce (same galerie FotoWyboru na Fluent Carcie, np. wkadrze.eu) — raport księgowy i lista
 * zamówień nie wołają funkcji Woo, których nie ma. Wcześniej: fatal „Call to undefined function wc_get_orders()”
 * przy otwarciu „Zamówień” i raportu. Błąd PHP łapiemy i zamieniamy na porażkę testu (fatal przerwałby cały przebieg).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-lista.php';
require_once dirname( __DIR__ ) . '/includes/class-accounting-table-generator.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-lista-strona.php';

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

// 2.15.0: strony liczą wszystkie wiersze — bez WooCommerce lista to same zamówienia z galerii i archiwum, po `per_page`.
$fz_z_galerii = array_map( static fn ( int $i ): array => array( 'id' => $i, 'utworzone' => sprintf( '2026-12-%02d 10:00:00', 8 - $i ) ), range( 1, 5 ) );
t_assert(
	'bez WooCommerce lista: strona bez zamówień sklepu, pierwsze „/strona” zamówień z galerii i liczba wszystkich do stron',
	$fz_bez_bledu( fn () => FotoZlecenia_Lista_Strona::pobierz( array( 'per_page' => 2, 'paged' => 1, 'date_from' => '2026-12-01', 'date_to' => '2026-12-07', 'status' => '', 'search' => '' ), $fz_z_galerii ) ),
	array( 'orders' => array(), 'osobne' => array_slice( $fz_z_galerii, 0, 2 ), 'razem' => 5 )
);
t_assert(
	'bez WooCommerce ostatnia strona: reszta zamówień z galerii (starsze są osiągalne — do 2.14.2 stron nie było)',
	$fz_bez_bledu( fn () => FotoZlecenia_Lista_Strona::pobierz( array( 'per_page' => 2, 'paged' => 3, 'date_from' => '', 'date_to' => '', 'status' => '', 'search' => '' ), $fz_z_galerii ) ),
	array( 'orders' => array(), 'osobne' => array_slice( $fz_z_galerii, 4, 1 ), 'razem' => 5 )
);
t_assert(
	'error: strona za końcem listy bez WooCommerce pusta (żaden adres listy nie kończy się błędem)',
	$fz_bez_bledu( fn () => FotoZlecenia_Lista_Strona::pobierz( array( 'per_page' => 50, 'paged' => 3, 'date_from' => '', 'date_to' => '', 'status' => 'wc-processing', 'search' => 'Nowak' ), array() ) ),
	array( 'orders' => array(), 'osobne' => array(), 'razem' => 0 )
);
