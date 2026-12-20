<?php
/**
 * Plik raportu miesięcznego według wpłat. 2.25.0: XLSX w układzie zestawienia, którego oczekuje księgowa — arkusz
 * „2026.12” na każdy miesiąc, gotowy do druku (A4 poziomo, podział stron, sumy z przeniesieniem; zob.
 * `FotoZlecenia_Raport_Miesieczny_Arkusz`), a na końcu „Kontrola (nie drukuj)”: podsumowanie miesięcy i to, co
 * fotograf sprawdza sam (wpłata do potwierdzenia w sklepie, wpływy bez zamówienia, zamówienia bez wpłaty). CSV —
 * te same tabele jedna pod drugą.
 *
 * Tekst z wyciągu i z zamówień (tytuł przelewu wpisuje obca osoba, nazwisko — klient w kasie) nie może stać się formułą
 * ani znacznikiem: w XLSX idzie jako surowy tekst, w CSV z apostrofem przed „=”, „+”, „-”, „@”. Kwoty w XLSX to
 * liczby („205.50”, Excel liczy sumy), w CSV „205,50”.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Raport_Miesieczny_Eksport {

    const KONTROLA = 'Kontrola (nie drukuj)';

    /** @var bool XLSX (true) albo CSV — ustawiane na czas budowy arkusza kontrolnego. */
    private static $xlsx = true;

    /** „Zestawienie-transakcji-2026.12.xlsx” (jak plik księgowej) albo z zakresem: „…-2026.11-2026.12.xlsx”. */
    public static function nazwa_pliku( array $miesiace, $rozszerzenie ) {
        $od = str_replace( '-', '.', $miesiace[0]['miesiac'] );
        $do = str_replace( '-', '.', end( $miesiace )['miesiac'] );
        return 'Zestawienie-transakcji-' . ( $od === $do ? $od : $od . '-' . $do ) . '.' . $rozszerzenie;
    }

    /** Skoroszyt: arkusz na każdy miesiąc w układzie księgowej, na końcu arkusz kontrolny. */
    public static function plik( array $miesiace, array $firma ) {
        require_once __DIR__ . '/class-fz-xlsx.php';
        $plik = FotoZlecenia_Xlsx::create( 'Zestawienie transakcji' );
        foreach ( $miesiace as $m ) {
            $arkusz = FotoZlecenia_Raport_Miesieczny_Arkusz::miesiac( $m, $firma );
            $plik->addSheet( $arkusz['wiersze'], $arkusz['nazwa'] );
            foreach ( $arkusz['scalone'] as $zakres ) {
                $plik->mergeCells( $zakres );
            }
            foreach ( FotoZlecenia_Raport_Miesieczny_Arkusz::SZEROKOSCI as $kolumna => $szerokosc ) {
                $plik->setColWidth( $kolumna, $szerokosc );
            }
            $plik->wydruk( $arkusz['podzialy'], FotoZlecenia_Raport_Miesieczny_Arkusz::WIERSZ_NAGLOWKOW );
        }
        $plik->addSheet( self::kontrola( $miesiace, true ), self::KONTROLA );
        $plik->setAuthor( '' !== (string) ( $firma['name'] ?? '' ) ? (string) $firma['name'] : 'FotoZlecenia' );
        return $plik;
    }

    /** Wysyła plik do przeglądarki i kończy żądanie. */
    public static function pobierz( array $miesiace, array $firma, $format ) {
        if ( 'csv' === $format ) {
            self::wyslij_csv( self::csv( $miesiace ), self::nazwa_pliku( $miesiace, 'csv' ) );
        }
        self::plik( $miesiace, $firma )->downloadAs( self::nazwa_pliku( $miesiace, 'xlsx' ) );
        exit;
    }

    /**
     * CSV: każdy miesiąc — tabela zestawienia i RAZEM (przy zwrotach „osobno” jeszcze tabela zwrotów), potem arkusz
     * kontrolny. Żaden wiersz nie zaczyna się od „=” — Excel wziąłby go za formułę.
     *
     * @return list<list<string|int>>
     */
    public static function csv( array $miesiace ) {
        $wiersze = array();
        foreach ( $miesiace as $m ) {
            $wiersze[] = array( 'Miesiąc: ' . str_replace( '-', '.', $m['miesiac'] ) );
            $wiersze[] = FotoZlecenia_Raport_Miesieczny_Arkusz::NAGLOWKI;
            $pola      = FotoZlecenia_Raport_Miesieczny_Arkusz::pola( $m );
            foreach ( $pola as $p ) {
                $wiersze[] = array( $p[0], $p[1], self::tekst( $p[2], false ), self::tekst( $p[3], false ), FotoZlecenia_Raport_Miesieczny::zl( $p[4] ), $p[5], $p[6], self::tekst( $p[7], false ) );
            }
            $wiersze[] = array( '', '', '', 'RAZEM', FotoZlecenia_Raport_Miesieczny::zl( array_sum( array_column( $pola, 4 ) ) ) );
            if ( ! $m['pomniejszone'] && array() !== $m['zwroty'] ) {
                $wiersze[] = array( 'ZWROTY — wykazane osobno, nie pomniejszają przychodu' );
                foreach ( $m['zwroty'] as $z ) {
                    $wiersze[] = array( $z['data_zakupu'], $z['numer'], 'Zwrot', self::tekst( $z['klient'], false ), FotoZlecenia_Raport_Miesieczny::zl( $z['netto'] ), 'przelew', $z['data'], self::tekst( $z['uwagi'], false ) );
                }
                $wiersze[] = array( '', '', '', 'RAZEM ZWROTY', FotoZlecenia_Raport_Miesieczny::zl( $m['suma_zwrotow'] ) );
            }
            $wiersze[] = array();
        }
        $wiersze[] = array( self::KONTROLA );
        return array_merge( $wiersze, self::kontrola( $miesiace, false ) );
    }

    private static function wyslij_csv( array $wiersze, $nazwa ) {
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $nazwa . '"' );
        header( 'Cache-Control: no-store' );
        $wyjscie = fopen( 'php://output', 'w' );
        fwrite( $wyjscie, "\xEF\xBB\xBF" );
        foreach ( $wiersze as $w ) {
            fwrite( $wyjscie, self::csv_linia( $w ) );
        }
        fclose( $wyjscie );
        exit;
    }

    /**
     * Wiersz CSV bez znaku ucieczki (RFC 4180, jak czyta Excel). Domyślny `\` w fputcsv nie podwaja cudzysłowu po
     * odwrotnym ukośniku: tytuł `x\";=1+1;"` wychodziłby z pola i „=1+1” stałoby w osobnej komórce jako formuła.
     */
    public static function csv_linia( array $wiersz ) {
        $pamiec = fopen( 'php://memory', 'w+' );
        fputcsv( $pamiec, $wiersz, ';', '"', '' );
        rewind( $pamiec );
        $linia = (string) stream_get_contents( $pamiec );
        fclose( $pamiec );
        return $linia;
    }

    /* ---------------------------------------------------------------- arkusz kontrolny */

    /** Podsumowanie miesięcy i trzy listy do sprawdzenia — dla fotografa, nie dla księgowej. @return list<list<string|int>> */
    public static function kontrola( array $miesiace, $xlsx ) {
        self::$xlsx = (bool) $xlsx;
        $pomniejsz  = ! empty( $miesiace[0]['pomniejszone'] );
        $wiersze    = array(
            array( self::etykieta( 'ARKUSZ KONTROLNY — dla Ciebie, nie do druku i nie dla księgowej' ) ),
            array( 'Zamówienie liczy się w miesiącu, w którym bank zaksięgował wpłatę (wyciąg MT940). Przelewy własne i wewnętrzne oraz wydatki spoza sklepu są pominięte.' ),
            array( $pomniejsz ? 'Zwroty pomniejszają przychód miesiąca, w którym wyszły z konta.' : 'Zwroty są wykazane osobno i nie pomniejszają przychodu.' ),
            array(),
            self::naglowki( array( 'Miesiąc', 'Okres wyciągu', 'Zamówień', 'Przychód netto [zł]', 'Zwroty netto [zł]', $pomniejsz ? 'Przychód po zwrotach [zł]' : 'Przychód miesiąca [zł]', 'Do potwierdzenia w sklepie', 'Wpływy bez zamówienia', 'Zamówienia bez wpłaty' ) ),
        );
        $potwierdz = array();
        $wplywy    = array();
        $bez       = array();
        foreach ( $miesiace as $m ) {
            $czeka     = array_values( array_filter( $m['oplacone'], static fn ( array $z ): bool => ! empty( $z['oczekuje'] ) ) );
            // „2026.11” tekstem — bez tego Excel czyta liczbę 2026,11.
            $wiersze[] = array( self::tekst( str_replace( '-', '.', $m['miesiac'] ) ), FotoZlecenia_Raport_Miesieczny::data_pl( $m['od'] ) . ' – ' . FotoZlecenia_Raport_Miesieczny::data_pl( $m['do'] ), count( $m['oplacone'] ), self::kwota( $m['suma_netto'] ), self::kwota( $m['suma_zwrotow'] ), self::kwota( $m['przychod'] ), count( $czeka ), count( $m['bez_zamowienia'] ), count( $m['bez_wplaty'] ) );
            foreach ( $czeka as $z ) {
                $potwierdz[] = array( $z['data_wplaty'], $z['numer'], self::tekst( $z['klient'] ), self::kwota( $z['wplata'] ) );
            }
            foreach ( $m['bez_zamowienia'] as $o ) {
                $wplywy[] = array( $o['data'], self::kwota( $o['kwota'] ), self::tekst( $o['tytul'] ), self::tekst( $o['kontrahent'] ) );
            }
            foreach ( $m['bez_wplaty'] as $z ) {
                $bez[] = array( $z['data_zakupu'], $z['numer'], self::tekst( $z['klient'] ), self::kwota( $z['brutto'] ), self::tekst( $z['platnosc'] ) );
            }
        }
        return array_merge(
            $wiersze,
            self::sekcja( 'DO POTWIERDZENIA W SKLEPIE', 'Pieniądze są na koncie, a zamówienie w sklepie dalej „czeka na wpłatę” — potwierdź wpłatę. W zestawieniu jest już jako opłacone.', array( 'Data wpłaty', 'Nr zam.', 'Klient', 'Wpłata [zł]' ), $potwierdz ),
            self::sekcja( 'WPŁYWY BEZ ZAMÓWIENIA — poza zestawieniem', 'Wpłata za zamówienie, którego sklep nie zna (np. bez numeru w tytule), albo pieniądze spoza sklepu.', array( 'Data wpływu', 'Kwota [zł]', 'Tytuł przelewu', 'Nadawca' ), $wplywy ),
            self::sekcja( 'ZAMÓWIENIA BEZ WPŁATY NA WYCIĄGU — poza zestawieniem', 'Opłacone w sklepie, a przelewu nie ma: inna forma płatności albo pieniądze jeszcze nie doszły.', array( 'Data zakupu', 'Nr zam.', 'Klient', 'Kwota [zł]', 'Sposób płatności' ), $bez )
        );
    }

    private static function sekcja( $tytul, $opis, array $naglowki, array $wiersze ) {
        $sekcja = array( array(), array( self::etykieta( $tytul ) ), array( $opis ), self::naglowki( $naglowki ) );
        return array_merge( $sekcja, array() === $wiersze ? array( array( 'Brak.' ) ) : $wiersze );
    }

    /* ---------------------------------------------------------------- komórki */

    /** Grosze → liczba dla XLSX („205.50”) albo kwota po polsku dla CSV („205,50”). */
    private static function kwota( $grosze ) {
        return self::$xlsx ? sprintf( '%.2F', $grosze / 100 ) : FotoZlecenia_Raport_Miesieczny::zl( $grosze );
    }

    /** Nasz napis (pogrubiony w XLSX). */
    private static function etykieta( $napis ) {
        return self::$xlsx ? '<b>' . $napis . '</b>' : $napis;
    }

    private static function naglowki( array $napisy ) {
        return array_map( array( __CLASS__, 'etykieta' ), $napisy );
    }

    /** Tekst z zewnątrz (wyciąg, zamówienie): bez formuł i znaczników. */
    private static function tekst( $tekst, $xlsx = null ) {
        $tekst = (string) $tekst;
        if ( null === $xlsx ? self::$xlsx : $xlsx ) {
            return "\0" . $tekst;
        }
        return 1 === preg_match( '/^[=+\-@\t\r]/', $tekst ) ? "'" . $tekst : $tekst;
    }
}
