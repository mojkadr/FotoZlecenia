<?php
/**
 * Połączenie z Kwitkiem (2.18.0) — usługą, która wystawia potwierdzenia sprzedaży i zleca faktury programowi
 * księgowemu. FotoZlecenia nie rozmawiają z programem księgowym: podpina się go w panelu Kwitka.
 *
 * Tu tylko ustawienia (adres, klucz sklepu — szyfrowany jak hasło NAS-a, nigdy nie wraca na ekran) i żądania HTTP.
 * Co i kiedy wystawić: FotoZlecenia_Dokumenty*. Błąd z żądania (WP_Error) niesie w danych `dalej`:
 *  - `siec`  — Kwitek nie odpowiedział: ponów to samo później, reszty kolejki teraz nie ma sensu próbować,
 *  - `klucz` — zły albo brakujący klucz: kolejka stoi do poprawy ustawień,
 *  - `czeka` — program księgowy niepodpięty, nie odpowiada albo jeszcze pracuje: ponów to samo później,
 *  - `stop`  — odmowa; powtórka tej samej treści nic nie zmieni.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Kwitek {

    const OPCJA  = 'fotozlecenia_kwitek'; // adres, klucz (zaszyfrowany), faktura_w_kasie, od (GMT — automat od tej chwili), firma.
    const ADRES  = 'https://kwitek.work';
    const KLUCZ  = '/^kw_[A-Za-z0-9_-]{43}\z/';
    const CZEKAJ = array( 'BRAK_PROGRAMU_KSIEGOWEGO', 'PROGRAM_KSIEGOWY_NIEDOSTEPNY', 'FAKTURA_W_TOKU' );
    const ZASOBY = array( 'potwierdzenie' => '/potwierdzenia', 'faktura' => '/faktury' );

    /* ---------------------------------------------------------------- czysta logika */

    /** Adres Kwitka z formularza: https (http tylko na tym samym serwerze), sam host — wklejone „/panel” odpada; zły = ''. */
    public static function adres( $raw ) {
        $c       = is_string( $raw ) ? parse_url( trim( $raw ) ) : false;
        $c       = is_array( $c ) ? $c : array();
        $host    = strtolower( (string) ( $c['host'] ?? '' ) );
        $schemat = strtolower( (string) ( $c['scheme'] ?? '' ) );
        $lokalny = 'http' === $schemat && in_array( $host, array( '127.0.0.1', 'localhost' ), true );
        if ( 1 !== preg_match( '/^[a-z0-9.-]+\z/', $host ) || isset( $c['user'] ) || ( 'https' !== $schemat && ! $lokalny ) ) {
            return '';
        }
        return $schemat . '://' . $host . ( isset( $c['port'] ) ? ':' . (int) $c['port'] : '' );
    }

    /** Klucz sklepu z formularza: '' = pole puste, null = to nie jest klucz Kwitka (np. ucięty przy kopiowaniu). */
    public static function klucz( $raw ) {
        $k = is_string( $raw ) ? trim( $raw ) : '';
        return '' === $k || 1 === preg_match( self::KLUCZ, $k ) ? $k : null;
    }

    /** Co zrobić z błędem (opis wartości: nagłówek pliku). `$http` 0 = brak odpowiedzi. */
    public static function dalej( $http, $kod ) {
        if ( 401 === (int) $http ) {
            return 'klucz';
        }
        if ( in_array( (string) $kod, self::CZEKAJ, true ) ) {
            return 'czeka';
        }
        return 0 === (int) $http || 429 === (int) $http || (int) $http >= 500 || 'INNA_ODPOWIEDZ' === $kod ? 'siec' : 'stop';
    }

    public static function blad( $http, $kod, $opis ) {
        return new WP_Error( (string) $kod, (string) $opis, array( 'dalej' => self::dalej( $http, $kod ) ) );
    }

    /** Odpowiedź Kwitka (koperta `{data, error}`) → `data` albo błąd. @return array|WP_Error */
    public static function odczytaj( $http, $cialo ) {
        $json = json_decode( (string) $cialo, true );
        $blad = is_array( $json ) ? ( $json['error'] ?? null ) : null;
        if ( is_array( $blad ) ) {
            return self::blad( $http, $blad['code'] ?? 'BLAD', $blad['message'] ?? 'Kwitek odmówił bez podania powodu.' );
        }
        if ( ! is_array( $json ) || ! is_array( $json['data'] ?? null ) || (int) $http >= 400 ) {
            return self::blad( $http, 'INNA_ODPOWIEDZ', sprintf( 'Pod tym adresem nie odpowiada Kwitek (HTTP %d).', (int) $http ) );
        }
        return $json['data'];
    }

    /* ---------------------------------------------------------------- ustawienia */

    /** @return array{adres: string, klucz: string, faktura_w_kasie: bool, od: string, firma: string} klucz odszyfrowany */
    public static function ustawienia() {
        $o = self::opcja();
        self::szyfr();
        $k = (string) ( $o['klucz'] ?? '' );
        return array(
            'adres'           => (string) ( $o['adres'] ?? self::ADRES ),
            'klucz'           => '' === $k ? '' : FotoZlecenia_Settings::decrypt_password( $k ),
            'faktura_w_kasie' => ! empty( $o['faktura_w_kasie'] ),
            'od'              => (string) ( $o['od'] ?? '' ),
            'firma'           => (string) ( $o['firma'] ?? '' ),
        );
    }

    private static function opcja() {
        $o = get_option( self::OPCJA, array() );
        return is_array( $o ) ? $o : array();
    }

    /** Klasa ustawień (szyfrowanie) ładuje się tylko w kokpicie, a dokumenty wystawia WP-Cron. */
    private static function szyfr() {
        if ( ! class_exists( 'FotoZlecenia_Settings' ) ) {
            require_once FOTOZLECENIA_PLUGIN_DIR . 'admin/class-pjo-settings.php';
        }
    }

    /** Czy sklep jest podłączony — bez odszyfrowywania klucza (pyta o to kasa i każda wpłata). */
    public static function wlaczone() {
        return '' !== (string) ( self::opcja()['klucz'] ?? '' );
    }

    /** Sekcja „Chcę fakturę na firmę” w kasie FotoWyboru. */
    public static function faktura_w_kasie() {
        return self::wlaczone() && ! empty( self::opcja()['faktura_w_kasie'] );
    }

    /**
     * Zapis ustawień. Klucz '' = zostaje zapisany. `od` ustawia się przy pierwszym kluczu i znika z jego usunięciem —
     * zmiana klucza na nowy nie gubi zamówień opłaconych w międzyczasie. Nowy adres tylko z kluczem wklejonym od nowa —
     * zapisany klucz idzie w nagłówku pod zapisany adres (2.18.1). @return bool false = nic nie zapisano
     */
    public static function zapisz( $adres, $klucz, $usun, $faktura_w_kasie ) {
        self::szyfr();
        $o = self::opcja();
        if ( ! $usun && '' === (string) $klucz && '' !== (string) ( $o['klucz'] ?? '' ) && (string) $adres !== (string) ( $o['adres'] ?? self::ADRES ) ) {
            return false;
        }
        if ( $usun ) {
            $o = array( 'klucz' => '', 'od' => '' );
        } elseif ( '' !== (string) $klucz ) {
            $o['klucz'] = FotoZlecenia_Settings::encrypt_password( (string) $klucz );
            $o['od']    = '' !== (string) ( $o['od'] ?? '' ) ? $o['od'] : current_time( 'mysql', true );
        }
        $o['adres']           = (string) $adres;
        $o['faktura_w_kasie'] = $faktura_w_kasie ? 1 : 0;
        $o['firma']           = '';
        update_option( self::OPCJA, $o, false );
        return true;
    }

    /* ---------------------------------------------------------------- żądania */

    /** @return array{0: int, 1: string}|WP_Error kod HTTP i treść */
    private static function zadanie( $metoda, $sciezka, $cialo = null, $limit = 15 ) {
        $u = self::ustawienia();
        if ( '' === $u['klucz'] ) {
            return self::blad( 401, 'BRAK_KLUCZA', 'Nie ma klucza Kwitka (FotoZlecenia → Ustawienia → Kwitek).' );
        }
        // Bez przekierowań: nagłówek z kluczem nie może pójść pod inny adres.
        $arg = array( 'method' => $metoda, 'timeout' => $limit, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $u['klucz'] ) );
        if ( null !== $cialo ) {
            $arg['headers']['Content-Type'] = 'application/json';
            $arg['body']                    = $cialo;
        }
        $o = wp_remote_request( $u['adres'] . $sciezka, $arg );
        if ( is_wp_error( $o ) ) {
            return self::blad( 0, 'SIEC', 'Kwitek nie odpowiada: ' . $o->get_error_message() );
        }
        return array( (int) wp_remote_retrieve_response_code( $o ), (string) wp_remote_retrieve_body( $o ) );
    }

    /** @param string|null $cialo gotowy JSON @return array|WP_Error */
    public static function wolaj( $metoda, $sciezka, $cialo = null ) {
        $o = self::zadanie( $metoda, $sciezka, $cialo );
        return is_wp_error( $o ) ? $o : self::odczytaj( $o[0], $o[1] );
    }

    /** Wystawienie dokumentu zamrożoną treścią. @param string $rodzaj potwierdzenie | faktura @return array|WP_Error */
    public static function wystaw( $rodzaj, $tresc ) {
        return self::wolaj( 'POST', self::ZASOBY[ $rodzaj ], $tresc );
    }

    /** Potwierdzenie po identyfikatorze zamówienia; null = Kwitek go nie ma. @return array|null|WP_Error */
    public static function znajdz( $zewnetrzny_id ) {
        $d = self::wolaj( 'GET', '/potwierdzenia?zewnetrznyId=' . rawurlencode( $zewnetrzny_id ) );
        return is_wp_error( $d ) && 'NIE_ZNALEZIONO' === $d->get_error_code() ? null : $d;
    }

    /** @return array|WP_Error */
    public static function anuluj( $kwitek_id ) {
        return self::wolaj( 'POST', '/potwierdzenia/' . rawurlencode( $kwitek_id ) . '/anuluj' );
    }

    /** PDF dokumentu (fakturę Kwitek pobiera w tej chwili z programu księgowego). @return string|WP_Error */
    public static function pdf( $rodzaj, $kwitek_id ) {
        $o = self::zadanie( 'GET', self::ZASOBY[ $rodzaj ] . '/' . rawurlencode( $kwitek_id ) . '/pdf', null, 30 );
        if ( is_wp_error( $o ) ) {
            return $o;
        }
        if ( 200 === $o[0] && 0 === strpos( $o[1], '%PDF-' ) ) {
            return $o[1];
        }
        $blad = self::odczytaj( $o[0], $o[1] );
        return is_wp_error( $blad ) ? $blad : self::blad( $o[0], 'INNA_ODPOWIEDZ', 'Kwitek nie oddał PDF-a.' );
    }

    /**
     * Próba połączenia: zestawienie bieżącego miesiąca — tylko odczyt, a zwraca firmę, w imieniu której działa klucz.
     *
     * @return array{ok: bool, komunikat: string}
     */
    public static function sprawdz() {
        $d = self::wolaj( 'GET', '/zestawienie?miesiac=' . current_time( 'Y-m' ) );
        if ( is_wp_error( $d ) ) {
            return array( 'ok' => false, 'komunikat' => 'Nie ma połączenia z Kwitkiem. ' . $d->get_error_message() );
        }
        $s = is_array( $d['sprzedawca'] ?? null ) ? $d['sprzedawca'] : array();
        $o = self::opcja();
        $o['firma'] = trim( (string) ( $s['nazwa'] ?? '' ) . ( empty( $s['nip'] ) ? '' : ' (NIP ' . $s['nip'] . ')' ) );
        update_option( self::OPCJA, $o, false );
        return array( 'ok' => true, 'komunikat' => 'Połączono z Kwitkiem. Dokumenty będą wystawiane dla: ' . $o['firma'] . '.' );
    }
}
