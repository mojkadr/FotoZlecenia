<?php
/**
 * Paczka druku z zamówień z galerii: pliki kopiowane połączeniem FotoPanelu z NAS-em (zdjęcia galerii leżą na tym
 * NAS-ie — bez drugiego hasła w FotoZleceniach), numer wydruku z tego samego licznika co paczki z WooCommerce.
 * Powtórka nie dubluje: plik, który już jest w paczce pod docelową nazwą, jest pomijany.
 * 2.20.0: zamówienie z kilku sesji (części z jednym numerem) idzie do paczki w całości — brakujące części dociągane.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Galerie_Druk {

    const BUILT_OPTION = 'fotozlecenia_galerie_wydruki'; // id zamówienia z galerii → numer wydruku

    /* ---------------------------------------------------------------- czysta logika */

    /**
     * Kopia jednego planu przez wstrzyknięty klient NAS-a (rdzeń FotoPanelu albo atrapa w testach).
     *
     * @param list<array> $rows wiersze z FotoZlecenia_Galerie::plan()
     * @param object      $client ensure_folder_path / exists / copy_file / rename_file (WP_Error przy błędzie)
     * @return array{skopiowane: int, pominiete: int, wyniki: list<array{opis: string, stan: string, info: string}>}
     */
    public static function wykonaj( array $rows, $client ) {
        $out   = array( 'skopiowane' => 0, 'pominiete' => 0, 'wyniki' => array() );
        $foldery = array();
        foreach ( $rows as $row ) {
            if ( '' !== $row['blad'] ) {
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'blad', 'info' => $row['blad'] );
                continue;
            }
            $cel = $row['target_dir_full'] . '/' . $row['target_filename'];
            $krok = isset( $foldery[ $row['target_dir_full'] ] ) ? true : $client->ensure_folder_path( $row['target_dir_full'] );
            if ( is_wp_error( $krok ) ) {
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'blad', 'info' => 'Folder: ' . $krok->get_error_message() );
                continue;
            }
            $foldery[ $row['target_dir_full'] ] = true;
            if ( true === $client->exists( $cel ) ) {
                ++$out['pominiete'];
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'jest', 'info' => $cel );
                continue;
            }
            $krok = $client->copy_file( $row['source_dir'], $row['source_file'], $row['target_dir_full'] );
            if ( ! is_wp_error( $krok ) ) {
                $krok = $client->rename_file( $row['target_dir_full'], $row['source_file'], $row['target_filename'] );
            }
            if ( is_wp_error( $krok ) ) {
                $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'blad', 'info' => $krok->get_error_message() );
                continue;
            }
            ++$out['skopiowane'];
            $out['wyniki'][] = array( 'opis' => $row['opis'], 'stan' => 'ok', 'info' => $cel );
        }
        return $out;
    }

    /**
     * Zamówienia, które mają choć jedną odbitkę (2.19.0). Same JPG (wersję cyfrową wydaje FotoDostęp) i same dodatki
     * nie idą do druku: nie dostają numeru wydruku ani znacznika „w paczce”.
     *
     * @param list<array> $zamowienia zamówienia z FotoZlecenia_Galerie::zamowienia()
     * @return list<array>
     */
    public static function z_odbitkami( array $zamowienia ) {
        return array_values( array_filter( $zamowienia, function ( $z ) {
            return FotoZlecenia_Druk_Sprawdzenie::galeria_ma_odbitki( FotoZlecenia_Galerie::plan( $z, '' ) );
        } ) );
    }

    /**
     * Bez zamówień, które mają już numer wydruku innej paczki (2.19.1): „zaznacz wszystkie” nie drukuje ich drugi raz.
     *
     * @param list<array>        $zamowienia zamówienia z FotoZlecenia_Galerie::zamowienia()
     * @param array<int, string> $mapa       id zamówienia → numer wydruku (zbudowane())
     * @param string             $cel        numer paczki budowania ('' = nowa)
     * @return list<array>
     */
    public static function bez_innej_paczki( array $zamowienia, array $mapa, $cel ) {
        return array_values( array_filter( $zamowienia, function ( $z ) use ( $mapa, $cel ) {
            return ! FotoZlecenia_Druk_Sprawdzenie::w_innej_paczce( $mapa[ (int) $z['id'] ] ?? '', $cel );
        } ) );
    }

    /**
     * Czy zamówienie z galerii idzie do druku (2.21.0). Opłacone — zawsze. Czekające na wpłatę — tylko gdy fotograf
     * zatwierdził druk bez wpłaty przy nim albo przy innej części tej samej wpłaty (jedna wpłata = jedna paczka).
     * Anulowane — nigdy.
     *
     * @param int[] $bez_wplaty zamówienia zatwierdzone do druku bez wpłaty
     */
    public static function idzie_do_druku( array $zam, array $bez_wplaty ) {
        $status = (string) ( $zam['status'] ?? '' );
        if ( 'pending' !== $status ) {
            return 'paid' === $status;
        }
        $wplata = array_merge( array( (int) ( $zam['id'] ?? 0 ) ), array_map( 'intval', array_column( FotoZlecenia_Czesci::lista( $zam ), 'id' ) ) );
        return array() !== array_intersect( $wplata, $bez_wplaty );
    }

    /** Zamówienia, które idą do druku: opłacone i zatwierdzone bez wpłaty (2.21.0). @return list<array> */
    public static function do_druku( array $zamowienia, array $bez_wplaty ) {
        return array_values( array_filter( $zamowienia, function ( $z ) use ( $bez_wplaty ) {
            return self::idzie_do_druku( $z, $bez_wplaty );
        } ) );
    }

    /** Filtr statusu w zapytaniu o zamówienia do druku: bez zatwierdzeń same opłacone (jak do 2.20.0). */
    public static function status_do_druku( array $bez_wplaty ) {
        return array() === $bez_wplaty ? 'paid' : 'all';
    }

    /** Kontekst numeru wydruku z nazwy sesji: „Motylki — jesień 2026, Bałtycka” → klient „Motylki”, rok 2026. */
    public static function kontekst( array $zamowienia ) {
        $sesja = (string) ( $zamowienia[0]['sesja'] ?? '' );
        $czesci = preg_split( '/\s+[—–-]\s+/u', $sesja, 2 );
        return array(
            'client' => trim( $czesci[0] ),
            'season' => $sesja,
            'year'   => preg_match( '/\b(20\d{2})\b/', $sesja, $m ) ? $m[1] : '',
        );
    }

    /* ---------------------------------------------------------------- WordPress */

    /**
     * Kontekst numeru z zaznaczonych zamówień z galerii (2.16.0) — zapas dla paczki mieszanej, gdy zamówienia
     * sklepu i spoza sklepu go nie dają. Brak opłaconych albo FotoWyboru → pusta tablica.
     *
     * @param int[] $ids
     */
    public static function kontekst_dla( array $ids, array $bez_wplaty = array() ) {
        if ( array() === $ids ) {
            return array();
        }
        $zamowienia = FotoZlecenia_Galerie::zamowienia( array( 'ids' => $ids, 'status' => self::status_do_druku( $bez_wplaty ), 'limit' => count( $ids ) ) );
        $zamowienia = is_wp_error( $zamowienia ) ? array() : self::z_odbitkami( self::do_druku( $zamowienia, $bez_wplaty ) );
        return array() === $zamowienia ? array() : self::kontekst( $zamowienia );
    }

    /**
     * Buduje paczkę z opłaconych zamówień z galerii (nowy numer albo dopisanie do istniejącego). 2.21.0: także
     * z czekających na wpłatę, które fotograf zatwierdził do druku bez wpłaty.
     *
     * @param int[]       $ids
     * @param string|null $batch      istniejący numer wydruku (dopisanie) albo null (nowy)
     * @param int[]       $bez_wplaty zamówienia zatwierdzone do druku bez wpłaty
     * @return array|WP_Error {numer, folder, skopiowane, pominiete, wyniki, dodatki, pominiete_linie}
     */
    public static function zbuduj( array $ids, $batch = null, array $bez_wplaty = array() ) {
        $zamowienia = self::wybierz( $ids, (string) $batch, $bez_wplaty );
        return is_wp_error( $zamowienia ) ? $zamowienia : self::skopiuj( $zamowienia, $batch );
    }

    /**
     * Zamówienia do paczki z zaznaczonych: opłacone i zatwierdzone bez wpłaty (2.21.0), z dociągniętymi częściami tej
     * samej wpłaty (2.20.0), tylko z odbitkami (2.19.0), bez tych z numerem wydruku innej paczki (2.19.1).
     *
     * @param string $cel numer paczki budowania ('' = nowa)
     * @return list<array>|WP_Error
     */
    private static function wybierz( array $ids, $cel, array $bez_wplaty ) {
        $status     = self::status_do_druku( $bez_wplaty );
        $zamowienia = FotoZlecenia_Galerie::zamowienia( array( 'ids' => $ids, 'status' => $status, 'limit' => count( $ids ) ) );
        if ( is_wp_error( $zamowienia ) ) {
            return $zamowienia;
        }
        $zamowienia = self::do_druku( $zamowienia, $bez_wplaty );
        if ( array() === $zamowienia ) {
            return new WP_Error( 'fotozlecenia_brak_oplaconych', __( 'Wybierz opłacone zamówienia z galerii.', 'fotozlecenia' ) );
        }
        $zamowienia = FotoZlecenia_Galerie::z_czesciami( $zamowienia, $status ); // 2.20.0: cała wpłata w jednej paczce.
        if ( is_wp_error( $zamowienia ) ) {
            return $zamowienia;
        }
        $zamowienia = self::z_odbitkami( self::do_druku( $zamowienia, $bez_wplaty ) ); // Dociągnięte części też tylko opłacone albo zatwierdzone.
        if ( array() === $zamowienia ) {
            return new WP_Error( 'fotozlecenia_bez_odbitek', __( 'Zaznaczone opłacone zamówienia z galerii nie mają odbitek — wersji cyfrowej (JPG) nie wysyłamy do druku.', 'fotozlecenia' ) );
        }
        $zamowienia = self::bez_innej_paczki( $zamowienia, self::zbudowane(), $cel );
        if ( array() === $zamowienia ) {
            return new WP_Error( 'fotozlecenia_juz_w_paczce', __( 'Zaznaczone zamówienia z galerii są już w paczce druku — nie drukujemy ich drugi raz.', 'fotozlecenia' ) );
        }
        return $zamowienia;
    }

    /** Kopia wybranych zamówień do folderu paczki (nowy numer albo dopisanie) i zapis rekordu paczki. @return array|WP_Error */
    private static function skopiuj( array $zamowienia, $batch ) {
        if ( ! function_exists( 'FotoPanel\Qnap\client' ) ) {
            return new WP_Error( 'fotozlecenia_bez_nas', __( 'Paczka z galerii kopiuje zdjęcia połączeniem FotoPanelu z NAS-em — włącz FotoPanel.', 'fotozlecenia' ) );
        }
        $client = \FotoPanel\Qnap\client();
        if ( is_wp_error( $client ) ) {
            return $client;
        }
        $numer = null === $batch ? self::nowy_numer( $zamowienia ) : FotoZlecenia_Folder_Builder::fs_safe( (string) $batch );
        $folder = self::print_root() . '/' . $numer;
        $wynik = array( 'numer' => $numer, 'folder' => $folder, 'skopiowane' => 0, 'pominiete' => 0, 'wyniki' => array(), 'dodatki' => array(), 'pominiete_linie' => array() );
        foreach ( $zamowienia as $zam ) {
            $plan = FotoZlecenia_Galerie::plan( $zam, $folder );
            $r = self::wykonaj( $plan['rows'], $client );
            $wynik['skopiowane'] += $r['skopiowane'];
            $wynik['pominiete']  += $r['pominiete'];
            foreach ( $r['wyniki'] as $w ) {
                $wynik['wyniki'][] = $w + array( 'numer' => $zam['numer'] );
            }
            foreach ( $plan['dodatki'] as $d ) {
                $wynik['dodatki'][] = '#' . $zam['numer'] . ': ' . $d;
            }
            foreach ( $plan['pominiete'] as $p ) {
                $wynik['pominiete_linie'][] = '#' . $zam['numer'] . ': ' . $p;
            }
        }
        $client->end_session();
        self::zapisz( $zamowienia, $numer, $folder, $wynik, null === $batch );
        return $wynik;
    }

    /** Folder paczek druku (ten sam co dla WooCommerce); 2.17.0: z FotoPanelem ustawiany w FotoPanel → Połączenie z NAS. */
    public static function print_root() {
        return FotoZlecenia_Sciezki::druk();
    }

    /** @return array<int, string> id zamówienia z galerii → numer wydruku */
    public static function zbudowane() {
        return array_map( 'strval', (array) get_option( self::BUILT_OPTION, array() ) );
    }

    /** Usunięte zamówienia z galerii znikają ze znaczników „w paczce” (rekord paczki i pliki na NAS-ie zostają). @param int[] $ids */
    public static function zapomnij( array $ids ) {
        $mapa = self::zbudowane();
        $po   = array_diff_key( $mapa, array_flip( array_map( 'intval', $ids ) ) );
        if ( count( $po ) !== count( $mapa ) ) {
            update_option( self::BUILT_OPTION, $po, false );
        }
    }

    private static function nowy_numer( array $zamowienia ) {
        $ctx = self::kontekst( $zamowienia );
        return FotoZlecenia_Print_Batch::generate_number( $ctx['client'], $ctx['season'], $ctx['year'] )['number'];
    }

    /** Rekord paczki (lista zamówień jako `G<id>`, żeby nie mylić z numerami WooCommerce) + znaczniki „w paczce”. */
    private static function zapisz( array $zamowienia, $numer, $folder, array $wynik, $nowa ) {
        $ids = array_map( function ( $z ) { return 'G' . (int) $z['id']; }, $zamowienia );
        if ( $nowa ) {
            $ctx = self::kontekst( $zamowienia );
            FotoZlecenia_Print_Batch::save( array( 'number' => $numer, 'client_initials' => FotoZlecenia_Print_Batch::client_initials( $ctx['client'] ), 'qnap_path' => $folder, 'order_ids' => $ids, 'file_count' => $wynik['skopiowane'], 'status' => self::bez_bledow( $wynik ) ? 'built' : 'partial' ) );
        } else {
            FotoZlecenia_Print_Batch::append_record( $numer, $ids, $wynik['skopiowane'], $folder );
        }
        $mapa = self::zbudowane();
        foreach ( $zamowienia as $z ) {
            $mapa[ (int) $z['id'] ] = $numer;
        }
        update_option( self::BUILT_OPTION, $mapa, false );
    }

    private static function bez_bledow( array $wynik ) {
        foreach ( $wynik['wyniki'] as $w ) {
            if ( 'blad' === $w['stan'] ) {
                return false;
            }
        }
        return true;
    }
}
