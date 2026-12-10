<?php
/**
 * Foldery na NAS-ie, z których korzystają FotoZlecenia (2.17.0): magazyn zdjęć, folder plików RAW, folder druku.
 *
 * Z FotoPanelem (API v17) ustawia się je w jednym miejscu — FotoPanel → Połączenie z NAS → „Foldery na NAS-ie”:
 * magazyn to „Folder z sesjami” rdzenia, a RAW i druk to pola dopisane tu filtrem `fotopanel_nas_folders`.
 * Bez FotoPanelu zostają w opcji `fotozlecenia_settings_qnap` (Ustawienia → NAS i ścieżki), jak do 2.16.0.
 * Cały kod wtyczki czyta foldery stąd: `magazyn()`, `raw()`, `druk()`.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Sciezki {

    const WLASNE           = 'fotozlecenia_settings_qnap';
    const OPCJA_RAW        = 'fotozlecenia_nas_raw';
    const OPCJA_DRUK       = 'fotozlecenia_nas_druk';
    const PRZENIESIONE     = 'fotozlecenia_sciezki_w_fotopanelu'; // znacznik: wartości przeniesione do FotoPanelu
    const MAGAZYN_DOMYSLNY = '/MójKadr/Sesje';
    const DRUK_DOMYSLNY    = '/MójKadr/Druk';

    /** Pola z opcji własnej → klucze tej klasy. */
    const POLA = array( 'magazyn' => 'source_path', 'raw' => 'raw_path', 'druk' => 'print_build_path' );

    public static function boot() {
        add_filter( 'fotopanel_nas_folders', array( __CLASS__, 'pola_fotopanelu' ) );
        add_action( 'plugins_loaded', array( __CLASS__, 'przenies' ), 20 ); // po wczytaniu FotoPanelu, przed pierwszym odczytem
    }

    /** Czy foldery ustawia się w FotoPanelu (rdzeń z ekranem „Foldery na NAS-ie”, API v17). */
    public static function z_fotopanelu() {
        return function_exists( 'FotoPanel\\Qnap\\folder_fields' ) && function_exists( 'FotoPanel\\Qnap\\sessions_folder' );
    }

    /** Gdzie poprawia się magazyn zdjęć — do komunikatów o niedostępnym magazynie (czysta logika). */
    public static function opis_miejsca( $z_fotopanelu ) {
        return $z_fotopanelu
            ? 'FotoPanel → Połączenie z NAS → „Folder z sesjami”'
            : 'FotoZlecenia → Ustawienia → NAS i ścieżki → „Ścieżka magazynu zdjęć”';
    }

    public static function gdzie_magazyn() {
        return self::opis_miejsca( self::z_fotopanelu() );
    }

    /** Opcja WordPressa z „Folderem z sesjami” rdzenia. */
    private static function opcja_sesji() {
        return defined( 'FotoPanel\\Qnap\\SESSIONS_OPTION' ) ? (string) constant( 'FotoPanel\\Qnap\\SESSIONS_OPTION' ) : 'fotopanel_sessions_folder';
    }

    /**
     * Obowiązujące foldery (czysta logika). `$fotopanel` = null bez FotoPanelu, inaczej wartości z jego ekranu —
     * wtedy opcja własna nie ma głosu: jedno miejsce, jedna wartość.
     *
     * @param mixed      $wlasne    opcja `fotozlecenia_settings_qnap`
     * @param array|null $fotopanel array{source_path: string, raw_path: string, print_build_path: string}
     * @return array{magazyn: string, raw: string, druk: string}
     */
    public static function wybierz( $wlasne, $fotopanel ) {
        $z = is_array( $fotopanel ) ? $fotopanel : ( is_array( $wlasne ) ? $wlasne : array() );
        return array(
            'magazyn' => self::folder( $z['source_path'] ?? '', self::MAGAZYN_DOMYSLNY ),
            'raw'     => is_string( $z['raw_path'] ?? null ) ? $z['raw_path'] : '',
            'druk'    => self::folder( $z['print_build_path'] ?? '', self::DRUK_DOMYSLNY ),
        );
    }

    /** „/folder/podfolder” bez ukośnika na końcu; pusta wartość = domyślna. */
    private static function folder( $wartosc, $domyslna ) {
        $wartosc = is_string( $wartosc ) ? trim( $wartosc, " \t/" ) : '';
        return '' === $wartosc ? $domyslna : '/' . $wartosc;
    }

    /** @return array{magazyn: string, raw: string, druk: string} */
    public static function odczyt() {
        $fp = null;
        if ( self::z_fotopanelu() ) {
            $fp = array(
                'source_path'      => (string) \FotoPanel\Qnap\sessions_folder(),
                'raw_path'         => (string) get_option( self::OPCJA_RAW, '' ),
                'print_build_path' => (string) get_option( self::OPCJA_DRUK, '' ),
            );
        }
        return self::wybierz( get_option( self::WLASNE, array() ), $fp );
    }

    /** Magazyn zdjęć: tu budowniczy szuka plików po nazwie, także w podfolderach. */
    public static function magazyn() {
        return self::odczyt()['magazyn'];
    }

    /** Folder plików RAW; '' = pliki RAW leżą w magazynie zdjęć. */
    public static function raw() {
        return self::odczyt()['raw'];
    }

    /** Folder, w którym powstają foldery paczek druku. */
    public static function druk() {
        return self::odczyt()['druk'];
    }

    /**
     * Zapis folderów tam, skąd są czytane (FotoPanel albo opcja własna). Zmienia tylko podane klucze
     * (`magazyn`, `raw`, `druk`); pusta wartość = powrót do domyślnej.
     *
     * @param array<string, string> $nowe
     */
    public static function ustaw( array $nowe ) {
        $nowe = array_intersect_key( $nowe, self::POLA );
        if ( self::z_fotopanelu() ) {
            $opcje = array( 'magazyn' => self::opcja_sesji(), 'raw' => self::OPCJA_RAW, 'druk' => self::OPCJA_DRUK );
            foreach ( $nowe as $klucz => $wartosc ) {
                self::zapisz_opcje( $opcje[ $klucz ], (string) $wartosc );
            }
            return;
        }
        $wlasne = get_option( self::WLASNE, array() );
        $wlasne = is_array( $wlasne ) ? $wlasne : array();
        foreach ( $nowe as $klucz => $wartosc ) {
            $wlasne[ self::POLA[ $klucz ] ] = (string) $wartosc;
        }
        update_option( self::WLASNE, $wlasne );
    }

    private static function zapisz_opcje( $opcja, $wartosc ) {
        if ( '' === $wartosc ) {
            delete_option( $opcja );
            return;
        }
        update_option( $opcja, $wartosc, true );
    }

    /**
     * Co przepisać do FotoPanelu przy pierwszym spotkaniu (czysta logika): folder sesji tylko wtedy, gdy rdzeń go
     * nie ma; RAW i druk tylko wtedy, gdy ich opcji jeszcze nie ma. Niczego, co ktoś już ustawił, nie nadpisuje.
     * Wartości równej domyślnej nie przenosi: nową instalację aktywacja wypełnia folderami `/MójKadr/...`, a te i tak
     * obowiązują przy pustym polu — wpisane do FotoPanelu u innego fotografa pokazywałyby cudzy folder.
     *
     * @param mixed                      $wlasne opcja `fotozlecenia_settings_qnap`
     * @param array<string, string|bool> $obecne `magazyn`, `raw`, `druk`: wartość opcji albo false, gdy jej nie ma
     * @return array<string, string> klucz → wartość do zapisania
     */
    public static function plan_przeniesienia( $wlasne, array $obecne ) {
        $wlasne   = is_array( $wlasne ) ? $wlasne : array();
        $domyslne = array( 'magazyn' => self::MAGAZYN_DOMYSLNY, 'raw' => '', 'druk' => self::DRUK_DOMYSLNY );
        $plan     = array();
        foreach ( self::POLA as $klucz => $pole ) {
            $stara = is_string( $wlasne[ $pole ] ?? null ) ? trim( $wlasne[ $pole ], " \t/" ) : '';
            $jest  = $obecne[ $klucz ] ?? false;
            $wolne = 'magazyn' === $klucz ? ( false === $jest || '' === trim( (string) $jest ) ) : false === $jest;
            if ( '' !== $stara && $wolne && '/' . $stara !== $domyslne[ $klucz ] ) {
                $plan[ $klucz ] = '/' . $stara;
            }
        }
        return $plan;
    }

    /** Jednorazowo, gdy FotoPanel jest (także włączony później): dotychczasowe foldery FotoZleceń trafiają na jego ekran. */
    public static function przenies() {
        if ( ! self::z_fotopanelu() || get_option( self::PRZENIESIONE ) ) {
            return;
        }
        $plan = self::plan_przeniesienia( get_option( self::WLASNE, array() ), array(
            'magazyn' => get_option( self::opcja_sesji() ),
            'raw'     => get_option( self::OPCJA_RAW ),
            'druk'    => get_option( self::OPCJA_DRUK ),
        ) );
        self::ustaw( $plan );
        update_option( self::PRZENIESIONE, gmdate( 'Y-m-d' ), true );
    }

    /**
     * Filtr `fotopanel_nas_folders`: pola FotoZleceń na ekranie „Foldery na NAS-ie” rdzenia.
     *
     * @param mixed $pola
     * @return array<string, array<string, mixed>>
     */
    public static function pola_fotopanelu( $pola ) {
        $pola = is_array( $pola ) ? $pola : array();
        if ( isset( $pola['sessions'] ) && is_array( $pola['sessions'] ) ) {
            $pola['sessions']['help'] = trim( ( $pola['sessions']['help'] ?? '' ) . ' FotoZlecenia szukają tu zdjęć do druku — po nazwie, także w podfolderach.' );
        }
        $pola['fz_raw']  = array(
            'label'   => 'Folder plików RAW',
            'help'    => 'Stąd wybiera się pliki w zamówieniu „Pliki RAW” (FotoZlecenia → Zamówienia → Dodaj zamówienie spoza sklepu). Puste = pliki RAW leżą w folderze z sesjami.',
            'option'  => self::OPCJA_RAW,
            'default' => '',
            'write'   => false,
        );
        $pola['fz_druk'] = array(
            'label'   => 'Folder druku',
            'help'    => 'Tu FotoZlecenia zakładają folder każdej paczki druku (numer paczki / typ / rozmiar) i kopiują do niego pliki pod nazwami dla laboratorium. Konto serwisowe musi móc tu zapisywać.',
            'option'  => self::OPCJA_DRUK,
            'default' => self::DRUK_DOMYSLNY,
            'write'   => true,
        );
        return $pola;
    }
}
