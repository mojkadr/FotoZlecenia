<?php
/**
 * Dokumenty sprzedaży (2.18.0) — dane zamówienia do dokumentu: z galerii (kontrakt FotoWyboru, API zleceń 9) albo
 * z WooCommerce. Jedno zamówienie na wywołanie — wołane przy wystawianiu, nie dla listy.
 *
 * Zamówienie WooCommerce idzie na dokument jedną pozycją zbiorczą: w zamówieniach spoza sklepu kwota jest jedna na
 * całość, a nazwy pozycji to nazwy plików, często z imieniem dziecka.
 *
 * 2.20.0: zamówienie z kilku sesji (części z jednym numerem) ma JEDEN dokument na wpłatę — przy pierwszej części,
 * z pozycjami wszystkich części i kwotą całej wpłaty z kasy.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Dokumenty_Dane {

    const API_MIN       = 9;
    const WOO_BEZ_WPLATY = array( 'pending', 'on-hold', 'failed', 'cancelled', 'refunded', 'trash', 'checkout-draft', 'auto-draft' );

    /* ---------------------------------------------------------------- czysta logika */

    /** Linie zamówienia z galerii → nazwa z formatem, sztuki, kwota. */
    public static function linie( array $z ) {
        return array_map( static function ( $l ) {
            return array( 'nazwa' => FotoZlecenia_Galerie::nazwa_pozycji( $l ), 'ilosc' => (int) $l['sztuki'], 'kwota' => (int) $l['kwota'] );
        }, (array) $z['linie'] );
    }

    /**
     * Powód, dla którego automat pomija zamówienie (null = wystawia): nieopłacone, darmowe, ze zwrotem albo opłacone
     * przed podłączeniem Kwitka — „Ponów wydanie” w FotoDostępie ogłasza wpłatę starego zamówienia jeszcze raz.
     */
    public static function pomin( array $zam, $od ) {
        if ( '' === $zam['oplacone'] || (int) $zam['kwota'] <= 0 ) {
            return 'nieopłacone albo za 0 zł';
        }
        if ( '' === (string) $od || $zam['oplacone'] < (string) $od ) {
            return 'opłacone przed podłączeniem Kwitka';
        }
        return ! empty( $zam['zwrot'] ) ? 'zwrot' : null;
    }

    /** Powód odmowy wystawienia przyciskiem (null = wolno). */
    public static function odmowa( array $zam ) {
        if ( '' === $zam['oplacone'] ) {
            return 'To zamówienie nie jest opłacone — dokument wystawia się do wpłaty.';
        }
        if ( (int) $zam['kwota'] <= 0 ) {
            return 'Zamówienie ma kwotę 0 zł — nie ma czego potwierdzać.';
        }
        return empty( $zam['zwrot'] ) ? null : 'To zamówienie ma zwrot — dokument na pełną kwotę byłby nieprawdziwy.';
    }

    /* ---------------------------------------------------------------- odczyt */

    /**
     * @param string $zrodlo galeria | woo
     * @return array{numer: string, kupujacy: string, email: string, kwota: int, platnosc: string, firma: array|null, linie: list<array>, oplacone: string, zwrot: bool}|WP_Error
     */
    public static function zamowienie( $zrodlo, $id ) {
        return 'woo' === $zrodlo ? self::z_woo( (int) $id ) : self::z_galerii( (int) $id );
    }

    /**
     * Klucz wpłaty (2.20.0): id pierwszej części zamówienia z kilku sesji — pod nim jest dokument. Jedna sesja,
     * starszy FotoWybór albo zamówienia już nie ma → to samo id.
     */
    public static function wplata( $id ) {
        $lista = FotoZlecenia_Galerie::dostepne() ? FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( (int) $id ), 'limit' => 1 ) ) : array();
        return is_wp_error( $lista ) || ! isset( $lista[0] ) ? (int) $id : FotoZlecenia_Czesci::pierwsza( $lista[0] );
    }

    /** Linie całej wpłaty: wszystkie części, od pierwszej. @return list<array>|WP_Error */
    private static function linie_wplaty( array $z ) {
        $czesci = FotoZlecenia_Galerie::z_czesciami( array( $z ) );
        if ( is_wp_error( $czesci ) ) {
            return $czesci;
        }
        usort( $czesci, static function ( $a, $b ) { return (int) $a['id'] - (int) $b['id']; } );
        return array_merge( ...array_map( array( __CLASS__, 'linie' ), $czesci ) );
    }

    /** Czy FotoWybór umie podać dane do dokumentu. */
    public static function galeria_dostepna() {
        return FotoZlecenia_Galerie::dostepne() && \FotoWybor\Sprzedaz\Api\API_ZLECENIA >= self::API_MIN && function_exists( 'FotoWybor\Sprzedaz\Api\dokument_zamowienia' );
    }

    private static function z_galerii( $id ) {
        if ( ! self::galeria_dostepna() ) {
            return new WP_Error( 'fotozlecenia_stary_fotowybor', 'Dokumenty do zamówień z galerii wymagają FotoWyboru 0.2.21 lub nowszego.' );
        }
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'limit' => 1 ) );
        if ( is_wp_error( $lista ) ) {
            return $lista;
        }
        $z = $lista[0] ?? null;
        $d = null === $z ? null : \FotoWybor\Sprzedaz\Api\dokument_zamowienia( $id );
        if ( null === $d ) {
            return new WP_Error( 'fotozlecenia_brak', null === $z ? 'Nie ma takiego zamówienia z galerii.' : 'Kasa tego zamówienia nie podaje danych do dokumentu (np. pakiet opłacony z góry).' );
        }
        $linie = self::linie_wplaty( $z );
        if ( is_wp_error( $linie ) ) {
            return $linie;
        }
        return array(
            'numer'    => (string) $z['numer'],
            'kupujacy' => (string) $d['kupujacy'],
            'email'    => is_email( $z['email'] ) ? (string) $z['email'] : '',
            'kwota'    => (int) $d['kwota'],
            'platnosc' => (string) $d['platnosc'],
            'firma'    => $d['faktura'],
            'linie'    => $linie,
            'oplacone' => 'paid' === $z['status'] ? (string) $z['oplacone'] : '',
            'zwrot'    => (bool) $d['zwrot_czesciowy'],
        );
    }

    private static function z_woo( $id ) {
        $o = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
        if ( ! $o instanceof WC_Order ) {
            return new WP_Error( 'fotozlecenia_brak', 'Nie ma takiego zamówienia.' );
        }
        if ( FotoZlecenia_Zamowienie_Reczne::poza_raportem( FotoZlecenia_Zamowienie_Reczne::rodzaj( $o->get_meta( FotoZlecenia_Zamowienie_Reczne::META ) ) ) ) {
            return new WP_Error( 'fotozlecenia_prywatne', 'To zamówienie prywatne — nie ma do niego dokumentu sprzedaży.' );
        }
        $data = $o->get_date_paid() ? $o->get_date_paid() : $o->get_date_created();
        return array(
            'numer'    => (string) $o->get_order_number(),
            'kupujacy' => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
            'email'    => is_email( $o->get_billing_email() ) ? (string) $o->get_billing_email() : '',
            'kwota'    => (int) round( (float) $o->get_total() * 100 ),
            'platnosc' => self::platnosc_woo( (string) $o->get_payment_method() ),
            'firma'    => null,
            'linie'    => array(),
            'oplacone' => $data && ! in_array( $o->get_status(), self::WOO_BEZ_WPLATY, true ) ? gmdate( 'Y-m-d H:i:s', $data->getTimestamp() ) : '',
            'zwrot'    => (float) $o->get_total_refunded() > 0,
        );
    }

    /** Metoda płatności WooCommerce → słownik Kwitka; nieznana i pusta (zamówienie spoza sklepu) = przelew. */
    public static function platnosc_woo( $metoda ) {
        foreach ( array( 'blik' => 'blik', 'stripe' => 'karta', 'card' => 'karta', 'cod' => 'gotowka' ) as $fragment => $nazwa ) {
            if ( false !== stripos( $metoda, $fragment ) ) {
                return $nazwa;
            }
        }
        return 'przelew';
    }
}
