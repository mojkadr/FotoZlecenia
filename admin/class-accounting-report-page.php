<?php
/**
 * Ekran Kwitek → „Raport księgowy” (adres `fotozlecenia-accounting-report` bez zmian: link z Przeglądu, zakładki
 * w przeglądarce). Od 2.25.1 jedyną treścią jest zestawienie transakcji z wyciągu MT940
 * (`FotoZlecenia_Raport_Miesieczny_Strona`) — stary formularz „zakres dat → zamówienia według daty zakupu” usunięty:
 * nowe zestawienie ma te same kolumny i źródła, a do tego miesiące według wpłat, zwroty, druk i arkusz kontrolny.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Accounting_Report_Page {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
    }

    /**
     * Dane firmy do nagłówka zestawienia — najpierw ustawienia FotoZleceń, brakujące pola z ustawień sklepu WooCommerce.
     *
     * @return array{name: string, address: string, nip: string, regon: string}
     */
    public function get_company_info() {
        $pjo = get_option( 'fotozlecenia_settings_company', array() );
        $name    = isset( $pjo['name'] )    && $pjo['name']    !== '' ? $pjo['name']    : '';
        $nip     = isset( $pjo['nip'] )     && $pjo['nip']     !== '' ? $pjo['nip']     : '';
        $regon   = isset( $pjo['regon'] )   && $pjo['regon']   !== '' ? $pjo['regon']   : '';
        $address = isset( $pjo['address'] ) && $pjo['address'] !== '' ? $pjo['address'] : '';

        if ( $name === '' ) {
            $name = get_bloginfo( 'name' );
        }
        if ( $address === '' && function_exists( 'WC' ) ) {
            $address_parts = array_filter( array(
                WC()->countries->get_base_address(),
                trim( WC()->countries->get_base_postcode() . ' ' . WC()->countries->get_base_city() ),
            ) );
            $address = implode( "\n", $address_parts );
        }
        if ( $nip === '' ) {
            $nip = get_option( 'woocommerce_store_vat_number', '' );
        }

        return array(
            'name'    => $name,
            'address' => $address,
            'nip'     => $nip,
            'regon'   => $regon,
        );
    }

    public function render() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Raport księgowy', 'fotozlecenia' ); ?></h1>
            <?php FotoZlecenia_Kwitek_Strona::zakladki(); // 2.23.0: raport jest zakładką Kwitka. ?>
            <?php FotoZlecenia_Raport_Miesieczny_Strona::karta(); ?>
        </div>
        <?php
    }
}
