<?php
/**
 * Plik raportu miesięcznego (2.25.0): arkusz na każdy miesiąc w układzie księgowej, gotowy do druku (A4 poziomo,
 * podziały stron, wiersz nagłówków na każdej stronie), i arkusz „Kontrola (nie drukuj)”. Sprawdzamy gotowy plik XLSX
 * rozpakowany w teście (bez ZipArchive — SimpleXLSXGen pakuje sam, deflate albo bez kompresji). Tekst z wyciągu i
 * z zamówień nie może stać się formułą ani znacznikiem. Dane zmyślone.
 */

declare(strict_types=1);

require_once __DIR__ . '/pomocnicy-wplaty.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wplaty-dopasowanie.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-raport-miesieczny.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-raport-miesieczny-arkusz.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-raport-miesieczny-eksport.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-xlsx.php';

/** Pliki z archiwum ZIP (lokalne nagłówki po kolei; SimpleXLSXGen nie używa deskryptorów danych). @return array<string, string> */
function fz_re_rozpakuj( string $zip ): array {
	$pliki = array();
	$poz   = 0;
	while ( "PK\x03\x04" === substr( $zip, $poz, 4 ) ) {
		$h    = unpack( 'vmetoda/vczas/vdata/Vcrc/Vskompr/Vpelny/vnazwa/vextra', substr( $zip, $poz + 8, 22 ) );
		$dane = substr( $zip, $poz + 30 + $h['nazwa'] + $h['extra'], $h['skompr'] );
		$pliki[ substr( $zip, $poz + 30, $h['nazwa'] ) ] = 8 === $h['metoda'] ? (string) gzinflate( $dane ) : $dane;
		$poz += 30 + $h['nazwa'] + $h['extra'] + $h['skompr'];
	}
	return $pliki;
}

/** Wiersz z listy wierszy CSV/kontroli, którego pierwsza komórka zaczyna się od $poczatek (bez znaczników). */
function fz_re_wiersz( array $wiersze, string $poczatek ): array {
	foreach ( $wiersze as $wiersz ) {
		if ( isset( $wiersz[0] ) && 0 === strpos( strip_tags( ltrim( (string) $wiersz[0], "\0" ) ), $poczatek ) ) {
			return $wiersz;
		}
	}
	return array();
}

$fz_re_mies = FotoZlecenia_Raport_Miesieczny::zestaw(
	array(
		fz_op( '2026-11-30', 12000, 'Zamówienie nr 15' ),
		fz_op( '2026-12-01', 3000, 'ZAMOWIENIE NR 16' ),
		fz_op( '2026-12-02', 4000, 'Zamówienie nr 70' ),
		fz_op( '2026-12-03', 9900, '=HYPERLINK("http://zly.example","klik")', '<f>1+1</f> Nadawca' ),
		fz_op( '2026-12-05', -1000, 'Zwrot nr 16' ),
	),
	array( fz_zam( '15', '2026-11-29', 120.00 ), fz_zam( '16', '2026-11-30', 30.00, 'Kasia Lis' ), array( 'status' => 'Czeka na wpłatę', 'oczekuje' => true ) + fz_zam( '70', '2026-12-01', 40.00, '=1+1 Ola' ) ),
	false
);
$fz_firma = array( 'name' => "Mój Kadr Test's", 'address' => 'ul. Testowa 1', 'nip' => '1234567890', 'regon' => '' );

t_assert( 'nazwa pliku jak u księgowej, z zakresem miesięcy', FotoZlecenia_Raport_Miesieczny_Eksport::nazwa_pliku( $fz_re_mies, 'xlsx' ), 'Zestawienie-transakcji-2026.11-2026.12.xlsx' );
t_assert( 'nazwa pliku — jeden miesiąc', FotoZlecenia_Raport_Miesieczny_Eksport::nazwa_pliku( array( $fz_re_mies[1] ), 'csv' ), 'Zestawienie-transakcji-2026.12.csv' );

/* --- gotowy plik XLSX */
$fz_re_zip = fz_re_rozpakuj( (string) FotoZlecenia_Raport_Miesieczny_Eksport::plik( $fz_re_mies, $fz_firma ) );
preg_match_all( '~<sheet name="([^"]+)"~', $fz_re_zip['xl/workbook.xml'] ?? '', $fz_re_nazwy );
t_assert( 'arkusze: miesiąc po miesiącu („2026.11”), na końcu kontrolny', $fz_re_nazwy[1], array( '2026.11', '2026.12', 'Kontrola (nie drukuj)' ) );
preg_match_all( '~<definedName name="_xlnm.Print_Titles" localSheetId="(\d+)">([^<]+)</definedName>~', $fz_re_zip['xl/workbook.xml'] ?? '', $fz_re_tyt, PREG_SET_ORDER );
t_assert( 'wiersz nagłówków (6) na każdej drukowanej stronie arkuszy miesięcy; kontrolny bez', array_map( static fn ( array $t ): string => $t[1] . ' ' . $t[2], $fz_re_tyt ), array( "0 '2026.11'!$6:$6", "1 '2026.12'!$6:$6" ) );
$fz_re_s2 = $fz_re_zip['xl/worksheets/sheet2.xml'] ?? '';
t_assert(
	'arkusz miesiąca: A4 poziomo, scalona firma i miesiąc, szerokości kolumn jak u księgowej',
	array( strpos( $fz_re_s2, '<pageSetup paperSize="9" orientation="landscape"/>' ) > 0, strpos( $fz_re_s2, '<mergeCell ref="B2:D2"/>' ) > 0, strpos( $fz_re_s2, '<col min="4" max="4" width="28.4" customWidth="1" />' ) > 0 ),
	array( true, true, true )
);
t_assert( 'arkusz kontrolny bez ustawień wydruku', strpos( $fz_re_zip['xl/worksheets/sheet3.xml'] ?? 'pageSetup', 'pageSetup' ), false );
preg_match_all( '~<f>([^<]*)</f>~', $fz_re_s2 . ( $fz_re_zip['xl/worksheets/sheet3.xml'] ?? '' ), $fz_re_f );
t_assert(
	'error: jedyne formuły w pliku to nasze sumy — „<f>1+1</f>” i „=HYPERLINK” z wyciągu i od klienta są tekstem',
	array( array() !== $fz_re_f[1], array_values( array_filter( $fz_re_f[1], static fn ( string $f ): bool => 1 !== preg_match( '/^(SUM\(E\d+:E\d+\)|E\d+(\+E\d+)?)$/', $f ) ) ), strpos( $fz_re_zip['xl/sharedStrings.xml'] ?? '', '&lt;f&gt;1+1&lt;/f&gt; Nadawca' ) > 0, strpos( $fz_re_zip['xl/sharedStrings.xml'] ?? '', '=HYPERLINK("http://zly.example"' ) > 0 ),
	array( true, array(), true, true )
);

/* --- arkusz kontrolny */
$fz_re_k = FotoZlecenia_Raport_Miesieczny_Eksport::kontrola( $fz_re_mies, false );
t_assert( 'kontrola: wiersz miesiąca — okres wyciągu, zamówień, przychód, zwroty, do potwierdzenia, do sprawdzenia', fz_re_wiersz( $fz_re_k, '2026.12' ), array( '2026.12', '01.12.2026 – 05.12.2026', 2, '70,00', '10,00', '70,00', 1, 1, 0 ) );
t_assert( 'kontrola: zamówienie „czeka na wpłatę” z przelewem na wyciągu — do potwierdzenia w sklepie; klient z „=” z apostrofem', fz_re_wiersz( $fz_re_k, '2026-12-02' ), array( '2026-12-02', '70', "'=1+1 Ola", '40,00' ) );
t_assert( 'error: tytuł „=HYPERLINK(…)” w CSV z apostrofem — Excel nie wykona formuły', fz_re_wiersz( $fz_re_k, '2026-12-03' )[2] ?? null, "'=HYPERLINK(\"http://zly.example\",\"klik\")" );
t_assert( 'kontrola: pusta lista — „Brak.”', fz_re_wiersz( $fz_re_k, 'Brak.' ), array( 'Brak.' ) );
t_assert( 'kontrola (XLSX): tekst z wyciągu surowy (\0), kwota liczbą', fz_re_wiersz( FotoZlecenia_Raport_Miesieczny_Eksport::kontrola( $fz_re_mies, true ), '2026-12-03' ), array( '2026-12-03', '99.00', "\0=HYPERLINK(\"http://zly.example\",\"klik\")", "\0<f>1+1</f> Nadawca" ) );

/* --- CSV */
$fz_re_c = FotoZlecenia_Raport_Miesieczny_Eksport::csv( $fz_re_mies );
t_assert( 'CSV: miesiąc, nagłówki księgowej, wiersze od najnowszej płatności, RAZEM', array( fz_re_wiersz( $fz_re_c, 'Miesiąc: 2026.12' ), fz_re_wiersz( $fz_re_c, '2026-12-01' ) ), array( array( 'Miesiąc: 2026.12' ), array( '2026-12-01', '70', 'Opłacone', "'=1+1 Ola", '40,00', 'przelew', '2026-12-02', '' ) ) );
t_assert(
	'CSV: zwroty osobno pod RAZEM grudnia, z uwagą „Zwrot do zamówienia”, i RAZEM ZWROTY',
	array( array_slice( array_values( array_filter( $fz_re_c, static fn ( array $w ): bool => 'Zwrot' === ( $w[2] ?? '' ) ) )[0] ?? array(), 4 ), array_values( array_filter( $fz_re_c, static fn ( array $w ): bool => 'RAZEM ZWROTY' === ( $w[3] ?? '' ) ) )[0][4] ?? null ),
	array( array( '10,00', 'przelew', '2026-12-05', 'Zwrot do zamówienia nr 16 (wpłata 01.12.2026)' ), '10,00' )
);
t_assert( 'error: żaden wiersz CSV nie zaczyna się od „=” (Excel wziąłby go za formułę)', array_values( array_filter( $fz_re_c, static fn ( array $w ): bool => 1 === preg_match( '/^[=+\-@]/', (string) ( $w[0] ?? '' ) ) ) ), array() );
t_assert(
	'error: CSV bez znaku ucieczki — tytuł `opis\";=1+1;"` zostaje w jednym polu (cudzysłów podwojony, „=1+1” nie wychodzi do osobnej komórki)',
	FotoZlecenia_Raport_Miesieczny_Eksport::csv_linia( array( 'a', 'opis\";=1+1;"', 'b' ) ),
	'a;"opis\"";=1+1;""";b' . "\n"
);

/* --- wydruk w XML: podziały stron i tytuły */
t_assert(
	'widok po dimension (bez niego Excel czyta wysokości wierszy ×0,8), podziały stron i A4 poziomo przed </worksheet> (po mergeCells — kolejność ze schematu)',
	FotoZlecenia_Xlsx::z_wydrukiem( '<worksheet><dimension ref="A1:H9"/><sheetData/><mergeCells count="1"><mergeCell ref="B2:D2"/></mergeCells></worksheet>', array( 28, 53 ) ),
	'<worksheet><dimension ref="A1:H9"/><sheetViews><sheetView workbookViewId="0"/></sheetViews><sheetData/><mergeCells count="1"><mergeCell ref="B2:D2"/></mergeCells><pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape"/><rowBreaks count="2" manualBreakCount="2"><brk id="28" max="16383" man="1"/><brk id="53" max="16383" man="1"/></rowBreaks></worksheet>'
);
t_assert( 'z komentarzami (legacyDrawing) — ustawienia wydruku przed nim; bez podziałów — bez rowBreaks; widok już jest — bez drugiego', FotoZlecenia_Xlsx::z_wydrukiem( '<worksheet><dimension ref="A1"/><sheetViews><sheetView workbookViewId="0" /></sheetViews><sheetData/><legacyDrawing r:id="rVMLCom" /></worksheet>', array() ), '<worksheet><dimension ref="A1"/><sheetViews><sheetView workbookViewId="0" /></sheetViews><sheetData/><pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape"/><legacyDrawing r:id="rVMLCom" /></worksheet>' );
t_assert( 'gotowy arkusz miesiąca ma dokładnie jeden widok, zaraz po dimension', array( substr_count( $fz_re_s2, '<sheetViews>' ), 1 === preg_match( '~<dimension [^>]*/><sheetViews><sheetView workbookViewId="0"/></sheetViews>~', $fz_re_s2 ) ), array( 1, true ) );
t_assert(
	'tytuły wydruku: nazwa arkusza w apostrofach (apostrof podwojony), poprzednie definedNames zastąpione — drugi zapis pliku ich nie dubluje',
	FotoZlecenia_Xlsx::z_tytulami( '<workbook><sheets>{SHEETS}</sheets><definedNames><definedName name="x">stare</definedName></definedNames></workbook>', array( 1 => array( "Ola's", 6 ) ) ),
	"<workbook><sheets>{SHEETS}</sheets><definedNames><definedName name=\"_xlnm.Print_Titles\" localSheetId=\"1\">'Ola''s'!\$6:\$6</definedName></definedNames></workbook>"
);
t_assert( 'error: bez tytułów — bez definedNames', FotoZlecenia_Xlsx::z_tytulami( '<workbook><sheets>{SHEETS}</sheets><definedNames><definedName name="x">stare</definedName></definedNames></workbook>', array() ), '<workbook><sheets>{SHEETS}</sheets></workbook>' );
