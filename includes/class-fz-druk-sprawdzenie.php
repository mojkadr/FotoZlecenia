<?php
/**
 * Sprawdzenie przed budowaniem paczki druku (2.16.0): ile plików pójdzie do folderu, których brakuje w magazynie
 * i co jest pomijane — liczone z tych samych planów, z których korzysta budowanie. Do tego kontekst numeru paczki
 * z folderu zdjęcia w magazynie (zamówienie spoza sklepu nie ma kategorii produktu, z której brał się klient i sezon).
 *
 * Czysta logika (testy bez WordPressa). Żądanie i spis magazynu: admin/class-fz-druk-sprawdzenie-panel.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Druk_Sprawdzenie {

    const ROK   = '/^20\d{2}$/';
    const SEZON = '/^(wiosenn|zimow|letni|jesienn)/iu';

    private static function pusty( $numer ) {
        return array( 'numer' => (string) $numer, 'gotowe' => 0, 'brak' => array(), 'pominiete' => array(), 'ostrzezenia' => array() );
    }

    /** Zamówienie sklepu albo spoza sklepu — wiersz z planu FotoZlecenia_Folder_Builder::build_plan(). */
    public static function z_planu_sklepu( array $plan ) {
        $w = self::pusty( '#' . ( $plan['order_no'] ?? '' ) );
        foreach ( (array) ( $plan['items'] ?? array() ) as $row ) {
            $nazwa = (string) ( $row['source_name'] ?? '' );
            if ( ! empty( $row['skip'] ) ) {
                $w['pominiete'][] = $nazwa . ' — ' . (string) ( $row['reason'] ?? '' );
                continue;
            }
            if ( true !== ( $row['source_found'] ?? null ) ) {
                $w['brak'][] = $nazwa;
                continue;
            }
            $w['gotowe']++;
        }
        $w['ostrzezenia'] = array_values( array_map( 'strval', (array) ( $plan['warnings'] ?? array() ) ) );
        return $w;
    }

    /** Zamówienie z galerii — wiersz z planu FotoZlecenia_Galerie::plan(). Nieopłacone nie wchodzi do paczki. */
    public static function z_planu_galerii( array $zam, array $plan ) {
        $w = self::pusty( '#' . ( $zam['numer'] ?? '' ) );
        if ( 'paid' !== ( $zam['status'] ?? '' ) ) {
            $w['ostrzezenia'][] = 'Nieopłacone — nie wejdzie do paczki.';
            return $w;
        }
        foreach ( (array) ( $plan['rows'] ?? array() ) as $row ) {
            if ( '' === (string) ( $row['blad'] ?? '' ) ) {
                $w['gotowe']++;
                continue;
            }
            $w['brak'][] = (string) ( $row['opis'] ?? '' ) . ' — ' . $row['blad'];
        }
        $w['pominiete'] = array_values( array_map( 'strval', (array) ( $plan['pominiete'] ?? array() ) ) );
        foreach ( (array) ( $plan['dodatki'] ?? array() ) as $dodatek ) {
            $w['pominiete'][] = $dodatek . ' — bez pliku do druku, do dołożenia ręcznie';
        }
        return $w;
    }

    /** @return array{gotowe: int, brak: int, pominiete: int} */
    public static function razem( array $wiersze ) {
        $out = array( 'gotowe' => 0, 'brak' => 0, 'pominiete' => 0 );
        foreach ( $wiersze as $w ) {
            $out['gotowe']    += (int) ( $w['gotowe'] ?? 0 );
            $out['brak']      += count( (array) ( $w['brak'] ?? array() ) );
            $out['pominiete'] += count( (array) ( $w['pominiete'] ?? array() ) );
        }
        return $out;
    }

    /**
     * Pliki, które nie weszły do paczki — z wyników budowania zamówień sklepu (brak w magazynie albo błąd kopii).
     *
     * @param list<array{name?: string, status?: string, msg?: string, order?: string}> $results
     * @return list<string>
     */
    public static function bledy_z_wynikow( array $results ) {
        $out = array();
        foreach ( $results as $r ) {
            if ( ! in_array( $r['status'] ?? '', array( 'missing', 'error' ), true ) ) {
                continue;
            }
            $out[] = ( isset( $r['order'] ) ? '#' . $r['order'] . ': ' : '' ) . ( $r['name'] ?? '' ) . ' — ' . ( $r['msg'] ?? '' );
        }
        return $out;
    }

    /**
     * Pełny skan magazynu trwa ponad minutę, więc tylko wtedy, gdy czegoś brakuje, a spis ma swoje lata.
     * `$wiek` null = spisu nie ma na dysku: skan właśnie się odbył (pusty wynik nie jest zapisywany) — bez powtórki.
     */
    public static function trzeba_skanowac( $brakuje, $wiek, $limit ) {
        return (int) $brakuje > 0 && null !== $wiek && (int) $wiek >= (int) $limit;
    }

    /**
     * Kontekst numeru paczki z folderu zdjęcia: `<magazyn>/<klient>/<rok>/<sezon>/…`. Magazyn ustawiony od razu
     * na folder klienta (pierwszy folder to rok) → klientem jest ostatni człon magazynu.
     *
     * @return array{client: string, season: string, year: string}
     */
    public static function kontekst_ze_sciezki( $source_dir, $source_root ) {
        $pusty = array( 'client' => '', 'season' => '', 'year' => '' );
        $root  = '/' . trim( (string) $source_root, '/' );
        $dir   = '/' . trim( (string) $source_dir, '/' );
        if ( '/' === $root || 0 !== strpos( $dir . '/', $root . '/' ) ) {
            return $pusty;
        }
        $czesci = array_values( array_filter( explode( '/', substr( $dir, strlen( $root ) ) ), 'strlen' ) );
        if ( array() === $czesci ) {
            return $pusty;
        }
        $lata = array_keys( array_filter( $czesci, function ( $c ) { return 1 === preg_match( self::ROK, $c ); } ) );
        if ( array() === $lata ) {
            return array( 'client' => $czesci[0], 'season' => '', 'year' => '' );
        }
        $i     = $lata[0];
        $sezon = (string) ( $czesci[ $i + 1 ] ?? '' );
        return array(
            'client' => 0 === $i ? basename( $root ) : $czesci[0],
            'season' => 1 === preg_match( self::SEZON, $sezon ) ? $sezon : '',
            'year'   => $czesci[ $i ],
        );
    }

    /** Najczęstszy kontekst wśród znalezionych plików planu; plan bez znalezionych plików → pusty. */
    public static function kontekst_z_planu( array $plan ) {
        $glosy = array();
        $konteksty = array();
        foreach ( (array) ( $plan['items'] ?? array() ) as $row ) {
            if ( true !== ( $row['source_found'] ?? null ) ) {
                continue;
            }
            $k = self::kontekst_ze_sciezki( $row['source_dir'] ?? '', $plan['source_root'] ?? '' );
            if ( '' === $k['client'] ) {
                continue;
            }
            $klucz = implode( '|', $k );
            $glosy[ $klucz ]     = ( $glosy[ $klucz ] ?? 0 ) + 1;
            $konteksty[ $klucz ] = $k;
        }
        if ( array() === $glosy ) {
            return array( 'client' => '', 'season' => '', 'year' => '' );
        }
        arsort( $glosy );
        return $konteksty[ key( $glosy ) ];
    }
}
