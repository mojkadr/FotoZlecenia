<?php
/**
 * Raport miesięczny według daty wpłaty (2.24.0) — czysta logika. Zamówienie trafia do miesiąca, w którym bank
 * zaksięgował pierwszą wpłatę za nie (zamówienie z 30.11 opłacone 01.12 = grudzień), nie do miesiąca zakupu.
 *
 * Każdy miesiąc z wyciągu dostaje: opłacone zamówienia (suma przychodu netto jak w raporcie księgowym), zwroty
 * sprzedaży, wpływy bez zamówienia i zamówienia z tego miesiąca bez wpłaty na wyciągu — dwie ostatnie listy do
 * sprawdzenia, poza sumą. Zwroty domyślnie osobno; `$pomniejsz` odejmuje ich netto od przychodu miesiąca zwrotu
 * (sposób ustala fotograf z księgową). Kwoty w groszach.
 *
 * 2.25.0: wypłata do zamówienia najpierw oddaje nadpłatę (klient zapłacił dwa razy — przychód liczył zamówienie raz, więc
 * ta część nigdy nie była przychodem i nie może go pomniejszyć); dopiero reszta to zwrot sprzedaży. Obie trafiają do
 * uwag wiersza zamówienia. Przelew własny i wewnętrzny nie należy do sklepu — nie ma go nawet w „do sprawdzenia”.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Raport_Miesieczny {

    const PRZELEW_WLASNY = '/przelew\s+(?:w[lł]asny|wewn[eę]trzny)|mi[eę]dzy\s+(?:swoimi|w[lł]asnymi)\s+rachunkami|przeksi[eę]gowanie/iu';

    /**
     * @param list<array> $operacje   operacje z wyciągów (`FotoZlecenia_Wyciag_Mt940::scal`)
     * @param list<array> $zamowienia wiersze raportu księgowego
     * @param bool        $pomniejsz  zwroty pomniejszają przychód miesiąca
     * @return list<array> miesiące od najstarszego
     */
    public static function zestaw( array $operacje, array $zamowienia, $pomniejsz ) {
        if ( array() === $operacje ) {
            return array();
        }
        usort( $operacje, static fn ( array $a, array $b ): int => strcmp( $a['data'], $b['data'] ) );
        $grupy    = FotoZlecenia_Wplaty_Dopasowanie::grupy( $zamowienia );
        $d        = FotoZlecenia_Wplaty_Dopasowanie::dopasuj( $operacje, $grupy );
        $zwroty   = self::rozdziel_zwroty( $d['zwroty'], $d['wplaty'], $grupy );
        $miesiace = self::miesiace( $operacje );
        foreach ( $d['wplaty'] as $numer => $wplaty ) {
            $wiersz = self::oplacone( $grupy[ $numer ], $wplaty, $d['przelewy'], $grupy, $zwroty[ $numer ] ?? null );
            $miesiace[ substr( $wiersz['data_wplaty'], 0, 7 ) ]['oplacone'][] = $wiersz;
        }
        foreach ( $zwroty as $numer => $z ) {
            foreach ( $z['sprzedaz'] as $s ) {
                $miesiace[ substr( $s['data'], 0, 7 ) ]['zwroty'][] = self::zwrot( $grupy[ $numer ], $s, $d['wplaty'][ $numer ] ?? array() );
            }
        }
        foreach ( $d['bez_zamowienia'] as $o ) {
            if ( 1 !== preg_match( self::PRZELEW_WLASNY, (string) $o['tytul'] ) ) {
                $miesiace[ substr( $o['data'], 0, 7 ) ]['bez_zamowienia'][] = array_intersect_key( $o, array_flip( array( 'data', 'kwota', 'tytul', 'kontrahent' ) ) );
            }
        }
        $miesiace = self::bez_wplaty( $miesiace, $grupy, $d['wplaty'], $operacje[0]['data'], end( $operacje )['data'] );
        return array_values( array_map( static fn ( array $m ): array => self::podsumuj( $m, (bool) $pomniejsz ), $miesiace ) );
    }

    /** Puste miesiące z okresem wyciągu w każdym (pierwsza i ostatnia operacja miesiąca). */
    private static function miesiace( array $operacje ) {
        $miesiace = array();
        foreach ( $operacje as $o ) {
            $m = substr( $o['data'], 0, 7 );
            $miesiace[ $m ] = isset( $miesiace[ $m ] )
                ? array( 'do' => $o['data'] ) + $miesiace[ $m ]
                : array( 'miesiac' => $m, 'od' => $o['data'], 'do' => $o['data'], 'oplacone' => array(), 'zwroty' => array(), 'bez_zamowienia' => array(), 'bez_wplaty' => array() );
        }
        return $miesiace;
    }

    /**
     * Wypłaty do zamówienia, od najstarszej: najpierw zwrot nadpłaty (wpłaty ponad kwotę zamówienia), reszta to zwrot
     * sprzedaży. Jedna wypłata może być częściowo jednym i drugim.
     *
     * @return array<string, array{nadplata: list<array{data: string, kwota: int}>, sprzedaz: list<array{data: string, kwota: int}>}>
     */
    private static function rozdziel_zwroty( array $zwroty, array $wplaty, array $grupy ) {
        usort( $zwroty, static fn ( array $a, array $b ): int => strcmp( $a['operacja']['data'], $b['operacja']['data'] ) );
        $out    = array();
        $zostalo = array();
        foreach ( $zwroty as $z ) {
            $numer = $z['numer'];
            if ( ! isset( $out[ $numer ] ) ) {
                $out[ $numer ]     = array( 'nadplata' => array(), 'sprzedaz' => array() );
                $zostalo[ $numer ] = max( 0, array_sum( array_column( $wplaty[ $numer ] ?? array(), 'kwota' ) ) - $grupy[ $numer ]['brutto'] );
            }
            $kwota              = -$z['operacja']['kwota'];
            $nadplata           = min( $kwota, $zostalo[ $numer ] );
            $zostalo[ $numer ] -= $nadplata;
            foreach ( array( 'nadplata' => $nadplata, 'sprzedaz' => $kwota - $nadplata ) as $rodzaj => $czesc ) {
                if ( $czesc > 0 ) {
                    $out[ $numer ][ $rodzaj ][] = array( 'data' => $z['operacja']['data'], 'kwota' => $czesc );
                }
            }
        }
        return $out;
    }

    private static function oplacone( array $g, array $wplaty, array $przelewy, array $grupy, $zwroty ) {
        $wplata   = array_sum( array_column( $wplaty, 'kwota' ) );
        $nadplata = null === $zwroty ? 0 : array_sum( array_column( $zwroty['nadplata'], 'kwota' ) );
        $uwagi    = array();
        foreach ( $wplaty as $o ) {
            $numery = $przelewy[ $o['klucz'] ];
            if ( count( $numery ) > 1 ) {
                $uwagi[] = self::uwaga_przelewu( $o, $numery, $grupy );
            }
        }
        if ( array() === $uwagi && $wplata - $nadplata !== $g['brutto'] ) {
            $uwagi[] = sprintf( 'Wpłacono %s zł, zamówienie %s zł', self::zl( $wplata - $nadplata ), self::zl( $g['brutto'] ) );
        }
        if ( count( $wplaty ) > 1 ) {
            $uwagi[] = sprintf( 'Wpłaty: %d (%s)', count( $wplaty ), implode( ', ', self::zliczone( array_map( array( __CLASS__, 'data_pl' ), array_column( $wplaty, 'data' ) ) ) ) );
        }
        foreach ( array( 'nadplata' => 'zwrot nadpłaty', 'sprzedaz' => 'zwrot' ) as $rodzaj => $nazwa ) {
            if ( null !== $zwroty && array() !== $zwroty[ $rodzaj ] ) {
                $uwagi[] = $nazwa . ': ' . self::kwoty_z_datami( $zwroty[ $rodzaj ] );
            }
        }
        return array(
            'data_wplaty' => $wplaty[0]['data'],
            'data_zakupu' => $g['data_zakupu'],
            'numer'       => $g['numer'],
            'klient'      => $g['klient'],
            'netto'       => $g['netto'],
            'wplata'      => $wplata,
            'platnosc'    => $g['platnosc'],
            'uwagi'       => implode( '; ', $uwagi ),
            'status'      => $g['oczekuje'] ? 'Opłacone' : $g['status'], // Pieniądze są na koncie — „potwierdź wpłatę” to sprawa sklepu, nie księgowej.
            'oczekuje'    => $g['oczekuje'],
        );
    }

    /** Jeden przelew za kilka zamówień: które, i czy kwota się zgadza z ich sumą. */
    private static function uwaga_przelewu( array $o, array $numery, array $grupy ) {
        $razem = array_sum( array_map( static fn ( string $n ): int => $grupy[ $n ]['brutto'], $numery ) );
        $uwaga = sprintf( 'Jeden przelew %s zł za zamówienia: %s', self::zl( $o['kwota'] ), implode( ', ', $numery ) );
        return $razem === $o['kwota'] ? $uwaga : $uwaga . sprintf( ' (razem %s zł)', self::zl( $razem ) );
    }

    /** „65,00 zł (05.12.2026)”, takie same zliczone: „2 × 65,00 zł (14.12.2026)”. */
    private static function kwoty_z_datami( array $czesci ) {
        return implode( ', ', self::zliczone( array_map( static fn ( array $c ): string => self::zl( $c['kwota'] ) . ' zł (' . self::data_pl( $c['data'] ) . ')', $czesci ) ) );
    }

    /** Powtórki zliczone, w kolejności pierwszego wystąpienia: [a, a, b] → ['2 × a', 'b']. @return list<string> */
    private static function zliczone( array $napisy ) {
        return array_map( static fn ( string $n, int $ile ): string => $ile > 1 ? $ile . ' × ' . $n : $n, array_keys( array_count_values( $napisy ) ), array_count_values( $napisy ) );
    }

    /** Zwrot sprzedaży w groszach dodatnio; netto w proporcji netto/brutto zamówienia (przy VAT zwrot zawiera podatek). */
    private static function zwrot( array $g, array $s, array $wplaty ) {
        return array(
            'data'        => $s['data'],
            'numer'       => $g['numer'],
            'klient'      => $g['klient'],
            'kwota'       => $s['kwota'],
            'netto'       => $g['brutto'] > 0 ? (int) round( $s['kwota'] * $g['netto'] / $g['brutto'] ) : $s['kwota'],
            'data_zakupu' => $g['data_zakupu'],
            'uwagi'       => 'Zwrot do zamówienia nr ' . $g['numer'] . ( array() === $wplaty ? '' : ' (wpłata ' . self::data_pl( $wplaty[0]['data'] ) . ')' ),
        );
    }

    /**
     * Opłacone w sklepie zamówienia bez żadnej wpłaty na wyciągu, kupione w okresie wyciągu — w miesiącu zakupu.
     * Czekające na wpłatę tu nie trafiają: brak przelewu to u nich stan zwykły.
     */
    private static function bez_wplaty( array $miesiace, array $grupy, array $wplaty, $od, $do ) {
        foreach ( $grupy as $numer => $g ) {
            $m = substr( $g['data_zakupu'], 0, 7 );
            if ( $g['oczekuje'] || isset( $wplaty[ $numer ] ) || $g['data_zakupu'] < $od || $g['data_zakupu'] > $do || ! isset( $miesiace[ $m ] ) ) {
                continue;
            }
            $miesiace[ $m ]['bez_wplaty'][] = array( 'data_zakupu' => $g['data_zakupu'], 'numer' => $g['numer'], 'klient' => $g['klient'], 'brutto' => $g['brutto'], 'platnosc' => $g['platnosc'] );
        }
        return $miesiace;
    }

    private static function podsumuj( array $m, $pomniejsz ) {
        usort( $m['oplacone'], static fn ( array $a, array $b ): int => strcmp( $a['data_wplaty'], $b['data_wplaty'] ) );
        usort( $m['bez_wplaty'], static fn ( array $a, array $b ): int => strcmp( $a['data_zakupu'], $b['data_zakupu'] ) );
        $m['suma_netto']   = array_sum( array_column( $m['oplacone'], 'netto' ) );
        $m['suma_zwrotow'] = array_sum( array_column( $m['zwroty'], 'netto' ) );
        $m['pomniejszone'] = $pomniejsz;
        $m['przychod']     = $pomniejsz ? $m['suma_netto'] - $m['suma_zwrotow'] : $m['suma_netto'];
        return $m;
    }

    /** Grosze → „1 234,56”. */
    public static function zl( $grosze ) {
        return number_format( $grosze / 100, 2, ',', ' ' );
    }

    /** „2026-12-01” → „01.12.2026”. */
    public static function data_pl( $data ) {
        return implode( '.', array_reverse( explode( '-', (string) $data ) ) );
    }
}
