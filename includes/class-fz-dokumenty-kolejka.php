<?php
/**
 * Dokumenty sprzedaży (2.18.0) — kolejka: wpłata za zamówienie z galerii → potwierdzenie (albo faktura, gdy klient
 * podał w kasie dane firmy) → mail z PDF-em; zwrot → anulowanie w Kwitku.
 *
 * Wpłata tylko dopisuje wiersz — kasa nie czeka na Kwitka. Resztę robi WP-Cron: chwilę po wpłacie i co 10 minut.
 * Przed każdą rozmową z Kwitkiem wiersz dostaje termin następnej próby, więc przerwane żądanie ponowi się samo, a wynik
 * zapisuje się tylko wtedy, gdy stan się w międzyczasie nie zmienił (zwrot w trakcie wystawiania).
 * 2.20.0: zamówienie z kilku sesji — dokument jeden na wpłatę, pod pierwszą częścią (FotoZlecenia_Dokumenty_Dane::wplata()).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Dokumenty_Kolejka {

    const HAK    = 'fotozlecenia_dokumenty';
    const TERAZ  = 'fotozlecenia_dokumenty_teraz'; // Osobny hak: jednorazowe zadanie tego samego haka WP odrzuca jako duplikat cyklicznego.
    const PARTIA = 10;

    public static function boot() {
        add_action( 'fotopanel_order_paid', array( __CLASS__, 'oplacone' ) );
        add_action( 'fotopanel_order_cancelled', array( __CLASS__, 'cofniete' ), 10, 2 );
        add_action( 'fotowybor_zwrot_czesciowy', static function ( $modul, $id ) { self::cofniete( $modul, $id, true ); }, 10, 2 ); // FotoWybór 0.2.22.
        add_action( 'fotopanel_orders_forgotten', array( __CLASS__, 'usuniete' ), 10, 2 );
        add_action( self::HAK, array( __CLASS__, 'przebieg' ) );
        add_action( self::TERAZ, array( __CLASS__, 'przebieg' ) );
        add_action( 'admin_init', array( __CLASS__, 'zaplanuj' ) );
        add_filter( 'fotowybor_faktura_w_kasie', array( 'FotoZlecenia_Kwitek', 'faktura_w_kasie' ) );
    }

    /** Cykliczne zadanie działa tylko przy podłączonym Kwitku (harmonogram rejestrują „Odpowiedzi klientów”). */
    public static function zaplanuj() {
        $nast = wp_next_scheduled( self::HAK );
        if ( FotoZlecenia_Kwitek::wlaczone() && false === $nast ) {
            wp_schedule_event( time() + 60, FotoZlecenia_Odpowiedzi::CO_ILE, self::HAK );
        } elseif ( ! FotoZlecenia_Kwitek::wlaczone() && false !== $nast ) {
            wp_clear_scheduled_hook( self::HAK );
        }
    }

    private static function wkrotce() {
        wp_schedule_single_event( time() + 20, self::TERAZ );
    }

    /* ---------------------------------------------------------------- zdarzenia FotoPanelu */

    private static function z_galerii( $modul ) {
        return defined( 'FotoWybor\Sprzedaz\ORDER_MODULE' ) && constant( 'FotoWybor\Sprzedaz\ORDER_MODULE' ) === $modul;
    }

    /** @param array $zamowienie kształt rdzenia FotoPanelu: module, id, … */
    public static function oplacone( $zamowienie ) {
        if ( ! self::z_galerii( $zamowienie['module'] ) || ! FotoZlecenia_Kwitek::wlaczone() ) {
            return;
        }
        $id = FotoZlecenia_Dokumenty_Dane::wplata( (int) $zamowienie['id'] ); // Wpłatę ogłasza każda część — dokument jest jeden.
        if ( ! FotoZlecenia_Dokumenty_Baza::dodaj( 'galeria', $id, FotoZlecenia_Dokumenty::POTWIERDZENIE ) ) {
            $w = FotoZlecenia_Dokumenty_Baza::zamowienia( 'galeria', $id )[ FotoZlecenia_Dokumenty::POTWIERDZENIE ] ?? null;
            if ( null === $w || 'anulowany' !== $w['stan'] ) {
                return; // Wpłata ogłoszona drugi raz („Ponów wydanie”) — dokument już jest.
            }
            FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], self::od_nowa( array( 'zewnetrzny_id' => self::wolny_id( $w ), 'tresc' => '' ) ) );
        }
        self::wkrotce();
    }

    /** @param bool $czesc zwrot części kwoty — sprzedaż zostaje */
    public static function cofniete( $modul, $id, $czesc = false ) {
        if ( ! self::z_galerii( $modul ) ) {
            return;
        }
        foreach ( FotoZlecenia_Dokumenty_Baza::zamowienia( 'galeria', (int) $id ) as $w ) {
            $zmiany = $czesc ? FotoZlecenia_Dokumenty::po_zwrocie_czesci( $w ) : FotoZlecenia_Dokumenty::po_cofnieciu( $w, time() );
            if ( null !== $zmiany ) {
                FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], $zmiany );
                self::wkrotce();
            }
        }
    }

    /** Zamówienia skasowane w FotoWyborze: potwierdzenie anuluje się jak przy zwrocie, adres klienta znika. @param int[] $ids */
    public static function usuniete( $modul, $ids ) {
        foreach ( self::z_galerii( $modul ) ? (array) $ids : array() as $id ) {
            self::cofniete( $modul, $id );
            foreach ( FotoZlecenia_Dokumenty_Baza::zamowienia( 'galeria', (int) $id ) as $w ) {
                FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], array( 'email' => '', 'mail' => 'czeka' === $w['mail'] ? 'brak' : $w['mail'] ) );
            }
        }
    }

    /* ---------------------------------------------------------------- dokument na żądanie z panelu */

    private static function od_nowa( array $kolumny ) {
        return $kolumny + array( 'stan' => 'czeka', 'mail' => '', 'blad' => '', 'proby' => 0, 'nastepna' => current_time( 'mysql', true ), 'kwitek_id' => '', 'numer' => '' );
    }

    /** Identyfikator dla nowego zlecenia: anulowany w Kwitku dokument zajmuje swój na zawsze. */
    private static function wolny_id( array $w ) {
        return 'anulowany' === $w['stan'] && '' !== (string) $w['kwitek_id'] ? FotoZlecenia_Dokumenty::nastepny_id( $w['zewnetrzny_id'] ) : (string) $w['zewnetrzny_id'];
    }

    /**
     * Wystawienie z panelu; wynik od razu.
     *
     * @param array|null $firma dane nabywcy (faktura) — wynik FotoZlecenia_Dokumenty::firma()
     * @return array|WP_Error wiersz dokumentu po próbie
     */
    public static function zlec( $zrodlo, $id, $rodzaj, $firma = null ) {
        $id  = 'galeria' === $zrodlo ? FotoZlecenia_Dokumenty_Dane::wplata( $id ) : (int) $id;
        $zam = FotoZlecenia_Dokumenty_Dane::zamowienie( $zrodlo, $id );
        if ( is_wp_error( $zam ) ) {
            return $zam;
        }
        $wiersze = FotoZlecenia_Dokumenty_Baza::zamowienia( $zrodlo, $id );
        $odmowa  = FotoZlecenia_Dokumenty_Dane::odmowa( $zam ) ?? self::zajete( $wiersze, $rodzaj );
        if ( null !== $odmowa ) {
            return new WP_Error( 'fotozlecenia_odmowa', $odmowa );
        }
        FotoZlecenia_Dokumenty_Baza::dodaj( $zrodlo, $id, $rodzaj );
        $w = FotoZlecenia_Dokumenty_Baza::zamowienia( $zrodlo, $id )[ $rodzaj ];
        // Faktura zastępuje w Kwitku potwierdzenie o tym samym identyfikatorze.
        $z_id = self::wolny_id( $wiersze[ FotoZlecenia_Dokumenty::POTWIERDZENIE ] ?? $wiersze[ $rodzaj ] ?? $w );
        FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], self::od_nowa( self::zamrozone( $zam, $rodzaj, $firma, '' === $z_id ? self::pierwszy_id( $w ) : $z_id ) ) );
        return self::teraz( $w['id'] );
    }

    /** Powód, dla którego nie można zlecić dokumentu: już jest albo właśnie powstaje. */
    private static function zajete( array $wiersze, $rodzaj ) {
        $stan = static function ( $r ) use ( $wiersze ) { return $wiersze[ $r ]['stan'] ?? 'anulowany'; };
        if ( ! in_array( $stan( FotoZlecenia_Dokumenty::FAKTURA ), array( 'anulowany', 'blad' ), true ) ) {
            return 'Do tego zamówienia jest już faktura (albo czeka na wystawienie).';
        }
        $potwierdzenie = $stan( FotoZlecenia_Dokumenty::POTWIERDZENIE );
        if ( 'do_anulowania' === $potwierdzenie ) {
            return 'Potwierdzenie tego zamówienia jest właśnie anulowane — spróbuj za kilka minut.';
        }
        return FotoZlecenia_Dokumenty::POTWIERDZENIE === $rodzaj && ! in_array( $potwierdzenie, array( 'anulowany', 'blad' ), true ) ? 'Potwierdzenie do tego zamówienia już jest (albo czeka na wystawienie).' : null;
    }

    /** Obsługa jednego dokumentu od razu (przycisk w panelu). @return array|WP_Error wiersz po próbie */
    public static function teraz( $id ) {
        if ( ! self::zablokuj( 10 ) ) {
            self::wkrotce();
            return new WP_Error( 'fotozlecenia_zajete', 'Dokumenty są właśnie wystawiane — ten pójdzie za chwilę sam.' );
        }
        try {
            self::obsluz( FotoZlecenia_Dokumenty_Baza::wiersz( $id ) );
        } finally {
            self::odblokuj();
        }
        return FotoZlecenia_Dokumenty_Baza::wiersz( $id );
    }

    /** Mail z dokumentem jeszcze raz, na adres, który zamówienie ma teraz. @return array|WP_Error */
    public static function wyslij_ponownie( array $w ) {
        $zam   = FotoZlecenia_Dokumenty_Dane::zamowienie( $w['zrodlo'], $w['zamowienie'] );
        $email = is_wp_error( $zam ) ? (string) $w['email'] : $zam['email'];
        if ( '' === $email ) {
            return new WP_Error( 'fotozlecenia_brak_adresu', 'To zamówienie nie ma adresu e-mail klienta.' );
        }
        FotoZlecenia_Dokumenty_Baza::zmien_gdy( $w['id'], 'wystawiony', array( 'mail' => 'czeka', 'email' => $email, 'proby' => 0, 'nastepna' => current_time( 'mysql', true ) ) );
        return self::teraz( $w['id'] );
    }

    /* ---------------------------------------------------------------- przebieg */

    /** Nazwa z prefiksem bazy: blokady MySQL są wspólne dla całego serwera, także cudzych stron. */
    private static function blokada() {
        global $wpdb;
        return 'fz_dok_' . md5( DB_NAME . $wpdb->prefix );
    }

    private static function zablokuj( $sekund ) {
        global $wpdb;
        return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::blokada(), $sekund ) );
    }

    private static function odblokuj() {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::blokada() ) );
    }

    public static function przebieg() {
        if ( ! FotoZlecenia_Kwitek::wlaczone() || ! self::zablokuj( 0 ) ) {
            return;
        }
        try {
            $wiersze = FotoZlecenia_Dokumenty_Baza::do_zrobienia( self::PARTIA );
            foreach ( $wiersze as $w ) {
                if ( ! self::obsluz( $w ) ) {
                    return; // Kwitek nie odpowiada albo odrzuca klucz — reszta poczeka na następny przebieg.
                }
            }
            if ( self::PARTIA === count( $wiersze ) ) {
                self::wkrotce();
            }
        } finally {
            self::odblokuj();
        }
    }

    /** @return bool false = nie ma sensu próbować teraz następnych */
    private static function obsluz( array $w ) {
        if ( 'do_anulowania' === $w['stan'] ) {
            return self::anuluj( $w );
        }
        $dalej = true;
        if ( 'czeka' === $w['stan'] ) {
            $dalej = self::wystaw( $w );
            $w     = FotoZlecenia_Dokumenty_Baza::wiersz( $w['id'] );
        }
        return $dalej && null !== $w && 'wystawiony' === $w['stan'] && 'czeka' === $w['mail'] ? FotoZlecenia_Dokumenty_Mail::wyslij( $w ) : $dalej;
    }

    /** Czy błąd dotyczy całego połączenia (nie tego jednego dokumentu). */
    public static function polaczenie_stoi( $wynik ) {
        return is_wp_error( $wynik ) && in_array( $wynik->get_error_data()['dalej'] ?? '', array( 'siec', 'klucz' ), true );
    }

    /** Termin następnej próby przed rozmową z Kwitkiem. @return bool false = stan się zmienił, nie ruszać */
    public static function zajmij( array $w ) {
        return FotoZlecenia_Dokumenty_Baza::zmien_gdy( $w['id'], $w['stan'], FotoZlecenia_Dokumenty::pozniej( $w, $w['blad'], time() ) );
    }

    private static function wystaw( array $w ) {
        $w = '' === (string) $w['tresc'] ? self::przygotuj( $w ) : $w;
        if ( null === $w || ! self::zajmij( $w ) ) {
            return true;
        }
        $wynik = FotoZlecenia_Kwitek::wystaw( $w['rodzaj'], $w['tresc'] );
        FotoZlecenia_Dokumenty_Baza::zmien_gdy( $w['id'], 'czeka', FotoZlecenia_Dokumenty::po_wystawieniu( $w, $wynik, time() ) );
        if ( FotoZlecenia_Dokumenty::FAKTURA === $w['rodzaj'] && ! is_wp_error( $wynik ) ) {
            self::zastap_potwierdzenie( $w );
        }
        return ! self::polaczenie_stoi( $wynik );
    }

    private static function zastap_potwierdzenie( array $faktura ) {
        $p = FotoZlecenia_Dokumenty_Baza::zamowienia( $faktura['zrodlo'], $faktura['zamowienie'] )[ FotoZlecenia_Dokumenty::POTWIERDZENIE ] ?? null;
        if ( null !== $p && in_array( $p['stan'], array( 'czeka', 'wystawiony', 'blad' ), true ) ) {
            FotoZlecenia_Dokumenty_Baza::zmien( $p['id'], array( 'stan' => 'zastapiony', 'mail' => '', 'blad' => '', 'tresc' => '' ) );
        }
    }

    /* ---------------------------------------------------------------- treść zlecenia */

    private static function pierwszy_id( array $w ) {
        return FotoZlecenia_Dokumenty::zewnetrzny_id( wp_parse_url( home_url(), PHP_URL_HOST ), $w['zrodlo'], $w['zamowienie'] );
    }

    private static function zamrozone( array $zam, $rodzaj, $firma, $zewnetrzny_id ) {
        $tresc = FotoZlecenia_Dokumenty::FAKTURA === $rodzaj ? FotoZlecenia_Dokumenty::faktura( $zam, $firma, $zewnetrzny_id ) : FotoZlecenia_Dokumenty::potwierdzenie( $zam, $zewnetrzny_id );
        return array( 'rodzaj' => $rodzaj, 'zewnetrzny_id' => $zewnetrzny_id, 'numer_zamowienia' => mb_substr( $zam['numer'], 0, 40 ), 'email' => $zam['email'], 'tresc' => wp_json_encode( $tresc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
    }

    /** Wiersz z samej wpłaty: dane zamówienia i treść. null = dokumentu nie będzie albo dane chwilowo niedostępne. */
    private static function przygotuj( array $w ) {
        $zam = FotoZlecenia_Dokumenty_Dane::zamowienie( $w['zrodlo'], $w['zamowienie'] );
        if ( is_wp_error( $zam ) && 'fotozlecenia_brak' !== $zam->get_error_code() ) {
            FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], FotoZlecenia_Dokumenty::pozniej( $w, $zam->get_error_message(), time() ) );
            return null;
        }
        if ( is_wp_error( $zam ) || null !== FotoZlecenia_Dokumenty_Dane::pomin( $zam, FotoZlecenia_Kwitek::ustawienia()['od'] ) ) {
            FotoZlecenia_Dokumenty_Baza::usun( $w['id'] );
            return null;
        }
        // Faktura zlecona już ręcznie z panelu ma własny wiersz — wtedy zostaje potwierdzenie.
        $faktura = null !== $zam['firma'] && ! isset( FotoZlecenia_Dokumenty_Baza::zamowienia( $w['zrodlo'], $w['zamowienie'] )[ FotoZlecenia_Dokumenty::FAKTURA ] );
        $rodzaj  = $faktura ? FotoZlecenia_Dokumenty::FAKTURA : FotoZlecenia_Dokumenty::POTWIERDZENIE;
        $kolumny = self::zamrozone( $zam, $rodzaj, $zam['firma'], '' === (string) $w['zewnetrzny_id'] ? self::pierwszy_id( $w ) : $w['zewnetrzny_id'] );
        FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], $kolumny );
        return $kolumny + $w;
    }

    /* ---------------------------------------------------------------- zwrot */

    private static function anuluj( array $w ) {
        if ( ! self::zajmij( $w ) ) {
            return true;
        }
        $zam = FotoZlecenia_Dokumenty_Dane::zamowienie( $w['zrodlo'], $w['zamowienie'] );
        if ( ! is_wp_error( $zam ) && $zam['zwrot'] ) {
            FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], FotoZlecenia_Dokumenty::po_czesciowym_zwrocie( $w ) );
            return true;
        }
        $jest  = '' === (string) $w['kwitek_id'] ? FotoZlecenia_Kwitek::znajdz( $w['zewnetrzny_id'] ) : array( 'id' => $w['kwitek_id'] );
        $wynik = null === $jest || is_wp_error( $jest ) ? $jest : FotoZlecenia_Kwitek::anuluj( $jest['id'] );
        if ( is_wp_error( $wynik ) ) {
            FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], FotoZlecenia_Dokumenty::pozniej( $w, 'Nie udało się anulować w Kwitku: ' . $wynik->get_error_message(), time() ) );
            return ! self::polaczenie_stoi( $wynik );
        }
        $stan = 'ZASTAPIONE_FAKTURA' === ( $wynik['status'] ?? '' ) ? 'zastapiony' : 'anulowany';
        FotoZlecenia_Dokumenty_Baza::zmien( $w['id'], array( 'stan' => $stan, 'mail' => '', 'blad' => '', 'tresc' => '', 'kwitek_id' => (string) ( $wynik['id'] ?? '' ), 'numer' => (string) ( $wynik['numer'] ?? '' ) ) );
        return true;
    }
}
