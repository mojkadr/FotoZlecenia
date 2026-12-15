<?php
/**
 * Szablony wiadomości do klienta i okno wiadomości po prawej stronie rozwiniętego wiersza (2.22.0): czyszczenie
 * wierszy z formularza ustawień, formularz zakładki, lista wyboru w oknie wiadomości, dwie części rozwiniętego wiersza
 * i spójność zakładek ustawień (zakładka bez zapisu albo bez formularza psuje się po cichu).
 * Zachowanie w przeglądarce (szablon wskakuje do pola, układ na szerokim i wąskim ekranie): tests/e2e/lokalnie.e2e.js.
 */

declare(strict_types=1);

if ( ! function_exists( '__' ) ) {
	function __( string $t, string $d = '' ): string { return $t; }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $n, mixed $d = false ): mixed { return $GLOBALS['fz_opcje'][ $n ] ?? $d; } // Jak tests/stubs/sklep.php: opcje w pamięci.
}
foreach ( array( 'esc_html', 'esc_attr', 'esc_textarea', 'esc_html__', 'esc_attr__', 'esc_url' ) as $fz_atrapa ) {
	if ( ! function_exists( $fz_atrapa ) ) {
		eval( 'function ' . $fz_atrapa . '( $t, $d = "" ): string { return htmlspecialchars( (string) $t, ENT_QUOTES, "UTF-8" ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- atrapy funkcji WordPressa w teście.
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $s = '' ): string { return '/wp-admin/' . $s; }
}
require_once dirname( __DIR__ ) . '/includes/class-fz-wiadomosci.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-szablony.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-szablony-panel.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-wiadomosci-panel.php';

$S = 'FotoZlecenia_Szablony';

/* --- wiersze z formularza ustawień → lista do zapisu */
$odbior = array( 'nazwa' => '  Zdjęcia do   odbioru ', 'tresc' => "Dzień dobry,\r\nzdjęcia czekają w przedszkolu.\r\n\r\nPozdrawiam  " );
t_assert(
	'szablon z formularza: nazwa w jednej linii bez zbędnych odstępów, treść przycięta, końce linii jak w wiadomości',
	$S::oczysc( array( $odbior ) ),
	array( array( 'nazwa' => 'Zdjęcia do odbioru', 'tresc' => "Dzień dobry,\nzdjęcia czekają w przedszkolu.\n\nPozdrawiam" ) )
);
t_assert(
	'kolejność szablonów zostaje jak w formularzu, także gdy numery wierszy mają dziury',
	array_column( $S::oczysc( array( 5 => array( 'nazwa' => 'B', 'tresc' => 'b' ), 2 => array( 'nazwa' => 'A', 'tresc' => 'a' ) ) ), 'nazwa' ),
	array( 'B', 'A' )
);
t_assert( 'error: wiersz zaznaczony „usuń” odpada, reszta zostaje', array_column( $S::oczysc( array( array( 'nazwa' => 'A', 'tresc' => 'a', 'usun' => '1' ), array( 'nazwa' => 'B', 'tresc' => 'b' ) ) ), 'nazwa' ), array( 'B' ) );
t_assert( 'error: wiersz bez treści (pusty „nowy szablon”, sama nazwa, same odstępy) nie jest szablonem', $S::oczysc( array( array( 'nazwa' => '', 'tresc' => '' ), array( 'nazwa' => 'Sama nazwa', 'tresc' => " \r\n " ) ) ), array() );
t_assert( 'error: to nie formularz (napis, null) albo wiersz nie jest tablicą → pusta lista, bez błędu', array( $S::oczysc( 'x' ), $S::oczysc( null ), $S::oczysc( array( 'x', 7, array( 'tresc' => array( 'a' ) ) ) ) ), array( array(), array(), array() ) );
t_assert( 'szablon bez nazwy dostaje nazwę z pierwszej linii treści', $S::oczysc( array( array( 'nazwa' => ' ', 'tresc' => "Przypomnienie o wpłacie\nDzień dobry…" ) ) )[0]['nazwa'], 'Przypomnienie o wpłacie' );
t_assert( 'error: długa pierwsza linia jako nazwa jest ucinana z wielokropkiem', $S::oczysc( array( array( 'tresc' => str_repeat( 'ą', 50 ) ) ) )[0]['nazwa'], str_repeat( 'ą', 40 ) . '…' );
t_assert( 'error: za długa nazwa przycięta do limitu (liczone w znakach, nie bajtach)', mb_strlen( $S::oczysc( array( array( 'nazwa' => str_repeat( 'ż', 200 ), 'tresc' => 'a' ) ) )[0]['nazwa'] ), $S::MAX_NAZWA );
t_assert( 'error: treść dłuższa niż limit wiadomości przycięta do limitu — szablon da się potem wysłać', mb_strlen( $S::oczysc( array( array( 'nazwa' => 'A', 'tresc' => str_repeat( 'ć', FotoZlecenia_Wiadomosci::MAX + 50 ) ) ) )[0]['tresc'] ), FotoZlecenia_Wiadomosci::MAX );
$duzo = array_map( static fn ( int $i ): array => array( 'nazwa' => 'S' . $i, 'tresc' => 't' . $i ), range( 1, $S::MAX_ILE + 5 ) );
t_assert( 'error: ponad limit liczby szablonów — zostaje pierwszych ' . $S::MAX_ILE, array( count( $S::oczysc( $duzo ) ), $S::oczysc( $duzo )[ $S::MAX_ILE - 1 ]['nazwa'] ), array( $S::MAX_ILE, 'S' . $S::MAX_ILE ) );
$raz = $S::oczysc( array( $odbior, array( 'tresc' => str_repeat( 'ą', 50 ) ) ) );
t_assert( 'odczyt zapisu czyści tak samo jak zapis: drugi przebieg niczego nie zmienia', $S::oczysc( $raz ), $raz );
t_assert( 'error: brak zapisu w bazie → pusta lista', $S::lista(), array() );

/* --- formularz zakładki „Szablony wiadomości” */
$formularz = static function ( array $szablony ): string {
	ob_start();
	FotoZlecenia_Szablony_Panel::pola( $szablony );
	return (string) ob_get_clean();
};
$html = $formularz( array( array( 'nazwa' => 'Odbiór "A"', 'tresc' => "Linia 1\n</textarea><b>x</b>" ) ) );
preg_match_all( '/name="(fz_szablony\[[^"]+)"/', $html, $pola );
t_assert( 'formularz: zapisany szablon (nazwa, treść, „usuń”) i pusty wiersz na nowy (bez „usuń”)', $pola[1], array( 'fz_szablony[0][nazwa]', 'fz_szablony[0][tresc]', 'fz_szablony[0][usun]', 'fz_szablony[1][nazwa]', 'fz_szablony[1][tresc]' ) );
t_assert( 'error: treść i nazwa ze znakami HTML nie rozbijają formularza', array( substr_count( $html, '<b>' ), substr_count( $html, '</textarea>' ), false !== strpos( $html, 'value="Odbi&oacute;r &quot;A&quot;"' ) || false !== strpos( $html, 'value="Odbiór &quot;A&quot;"' ) ), array( 0, 2, true ) );
t_assert( 'formularz bez szablonów: sam pusty wiersz na nowy', array( substr_count( $formularz( array() ), 'data-fz-szablon="nowy"' ), substr_count( $formularz( array() ), '[usun]' ) ), array( 1, 0 ) );
$pelny = $formularz( $S::oczysc( $duzo ) );
t_assert( 'error: przy komplecie szablonów nie ma pustego wiersza, jest informacja o limicie', array( substr_count( $pelny, 'data-fz-szablon="nowy"' ), false !== strpos( $pelny, 'więcej się nie zmieści' ) ), array( 0, true ) );
$przycisk = '<button type="button" class="button" data-fz-szablon-dodaj>';
t_assert( 'formularz: przycisk „+ Dodaj kolejny szablon” ze skryptem; skrypt zna limit liczby szablonów (2.22.1)', array( substr_count( $html, $przycisk ), substr_count( $html, '<script>' ), substr_count( $html, 'data-fz-szablony-max="' . $S::MAX_ILE . '"' ) ), array( 1, 1, 1 ) );
t_assert( 'error: przy komplecie szablonów nie ma przycisku dodawania ani jego skryptu', array( substr_count( $pelny, $przycisk ), substr_count( $pelny, '<script>' ) ), array( 0, 0 ) );

/* --- zapis zakładki: WordPress podaje pola formularza z ukośnikami przed cudzysłowami, apostrofami i ukośnikami */
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( mixed $v ): mixed { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $n, mixed $v, mixed $autoload = null ): bool { $GLOBALS['fz_opcje'][ $n ] = $v; return true; }
}
$trudna = 'Cena "za komplet" to 50 zł, rodzeństwo ' . chr( 39 ) . 'razem' . chr( 39 ) . ' — folder C:' . chr( 92 ) . 'zdjęcia';
$_POST['fz_szablony'] = array(
	array( 'nazwa' => addslashes( 'Odbiór "A"' ), 'tresc' => addslashes( $trudna ) ),
	array( 'nazwa' => 'Do usunięcia', 'tresc' => 'x', 'usun' => '1' ),
);
t_assert( 'zapis zakładki zwraca powodzenie', FotoZlecenia_Szablony_Panel::zapisz(), true );
t_assert(
	'error: treść z cudzysłowem, apostrofem i ukośnikiem zapisuje się dosłownie (bez ukośników dodanych przez WordPressa), wiersz „usuń” odpada',
	$GLOBALS['fz_opcje'][ $S::OPCJA ] ?? null,
	array( array( 'nazwa' => 'Odbiór "A"', 'tresc' => $trudna ) )
);
t_assert( 'po zapisie okno wiadomości dostaje te same szablony', $S::lista(), array( array( 'nazwa' => 'Odbiór "A"', 'tresc' => $trudna ) ) );
unset( $_POST['fz_szablony'], $GLOBALS['fz_opcje'][ $S::OPCJA ] );

/* --- lista szablonów w oknie wiadomości */
$W = 'FotoZlecenia_Wiadomosci_Panel';
$wybor = $W::wybor_szablonu( array( array( 'nazwa' => 'Odbiór', 'tresc' => 'a' ), array( 'nazwa' => '<i>Wpłata</i>', 'tresc' => 'b' ) ) );
preg_match_all( '/<option value="([^"]*)">([^<]*)<\/option>/', $wybor, $opcje );
t_assert( 'lista wyboru: pusta pozycja i szablony po kolei; wartość to numer szablonu', array( $opcje[1], html_entity_decode( $opcje[2][2] ?? '', ENT_QUOTES, 'UTF-8' ) ), array( array( '', '0', '1' ), '<i>Wpłata</i>' ) );
t_assert( 'error: nazwa szablonu ze znakami HTML nie wchodzi do strony jako znacznik', substr_count( $wybor, '<i>' ), 0 );
$bez = html_entity_decode( $W::wybor_szablonu( array() ), ENT_QUOTES, 'UTF-8' );
t_assert( 'error: bez zapisanych szablonów zamiast listy jest odnośnik do zakładki ustawień — widać, skąd wziąć szablony (2.22.1)', array( substr_count( $bez, '<select' ), substr_count( $bez, 'admin.php?page=fotozlecenia-settings&tab=szablony"' ), substr_count( $W::panel( 'woo', 7 ), 'data-fz-wiad-bez-szablonow' ) ), array( 0, 1, 1 ) );
t_assert( 'lista szablonów stoi w linii adresu, tuż nad polem treści (2.22.1)', preg_match( '/<div class="fz-wiad-nad-polem"><p class="fz-wiad-do" data-fz-wiad-do><\/p><p class="fz-wiad-szablony"[^>]*>.*?<\/p><\/div><textarea /s', $W::panel( 'woo', 7 ) ), 1 );
t_assert( 'okno wiadomości ma historię, adres, pole treści i przycisk wysyłki', array_map( static fn ( string $z ): int => substr_count( $W::panel( 'galeria', 12 ), $z ), array( 'data-fz-wiad="galeria:12"', 'data-fz-wiad-historia', 'data-fz-wiad-do', 'data-fz-wiad-tresc', 'data-fz-wiad-wyslij' ) ), array( 1, 1, 1, 1, 1 ) );

/* --- rozwinięty wiersz: pozycje po lewej, wiadomości po prawej */
t_assert( 'dwie części: pozycje w lewej, wiadomości w prawej', $W::obok( '<i>pozycje</i>', '<b>wiadomości</b>' ), '<div class="fz-rozwin"><div class="fz-rozwin-lewa"><i>pozycje</i></div><div class="fz-rozwin-prawa"><b>wiadomości</b></div></div>' );
t_assert( 'error: bez okna wiadomości (pracownik recepcji) pozycje zostają na całą szerokość, bez pustej prawej części', $W::obok( '<i>pozycje</i>', '' ), '<i>pozycje</i>' );
$repo = dirname( __DIR__ );
t_assert(
	'obie listy składają rozwinięty wiersz z dwóch części (zamówienia sklepu i zamówienia z galerii)',
	array( substr_count( (string) file_get_contents( $repo . '/admin/class-pjo-orders-dashboard.php' ), 'FotoZlecenia_Wiadomosci_Panel::obok(' ), substr_count( (string) file_get_contents( $repo . '/admin/class-fz-lista-galerie.php' ), 'FotoZlecenia_Wiadomosci_Panel::obok(' ) ),
	array( 1, 1 )
);

/* --- zakładki ustawień: każda ma formularz i zapis (brak formularza = pusta zakładka, brak zapisu = „Zapisano” bez zapisu) */
$ustawienia = (string) file_get_contents( $repo . '/admin/class-pjo-settings.php' );
preg_match( '/\$tabs = array\((.*?)\n        \);/s', $ustawienia, $blok );
preg_match_all( "/^\s*'([a-z_]+)'\s*=>/m", $blok[1] ?? '', $zakladki );
t_assert( 'zakładka „Szablony wiadomości” jest na liście zakładek ustawień', in_array( 'szablony', $zakladki[1], true ), true );
preg_match( "/const PAGE_SLUG\s*=\s*'([^']+)'/", $ustawienia, $strona );
t_assert( 'error: odnośnik „dodaj pierwszy w ustawieniach” prowadzi na stronę ustawień wtyczki (adres jak w ustawieniach)', substr_count( $bez, 'admin.php?page=' . ( $strona[1] ?? '?' ) . '&tab=szablony"' ), 1 );
t_assert( 'error: każda zakładka ustawień ma formularz (bez formularza)', array_values( array_filter( $zakladki[1], static fn ( string $z ): bool => false === strpos( $ustawienia, 'function render_tab_' . $z . '(' ) ) ), array() );
t_assert( 'error: każda zakładka ustawień ma zapis (bez zapisu)', array_values( array_filter( $zakladki[1], static fn ( string $z ): bool => false === strpos( $ustawienia, "case '" . $z . "':" ) ) ), array() );

/* --- wtyczka wczytuje klasy, które wołają ustawienia i okno wiadomości (brak wczytania = błąd krytyczny w panelu) */
preg_match_all( "/require_once FOTOZLECENIA_PLUGIN_DIR \\. '([^']+)'/", (string) file_get_contents( $repo . '/includes/fotozlecenia-start.php' ), $wczytane );
$znane = array();
foreach ( $wczytane[1] as $plik ) {
	preg_match_all( '/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/m', (string) file_get_contents( $repo . '/' . $plik ), $k );
	$znane = array_merge( $znane, $k[1] );
}
preg_match_all( '/\b(FotoZlecenia_\w+)::/', $ustawienia . (string) file_get_contents( $repo . '/admin/class-fz-wiadomosci-panel.php' ), $wolane );
$wolane = array_values( array_unique( $wolane[1] ) );
t_assert( 'ustawienia i okno wiadomości wołają klasy szablonów', array_values( array_intersect( array( 'FotoZlecenia_Szablony', 'FotoZlecenia_Szablony_Panel' ), $wolane ) ), array( 'FotoZlecenia_Szablony', 'FotoZlecenia_Szablony_Panel' ) );
t_assert( 'error: każda klasa wołana przez ustawienia i okno wiadomości jest w pliku, który wtyczka wczytuje (niewczytane)', array_values( array_diff( $wolane, $znane ) ), array() );
