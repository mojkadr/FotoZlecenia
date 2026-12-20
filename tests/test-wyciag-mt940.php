<?php
/**
 * Czytnik wyciągu MT940 (2.24.0): operacje z datą księgowania, kwotą w groszach ze znakiem, tytułem i kontrahentem;
 * saldo otwarcia + obroty = saldo zamknięcia, inaczej plik jest odrzucany. Dane zmyślone — układ jak w ING (CP852,
 * dwa pola :86: na operację, podpola ~20–~25 tytułu, ~32 nadawca, informacje rachunku po :62F:).
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/wp-error.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wyciag-mt940.php';

/** Wyciąg w układzie ING; operacje to gotowe linie :61:/:86: (CRLF jak w pliku banku). */
function fz_mt940( string $operacje, string $otwarcie = 'C261130PLN100,00', string $zamkniecie = 'C261201PLN219,50' ): string {
	return ":20:MT940\r\n:25:/PL00000000000000000000000000\r\n:28C:00001\r\n:60F:$otwarcie\r\n" . $operacje
		. ":62F:$zamkniecie\r\n:64:$zamkniecie\r\n:86:NAZWA RACHUNKU: KONTO TESTOWE\r\n:86:WALUTA: PLN\r\n-";
}

function fz_mt940_operacja( string $linia61, string $tytul, string $kontrahent ): string {
	return ":61:$linia61\r\n:86:034\r\n:86:034~00IBNK~20$tytul\r\n~21~22\r\n~23~24\r\n~25\r\n~3010500000~310000000000000000\r\n~32$kontrahent\r\n~34034\r\n~38PL00000000000000000000000000\r\n";
}

$fz_wplata = fz_mt940_operacja( '2611301130C120,00S03400000000001', "Zam\xA2wienie nr 15", "Jan Kowalski" ); // ó w CP852
$fz_oplata = fz_mt940_operacja( '2612011201D0,50S07300000000002', "Op\x88ata za przelew", 'Bank' );           // ł w CP852
$fz_wynik  = FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata . $fz_oplata ) );
$fz_ops    = is_array( $fz_wynik ) ? $fz_wynik['operacje'] : array();

t_assert( 'MT940: dwie operacje z wyciągu', count( $fz_ops ), 2 );
t_assert(
	'MT940: wpływ — data księgowania, kwota w groszach, tytuł i nadawca po polsku (CP852 → UTF-8)',
	array_map( static fn ( array $o ): array => array_diff_key( $o, array( 'klucz' => 1 ) ), $fz_ops ),
	array(
		array( 'data' => '2026-11-30', 'kwota' => 12000, 'tytul' => 'Zamówienie nr 15', 'kontrahent' => 'Jan Kowalski' ),
		array( 'data' => '2026-12-01', 'kwota' => -50, 'tytul' => 'Opłata za przelew', 'kontrahent' => 'Bank' ),
	)
);
t_assert( 'MT940: każda operacja ma własny klucz (do odrzucania powtórek z drugiego pliku)', 2 === count( array_unique( array_column( $fz_ops, 'klucz' ) ) ) && 1 === preg_match( '/^[0-9a-f]{32}$/', (string) ( $fz_ops[0]['klucz'] ?? '' ) ), true );

/** Kod błędu albo '' — żeby asercja pokazała, co przyszło zamiast błędu. */
function fz_mt940_kod( mixed $wynik ): string {
	return is_wp_error( $wynik ) ? $wynik->get_error_code() : '';
}

// Kompletność: saldo otwarcia + operacje = saldo zamknięcia.
t_assert( 'error: saldo zamknięcia o grosz inne — plik niekompletny, odrzucony', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata . $fz_oplata, 'C261130PLN100,00', 'C261201PLN219,49' ) ) ), 'fotozlecenia_mt940_saldo' );
t_assert( 'error: brak jednej operacji (urwany plik) — odrzucony', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata ) ) ), 'fotozlecenia_mt940_saldo' );
t_assert( 'saldo otwarcia na minusie (D) liczy się ze znakiem', fz_mt940_pierwsza( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata, 'D261130PLN20,00', 'C261201PLN100,00' ) ) )['kwota'] ?? null, 12000 );
t_assert( 'error: nieczytelne saldo — odrzucony', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata, 'C261130PLN100.00' ) ) ), 'fotozlecenia_mt940_saldo' );

// Nie MT940 / pusty / zepsuty.
t_assert( 'error: CSV z banku zamiast MT940', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( "\"Data transakcji\";\"Data księgowania\";\"Tytuł\"\n2026-11-30;2026-11-30;\"Zamówienie nr 15\"" ) ), 'fotozlecenia_mt940_format' );
t_assert( 'error: wyciąg bez operacji', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( '', 'C261130PLN100,00', 'C261201PLN100,00' ) ) ), 'fotozlecenia_mt940_puste' );
t_assert( 'error: nieczytelna linia :61: — odrzucony, nie po cichu pominięty', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( fz_mt940_operacja( '26113X1130C120,00S034', 'Zamowienie nr 15', 'Jan Kowalski' ), 'C261130PLN100,00', 'C261201PLN100,00' ) ) ), 'fotozlecenia_mt940_operacja' );
t_assert( 'error: nieistniejąca data (31.11) — odrzucony', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( fz_mt940_operacja( '2611311131C120,00S034', 'Zamowienie nr 15', 'Jan Kowalski' ), 'C261130PLN100,00', 'C261201PLN220,00' ) ) ), 'fotozlecenia_mt940_operacja' );
t_assert( 'error: plik ponad 5 MB', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( str_repeat( 'x', FotoZlecenia_Wyciag_Mt940::MAKS_ROZMIAR + 1 ) ) ), 'fotozlecenia_mt940_rozmiar' );

// Układ pól.
/** Pierwsza operacja z wyciągu albo ['blad' => kod] — błąd czytnika ma dać FAIL, nie przerwać testów. */
function fz_mt940_pierwsza( mixed $wynik ): array {
	return is_array( $wynik ) ? $wynik['operacje'][0] : array( 'blad' => fz_mt940_kod( $wynik ) );
}
$fz_jedna = static fn ( string $operacja, string $zamkniecie = 'C261201PLN220,00' ): array => fz_mt940_pierwsza( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $operacja, 'C261130PLN100,00', $zamkniecie ) ) );
t_assert( 'informacje o rachunku po :62F: nie doklejają się do tytułu ostatniej operacji', $fz_ops[1]['tytul'] . '|' . $fz_ops[1]['kontrahent'], 'Opłata za przelew|Bank' );
t_assert( 'tytuł rozbity przez bank na ~20 i ~21 w pół liczby — sklejony', $fz_jedna( ":61:2611301130C120,00S034\r\n:86:034~20Zamowienie nr 1\r\n~215 Ola~32Jan Kowalski\r\n" )['tytul'], 'Zamowienie nr 15 Ola' );
t_assert( 'data księgowania (MMDD) zamiast daty waluty, przez Nowy Rok', $fz_jedna( ":61:2612310102C120,00S034\r\n:86:034~20Zamowienie nr 15\r\n" )['data'], '2027-01-02' );
t_assert( 'bez daty księgowania — data waluty', $fz_jedna( ":61:261130C120,00S034\r\n:86:034~20Zamowienie nr 15\r\n" )['data'], '2026-11-30' );
t_assert( 'storno uznania (RC) zmniejsza saldo', $fz_jedna( ":61:2611301130RC20,00S034\r\n:86:034~20Storno\r\n", 'C261201PLN80,00' )['kwota'], -2000 );
t_assert( 'storno obciążenia (RD) zwiększa saldo', $fz_jedna( ":61:2611301130RD20,00S034\r\n:86:034~20Storno\r\n", 'C261201PLN120,00' )['kwota'], 2000 );
t_assert( ':86: bez podpól (inny bank) — cały tekst jako tytuł', $fz_jedna( ":61:2611301130C120,00S034\r\n:86:PRZELEW ZAMOWIENIE NR 15\r\n JAN KOWALSKI\r\n" ), array( 'data' => '2026-11-30', 'kwota' => 12000, 'tytul' => 'PRZELEW ZAMOWIENIE NR 15 JAN KOWALSKI', 'kontrahent' => '', 'klucz' => md5( "2611301130C120,00S034\nPRZELEW ZAMOWIENIE NR 15\n JAN KOWALSKI" ) ) );
t_assert( 'podpola ze znakiem ? (inny bank): tytuł i nadawca', array_intersect_key( $fz_jedna( ":61:2611301130C120,00S034\r\n:86:020?00PRZELEW?20Zamowienie nr 15?32Jan Kowalski\r\n" ), array( 'tytul' => 1, 'kontrahent' => 1 ) ), array( 'tytul' => 'Zamowienie nr 15', 'kontrahent' => 'Jan Kowalski' ) );

// Kodowanie.
t_assert( 'CP1250 (inny bank): „ł” i „ó” po polsku', $fz_jedna( ":61:2611301130C120,00S034\r\n:86:034~20Op\xB3ata za zam\xF3wienie 15\r\n" )['tytul'], 'Opłata za zamówienie 15' );
t_assert( 'UTF-8 bez zmian (także z BOM na początku pliku)', ( fz_mt940_pierwsza( FotoZlecenia_Wyciag_Mt940::czytaj( "\xEF\xBB\xBF" . fz_mt940( ":61:2611301130C120,00S034\r\n:86:034~20Opłata za zamówienie 15\r\n", 'C261130PLN100,00', 'C261201PLN220,00' ) ) )['tytul'] ?? '' ), 'Opłata za zamówienie 15' );

// Kilka wyciągów w pliku i kilka plików.
$fz_dwa = FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata, 'C261130PLN100,00', 'C261130PLN220,00' ) . "\r\n" . fz_mt940( $fz_oplata, 'C261201PLN220,00', 'C261201PLN219,50' ) );
t_assert( 'dwa wyciągi dzienne w jednym pliku — saldo sprawdzane dla każdego', count( $fz_dwa['operacje'] ?? array() ), 2 );
t_assert( 'error: drugi wyciąg w pliku z błędnym saldem — cały plik odrzucony', fz_mt940_kod( FotoZlecenia_Wyciag_Mt940::czytaj( fz_mt940( $fz_wplata, 'C261130PLN100,00', 'C261130PLN220,00' ) . "\r\n" . fz_mt940( $fz_oplata, 'C261201PLN220,00', 'C261201PLN219,00' ) ) ), 'fotozlecenia_mt940_saldo' );
$fz_scalone = FotoZlecenia_Wyciag_Mt940::scal( array( array( $fz_ops[1], $fz_ops[0] ), array( $fz_ops[0] ) ) );
t_assert( 'scal: ta sama operacja z dwóch plików liczy się raz, od najstarszej', array_column( $fz_scalone, 'data' ), array( '2026-11-30', '2026-12-01' ) );
t_assert( 'scal: dwie różne wpłaty tego samego dnia na tę samą kwotę zostają obie', count( FotoZlecenia_Wyciag_Mt940::scal( array( array( $fz_ops[0] ), array( array( 'klucz' => 'inny' ) + $fz_ops[0] ) ) ) ), 2 );
t_assert(
	'scal: dwie identyczne operacje w JEDNYM pliku (bank bez numeru referencyjnego) zostają obie; ten sam plik drugi raz nic nie dodaje',
	array( count( FotoZlecenia_Wyciag_Mt940::scal( array( array( $fz_ops[0], $fz_ops[0] ) ) ) ), count( FotoZlecenia_Wyciag_Mt940::scal( array( array( $fz_ops[0], $fz_ops[0] ), array( $fz_ops[0], $fz_ops[0] ) ) ) ) ),
	array( 2, 2 )
);
