<?php
/**
 * 2.14.2 — próba ekranów FotoZleceń na stronie bez WooCommerce. Tylko odczyt: renderuje ekrany do bufora jako
 * administrator i wypisuje same liczby (bez nazw klientów, sesji i adresów), ostrzeżenia PHP i błędy.
 *   staging (Woo jest, udajemy jego brak):  wp --skip-plugins=woocommerce eval-file ~/bez-woo-staging.php
 *   wkadrze.eu (Woo nie ma):                wp eval-file ~/bez-woo-staging.php
 * Kod wyjścia 1, gdy którykolwiek ekran rzucił błąd albo ostrzeżenie PHP.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

// Klasy ekranów ładują się tylko przy is_admin() (load_dependencies) — w WP-CLI dociągamy je w tej samej kolejności,
// razem z funkcjami kokpitu, których ekrany używają (submit_button, get_admin_page_title — ten bierze $title).
require_once ABSPATH . 'wp-admin/includes/admin.php';
$GLOBALS['title'] = 'FotoZlecenia'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- próba w WP-CLI, bez kokpitu.
foreach ( array( 'admin/class-admin-menu.php', 'admin/class-accounting-report-page.php', 'admin/class-pjo-settings.php', 'admin/class-pjo-orders-dashboard.php', 'admin/class-fz-galerie-page.php', 'admin/class-fz-lista-galerie.php', 'admin/class-fz-usuwanie.php', 'admin/class-fz-wiadomosci-panel.php', 'admin/class-fz-odpowiedzi-panel.php', 'admin/class-fz-aplikacja-admin.php', 'includes/class-fz-konto.php', 'admin/class-fz-konto-page.php', 'admin/class-fz-archiwum-page.php', 'admin/class-fz-lista-archiwum.php' ) as $fz_plik ) {
	require_once FOTOZLECENIA_PLUGIN_DIR . $fz_plik;
}

$fz_admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $fz_admin[0] ?? 0 ) );
printf(
	"FotoZlecenia %s | WooCommerce: %s | zamówienia z galerii (kontrakt FotoWyboru): %s | uprawnienie do zamówień: %s\n",
	defined( 'FOTOZLECENIA_VERSION' ) ? FOTOZLECENIA_VERSION : '-',
	class_exists( 'WooCommerce' ) ? 'JEST' : 'brak',
	FotoZlecenia_Galerie::dostepne() ? 'tak' : 'NIE',
	current_user_can( 'fotozlecenia_manage_orders' ) ? 'tak' : 'NIE'
);
if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
	echo "Administrator bez uprawnień FotoZleceń — wtyczka nieaktywowana? Przerywam (ekrany skończyłyby się wp_die).\n";
	exit( 1 );
}

$fz_problemy = 0;

/** Renderuje jeden ekran; zwraca HTML albo null przy błędzie. Ostrzeżenia PHP liczone jako problem. */
$fz_ekran = static function ( $nazwa, callable $render ) use ( &$fz_problemy ) {
	$ostrzezenia = array();
	set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- próba, tylko odczyt.
		static function ( $nr, $tekst, $plik, $linia ) use ( &$ostrzezenia ) {
			$ostrzezenia[] = basename( (string) $plik ) . ':' . $linia . ' ' . $tekst;
			return true;
		}
	);
	ob_start();
	$blad = '';
	try {
		$render();
	} catch ( Throwable $e ) {
		$blad = get_class( $e ) . ': ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
	}
	$html = (string) ob_get_clean();
	restore_error_handler();
	$fz_problemy += ( '' === $blad ? 0 : 1 ) + count( $ostrzezenia );
	printf( "%-22s %s  %6d B\n", $nazwa, '' === $blad ? 'OK ' : 'BŁĄD', strlen( $html ) );
	foreach ( array_merge( '' === $blad ? array() : array( $blad ), array_slice( array_unique( $ostrzezenia ), 0, 5 ) ) as $linia ) {
		echo "    ! {$linia}\n";
	}
	return '' === $blad ? $html : null;
};

$_GET    = array( 'date_from' => '2020-01-01', 'date_to' => gmdate( 'Y-m-d' ) ); // cały okres — domyślnie lista ma bieżący miesiąc.
$fz_html = $fz_ekran( 'Zamówienia', static fn () => FotoZlecenia_Orders_Dashboard::get_instance()->render_page() );
$_GET    = array();
if ( null !== $fz_html ) {
	printf(
		"    od 2020: wiersze z galerii %d, z archiwum %d (kontrakt FotoWyboru: %s) | pozycje filtra statusu: %s\n",
		substr_count( $fz_html, 'data-fz-galeria-wiersz' ),
		substr_count( $fz_html, 'data-fz-archiwum-wiersz' ),
		is_wp_error( $fz_g = FotoZlecenia_Galerie::zamowienia( array( 'limit' => 1000 ) ) ) ? 'BŁĄD' : count( $fz_g ),
		preg_match( '/<select[^>]*name="status"[^>]*>(.*?)<\/select>/s', $fz_html, $m ) ? (string) preg_match_all( '/<option/', $m[1] ) : 'brak filtra'
	);
}
$fz_ekran( 'Raport księgowy', static fn () => FotoZlecenia_Accounting_Report_Page::get_instance()->render() );
$fz_rok = $fz_ekran(
	'Raport — dane roku',
	static function () {
		$z = FotoZlecenia_Accounting_Table_Generator::get_instance()->get_orders( gmdate( 'Y' ) . '-01-01', gmdate( 'Y-m-d' ) );
		printf( 'zamówień w raporcie od 1.01: %d', count( $z ) );
	}
);
echo null === $fz_rok ? '' : "    {$fz_rok}\n";
$fz_ekran( 'Ustawienia', static fn () => FotoZlecenia_Settings::get_instance()->render_page() );
$fz_ekran( 'Archiwum', static fn () => FotoZlecenia_Archiwum_Page::get_instance()->render() );
$fz_ekran( 'Konto klienta', static fn () => FotoZlecenia_Konto_Page::render() );
$fz_ekran( 'Aplikacja', static fn () => FotoZlecenia_Aplikacja_Admin::render() );
$fz_glowna = $fz_ekran( 'Start FotoZleceń', static fn () => FotoZlecenia_Admin_Menu::get_instance()->render_main_page() );
if ( null !== $fz_glowna ) {
	printf( "    status „bez WooCommerce”: %s\n", str_contains( $fz_glowna, 'Zamówienia z galerii FotoWyboru (bez WooCommerce)' ) ? 'tak' : 'NIE' );
}
$fz_komunikat = $fz_ekran( 'Komunikat o Woo', static fn () => FotoZlecenia_Plugin::get_instance()->woocommerce_missing_notice() );
if ( null !== $fz_komunikat ) {
	printf( "    czerwony komunikat „potrzebują WooCommerce”: %s\n", '' === trim( $fz_komunikat ) ? 'nie ma (dobrze)' : 'JEST' );
}

$fz_reply = preg_grep( '/^Reply-To: /', FotoZlecenia_Wiadomosci::naglowki( get_option( FotoZlecenia_Odpowiedzi::OPCJA, array() ) ) );
printf( "Reply-To wiadomości do klienta: %s\n", array() === $fz_reply ? 'brak (konto Gmail w „Odpowiedziach klientów” nieustawione)' : '@' . substr( (string) strrchr( (string) reset( $fz_reply ), '@' ), 1 ) );

$fz_nas = $fz_ekran(
	'NAS (druk)',
	static function () {
		$q    = new FotoZlecenia_QNAP_Client();
		$root = FotoZlecenia_Galerie_Druk::print_root();
		if ( ! $q->login() ) {
			echo 'logowanie do NAS-a NIEUDANE';
			return;
		}
		printf( 'logowanie OK | folder druku %s: %s', $root, $q->folder_exists( $root ) ? 'jest' : 'nie ma (powstanie przy pierwszej paczce)' );
		$q->logout();
	}
);
echo null === $fz_nas ? '' : "    {$fz_nas}\n";

printf( "problemów (błędy + ostrzeżenia PHP): %d\n", $fz_problemy );
exit( $fz_problemy > 0 ? 1 : 0 );
