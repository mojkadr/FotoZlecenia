<?php
/**
 * Strona do testu szerokości listy zamówień w prawdziwej przeglądarce BEZ WordPressa i bazy (2.22.1): nagłówek i style
 * wycięte z prawdziwego pliku kokpitu, wiersze złożone prawdziwym kodem (zamówienie ze sklepu i spoza sklepu,
 * zamówienia z galerii, zamówienie z archiwum), układ strony jak w kokpicie WordPressa (menu 160 px po lewej).
 * Dane zmyślone, o długościach jak w prawdziwym sklepie: długi adres e-mail, długa nazwa statusu, komplet znaczków.
 * Uruchomienie:  php tests/e2e/lista-strona.php [katalog z common.min.css, forms.min.css, buttons.min.css] > strona.html
 * Bez katalogu strona dostaje skrót stylów kokpitu (same reguły wpływające na szerokość) — wystarcza do testu;
 * z katalogiem (style skopiowane z WordPressa) służy do porównania skrótu z prawdziwymi stylami.
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once __DIR__ . '/atrapy-wp.php';

function _e( string $tekst, string $domena = '' ): void {
	echo $tekst;
}
function esc_attr_e( string $tekst, string $domena = '' ): void {
	echo esc_attr( $tekst );
}
function selected( $wartosc, $wzor = true, bool $wypisz = true ): string {
	$wynik = (string) $wartosc === (string) $wzor ? ' selected="selected"' : '';
	if ( $wypisz ) {
		echo $wynik;
	}
	return $wynik;
}
function wp_kses_post( $html ): string {
	return (string) $html;
}
function wp_nonce_field( string $akcja, string $nazwa = '_wpnonce', bool $odsylacz = true, bool $wypisz = true ): string {
	return '<input type="hidden" name="' . esc_attr( $nazwa ) . '" value="nonce-testu">';
}
function get_date_from_gmt( string $data, string $format = 'Y-m-d H:i:s' ): string {
	return gmdate( $format, (int) strtotime( $data . ' UTC' ) );
}
function mysql2date( string $format, string $data ): string {
	return gmdate( $format, (int) strtotime( $data . ' UTC' ) );
}
function number_format_i18n( $liczba, int $po_przecinku = 0 ): string {
	return number_format( (float) $liczba, $po_przecinku, ',', ' ' );
}
function get_transient( string $nazwa ) {
	return false;
}
function set_transient( string $nazwa, $wartosc, int $czas = 0 ): bool {
	return true;
}
function wp_trim_words( string $tekst, int $ile = 55 ): string {
	$slowa = preg_split( '/\s+/', trim( $tekst ) );
	return count( $slowa ) > $ile ? implode( ' ', array_slice( $slowa, 0, $ile ) ) . '…' : $tekst;
}

/** Baza bez danych: znaczki liczone z bazy (duble, dokumenty, nowe odpowiedzi) wychodzą puste. */
$GLOBALS['wpdb'] = new class() {
	public $prefix = 'wp_';
	public function get_results( ...$a ) {
		return array();
	}
	public function get_var( ...$a ) {
		return null;
	}
	public function prepare( $sql, ...$a ) {
		return $sql;
	}
};

/** Zamówienie sklepu w zakresie, z którego korzysta wiersz listy. */
final class FZ_Zamowienie_Testowe {
	private $d;
	public function __construct( array $d ) {
		$this->d = $d;
	}
	public function get_id() {
		return $this->d['id'];
	}
	public function get_meta( $klucz ) {
		return $this->d['meta'][ $klucz ] ?? '';
	}
	public function get_status() {
		return $this->d['status'];
	}
	public function get_customer_note() {
		return $this->d['uwagi'];
	}
	public function get_billing_first_name() {
		return $this->d['imie'];
	}
	public function get_billing_last_name() {
		return $this->d['nazwisko'];
	}
	public function get_billing_company() {
		return '';
	}
	public function get_billing_email() {
		return $this->d['email'];
	}
	public function get_billing_phone() {
		return $this->d['telefon'];
	}
	public function get_formatted_order_total() {
		return '<span class="woocommerce-Price-amount amount"><bdi>' . $this->d['kwota'] . '&nbsp;<span class="woocommerce-Price-currencySymbol">zł</span></bdi></span>';
	}
	public function get_date_created() {
		return new class() {
			public function date_i18n( $format ) {
				return gmdate( $format, 1797206400 ); // 2026-12-14
			}
		};
	}
	public function get_edit_order_url() {
		return '#zamowienie';
	}
	public function get_payment_method_title() {
		return $this->d['platnosc'];
	}
}

$repo = dirname( __DIR__, 2 );

// Klasy wtyczki ładują się na żądanie — strona bierze tylko te, których potrzebują wiersze.
$klasy = array();
foreach ( array_merge( glob( $repo . '/includes/class-*.php' ), glob( $repo . '/admin/class-*.php' ) ) as $plik ) {
	if ( 1 === preg_match( '/^(?:final\s+)?class\s+(\w+)/m', (string) file_get_contents( $plik ), $m ) ) {
		$klasy[ $m[1] ] = $plik;
	}
}
spl_autoload_register(
	static function ( string $klasa ) use ( $klasy ): void {
		if ( isset( $klasy[ $klasa ] ) ) {
			require_once $klasy[ $klasa ];
		}
	}
);

/** Fragment prawdziwego pliku kokpitu; brak fragmentu przerywa budowanie strony (test nie przejdzie na atrapie). */
$wytnij = static function ( string $wzor ) use ( $repo ): string {
	if ( 1 !== preg_match( $wzor, (string) file_get_contents( $repo . '/admin/class-pjo-orders-dashboard.php' ), $m ) ) {
		throw new RuntimeException( 'Nie znaleziono fragmentu kokpitu: ' . $wzor );
	}
	return $m[1];
};
$style_listy = $wytnij( '~<style>\s*(\.pjo-dashboard \.title-count.*?)</style>~s' );
$naglowek    = $wytnij( '~(<table class="wp-list-table widefat striped pjo-orders-table">\s*<thead>.*?</thead>)~s' );

$style_kokpitu = '';
foreach ( isset( $argv[1] ) ? array( 'common.min.css', 'forms.min.css', 'buttons.min.css' ) : array() as $css ) {
	$style_kokpitu .= (string) file_get_contents( rtrim( $argv[1], '/\\' ) . '/' . $css );
}
if ( '' === $style_kokpitu ) { // Skrót stylów kokpitu WordPressa: reguły, od których zależy szerokość komórek i kontrolek.
	$style_kokpitu = 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:13px;line-height:1.4em;min-width:600px;color:#3c434a}'
		. '#wpcontent{margin-left:160px;padding-left:20px}.wrap{margin:10px 20px 0 2px}'
		. '.widefat{border-spacing:0;width:100%;clear:both;margin:0;border:1px solid #c3c4c7}.widefat *{word-wrap:break-word}'
		. '.widefat td,.widefat th{padding:8px 10px}.widefat td{vertical-align:top;font-size:13px;line-height:1.5em}.widefat thead th{text-align:left;line-height:1.3em;font-size:14px}'
		. '.wp-core-ui .button{display:inline-block;text-decoration:none;font-size:13px;line-height:2.15384615;min-height:30px;margin:0;padding:0 10px;border:1px solid #2271b1;border-radius:3px;white-space:nowrap;box-sizing:border-box;background:#f6f7f7;color:#2271b1}'
		. '.wp-core-ui .button.button-small{min-height:26px;line-height:2.18181818;padding:0 8px;font-size:11px}'
		. '.wp-core-ui select{font-size:14px;line-height:2;border:1px solid #8c8f94;border-radius:3px;padding:0 24px 0 8px;min-height:30px;max-width:25rem;-webkit-appearance:none;appearance:none}'
		. 'input[type=checkbox]{width:1rem;height:1rem;min-width:1rem;margin:-.25rem .25rem 0 0;box-sizing:border-box}textarea{box-sizing:border-box;font-size:14px;padding:2px 6px}';
}

$zamowienie = static function ( int $id, array $zmiany = array() ): FZ_Zamowienie_Testowe {
	return new FZ_Zamowienie_Testowe(
		array_merge(
			array( 'id' => $id, 'status' => 'processing', 'imie' => 'Aleksandra', 'nazwisko' => 'Nowakowska-Wiśniewska', 'email' => 'aleksandra.nowakowska@poczta-testowa.example', 'telefon' => '+48600100200', 'kwota' => '1 235,00', 'platnosc' => 'Przelew bankowy', 'uwagi' => 'Proszę o fakturę na firmę.', 'meta' => array() ),
			$zmiany
		)
	);
};
$statusy    = array( 'wc-pending' => 'Oczekuje na płatność', 'wc-processing' => 'W trakcie realizacji', 'wc-on-hold' => 'Wstrzymane (oczekuje na płatność)', 'wc-completed' => 'Zrealizowane', 'wc-do-druku' => 'Przekazane do drukarni, czeka na odbiór' );
$meta       = array( 'pack_group' => 'P-0007', 'print_batch' => '26TZ7', 'wants_invoice' => 1, 'customer_note_cached' => 'Proszę o fakturę na firmę.', 'qnap_folder_path' => '/T/_Testy/26TZ7' );
$kokpit     = ( new ReflectionClass( 'FotoZlecenia_Orders_Dashboard' ) )->newInstanceWithoutConstructor();
$wiersz_woo = new ReflectionMethod( 'FotoZlecenia_Orders_Dashboard', 'render_order_row' );
$wiersz_woo->setAccessible( true );
$linia      = array( 'nazwa' => 'Pakiet 10 zdjęć', 'rodzaj' => 'pakiet', 'sztuki' => 1, 'kwota' => 12000, 'dziecko' => '', 'zdjecia' => array(), 'cena_pierwsza' => null, 'cena_kolejna' => null );
$galeria    = static function ( int $id, string $status ) use ( $linia ): array {
	return array( 'id' => $id, 'status' => $status, 'realizacja' => 'paid' === $status ? 'w_realizacji' : '', 'numer' => (string) ( 300 + $id ), 'utworzone' => '2026-12-13 10:00:00', 'oplacone' => 'paid' === $status ? '2026-12-13 12:00:00' : '', 'klient' => 'Zuzanna Nowakowska-Wiśniewska, Franciszek Nowakowski', 'sesja' => 'Przedszkole Testowe — sesja świąteczna 2026', 'kupujacy' => 'Aleksandra Nowakowska-Wiśniewska', 'email' => 'aleksandra.nowakowska@poczta-testowa.example', 'telefon' => '+48600100200', 'kwota' => 12000, 'kasa' => 'fc', 'kasa_ref' => 'TST96COHYDYY', 'kasa_url' => '#kasa', 'czesci' => array(), 'linie' => array( $linia ) );
};
$archiwum   = array( 'id' => 7, 'numer' => '9901', 'utworzone' => '2025-11-20 09:00:00', 'oplacone' => '2025-11-21 09:00:00', 'klient' => 'Aleksandra Nowakowska-Wiśniewska', 'zrodlo' => 'stary sklep', 'email' => 'aleksandra.nowakowska@poczta-testowa.example', 'telefon' => '600100200', 'kwota' => 8500, 'status' => 'completed', 'platnosc' => 'Przelew bankowy', 'faktura' => 1, 'uwagi' => 'Odbiór osobisty w przedszkolu.', 'druk' => '25TZ3', 'pozycje' => '[{"rodzaj":"fee","nazwa":"Odbitka 15×23","sztuki":2,"kwota":8500,"opcje":{"Format":"15×23"}}]' );
?>
<!doctype html>
<html lang="pl"><head><meta charset="utf-8"><title>FotoZlecenia — lista zamówień (test szerokości)</title>
<style><?php echo $style_kokpitu; ?></style>
<style>#adminmenuback{position:fixed;top:0;bottom:0;left:0;width:160px;background:#1d2327}
<?php echo $style_listy; ?></style></head>
<body class="wp-core-ui">
<div id="adminmenuback"></div>
<div id="wpcontent"><div class="wrap pjo-dashboard" id="fz-lista">
<?php
$is_worker = false;
eval( '?>' . $naglowek ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- prawdziwy nagłówek listy z pliku kokpitu, tylko w teście.
echo '<tbody>';
$wiersz_woo->invoke( $kokpit, $zamowienie( 9201 ), false, $statusy, array(), array( 9201 => $meta ), null, '' );
$wiersz_woo->invoke( $kokpit, $zamowienie( 9202, array( 'status' => 'do-druku', 'meta' => array( '_pjo_manual_order' => 'yes' ) ) ), false, $statusy, array( 9202 => array( 'siblings' => array( 9201 ), 'reason' => 'email' ) ), array( 9202 => $meta ), null, '' );
FotoZlecenia_Lista_Galerie::render_wiersz( $galeria( 31, 'paid' ), false, '', '26TZ7' );
// 2.24.0: nieopłacone, a klient zapłacił już za nowe zamówienie — najdłuższy tekst w kolumnie stanu.
FotoZlecenia_Lista_Galerie::render_wiersz( array( 'zastapione' => array( 'numery' => array( '346', '347' ), 'oplacone' => '2026-12-14 09:05:00', 'ta_sama_sesja' => true ) ) + $galeria( 32, 'pending' ), false, '2026-12-14', '' );
FotoZlecenia_Lista_Archiwum::render_wiersz( $archiwum, false );
echo '</tbody></table>';
?>
</div></div>
<?php FotoZlecenia_Wiadomosci_Panel::skrypt(); ?>
</body></html>
