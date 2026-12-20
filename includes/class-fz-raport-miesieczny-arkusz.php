<?php
/**
 * Arkusz miesiąca w układzie, którego oczekuje księgowa (2.25.0; wzór: jej „Zestawienie transakcji 2025.05.xlsx”):
 * firma i miesiąc u góry, tabela Data zakupu | Nr zam. | Status | Klient | Przychód netto | Sposób płatności | Data
 * płatności | Uwagi, a każda drukowana strona kończy się blokiem SUMA STRONY / Z PRZENIESIENIA / RAZEM (formuły
 * i numer strony „1z3”). Pod ostatnim RAZEM — „podpis Przedsiębiorcy”. Zwroty „osobno” mają własną stronę
 * z RAZEM ZWROTY; „pomniejszają przychód” — stoją w tabeli z kwotą na minusie. Czysta logika: komórki w znacznikach
 * SimpleXLSXGen, scalone zakresy, wiersze podziału stron.
 *
 * Strony liczone wysokością. A4 poziomo z marginesami 0,75″ ma 487 pt — liczymy 470. Wiersz = 15 pt na linię, linie
 * szacowane w górę z szerokości kolumny (Klient i Uwagi się zawijają): przeszacowanie zostawia trochę bieli, a
 * niedoszacowanie kazałoby Excelowi złamać stronę w środku bloku sum.
 *
 * Tekst z zamówień i wyciągu idzie jako `<raw>` z encjami — bez formuł i znaczników, ale z wyrównaniem i ramką.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Raport_Miesieczny_Arkusz {

    const SZEROKOSCI = array( 1 => 11.7, 2 => 7.7, 3 => 14.0, 4 => 28.4, 5 => 12.0, 6 => 10.0, 7 => 11.0, 8 => 25.0 );
    const NAGLOWKI   = array( 'Data zakupu', 'Nr zam.', 'Status', 'Klient', 'Przychód netto [zł]', 'Sposób płatności', 'Data płatności', 'Uwagi' );
    const WIERSZ_NAGLOWKOW = 6;
    const STRONA     = 470;
    const LINIA      = 15;
    const NAGLOWEK   = 30; // wiersz nagłówków tabeli — powtarzany na każdej stronie
    const BLOK_SUM   = 60; // pusty wiersz + SUMA STRONY + Z PRZENIESIENIA + RAZEM
    const PODPIS     = 60; // 3 puste wiersze + podpis
    const KWOTA      = '#,##0.00\ &quot;zł&quot;';
    const DATA       = 'yyyy\-mm\-dd';
    const MIESIACE   = array( '01' => 'STYCZEŃ', '02' => 'LUTY', '03' => 'MARZEC', '04' => 'KWIECIEŃ', '05' => 'MAJ', '06' => 'CZERWIEC', '07' => 'LIPIEC', '08' => 'SIERPIEŃ', '09' => 'WRZESIEŃ', '10' => 'PAŹDZIERNIK', '11' => 'LISTOPAD', '12' => 'GRUDZIEŃ' );

    /**
     * @param array $m     miesiąc z `FotoZlecenia_Raport_Miesieczny::zestaw`
     * @param array $firma name, address, nip, regon
     * @return array{nazwa: string, wiersze: list<list<string>>, scalone: list<string>, podzialy: list<int>, strony: int}
     */
    public static function miesiac( array $m, array $firma ) {
        $wiersze = self::naglowek( $m, $firma );
        $scalone = array( 'B2:D2', 'B3:D3' );
        $strony  = self::strony( self::wiersze_tabeli( $m ), self::LINIA * 4 + self::linie_firmy( $firma ) * self::LINIA + self::NAGLOWEK );
        $zwroty  = $m['pomniejszone'] ? array() : $m['zwroty'];
        $ile     = count( $strony ) + ( array() === $zwroty ? 0 : 1 );
        $podzialy = array();
        $razem    = null; // wiersz i wartość RAZEM poprzedniej strony
        foreach ( $strony as $i => $strona ) {
            $pierwszy = count( $wiersze ) + 1;
            foreach ( $strona as $w ) {
                $wiersze[] = $w['komorki'];
            }
            $suma      = array_sum( array_column( $strona, 'kwota' ) );
            $wiersze   = array_merge( $wiersze, self::blok_sum( $pierwszy, count( $wiersze ), $suma, $razem, ( $i + 1 ) . 'z' . $ile ) );
            $razem     = array( count( $wiersze ), $suma + ( null === $razem ? 0 : $razem[1] ) );
            $podzialy[] = $razem[0];
        }
        array_pop( $podzialy ); // Po ostatniej stronie tabeli — podpis, bez podziału.
        $wiersze   = array_merge( $wiersze, array( array(), array(), array() ) );
        $wiersze[] = array( '', '', '', '<style border="thin none none none"><center>podpis Przedsiębiorcy</center></style>', '<style border="thin none none none"> </style>' );
        $scalone[] = 'D' . count( $wiersze ) . ':E' . count( $wiersze );
        if ( array() !== $zwroty ) {
            $podzialy[] = count( $wiersze );
            $wiersze    = array_merge( $wiersze, self::strona_zwrotow( $zwroty, count( $wiersze ) + 1, $ile . 'z' . $ile ) );
        }
        return array( 'nazwa' => str_replace( '-', '.', $m['miesiac'] ), 'wiersze' => $wiersze, 'scalone' => $scalone, 'podzialy' => $podzialy, 'strony' => $ile );
    }

    /** Wiersze 1–6: pusty, firma (scalona B:D), miesiąc (scalony B:D), dwa puste, nagłówki tabeli. */
    private static function naglowek( array $m, array $firma ) {
        $ramka = '<style border="thin"> </style>';
        $linie = self::linie_firmy( $firma );
        return array(
            array(),
            // Dane firmy z ustawień: nowe linie zostają (`<raw>` czyta jedną linię), znaczników nie ma (bez „<” i „>”).
            array( '', '<style border="thin" height="' . ( $linie * self::LINIA ) . '"><b><center><wraptext>' . str_replace( array( '<', '>' ), '', self::firma( $firma ) ) . '</wraptext></center></b></style>', $ramka, $ramka ),
            array( '', '<style border="thin"><center>Miesiąc: ' . self::MIESIACE[ substr( $m['miesiac'], 5, 2 ) ] . ' ' . substr( $m['miesiac'], 0, 4 ) . '</center></style>', $ramka, $ramka ),
            array(),
            array(),
            array_map( static fn ( string $n ): string => '<style border="thin" height="' . self::NAGLOWEK . '"><b><center><wraptext>' . $n . '</wraptext></center></b></style>', self::NAGLOWKI ),
        );
    }

    /** Nazwa, adres, NIP i REGON firmy — każde w swojej linii. */
    private static function firma( array $firma ) {
        $linie = array();
        foreach ( array( 'name' => '', 'address' => '', 'nip' => 'NIP: ', 'regon' => 'REGON: ' ) as $pole => $przed ) {
            if ( '' !== trim( (string) ( $firma[ $pole ] ?? '' ) ) ) {
                $linie[] = $przed . trim( (string) $firma[ $pole ] );
            }
        }
        return implode( "\n", $linie );
    }

    private static function linie_firmy( array $firma ) {
        return max( 1, count( array_filter( explode( "\n", self::firma( $firma ) ), 'strlen' ) ) );
    }

    private static function wiersze_tabeli( array $m ) {
        return array_map( array( __CLASS__, 'wiersz' ), self::pola( $m ) );
    }

    /**
     * Pola tabeli od najnowszej płatności (jak w zestawieniu księgowej): zamówienia opłacone w miesiącu, a przy
     * „pomniejszają przychód” także zwroty — z kwotą na minusie i statusem „Zwrot”. Kwoty w groszach. Też dla CSV.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: int, 5: string, 6: string, 7: string}>
     */
    public static function pola( array $m ) {
        $pola = array();
        foreach ( $m['oplacone'] as $z ) {
            $pola[] = array( $z['data_zakupu'], $z['numer'], $z['status'], $z['klient'], $z['netto'], 'przelew', $z['data_wplaty'], $z['uwagi'] );
        }
        foreach ( $m['pomniejszone'] ? $m['zwroty'] : array() as $z ) {
            $pola[] = array( $z['data_zakupu'], $z['numer'], 'Zwrot', $z['klient'], -$z['netto'], 'przelew', $z['data'], $z['uwagi'] );
        }
        usort( $pola, static fn ( array $a, array $b ): int => strcmp( $b[6] . str_pad( (string) $b[1], 12, '0', STR_PAD_LEFT ), $a[6] . str_pad( (string) $a[1], 12, '0', STR_PAD_LEFT ) ) );
        return $pola;
    }

    /** @return array{wys: int, kwota: int, komorki: list<string>} */
    private static function wiersz( array $p ) {
        $wys = self::LINIA * max( self::linie( $p[2], 3 ), self::linie( $p[3], 4 ), self::linie( $p[7], 8 ) );
        return array(
            'wys'     => $wys,
            'kwota'   => $p[4],
            'komorki' => array( self::data( $p[0] ), self::numer( $p[1] ), self::tekst( $p[2] ), self::tekst( $p[3] ), self::kwota( $p[4], '', ' height="' . $wys . '"' ), self::tekst( $p[5] ), self::data( $p[6] ), '<wraptext><raw>' . self::enc( $p[7] ) . '</raw></wraptext>' ),
        );
    }

    /**
     * Wiersze rozłożone na strony. Pierwsza strona zaczyna się pod nagłówkiem arkusza, kolejne pod powtórzonym wierszem
     * nagłówków; każda musi pomieścić blok sum, a ostatnia jeszcze podpis — gdy się nie mieści, jej końcowe wiersze
     * przechodzą na nową stronę.
     *
     * @return list<list<array>>
     */
    private static function strony( array $wiersze, $naglowek ) {
        $strony = array( array() );
        $start  = array( $naglowek );
        foreach ( $wiersze as $w ) {
            $i = count( $strony ) - 1;
            if ( array() !== $strony[ $i ] && $start[ $i ] + self::wysokosc( $strony[ $i ] ) + $w['wys'] + self::BLOK_SUM > self::STRONA ) {
                $strony[] = array();
                $start[]  = self::NAGLOWEK;
                ++$i;
            }
            $strony[ $i ][] = $w;
        }
        $i       = count( $strony ) - 1;
        $nowa    = array();
        while ( count( $strony[ $i ] ) > 1 && $start[ $i ] + self::wysokosc( $strony[ $i ] ) + self::BLOK_SUM + self::PODPIS > self::STRONA ) {
            array_unshift( $nowa, array_pop( $strony[ $i ] ) );
        }
        return array() === $nowa ? $strony : array_merge( $strony, array( $nowa ) );
    }

    private static function wysokosc( array $wiersze ) {
        return array_sum( array_column( $wiersze, 'wys' ) );
    }

    /** Pusty wiersz w ramce, SUMA STRONY, Z PRZENIESIENIA (RAZEM poprzedniej strony) i RAZEM z numerem strony. */
    private static function blok_sum( $od, $do, $suma, $poprzednie, $numer_strony ) {
        $r      = $do + 1; // pusty wiersz bloku
        $ramka  = '<style border="thin"> </style>';
        $etyk   = static fn ( string $t ): string => '<style border="thin"><center>' . $t . '</center></style>';
        $sumy   = $do >= $od ? self::kwota( $suma, 'SUM(E' . $od . ':E' . $do . ')', ' border="thin"', true ) : self::kwota( 0, '', ' border="thin"', true );
        $przen  = null === $poprzednie ? self::kwota( 0, '', ' border="thin"', true ) : self::kwota( $poprzednie[1], 'E' . $poprzednie[0], ' border="thin"', true );
        $razem  = self::kwota( $suma + ( null === $poprzednie ? 0 : $poprzednie[1] ), 'E' . ( $r + 1 ) . '+E' . ( $r + 2 ), ' border="thin"', true );
        return array(
            array( $ramka, $ramka, $ramka, $ramka, $ramka, $ramka, $ramka ),
            array( $ramka, $ramka, $ramka, $etyk( 'SUMA STRONY' ), $sumy, $ramka, $ramka ),
            array( $ramka, $ramka, $ramka, $etyk( 'Z PRZENIESIENIA' ), $przen, $ramka, $ramka ),
            array( $ramka, $ramka, $ramka, $etyk( 'RAZEM' ), $razem, $ramka, '<style border="thin"><b><center>' . $numer_strony . '</center></b></style>' ),
        );
    }

    /** Strona zwrotów „osobno”: tytuł, nagłówki, zwroty od najnowszego i RAZEM ZWROTY (nie wchodzi do przychodu). */
    private static function strona_zwrotow( array $zwroty, $pierwszy, $numer_strony ) {
        usort( $zwroty, static fn ( array $a, array $b ): int => strcmp( $b['data'], $a['data'] ) );
        $wiersze = array(
            array( '<b>ZWROTY — wykazane osobno, nie pomniejszają przychodu</b>' ),
            array_map( static fn ( string $n ): string => '<style border="thin" height="' . self::NAGLOWEK . '"><b><center><wraptext>' . $n . '</wraptext></center></b></style>', self::NAGLOWKI ),
        );
        foreach ( $zwroty as $z ) {
            $wiersze[] = self::wiersz( array( $z['data_zakupu'], $z['numer'], 'Zwrot', $z['klient'], $z['netto'], 'przelew', $z['data'], $z['uwagi'] ) )['komorki'];
        }
        $od        = $pierwszy + 2;
        $do        = $pierwszy + count( $wiersze ) - 1;
        $wiersze[] = array();
        $wiersze[] = array( '', '', '', '<style border="thin"><center>RAZEM ZWROTY</center></style>', self::kwota( array_sum( array_column( $zwroty, 'netto' ) ), 'SUM(E' . $od . ':E' . $do . ')', ' border="thin"', true ), '', '<b><center>' . $numer_strony . '</center></b>' );
        return $wiersze;
    }

    /* ---------------------------------------------------------------- komórki */

    /** Kwota w groszach jako liczba z formatem „1 234,56 zł”; z formułą — wartość obliczona zapisana obok (`v`). */
    private static function kwota( $grosze, $formula = '', $styl = '', $pogrubiona = false ) {
        $liczba = sprintf( '%.2F', $grosze / 100 );
        $tresc  = '' === $formula ? $liczba : '<f v="' . $liczba . '">' . $formula . '</f>';
        $tresc  = $pogrubiona ? '<b>' . $tresc . '</b>' : $tresc;
        return '<center><style nf="' . self::KWOTA . '"' . $styl . '>' . $tresc . '</style></center>';
    }

    private static function data( $data ) {
        return 1 === preg_match( '/^\d{4}-\d\d-\d\d$/', (string) $data ) ? '<center><style nf="' . self::DATA . '">' . $data . '</style></center>' : self::tekst( $data );
    }

    /** Numer z samych cyfr — liczba (jak u księgowej); inny (pakiet „P3”) — tekst. */
    private static function numer( $numer ) {
        return 1 === preg_match( '/^[1-9]\d{0,9}$/', (string) $numer ) ? '<center>' . $numer . '</center>' : self::tekst( $numer );
    }

    private static function tekst( $tekst ) {
        return '<center><wraptext><raw>' . self::enc( $tekst ) . '</raw></wraptext></center>';
    }

    /** Tekst z zewnątrz w `<raw>`: encje zamiast znaczników, nowa linia jako spacja (`<raw>` czyta jedną linię). */
    private static function enc( $tekst ) {
        return htmlspecialchars( str_replace( array( "\r\n", "\r", "\n" ), ' ', (string) $tekst ), ENT_QUOTES, 'UTF-8' );
    }

    /** Linie tekstu w kolumnie — w górę, z zapasem dwóch znaków na szerokość. */
    private static function linie( $tekst, $kolumna ) {
        $na_linie = max( 1, (int) floor( self::SZEROKOSCI[ $kolumna ] ) - 2 );
        return max( 1, (int) ceil( mb_strlen( (string) $tekst ) / $na_linie ) );
    }
}
