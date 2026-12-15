<?php
/**
 * Kwitek jako osobna pozycja w menu (2.23.0): zakładki „Ustawienia” i „Raport księgowy”, podświetlenie pozycji
 * „Kwitek” na obu ekranach, a w FotoZleceniach nie ma już ani raportu, ani zakładki Kwitka.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-fotopanel.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-kwitek-strona.php';

t_assert( 'zakładki Kwitka: Ustawienia, potem Raport księgowy', array_values( FotoZlecenia_Kwitek_Strona::ZAKLADKI ), array( 'Ustawienia', 'Raport księgowy' ) );
t_assert( 'pozycja „Kwitek” w menu = ekran ustawień', array_key_first( FotoZlecenia_Kwitek_Strona::ZAKLADKI ), FotoZlecenia_Kwitek_Strona::SLUG );
t_assert( 'raport zostaje pod starym adresem (link z Przeglądu, zakładki w przeglądarce)', FotoZlecenia_Kwitek_Strona::RAPORT, 'fotozlecenia-accounting-report' );
t_assert( 'adres Kwitka zaczyna się od „fotozlecenia” (style i skrypty ładują się po fragmencie adresu)', 0 === strpos( FotoZlecenia_Kwitek_Strona::SLUG, 'fotozlecenia' ), true );

t_assert( 'na raporcie podświetlona pozycja „Kwitek”', FotoZlecenia_Kwitek_Strona::podswietl( 'fotozlecenia-accounting-report', 'fotopanel-fotozlecenia' ), FotoZlecenia_Kwitek_Strona::SLUG );
t_assert( 'na ustawieniach Kwitka podświetlona pozycja „Kwitek”', FotoZlecenia_Kwitek_Strona::podswietl( FotoZlecenia_Kwitek_Strona::SLUG, null ), FotoZlecenia_Kwitek_Strona::SLUG );
t_assert( 'error: obcy ekran — podświetlenie bez zmian', FotoZlecenia_Kwitek_Strona::podswietl( 'fotozlecenia-orders', 'fotopanel-fotozlecenia' ), 'fotopanel-fotozlecenia' );

t_assert( 'zakładka aktywna: raport', FotoZlecenia_Kwitek_Strona::aktywna( 'fotozlecenia-accounting-report' ), 'fotozlecenia-accounting-report' );
t_assert( 'error: zakładka aktywna na obcym ekranie = żadna', FotoZlecenia_Kwitek_Strona::aktywna( 'fotozlecenia-settings' ), '' );

// 2.23.1: „Kwitek” nad FotoDostępem — moduły Foto stoją w menu obok siebie.
$menu   = array( 'fotopanel', 'fotopanel-zgody', 'fotopanel-nas', 'fotopanel-test', 'fotopanel-fotodostep', 'fotopanel-fotowybor', 'fotopanel-fotozlecenia', 'fotozlecenia-orders' );
$moduly = array( 'fotopanel-fotowybor', 'fotopanel-fotodostep', 'fotopanel-fotozlecenia' );
t_assert( 'menu: „Kwitek” tuż nad pierwszym modułem (FotoDostęp), nie na końcu', FotoZlecenia_Kwitek_Strona::pozycja( $menu, $moduly ), 4 );
t_assert( 'error: bez modułów FotoPanelu (własne menu FotoZleceń) — na końcu', FotoZlecenia_Kwitek_Strona::pozycja( $menu, array() ), null );
t_assert( 'error: moduły spoza tego menu — na końcu', FotoZlecenia_Kwitek_Strona::pozycja( array( 'fotozlecenia', 'fotozlecenia-orders' ), $moduly ), null );

// Atrapa rejestru rdzenia (`FotoPanel\ModuleRegistry`): register() i modules().
$atrapa = static fn ( bool $przyjmij, array $moduly ) => new class( $przyjmij, $moduly ) {
	public function __construct( private bool $przyjmij, private array $moduly ) {}
	public function register( array $m ): bool {
		return $this->przyjmij;
	}
	public function modules(): array {
		return $this->moduly;
	}
};
defined( 'FOTOZLECENIA_VERSION' ) || define( 'FOTOZLECENIA_VERSION', '2.23.1' );
defined( 'FOTOZLECENIA_PLUGIN_FILE' ) || define( 'FOTOZLECENIA_PLUGIN_FILE', '/wp/plugins/fotozlecenia/fotozlecenia.php' );
t_assert( 'error: przed rejestracją w FotoPanelu nie ma stron modułów', FotoZlecenia_FotoPanel::strony_modulow(), array() );
FotoZlecenia_FotoPanel::rejestruj( $atrapa( true, array( 'fotodostep' => array(), 'fotowybor' => array(), 'fotozlecenia' => array() ) ) );
t_assert( 'strony modułów z rejestru rdzenia (adres jak w menu: fotopanel-<id>)', FotoZlecenia_FotoPanel::strony_modulow(), array( 'fotopanel-fotodostep', 'fotopanel-fotowybor', 'fotopanel-fotozlecenia' ) );
FotoZlecenia_FotoPanel::rejestruj( $atrapa( false, array() ) ); // Stan jak bez FotoPanelu — dla następnych plików testów.

t_assert( 'FotoZlecenia: bez zakładki „Raport księgowy”', in_array( 'Raport księgowy', FotoZlecenia_FotoPanel::ZAKLADKI, true ), false );
t_assert( 'FotoZlecenia: raport nie podświetla „FotoZlecenia” (nie jest już ich ekranem)', in_array( FotoZlecenia_Kwitek_Strona::RAPORT, FotoZlecenia_FotoPanel::SCHOWANE, true ), false );
