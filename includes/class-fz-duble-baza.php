<?php
/**
 * Duble zamówień (2.17.0) — odczyty z bazy, automat po wpłacie i przenoszenie do kosza. Reguły: `FotoZlecenia_Duble`.
 *
 * Automat (opcja `fotozlecenia_duble_auto`, domyślnie wyłączona): zamówienie przechodzi z nieopłaconego na opłacone →
 * identyczne nieopłacone zamówienia tego klienta idą do kosza WooCommerce, z notatką przy obu. Zaległe duble
 * (sprzed włączenia automatu) liczy `zalegle()` — dla znaczków i paska na liście zamówień.
 *
 * Zapytania: kontakty jednym zapytaniem na zestaw statusów (HPOS i klasyczne wpisy), pozycje z meta jednym na listę
 * zamówień, paczki druku jednym. Bez pętli z zapytaniem.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Duble_Baza {

    const CACHE = 'fotozlecenia_duble_zalegle';
    const TTL   = 300;
    const LIMIT = 300; // tyle najnowszych nieopłaconych zamówień sprawdza lista zaległych

    private static $zalegle = null;

    public static function boot() {
        add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'po_zmianie_statusu' ), 20, 4 );
    }

    public static function wlaczone() {
        return '1' === (string) get_option( FotoZlecenia_Duble::OPCJA, '' );
    }

    public static function zapomnij() {
        self::$zalegle = null;
        delete_transient( self::CACHE );
    }

    /** `woocommerce_order_status_changed` ( $id, $z, $na, $order ): wpłata za zamówienie sprząta jego nieopłacone duble. */
    public static function po_zmianie_statusu( $id, $z, $na, $order = null ) {
        self::zapomnij();
        if ( ! self::wlaczone() || ! FotoZlecenia_Duble::czy_wplata( $z, $na ) ) {
            return;
        }
        $order = $order instanceof WC_Order ? $order : wc_get_order( $id );
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        $plan = self::plan_po_wplacie( $order );
        self::do_kosza( $plan['kosz'] );
        if ( ! empty( $plan['pominiete'] ) ) {
            $order->add_order_note( sprintf( '[PJO] Nieopłacony dubel tego zamówienia jest już w paczce druku i zostaje: #%s. Zdecyduj ręcznie.', implode( ', #', array_keys( $plan['pominiete'] ) ) ) );
        }
    }

    /**
     * Nieopłacone duble właśnie opłaconego zamówienia. Datę wpłaty WooCommerce ustawia przed tą zmianą statusu i nie
     * nadpisuje jej przy kolejnych; bez daty (bramka jej nie zapisała) liczy się chwila obecna.
     *
     * @return array{kosz: array<int, int>, pominiete: array<int, int>}
     */
    public static function plan_po_wplacie( WC_Order $order ) {
        $pusto  = array( 'kosz' => array(), 'pominiete' => array() );
        $wplata = $order->get_date_paid();
        $ja     = array(
            'id'         => $order->get_id(),
            'email'      => (string) $order->get_billing_email(),
            'first_name' => (string) $order->get_billing_first_name(),
            'last_name'  => (string) $order->get_billing_last_name(),
            'company'    => (string) $order->get_billing_company(),
            'status'     => (string) $order->get_status(),
            'created'    => '',
            'paid'       => FotoZlecenia_Duble::czas_wplaty( $wplata ? (string) $wplata->getTimestamp() : '', gmdate( 'Y-m-d H:i:s' ) ),
        );
        $inne  = self::kontakty( FotoZlecenia_Duble::NIEOPLACONE, array( 'emaile' => array( $ja['email'] ), 'nazwy' => array( $ja['last_name'], $ja['company'] ) ) );
        $inne  = array_values( array_filter( $inne, static function ( $w ) use ( $ja ) {
            return (int) $w['id'] !== (int) $ja['id'];
        } ) );
        if ( empty( $inne ) ) {
            return $pusto;
        }
        $wiersze = array_merge( array( $ja ), $inne );
        $ident   = FotoZlecenia_Duble::identyczne( $wiersze, FotoZlecenia_Duble::podpisy( self::pozycje( array_column( $wiersze, 'id' ) ) ) );
        return empty( $ident ) ? $pusto : FotoZlecenia_Duble::do_kosza( $wiersze, $ident, self::w_paczkach() );
    }

    /**
     * Duble do kosza WooCommerce, z notatką przy dublu i przy opłaconym bliźniaku. Stan dubla czytany jeszcze raz tuż
     * przed usunięciem — w międzyczasie mogła przyjść wpłata.
     *
     * @param array<int, int> $pary dubel → opłacony bliźniak
     * @return array{ok: array<int, int>, bledy: array<int, string>}
     */
    public static function do_kosza( array $pary ) {
        $out = array( 'ok' => array(), 'bledy' => array() );
        foreach ( $pary as $id => $oplacony ) {
            $blad = self::jedno_do_kosza( (int) $id, (int) $oplacony );
            if ( '' === $blad ) {
                $out['ok'][ (int) $id ] = (int) $oplacony;
            } else {
                $out['bledy'][ (int) $id ] = $blad;
            }
        }
        $wg_oplaconego = array();
        foreach ( $out['ok'] as $id => $oplacony ) {
            $wg_oplaconego[ $oplacony ][] = $id;
        }
        foreach ( $wg_oplaconego as $oplacony => $duble ) {
            $o = wc_get_order( $oplacony );
            if ( $o instanceof WC_Order ) {
                $o->add_order_note( sprintf( '[PJO] Nieopłacone duble tego zamówienia (ten sam klient, te same pozycje) przeniesione do kosza: #%s. Przywrócenie: WooCommerce → Zamówienia → Kosz.', implode( ', #', $duble ) ) );
            }
        }
        self::zapomnij();
        return $out;
    }

    /** @return string '' = w koszu; inaczej powód, dla którego zamówienie zostało */
    private static function jedno_do_kosza( $id, $oplacony ) {
        $o = wc_get_order( $id );
        if ( ! $o instanceof WC_Order || ! in_array( $o->get_status(), FotoZlecenia_Duble::NIEOPLACONE, true ) ) {
            return 'Zamówienie nie czeka już na wpłatę — zostaje.';
        }
        $o->add_order_note( sprintf( '[PJO] Dubel zamówienia #%1$d (ten sam klient, te same pozycje) — przeniesione do kosza, bo #%1$d jest opłacone.', $oplacony ) );
        $o->delete( false );
        $po = wc_get_order( $id );
        return $po && 'trash' !== $po->get_status() ? 'WooCommerce nie przeniósł zamówienia do kosza.' : '';
    }

    /**
     * Zaległe duble dla listy zamówień: `znaczki` (zamówienie → identyczne), `kosz` i `pominiete` (dubel → opłacony).
     *
     * @return array{znaczki: array<int, int[]>, kosz: array<int, int>, pominiete: array<int, int>}
     */
    public static function zalegle( $swieze = false ) {
        if ( ! $swieze && null !== self::$zalegle ) {
            return self::$zalegle;
        }
        $z = $swieze ? false : get_transient( self::CACHE );
        if ( ! is_array( $z ) ) {
            $z = self::policz_zalegle();
            set_transient( self::CACHE, $z, self::TTL );
        }
        self::$zalegle = $z;
        return $z;
    }

    private static function policz_zalegle() {
        $pusto  = array( 'znaczki' => array(), 'kosz' => array(), 'pominiete' => array() );
        $nieopl = function_exists( 'wc_get_order' ) ? self::kontakty( FotoZlecenia_Duble::NIEOPLACONE, null, self::LIMIT ) : array();
        if ( empty( $nieopl ) ) {
            return $pusto;
        }
        $klienci = array( 'emaile' => array_column( $nieopl, 'email' ), 'nazwy' => array_merge( array_column( $nieopl, 'last_name' ), array_column( $nieopl, 'company' ) ) );
        $wiersze = array_merge( $nieopl, self::kontakty( FotoZlecenia_Duble::OPLACONE, $klienci ) );
        $ci_sami = FotoZlecenia_Duplicates::build_clusters( $wiersze );
        $wiersze = array_values( array_filter( $wiersze, static function ( $w ) use ( $ci_sami ) {
            return isset( $ci_sami[ (int) $w['id'] ] );
        } ) );
        if ( empty( $wiersze ) ) {
            return $pusto;
        }
        $ident = FotoZlecenia_Duble::identyczne( $wiersze, FotoZlecenia_Duble::podpisy( self::pozycje( array_column( $wiersze, 'id' ) ) ) );
        return empty( $ident ) ? $pusto : array( 'znaczki' => FotoZlecenia_Duble::znaczki( $wiersze, $ident ) ) + FotoZlecenia_Duble::do_kosza( $wiersze, $ident, self::w_paczkach() );
    }

    /* ---------------------------------------------------------------- baza */

    /**
     * Kontakty, status i daty zamówień w podanych statusach — jednym zapytaniem, od najnowszych.
     *
     * @param string[]                                          $statusy bez przedrostka `wc-`
     * @param array{emaile?: string[], nazwy?: string[]}|null $klienci zawężenie do klientów (e-mail, nazwisko, firma); null = wszyscy
     * @return array<int, array{id: string, email: string, first_name: string, last_name: string, company: string, status: string, created: string, paid: string}>
     */
    public static function kontakty( array $statusy, $klienci = null, $limit = 0 ) {
        global $wpdb;
        $hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        list( $warunek, $args ) = self::warunek( $klienci, $hpos ? array( 'o.billing_email', 'a.email' ) : array( 'email' ), $hpos ? array( 'a.last_name', 'a.company' ) : array( 'last_name', 'company' ) );
        if ( null === $warunek || empty( $statusy ) ) {
            return array();
        }
        $in  = implode( ',', array_fill( 0, count( $statusy ), '%s' ) );
        $sql = $hpos
            ? "SELECT o.id, COALESCE(NULLIF(o.billing_email, ''), a.email, '') AS email, COALESCE(a.first_name, '') AS first_name,
                    COALESCE(a.last_name, '') AS last_name, COALESCE(a.company, '') AS company, o.status AS status,
                    COALESCE(o.date_created_gmt, '') AS created, COALESCE(d.date_paid_gmt, '') AS paid
                FROM {$wpdb->prefix}wc_orders o
                LEFT JOIN {$wpdb->prefix}wc_order_addresses a ON a.order_id = o.id AND a.address_type = 'billing'
                LEFT JOIN {$wpdb->prefix}wc_order_operational_data d ON d.order_id = o.id
                WHERE o.type = 'shop_order' AND o.status IN ({$in})" . ( '' === $warunek ? '' : " AND {$warunek}" ) . '
                ORDER BY o.date_created_gmt DESC, o.id DESC'
            : "SELECT p.ID AS id, COALESCE(MAX(CASE WHEN m.meta_key = '_billing_email' THEN m.meta_value END), '') AS email,
                    COALESCE(MAX(CASE WHEN m.meta_key = '_billing_first_name' THEN m.meta_value END), '') AS first_name,
                    COALESCE(MAX(CASE WHEN m.meta_key = '_billing_last_name' THEN m.meta_value END), '') AS last_name,
                    COALESCE(MAX(CASE WHEN m.meta_key = '_billing_company' THEN m.meta_value END), '') AS company, p.post_status AS status,
                    p.post_date_gmt AS created, COALESCE(MAX(CASE WHEN m.meta_key = '_date_paid' THEN m.meta_value END), '') AS paid
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ('_billing_email', '_billing_first_name', '_billing_last_name', '_billing_company', '_date_paid')
                WHERE p.post_type = 'shop_order' AND p.post_status IN ({$in})
                GROUP BY p.ID" . ( '' === $warunek ? '' : " HAVING {$warunek}" ) . '
                ORDER BY p.post_date DESC, p.ID DESC';
        $args = array_merge( array_map( static function ( $s ) {
            return 'wc-' . FotoZlecenia_Duble::status( $s );
        }, array_values( $statusy ) ), $args );
        if ( $limit > 0 ) {
            $sql   .= ' LIMIT %d';
            $args[] = (int) $limit;
        }
        return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- same symbole zastępcze i stałe nazwy kolumn.
    }

    /**
     * Warunek SQL zawężający do klientów: '' = bez zawężenia, null = zawężenie do nikogo (klient bez e-maila i nazwiska).
     *
     * @return array{0: string|null, 1: string[]}
     */
    private static function warunek( $klienci, array $kol_email, array $kol_nazwa ) {
        if ( null === $klienci ) {
            return array( '', array() );
        }
        $czesci = array();
        $args   = array();
        foreach ( array( array( $kol_email, $klienci['emaile'] ?? array() ), array( $kol_nazwa, $klienci['nazwy'] ?? array() ) ) as $para ) {
            $wartosci = array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', (array) $para[1] ) ), 'strlen' ) ) );
            foreach ( empty( $wartosci ) ? array() : $para[0] as $kolumna ) {
                $czesci[] = $kolumna . ' IN (' . implode( ',', array_fill( 0, count( $wartosci ), '%s' ) ) . ')';
                $args     = array_merge( $args, $wartosci );
            }
        }
        return empty( $czesci ) ? array( null, array() ) : array( '(' . implode( ' OR ', $czesci ) . ')', $args );
    }

    /** Pozycje zamówień złączone z meta — wejście `FotoZlecenia_Duble::podpisy()`. Jedno zapytanie na całą listę. */
    public static function pozycje( array $ids ) {
        global $wpdb;
        $ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
        if ( empty( $ids ) ) {
            return array();
        }
        $in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        return (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT i.order_id, i.order_item_id, i.order_item_name, m.meta_key, m.meta_value
                FROM {$wpdb->prefix}woocommerce_order_items i
                LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id
                WHERE i.order_item_type = 'line_item' AND i.order_id IN ({$in})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- same %d.
            $ids
        ), ARRAY_A );
    }

    /** @return array<int, bool> numery zamówień sklepu, które są już w jakiejś paczce druku */
    public static function w_paczkach() {
        global $wpdb;
        return FotoZlecenia_Duble::w_paczkach( (array) $wpdb->get_col( "SELECT order_ids FROM {$wpdb->prefix}fotozlecenia_print_batches" ) );
    }
}
