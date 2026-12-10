<?php
/**
 * Duble zamówień (2.17.0): ten sam klient i identyczne pozycje. Po wpłacie za jedno do kosza idą wyłącznie
 * nieopłacone bliźniaki, które istniały w chwili wpłaty; opłacone, późniejsze i będące w paczce druku zostają.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-duplicates.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-duble.php';

$D = 'FotoZlecenia_Duble';

/** Wiersze pozycji złączonych z meta — jak z zapytania do bazy. */
$poz = static function ( int $zam, int $poz, string $nazwa, array $meta ): array {
	$out = array();
	foreach ( $meta as $k => $v ) {
		$out[] = array( 'order_id' => (string) $zam, 'order_item_id' => (string) $poz, 'order_item_name' => $nazwa, 'meta_key' => $k, 'meta_value' => $v );
	}
	return $out;
};
$odbitka = static fn ( string $format, string $ile, string $cena = '30' ): array => array( '_product_id' => '10', '_variation_id' => '0', '_qty' => $ile, '_line_total' => $cena, 'Wydruk odbitki' => $format );

/* --- podpis pozycji */
$p = $D::podpisy( array_merge(
	$poz( 100, 1, 'IMG_0412', $odbitka( '15x23', '2' ) ), $poz( 100, 2, 'IMG_0500', $odbitka( '10x15', '1' ) ),
	$poz( 101, 7, 'IMG_0500', $odbitka( '10x15', '1', '12' ) ), $poz( 101, 8, ' img_0412 ', $odbitka( '15X23', '2', '0' ) ),
	$poz( 102, 9, 'IMG_0412', $odbitka( '15x23', '3' ) ), $poz( 102, 10, 'IMG_0500', $odbitka( '10x15', '1' ) ),
	$poz( 103, 11, 'IMG_0412', $odbitka( '20x30', '2' ) ), $poz( 103, 12, 'IMG_0500', $odbitka( '10x15', '1' ) ),
	$poz( 104, 13, 'IMG_0412', $odbitka( '15x23', '2' ) ),
	$poz( 105, 14, 'IMG_0412', array( '_product_id' => '11' ) + $odbitka( '15x23', '2' ) ), $poz( 105, 15, 'IMG_0500', $odbitka( '10x15', '1' ) )
) );
t_assert( 'podpis: te same zdjęcia, formaty i ilości → ten sam, mimo innej kolejności, ceny i wielkości liter', array( 32 === strlen( $p[100] ), $p[100] === $p[101] ), array( true, true ) );
t_assert( 'error: inna ilość, inny format, brak jednej pozycji, inny produkt → inny podpis', array( $p[100] === $p[102], $p[100] === $p[103], $p[100] === $p[104], $p[100] === $p[105] ), array( false, false, false, false ) );
$g = $D::podpisy( array_merge( $poz( 200, 1, 'IMG_1', $odbitka( '15x23', '1' ) + array( '_fw_basket' => '7' ) ), $poz( 200, 2, 'IMG_2', $odbitka( '15x23', '1' ) ), array( array( 'order_id' => '0', 'order_item_id' => '5', 'order_item_name' => 'x', 'meta_key' => '_qty', 'meta_value' => '1' ), array( 'order_id' => '201' ) ) ) );
t_assert( 'error: zamówienie z galerii FotoWyboru bez podpisu (usuwa je FotoWybór), wiersze bez numeru pominięte', $g, array( 200 => '' ) );
t_assert( 'pozycja bez żadnego meta (złączenie dało puste) też ma podpis', 32 === strlen( $D::podpisy( array( array( 'order_id' => '300', 'order_item_id' => '1', 'order_item_name' => 'Album', 'meta_key' => null, 'meta_value' => null ) ) )[300] ), true );
$raw = static fn ( int $zam, string $folder ): array => $poz( $zam, $zam, 'IMG_0412', array( '_qty' => '1', 'Wersja elektroniczna' => 'plik RAW (IMG_0412.CR3)', '_fotodostep_plik' => $folder . '/IMG_0412.CR3' ) );
$r   = $D::podpisy( array_merge( $raw( 400, '/RAW/Sesja A' ), $raw( 401, '/RAW/Sesja A' ), $raw( 402, '/RAW/Sesja B' ) ) );
t_assert( 'podpis: ten sam plik RAW z tego samego folderu → ten sam', $r[400] === $r[401], true );
t_assert( 'error: plik RAW o tej samej nazwie z innej sesji to inne zdjęcie → inny podpis', $r[400] === $r[402], false );

/* --- identyczne zamówienia tego samego klienta */
$k = static fn ( int $id, string $email, string $status, string $created = '2026-12-10 10:00:00', string $paid = '', string $nazwisko = 'Nowak' ): array => array( 'id' => (string) $id, 'email' => $email, 'first_name' => 'Anna', 'last_name' => $nazwisko, 'company' => '', 'status' => $status, 'created' => $created, 'paid' => $paid );
$para = array( $k( 100, 'anna@example.com', 'wc-pending' ), $k( 101, 'Anna@Example.com', 'wc-processing', '2026-12-10 10:02:00', '2026-12-10 10:05:00' ) );
t_assert( 'identyczne: ten sam klient i ten sam podpis → para', $D::identyczne( $para, array( 100 => 'aa', 101 => 'aa' ) ), array( 100 => array( 101 ), 101 => array( 100 ) ) );
t_assert( 'error: inne pozycje, brak podpisu albo inny klient → nie ma pary', array( $D::identyczne( $para, array( 100 => 'aa', 101 => 'bb' ) ), $D::identyczne( $para, array( 100 => '', 101 => '' ) ), $D::identyczne( array( $para[0], $k( 101, 'ewa@example.com', 'wc-processing', '2026-12-10 10:02:00', '2026-12-10 10:05:00', 'Kos' ) ), array( 100 => 'aa', 101 => 'aa' ) ) ), array( array(), array(), array() ) );

/* --- co idzie do kosza */
$ident = array( 100 => array( 101 ), 101 => array( 100 ) );
t_assert( 'do kosza: nieopłacone zamówienie identyczne z opłaconym', $D::do_kosza( $para, $ident ), array( 'kosz' => array( 100 => 101 ), 'pominiete' => array() ) );
t_assert( 'do kosza: wstrzymane i z nieudaną płatnością też; data wpłaty jako znacznik czasu (klasyczne zamówienia)', array( $D::do_kosza( array( $k( 100, 'a@example.com', 'on-hold' ), $para[1] ), $ident ), $D::do_kosza( array( $k( 100, 'a@example.com', 'wc-failed' ), $k( 101, 'a@example.com', 'completed', '2026-12-10 09:00:00', (string) gmmktime( 10, 5, 0, 12, 10, 2026 ) ) ), $ident ) ), array_fill( 0, 2, array( 'kosz' => array( 100 => 101 ), 'pominiete' => array() ) ) );
t_assert( 'error: zamówienie założone po wpłacie za bliźniaka to nowe zamówienie, nie dubel', $D::do_kosza( array( $k( 100, 'a@example.com', 'wc-pending', '2026-12-10 10:06:00' ), $para[1] ), $ident ), array( 'kosz' => array(), 'pominiete' => array() ) );
t_assert( 'error: oba nieopłacone, oba opłacone, opłacony bez daty wpłaty, anulowane → nic do kosza', array( $D::do_kosza( array( $para[0], $k( 101, 'a@example.com', 'wc-on-hold' ) ), $ident ), $D::do_kosza( array( $k( 100, 'a@example.com', 'wc-processing', '2026-12-10 10:00:00', '2026-12-10 10:01:00' ), $para[1] ), $ident ), $D::do_kosza( array( $para[0], $k( 101, 'a@example.com', 'wc-processing' ) ), $ident ), $D::do_kosza( array( $k( 100, 'a@example.com', 'wc-cancelled' ), $para[1] ), $ident ) ), array_fill( 0, 4, array( 'kosz' => array(), 'pominiete' => array() ) ) );
t_assert( 'error: dubel, który jest już w paczce druku, zostaje (osobna lista)', $D::do_kosza( $para, $ident, array( 100 => true ) ), array( 'kosz' => array(), 'pominiete' => array( 100 => 101 ) ) );

/* --- znaczki, wpłata, czas, paczki */
t_assert( 'znaczek: para z nieopłaconym zamówieniem oznaczona po obu stronach', $D::znaczki( $para, $ident ), $ident );
t_assert( 'error: dwa opłacone identyczne zamówienia to dwa komplety — bez znaczka', $D::znaczki( array( $k( 100, 'a@example.com', 'wc-completed' ), $para[1] ), $ident ), array() );
t_assert( 'wpłata: z oczekującego, wstrzymanego i nieudanego na opłacone (z przedrostkiem wc- i bez)', array( $D::czy_wplata( 'pending', 'processing' ), $D::czy_wplata( 'wc-on-hold', 'wc-completed' ), $D::czy_wplata( 'failed', 'processing' ) ), array( true, true, true ) );
t_assert( 'error: w trakcie → zakończone, oczekujące → wstrzymane, oczekujące → anulowane to nie wpłata', array( $D::czy_wplata( 'processing', 'completed' ), $D::czy_wplata( 'pending', 'on-hold' ), $D::czy_wplata( 'pending', 'cancelled' ) ), array( false, false, false ) );
t_assert( 'czas wpłaty: świeża wpłata bez daty w zamówieniu → teraz', $D::czas_wplaty( '', '2026-12-10 12:00:00' ), '2026-12-10 12:00:00' );
t_assert( 'error: zamówienie opłacone dawniej (tylko przestawiony status) → dawna data, nie „teraz”', $D::czas_wplaty( '2026-12-01 09:00:00', '2026-12-10 12:00:00' ), '2026-12-01 09:00:00' );
t_assert( 'czas: data z bazy bez zmian, znacznik czasu przeliczony na GMT', array( $D::czas( '2026-12-10 10:05:00' ), $D::czas( (string) gmmktime( 10, 5, 0, 12, 10, 2026 ) ) ), array( '2026-12-10 10:05:00', '2026-12-10 10:05:00' ) );
t_assert( 'error: brak daty, data zerowa, śmieci, tablica → pusto', array_map( array( $D, 'czas' ), array( '', null, '0000-00-00 00:00:00', 'wczoraj', array( 'x' ) ) ), array( '', '', '', '', '' ) );
t_assert( 'paczki druku: numery zamówień sklepu z rekordów; zamówienia z galerii (G12) i śmieci pominięte', $D::w_paczkach( array( '2471,G12, 2480', '2480,0,x', null ) ), array( 2471 => true, 2480 => true ) );

/* --- pasek i znaczek na liście */
require_once dirname( __DIR__ ) . '/admin/class-fz-duble-panel.php';
$P = 'FotoZlecenia_Duble_Panel';
t_assert( 'pasek: liczba zamówień z polską odmianą', array_map( array( $P, 'ile' ), array( 1, 2, 5, 12, 22 ) ), array( '1 zamówienie bez wpłaty to dubel zamówienia już opłaconego', '2 zamówienia bez wpłaty to duble zamówień już opłaconych', '5 zamówień bez wpłaty to duble zamówień już opłaconych', '12 zamówień bez wpłaty to duble zamówień już opłaconych', '22 zamówienia bez wpłaty to duble zamówień już opłaconych' ) );
t_assert( 'pasek: przy każdym dublu numer opłaconego zamówienia', $P::pary( array( 2471 => 2472, 2480 => 2472 ) ), '#2471 (opłacone: #2472), #2480 (opłacone: #2472)' );
t_assert( 'po przycisku: ile trafiło do kosza i powód przy każdym, które zostało', $P::podsumowanie( 2, array( 2480 => 'Zamówienie nie czeka już na wpłatę — zostaje.' ) ), 'Do kosza przeniesiono: 2. #2480: Zamówienie nie czeka już na wpłatę — zostaje.' );
t_assert( 'error: nie było czego przenosić → komunikat zamiast „przeniesiono: 0”', $P::podsumowanie( 0, array() ), 'Nie ma już dubli do przeniesienia.' );
$zal = array( 'znaczki' => array( 100 => array( 101 ), 101 => array( 100 ) ), 'kosz' => array( 100 => 101 ), 'pominiete' => array() );
t_assert( 'znaczek: nieopłacony dubel oznaczony jako zbędny i z numerem bliźniaka; opłacony bliźniak zwykłym znaczkiem', array( str_contains( $P::znaczek_html( 100, $zal ), 'fz-dubel-zbedny' ), str_contains( $P::znaczek_html( 100, $zal ), 'data-fz-dubel="101"' ), str_contains( $P::znaczek_html( 101, $zal ), 'fz-dubel-zbedny' ), str_contains( $P::znaczek_html( 101, $zal ), '⧉ dubel' ) ), array( true, true, false, true ) );
t_assert( 'error: zamówienie bez identycznego bliźniaka nie dostaje znaczka', $P::znaczek_html( 102, $zal ), '' );
