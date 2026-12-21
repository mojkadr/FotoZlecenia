<?php
/**
 * Wspólna lista zamówień (2.4.0): zamówienia sklepu WooCommerce i zamówienia z galerii FotoWyboru w jednej tabeli.
 * Zamówienie z galerii opłacane w kasie WooCommerce JEST zamówieniem sklepu — na liście raz, jako wiersz sklepu
 * z oznaczeniem galerii. Pozostałe (Fluent Cart, pakiet opłacony z góry) wchodzą między zamówienia sklepu po dacie.
 *
 * Stronicowanie (2.15.0) liczy wszystkie wiersze razem: zamówienia sklepu, z galerii i z archiwum, po dacie. Każde
 * zamówienie jest dokładnie na jednej stronie, a „/strona” to liczba wierszy na ekranie (`podzial()`, `na_stronie()`).
 *
 * Czysta logika (testy bez WordPressa). Ekran — admin/class-fz-lista-galerie.php i class-pjo-orders-dashboard.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Lista {

    /** Status zamówienia sklepu z filtra → stan zamówienia z galerii (inne statusy sklepu nie mają odpowiednika). */
    const STATUS_WC = array(
        'wc-pending'    => 'pending',
        'wc-on-hold'    => 'pending',
        'wc-processing' => 'paid',
        'wc-completed'  => 'paid',
        'wc-cancelled'  => 'cancelled',
        'wc-refunded'   => 'cancelled',
        'wc-failed'     => 'cancelled',
    );

    /** 2.14.2: pozycje filtra statusu na stronie bez WooCommerce — klucze ze `STATUS_WC`, po jednej na stan galerii. */
    const STATUSY_BEZ_WOO = array(
        'wc-pending'    => 'Czeka na wpłatę',
        'wc-processing' => 'Opłacone',
        'wc-cancelled'  => 'Anulowane',
    );

    /**
     * Pozycje filtra statusu: statusy sklepu WooCommerce, a bez Woo (strona tylko z galeriami FotoWyboru, np. wkadrze)
     * — stany zamówień z galerii.
     *
     * @param array<string, string> $woo_statusy wynik `wc_get_order_statuses()` albo pusta tablica bez Woo
     * @return array<string, string>
     */
    public static function statusy_filtra( array $woo_statusy ) {
        return array() === $woo_statusy ? self::STATUSY_BEZ_WOO : $woo_statusy;
    }

    /**
     * Filtr dat listy (`Y-m-d`, czas strony) → `date_created` dla `wc_get_orders` jako znaczniki czasu: „od...do”,
     * „>=od” albo „<=do”; null = bez zakresu (zła data = bez tej granicy). Zapis „>=OD...DO 23:59:59” (do 2.3.0)
     * WooCommerce odrzucał w całości — lista pokazywała zamówienia spoza wybranych dat (zmierzone 25.11 na HPOS).
     */
    public static function zakres_dat( $od, $do, DateTimeZone $tz ) {
        $ts = function ( $data, $godzina ) use ( $tz ) {
            $ok = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $data, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
            return $ok ? ( new DateTime( $data . ' ' . $godzina, $tz ) )->getTimestamp() : null;
        };
        $a = $ts( $od, '00:00:00' );
        $b = $ts( $do, '23:59:59' );
        if ( null !== $a && null !== $b ) {
            return $a . '...' . $b;
        }
        if ( null !== $a ) {
            return '>=' . $a;
        }
        return null === $b ? null : '<=' . $b;
    }

    /**
     * Komunikat po „Usuń zaznaczone”: ile poszło do kosza Woo, ile zamówień z galerii usunięto i każdy odmówiony z powodem.
     *
     * @param int                                                    $kosz       zamówienia sklepu w koszu
     * @param array<int, string>                                     $woo_bledy  numer → powód
     * @param array{usuniete: int[], bledy: array<string, string>}    $galerie    wynik FotoWyboru (błędy: numer z listy → powód)
     */
    public static function podsumowanie_usuwania( $kosz, array $woo_bledy, array $galerie ) {
        $czesci = array();
        if ( $kosz > 0 ) {
            $czesci[] = sprintf( 'Do kosza WooCommerce: %d (przywrócisz w WooCommerce → Zamówienia → Kosz).', $kosz );
        }
        if ( array() !== $galerie['usuniete'] ) {
            $czesci[] = sprintf( 'Usunięte zamówienia z galerii: %d.', count( $galerie['usuniete'] ) );
        }
        foreach ( $woo_bledy as $nr => $powod ) {
            $czesci[] = sprintf( 'Nie usunięto #%d: %s', $nr, $powod );
        }
        foreach ( $galerie['bledy'] as $numer => $powod ) {
            $czesci[] = sprintf( 'Nie usunięto zamówienia z galerii #%s: %s', $numer, $powod );
        }
        return array() === $czesci ? 'Nic nie usunięto.' : implode( ' ', $czesci );
    }

    /** Czas z bazy FotoWyboru (`Y-m-d H:i:s`, GMT) → znacznik czasu; nieczytelny = 0. */
    public static function ts( $gmt ) {
        $t = strtotime( (string) $gmt . ' UTC' );
        return false === $t ? 0 : $t;
    }

    /**
     * Zamówienia z galerii na listę: kasa WooCommerce → `w_woo` (numer zamówienia sklepu → zamówienie z galerii,
     * do oznaczenia wiersza sklepu); reszta po filtrach listy → `osobne`.
     *
     * @param list<array> $galerie zamówienia z kontraktu FotoWyboru (`zamowienia_do_zlecen`)
     * @param array       $f       filtry listy: status (wc-…), wants_invoice, search
     * @return array{osobne: list<array>, w_woo: array<string, array>}
     */
    public static function rozdziel( array $galerie, array $f ) {
        $out = array( 'osobne' => array(), 'w_woo' => array() );
        foreach ( $galerie as $z ) {
            if ( 'woo' === $z['kasa'] ) {
                $numer = (string) $z['numer'];
                $out['w_woo'][ $numer ] = isset( $out['w_woo'][ $numer ] ) ? self::scal_czesci( $out['w_woo'][ $numer ], $z ) : $z;
            } elseif ( self::pasuje( $z, $f ) ) {
                $out['osobne'][] = $z;
            }
        }
        return $out;
    }

    /**
     * 2.20.0: części jednego zamówienia w kasie WooCommerce stoją na jednym wierszu sklepu — pozycje wszystkich sesji,
     * od pierwszej części (jej id idzie do zaznaczenia; druk dociąga resztę).
     */
    private static function scal_czesci( array $a, array $b ) {
        list( $pierwsza, $druga ) = (int) $a['id'] <= (int) $b['id'] ? array( $a, $b ) : array( $b, $a );
        return array( 'linie' => array_merge( (array) $pierwsza['linie'], (array) $druga['linie'] ), 'sesja' => $pierwsza['sesja'] . ' + ' . $druga['sesja'], 'kwota' => (int) $pierwsza['kwota'] + (int) $druga['kwota'] ) + $pierwsza;
    }

    /**
     * Czy zamówienie z galerii przechodzi filtry listy: status sklepu, „chce FV” (galerie nie mają FV), szukaj.
     * 2.25.2: szukaj także po kupującym i e-mailu z kasy (API zleceń 9 i 5) — w „Klient” są dzieci, a fotograf szuka
     * po nazwisku i adresie rodzica. Starszy FotoWybór tych pól nie daje: wtedy jak dawniej.
     */
    public static function pasuje( array $z, array $f ) {
        if ( '1' === (string) ( $f['wants_invoice'] ?? '' ) ) {
            return false;
        }
        $status = (string) ( $f['status'] ?? '' );
        if ( '' !== $status && ( self::STATUS_WC[ $status ] ?? '' ) !== $z['status'] ) {
            return false;
        }
        $tekst = implode( ' ', array( $z['numer'], $z['klient'], $z['sesja'], $z['kupujacy'] ?? '', $z['email'] ?? '' ) );
        return self::pasuje_do_fraz( $tekst, (string) ( $f['search'] ?? '' ) );
    }

    /**
     * Frazy z pola „Szukaj” (2.25.0): kilka zamówień naraz po przecinku albo średniku („103, 104”). Spacja frazy nie dzieli
     * — „Jan Nowak” dalej szuka imienia z nazwiskiem. Bez „#”, małe litery, bez powtórek.
     *
     * @return list<string>
     */
    public static function frazy( $szukaj ) {
        $frazy = array();
        foreach ( preg_split( '/[,;]+/', (string) $szukaj ) as $fraza ) {
            $fraza = mb_strtolower( ltrim( trim( (string) preg_replace( '/\s+/u', ' ', $fraza ) ), '#' ) );
            if ( '' !== $fraza && ! in_array( $fraza, $frazy, true ) ) {
                $frazy[] = $fraza;
            }
        }
        return $frazy;
    }

    /** Tekst wiersza pasuje do którejkolwiek frazy (bez fraz = pasuje). */
    public static function pasuje_do_fraz( $tekst, $szukaj ) {
        $frazy = self::frazy( $szukaj );
        $tekst = mb_strtolower( (string) $tekst );
        foreach ( $frazy as $fraza ) {
            if ( false !== mb_strpos( $tekst, $fraza ) ) {
                return true;
            }
        }
        return array() === $frazy;
    }

    /** Zamówienia spoza sklepu (galerie, archiwum) od najnowszych — w tej kolejności stoją na liście. */
    public static function posortuj( array $osobne ) {
        usort( $osobne, function ( $a, $b ) {
            return self::ts( $b['utworzone'] ) <=> self::ts( $a['utworzone'] );
        } );
        return $osobne;
    }

    /**
     * Zakres dat zapytania sklepu (wynik `zakres_dat()`) zawężony do zamówień nie starszych niż `$ts`.
     *
     * @param string|null $zakres „od...do”, „>=od”, „<=do” albo null (bez filtra dat)
     * @return string|false false = takich zamówień nie może być (pytanie do sklepu jest zbędne)
     */
    public static function zakres_od( $zakres, $ts ) {
        $ts = (int) $ts;
        if ( null === $zakres ) {
            return '>=' . $ts;
        }
        if ( 0 === strpos( $zakres, '>=' ) ) {
            return '>=' . max( $ts, (int) substr( $zakres, 2 ) );
        }
        $czesci = explode( '...', 0 === strpos( $zakres, '<=' ) ? '0...' . substr( $zakres, 2 ) : $zakres );
        $od     = max( $ts, (int) $czesci[0] );
        $do     = (int) ( $czesci[1] ?? 0 );
        return $od > $do ? false : $od . '...' . $do;
    }

    /**
     * Stronicowanie wspólnej listy (2.15.0): ile zamówień sklepu i ile spoza sklepu stoi PRZED pozycją `$start`.
     * Do 2.14.2 strony liczyły same zamówienia sklepu, a zamówienia z galerii i archiwum wchodziły w „okno dat” strony
     * — w sklepie, który sprzedaje głównie przez galerie, cała lista stała na jednej stronie i „/strona” nic nie
     * zmieniało. Zamówienie spoza sklepu numer `j` stoi na pozycji `j + (zamówienia sklepu nie starsze od niego)`;
     * szukanie połówkowe pyta sklep tylko o liczby, i tylko od drugiej strony.
     *
     * @param int      $start     pozycja pierwszego wiersza strony (0 = pierwsza strona)
     * @param int[]    $osobne_ts znaczniki czasu zamówień spoza sklepu, od najnowszych
     * @param int      $woo_razem liczba zamówień sklepu po filtrach
     * @param callable $woo_od    fn( int $ts ): int — ile zamówień sklepu ma datę nie starszą niż `$ts`
     * @return array{woo: int, osobne: int}
     */
    public static function podzial( $start, array $osobne_ts, $woo_razem, callable $woo_od ) {
        $start = max( 0, (int) $start );
        $hi    = min( count( $osobne_ts ), $start );
        $lo    = min( $hi, max( 0, $start - (int) $woo_razem ) );
        while ( $lo < $hi ) {
            $mid = intdiv( $lo + $hi, 2 );
            if ( $mid + (int) $woo_od( (int) $osobne_ts[ $mid ] ) >= $start ) {
                $hi = $mid;
            } else {
                $lo = $mid + 1;
            }
        }
        return array( 'woo' => min( (int) $woo_razem, $start - $lo ), 'osobne' => $lo );
    }

    /**
     * Ile kandydatów z każdej listy (od pozycji z `podzial()`, od najnowszych) mieści się na stronie o `$n` wierszach.
     * Remis dat: zamówienie sklepu pierwsze — tak samo układa wiersze `wplec()`.
     *
     * @param int[] $woo_ts
     * @param int[] $osobne_ts
     * @return array{woo: int, osobne: int}
     */
    public static function na_stronie( array $woo_ts, array $osobne_ts, $n ) {
        $i = 0;
        $j = 0;
        while ( $i + $j < (int) $n && ( isset( $woo_ts[ $i ] ) || isset( $osobne_ts[ $j ] ) ) ) {
            if ( isset( $osobne_ts[ $j ] ) && ( ! isset( $woo_ts[ $i ] ) || (int) $osobne_ts[ $j ] > (int) $woo_ts[ $i ] ) ) {
                $j++;
            } else {
                $i++;
            }
        }
        return array( 'woo' => $i, 'osobne' => $j );
    }

    /**
     * Wiersze strony: zamówienia sklepu w kolejności wyświetlania, a zamówienia z galerii (od najnowszych) wplecione
     * przed pierwszym zamówieniem sklepu, które jest od nich starsze; równe i starsze od wszystkich — po nich.
     *
     * @param list<array{ts: int, dane: mixed}> $woo
     * @param list<array>                       $galerie
     * @return list<array{typ: string, dane: mixed}>
     */
    public static function wplec( array $woo, array $galerie ) {
        usort( $galerie, function ( $a, $b ) {
            return self::ts( $b['utworzone'] ) <=> self::ts( $a['utworzone'] );
        } );
        $out = array();
        $i   = 0;
        foreach ( $woo as $w ) {
            while ( isset( $galerie[ $i ] ) && self::ts( $galerie[ $i ]['utworzone'] ) > (int) $w['ts'] ) {
                $out[] = array( 'typ' => 'galeria', 'dane' => $galerie[ $i++ ] );
            }
            $out[] = array( 'typ' => 'woo', 'dane' => $w['dane'] );
        }
        foreach ( array_slice( $galerie, $i ) as $z ) {
            $out[] = array( 'typ' => 'galeria', 'dane' => $z );
        }
        return $out;
    }
}
