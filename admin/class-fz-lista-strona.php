<?php
/**
 * Strona wspólnej listy zamówień (2.15.0): zamówienia sklepu WooCommerce z bazy + zamówienia spoza sklepu (galerie
 * FotoWyboru, archiwum) — razem po dacie, `per_page` wierszy na stronę. Sklep jest pytany o jedną stronę i o liczby;
 * obliczenia (która część strony przypada na sklep) są w FotoZlecenia_Lista (czysta logika z testami).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Lista_Strona {

    /**
     * Wiersze jednej strony.
     *
     * @param array       $f      filtry listy: per_page, paged, date_from, date_to, status, search
     * @param list<array> $osobne zamówienia spoza sklepu po filtrach, od najnowszych (FotoZlecenia_Lista::posortuj)
     * @return array{orders: WC_Order[], osobne: list<array>, razem: int} `razem` = wszystkie wiersze listy po filtrach
     */
    public static function pobierz( array $f, array $osobne ) {
        $n     = max( 1, (int) $f['per_page'] );
        $start = ( max( 1, (int) $f['paged'] ) - 1 ) * $n;
        if ( ! function_exists( 'wc_get_orders' ) ) {
            // 2.14.2: strona bez WooCommerce — same zamówienia z galerii i archiwum.
            return array( 'orders' => array(), 'osobne' => array_slice( $osobne, $start, $n ), 'razem' => count( $osobne ) );
        }
        $ts   = array_map( function ( $z ) {
            return FotoZlecenia_Lista::ts( $z['utworzone'] );
        }, $osobne );
        $args = self::zapytanie( $f );
        $od   = FotoZlecenia_Lista::podzial( $start, $ts, $start > 0 ? self::ile( $args ) : 0, function ( $t ) use ( $args ) {
            $zakres = FotoZlecenia_Lista::zakres_od( $args['date_created'] ?? null, $t );
            return false === $zakres ? 0 : self::ile( array( 'date_created' => $zakres ) + $args );
        } );
        $page   = wc_get_orders( array( 'offset' => $od['woo'], 'limit' => $n, 'paginate' => true ) + $args );
        $orders = is_object( $page ) ? array_values( (array) $page->orders ) : array();
        $ile    = FotoZlecenia_Lista::na_stronie( array_map( array( __CLASS__, 'ts_zamowienia' ), $orders ), array_slice( $ts, $od['osobne'], $n ), $n );
        return array(
            'orders' => array_slice( $orders, 0, $ile['woo'] ),
            'osobne' => array_slice( $osobne, $od['osobne'], $ile['osobne'] ),
            'razem'  => ( is_object( $page ) ? (int) $page->total : 0 ) + count( $osobne ),
        );
    }

    /** Znacznik czasu zamówienia sklepu (brak daty = 0, na koniec listy). */
    public static function ts_zamowienia( $order ) {
        $d = $order->get_date_created();
        return $d ? $d->getTimestamp() : 0;
    }

    /** Zapytanie o zamówienia sklepu z filtrów listy (bez stronicowania), od najnowszych. */
    public static function zapytanie( array $f ) {
        $args = array( 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' );
        // 2.4.0: znaczniki czasu w strefie strony — dawny zapis „>=OD...DO 23:59:59” Woo pomijał (filtr dat nie działał).
        $zakres = FotoZlecenia_Lista::zakres_dat( $f['date_from'], $f['date_to'], wp_timezone() );
        if ( null !== $zakres ) {
            $args['date_created'] = $zakres;
        }
        if ( $f['status'] ) {
            $args['status'] = str_replace( 'wc-', '', $f['status'] );
        }
        if ( $f['search'] ) {
            $args['s'] = $f['search'];
        }
        return $args;
    }

    /** Liczba zamówień sklepu dla zapytania (bez ładowania zamówień). */
    private static function ile( array $args ) {
        $wynik = wc_get_orders( array( 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) + $args );
        return is_object( $wynik ) ? (int) $wynik->total : 0;
    }
}
