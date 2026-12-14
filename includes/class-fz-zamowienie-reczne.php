<?php
/**
 * Zamówienie spoza sklepu — rodzaje (2.15.0). Każde jest prawdziwym zamówieniem WooCommerce (lista, statusy, paczki
 * druku działają jak dla zamówień ze sklepu); rodzaj siedzi w metadanych zamówienia `_fz_rodzaj`:
 *  - zwykle   — odbitki z kwotą (jak do 2.14.2),
 *  - prywatne — odbitki dla rodziny i znajomych: klient i kontakt, bez kwoty, POZA raportem księgowym i przychodem,
 *  - raw      — pliki RAW wybrane z folderu na NAS-ie; kopię do folderu klienta, link i mail robi FotoDostęp.
 *
 * Czysta logika (testy bez WordPressa). Ekran i zapis: admin/class-fz-zamowienie-reczne-panel.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zamowienie_Reczne {

    const META        = '_fz_rodzaj';
    const ZWYKLE      = 'zwykle';
    const PRYWATNE    = 'prywatne';
    const RAW         = 'raw';
    const KWOTA_MAX   = 1000000;
    const MAX_POZYCJI = 500;
    const ZDJECIA     = array( 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'webp', 'heic', 'avif', 'bmp' );
    const SUROWE      = array( 'cr2', 'cr3', 'crw', 'nef', 'nrw', 'arw', 'srf', 'sr2', 'dng', 'raf', 'orf', 'rw2', 'pef', 'srw', 'x3f', '3fr', 'iiq', 'erf', 'rwl', 'gpr' );
    const ZNACZKI     = array(
        self::PRYWATNE => array( '🏠 prywatne · poza raportem', 'Zamówienie prywatne — nie wchodzi do raportu księgowego ani do przychodu w aplikacji' ),
        self::RAW      => array( '📷 RAW', 'Pliki RAW — klient dostaje link do pobrania przez FotoDostęp' ),
    );
    const META_WYDANIA   = '_fz_wydanie_w_tle'; // 2.15.1: array{stan, od, opis} — nadawanie dostępu po zamknięciu okna
    const WYDANIE_LIMIT  = 1800;                // s; dłużej „w toku” = proces na serwerze padł
    const ZNACZKI_WYDANIA = array( 'w_toku' => '⏳ nadaję dostęp…', 'gotowe' => '✅ dostęp nadany', 'blad' => '❌ dostęp nie nadany' );

    /** Rodzaj z formularza albo z metadanych zamówienia; wszystko spoza listy = zwykłe. */
    public static function rodzaj( $raw ) {
        return is_string( $raw ) && in_array( $raw, array( self::PRYWATNE, self::RAW ), true ) ? $raw : self::ZWYKLE;
    }

    /** Czy zamówienie o takim rodzaju pomija raport księgowy i przychód. */
    public static function poza_raportem( $rodzaj ) {
        return self::PRYWATNE === $rodzaj;
    }

    /** Czy plik z folderu na NAS-ie nadaje się do zamówienia: RAW-y do zamówienia RAW, zdjęcia do odbitek. */
    public static function plik_pasuje( $nazwa, $rodzaj ) {
        $nazwa = (string) $nazwa;
        if ( 1 !== preg_match( '/^[^.@\/\\\\][^\/\\\\]*\.([A-Za-z0-9]+)$/', $nazwa, $m ) ) {
            return false;
        }
        return in_array( strtolower( $m[1] ), self::RAW === $rodzaj ? self::SUROWE : self::ZDJECIA, true );
    }

    /** Ścieżka File Station: bezwzględna, bez podwójnych ukośników; z „..”, `\` albo znakiem sterującym = ''. */
    private static function sciezka( $raw ) {
        $raw = (string) $raw;
        if ( false !== strpos( $raw, '..' ) || 1 === preg_match( '/[\x00-\x1F\\\\]/', $raw ) ) {
            return '';
        }
        $czysta = trim( (string) preg_replace( '#/+#', '/', trim( $raw ) ), '/' );
        return '' === $czysta ? '' : '/' . $czysta;
    }

    /** Folder `$sciezka`, o ile leży w `$korzen` (albo nim jest) — znormalizowany; inaczej ''. */
    public static function w_folderze( $sciezka, $korzen ) {
        $sciezka = self::sciezka( $sciezka );
        $korzen  = self::sciezka( $korzen );
        if ( '' === $sciezka || '' === $korzen ) {
            return '';
        }
        return $sciezka === $korzen || 0 === strpos( $sciezka, $korzen . '/' ) ? $sciezka : '';
    }

    /** Folder startowy przeglądarki NAS-a: RAW-y z „Folderu plików RAW” z ustawień (pusty = magazyn zdjęć). */
    public static function korzen( $rodzaj, $magazyn, $raw_path ) {
        $raw = self::RAW === $rodzaj ? self::sciezka( $raw_path ) : '';
        return '' === $raw ? (string) $magazyn : $raw;
    }

    /**
     * Dane zamówienia z formularza → sprawdzone albo `array( 'blad' => … )`.
     *
     * @param array    $in      rodzaj, klient, email, telefon, kwota, uwagi, pozycje (lista z przeglądarki NAS-a)
     * @param string[] $formaty znane formaty odbitek
     * @param string   $korzen  folder, z którego wolno wybierać pliki RAW
     * @param array    $zachowane edycja (2.16.0): pozycje zostające w zamówieniu, z zachowane(); `pozycje` wyniku to tylko nowe
     * @return array{blad: string}|array{rodzaj: string, klient: string, email: string, telefon: string, kwota: float, uwagi: string, pozycje: list<array>}
     */
    public static function sprawdz( array $in, array $formaty, $korzen, array $zachowane = array() ) {
        $rodzaj = self::rodzaj( $in['rodzaj'] ?? '' );
        $klient = trim( (string) ( $in['klient'] ?? '' ) );
        $email  = trim( (string) ( $in['email'] ?? '' ) );
        $kwota  = self::PRYWATNE === $rodzaj ? 0.0 : self::kwota( $in['kwota'] ?? '' );
        $wej    = is_array( $in['pozycje'] ?? null ) ? $in['pozycje'] : array();
        $nowe   = array_filter( $wej, function ( $p ) { return ! is_array( $p ) || ! isset( $p['item'] ); } ); // `item` = pozycja już w zamówieniu.
        if ( '' === $klient ) {
            return array( 'blad' => 'Podaj imię i nazwisko klienta.' );
        }
        if ( '' !== $email && ( false === filter_var( $email, FILTER_VALIDATE_EMAIL ) || 1 === preg_match( '/\s/', $email ) ) ) {
            return array( 'blad' => 'Nieprawidłowy adres e-mail.' );
        }
        if ( self::RAW === $rodzaj && '' === $email ) {
            return array( 'blad' => 'Zamówienie plików RAW wymaga adresu e-mail klienta — na ten adres idzie link do pobrania.' );
        }
        if ( null === $kwota ) {
            return array( 'blad' => 'Nieprawidłowa kwota.' );
        }
        if ( count( $wej ) > self::MAX_POZYCJI ) {
            return array( 'blad' => 'Za dużo pozycji w jednym zamówieniu (najwyżej ' . self::MAX_POZYCJI . ').' );
        }
        $pozycje = self::RAW === $rodzaj ? self::pliki_raw( $nowe, $korzen ) : self::odbitki( $nowe, $formaty );
        $sa      = array_column( $zachowane, 'sciezka' );
        $pozycje = array_values( array_filter( $pozycje, function ( $p ) use ( $sa ) { return ! isset( $p['sciezka'] ) || ! in_array( $p['sciezka'], $sa, true ); } ) );
        if ( self::RAW === $rodzaj && array() === $pozycje && array() === $zachowane ) {
            return array( 'blad' => 'Wybierz przynajmniej jeden plik RAW.' );
        }
        return array( 'rodzaj' => $rodzaj, 'klient' => $klient, 'email' => $email, 'telefon' => trim( (string) ( $in['telefon'] ?? '' ) ), 'kwota' => $kwota, 'uwagi' => trim( (string) ( $in['uwagi'] ?? '' ) ), 'pozycje' => $pozycje );
    }

    /**
     * Edycja (2.16.0): pozycje, które zostają w zamówieniu — po id pozycji. Odbitce wolno zmienić format (znany
     * albo dotychczasowy) i ilość; plik RAW zostaje, jaki był. Cudze id, powtórka i pozycja nie tego rodzaju odpadają.
     *
     * @param array $wej        lista z okna; pozycja istniejąca ma `item`
     * @param array $istniejace id pozycji → array{nazwa: string, format?: string, sciezka?: string}
     * @return array<int, array> id pozycji → pozycja w kształcie z odbitki() / pliki_raw()
     */
    public static function zachowane( array $wej, array $istniejace, $rodzaj, array $formaty ) {
        $out = array();
        foreach ( $wej as $p ) {
            $id    = is_array( $p ) && is_scalar( $p['item'] ?? null ) ? (int) $p['item'] : 0;
            $stara = $istniejace[ $id ] ?? null;
            if ( ! is_array( $stara ) || isset( $out[ $id ] ) || ( self::RAW === $rodzaj ) !== isset( $stara['sciezka'] ) ) {
                continue;
            }
            if ( self::RAW === $rodzaj ) {
                $out[ $id ] = array( 'nazwa' => (string) $stara['nazwa'], 'plik' => substr( (string) strrchr( '/' . $stara['sciezka'], '/' ), 1 ), 'sciezka' => (string) $stara['sciezka'] );
                continue;
            }
            $format = is_string( $p['format'] ?? null ) ? $p['format'] : '';
            if ( in_array( $format, $formaty, true ) || ( '' !== $format && $format === ( $stara['format'] ?? '' ) ) ) {
                $out[ $id ] = array( 'nazwa' => (string) $stara['nazwa'], 'plik' => (string) $stara['nazwa'], 'format' => $format, 'ile' => max( 1, min( 999, (int) ( $p['qty'] ?? 1 ) ) ) );
            }
        }
        return $out;
    }

    /** Edycja: zwykłe ↔ prywatne wolno; RAW zostaje RAW, a odbitki nie stają się RAW (inne pozycje, wydany dostęp). '' = nie wolno. */
    public static function rodzaj_po_edycji( $stary, $nowy ) {
        $nowy = self::rodzaj( $nowy );
        return ( self::RAW === self::rodzaj( $stary ) ) === ( self::RAW === $nowy ) ? $nowy : '';
    }

    /** Kwota z pola („12,50”, puste = 0); null = nie jest kwotą albo poza 0…KWOTA_MAX. */
    private static function kwota( $raw ) {
        $tekst = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $raw ) );
        if ( '' === $tekst ) {
            return 0.0;
        }
        if ( 1 !== preg_match( '/^\d{1,7}(\.\d{1,2})?$/', $tekst ) || (float) $tekst > self::KWOTA_MAX ) {
            return null;
        }
        return (float) $tekst;
    }

    /** Odbitki: zdjęcie + znany format + ilość 1–999; pozycje niepełne odpadają (jak do 2.14.2). */
    private static function odbitki( array $wej, array $formaty ) {
        $out = array();
        foreach ( $wej as $p ) {
            $plik   = is_array( $p ) ? (string) ( $p['file'] ?? '' ) : '';
            $format = is_array( $p ) ? (string) ( $p['format'] ?? '' ) : '';
            if ( ! self::plik_pasuje( $plik, self::ZWYKLE ) || ! in_array( $format, $formaty, true ) ) {
                continue;
            }
            $out[] = array( 'nazwa' => FotoZlecenia_QNAP_Client::strip_ext( $plik ), 'plik' => $plik, 'format' => $format, 'ile' => max( 1, min( 999, (int) ( $p['qty'] ?? 1 ) ) ) );
        }
        return $out;
    }

    /** Pliki RAW: nazwa pliku RAW + folder w `$korzen` → pełna ścieżka; powtórzony plik raz. */
    private static function pliki_raw( array $wej, $korzen ) {
        $out = array();
        foreach ( $wej as $p ) {
            $plik   = is_array( $p ) ? (string) ( $p['file'] ?? '' ) : '';
            $folder = is_array( $p ) ? self::w_folderze( $p['dir'] ?? '', $korzen ) : '';
            if ( '' === $folder || ! self::plik_pasuje( $plik, self::RAW ) ) {
                continue;
            }
            $out[ $folder . '/' . $plik ] = array( 'nazwa' => FotoZlecenia_QNAP_Client::strip_ext( $plik ), 'plik' => $plik, 'sciezka' => $folder . '/' . $plik );
        }
        return array_values( $out );
    }

    /** „Jan Maria Kowalski” → imię i nazwisko; jedno słowo = nazwisko (trafia do nazwy folderu klienta na NAS-ie). */
    public static function imie_nazwisko( $klient ) {
        $slowa    = preg_split( '/\s+/u', trim( (string) $klient ), -1, PREG_SPLIT_NO_EMPTY );
        $nazwisko = (string) array_pop( $slowa );
        return array( implode( ' ', $slowa ), $nazwisko );
    }

    /**
     * Akcja zamówienia WooCommerce, która wydaje pliki klientowi ('' = nie ma czym wydać). RAW-y wydaje wyłącznie
     * FotoDostęp znający plik wskazany przy pozycji (0.3.6): Photo Access i starszy FotoDostęp szukają pliku po nazwie
     * — klient dostałby JPG o tej samej nazwie zamiast RAW-u.
     *
     * @param bool $fotodostep zarejestrowana akcja `fotodostep_force_grant`
     * @param bool $stara      zarejestrowana akcja `ada_force_reprocess` (Photo Access albo FotoDostęp)
     * @param bool $zna_plik   FotoDostęp obsługuje plik wskazany przy pozycji
     */
    public static function akcja_wydania( $rodzaj, $fotodostep, $stara, $zna_plik ) {
        if ( self::RAW === $rodzaj ) {
            return $fotodostep && $zna_plik ? 'fotodostep_force_grant' : '';
        }
        return $stara ? 'ada_force_reprocess' : '';
    }

    /**
     * Wynik wydania plików do pokazania w panelu — ze STANU zamówienia po akcji (znacznik „dostęp przyznany”) i z
     * notatek, które akcja zostawiła, nie z samego faktu jej odpalenia.
     *
     * @param bool     $przyznany znacznik `_ada_access_granted` po akcji
     * @param string[] $notatki   notatki zamówienia dopisane przez akcję, od najstarszej
     * @return array{ok: bool, opis: string}
     */
    public static function opis_wydania( $przyznany, array $notatki ) {
        $opis = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( implode( ' ', $notatki ) ) ) );
        if ( '' === $opis ) {
            $opis = $przyznany ? 'Dostęp nadany.' : 'Dostęp nie został nadany: wtyczka wydająca pliki nie zostawiła śladu przy zamówieniu (wymaga uprawnienia do edycji zamówień WooCommerce).';
        }
        return array( 'ok' => (bool) $przyznany, 'opis' => $opis );
    }

    /**
     * Stan nadawania dostępu w tle — z zapisu przy zamówieniu i z zegara. „W toku” dłużej niż WYDANIE_LIMIT to błąd:
     * proces na serwerze padł, a przycisk 🔓 musi znów działać.
     *
     * @param mixed $zapis metadana META_WYDANIA
     * @return array{stan: string, opis: string} stan: '' | 'w_toku' | 'gotowe' | 'blad'
     */
    public static function stan_wydania( $zapis, $teraz ) {
        $stan = is_array( $zapis ) && is_string( $zapis['stan'] ?? null ) ? $zapis['stan'] : '';
        if ( ! isset( self::ZNACZKI_WYDANIA[ $stan ] ) ) {
            return array( 'stan' => '', 'opis' => '' );
        }
        if ( 'w_toku' === $stan && (int) $teraz - (int) ( $zapis['od'] ?? 0 ) > self::WYDANIE_LIMIT ) {
            return array( 'stan' => 'blad', 'opis' => 'Nadawanie dostępu nie dokończyło się (przerwane na serwerze). Użyj 🔓, żeby nadać dostęp jeszcze raz.' );
        }
        return array( 'stan' => $stan, 'opis' => is_string( $zapis['opis'] ?? null ) ? $zapis['opis'] : '' );
    }

    /**
     * Miejsce na znaczek nadawania dostępu przy zamówieniu na liście (skrypt listy wpisuje tu wynik na żywo).
     * 2.21.0: znaczek zostaje także po udanym nadaniu — z napisem śladu (FotoZlecenia_Wydanie::slad: kiedy wyszedł mail).
     * @param array{stan: string, opis: string, tekst?: string, mail?: string} $stan wynik stan_wydania() albo śladu
     */
    public static function znaczek_wydania( array $stan, $order_id ) {
        $html = '<span class="fz-wydanie-slot" data-order="' . (int) $order_id . '">';
        if ( isset( self::ZNACZKI_WYDANIA[ $stan['stan'] ] ) ) {
            $mail  = in_array( $stan['mail'] ?? '', array( 'jest', 'brak' ), true ) ? ' data-fz-mail="' . $stan['mail'] . '"' : '';
            $tekst = is_string( $stan['tekst'] ?? null ) ? $stan['tekst'] : self::ZNACZKI_WYDANIA[ $stan['stan'] ];
            $html .= '<span class="fz-wydanie" data-fz-wydanie="' . $stan['stan'] . '"' . $mail . ' title="' . htmlspecialchars( $stan['opis'], ENT_QUOTES, 'UTF-8' ) . '">' . htmlspecialchars( $tekst, ENT_QUOTES, 'UTF-8' ) . '</span>';
        }
        return $html . '</span>';
    }

    /** Lista dozwolonych folderów FotoDostępu (filtr `fotodostep_woo_file_roots`) z dopisanym folderem RAW-ów. */
    public static function dopisz_korzen( $roots, $korzen ) {
        $roots  = is_array( $roots ) ? array_values( $roots ) : array();
        $korzen = self::sciezka( $korzen );
        if ( '' !== $korzen && ! in_array( $korzen, $roots, true ) ) {
            $roots[] = $korzen;
        }
        return $roots;
    }

    /** „Folder plików RAW” z ustawień (2.17.0: `FotoZlecenia_Sciezki`); '' = RAW-y leżą w magazynie zdjęć. */
    public static function folder_raw() {
        return FotoZlecenia_Sciezki::raw();
    }

    /** Folder startowy przeglądarki NAS-a dla rodzaju zamówienia — z ustawień tej strony. */
    public static function korzen_z_ustawien( $rodzaj ) {
        return self::korzen( $rodzaj, FotoZlecenia_Folder_Builder::source_root(), self::folder_raw() );
    }

    /** Filtr `fotodostep_woo_file_roots`: FotoDostęp wyda plik wskazany przy pozycji także z folderu RAW-ów. */
    public static function korzenie_fotodostepu( $roots ) {
        return self::dopisz_korzen( $roots, self::korzen_z_ustawien( self::RAW ) );
    }

    /** Znaczek rodzaju przy kliencie na liście zamówień ('' dla zwykłego i dla zamówień ze sklepu). */
    public static function znaczek( $rodzaj ) {
        if ( ! is_string( $rodzaj ) || ! isset( self::ZNACZKI[ $rodzaj ] ) ) {
            return '';
        }
        list( $tekst, $opis ) = self::ZNACZKI[ $rodzaj ];
        return '<span class="pjo-manual-badge pjo-rodzaj-' . $rodzaj . '" data-fz-rodzaj="' . $rodzaj . '" title="' . htmlspecialchars( $opis, ENT_QUOTES, 'UTF-8' ) . '">' . htmlspecialchars( $tekst, ENT_QUOTES, 'UTF-8' ) . '</span>';
    }
}
