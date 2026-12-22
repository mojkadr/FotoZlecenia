<?php
/**
 * Status realizacji opłaconych zamówień z galerii (2.13.0). Kasa (Fluent Cart) kończy zamówienie przy wpłacie, a druk,
 * pakowanie i oddanie trwają dalej — ten status prowadzą FotoZlecenia: Opłacone → W realizacji → Zrealizowane.
 * Przy zmianie panel może wysłać klientowi wiadomość (ta sama droga i historia co „Wiadomość do klienta”, 2.7.0).
 * Brak wpisu w tabeli = status wyliczony (`domyslny()`): Opłacone, a same JPG z wydanym dostępem — Zrealizowane (2.13.1).
 * Ekran: admin/class-fz-lista-galerie.php, zapis: admin/class-fz-galerie-page.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Realizacja {

    const STATUSY = array( 'oplacone' => 'Opłacone', 'w_realizacji' => 'W realizacji', 'zrealizowane' => 'Zrealizowane' );
    const DOMYSLNY = 'oplacone';

    /** Treść wiadomości do klienta przy zmianie statusu (%s = numer zamówienia, ten sam co w tytule przelewu). */
    const TRESCI = array(
        'w_realizacji' => "Dzień dobry,\n\nTwoje zamówienie nr %s jest w realizacji. Damy znać, gdy będzie gotowe.",
        'zrealizowane' => "Dzień dobry,\n\nTwoje zamówienie nr %s zostało zrealizowane. Dziękujemy za zamówienie!",
    );

    /* ---------------------------------------------------------------- czysta logika */

    /** Status z formularza — tylko z listy; inaczej null. */
    public static function status_z_formularza( $raw ) {
        return is_string( $raw ) && isset( self::STATUSY[ $raw ] ) ? $raw : null;
    }

    /** Status obowiązujący: zapis z tabeli; brak albo wartość spoza listy = Opłacone. */
    public static function obowiazujacy( $zapis ) {
        return is_string( $zapis ) && isset( self::STATUSY[ $zapis ] ) ? $zapis : self::DOMYSLNY;
    }

    /**
     * Status bez ręcznej zmiany (2.13.1): zamówienie z samymi JPG (wersja cyfrowa), opłacone i z wydanym dostępem
     * (FotoDostęp: `done`, API zleceń 8 — `wydanie`) jest zrealizowane — nic więcej się z nim nie robi, a klient dostał
     * już mail z linkiem. Reszta: Opłacone. Bez pola `wydanie` (starszy FotoWybór) — Opłacone.
     */
    public static function domyslny( array $z ) {
        $linie = (array) ( $z['linie'] ?? array() );
        $jpg   = array() !== $linie && array( 'cyfrowa' ) === array_values( array_unique( array_column( $linie, 'rodzaj' ) ) );
        return 'paid' === ( $z['status'] ?? '' ) && $jpg && 'done' === ( $z['wydanie'] ?? '' ) ? 'zrealizowane' : self::DOMYSLNY;
    }

    /** Wartość do zapisu: status równy wyliczonemu (`domyslny()`) = bez wpisu (null), inny = zapis (wygrywa z wyliczonym). */
    public static function do_zapisu( $status, $domyslny ) {
        return $status === $domyslny ? null : $status;
    }

    /**
     * Wiadomość do klienta po zmianie na `$status` ('' = bez wiadomości: powrót do „Opłacone” albo zły status). 2.26.0:
     * „Zrealizowane” w sesji z ustawionym odbiorem (FotoWybór, API zleceń 12 — `odbior.tresc`) = wiadomość, kiedy
     * i gdzie odebrać odbitki; bez odbioru — zwykła wiadomość o realizacji.
     */
    public static function tresc( $status, $numer, $odbior = null ) {
        $odbioru = 'zrealizowane' === $status && is_array( $odbior ) && is_string( $odbior['tresc'] ?? null ) ? trim( $odbior['tresc'] ) : '';
        if ( '' !== $odbioru ) {
            return $odbioru;
        }
        return isset( self::TRESCI[ $status ] ) ? sprintf( self::TRESCI[ $status ], (string) $numer ) : '';
    }

    /**
     * Odbiór zamówienia do pokazania (2.26.0): karta pakowania w aplikacji i lista zamówień. null = sesja bez odbioru;
     * `wiadomosc` = klient dostanie wiadomość o odbiorze (inaczej zwykłą o realizacji).
     *
     * @return array{oddzial: string, sposob: string, kiedy: string, miejsce: string, zdjecie: string, wiadomosc: bool}|null
     */
    public static function odbior( $o ) {
        if ( ! is_array( $o ) ) {
            return null;
        }
        $tekst = static function ( $k ) use ( $o ) {
            return is_string( $o[ $k ] ?? null ) ? $o[ $k ] : '';
        };
        return array( 'oddzial' => $tekst( 'oddzial' ), 'sposob' => $tekst( 'sposob' ), 'kiedy' => $tekst( 'kiedy' ), 'miejsce' => $tekst( 'miejsce' ), 'zdjecie' => $tekst( 'zdjecie' ), 'wiadomosc' => '' !== trim( $tekst( 'tresc' ) ) );
    }

    /** Klasa wiersza listy (kolor paska jak przy zamówieniach sklepu); '' = zostaje kolor „opłacone”. */
    public static function klasa( $status ) {
        return 'zrealizowane' === $status ? 'status-wc-completed' : '';
    }

    /* ---------------------------------------------------------------- baza */

    public static function tabela() {
        global $wpdb;
        return $wpdb->prefix . 'fotozlecenia_realizacja';
    }

    /** Definicja tabeli dla dbDelta (aktywator, DB_VERSION 2.5.0). `zmieniono` w GMT. */
    public static function sql_tabeli( $charset_collate ) {
        return 'CREATE TABLE ' . self::tabela() . " (
            galeria_id BIGINT(20) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL,
            autor BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            zmieniono DATETIME NOT NULL,
            PRIMARY KEY  (galeria_id)
        ) {$charset_collate};";
    }

    /**
     * Statusy zamówień listy — jedno zapytanie na stronę.
     *
     * @param int[] $ids zamówienia z galerii
     * @return array<int, string> id → status obowiązujący (tylko zamówienia z wpisem)
     */
    public static function statusy( array $ids ) {
        global $wpdb;
        $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
        if ( array() === $ids ) {
            return array();
        }
        $out = array();
        foreach ( (array) $wpdb->get_results( 'SELECT galeria_id, status FROM ' . self::tabela() . ' WHERE galeria_id IN (' . implode( ',', $ids ) . ')', ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- liczby całkowite.
            $out[ (int) $r['galeria_id'] ] = self::obowiazujacy( $r['status'] );
        }
        return $out;
    }

    /** Zapis statusu; status równy wyliczonemu (`domyslny()`) kasuje wpis — wtedy obowiązuje wyliczony. */
    public static function ustaw( $id, $status, $autor, $domyslny = self::DOMYSLNY ) {
        global $wpdb;
        if ( null === self::do_zapisu( $status, $domyslny ) ) {
            return false !== $wpdb->delete( self::tabela(), array( 'galeria_id' => (int) $id ) );
        }
        return false !== $wpdb->replace( self::tabela(), array( 'galeria_id' => (int) $id, 'status' => (string) $status, 'autor' => (int) $autor, 'zmieniono' => current_time( 'mysql', true ) ) );
    }

    /**
     * Zmiana statusu z wiadomością do klienta (2.14.0: wspólna dla panelu i aplikacji na telefon). Ten sam status
     * drugi raz albo `$powiadom = false` = bez maila; wiadomość idzie drogą „Wiadomość do klienta” (mail + historia).
     * `$odbior` = pole `odbior` zamówienia z kontraktu (2.26.0).
     *
     * @return array{typ: string, tekst: string}
     */
    public static function zmien( $id, $numer, $status, $powiadom, $domyslny, $autor, $odbior = null ) {
        $byl = self::statusy( array( $id ) )[ $id ] ?? $domyslny;
        if ( ! self::ustaw( $id, $status, $autor, $domyslny ) ) {
            return array( 'typ' => 'error', 'tekst' => 'Nie udało się zapisać statusu.' );
        }
        $tekst = sprintf( 'Zamówienie #%s: %s.', $numer, self::STATUSY[ $status ] );
        $tresc = $byl === $status || ! $powiadom ? '' : self::tresc( $status, $numer, $odbior );
        if ( '' === $tresc ) {
            return array( 'typ' => 'success', 'tekst' => $tekst );
        }
        $wynik = FotoZlecenia_Wiadomosci::wyslij( 'galeria', $id, $tresc, $autor );
        if ( is_wp_error( $wynik ) ) {
            return array( 'typ' => 'error', 'tekst' => $tekst . ' Klient nie dostał wiadomości: ' . $wynik->get_error_message() );
        }
        return array( 'typ' => $wynik['ok'] ? 'success' : 'error', 'tekst' => $tekst . ' Wiadomość do klienta: ' . $wynik['komunikat'] );
    }

    /** Usunięte zamówienia z galerii zabierają swój status. @param int[] $ids */
    public static function zapomnij( array $ids ) {
        global $wpdb;
        $ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
        if ( array() !== $ids ) {
            $wpdb->query( 'DELETE FROM ' . self::tabela() . ' WHERE galeria_id IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- liczby całkowite.
        }
    }
}
