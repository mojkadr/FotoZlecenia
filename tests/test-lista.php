<?php
/**
 * Wspólna lista zamówień (2.4.0): zamówienia z galerii rozdzielone na „już są w sklepie” (kasa WooCommerce)
 * i osobne, filtry listy na zamówieniach z galerii, okno dat strony (każde na dokładnie jednej stronie) i wplatanie
 * po dacie między zamówienia sklepu.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-qnap-client.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-lista.php';

$gal = static function ( int $id, string $kasa, string $numer, string $status, string $utworzone, string $klient = 'Zosia K', string $sesja = 'Motylki — jesień 2026' ): array {
	return array( 'id' => $id, 'kasa' => $kasa, 'numer' => $numer, 'status' => $status, 'utworzone' => $utworzone, 'klient' => $klient, 'sesja' => $sesja, 'kwota' => 7500, 'linie' => array() );
};

/* --- rozdział */
$galerie = array(
	$gal( 1, 'woo', '2348', 'pending', '2026-11-24 10:00:00' ),
	$gal( 2, 'fc', '11', 'paid', '2026-11-24 09:00:00' ),
	$gal( 3, 'pak', 'P3', 'paid', '2026-11-23 09:00:00', 'Janek M', 'Przedszkole Bałtycka' ),
);
$r = FotoZlecenia_Lista::rozdziel( $galerie, array() );
$fz_cz = static fn ( int $id, string $sesja, string $plik ): array => array( 'linie' => array( array( 'nazwa' => $plik ) ), 'kwota' => 3000 ) + $gal( $id, 'woo', '2400', 'paid', '2026-12-10 10:00:00', 'Zosia K', $sesja );
$fz_w  = FotoZlecenia_Lista::rozdziel( array( $fz_cz( 9, 'Wiosenna 2026', 'b.jpg' ), $fz_cz( 8, 'Zimowa 2025', 'a.jpg' ), $fz_cz( 7, 'Jesienna 2025', 'c.jpg' ) ), array() )['w_woo'];
t_assert( '2.20.0: części jednego zamówienia w kasie Woo (od najnowszej, jak z API) → jeden wiersz sklepu z pozycjami wszystkich sesji, od pierwszej części', array( count( $fz_w ), $fz_w[2400]['id'] ?? null, array_column( $fz_w[2400]['linie'] ?? array(), 'nazwa' ), $fz_w[2400]['sesja'] ?? null, $fz_w[2400]['kwota'] ?? null ), array( 1, 7, array( 'c.jpg', 'a.jpg', 'b.jpg' ), 'Jesienna 2025 + Zimowa 2025 + Wiosenna 2026', 9000 ) );
t_assert( 'zamówienie z galerii w kasie Woo = wiersz sklepu (oznaczenie, nie drugi wiersz)', array( count( $r['w_woo'] ), $r['w_woo'][ (string) 2348 ]['id'] ?? null, array_column( $r['osobne'], 'id' ) ), array( 1, 1, array( 2, 3 ) ) );
t_assert( 'filtr statusu sklepu: „w trakcie realizacji” = opłacone z galerii', array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-processing' ) )['osobne'], 'id' ), array( 2, 3 ) );
t_assert( 'filtr statusu sklepu: „wstrzymane” = czeka na wpłatę (FC bez wpłaty nie ma tu nic)', FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-on-hold' ) )['osobne'], array() );
t_assert( 'szukaj: po dziecku, sesji i numerze z „#”, bez wielkości liter', array( array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => 'janek' ) )['osobne'], 'id' ), array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => 'BAŁTYCKA' ) )['osobne'], 'id' ), array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => '#11' ) )['osobne'], 'id' ) ), array( array( 3 ), array( 3 ), array( 2 ) ) );
t_assert( 'error: filtr „chce FV” → bez zamówień z galerii (nie mają FV); status bez odpowiednika (np. własny) → nic', array( FotoZlecenia_Lista::rozdziel( $galerie, array( 'wants_invoice' => '1' ) )['osobne'], FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-checkout-draft' ) )['osobne'] ), array( array(), array() ) );
t_assert( '2.25.0 szukaj kilku naraz: frazy po przecinku albo średniku, bez „#”, zbędnych spacji i powtórek; spacja nie dzieli frazy', array( FotoZlecenia_Lista::frazy( ' #103, 104 ;; Jan  Nowak ,104' ), FotoZlecenia_Lista::frazy( 'Jan Nowak' ) ), array( array( '103', '104', 'jan nowak' ), array( 'jan nowak' ) ) );
t_assert( '2.25.0 szukaj „11, janek” → oba zamówienia (każde pasuje do jednej frazy)', array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => '11, janek' ) )['osobne'], 'id' ), array( 2, 3 ) );
t_assert( 'error: same przecinki i spacje = brak frazy (lista bez filtra); fraza, której nie ma → nic', array( FotoZlecenia_Lista::frazy( ' , ; ' ), array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => ' , ' ) )['osobne'], 'id' ), FotoZlecenia_Lista::rozdziel( $galerie, array( 'search' => '999, Kowalska' ) )['osobne'] ), array( array(), array( 2, 3 ), array() ) );
$fz_kup = array( 'kupujacy' => 'Anna Nowak-Wiśniewska', 'email' => 'Mama.Zosi@example.com' ) + $gal( 4, 'fc', '103', 'paid', '2026-12-02 10:00:00', 'Ola K, Ada K' );
$fz_szukaj = static fn ( string $s ): array => array_column( FotoZlecenia_Lista::rozdziel( array( $fz_kup, $galerie[2] ), array( 'search' => $s ) )['osobne'], 'id' );
t_assert( '2.25.2 szukaj zamówień z galerii po kupującym i e-mailu z kasy (w „Klient” są dzieci) — nazwisko, fragment adresu, wielkie litery, „Ś”, kilka fraz naraz', array( $fz_szukaj( 'wiśniewska' ), $fz_szukaj( 'NOWAK' ), $fz_szukaj( 'mama.zosi' ), $fz_szukaj( 'ŚNIEWSKA' ), $fz_szukaj( 'nowak, janek' ) ), array( array( 4 ), array( 4 ), array( 4 ), array( 4 ), array( 4, 3 ) ) );
$fz_ostrzezenia = array();
set_error_handler( static function ( int $nr, string $tekst ) use ( &$fz_ostrzezenia ): bool { $fz_ostrzezenia[] = $tekst; return true; } );
$fz_stare = array( $fz_szukaj( 'janek' ), $fz_szukaj( 'P3' ), $fz_szukaj( 'kowalska@example.com' ) );
restore_error_handler();
t_assert( 'error: zamówienie bez kupującego i e-maila (starszy FotoWybór) dalej szukane po numerze i dziecku, bez ostrzeżeń; obcy adres nie pasuje', array( $fz_stare, $fz_ostrzezenia ), array( array( array( 3 ), array( 3 ), array() ), array() ) );
t_assert( 'filtr nie wyrzuca oznaczenia wiersza sklepu (sklep filtruje swoje wiersze sam)', isset( FotoZlecenia_Lista::rozdziel( $galerie, array( 'wants_invoice' => '1', 'search' => 'nic' ) )['w_woo'][ (string) 2348 ] ), true );

/* --- zakres dat filtra (znaczniki czasu w strefie strony) */
$tz = new DateTimeZone( 'Europe/Warsaw' );
t_assert( 'zakres dat: od północy „Od” do 23:59:59 „Do” w strefie strony (CET = UTC+1)', FotoZlecenia_Lista::zakres_dat( '2026-11-01', '2026-11-25', $tz ), gmmktime( 23, 0, 0, 10, 31, 2026 ) . '...' . gmmktime( 22, 59, 59, 11, 25, 2026 ) );
t_assert( 'zakres dat: tylko „Od” → „>=”, tylko „Do” → „<=”', array( FotoZlecenia_Lista::zakres_dat( '2026-11-01', '', $tz ), FotoZlecenia_Lista::zakres_dat( '', '2026-11-25', $tz ) ), array( '>=' . gmmktime( 23, 0, 0, 10, 31, 2026 ), '<=' . gmmktime( 22, 59, 59, 11, 25, 2026 ) ) );
t_assert( 'error: data nie istnieje (31.02), inny zapis, doklejony tekst → bez tej granicy; obie złe → bez zakresu', array( FotoZlecenia_Lista::zakres_dat( '2026-02-31', '2026-11-25', $tz ), FotoZlecenia_Lista::zakres_dat( '25.11.2026', "2026-11-25' OR 1", $tz ) ), array( '<=' . gmmktime( 22, 59, 59, 11, 25, 2026 ), null ) );

/* --- komunikat po „Usuń zaznaczone” (2.5.0) */
t_assert( 'usuwanie: kosz Woo z podpowiedzią, gdzie przywrócić, i liczba usuniętych z galerii', FotoZlecenia_Lista::podsumowanie_usuwania( 2, array(), array( 'usuniete' => array( 5, 6, 7 ), 'bledy' => array() ) ), 'Do kosza WooCommerce: 2 (przywrócisz w WooCommerce → Zamówienia → Kosz). Usunięte zamówienia z galerii: 3.' );
t_assert( 'error: każda odmowa z numerem i powodem (np. Fluent Cart nie usuwa opłaconego)', FotoZlecenia_Lista::podsumowanie_usuwania( 0, array( 2350 => 'WooCommerce nie przeniósł zamówienia do kosza.' ), array( 'usuniete' => array(), 'bledy' => array( '29' => 'Order 29 cannot be deleted due to its current payment status: paid.', 'P61' => 'Nie ma takiego zamówienia z galerii.' ) ) ), 'Nie usunięto #2350: WooCommerce nie przeniósł zamówienia do kosza. Nie usunięto zamówienia z galerii #29: Order 29 cannot be deleted due to its current payment status: paid. Nie usunięto zamówienia z galerii #P61: Nie ma takiego zamówienia z galerii.' );
t_assert( 'nic nie przeszło i nic nie odmówiło → „Nic nie usunięto.”', FotoZlecenia_Lista::podsumowanie_usuwania( 0, array(), array( 'usuniete' => array(), 'bledy' => array() ) ), 'Nic nie usunięto.' );

/* --- czas i okno strony */
t_assert( 'czas z bazy FotoWyboru = GMT', FotoZlecenia_Lista::ts( '2026-11-24 10:00:00' ), gmmktime( 10, 0, 0, 11, 24, 2026 ) );
t_assert( 'error: nieczytelna data → 0 (na koniec listy, nie wywraca strony)', FotoZlecenia_Lista::ts( 'jutro rano?' ), 0 );

/* --- 2.15.0: stronicowanie wspólnej listy — „/strona” liczy wszystkie wiersze, nie tylko zamówienia sklepu */
// Sklep: czasy 50, 40, 30, 20, 10. Spoza sklepu (galerie, archiwum): 99, 40, 35, 20, 15, 1. Remis dat: sklep pierwszy.
$fz_woo     = array( 50, 40, 30, 20, 10 );
$fz_gal     = array( 99, 40, 35, 20, 15, 1 );
$fz_cala    = array( 'G99', 'W50', 'W40', 'G40', 'G35', 'W30', 'W20', 'G20', 'G15', 'W10', 'G1' );
$fz_wolania = 0;
$fz_woo_od  = static function ( int $ts ) use ( $fz_woo, &$fz_wolania ): int {
	++$fz_wolania;
	return count( array_filter( $fz_woo, static fn ( int $w ): bool => $w >= $ts ) );
};
$fz_strona = static function ( int $p, int $n, array $woo, array $gal ) use ( $fz_woo_od ): array {
	$od  = FotoZlecenia_Lista::podzial( ( $p - 1 ) * $n, $gal, count( $woo ), $fz_woo_od );
	$w   = array_slice( $woo, $od['woo'], $n );
	$g   = array_slice( $gal, $od['osobne'], $n );
	$ile = FotoZlecenia_Lista::na_stronie( $w, $g, $n );
	$wiersze = FotoZlecenia_Lista::wplec(
		array_map( static fn ( int $t ): array => array( 'ts' => $t, 'dane' => 'W' . $t ), array_slice( $w, 0, $ile['woo'] ) ),
		array_map( static fn ( int $t ): array => array( 'id' => 'G' . $t, 'utworzone' => gmdate( 'Y-m-d H:i:s', $t ) ), array_slice( $g, 0, $ile['osobne'] ) )
	);
	return array_map( static fn ( array $r ): string => 'woo' === $r['typ'] ? $r['dane'] : $r['dane']['id'], $wiersze );
};
t_assert( 'strona 1 po 4: cztery najnowsze wiersze wspólnej listy (zamówienia spoza sklepu wliczone w „/strona”)', $fz_strona( 1, 4, $fz_woo, $fz_gal ), array( 'G99', 'W50', 'W40', 'G40' ) );
t_assert( 'pierwsza strona nie pyta sklepu o liczby (zero dodatkowych zapytań)', $fz_wolania, 0 );
$fz_strony = static function ( int $n ) use ( $fz_strona, $fz_woo, $fz_gal ): array {
	$out = array();
	for ( $p = 1; $p <= (int) ceil( 11 / $n ); $p++ ) {
		$out[] = $fz_strona( $p, $n, $fz_woo, $fz_gal );
	}
	return $out;
};
foreach ( array( 1, 2, 3, 4, 5, 11, 30 ) as $fz_n ) {
	$fz_wynik = $fz_strony( $fz_n );
	t_assert( "po {$fz_n} na stronę: każde zamówienie na dokładnie jednej stronie, w kolejności dat, strony pełne poza ostatnią", array( array_merge( ...$fz_wynik ), max( array_map( 'count', $fz_wynik ) ) <= $fz_n, array_map( 'count', array_slice( $fz_wynik, 0, -1 ) ) === array_fill( 0, count( $fz_wynik ) - 1, $fz_n ) ), array( $fz_cala, true, true ) );
}
$fz_wolania = 0;
t_assert( 'sklep bez zamówień (albo strona bez WooCommerce): druga strona to kolejne zamówienia spoza sklepu, bez pytań do sklepu', array( $fz_strona( 2, 4, array(), $fz_gal ), $fz_wolania ), array( array( 'G15', 'G1' ), 0 ) );
t_assert( 'same zamówienia sklepu: druga strona po 2 to trzecie i czwarte', $fz_strona( 2, 2, $fz_woo, array() ), array( 'W30', 'W20' ) );
t_assert( 'error: strona za końcem listy → pusta, bez błędu', array( $fz_strona( 9, 4, $fz_woo, $fz_gal ), FotoZlecenia_Lista::podzial( 400, $fz_gal, 5, $fz_woo_od ) ), array( array(), array( 'woo' => 5, 'osobne' => 6 ) ) );
t_assert( 'kolejność zamówień spoza sklepu: od najnowszych (galerie i archiwum razem)', array_column( FotoZlecenia_Lista::posortuj( array( array( 'id' => 1, 'utworzone' => '2026-11-01 08:00:00' ), array( 'id' => 2, 'utworzone' => '2026-12-02 08:00:00' ), array( 'id' => 3, 'utworzone' => '2026-11-15 08:00:00' ) ) ), 'id' ), array( 2, 3, 1 ) );
t_assert( 'zakres sklepu „nie starsze niż”: bez filtra dat, z „Od”, z „Do”, z obiema datami', array( FotoZlecenia_Lista::zakres_od( null, 5 ), FotoZlecenia_Lista::zakres_od( '>=10', 5 ), FotoZlecenia_Lista::zakres_od( '>=10', 20 ), FotoZlecenia_Lista::zakres_od( '<=10', 5 ), FotoZlecenia_Lista::zakres_od( '3...10', 5 ), FotoZlecenia_Lista::zakres_od( '3...10', 1 ) ), array( '>=5', '>=10', '>=20', '5...10', '5...10', '3...10' ) );
t_assert( 'error: „nie starsze niż” poza filtrem dat → pusty zakres (false), sklep nie jest pytany', array( FotoZlecenia_Lista::zakres_od( '<=10', 20 ), FotoZlecenia_Lista::zakres_od( '3...10', 11 ) ), array( false, false ) );

/* --- wplatanie po dacie */
$woo = array( array( 'ts' => FotoZlecenia_Lista::ts( '2026-11-24 12:00:00' ), 'dane' => 'W1' ), array( 'ts' => FotoZlecenia_Lista::ts( '2026-11-24 08:00:00' ), 'dane' => 'W2' ) );
$wiersze = FotoZlecenia_Lista::wplec( $woo, array( $gal( 7, 'fc', '7', 'paid', '2026-11-20 08:00:00' ), $gal( 5, 'fc', '5', 'paid', '2026-11-24 13:00:00' ), $gal( 6, 'fc', '6', 'paid', '2026-11-24 08:00:00' ) ) );
t_assert( 'wplatanie: najnowsze z galerii przed sklepem, równe po wierszu sklepu, starsze na końcu', array_map( static fn ( array $w ): string => 'woo' === $w['typ'] ? $w['dane'] : 'G' . $w['dane']['id'], $wiersze ), array( 'G5', 'W1', 'W2', 'G6', 'G7' ) );
t_assert( 'wplatanie: strona bez zamówień sklepu = same zamówienia z galerii od najnowszego', array_map( static fn ( array $w ): int => $w['dane']['id'], FotoZlecenia_Lista::wplec( array(), array( $gal( 1, 'fc', '1', 'paid', '2026-11-01 08:00:00' ), $gal( 2, 'fc', '2', 'paid', '2026-11-02 08:00:00' ) ) ) ), array( 2, 1 ) );

/* --- 2.14.2: filtr statusu bez WooCommerce (strona tylko z galeriami FotoWyboru) */
$bez_woo = FotoZlecenia_Lista::statusy_filtra( array() );
t_assert( 'bez WooCommerce filtr statusu ma własną listę: czeka na wpłatę, opłacone, anulowane', array_keys( $bez_woo ), array( 'wc-pending', 'wc-processing', 'wc-cancelled' ) );
t_assert( 'każda pozycja listy bez Woo filtruje zamówienia z galerii (czeka / opłacone / anulowane)', array_map( fn ( $k ) => FotoZlecenia_Lista::STATUS_WC[ $k ] ?? null, array_keys( $bez_woo ) ), array( 'pending', 'paid', 'cancelled' ) );
t_assert( 'filtr „opłacone” bez Woo zostawia tylko opłacone zamówienia z galerii', array_column( FotoZlecenia_Lista::rozdziel( $galerie, array( 'status' => 'wc-processing' ) )['osobne'], 'id' ), array( 2, 3 ) );
$woo_statusy = array( 'wc-pending' => 'Oczekujące na płatność', 'wc-processing' => 'W trakcie realizacji', 'wc-sesja-druk' => 'Druk' );
t_assert( 'error: z WooCommerce lista statusów Woo bez zmian (także własne statusy sklepu)', FotoZlecenia_Lista::statusy_filtra( $woo_statusy ), $woo_statusy );
