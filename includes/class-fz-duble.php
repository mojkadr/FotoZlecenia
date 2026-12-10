<?php
/**
 * Duble zamówień (2.17.0) — czysta logika, bez bazy.
 *
 * Dubel = zamówienie tego samego klienta (ten sam e-mail albo te same imię i nazwisko — `FotoZlecenia_Duplicates`)
 * z identycznymi pozycjami: te same zdjęcia, formaty i ilości. Gdy klient zapłaci za jedno, pozostałe nieopłacone
 * idą do kosza WooCommerce (da się przywrócić). Opłaconych nigdy nie ruszamy. Zamówienie założone PO wpłacie za
 * bliźniaka to nowe zamówienie (drugi komplet), nie dubel. Zamówienia z galerii FotoWyboru są poza tą funkcją —
 * usuwa je FotoWybór przez swój kontrakt.
 *
 * Odczyty z bazy i samo usuwanie: `FotoZlecenia_Duble_Baza`.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Duble {

    const OPCJA       = 'fotozlecenia_duble_auto'; // '1' = po wpłacie nieopłacone duble idą do kosza same
    const NIEOPLACONE = array( 'pending', 'on-hold', 'failed' );
    const OPLACONE    = array( 'processing', 'completed' );

    /**
     * Meta pozycji, które się liczą mimo podkreślnika; pozostałe ukryte (ceny, podatki, stany) nie wchodzą do podpisu.
     * `_fotodostep_plik` = ścieżka pliku RAW: ta sama nazwa pliku w innej sesji to inne zdjęcie.
     */
    const META_POZYCJI = array( '_product_id', '_variation_id', '_qty', '_fotodostep_plik' );

    /** Status bez przedrostka WooCommerce: `wc-on-hold` → `on-hold`. */
    public static function status( $status ) {
        $status = is_string( $status ) ? $status : '';
        return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
    }

    /** Czas z bazy jako „Y-m-d H:i:s” GMT; znacznik czasu (klasyczne zamówienia) przeliczony; brak daty = ''. */
    public static function czas( $wartosc ) {
        $wartosc = is_scalar( $wartosc ) ? trim( (string) $wartosc ) : '';
        if ( '' === $wartosc || 0 === strpos( $wartosc, '0000-00-00' ) ) {
            return '';
        }
        if ( 1 === preg_match( '/^[1-9]\d{8,10}$/', $wartosc ) ) {
            return gmdate( 'Y-m-d H:i:s', (int) $wartosc );
        }
        return 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $wartosc ) ? $wartosc : '';
    }

    /** Czy zmiana statusu to wpłata: z nieopłaconego na opłacony (processing → completed już nią nie jest). */
    public static function czy_wplata( $z, $na ) {
        return in_array( self::status( $na ), self::OPLACONE, true ) && ! in_array( self::status( $z ), self::OPLACONE, true );
    }

    /**
     * Czas wpłaty zamówienia, które właśnie przeszło na opłacone: data zapisana przy zamówieniu, a gdy jej nie ma — teraz.
     * Zamówienie opłacone dawniej, któremu tylko przestawiono status tam i z powrotem, zachowuje dawną datę, więc drugi
     * komplet założony po tamtej wpłacie nie staje się dublem.
     */
    public static function czas_wplaty( $zapisana, $teraz ) {
        $zapisana = self::czas( $zapisana );
        return '' !== $zapisana ? $zapisana : $teraz;
    }

    /**
     * Podpis pozycji każdego zamówienia: nazwa, produkt, wariant, ilość i meta widoczne dla klienta (format odbitki,
     * dodatkowe odbitki, wersja elektroniczna). Kolejność pozycji bez znaczenia. Bez podpisu ('' = nigdy dubel):
     * zamówienie bez pozycji i zamówienie z galerii FotoWyboru (pozycje z meta `_fw_…`).
     *
     * @param array<int, array{order_id: mixed, order_item_id: mixed, order_item_name: mixed, meta_key: mixed, meta_value: mixed}> $wiersze pozycje złączone z meta
     * @return array<int, string> numer zamówienia → podpis
     */
    public static function podpisy( array $wiersze ) {
        $pozycje = array();
        $galeria = array();
        foreach ( $wiersze as $w ) {
            $zam = (int) ( $w['order_id'] ?? 0 );
            $poz = (int) ( $w['order_item_id'] ?? 0 );
            if ( $zam < 1 || $poz < 1 ) {
                continue;
            }
            $klucz = is_string( $w['meta_key'] ?? null ) ? $w['meta_key'] : '';
            if ( 0 === strpos( $klucz, '_fw_' ) ) {
                $galeria[ $zam ] = true;
            }
            $pozycje[ $zam ][ $poz ]['nazwa'] = self::tekst( $w['order_item_name'] ?? '' );
            if ( self::liczy_sie( $klucz ) ) {
                $pozycje[ $zam ][ $poz ]['meta'][] = $klucz . '=' . self::tekst( $w['meta_value'] ?? '' );
            }
        }
        $out = array();
        foreach ( $pozycje as $zam => $lista ) {
            $out[ $zam ] = isset( $galeria[ $zam ] ) ? '' : self::podpis( $lista );
        }
        return $out;
    }

    private static function podpis( array $lista ) {
        $linie = array();
        foreach ( $lista as $p ) {
            $meta = $p['meta'] ?? array();
            sort( $meta, SORT_STRING );
            $linie[] = $p['nazwa'] . "\t" . implode( "\t", $meta );
        }
        sort( $linie, SORT_STRING );
        return md5( implode( "\n", $linie ) );
    }

    private static function liczy_sie( $klucz ) {
        return '' !== $klucz && ( '_' !== $klucz[0] || in_array( $klucz, self::META_POZYCJI, true ) );
    }

    private static function tekst( $wartosc ) {
        return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', is_scalar( $wartosc ) ? (string) $wartosc : '' ) ) );
    }

    /**
     * Zamówienia identyczne: ten sam podpis pozycji i ten sam klient.
     *
     * @param array<int, array{id: mixed, email: string, first_name: string, last_name: string, company: string}> $kontakty
     * @param array<int, string>                                                                               $podpisy
     * @return array<int, int[]> numer zamówienia → numery identycznych
     */
    public static function identyczne( array $kontakty, array $podpisy ) {
        $wg_podpisu = array();
        foreach ( $kontakty as $k ) {
            $podpis = $podpisy[ (int) $k['id'] ] ?? '';
            if ( '' !== $podpis ) {
                $wg_podpisu[ $podpis ][] = $k;
            }
        }
        $out = array();
        foreach ( $wg_podpisu as $wiersze ) {
            foreach ( count( $wiersze ) > 1 ? FotoZlecenia_Duplicates::build_clusters( $wiersze ) : array() as $id => $klaster ) {
                $out[ (int) $id ] = array_map( 'intval', $klaster['siblings'] );
            }
        }
        return $out;
    }

    /**
     * Które nieopłacone zamówienia są dublami opłaconych: `kosz` (do kosza) i `pominiete` (dubel, ale już w paczce
     * druku — zostaje, decyduje człowiek). Dubel musiał istnieć w chwili wpłaty za bliźniaka.
     *
     * @param array<int, array{id: mixed, status: mixed, created: mixed, paid: mixed}> $kontakty
     * @param array<int, int[]>                                                    $identyczne wynik `identyczne()`
     * @param array<int, bool>                                                     $w_paczce   numery zamówień w paczkach druku
     * @return array{kosz: array<int, int>, pominiete: array<int, int>} numer dubla → numer opłaconego bliźniaka
     */
    public static function do_kosza( array $kontakty, array $identyczne, array $w_paczce = array() ) {
        $wg_id = array();
        foreach ( $kontakty as $k ) {
            $wg_id[ (int) $k['id'] ] = $k;
        }
        $out = array( 'kosz' => array(), 'pominiete' => array() );
        foreach ( $identyczne as $id => $blizniaki ) {
            $oplacony = isset( $wg_id[ $id ] ) ? self::oplacony_blizniak( $wg_id[ $id ], $blizniaki, $wg_id ) : 0;
            if ( $oplacony > 0 ) {
                $out[ isset( $w_paczce[ $id ] ) ? 'pominiete' : 'kosz' ][ (int) $id ] = $oplacony;
            }
        }
        return $out;
    }

    /** Opłacony bliźniak nieopłaconego zamówienia, za którego wpłata przyszła nie wcześniej, niż ono powstało; 0 = brak. */
    private static function oplacony_blizniak( array $zam, array $blizniaki, array $wg_id ) {
        $powstalo = self::czas( $zam['created'] ?? '' );
        if ( '' === $powstalo || ! in_array( self::status( $zam['status'] ?? '' ), self::NIEOPLACONE, true ) ) {
            return 0;
        }
        foreach ( $blizniaki as $bid ) {
            $b      = $wg_id[ $bid ] ?? array();
            $wplata = self::czas( $b['paid'] ?? '' );
            if ( in_array( self::status( $b['status'] ?? '' ), self::OPLACONE, true ) && '' !== $wplata && $powstalo <= $wplata ) {
                return (int) $bid;
            }
        }
        return 0;
    }

    /**
     * Znaczki na liście: zamówienie → identyczne, o ile w parze jest choć jedno nieopłacone (dwa opłacone identyczne
     * zamówienia to dwa komplety, nie dubel).
     *
     * @return array<int, int[]>
     */
    public static function znaczki( array $kontakty, array $identyczne ) {
        $nieoplacone = array();
        foreach ( $kontakty as $k ) {
            $nieoplacone[ (int) $k['id'] ] = in_array( self::status( $k['status'] ?? '' ), self::NIEOPLACONE, true );
        }
        $out = array();
        foreach ( $identyczne as $id => $blizniaki ) {
            $pary = array_values( array_filter( $blizniaki, static function ( $b ) use ( $nieoplacone, $id ) {
                return ! empty( $nieoplacone[ $id ] ) || ! empty( $nieoplacone[ $b ] );
            } ) );
            if ( ! empty( $pary ) ) {
                $out[ (int) $id ] = $pary;
            }
        }
        return $out;
    }

    /**
     * Numery zamówień WooCommerce obecne w rekordach paczek druku (`G12` = zamówienie z galerii — pomijane).
     *
     * @param string[] $rekordy kolumna `order_ids` paczek: „2471,G12,2480”
     * @return array<int, bool>
     */
    public static function w_paczkach( array $rekordy ) {
        $out = array();
        foreach ( $rekordy as $rekord ) {
            foreach ( explode( ',', is_string( $rekord ) ? $rekord : '' ) as $numer ) {
                $numer = trim( $numer );
                if ( 1 === preg_match( '/^[1-9]\d*$/', $numer ) ) {
                    $out[ (int) $numer ] = true;
                }
            }
        }
        return $out;
    }
}
