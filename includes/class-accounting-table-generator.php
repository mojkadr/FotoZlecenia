<?php
/**
 * Klasa generująca tabelę księgową z zamówień WooCommerce
 *
 * @package FotoZlecenia
 */

// Zabezpieczenie przed bezpośrednim dostępem
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Klasa FotoZlecenia_Accounting_Table_Generator
 */
class FotoZlecenia_Accounting_Table_Generator {

    /**
     * Instancja singletona
     */
    private static $instance = null;

    /**
     * Pobierz instancję singletona
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Konstruktor
     */
    private function __construct() {
    }

    /**
     * Pobierz zamówienia dla zakresu dat — wszystkie źródła (raport księgowy): sklep WooCommerce, galerie, archiwum.
     *
     * @param string $date_from Data początkowa (format: Y-m-d)
     * @param string $date_to Data końcowa (format: Y-m-d)
     * @param array $statuses Statusy zamówień do uwzględnienia
     * @return array Tablica zamówień
     */
    public function get_orders( $date_from, $date_to = null, $statuses = array( 'completed', 'processing' ) ) {
        $date_to = null === $date_to ? current_time( 'Y-m-d' ) : $date_to;
        // 2.6.0: przychód ze wszystkich źródeł — dotąd raport widział tylko WooCommerce, a nowy sklep sprzedaje przez
        // galerie (Fluent Cart). Z kasy Woo zamówienia z galerii są już wyżej; archiwum = stary sklep z paczki eksportu.
        return FotoZlecenia_Raport_Zrodla::dolacz( $this->get_woo_orders( $date_from, $date_to, $statuses ), $date_from, $date_to );
    }

    /**
     * Same zamówienia sklepu WooCommerce z zakresu (2.13.0: „Przychód” w aplikacji liczy galerie i archiwum osobno —
     * z `get_orders()` liczył je dwa razy, jako „Sklep WooCommerce” i jako własne źródło).
     *
     * @param string $date_from Data początkowa (format: Y-m-d)
     * @param string $date_to Data końcowa (format: Y-m-d)
     * @param array $statuses Statusy zamówień do uwzględnienia
     * @return array Tablica zamówień
     */
    public function get_woo_orders( $date_from, $date_to = null, $statuses = array( 'completed', 'processing' ) ) {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return array(); // 2.14.2: strona bez WooCommerce — raport z galerii i archiwum.
        }
        // Jeśli nie podano daty końcowej, użyj dzisiejszej daty
        if ( null === $date_to ) {
            $date_to = current_time( 'Y-m-d' );
        }

        // Przygotuj argumenty zapytania
        $args = array(
            'limit'          => -1,
            'date_created'   => $date_from . '...' . $date_to,
            'status'         => $statuses,
            'orderby'        => 'date',
            'order'          => 'DESC',
            // v1.9.0: obiekty od razu — WooCommerce czyta je hurtem (zamówienia + meta kilkoma zapytaniami).
            // Wcześniej 'ids' + wc_get_order() na każde zamówienie = osobne zapytania per zamówienie (N+1).
            'return'         => 'objects',
        );

        return $this->wiersze( (array) wc_get_orders( $args ) );
    }

    /**
     * Wiersze raportu z zamówień sklepu. 2.15.0: zamówienie prywatne (rodzina, znajomi — rodzaj w metadanych
     * `_fz_rodzaj`) nie jest przychodem, więc nie trafia ani do raportu księgowego, ani do „Przychodu” w aplikacji.
     *
     * @param array $orders zamówienia WooCommerce (puste pozycje są pomijane)
     * @return array
     */
    public function wiersze( array $orders ) {
        $orders_data = array();
        foreach ( $orders as $order ) {
            if ( ! $order || FotoZlecenia_Zamowienie_Reczne::poza_raportem( $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META ) ) ) {
                continue;
            }
            $order_data = $this->extract_order_data( $order );
            if ( $order_data ) {
                $orders_data[] = $order_data;
            }
        }
        return $orders_data;
    }

    /**
     * Wyciągnij dane zamówienia
     *
     * @param WC_Order $order Obiekt zamówienia
     * @return array|null Dane zamówienia
     */
    private function extract_order_data( $order ) {
        if ( ! $order ) {
            return null;
        }

        // Data zakupu
        $date_created = $order->get_date_created();
        $date_purchase = $date_created ? $date_created->date( 'Y-m-d' ) : '';

        // Numer zamówienia
        $order_number = $order->get_order_number();

        // Status zamówienia
        $status = $this->get_order_status_label( $order->get_status() );

        // Klient
        $customer_name = $this->get_customer_name( $order );

        // Przychód netto
        $revenue_net = $this->calculate_net_revenue( $order );

        // Sposób płatności
        $payment_method = $this->get_payment_method_label( $order );

        return array(
            'date_purchase'   => $date_purchase,
            'order_number'    => $order_number,
            'status'          => $status,
            'customer'        => $customer_name,
            'revenue_net'     => $revenue_net,
            'total_gross'     => round( (float) $order->get_total(), 2 ),
            'payment_method'  => $payment_method,
        );
    }

    /**
     * Pobierz etykietę statusu zamówienia
     *
     * @param string $status Kod statusu
     * @return string Etykieta statusu
     */
    private function get_order_status_label( $status ) {
        $statuses = array(
            'pending'    => 'Oczekujące',
            'processing' => 'W trakcie realizacji',
            'on-hold'    => 'Wstrzymane',
            'completed'  => 'Zrealizowane',
            'cancelled'  => 'Anulowane',
            'refunded'   => 'Zwrócone',
            'failed'     => 'Niepowodzenie',
        );

        return isset( $statuses[ $status ] ) ? $statuses[ $status ] : ucfirst( $status );
    }

    /**
     * Pobierz imię i nazwisko klienta
     *
     * @param WC_Order $order Obiekt zamówienia
     * @return string Imię i nazwisko
     */
    private function get_customer_name( $order ) {
        $first_name = $order->get_billing_first_name();
        $last_name = $order->get_billing_last_name();

        $customer_name = trim( $first_name . ' ' . $last_name );

        // Jeśli nie ma imienia i nazwiska, użyj adresu email
        if ( empty( $customer_name ) ) {
            $customer_name = $order->get_billing_email();
        }

        return $customer_name;
    }

    /**
     * Oblicz przychód netto
     *
     * @param WC_Order $order Obiekt zamówienia
     * @return float Przychód netto
     */
    private function calculate_net_revenue( $order ) {
        // Suma zamówienia bez podatku
        $total = $order->get_total();
        $total_tax = $order->get_total_tax();

        $net_revenue = $total - $total_tax;

        return round( $net_revenue, 2 );
    }

    /**
     * Pobierz etykietę metody płatności
     *
     * @param WC_Order $order Obiekt zamówienia
     * @return string Etykieta metody płatności
     */
    private function get_payment_method_label( $order ) {
        $payment_method = $order->get_payment_method();
        $payment_method_title = $order->get_payment_method_title();

        // Mapowanie popularnych metod płatności
        $payment_methods = array(
            'bacs'   => 'przelew',
            'cod'    => 'gotówka przy odbiorze',
            'cheque' => 'czek',
            'paypal' => 'PayPal',
            'stripe' => 'karta kredytowa',
        );

        // Jeśli mamy mapowanie, użyj go
        if ( isset( $payment_methods[ $payment_method ] ) ) {
            return $payment_methods[ $payment_method ];
        }

        // W przeciwnym razie użyj tytułu metody płatności
        return ! empty( $payment_method_title ) ? $payment_method_title : $payment_method;
    }
}
