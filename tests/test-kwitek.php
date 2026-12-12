<?php
/**
 * Połączenie z Kwitkiem (2.18.0): adres i klucz z formularza, odczyt odpowiedzi i decyzja „ponowić czy nie”.
 * Żądania do prawdziwego Kwitka: tests/kwitek-proba/ (osobno — potrzebuje repo Kwitka i bazy).
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/wp-error.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-kwitek.php';

/* --- adres */
t_assert( 'adres: sam host z https; wklejone „/panel”, ukośnik i wielkie litery odpadają, port zostaje', array_map( array( 'FotoZlecenia_Kwitek', 'adres' ), array( 'https://kwitek.work', ' https://Kwitek.work/panel?x=1 ', 'https://kwitek.example:8443/' ) ), array( 'https://kwitek.work', 'https://kwitek.work', 'https://kwitek.example:8443' ) );
t_assert( 'adres: http tylko na tym samym serwerze (próby)', array( FotoZlecenia_Kwitek::adres( 'http://127.0.0.1:3041' ), FotoZlecenia_Kwitek::adres( 'http://kwitek.work' ) ), array( 'http://127.0.0.1:3041', '' ) );
t_assert( 'error: bez schematu, z hasłem w adresie, inny protokół, spacja w hoście, tablica, pusty → odrzucony', array_map( array( 'FotoZlecenia_Kwitek', 'adres' ), array( 'kwitek.work', 'https://a:b@kwitek.work', 'ftp://kwitek.work', 'https://kwi tek.work', array( 'https://kwitek.work' ), '' ) ), array( '', '', '', '', '', '' ) );

/* --- klucz */
$kw_klucz = 'kw_' . str_repeat( 'aB3_-', 8 ) . 'xyz';
t_assert( 'klucz: poprawny przechodzi (spacje z kopiowania odpadają), puste pole = zostaje zapisany', array( FotoZlecenia_Kwitek::klucz( " $kw_klucz\n" ), FotoZlecenia_Kwitek::klucz( '' ) ), array( $kw_klucz, '' ) );
t_assert( 'error: klucz ucięty, za długi, bez „kw_”, ze spacją w środku → odrzucony', array_map( array( 'FotoZlecenia_Kwitek', 'klucz' ), array( substr( $kw_klucz, 0, -1 ), $kw_klucz . 'a', 'xx_' . substr( $kw_klucz, 3 ), substr( $kw_klucz, 0, 20 ) . ' ' . substr( $kw_klucz, 21 ) ) ), array( null, null, null, null ) );

/* --- zapis ustawień (2.18.1): zapisany klucz idzie w nagłówku pod zapisany adres */
require_once __DIR__ . '/stubs/sklep.php';
$GLOBALS['fz_opcje'][ FotoZlecenia_Kwitek::OPCJA ] = array();
$kw_zapis = static fn ( string $adres, string $klucz, bool $usun = false ): array => array( FotoZlecenia_Kwitek::zapisz( $adres, $klucz, $usun, false ), $GLOBALS['fz_opcje'][ FotoZlecenia_Kwitek::OPCJA ]['adres'] ?? '-', FotoZlecenia_Kwitek::wlaczone() );
t_assert( 'zapis: klucz z adresem, potem bez klucza pod tym samym adresem → klucz zostaje', array( $kw_zapis( 'https://kwitek.work', $kw_klucz ), $kw_zapis( 'https://kwitek.work', '' ) ), array( array( true, 'https://kwitek.work', true ), array( true, 'https://kwitek.work', true ) ) );
t_assert( 'error: nowy adres bez klucza → nic nie zapisane, klucz nie pójdzie pod cudzy serwer', $kw_zapis( 'https://obcy.example', '' ), array( false, 'https://kwitek.work', true ) );
t_assert( 'nowy adres z kluczem wklejonym od nowa albo z usunięciem klucza → zapisane', array( $kw_zapis( 'https://kwitek.example', $kw_klucz ), $kw_zapis( 'https://obcy.example', '', true ) ), array( array( true, 'https://kwitek.example', true ), array( true, 'https://obcy.example', false ) ) );

/* --- co dalej po błędzie */
t_assert( 'brak odpowiedzi, 429, 500, 502 → ponów później, kolejka czeka', array_map( static function ( $h ) { return FotoZlecenia_Kwitek::dalej( $h, 'X' ); }, array( 0, 429, 500, 502 ) ), array( 'siec', 'siec', 'siec', 'siec' ) );
t_assert( 'zły klucz → stop kolejki do poprawy ustawień', FotoZlecenia_Kwitek::dalej( 401, 'BRAK_DOSTEPU' ), 'klucz' );
t_assert( 'program księgowy niepodpięty, milczy (503) albo pracuje → czeka ten dokument, nie cała kolejka', array( FotoZlecenia_Kwitek::dalej( 409, 'BRAK_PROGRAMU_KSIEGOWEGO' ), FotoZlecenia_Kwitek::dalej( 503, 'PROGRAM_KSIEGOWY_NIEDOSTEPNY' ), FotoZlecenia_Kwitek::dalej( 409, 'FAKTURA_W_TOKU' ) ), array( 'czeka', 'czeka', 'czeka' ) );
t_assert( 'error: odmowa treści i danych → bez ponawiania', array( FotoZlecenia_Kwitek::dalej( 409, 'INNA_TRESC' ), FotoZlecenia_Kwitek::dalej( 400, 'NIEPOPRAWNE_DANE' ), FotoZlecenia_Kwitek::dalej( 422, 'ODMOWA_PROGRAMU_KSIEGOWEGO' ) ), array( 'stop', 'stop', 'stop' ) );

/* --- odpowiedź */
t_assert( 'odpowiedź: dane z koperty', FotoZlecenia_Kwitek::odczytaj( 201, '{"data":{"id":"a","numer":"PS/1/12/2026"},"error":null}' ), array( 'id' => 'a', 'numer' => 'PS/1/12/2026' ) );
$kw_blad = FotoZlecenia_Kwitek::odczytaj( 422, '{"data":null,"error":{"code":"STAWKA_U_ZWOLNIONEGO","message":"Sprzedawca jest zwolniony z VAT."}}' );
t_assert( 'error: odmowa Kwitka → kod, powód po polsku i decyzja', array( $kw_blad->get_error_code(), $kw_blad->get_error_message(), $kw_blad->get_error_data()['dalej'] ), array( 'STAWKA_U_ZWOLNIONEGO', 'Sprzedawca jest zwolniony z VAT.', 'stop' ) );
$kw_obce = array_map( static function ( $o ) { $b = FotoZlecenia_Kwitek::odczytaj( $o[0], $o[1] ); return is_wp_error( $b ) ? $b->get_error_data()['dalej'] : 'dane'; }, array( array( 502, '<html>Bad gateway</html>' ), array( 200, '' ), array( 200, '{"ok":true}' ), array( 404, '<html>Nie ma</html>' ) ) );
t_assert( 'error: strona tunelu, pusta treść, cudzy JSON, cudze 404 → „nie odpowiada Kwitek”, ponów później', $kw_obce, array( 'siec', 'siec', 'siec', 'siec' ) );
