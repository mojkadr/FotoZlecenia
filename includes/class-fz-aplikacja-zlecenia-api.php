<?php
/**
 * Aplikacja na telefon (2.14.0) — API zakładek „Pakowanie” i „Wiadomości” (`/wp-json/fotozlecenia/v1/app/…`).
 * Dostęp jak w reszcie aplikacji: urządzenie z ciasteczka, zmiany tylko z nagłówkiem `X-FZ-App`, odpowiedzi bez
 * pamięci podręcznej. Wiadomość z telefonu idzie tą samą drogą co z panelu (`FotoZlecenia_Wiadomosci::wyslij`),
 * więc trafia do tej samej historii, a odpowiedź klienta wraca z Gmaila. Miniatury zdjęć wydaje rdzeń FotoPanelu
 * spod podpisanego adresu — połączony telefon dostaje je przez filtr `fotopanel_file_access`.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Aplikacja_Zlecenia_Api {

    const LIMIT_PAKOWANIA = 200; // Najnowszych opłaconych zamówień, wśród których szukamy niespakowanych.
    const LIMIT_WATKOW    = 50;

    public static function boot() {
        add_action( 'rest_api_init', array( __CLASS__, 'trasy' ) );
        add_filter( 'fotopanel_file_access', array( __CLASS__, 'plik' ), 10, 4 );
    }

    public static function trasy() {
        $ns   = FotoZlecenia_Aplikacja_Api::NS;
        $get  = array( 'FotoZlecenia_Aplikacja_Api', 'dostep' );
        $post = array( 'FotoZlecenia_Aplikacja_Api', 'dostep_zmiana' );
        register_rest_route( $ns, '/app/pakowanie', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'pakowanie' ), 'permission_callback' => $get ) );
        register_rest_route( $ns, '/app/pakowanie/(?P<id>[1-9]\d{0,18})', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'zrealizuj' ), 'permission_callback' => $post ) );
        register_rest_route( $ns, '/app/wiadomosci', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'watki' ), 'permission_callback' => $get ) );
        register_rest_route( $ns, '/app/wiadomosci/(?P<id>[1-9]\d{0,18})', array(
            array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'watek' ), 'permission_callback' => $get ),
            array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'wyslij' ), 'permission_callback' => $post ),
        ) );
    }

    private static function odp( $dane, $status = 200 ) {
        return FotoZlecenia_Aplikacja_Api::bez_cache( $dane, $status );
    }

    private static function blad( $kod, $tekst, $status ) {
        return self::odp( new WP_Error( $kod, $tekst, array( 'status' => $status ) ) );
    }

    /** Filtr rdzenia: zdjęcie spod ważnego podpisu dla połączonego telefonu (miniatura i podgląd). */
    public static function plik( $juz, $photo_id = 0, $gallery_id = 0, $wariant = '' ) {
        $polaczone = true !== $juz && null !== FotoZlecenia_Aplikacja_Urzadzenia::z_ciasteczka();
        return FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( $juz, $polaczone, (string) $wariant );
    }

    /** Zamówienie z galerii po numerze wewnętrznym albo null. */
    private static function zamowienie( $id ) {
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( (int) $id ), 'limit' => 1 ) );
        return is_wp_error( $lista ) || empty( $lista ) ? null : $lista[0];
    }

    /* ---------------------------------------------------------------- trasy */

    /** Opłacone zamówienia, w których jest co spakować — od najdawniej opłaconych. */
    public static function pakowanie() {
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'status' => 'paid', 'limit' => self::LIMIT_PAKOWANIA ) );
        if ( is_wp_error( $lista ) ) {
            return self::blad( 'fz_app_galerie', $lista->get_error_message(), 503 );
        }
        $statusy = FotoZlecenia_Realizacja::statusy( array_column( $lista, 'id' ) );
        $nowe    = FotoZlecenia_Wiadomosci::nowe_odpowiedzi();
        $podglad = function_exists( 'FotoPanel\Files\file_url' ) ? static function ( $id ) {
            return \FotoPanel\Files\file_url( (int) $id, 'preview' );
        } : null;
        $karty = array();
        foreach ( array_reverse( $lista ) as $z ) {
            $status = $statusy[ (int) $z['id'] ] ?? FotoZlecenia_Realizacja::domyslny( $z );
            $dzien  = empty( $z['oplacone'] ) ? '' : get_date_from_gmt( $z['oplacone'], 'd.m' );
            $karta  = FotoZlecenia_Aplikacja_Zlecenia::do_spakowania( $status ) ? FotoZlecenia_Aplikacja_Zlecenia::pakowanie( $z, FotoZlecenia_Realizacja::STATUSY[ $status ], $dzien, (int) ( $nowe[ (int) $z['id'] ]['ile'] ?? 0 ), $podglad ) : null;
            if ( null !== $karta ) {
                $karty[] = $karta;
            }
        }
        return self::odp( array( 'zamowienia' => $karty, 'sztuk' => array_sum( array_column( $karty, 'sztuk' ) ) ) );
    }

    /**
     * „Spakowane — zrealizowane” z telefonu: ten sam zapis co w panelu z zaznaczonym „powiadom klienta” (klient dostaje
     * wiadomość o realizacji, zamówienie znika z pakowania). Tylko opłacone zamówienie.
     */
    public static function zrealizuj( WP_REST_Request $req ) {
        $zam = self::zamowienie( $req['id'] );
        if ( null === $zam || 'paid' !== $zam['status'] ) {
            return self::blad( 'fz_app_status', 'Status zmienisz tylko w opłaconym zamówieniu z galerii.', 409 );
        }
        $wynik = FotoZlecenia_Realizacja::zmien( (int) $zam['id'], $zam['numer'], 'zrealizowane', true, FotoZlecenia_Realizacja::domyslny( $zam ), get_current_user_id(), $zam['odbior'] ?? null );
        return self::odp( array( 'ok' => 'success' === $wynik['typ'], 'komunikat' => (string) $wynik['tekst'] ) );
    }

    /** Lista wątków z ostatnią wiadomością. */
    public static function watki() {
        $wiersze    = FotoZlecenia_Wiadomosci::watki( self::LIMIT_WATKOW );
        $zamowienia = array() === $wiersze ? array() : FotoZlecenia_Galerie::zamowienia( array( 'ids' => array_column( $wiersze, 'galeria_id' ), 'limit' => self::LIMIT_WATKOW ) );
        if ( is_wp_error( $zamowienia ) ) {
            return self::blad( 'fz_app_galerie', $zamowienia->get_error_message(), 503 );
        }
        $watki = FotoZlecenia_Aplikacja_Zlecenia::watki( $wiersze, $zamowienia, static function ( $gmt ) {
            return '' === $gmt ? '' : get_date_from_gmt( $gmt, 'd.m H:i' );
        } );
        return self::odp( array( 'watki' => $watki, 'nowe' => array_sum( array_column( $watki, 'nowe' ) ) ) );
    }

    /** Wątek jednego zamówienia; otwarcie oznacza odpowiedzi klienta jako przeczytane (jak w panelu). */
    public static function watek( WP_REST_Request $req ) {
        $zam = self::zamowienie( $req['id'] );
        if ( null === $zam ) {
            return self::blad( 'fz_app_brak', 'Nie ma takiego zamówienia.', 404 );
        }
        $historia = FotoZlecenia_Wiadomosci::historia( 'galeria', (int) $zam['id'] );
        FotoZlecenia_Wiadomosci::przeczytane( (int) $zam['id'] );
        $adres = FotoZlecenia_Wiadomosci::adres( 'galeria', (int) $zam['id'] );
        return self::odp( FotoZlecenia_Aplikacja_Zlecenia::watek( $zam, $historia, is_string( $adres ) && '' !== $adres ) );
    }

    /** Wiadomość do klienta z telefonu — ta sama wysyłka i historia co w panelu. */
    public static function wyslij( WP_REST_Request $req ) {
        $zam = self::zamowienie( $req['id'] );
        if ( null === $zam ) {
            return self::blad( 'fz_app_brak', 'Nie ma takiego zamówienia.', 404 );
        }
        $wynik = FotoZlecenia_Wiadomosci::wyslij( 'galeria', (int) $zam['id'], FotoZlecenia_Wiadomosci::tekst( $req->get_param( 'tresc' ) ), get_current_user_id() );
        if ( is_wp_error( $wynik ) ) {
            return self::blad( 'fz_app_wiadomosc', $wynik->get_error_message(), 409 );
        }
        return self::odp( array( 'ok' => (bool) $wynik['ok'], 'komunikat' => (string) $wynik['komunikat'] ) );
    }
}
