<?php
/**
 * Raport księgowy ze wszystkich źródeł (2.6.0). Do 2.5.0 raport widział tylko zamówienia WooCommerce, a nowy sklep
 * sprzedaje przez galerie FotoWyboru (Fluent Cart, pakiet opłacony z góry). Tu dochodzą: opłacone zamówienia z galerii
 * (bez zapłaconych w kasie Woo — te są już zamówieniami sklepu) i opłacone zamówienia starego sklepu z archiwum.
 * Ta sama lista zasila przychód z okresu, więc liczby w raporcie i gdzie indziej się zgadzają.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Raport_Zrodla {

    /**
     * Wiersze zamówień sklepu + galerie + archiwum, od najnowszych.
     *
     * @param list<array> $sklep wiersze z `FotoZlecenia_Accounting_Table_Generator::get_orders`
     * @return list<array>
     */
    public static function dolacz( array $sklep, $date_from, $date_to ) {
        $wiersze = array_merge( $sklep, self::galerie( $date_from, $date_to ), self::archiwum( $date_from, $date_to ) );
        usort( $wiersze, function ( $a, $b ) {
            return strcmp( $b['date_purchase'], $a['date_purchase'] );
        } );
        return $wiersze;
    }

    /** Dzień w czasie strony → granica w GMT (galerie i archiwum zapisują czas w GMT). */
    private static function gmt( $data, $godzina ) {
        return get_gmt_from_date( $data . ' ' . $godzina, 'Y-m-d H:i:s' );
    }

    /**
     * Raport według wpłat (2.24.0). Przelew mógł przyjść, zanim zamówienie potwierdzono, więc dochodzą czekające na
     * wpłatę (galerie: `pending`, sklep: wstrzymane — z polem `oczekuje`) i zwrócone zamówienia sklepu (wpłata była,
     * zwrot wyszedł później). Galerie miesiąc po miesiącu: FotoWybór oddaje najwyżej 500 zamówień na zapytanie, od
     * najnowszych, więc zakres kilku miesięcy naraz gubiłby po cichu najstarsze.
     */
    public static function do_wplat( $date_from, $date_to ) {
        $generator  = FotoZlecenia_Accounting_Table_Generator::get_instance();
        $wstrzymane = array_map( static fn ( array $w ): array => $w + array( 'oczekuje' => true ), $generator->get_woo_orders( $date_from, $date_to, array( 'on-hold' ) ) );
        $galerie    = array();
        foreach ( self::miesiace( $date_from, $date_to ) as $m ) {
            $galerie = array_merge( $galerie, self::galerie( $m[0], $m[1], true ) );
        }
        return array_merge( $generator->get_woo_orders( $date_from, $date_to, array( 'completed', 'processing', 'refunded' ) ), $wstrzymane, $galerie, self::archiwum( $date_from, $date_to ) );
    }

    /** Zakres dni → kolejne miesiące kalendarzowe przycięte do zakresu. @return list<array{0: string, 1: string}> */
    public static function miesiace( $od, $do ) {
        $out = array();
        for ( $poczatek = substr( $od, 0, 7 ) . '-01'; $poczatek <= $do; $poczatek = gmdate( 'Y-m-d', strtotime( $poczatek . ' +1 month UTC' ) ) ) {
            $out[] = array( max( $od, $poczatek ), min( $do, gmdate( 'Y-m-t', strtotime( $poczatek . ' UTC' ) ) ) );
        }
        return $out;
    }

    /** Opłacone zamówienia z galerii FotoWyboru z zakresu (bez FotoWyboru — nic); 2.24.0: też czekające na wpłatę. */
    public static function galerie( $date_from, $date_to, $takze_oczekujace = false ) {
        if ( ! FotoZlecenia_Galerie::dostepne() ) {
            return array();
        }
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'od' => self::gmt( $date_from, '00:00:00' ), 'do' => self::gmt( $date_to, '23:59:59' ), 'limit' => 500 ) );
        $out   = array();
        foreach ( is_wp_error( $lista ) ? array() : $lista as $z ) {
            $wiersz = FotoZlecenia_Galerie::do_raportu( $z, get_date_from_gmt( $z['utworzone'], 'Y-m-d' ), $takze_oczekujace );
            if ( null !== $wiersz ) {
                $out[] = $wiersz;
            }
        }
        return $out;
    }

    /** Opłacone zamówienia starego sklepu z archiwum (status obowiązujący: zrealizowane albo w realizacji). */
    public static function archiwum( $date_from, $date_to ) {
        $out = array();
        foreach ( FotoZlecenia_Archiwum_Baza::lista( self::gmt( $date_from, '00:00:00' ), self::gmt( $date_to, '23:59:59' ) ) as $w ) {
            if ( FotoZlecenia_Archiwum::oplacone( $w ) ) {
                $out[] = FotoZlecenia_Archiwum::do_raportu( $w, get_date_from_gmt( $w['utworzone'], 'Y-m-d' ) );
            }
        }
        return $out;
    }
}
