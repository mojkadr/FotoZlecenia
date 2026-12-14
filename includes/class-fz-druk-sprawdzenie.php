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

    // 2.19.0: powód, dla którego zaznaczone zamówienie nie wchodzi do paczki ('' = wchodzi).
    const POZA_BEZ_ODBITEK = 'bez odbitek';
    const POZA_NIEOPLACONE = 'nieopłacone';
    const POZA_W_PACZCE    = 'już w paczce'; // 2.19.1
    const BEZ_WPLATY       = 'Nieopłacone — idzie do druku bez wpłaty (zatwierdzone przez Ciebie).'; // 2.21.0

    private static function pusty( $numer ) {
        return array( 'numer' => (string) $numer, 'gotowe' => 0, 'brak' => array(), 'pominiete' => array(), 'ostrzezenia' => array(), 'poza' => '' );
    }

    /**
     * Czy zamówienie sklepu albo spoza sklepu ma choć jedną odbitkę (2.19.0). Bez odbitek — sama wersja elektroniczna,
     * pliki RAW — nie wchodzi do paczki druku: nie dostaje numeru wydruku ani miejsca w rekordzie paczki. Odbitka to wiersz
     * planu niepominięty albo pominięty z typem wydruku (np. bez rozmiaru — ten błąd ma być widać w paczce).
     */
    public static function sklep_ma_odbitki( array $plan ) {
        foreach ( (array) ( $plan['items'] ?? array() ) as $row ) {
            if ( empty( $row['skip'] ) || '' !== (string) ( $row['type'] ?? '' ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Czy zamówienie ma numer wydruku innej paczki (2.19.1) — wtedy nie wchodzi drugi raz (podwójny druk). Numer tej
     * samej paczki („Dodaj” do niej) wchodzi: tak dokańcza się paczkę, w której brakowało plików.
     *
     * @param string $numer numer wydruku zamówienia ('' = jeszcze nie drukowane)
     * @param string $cel   numer paczki, do której idzie budowanie ('' = nowa paczka)
     */
    public static function w_innej_paczce( $numer, $cel ) {
        $numer = trim( (string) $numer );
        return '' !== $numer && trim( (string) $cel ) !== $numer;
    }

    /** Wiersz sprawdzenia zamówienia z numerem wydruku innej paczki → poza paczką; wcześniejszy powód zostaje. */
    public static function oznacz_paczke( array $w, $numer, $cel ) {
        if ( '' !== (string) ( $w['poza'] ?? '' ) || ! self::w_innej_paczce( $numer, $cel ) ) {
            return $w;
        }
        $w['poza']   = self::POZA_W_PACZCE;
        $w['paczka'] = trim( (string) $numer );
        return $w;
    }

    /** Zamówienie z galerii (2.19.0): odbitka = wiersz planu (zdjęcie × pozycja do druku); wersja cyfrowa i dodatki wierszy nie dają. */
    public static function galeria_ma_odbitki( array $plan ) {
        return array() !== (array) ( $plan['rows'] ?? array() );
    }

    /** Zamówienie sklepu albo spoza sklepu — wiersz z planu FotoZlecenia_Folder_Builder::build_plan(). */
    public static function z_planu_sklepu( array $plan ) {
        $w = self::pusty( '#' . ( $plan['order_no'] ?? '' ) );
        $w['poza'] = self::sklep_ma_odbitki( $plan ) ? '' : self::POZA_BEZ_ODBITEK;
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

    /**
     * Zamówienie z galerii — wiersz z planu FotoZlecenia_Galerie::plan(). Nieopłacone nie wchodzi do paczki.
     * 2.20.0: część zamówienia z kilku sesji ma przy numerze „część 1 z 2 · sesja”; dociągnięta (nie była zaznaczona)
     * — uwagę, skąd się wzięła.
     * 2.21.0: czekające na wpłatę wchodzi, gdy fotograf zatwierdził druk bez wpłaty (`$zatwierdzone`); niezatwierdzone
     * niesie `galeria` (swój numer w galerii) — sprawdzenie daje przy nim pole zatwierdzenia. Anulowane nie wchodzi nigdy.
     */
    public static function z_planu_galerii( array $zam, array $plan, $dociagnieta = false, $zatwierdzone = false ) {
        $czesc = FotoZlecenia_Czesci::opis( $zam );
        $w     = self::pusty( '#' . ( $zam['numer'] ?? '' ) . ( '' === $czesc ? '' : ' · ' . $czesc . ' · ' . ( $zam['sesja'] ?? '' ) ) );
        if ( $dociagnieta ) {
            $w['ostrzezenia'][] = 'Dołożona sama — to część tego samego zamówienia (jedna paczka do klienta).';
        }
        $status = (string) ( $zam['status'] ?? '' );
        $zgoda  = $zatwierdzone && 'pending' === $status;
        if ( 'paid' !== $status && ! $zgoda ) {
            $w['ostrzezenia'][] = 'Nieopłacone — nie wejdzie do paczki.';
            $w['poza']          = self::POZA_NIEOPLACONE;
            return 'pending' === $status ? $w + array( 'galeria' => (int) ( $zam['id'] ?? 0 ) ) : $w;
        }
        if ( $zgoda ) {
            $w['ostrzezenia'][] = self::BEZ_WPLATY;
            $w['bez_wplaty']    = true;
        }
        $w['poza'] = self::galeria_ma_odbitki( $plan ) ? '' : self::POZA_BEZ_ODBITEK;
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

    /** Suma zamówień, które wejdą do paczki (2.19.0: bez tych „poza paczką”). @return array{gotowe: int, brak: int, pominiete: int} */
    public static function razem( array $wiersze ) {
        $out = array( 'gotowe' => 0, 'brak' => 0, 'pominiete' => 0 );
        foreach ( $wiersze as $w ) {
            if ( '' !== (string) ( $w['poza'] ?? '' ) ) {
                continue;
            }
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
