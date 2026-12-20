<?php
/**
 * Raport miesięczny według daty wpłaty (2.24.0): zamówienie trafia do miesiąca, w którym bank zaksięgował wpłatę,
 * nie do miesiąca zakupu. Zwroty osobno albo — po zaznaczeniu — pomniejszają przychód miesiąca. Dane zmyślone.
 */

declare(strict_types=1);

require_once __DIR__ . '/pomocnicy-wplaty.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wplaty-dopasowanie.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-raport-miesieczny.php';

$fz_rm_zam = array(
	fz_zam( '15', '2026-11-29', 120.00 ),
	fz_zam( '16', '2026-11-30', 30.00, 'Kasia Lis' ),              // zakup 30.11, wpłata 01.12 → grudzień
	fz_zam( '146', '2026-12-14', 80.00, 'Ewa Zielińska' ),
	fz_zam( '146', '2026-12-14', 40.00, 'Ewa Zielińska' ),
	fz_zam( '12', '2026-12-01', 55.50, 'Piotr Wiśniewski' ),
	fz_zam( '40', '2026-12-10', 25.00, 'Tomasz Mazur' ),           // bez wpłaty na wyciągu
	fz_zam( '50', '2026-10-10', 60.00, 'Adam Wójcik' ),            // zakup poza okresem wyciągu, bez wpłaty
	fz_zam( '51', '2026-11-20', 70.00, 'Marek Zając' ),            // listopad, ale przed pierwszą operacją wyciągu (30.11)
	fz_zam( '60', '2026-12-20', 45.00, 'Olga Krawczyk' ),          // grudzień, ale po ostatniej operacji wyciągu (14.12)
);
$fz_rm_ops = array(
	fz_op( '2026-11-30', 12000, 'Zamówienie nr 15' ),
	fz_op( '2026-12-01', 3000, 'ZAMOWIENIE NR 16' ),
	fz_op( '2026-12-02', 5550, 'Opłata', 'PIOTR WISNIEWSKI' ),
	fz_op( '2026-12-03', 9900, 'Płatność BLIK 03.12.2026 Nr transakcji 12345678901', 'Nieznany Nadawca' ),
	fz_op( '2026-12-05', -4000, 'Zwrot nr 146', 'Ewa Zielińska' ),
	fz_op( '2026-12-14', 12000, 'Zamowienie nr 146' ),
);
$fz_rm = FotoZlecenia_Raport_Miesieczny::zestaw( $fz_rm_ops, $fz_rm_zam, false );
$fz_rm_mies = array_column( $fz_rm, null, 'miesiac' );

t_assert( 'miesiące z wyciągu, od najstarszego', array_column( $fz_rm, 'miesiac' ), array( '2026-11', '2026-12' ) );
t_assert( 'okres wyciągu w miesiącu (listopad: tylko 30.11)', array( $fz_rm_mies['2026-11']['od'], $fz_rm_mies['2026-11']['do'] ), array( '2026-11-30', '2026-11-30' ) );
t_assert( 'listopad: tylko zamówienie zaksięgowane w listopadzie', array_column( $fz_rm_mies['2026-11']['oplacone'], 'numer' ), array( '15' ) );
t_assert( 'grudzień: zamówienie z 30.11 opłacone 01.12 jest w grudniu, wiersze po dacie wpłaty', array_column( $fz_rm_mies['2026-12']['oplacone'], 'numer' ), array( '16', '12', '146' ) );
t_assert(
	'wiersz: data wpłaty, data zakupu, numer, klient, netto, wpłata, sposób płatności, bez uwag, status ze sklepu (2.25.0: kolumna „Status” księgowej)',
	$fz_rm_mies['2026-12']['oplacone'][0],
	array( 'data_wplaty' => '2026-12-01', 'data_zakupu' => '2026-11-30', 'numer' => '16', 'klient' => 'Kasia Lis', 'netto' => 3000, 'wplata' => 3000, 'platnosc' => 'Fluent Cart — galeria Motylki', 'uwagi' => '', 'status' => 'Opłacone', 'oczekuje' => false )
);
t_assert( 'suma przychodu netto miesiąca (zamówienie w dwóch częściach liczone raz, w całości)', array( $fz_rm_mies['2026-11']['suma_netto'], $fz_rm_mies['2026-12']['suma_netto'] ), array( 12000, 20550 ) );
t_assert( 'zwroty osobno: lista zwrotów jest, przychód bez zmian', array( $fz_rm_mies['2026-12']['zwroty'][0]['numer'], $fz_rm_mies['2026-12']['zwroty'][0]['kwota'], $fz_rm_mies['2026-12']['suma_zwrotow'], $fz_rm_mies['2026-12']['przychod'] ), array( '146', 4000, 4000, 20550 ) );
t_assert( 'wpływ bez zamówienia — w miesiącu wpływu, poza sumą', array_column( $fz_rm_mies['2026-12']['bez_zamowienia'], 'kwota' ), array( 9900 ) );
t_assert( 'zamówienie z miesiąca bez wpłaty na wyciągu — lista do sprawdzenia; sprzed i po okresie wyciągu — pominięte', array( array_column( $fz_rm_mies['2026-12']['bez_wplaty'], 'numer' ), $fz_rm_mies['2026-11']['bez_wplaty'] ), array( array( '40' ), array() ) );

$fz_rm_p = array_column( FotoZlecenia_Raport_Miesieczny::zestaw( $fz_rm_ops, $fz_rm_zam, true ), null, 'miesiac' );
t_assert( 'pomniejszenie o zwroty: przychód grudnia = 205,50 − 40,00', array( $fz_rm_p['2026-12']['suma_netto'], $fz_rm_p['2026-12']['przychod'] ), array( 20550, 16550 ) );
t_assert( 'error: pusty wyciąg — brak miesięcy', FotoZlecenia_Raport_Miesieczny::zestaw( array(), $fz_rm_zam, false ), array() );

$fz_rm_uwagi = static fn ( array $ops, array $zam ): array => array_column( FotoZlecenia_Raport_Miesieczny::zestaw( $ops, $zam, false )[0]['oplacone'], 'uwagi', 'numer' );
t_assert( 'uwaga: wpłata inna niż zamówienie', $fz_rm_uwagi( array( fz_op( '2026-12-01', 10000, 'Zamówienie nr 15' ) ), $fz_rm_zam )[15], 'Wpłacono 100,00 zł, zamówienie 120,00 zł' );
t_assert(
	'uwaga: dwie wpłaty za jedno zamówienie — miesiąc pierwszej, wpłata zsumowana',
	FotoZlecenia_Raport_Miesieczny::zestaw( array( fz_op( '2026-12-01', 6000, 'Zamówienie nr 15 część 1' ), fz_op( '2026-12-04', 6000, 'Zamówienie nr 15 reszta' ) ), $fz_rm_zam, false )[0]['oplacone'][0]['wplata'] . ' | ' . $fz_rm_uwagi( array( fz_op( '2026-12-01', 6000, 'Zamówienie nr 15 część 1' ), fz_op( '2026-12-04', 6000, 'Zamówienie nr 15 reszta' ) ), $fz_rm_zam )[15],
	'12000 | Wpłaty: 2 (01.12.2026, 04.12.2026)'
);
t_assert( 'uwaga: jeden przelew za dwa zamówienia, kwota się zgadza', $fz_rm_uwagi( array( fz_op( '2026-12-01', 15000, 'Zamówienie nr 15 i nr 16' ) ), $fz_rm_zam ), array( 15 => 'Jeden przelew 150,00 zł za zamówienia: 15, 16', 16 => 'Jeden przelew 150,00 zł za zamówienia: 15, 16' ) );
t_assert( 'uwaga: jeden przelew za dwa zamówienia, kwota się nie zgadza', $fz_rm_uwagi( array( fz_op( '2026-12-01', 14000, 'Zamówienie nr 15 i nr 16' ) ), $fz_rm_zam )[16], 'Jeden przelew 140,00 zł za zamówienia: 15, 16 (razem 150,00 zł)' );

// Przelew przyszedł, a w sklepie zamówienie dalej czeka na wpłatę (fotograf jej jeszcze nie potwierdził).
$fz_rm_czeka = FotoZlecenia_Raport_Miesieczny::zestaw(
	array( fz_op( '2026-12-02', 4000, 'Zamówienie nr 70' ), fz_op( '2026-12-20', 100, 'Odsetki' ) ),
	array( fz_zam( '70', '2026-12-01', 40.00 ) + array( 'oczekuje' => true ), fz_zam( '71', '2026-12-03', 25.00, 'Ola Kot' ) + array( 'oczekuje' => true ) ),
	false
);
t_assert(
	'czeka na wpłatę w sklepie, a przelew jest na wyciągu — przychód miesiąca wpłaty; dla księgowej „Opłacone” bez uwagi, „potwierdź wpłatę” idzie do arkusza kontroli (2.25.0)',
	array( array_column( $fz_rm_czeka[0]['oplacone'] ?? array(), 'numer' ), $fz_rm_czeka[0]['oplacone'][0]['uwagi'] ?? null, $fz_rm_czeka[0]['oplacone'][0]['status'] ?? null, $fz_rm_czeka[0]['oplacone'][0]['oczekuje'] ?? null, $fz_rm_czeka[0]['suma_netto'] ?? null ),
	array( array( '70' ), '', 'Opłacone', true, 4000 )
);
t_assert( 'error: czekające na wpłatę bez przelewu nie trafia do „bez wpłaty” (to stan zwykły, nie rozbieżność)', $fz_rm_czeka[0]['bez_wplaty'] ?? null, array() );

/* --- 2.25.0: zwrot nadpłaty (klient zapłacił kilka razy) nie jest zwrotem sprzedaży — przychód liczył zamówienie raz */
$fz_rm_nad = FotoZlecenia_Raport_Miesieczny::zestaw(
	array(
		fz_op( '2026-12-14', 6500, 'ZAMOWIENIE NR 144', 'Jan Kowalski', 'n1' ),
		fz_op( '2026-12-14', 6500, 'ZAMOWIENIE 144', 'Jan Kowalski', 'n2' ),
		fz_op( '2026-12-14', 6500, 'ZAMOWIENIE NR 144', 'Jan Kowalski', 'n3' ),
		fz_op( '2026-12-14', -6500, 'ZAMOWIENIE 144', 'Jan Kowalski', 'n4' ),
		fz_op( '2026-12-14', -6500, 'ZAMOWIENIE NR 144', 'Jan Kowalski', 'n5' ),
	),
	array( fz_zam( '144', '2026-12-13', 65.00 ) ),
	true
);
t_assert( 'nadpłata: 3 wpłaty po 65 zł, 2 wróciły — przychód 65 zł i zero zwrotów sprzedaży, także przy „pomniejszają przychód”', array( $fz_rm_nad[0]['suma_netto'], $fz_rm_nad[0]['zwroty'], $fz_rm_nad[0]['przychod'] ), array( 6500, array(), 6500 ) );
t_assert( 'nadpłata: uwaga w wierszu zamówienia — wpłaty jednego dnia zliczone, zwrot nadpłaty z kwotą i datą, bez „Wpłacono … zł”', $fz_rm_nad[0]['oplacone'][0]['uwagi'], 'Wpłaty: 3 (3 × 14.12.2026); zwrot nadpłaty: 2 × 65,00 zł (14.12.2026)' );

$fz_rm_cz = FotoZlecenia_Raport_Miesieczny::zestaw(
	array(
		fz_op( '2026-12-01', 10000, 'Zamówienie nr 15', 'Jan Kowalski', 'c1' ),
		fz_op( '2026-12-02', 3000, 'Zamówienie nr 15 dopłata', 'Jan Kowalski', 'c2' ),
		fz_op( '2026-12-05', -5000, 'Zwrot zamówienie nr 15', 'Jan Kowalski', 'c3' ),
	),
	array( fz_zam( '15', '2026-11-30', 100.00 ) ),
	true
);
t_assert( 'zwrot 50 zł przy nadpłacie 30 zł: 30 zł to zwrot nadpłaty, 20 zł zwrot sprzedaży — tylko on pomniejsza przychód', array( array_column( $fz_rm_cz[0]['zwroty'], 'kwota' ), $fz_rm_cz[0]['suma_netto'], $fz_rm_cz[0]['przychod'] ), array( array( 2000 ), 10000, 8000 ) );
t_assert( 'uwaga przy zamówieniu: obie wpłaty, zwrot nadpłaty i zwrot', $fz_rm_cz[0]['oplacone'][0]['uwagi'], 'Wpłaty: 2 (01.12.2026, 02.12.2026); zwrot nadpłaty: 30,00 zł (05.12.2026); zwrot: 20,00 zł (05.12.2026)' );
t_assert(
	'wiersz zwrotu sprzedaży: data zwrotu, data zakupu zamówienia i uwaga „Zwrot do zamówienia” z datą wpłaty',
	array_intersect_key( $fz_rm_cz[0]['zwroty'][0], array_flip( array( 'data', 'numer', 'kwota', 'netto', 'data_zakupu', 'uwagi' ) ) ),
	array( 'data' => '2026-12-05', 'numer' => '15', 'kwota' => 2000, 'netto' => 2000, 'data_zakupu' => '2026-11-30', 'uwagi' => 'Zwrot do zamówienia nr 15 (wpłata 01.12.2026)' )
);

/* --- 2.25.0: przelewy własne i wewnętrzne nie należą do sklepu — nie ma ich nawet w „do sprawdzenia” */
$fz_rm_wl = FotoZlecenia_Raport_Miesieczny::zestaw(
	array( fz_op( '2026-12-01', 5000, 'Przelew własny', 'Mój Kadr' ), fz_op( '2026-12-02', 2000, 'PRZELEW WEWNETRZNY' ), fz_op( '2026-12-03', 3000, 'Za sesję Ani' ) ),
	array(),
	false
);
t_assert( 'przelew własny i wewnętrzny — poza raportem; obcy wpływ bez zamówienia zostaje do sprawdzenia', array_column( $fz_rm_wl[0]['bez_zamowienia'], 'kwota' ), array( 3000 ) );
