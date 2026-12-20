<?php
/**
 * Zamówienie zastąpione (2.24.0) — czysta logika. Zamówienie z galerii czeka na wpłatę, a klient (ten sam e-mail) PO jego
 * złożeniu zapłacił za inne zamówienie: zwykle złożył je od nowa (np. osobno na każde dziecko) i stare jest do usunięcia,
 * a przypomnienie o wpłacie za nie tylko klienta zirytuje. Ta sama sesja w obu = prawie pewne; inna sesja (rodzeństwo
 * w innej grupie) = do sprawdzenia. Nic nie dzieje się samo — anuluje albo usuwa fotograf z listy (kontrakt FotoWyboru).
 *
 * Zamówienia z kasy WooCommerce (dubel sklepu) obsługują `FotoZlecenia_Duble` — tu tylko zamówienia z galerii.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zastapione {

    /**
     * @param list<array> $zamowienia zamówienia z galerii (kontrakt FotoWyboru): id, numer, status, utworzone, oplacone, email, sesja (czasy GMT)
     * @return array<int, array{numery: list<string>, oplacone: string, ta_sama_sesja: bool}> id nieopłaconego → zamówienia opłacone po nim
     */
    public static function wykryj( array $zamowienia ) {
        $oplacone = self::oplacone_po_emailu( $zamowienia );
        $wynik    = array();
        foreach ( $zamowienia as $p ) {
            $email = self::email( $p );
            if ( 'pending' !== $p['status'] || ! isset( $oplacone[ $email ] ) ) {
                continue;
            }
            // Inne zamówienie (części jednego mają ten sam numer), opłacone już po złożeniu tego.
            $po = array_values( array_filter( $oplacone[ $email ], static fn ( array $q ): bool => $q['numer'] !== (string) $p['numer'] && $q['kiedy'] > (string) $p['utworzone'] ) );
            if ( array() !== $po ) {
                $wynik[ (int) $p['id'] ] = array(
                    'numery'        => array_values( array_unique( array_column( $po, 'numer' ) ) ),
                    'oplacone'      => $po[0]['kiedy'],
                    'ta_sama_sesja' => in_array( (string) $p['sesja'], array_column( $po, 'sesja' ), true ),
                );
            }
        }
        return $wynik;
    }

    /**
     * Do komunikatu nad listą: numer starego zamówienia → zamówienia, które je zastąpiły. Części jednego zamówienia
     * raz; „ta sama sesja”, gdy pasuje którakolwiek część.
     *
     * @param array<int, array> $zastapione wynik `wykryj()`
     * @return array<string, array{numery: list<string>, oplacone: string, ta_sama_sesja: bool}>
     */
    public static function do_komunikatu( array $zamowienia, array $zastapione ) {
        $out = array();
        foreach ( $zamowienia as $z ) {
            $info  = $zastapione[ (int) $z['id'] ] ?? null;
            $numer = (string) $z['numer'];
            if ( null === $info ) {
                continue;
            }
            if ( isset( $out[ $numer ] ) ) {
                $out[ $numer ]['ta_sama_sesja'] = $out[ $numer ]['ta_sama_sesja'] || $info['ta_sama_sesja'];
                continue;
            }
            $out[ $numer ] = $info;
        }
        return $out;
    }

    /** Opłacone zamówienia z e-mailem, po e-mailu, od najwcześniejszej wpłaty (bez daty wpłaty — data złożenia). */
    private static function oplacone_po_emailu( array $zamowienia ) {
        $po = array();
        foreach ( $zamowienia as $q ) {
            $email = self::email( $q );
            if ( 'paid' === $q['status'] && '' !== $email ) {
                $kiedy          = (string) ( $q['oplacone'] ?? '' );
                $po[ $email ][] = array( 'numer' => (string) $q['numer'], 'kiedy' => '' === $kiedy ? (string) $q['utworzone'] : $kiedy, 'sesja' => (string) $q['sesja'] );
            }
        }
        foreach ( $po as $email => $lista ) {
            usort( $lista, static fn ( array $a, array $b ): int => strcmp( $a['kiedy'], $b['kiedy'] ) );
            $po[ $email ] = $lista;
        }
        return $po;
    }

    private static function email( array $z ) {
        return strtolower( trim( (string) ( $z['email'] ?? '' ) ) );
    }
}
