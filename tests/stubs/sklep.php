<?php
/**
 * Atrapa sklepu do testów kolejki dokumentów (2.18.0): opcje, WP-Cron, poczta i tabela w pamięci, zamówienia galerii
 * przez kontrakt FotoWyboru. HTTP do Kwitka idzie przez `$GLOBALS['fz_http']` — atrapa w testach jednostkowych,
 * prawdziwy Kwitek w tests/kwitek-proba/. Prawdziwą bazę i pocztę sprawdza E2E na stagingu.
 */

declare(strict_types=1);

namespace FotoWybor\Sprzedaz {
	const ORDER_MODULE = 'fotowybor';
}

namespace FotoWybor\Sprzedaz\Api {
	const API_ZLECENIA = 10;
	function zamowienia_do_zlecen( array $args ): array {
		return array_values( array_intersect_key( $GLOBALS['fz_zamowienia'], array_flip( $args['ids'] ) ) );
	}
	function dokument_zamowienia( int $id ): ?array {
		return $GLOBALS['fz_zamowienia'][ $id ]['dokument'] ?? null;
	}
}

namespace {
	require_once __DIR__ . '/wp-error.php';
	foreach ( array( 'fz_opcje', 'fz_maile', 'fz_historia', 'fz_zamowienia', 'fz_cron' ) as $fz_nazwa ) {
		$GLOBALS[ $fz_nazwa ] = array();
	}
	$GLOBALS['fz_poczta'] = true;
	/** Baza: blokady zawsze wolne, `insert` (historia wiadomości) zapamiętany. */
	$GLOBALS['wpdb'] = new class() {
		public string $prefix = 'wp_';
		public function prepare( string $sql, mixed ...$a ): string { return $sql; }
		public function get_var( string $sql ): string { return '1'; }
		public function query( string $sql ): int { return 1; }
		public function insert( string $tabela, array $w ): int { $GLOBALS['fz_historia'][] = $w; return 1; }
	};
	define( 'DB_NAME', 'test' );
	function get_option( string $n, mixed $d = false ): mixed { return $GLOBALS['fz_opcje'][ $n ] ?? $d; }
	function update_option( string $n, mixed $v, mixed $autoload = null ): bool { $GLOBALS['fz_opcje'][ $n ] = $v; return true; }
	function current_time( string $f, bool $gmt = false ): string { return gmdate( 'mysql' === $f ? 'Y-m-d H:i:s' : $f ); }
	function wp_schedule_single_event( int $kiedy, string $hak ): bool { $GLOBALS['fz_cron'][] = $hak; return true; }
	function wp_json_encode( mixed $x, int $f = 0 ): string { return (string) json_encode( $x, $f ); }
	function wp_parse_url( string $u, int $c = -1 ): mixed { return parse_url( $u, $c ); }
	function home_url( string $p = '' ): string { return 'https://sesje.example' . $p; }
	function get_bloginfo( string $x ): string { return 'Sklep testowy'; }
	function wp_specialchars_decode( string $t, int $f = 0 ): string { return htmlspecialchars_decode( $t, $f ); }
	function is_email( string $e ): bool { return false !== filter_var( $e, FILTER_VALIDATE_EMAIL ); }
	function get_temp_dir(): string { return rtrim( sys_get_temp_dir(), '/\\' ) . '/'; }
	function wp_generate_password( int $n, bool $s = true ): string { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
	function wp_mkdir_p( string $d ): bool { return mkdir( $d, 0700, true ); }
	function wp_remote_request( string $u, array $a ): mixed { return ( $GLOBALS['fz_http'] )( $u, $a ); }
	function wp_remote_retrieve_response_code( array $o ): int { return $o['code']; }
	function wp_remote_retrieve_body( array $o ): string { return $o['body']; }
	function wp_mail( string $do, string $temat, string $html, array $nagl, array $zal ): bool {
		$GLOBALS['fz_maile'][] = array( 'do' => $do, 'temat' => $temat, 'html' => $html, 'plik' => basename( $zal[0] ), 'pdf' => (string) file_get_contents( $zal[0] ), 'sciezka' => $zal[0] );
		return $GLOBALS['fz_poczta'];
	}

	class FotoZlecenia_Settings {
		public static function encrypt_password( string $h ): string { return strrev( $h ); }
		public static function decrypt_password( string $h ): string { return strrev( $h ); }
	}

	/** Tabela w pamięci z tym samym interfejsem co includes/class-fz-dokumenty-baza.php (razem z kluczem unikalnym). */
	class FotoZlecenia_Dokumenty_Baza {
		/** @var array<int, array<string, mixed>> */
		public static array $wiersze = array();
		public static function dodaj( string $zrodlo, int $id, string $rodzaj ): bool {
			if ( isset( self::zamowienia( $zrodlo, $id )[ $rodzaj ] ) ) {
				return false;
			}
			$nr = count( self::$wiersze ) + 1;
			self::$wiersze[ $nr ] = array( 'id' => $nr, 'zrodlo' => $zrodlo, 'zamowienie' => $id, 'rodzaj' => $rodzaj, 'zewnetrzny_id' => '', 'numer_zamowienia' => '', 'email' => '', 'tresc' => null, 'stan' => 'czeka', 'mail' => '', 'blad' => null, 'proby' => 0, 'nastepna' => current_time( 'mysql', true ), 'kwitek_id' => '', 'numer' => '' );
			return true;
		}
		public static function zmien( int $id, array $k ): void { self::$wiersze[ $id ] = $k + self::$wiersze[ $id ]; }
		public static function zmien_gdy( int $id, string $stan, array $k ): bool {
			if ( $stan !== ( self::$wiersze[ $id ]['stan'] ?? null ) ) {
				return false;
			}
			self::zmien( $id, $k );
			return true;
		}
		public static function usun( int $id ): void { unset( self::$wiersze[ $id ] ); }
		public static function wiersz( int $id ): ?array { return self::$wiersze[ $id ] ?? null; }
		public static function zamowienia( string $zrodlo, int $id ): array {
			return array_column( array_filter( self::$wiersze, static fn ( array $w ): bool => $zrodlo === $w['zrodlo'] && $id === $w['zamowienie'] ), null, 'rodzaj' );
		}
		public static function do_zrobienia( int $ile ): array {
			$teraz = current_time( 'mysql', true );
			return array_slice( array_values( array_filter( self::$wiersze, static fn ( array $w ): bool => $w['nastepna'] <= $teraz && ( in_array( $w['stan'], array( 'czeka', 'do_anulowania' ), true ) || ( 'wystawiony' === $w['stan'] && 'czeka' === $w['mail'] ) ) ) ), 0, $ile );
		}
	}

	$fz_inc = dirname( __DIR__, 2 ) . '/includes/';
	foreach ( array( 'class-fz-kwitek', 'class-fz-dokumenty', 'class-fz-czesci', 'class-fz-galerie', 'class-fz-wiadomosci', 'class-fz-odpowiedzi', 'class-fz-zamowienie-reczne', 'class-fz-dokumenty-dane', 'class-fz-dokumenty-mail', 'class-fz-dokumenty-kolejka' ) as $fz_plik ) {
		require_once $fz_inc . $fz_plik . '.php';
	}

	/** Zamówienie z galerii opłacone przed chwilą; `$zmiany` nadpisują pola (także `dokument`). */
	function fz_sklep_zamowienie( int $id, array $zmiany = array() ): void {
		$linie = array( array( 'nazwa' => 'Odbitka', 'format' => '15×23', 'sztuki' => 2, 'kwota' => 3500 ), array( 'nazwa' => 'JPG', 'sztuki' => 1, 'kwota' => 3500 ) );
		$GLOBALS['fz_zamowienia'][ $id ] = array_replace_recursive( array( 'id' => $id, 'numer' => (string) ( 1500 + $id ), 'sesja' => 'Sesja', 'status' => 'paid', 'kasa' => 'fc', 'oplacone' => gmdate( 'Y-m-d H:i:s' ), 'email' => "klient$id@example.com", 'linie' => $linie, 'dokument' => array( 'kupujacy' => 'Anna Nowak', 'platnosc' => 'karta', 'faktura' => null, 'zwrot_czesciowy' => false, 'kwota' => 7000 ) ), $zmiany );
	}
}
