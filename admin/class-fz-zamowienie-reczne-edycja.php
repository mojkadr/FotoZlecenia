<?php
/**
 * Poprawka zamówienia spoza sklepu (2.16.0): przycisk ✏️ na liście otwiera okno „Dodaj zamówienie” z danymi
 * zamówienia. Zmienić można klienta, kontakt, kwotę, uwagi i pozycje (format i ilość odbitki, dodanie i usunięcie
 * zdjęcia albo pliku RAW) oraz rodzaj zwykłe ↔ prywatne. Zamówienia ze sklepu i z galerii tu nie trafiają.
 *
 * Czysta logika: FotoZlecenia_Zamowienie_Reczne (zachowane(), rodzaj_po_edycji(), sprawdz()); zapis: …_Zapis.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zamowienie_Reczne_Edycja {

    const FOLDER_KLIENTA = '_ada_qnap_client_folder'; // Zapisuje go FotoDostęp przy wydaniu plików.

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_manual_dane', array( __CLASS__, 'ajax_dane' ) );
        add_action( 'wp_ajax_fotozlecenia_manual_zapisz', array( __CLASS__, 'ajax_zapisz' ) );
    }

    private static function blad( $tekst ) {
        wp_send_json_error( array( 'message' => $tekst ) );
    }

    /** Tekst z żądania (pole, które nie jest tekstem, = ''). Nonce sprawdza dostep(). */
    private static function pole( $nazwa ) {
        return isset( $_POST[ $nazwa ] ) && is_string( $_POST[ $nazwa ] ) ? wp_unslash( $_POST[ $nazwa ] ) : ''; // phpcs:ignore WordPress.Security -- wartość czyści wywołujący.
    }

    /** @return int numer zamówienia z żądania */
    private static function dostep() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            self::blad( __( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        return absint( $_POST['order_id'] ?? 0 );
    }

    /** Zamówienie spoza sklepu; inne zamówienie (ze sklepu, z galerii, nieistniejące) kończy żądanie błędem. */
    private static function zamowienie( $id ) {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : false;
        if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_pjo_manual_order' ) ) {
            self::blad( __( 'Tu da się poprawić tylko zamówienie spoza sklepu.', 'fotozlecenia' ) );
        }
        // Bez FotoDostępu nie widać, które pozycje są plikami RAW — zapis zgubiłby je.
        $powod = FotoZlecenia_Zamowienie_Reczne::RAW === self::rodzaj( $order ) ? FotoZlecenia_Zamowienie_Reczne_Panel::raw_niedostepny() : '';
        if ( '' !== $powod ) {
            self::blad( $powod );
        }
        return $order;
    }

    private static function rodzaj( WC_Order $order ) {
        return FotoZlecenia_Zamowienie_Reczne::rodzaj( $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META ) );
    }

    /** Dane zamówienia dla okna; pozycja istniejąca niesie `item` (id), po którym wraca przy zapisie. */
    public static function ajax_dane() {
        $order   = self::zamowienie( self::dostep() );
        $pozycje = array();
        foreach ( FotoZlecenia_Zamowienie_Reczne_Zapis::pozycje( $order ) as $id => $p ) {
            if ( isset( $p['sciezka'] ) ) {
                $ukosnik   = (int) strrpos( $p['sciezka'], '/' );
                $pozycje[] = array( 'item' => $id, 'file' => substr( $p['sciezka'], $ukosnik + 1 ), 'dir' => substr( $p['sciezka'], 0, $ukosnik ) );
                continue;
            }
            $pozycje[] = array( 'item' => $id, 'file' => $p['nazwa'], 'dir' => '', 'format' => $p['format'], 'qty' => $p['ile'] );
        }
        wp_send_json_success( array(
            'order_id' => $order->get_id(),
            'stan'     => FotoZlecenia_Zamowienie_Reczne_Zapis::stan( $order ),
            'rodzaj'   => self::rodzaj( $order ),
            'klient'   => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            'email'    => $order->get_billing_email(),
            'telefon'  => $order->get_billing_phone(),
            'kwota'    => (float) $order->get_total() > 0 ? wc_format_decimal( $order->get_total(), 2 ) : '',
            'uwagi'    => $order->get_customer_note(),
            'pozycje'  => $pozycje,
        ) );
    }

    public static function ajax_zapisz() {
        global $wpdb;
        $id = self::dostep();
        // Blokada PRZED odczytem zamówienia: drugie równoległe żądanie czeka i czyta już stan po pierwszym.
        // Zwalnia ją koniec żądania (zamknięcie połączenia z bazą) — każda ścieżka niżej kończy się odpowiedzią.
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', 'fotozlecenia_edycja_' . $id ) ) ) {
            self::blad( __( 'To zamówienie zapisuje właśnie inne okno — spróbuj za chwilę.', 'fotozlecenia' ) );
        }
        $order = self::zamowienie( $id );
        $klucz = self::klucz_zadania();
        $bylo  = FotoZlecenia_Zamowienie_Reczne_Zapis::wynik_powtorki( $klucz, $order->get_meta( FotoZlecenia_Zamowienie_Reczne_Zapis::META_POPRAWKI ) );
        if ( null !== $bylo ) {
            wp_send_json_success( $bylo ); // To samo żądanie drugi raz: wynik pierwszego, bez drugiego zapisu.
        }
        if ( FotoZlecenia_Zamowienie_Reczne_Zapis::stan( $order ) !== self::pole( 'stan' ) ) {
            self::blad( __( 'Zamówienie zmieniło się od otwarcia okna — zamknij okno i otwórz je jeszcze raz.', 'fotozlecenia' ) );
        }
        $rodzaj = FotoZlecenia_Zamowienie_Reczne::rodzaj_po_edycji( self::rodzaj( $order ), self::pole( 'rodzaj' ) );
        if ( '' === $rodzaj ) {
            self::blad( __( 'Pliki RAW i odbitki to różne zamówienia — rodzaju nie da się tak zmienić. Dodaj nowe zamówienie.', 'fotozlecenia' ) );
        }
        $wej        = json_decode( self::pole( 'items' ), true );
        $wej        = is_array( $wej ) ? $wej : array();
        $istniejace = FotoZlecenia_Zamowienie_Reczne_Zapis::pozycje( $order );
        $zachowane  = FotoZlecenia_Zamowienie_Reczne::zachowane( $wej, $istniejace, $rodzaj, FotoZlecenia_Folder_Builder::known_formats() );
        $dane       = self::sprawdzone( $rodzaj, $wej, $zachowane );
        $ile        = FotoZlecenia_Zamowienie_Reczne_Zapis::zmien( $order, $dane, $zachowane, $istniejace );
        $odp        = array(
            'order_id' => $order->get_id(),
            'pozycje'  => count( $zachowane ) + count( $dane['pozycje'] ),
            'zmiany'   => $ile,
            'message'  => sprintf( __( 'Zapisano zamówienie #%d.', 'fotozlecenia' ), $order->get_id() ),
            'uwaga'    => self::uwaga( $order, $rodzaj, $ile ),
        );
        FotoZlecenia_Zamowienie_Reczne_Zapis::zapamietaj_poprawke( $order, $klucz, $odp );
        wp_send_json_success( $odp );
    }

    /** Klucz tego żądania: klucz okna i to, co okno wysłało (te same dane drugi raz = to samo żądanie). */
    private static function klucz_zadania() {
        $pola = array();
        foreach ( array( 'stan', 'rodzaj', 'client_name', 'client_email', 'client_phone', 'amount', 'note', 'items' ) as $nazwa ) {
            $pola[ $nazwa ] = self::pole( $nazwa );
        }
        return FotoZlecenia_Zamowienie_Reczne_Zapis::klucz_zadania( self::pole( 'klucz' ), $pola );
    }

    /** Dane z okna po sprawdzeniu; błąd kończy żądanie. `pozycje` wyniku to pozycje nowe. */
    private static function sprawdzone( $rodzaj, array $wej, array $zachowane ) {
        $dane = FotoZlecenia_Zamowienie_Reczne::sprawdz( array(
            'rodzaj'  => $rodzaj,
            'klient'  => sanitize_text_field( self::pole( 'client_name' ) ),
            'email'   => sanitize_text_field( self::pole( 'client_email' ) ),
            'telefon' => sanitize_text_field( self::pole( 'client_phone' ) ),
            'kwota'   => sanitize_text_field( self::pole( 'amount' ) ),
            'uwagi'   => sanitize_textarea_field( self::pole( 'note' ) ),
            'pozycje' => $wej,
        ), FotoZlecenia_Folder_Builder::known_formats(), FotoZlecenia_Zamowienie_Reczne::korzen_z_ustawien( $rodzaj ), $zachowane );
        if ( isset( $dane['blad'] ) ) {
            self::blad( $dane['blad'] );
        }
        if ( '' !== $dane['email'] && ! is_email( $dane['email'] ) ) {
            self::blad( __( 'Nieprawidłowy adres e-mail.', 'fotozlecenia' ) ); // WooCommerce odrzuciłby go wyjątkiem.
        }
        return $dane;
    }

    private static function uwaga( WC_Order $order, $rodzaj, array $ile ) {
        global $wpdb;
        $paczka = (string) $wpdb->get_var( $wpdb->prepare( "SELECT print_batch FROM {$wpdb->prefix}fotozlecenia_order_meta WHERE order_id = %d", $order->get_id() ) );
        return FotoZlecenia_Zamowienie_Reczne_Zapis::uwaga_po_edycji(
            $rodzaj,
            $ile,
            'yes' === $order->get_meta( FotoZlecenia_Zamowienie_Reczne_Panel::ZNACZNIK_DOSTEPU ),
            (string) $order->get_meta( self::FOLDER_KLIENTA ),
            $paczka
        );
    }
}
