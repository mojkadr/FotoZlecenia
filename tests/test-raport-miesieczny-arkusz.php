<?php
/**
 * Arkusz miesiąca w układzie księgowej (2.25.0): firma i miesiąc u góry, tabela, na końcu każdej drukowanej strony
 * SUMA STRONY / Z PRZENIESIENIA / RAZEM z numerem strony, pod ostatnią — podpis. Dane zmyślone.
 */

declare(strict_types=1);

require_once __DIR__ . '/pomocnicy-wplaty.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wplaty-dopasowanie.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-raport-miesieczny.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-raport-miesieczny-arkusz.php';

/** Komórka bez znaczników SimpleXLSXGen i encji — to, co zobaczy księgowa (formuła: wartość policzona). */
function fz_ra_tekst( string $komorka ): string {
	if ( 1 === preg_match( '~<f v="([^"]*)">~', $komorka, $m ) ) {
		return $m[1];
	}
	return html_entity_decode( strip_tags( $komorka ), ENT_QUOTES, 'UTF-8' );
}

/** Wiersz arkusza (numer jak w Excelu, od 1) jako teksty komórek. */
function fz_ra_wiersz( array $arkusz, int $nr ): array {
	return array_map( 'fz_ra_tekst', $arkusz['wiersze'][ $nr - 1 ] ?? array() );
}

/** Numer wiersza (od 1), w którym kolumna $kol (od 0) ma tekst $tekst; kolejne trafienia przez $ktory. */
function fz_ra_gdzie( array $arkusz, int $kol, string $tekst, int $ktory = 1 ): int {
	foreach ( $arkusz['wiersze'] as $i => $w ) {
		if ( fz_ra_tekst( (string) ( $w[ $kol ] ?? '' ) ) === $tekst && 0 === --$ktory ) {
			return $i + 1;
		}
	}
	return 0;
}

$fz_ra_firma = array( 'name' => 'Mój Kadr Test', 'address' => 'ul. Testowa 1, 00-001 Miasto', 'nip' => '1234567890', 'regon' => '' );
$fz_ra_m     = FotoZlecenia_Raport_Miesieczny::zestaw(
	array(
		fz_op( '2026-12-01', 12000, 'Zamówienie nr 15' ),
		fz_op( '2026-12-03', 3000, 'ZAMOWIENIE NR 16' ),
		fz_op( '2026-12-05', -1000, 'Zwrot zamówienie nr 16' ),
	),
	array( fz_zam( '15', '2026-11-29', 120.00 ), fz_zam( '16', '2026-11-30', 30.00, 'Kasia Lis' ) ),
	false
)[0];
$fz_ra = FotoZlecenia_Raport_Miesieczny_Arkusz::miesiac( $fz_ra_m, $fz_ra_firma );

t_assert( 'nazwa arkusza jak u księgowej: „2026.12”', $fz_ra['nazwa'], '2026.12' );
t_assert( 'firma w scalonym B2:D2 (nazwa, adres, NIP — każde w swojej linii), miesiąc w B3:D3', array( fz_ra_wiersz( $fz_ra, 2 )[1], fz_ra_wiersz( $fz_ra, 3 )[1], array_slice( $fz_ra['scalone'], 0, 2 ) ), array( "Mój Kadr Test\nul. Testowa 1, 00-001 Miasto\nNIP: 1234567890", 'Miesiąc: GRUDZIEŃ 2026', array( 'B2:D2', 'B3:D3' ) ) );
t_assert( 'nagłówki tabeli w wierszu 6 — kolumny zestawienia księgowej', fz_ra_wiersz( $fz_ra, 6 ), array( 'Data zakupu', 'Nr zam.', 'Status', 'Klient', 'Przychód netto [zł]', 'Sposób płatności', 'Data płatności', 'Uwagi' ) );
t_assert(
	'tabela od najnowszej płatności; zwrot (osobno) w uwagach zamówienia; kwota liczbą, sposób płatności „przelew”',
	array( fz_ra_wiersz( $fz_ra, 7 ), fz_ra_wiersz( $fz_ra, 8 )[1] ),
	array( array( '2026-11-30', '16', 'Opłacone', 'Kasia Lis', '30.00', 'przelew', '2026-12-03', 'zwrot: 10,00 zł (05.12.2026)' ), '15' )
);
t_assert( 'kwota z formatem „zł”, data z formatem rrrr-mm-dd (liczby, nie tekst — Excel liczy i sortuje)', array( strpos( $fz_ra['wiersze'][6][4], 'nf="#,##0.00\ &quot;zł&quot;"' ) > 0, strpos( $fz_ra['wiersze'][6][0], 'nf="yyyy\-mm\-dd"' ) > 0 ), array( true, true ) );
t_assert(
	'blok sum: SUMA STRONY to SUM z tabeli, Z PRZENIESIENIA 0 na pierwszej stronie, RAZEM = obie, numer strony',
	array( fz_ra_wiersz( $fz_ra, 10 ), fz_ra_wiersz( $fz_ra, 11 )[3] . ' ' . fz_ra_wiersz( $fz_ra, 11 )[4], fz_ra_wiersz( $fz_ra, 12 )[3] . ' ' . fz_ra_wiersz( $fz_ra, 12 )[4] . ' ' . fz_ra_wiersz( $fz_ra, 12 )[6], strpos( $fz_ra['wiersze'][9][4], '>SUM(E7:E8)</f>' ) > 0, strpos( $fz_ra['wiersze'][11][4], '>E10+E11</f>' ) > 0 ),
	array( array( ' ', ' ', ' ', 'SUMA STRONY', '150.00', ' ', ' ' ), 'Z PRZENIESIENIA 0.00', 'RAZEM 150.00 1z2', true, true )
);
t_assert( 'podpis pod RAZEM po trzech pustych wierszach, scalony D:E', array( fz_ra_wiersz( $fz_ra, 16 )[3], end( $fz_ra['scalone'] ) ), array( 'podpis Przedsiębiorcy', 'D16:E16' ) );
t_assert(
	'zwroty osobno: własna strona po podpisie (podział stron po wierszu podpisu), tabela zwrotów i RAZEM ZWROTY',
	array( $fz_ra['podzialy'], $fz_ra['strony'], fz_ra_wiersz( $fz_ra, 17 )[0], fz_ra_wiersz( $fz_ra, 19 ), fz_ra_wiersz( $fz_ra, 21 )[3] . ' ' . fz_ra_wiersz( $fz_ra, 21 )[4] . ' ' . fz_ra_wiersz( $fz_ra, 21 )[6] ),
	array( array( 16 ), 2, 'ZWROTY — wykazane osobno, nie pomniejszają przychodu', array( '2026-11-30', '16', 'Zwrot', 'Kasia Lis', '10.00', 'przelew', '2026-12-05', 'Zwrot do zamówienia nr 16 (wpłata 03.12.2026)' ), 'RAZEM ZWROTY 10.00 2z2' )
);

/* --- zwroty pomniejszają przychód: w tabeli, z minusem; jedna strona */
$fz_ra_p = FotoZlecenia_Raport_Miesieczny_Arkusz::miesiac(
	FotoZlecenia_Raport_Miesieczny::zestaw( array( fz_op( '2026-12-03', 3000, 'Zamówienie nr 16' ), fz_op( '2026-12-05', -1000, 'Zwrot nr 16' ) ), array( fz_zam( '16', '2026-11-30', 30.00, 'Kasia Lis' ) ), true )[0],
	$fz_ra_firma
);
t_assert(
	'pomniejszają: zwrot w tabeli z kwotą na minusie i statusem „Zwrot”, SUMA STRONY już po zwrocie, bez strony zwrotów',
	array( fz_ra_wiersz( $fz_ra_p, 7 ), fz_ra_wiersz( $fz_ra_p, 10 )[4], $fz_ra_p['strony'], $fz_ra_p['podzialy'] ),
	array( array( '2026-11-30', '16', 'Zwrot', 'Kasia Lis', '-10.00', 'przelew', '2026-12-05', 'Zwrot do zamówienia nr 16 (wpłata 03.12.2026)' ), '20.00', 1, array() )
);

/* --- podział na strony: 40 zamówień po jednej linii */
$fz_ra_ops = array();
$fz_ra_zam = array();
for ( $i = 1; $i <= 40; $i++ ) {
	$fz_ra_ops[] = fz_op( sprintf( '2026-12-%02d', 1 + intdiv( $i - 1, 2 ) ), 1000 + $i, 'Zamówienie nr ' . ( 100 + $i ), 'Jan Kowalski', 'p' . $i );
	$fz_ra_zam[] = fz_zam( (string) ( 100 + $i ), '2026-11-30', ( 1000 + $i ) / 100 );
}
$fz_ra_d = FotoZlecenia_Raport_Miesieczny_Arkusz::miesiac( FotoZlecenia_Raport_Miesieczny::zestaw( $fz_ra_ops, $fz_ra_zam, false )[0], $fz_ra_firma );
// Strona 1: 135 pt nagłówka + 18 × 15 + 60 sum ≤ 470. Dalej: 30 + n × 15 + 60 — ale ostatnia musi zmieścić podpis (60).
t_assert( '40 zamówień: 3 strony (18 + 21 + 1 — ostatnia musi pomieścić podpis), podziały po wierszach RAZEM', array( $fz_ra_d['strony'], $fz_ra_d['podzialy'], fz_ra_wiersz( $fz_ra_d, 28 )[3], fz_ra_wiersz( $fz_ra_d, 53 )[3] ), array( 3, array( 28, 53 ), 'RAZEM', 'RAZEM' ) );
t_assert(
	'strona 2: Z PRZENIESIENIA = RAZEM strony 1 (formuła), RAZEM narasta, numer „2z3”',
	array( strpos( $fz_ra_d['wiersze'][51][4], '>E28</f>' ) > 0, fz_ra_wiersz( $fz_ra_d, 52 )[4], fz_ra_wiersz( $fz_ra_d, 28 )[6], fz_ra_wiersz( $fz_ra_d, 53 )[6], fz_ra_wiersz( $fz_ra_d, 58 )[6] ),
	array( true, fz_ra_wiersz( $fz_ra_d, 28 )[4], '1z3', '2z3', '3z3' )
);
t_assert( 'RAZEM ostatniej strony = suma wszystkich zamówień; podpis pod nim', array( fz_ra_wiersz( $fz_ra_d, 58 )[4], fz_ra_wiersz( $fz_ra_d, 62 )[3] ), array( sprintf( '%.2F', array_sum( range( 1001, 1040 ) ) / 100 ), 'podpis Przedsiębiorcy' ) );

/* --- wysokość wiersza z długich uwag, tekst z zewnątrz bez znaczników */
$fz_ra_w = FotoZlecenia_Raport_Miesieczny_Arkusz::miesiac(
	FotoZlecenia_Raport_Miesieczny::zestaw(
		array( fz_op( '2026-12-01', 9000, 'Zamówienia nr 15, nr 16, nr 18' ), fz_op( '2026-12-02', 500, 'ZAMOWIENIE 17' ) ),
		array( fz_zam( '15', '2026-11-29', 30.00 ), fz_zam( '16', '2026-11-29', 30.00 ), fz_zam( '18', '2026-11-29', 30.00 ), fz_zam( '17', '2026-11-30', 5.00, '<f>1+1</f> =HYPERLINK("x")' ) ),
		false
	)[0],
	$fz_ra_firma
);
t_assert(
	'uwaga „Jeden przelew 90,00 zł za zamówienia: 15, 16, 18” (48 znaków, 23 na linię kolumny Uwagi) — wiersz 45 pt; krótki — 15 pt',
	array( fz_ra_wiersz( $fz_ra_w, 8 )[1], strpos( $fz_ra_w['wiersze'][7][4], 'height="45"' ) > 0, strpos( $fz_ra_w['wiersze'][6][4], 'height="15"' ) > 0 ),
	array( '18', true, true )
);
t_assert( 'error: klient „<f>1+1</f>” — tekst w <raw> z encjami, nie formuła (jedyne <f> w arkuszu to sumy)', array( fz_ra_wiersz( $fz_ra_w, 7 )[3], strpos( $fz_ra_w['wiersze'][6][3], '<raw>&lt;f&gt;' ) > 0, strpos( $fz_ra_w['wiersze'][6][3], '<f>' ) ), array( '<f>1+1</f> =HYPERLINK("x")', true, false ) );

/* --- error: miesiąc bez zamówień (same wpływy do sprawdzenia) — jedna pusta strona z sumą 0, bez formuły */
$fz_ra_0 = FotoZlecenia_Raport_Miesieczny_Arkusz::miesiac( FotoZlecenia_Raport_Miesieczny::zestaw( array( fz_op( '2026-12-03', 3000, 'Za sesję Ani' ) ), array(), false )[0], $fz_ra_firma );
t_assert( 'error: miesiąc bez zamówień — SUMA STRONY 0.00 (bez SUM z pustego zakresu), 1 strona, bez podziałów', array( fz_ra_wiersz( $fz_ra_0, 8 )[4], strpos( $fz_ra_0['wiersze'][7][4], '<f' ), $fz_ra_0['strony'], $fz_ra_0['podzialy'] ), array( '0.00', false, 1, array() ) );
