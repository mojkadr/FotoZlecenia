<?php
/**
 * Operacje z wyciągu MT940 → zamówienia raportu księgowego (2.24.0). Czysta logika, bez WordPressa.
 *
 * 1. Numer zamówienia z tytułu przelewu, wyłącznie po słowie „zamówienie”/„nr”/„numer” (tak tytułuje przelew kod QR).
 *    Goła liczba łapałaby datę, numer rachunku albo kwotę — numery w sklepie sesji bywają dwucyfrowe.
 * 2. Bez numeru: nadawca (co najmniej dwa słowa po 3+ litery z imienia i nazwiska klienta) i kwota równa zamówieniu.
 *    Dwóch kandydatów = żaden (zgadywanie nie trafia do raportu dla księgowej).
 * 3. Wypłata z numerem zamówienia albo do klienta zamówienia = zwrot. Inne wypłaty nie należą do sklepu.
 *    Zwrot nie jest większy niż zamówienie (pensja dla kogoś o nazwisku klienta nim nie jest), a numer w tytule wypłaty
 *    liczy się tylko przy słowie „zamówienie” albo „zwrot” — samo „nr” mają też faktury („FV nr 15/2026”).
 *
 * Zamówienie w częściach (FotoZlecenia_Czesci: kilka sesji, jedna wpłata) to kilka wierszy raportu z jednym numerem —
 * grupa sumuje ich kwoty, bo przelew przychodzi jeden, na całość.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Wplaty_Dopasowanie {

    const NUMER_W_TYTULE = '/(?:zam[oó]wieni\w*|nr|numer)\.?\s*[:#]?\s*(\d+)(?!\d)/iu';

    const SLOWO_ZWROTU = '/zam[oó]wieni|zwrot/iu';

    /**
     * Wiersze raportu księgowego → grupy po numerze zamówienia, kwoty w groszach.
     *
     * @param list<array> $zamowienia wiersze `FotoZlecenia_Accounting_Table_Generator::get_orders`
     * @return array<string, array{numer: string, data_zakupu: string, klient: string, platnosc: string, status: string, netto: int, brutto: int, oczekuje: bool}>
     *         `oczekuje` — w sklepie jeszcze bez potwierdzonej wpłaty (`FotoZlecenia_Raport_Zrodla::do_wplat`)
     */
    public static function grupy( array $zamowienia ) {
        $grupy = array();
        foreach ( $zamowienia as $z ) {
            $numer = (string) $z['order_number'];
            if ( '' === $numer ) {
                continue;
            }
            $g = $grupy[ $numer ] ?? array( 'numer' => $numer, 'data_zakupu' => (string) $z['date_purchase'], 'klient' => (string) $z['customer'], 'platnosc' => (string) $z['payment_method'], 'status' => (string) ( $z['status'] ?? '' ), 'netto' => 0, 'brutto' => 0, 'oczekuje' => false );
            $g['netto']      += self::grosze( $z['revenue_net'] );
            $g['brutto']     += self::grosze( $z['total_gross'] ?? $z['revenue_net'] );
            $g['data_zakupu'] = min( $g['data_zakupu'], (string) $z['date_purchase'] );
            $g['oczekuje']    = $g['oczekuje'] || ! empty( $z['oczekuje'] );
            $grupy[ $numer ]  = $g;
        }
        return $grupy;
    }

    /**
     * @param list<array{data: string, kwota: int, tytul: string, kontrahent: string, klucz: string}> $operacje od najstarszej
     * @return array{wplaty: array<string, list<array>>, przelewy: array<string, list<string>>, zwroty: list<array{numer: string, operacja: array}>, bez_zamowienia: list<array>}
     */
    public static function dopasuj( array $operacje, array $grupy ) {
        $wynik  = array( 'wplaty' => array(), 'przelewy' => array(), 'zwroty' => array(), 'bez_zamowienia' => array() );
        $reszta = array();
        foreach ( $operacje as $o ) {
            $numery = self::numery_operacji( $o, $grupy );
            if ( array() === $numery ) {
                $reszta[] = $o;
                continue;
            }
            $wynik = self::przypisz( $wynik, $o, $numery );
        }
        // Po nadawcy dopiero po numerach: zamówienie opłacone przelewem z numerem nie dostaje drugiej wpłaty „po nazwisku”.
        foreach ( $reszta as $o ) {
            $numer = self::po_nadawcy( $o, $grupy, $wynik['wplaty'] );
            if ( null !== $numer ) {
                $wynik = self::przypisz( $wynik, $o, array( $numer ) );
            } elseif ( $o['kwota'] > 0 ) {
                $wynik['bez_zamowienia'][] = $o;
            }
        }
        return $wynik;
    }

    /** Numery znanych zamówień z tytułu przelewu, w kolejności z tytułu. @return list<string> */
    public static function numery( $tytul, array $grupy ) {
        preg_match_all( self::NUMER_W_TYTULE, (string) $tytul, $m );
        $numery = array();
        foreach ( $m[1] as $cyfry ) {
            $numer = ltrim( $cyfry, '0' );
            if ( isset( $grupy[ $numer ] ) && ! in_array( $numer, $numery, true ) ) {
                $numery[] = $numer;
            }
        }
        return $numery;
    }

    /** Numery z tytułu operacji; wypłata tylko ze słowem „zamówienie”/„zwrot” i nie większa niż zamówienie. @return list<string> */
    private static function numery_operacji( array $o, array $grupy ) {
        $numery = self::numery( $o['tytul'], $grupy );
        if ( $o['kwota'] >= 0 || array() === $numery ) {
            return $numery;
        }
        $slowo = 1 === preg_match( self::SLOWO_ZWROTU, (string) $o['tytul'] );
        return $slowo && self::moze_byc_zwrotem( $o, $grupy[ $numery[0] ] ) ? $numery : array();
    }

    private static function moze_byc_zwrotem( array $o, array $g ) {
        return -$o['kwota'] <= $g['brutto'];
    }

    private static function przypisz( array $wynik, array $o, array $numery ) {
        if ( $o['kwota'] < 0 ) {
            $wynik['zwroty'][] = array( 'numer' => $numery[0], 'operacja' => $o );
            return $wynik;
        }
        foreach ( $numery as $numer ) {
            $wynik['wplaty'][ $numer ][] = $o;
        }
        $wynik['przelewy'][ $o['klucz'] ] = $numery;
        return $wynik;
    }

    /**
     * Jedyne zamówienie klienta, który jest nadawcą (wpływ: jeszcze bez wpłaty i na tę kwotę; wypłata: nie większa niż
     * zamówienie); inaczej null. Bez warunku na datę zakupu: pakiet opłacony z góry przychodzi przed zamówieniem z galerii.
     */
    private static function po_nadawcy( array $o, array $grupy, array $wplaty ) {
        $tekst      = self::zloz( $o['kontrahent'] . ' ' . $o['tytul'] );
        $kandydaci  = array();
        foreach ( $grupy as $g ) {
            $wplyw_pasuje = ! isset( $wplaty[ $g['numer'] ] ) && $g['brutto'] === $o['kwota'];
            $pasuje       = $o['kwota'] < 0 ? self::moze_byc_zwrotem( $o, $g ) : $wplyw_pasuje;
            if ( $pasuje && self::klient_w_tekscie( $g['klient'], $tekst ) ) {
                $kandydaci[] = $g['numer'];
            }
        }
        return 1 === count( $kandydaci ) ? $kandydaci[0] : null;
    }

    /** Wszystkie słowa po 3+ litery z imienia i nazwiska (co najmniej dwa) stoją w tekście jako osobne słowa. */
    private static function klient_w_tekscie( $klient, $tekst ) {
        $slowa = array_filter( preg_split( '/[^a-z]+/', self::zloz( $klient ) ), static fn ( string $s ): bool => strlen( $s ) >= 3 );
        if ( count( $slowa ) < 2 ) {
            return false;
        }
        foreach ( $slowa as $slowo ) {
            if ( 1 !== preg_match( '/\b' . $slowo . '\b/', $tekst ) ) {
                return false;
            }
        }
        return true;
    }

    /** Małe litery bez polskich znaków — nadawcy w wyciągach piszą raz „Wiśniewski”, raz „WISNIEWSKI”. */
    private static function zloz( $tekst ) {
        return strtr( mb_strtolower( (string) $tekst, 'UTF-8' ), array( 'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z' ) );
    }

    private static function grosze( $zl ) {
        return (int) round( (float) $zl * 100 );
    }
}
