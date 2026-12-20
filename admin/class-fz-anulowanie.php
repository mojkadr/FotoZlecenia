<?php
/**
 * „Anuluj zaznaczone” na liście zamówień (2.25.0) — zamówienie, którego nikt nie opłaci (zwykle zastąpione nowym), a którego
 * nie chcemy albo nie da się usunąć: zostaje w kasie i na liście ze statusem „Anulowane”. Tylko nieopłacone — opłacone cofa
 * zwrot w kasie. Zamówienia sklepu (i z galerii płacone w kasie Woo): status „Anulowane” WooCommerce, gdy czekają na wpłatę.
 * Zamówienia z galerii anuluje FotoWybór przez kontrakt (`anuluj_w_galerii`, API zleceń 11): najpierw w kasie (Fluent Cart,
 * Woo), potem wszystkie części wpłaty u siebie. Odmowa = zamówienie bez zmian, z powodem w komunikacie. Klient nie dostaje
 * maila: Fluent Cart 2.3.5 nie ma powiadomienia o anulowaniu, a mail WooCommerce do klienta („wstrzymane” albo „w trakcie”
 * → „anulowane”; domyślnie wyłączony, ale da się go włączyć) jest wyłączony na czas tego żądania — także dla zamówień
 * z galerii w kasie Woo, które FotoWybór anuluje w tym samym żądaniu. Mail do sklepu zostaje. Granica: przy odłożonej
 * wysyłce maili Woo (`woocommerce_defer_transactional_emails`) mail idzie z Action Schedulera w innym żądaniu i filtr go
 * nie obejmuje — na foto. i sesje. odkładanie jest wyłączone (20.12.2026), etap `stan` skryptu wdrożenia pokazuje obie flagi.
 * AJAX: nonce listy + uprawnienie do zarządzania zamówieniami, jak „Usuń zaznaczone” (FotoZlecenia_Usuwanie).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Anulowanie {

    const AKCJA          = 'fotozlecenia_anuluj_zamowienia';
    const CAP            = 'fotozlecenia_manage_orders';
    const WOO_BEZ_WPLATY = array( 'pending', 'on-hold', 'failed' );
    const MAIL_KLIENTA   = 'woocommerce_email_enabled_customer_cancelled_order';

    public static function boot() {
        add_action( 'wp_ajax_' . self::AKCJA, array( __CLASS__, 'ajax' ) );
    }

    public static function ajax() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ), 403 );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $woo = array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['order_ids'] ?? array() ) ) ) ) );
        $gal = FotoZlecenia_Lista_Galerie::ids_z_posta();
        if ( empty( $woo ) && empty( $gal ) ) {
            wp_send_json_error( array( 'message' => __( 'Nie zaznaczono zamówień.', 'fotozlecenia' ) ) );
        }
        // Na całe żądanie: zamówienia z galerii w kasie Woo anuluje FotoWybór w tym samym żądaniu (granica — nagłówek klasy).
        add_filter( self::MAIL_KLIENTA, '__return_false' );
        $sklep = self::anuluj_woo( $woo );
        $g     = empty( $gal ) ? array( 'anulowane' => array(), 'bledy' => array() ) : FotoZlecenia_Galerie::anuluj( $gal );
        if ( is_wp_error( $g ) ) {
            $g = array( 'anulowane' => array(), 'bledy' => array_fill_keys( $gal, $g->get_error_message() ) );
        }
        wp_send_json_success( array( 'tekst' => self::podsumowanie( count( $sklep['ok'] ), $sklep['bledy'], $g ), 'bledy' => count( $sklep['bledy'] ) + count( $g['bledy'] ) ) );
    }

    /**
     * Komunikat po „Anuluj zaznaczone”: ile anulowano w sklepie i z galerii, każda odmowa z numerem i powodem.
     *
     * @param int                                                   $sklep      anulowane zamówienia sklepu
     * @param array<int, string>                                    $woo_bledy  numer → powód
     * @param array{anulowane: int[], bledy: array<string, string>} $galerie    wynik FotoWyboru (błędy: numer z listy → powód)
     */
    public static function podsumowanie( $sklep, array $woo_bledy, array $galerie ) {
        $czesci = array();
        if ( $sklep > 0 ) {
            $czesci[] = sprintf( 'Anulowane zamówienia sklepu: %d.', $sklep );
        }
        if ( array() !== $galerie['anulowane'] ) {
            $czesci[] = sprintf( 'Anulowane zamówienia z galerii: %d.', count( $galerie['anulowane'] ) );
        }
        if ( array() !== $czesci ) {
            $czesci[] = 'Zostają na liście ze statusem „Anulowane”.';
        }
        foreach ( $woo_bledy as $nr => $powod ) {
            $czesci[] = sprintf( 'Nie anulowano #%d: %s', $nr, $powod );
        }
        foreach ( $galerie['bledy'] as $numer => $powod ) {
            $czesci[] = sprintf( 'Nie anulowano zamówienia z galerii #%s: %s', $numer, $powod );
        }
        return array() === $czesci ? 'Nic nie anulowano.' : implode( ' ', $czesci );
    }

    /** Czy zamówienie sklepu wolno anulować: null = tak (czeka na wpłatę albo już anulowane); inaczej powód. */
    public static function odmowa_woo( $status, $nazwa ) {
        if ( '' === $status ) {
            return 'Nie ma takiego zamówienia.';
        }
        if ( 'cancelled' === $status || in_array( $status, self::WOO_BEZ_WPLATY, true ) ) {
            return null;
        }
        return sprintf( 'ma status „%s” — anulować można tylko czekające na wpłatę (opłacone cofa zwrot w WooCommerce).', $nazwa );
    }

    /**
     * Zamówienia sklepu → „Anulowane” WooCommerce (zamówienie z galerii płacone w Woo FotoWybór cofa sam, słuchając zmiany
     * statusu). Wynik z ponownego odczytu.
     *
     * @param int[] $ids
     * @return array{ok: int[], bledy: array<int, string>}
     */
    private static function anuluj_woo( array $ids ) {
        $out = array( 'ok' => array(), 'bledy' => array() );
        foreach ( $ids as $id ) {
            $o      = wc_get_order( $id );
            $status = $o ? (string) $o->get_status() : '';
            $powod  = self::odmowa_woo( $status, '' === $status ? '' : wc_get_order_status_name( $status ) );
            if ( null !== $powod ) {
                $out['bledy'][ $id ] = $powod;
                continue;
            }
            if ( 'cancelled' !== $status ) {
                $o->update_status( 'cancelled', __( 'Anulowane z listy FotoZleceń.', 'fotozlecenia' ) );
            }
            $po = wc_get_order( $id );
            if ( ! $po || 'cancelled' !== $po->get_status() ) {
                $out['bledy'][ $id ] = __( 'WooCommerce nie anulował zamówienia.', 'fotozlecenia' );
                continue;
            }
            $out['ok'][] = $id;
        }
        return $out;
    }
}
