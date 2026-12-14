<?php
/**
 * Zamówienie spoza sklepu — zapis i wydanie (2.15.0; do 2.14.2 w klasie listy zamówień). Trzy rodzaje: zwykłe,
 * prywatne (bez kwoty, poza raportem księgowym) i pliki RAW (pliki wskazane pełną ścieżką, wydaje je FotoDostęp).
 * Sprawdzenie danych: FotoZlecenia_Zamowienie_Reczne (czysta logika); okno i skrypt: FotoZlecenia_Zamowienie_Reczne_Widok;
 * zapis w WooCommerce i klucz jednorazowy: FotoZlecenia_Zamowienie_Reczne_Zapis; poprawka zamówienia: …_Edycja.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zamowienie_Reczne_Panel {

    const AKCJA_FOTODOSTEPU = 'woocommerce_order_action_fotodostep_force_grant';
    const AKCJA_STARA       = 'woocommerce_order_action_ada_force_reprocess';
    const STALA_PLIKU       = 'FotoDostep\Woo\ITEM_FILE';
    const ZNACZNIK_DOSTEPU  = '_ada_access_granted';

    /** @var int Zamówienie, któremu ten proces właśnie nadaje dostęp (0 = żadnemu). */
    private static $nadawane = 0;

    /** @var string Zapis wysyłki maila z dostępem sprzed nadania (2.21.0): po nim widać, czy to nadanie wysłało maila. */
    private static $mail_przed = '';

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_wydanie_stan', array( __CLASS__, 'ajax_stan_wydania' ) );
        add_action( 'wp_ajax_fotozlecenia_manual_browse', array( __CLASS__, 'ajax_przegladaj' ) );
        add_action( 'wp_ajax_fotozlecenia_add_manual_order', array( __CLASS__, 'ajax_dodaj' ) );
        add_action( 'wp_ajax_fotozlecenia_regrant_access', array( __CLASS__, 'ajax_nadaj_dostep' ) );
    }

    private static function sprawdz_dostep() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
    }

    /** Tekst z żądania (pole, które nie jest tekstem, = ''). */
    private static function pole( $nazwa ) {
        return isset( $_POST[ $nazwa ] ) && is_string( $_POST[ $nazwa ] ) ? wp_unslash( $_POST[ $nazwa ] ) : ''; // phpcs:ignore WordPress.Security -- nonce w sprawdz_dostep(), wartość czyści wywołujący.
    }

    /** Powód, dla którego zamówienia RAW nie da się tu wydać ('' = można). */
    public static function raw_niedostepny() {
        if ( ! function_exists( 'wc_create_order' ) ) {
            return __( 'Zamówienia spoza sklepu wymagają WooCommerce.', 'fotozlecenia' );
        }
        if ( ! defined( self::STALA_PLIKU ) || ! has_action( self::AKCJA_FOTODOSTEPU ) ) {
            return __( 'Pliki RAW wydaje FotoDostęp 0.3.6 lub nowszy z włączoną częścią sklepową (bez Photo Access).', 'fotozlecenia' );
        }
        return '';
    }

    /**
     * Przeglądarka folderu na NAS-ie dla okna zamówienia: podfoldery + pliki pasujące do rodzaju (zdjęcia albo RAW-y).
     * Ścieżka spoza folderu startowego wraca do niego — nie da się wyjść wyżej po NAS-ie.
     */
    public static function ajax_przegladaj() {
        self::sprawdz_dostep();
        $rodzaj = FotoZlecenia_Zamowienie_Reczne::rodzaj( self::pole( 'rodzaj' ) );
        $root   = FotoZlecenia_Zamowienie_Reczne::korzen_z_ustawien( $rodzaj );
        $path   = FotoZlecenia_Zamowienie_Reczne::w_folderze( self::pole( 'path' ), $root );
        $path   = '' === $path ? $root : $path;
        $qnap   = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            wp_send_json_error( array( 'message' => __( 'QNAP nie jest skonfigurowany (Ustawienia → QNAP).', 'fotozlecenia' ) ) );
        }
        if ( ! $qnap->login() ) {
            wp_send_json_error( array( 'message' => __( 'Logowanie do QNAP: ', 'fotozlecenia' ) . $qnap->last_error ) );
        }
        $items = $qnap->get_list( $path );
        $qnap->logout();
        if ( false === $items ) {
            wp_send_json_error( array( 'message' => $qnap->last_error ?: __( 'Nie można wylistować ścieżki.', 'fotozlecenia' ) ) );
        }
        $folders = array();
        $files   = array();
        foreach ( (array) $items as $it ) {
            $name = (string) ( $it['filename'] ?? '' );
            if ( '' === $name || in_array( $name[0], array( '.', '@' ), true ) ) {
                continue; // Także foldery systemowe QNAP-a (.@__thumb, @Recycle).
            }
            if ( ! empty( $it['isfolder'] ) ) {
                $folders[] = $name;
            } elseif ( FotoZlecenia_Zamowienie_Reczne::plik_pasuje( $name, $rodzaj ) ) {
                $files[] = $name;
            }
        }
        sort( $folders );
        sort( $files );
        wp_send_json_success( array( 'root' => $root, 'path' => $path, 'folders' => $folders, 'files' => $files ) );
    }

    /** Dodaj zamówienie spoza sklepu: prawdziwe zamówienie WooCommerce (lista, statusy, paczki druku działają jak zwykle). */
    public static function ajax_dodaj() {
        self::sprawdz_dostep();
        if ( ! function_exists( 'wc_create_order' ) ) {
            wp_send_json_error( array( 'message' => __( 'WooCommerce nieaktywne.', 'fotozlecenia' ) ) );
        }
        $rodzaj = FotoZlecenia_Zamowienie_Reczne::rodzaj( self::pole( 'rodzaj' ) );
        $powod  = FotoZlecenia_Zamowienie_Reczne::RAW === $rodzaj ? self::raw_niedostepny() : '';
        if ( '' !== $powod ) {
            wp_send_json_error( array( 'message' => $powod ) );
        }
        $pozycje = json_decode( self::pole( 'items' ), true );
        $dane    = FotoZlecenia_Zamowienie_Reczne::sprawdz( array(
            'rodzaj'  => $rodzaj,
            'klient'  => sanitize_text_field( self::pole( 'client_name' ) ),
            'email'   => sanitize_text_field( self::pole( 'client_email' ) ),
            'telefon' => sanitize_text_field( self::pole( 'client_phone' ) ),
            'kwota'   => sanitize_text_field( self::pole( 'amount' ) ),
            'uwagi'   => sanitize_textarea_field( self::pole( 'note' ) ),
            'pozycje' => is_array( $pozycje ) ? $pozycje : array(),
        ), FotoZlecenia_Folder_Builder::known_formats(), FotoZlecenia_Zamowienie_Reczne::korzen_z_ustawien( $rodzaj ) );
        if ( isset( $dane['blad'] ) ) {
            wp_send_json_error( array( 'message' => $dane['blad'] ) );
        }
        if ( '' !== $dane['email'] && ! is_email( $dane['email'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Nieprawidłowy adres e-mail.', 'fotozlecenia' ) ) ); // WooCommerce odrzuciłby go wyjątkiem.
        }
        // 2.16.0: klucz z okna — żądanie powtórzone przez przeglądarkę albo serwer dostaje zamówienie z pierwszego.
        $klucz = FotoZlecenia_Zamowienie_Reczne_Zapis::klucz_zadania( self::pole( 'klucz' ), $dane );
        if ( '' !== $klucz && ! FotoZlecenia_Zamowienie_Reczne_Zapis::zajmij( $klucz ) ) {
            $id = FotoZlecenia_Zamowienie_Reczne_Zapis::wynik( $klucz );
            if ( 0 === $id ) {
                wp_send_json_error( array( 'message' => __( 'To zamówienie właśnie się dodaje — odśwież listę za chwilę.', 'fotozlecenia' ) ) );
            }
            self::dodane( $id, $dane, true );
        }
        $order = FotoZlecenia_Zamowienie_Reczne_Zapis::utworz( $dane );
        FotoZlecenia_Zamowienie_Reczne_Zapis::zapamietaj( $klucz, is_wp_error( $order ) ? 0 : $order->get_id() );
        if ( is_wp_error( $order ) ) {
            wp_send_json_error( array( 'message' => $order->get_error_message() ) );
        }
        self::dodane( $order->get_id(), $dane, false );
    }

    private static function dodane( $order_id, array $dane, $powtorka ) {
        wp_send_json_success( array(
            'order_id' => $order_id,
            'items'    => count( $dane['pozycje'] ),
            'rodzaj'   => $dane['rodzaj'],
            'powtorka' => $powtorka,
            'message'  => sprintf( __( 'Dodano zamówienie #%d.', 'fotozlecenia' ), $order_id ),
        ) );
    }

    /**
     * Przycisk 🔓 na liście i drugi krok po dodaniu zamówienia RAW: nadaj dostęp, klient dostaje maila z linkiem.
     * 2.15.1: przeglądarka dostaje odpowiedź od razu, a kopiowanie plików i mail idą po zamknięciu połączenia —
     * zamknięcie okna albo karty niczego nie przerywa. Stan i wynik zapisane przy zamówieniu pokazuje lista.
     */
    public static function ajax_nadaj_dostep() {
        self::sprawdz_dostep();
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $_POST['order_id'] ?? 0 ) ) : false;
        if ( ! $order ) {
            wp_send_json_error( array( 'message' => __( 'Nie znaleziono zamówienia.', 'fotozlecenia' ) ) );
        }
        if ( '' === self::akcja( $order ) ) {
            wp_send_json_error( array( 'message' => self::nadaj_dostep( $order )['opis'] ) ); // Nie ma czym wydać — powód od razu.
        }
        if ( 'w_toku' === FotoZlecenia_Zamowienie_Reczne::stan_wydania( $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META_WYDANIA ), time() )['stan'] ) {
            // Drugie kliknięcie w trakcie nie wydaje drugi raz (klient dostałby dwa maile).
            wp_send_json_success( array( 'w_tle' => true, 'message' => __( 'Dostęp do tego zamówienia już się nadaje w tle.', 'fotozlecenia' ) ) );
        }
        self::$nadawane   = (int) $order->get_id();
        self::$mail_przed = (string) $order->get_meta( FotoZlecenia_Wydanie::META_MAILA );
        self::zapisz_stan( self::$nadawane, 'w_toku', '' );
        register_shutdown_function( array( __CLASS__, 'po_przerwaniu' ) );
        $w_tle = self::odpowiedz_i_zamknij_polaczenie( array( 'w_tle' => true, 'message' => __( 'Dostęp nadaje się w tle — możesz zamknąć okno. Wynik pokaże się przy zamówieniu na liście.', 'fotozlecenia' ) ) );
        $wynik = self::nadaj_dostep( $order );
        self::zapisz_stan( self::$nadawane, $wynik['ok'] ? 'gotowe' : 'blad', $wynik['opis'] );
        self::$nadawane = 0;
        if ( $w_tle ) {
            exit;
        }
        if ( ! $wynik['ok'] ) {
            wp_send_json_error( array( 'message' => $wynik['opis'] ) );
        }
        wp_send_json_success( array( 'message' => $wynik['opis'] ) );
    }

    /**
     * Odpowiedź dla przeglądarki od razu, dalsza praca po zamknięciu połączenia (LiteSpeed, PHP-FPM).
     * false = serwer tego nie umie: praca idzie w żądaniu, odpowiedź na końcu (jak do 2.15.0).
     */
    private static function odpowiedz_i_zamknij_polaczenie( array $dane ) {
        $zamknij = function_exists( 'litespeed_finish_request' ) ? 'litespeed_finish_request' : ( function_exists( 'fastcgi_finish_request' ) ? 'fastcgi_finish_request' : '' );
        if ( '' === $zamknij ) {
            return false;
        }
        ignore_user_abort( true );
        nocache_headers();
        header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
        echo wp_json_encode( array( 'success' => true, 'data' => $dane ) );
        $zamknij();
        return true;
    }

    /** Stan nadawania przy zamówieniu — świeży odczyt, bo akcja wydania zapisuje zamówienie po swojemu. */
    private static function zapisz_stan( $order_id, $stan, $opis ) {
        $order = wc_get_order( (int) $order_id );
        if ( $order ) {
            $order->update_meta_data( FotoZlecenia_Zamowienie_Reczne::META_WYDANIA, array( 'stan' => $stan, 'od' => time(), 'opis' => $opis, 'mail_przed' => self::$mail_przed ) );
            $order->save();
        }
    }

    /** Proces przerwany błędem PHP w trakcie nadawania: wpis przy zamówieniu, żeby 🔓 nie czekał na limit czasu. */
    public static function po_przerwaniu() {
        if ( self::$nadawane > 0 ) {
            self::zapisz_stan( self::$nadawane, 'blad', __( 'Nadawanie dostępu przerwał błąd na serwerze. Użyj 🔓, żeby spróbować jeszcze raz.', 'fotozlecenia' ) );
        }
    }

    /**
     * Stan nadawania dostępu przy zamówieniu — dla listy i dla odpytywania. 2.21.0: po udanym nadaniu z trwałym śladem
     * (kiedy nadano, kiedy wyszedł mail z linkiem), więc po przeładowaniu widać to samo, co na żywo.
     *
     * @param WC_Abstract_Order $order
     * @return array{stan: string, opis: string, tekst?: string, mail?: string}
     */
    public static function stan_zamowienia( $order ) {
        $zapis = $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META_WYDANIA );
        $stan  = FotoZlecenia_Zamowienie_Reczne::stan_wydania( $zapis, time() );
        if ( 'gotowe' !== $stan['stan'] ) {
            return $stan;
        }
        $od    = (int) ( $zapis['od'] ?? 0 );
        $przed = is_string( $zapis['mail_przed'] ?? null ) ? $zapis['mail_przed'] : null;
        return FotoZlecenia_Wydanie::slad( $stan, $przed, $od > 0 ? wp_date( 'Y-m-d H:i:s', $od ) : '', (string) $order->get_meta( FotoZlecenia_Wydanie::META_MAILA ) );
    }

    /** Lista odpytuje o zamówienia ze znaczkiem „nadaję dostęp” (zwykle jedno; najwyżej 20 naraz). */
    public static function ajax_stan_wydania() {
        self::sprawdz_dostep();
        $stany = array();
        foreach ( array_slice( array_filter( array_map( 'absint', explode( ',', self::pole( 'ids' ) ) ) ), 0, 20 ) as $id ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : false;
            if ( $order ) {
                $stany[ $id ] = self::stan_zamowienia( $order );
            }
        }
        wp_send_json_success( array( 'stany' => $stany ) );
    }

    /** Akcja WooCommerce wydająca pliki tego zamówienia ('' = nie ma czym wydać). */
    private static function akcja( WC_Order $order ) {
        return FotoZlecenia_Zamowienie_Reczne::akcja_wydania( (string) $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META ), (bool) has_action( self::AKCJA_FOTODOSTEPU ), (bool) has_action( self::AKCJA_STARA ), defined( self::STALA_PLIKU ) );
    }

    /**
     * Wydanie plików zamówienia akcją WooCommerce wtyczki wydającej (ta sama, co „Wymuś” w ekranie zamówienia).
     * Wynik czytany ze stanu zamówienia po akcji, nie z tego, że akcja została wywołana.
     *
     * @return array{ok: bool, opis: string}
     */
    public static function nadaj_dostep( WC_Order $order ) {
        $akcja = self::akcja( $order );
        if ( '' === $akcja ) {
            $brak = FotoZlecenia_Zamowienie_Reczne::RAW === (string) $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META ) ? self::raw_niedostepny() : __( 'Wtyczka wydająca zdjęcia (FotoDostęp albo Photo Access) nie jest aktywna na tej stronie.', 'fotozlecenia' );
            return array( 'ok' => false, 'opis' => $brak );
        }
        $przed = self::notatki( $order->get_id(), 1 );
        @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- kopiowanie plików na NAS-ie trwa.
        ignore_user_abort( true );
        do_action( 'woocommerce_order_action_' . $akcja, $order );
        $po   = wc_get_order( $order->get_id() );
        $nowe = array();
        foreach ( array_reverse( self::notatki( $order->get_id(), 6 ) ) as $n ) {
            if ( (int) $n->id > (int) ( $przed[0]->id ?? 0 ) ) {
                $nowe[] = (string) $n->content;
            }
        }
        return FotoZlecenia_Zamowienie_Reczne::opis_wydania( $po && 'yes' === $po->get_meta( self::ZNACZNIK_DOSTEPU ), $nowe );
    }

    /** Ostatnie notatki zamówienia, od najnowszej. */
    private static function notatki( $order_id, $ile ) {
        return (array) wc_get_order_notes( array( 'order_id' => (int) $order_id, 'limit' => (int) $ile, 'orderby' => 'id', 'order' => 'DESC' ) );
    }
}
