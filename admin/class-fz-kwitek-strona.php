<?php
/**
 * Kwitek jako osobna pozycja w menu (2.23.0). Kwitek to osobna aplikacja (dokumenty sprzedaży i księgowość), nie część
 * realizacji zamówień — dlatego stoi obok FotoDostępu, FotoWyboru i FotoZleceń, z zakładkami „Ustawienia” (połączenie,
 * faktura w kasie, stan) i „Raport księgowy”. Bez FotoPanelu (i dla kierownika sklepu) — pozycja w menu FotoZleceń.
 *
 * Kod Kwitka (kolejka, API, mail z PDF-em) zostaje w FotoZleceniach: dokumenty wystawiają się do ich zamówień.
 * Raport zostaje pod starym adresem i jest schowany w menu — prowadzi do niego zakładka. Chowany dopiero w `admin_head`:
 * usunięty w `admin_menu` traci rodzica przy sprawdzaniu dostępu (jak ekrany FotoZleceń, class-fz-fotopanel.php).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Kwitek_Strona {

    const SLUG     = 'fotozlecenia-kwitek';            // „fotozlecenia” w adresie = style i skrypty wtyczki się ładują.
    const RAPORT   = 'fotozlecenia-accounting-report'; // Stary adres raportu (link z Przeglądu).
    const ZAKLADKI = array( self::SLUG => 'Ustawienia', self::RAPORT => 'Raport księgowy' );
    const CAP      = 'fotozlecenia_manage_settings';
    const ZAPIS    = 'fotozlecenia_kwitek_zapisz';     // Akcja admin-post i nonce formularza ustawień.

    /* ---------------------------------------------------------------- czysta logika */

    /** Zakładka aktywna dla adresu strony; obcy ekran = żadna. */
    public static function aktywna( $strona ) {
        return isset( self::ZAKLADKI[ (string) $strona ] ) ? (string) $strona : '';
    }

    /**
     * Miejsce „Kwitka” w menu (2.23.1): tuż nad pierwszym modułem, żeby FotoDostęp, FotoWybór i FotoZlecenia stały
     * obok siebie. Bez modułów w tym menu (własne menu FotoZleceń) — null, czyli na końcu.
     *
     * @param string[] $slugi  adresy stron w menu rodzica, w kolejności menu
     * @param string[] $moduly adresy stron modułów FotoPanelu
     */
    public static function pozycja( array $slugi, array $moduly ) {
        foreach ( array_values( $slugi ) as $i => $slug ) {
            if ( in_array( $slug, $moduly, true ) ) {
                return $i;
            }
        }
        return null;
    }

    /** Na obu ekranach Kwitka podświetlona jest pozycja „Kwitek”; na innych podświetlenie bez zmian. */
    public static function podswietl( $strona, $submenu_file ) {
        return '' === self::aktywna( $strona ) ? $submenu_file : self::SLUG;
    }

    /* ---------------------------------------------------------------- WordPress */

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 ); // Po modułach rdzenia (10): jest już przed czym stanąć.
        add_action( 'admin_head', array( __CLASS__, 'schowaj_raport' ) );
        add_filter( 'parent_file', array( __CLASS__, 'menu_rodzic' ) );
        add_filter( 'submenu_file', array( __CLASS__, 'menu_pozycja' ) );
        add_action( 'admin_post_' . self::ZAPIS, array( __CLASS__, 'zapisz' ) );
    }

    public static function menu() {
        global $submenu;
        $rodzic  = FotoZlecenia_FotoPanel::rodzic();
        $pozycja = self::pozycja( array_column( $submenu[ $rodzic ] ?? array(), 2 ), FotoZlecenia_FotoPanel::strony_modulow() );
        add_submenu_page( $rodzic, 'Kwitek — Ustawienia', 'Kwitek', self::CAP, self::SLUG, array( __CLASS__, 'render' ), $pozycja );
        add_submenu_page( $rodzic, 'Raport księgowy', 'Raport księgowy', 'fotozlecenia_export_accounting', self::RAPORT, array( FotoZlecenia_Accounting_Report_Page::get_instance(), 'render' ) );
    }

    public static function schowaj_raport() {
        remove_submenu_page( FotoZlecenia_FotoPanel::rodzic(), self::RAPORT );
    }

    private static function strona() {
        global $plugin_page;
        return (string) $plugin_page;
    }

    /** Na schowanym raporcie menu rodzica zostaje rozwinięte… */
    public static function menu_rodzic( $parent_file ) {
        return '' === self::aktywna( self::strona() ) ? $parent_file : FotoZlecenia_FotoPanel::rodzic();
    }

    /** …a podświetlona jest pozycja „Kwitek”. */
    public static function menu_pozycja( $submenu_file ) {
        return self::podswietl( self::strona(), $submenu_file );
    }

    public static function zakladki() {
        $aktywna = self::aktywna( self::strona() );
        echo '<nav class="nav-tab-wrapper" data-fz-kwitek-zakladki style="margin-bottom:12px">';
        foreach ( self::ZAKLADKI as $slug => $nazwa ) {
            $klasa = 'nav-tab' . ( $slug === $aktywna ? ' nav-tab-active' : '' );
            echo '<a class="' . esc_attr( $klasa ) . '" data-fz-zakladka="' . esc_attr( $slug ) . '" href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '">' . esc_html( $nazwa ) . '</a>';
        }
        echo '</nav>';
    }

    public static function render() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        ?>
        <div class="wrap">
            <h1>Kwitek — Ustawienia</h1>
            <?php self::zakladki(); ?>
            <?php if ( ! empty( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- sam komunikat po przekierowaniu. ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Zapisano.', 'fotozlecenia' ); ?></p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr( self::ZAPIS ); ?>">
                <?php wp_nonce_field( self::ZAPIS ); ?>
                <?php FotoZlecenia_Kwitek_Panel::formularz(); ?>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public static function zapisz() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'fotozlecenia' ) );
        }
        check_admin_referer( self::ZAPIS );
        $zapisano = FotoZlecenia_Kwitek_Panel::zapisz();
        wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'updated' => $zapisano ? '1' : '0' ), admin_url( 'admin.php' ) ) );
        exit;
    }
}
