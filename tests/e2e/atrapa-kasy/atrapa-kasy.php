<?php
/**
 * Plugin Name: FZ E2E — atrapa kasy (tylko lokalny WordPress testów)
 * Description: Montuje ją wyłącznie tests/e2e/kwitek-menu.sh w Playgroundzie. Nie trafia do paczki wtyczki.
 *
 * „Anuluj zaznaczone” (2.25.0, tests/e2e/anulowanie.e2e.js) bez Fluent Carta: kasa „fc” z adapterem `anuluj`, który
 * zapisuje wołane numery zamówień kasy (opcja) i to, czy WooCommerce wysłałby w tej chwili klientowi mail o anulowaniu;
 * numer 902 odmawia jak kasa. Dane serii: wp-admin/admin-post.php?
 * action=fz_e2e_anulowanie&krok=przygotuj|stan|sprzataj (administrator):
 *   X i X2 — dwie części jednego zamówienia kasy 901 (czeka na wpłatę), Y — 902 (czeka, kasa odmówi),
 *   Z — 903 (opłacone 2 h temu, po złożeniu X i Y: ten sam e-mail → X i Y „zastąpione”).
 * Zmyślone dane, adres e-mail w domenie .invalid.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FZ_E2E_SERIA  = 'fz_e2e_anulowanie';
const FZ_E2E_WOLANE = 'fz_e2e_anulowanie_wolane';
const FZ_E2E_MAIL   = 'fz_e2e_anulowanie_mail_klienta';
const FZ_E2E_SESJA  = 'TEST ANULOWANIE E2E — sesja 2026';

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! function_exists( 'FotoWybor\Sprzedaz\register_kasa' ) ) {
			return;
		}
		\FotoWybor\Sprzedaz\register_kasa(
			'fc',
			array(
				'do_kasy'         => static fn (): string => '',
				'oznacz_oplacone' => static fn (): bool => true,
				'emaile_zamowien' => static fn ( array $ids ): array => array_fill_keys( array_map( 'intval', $ids ), 'rodzic.e2e@example.invalid' ),
				'anuluj'          => static function ( int $id ) {
					update_option( FZ_E2E_WOLANE, array_merge( (array) get_option( FZ_E2E_WOLANE, array() ), array( $id ) ), false );
					// Co WooCommerce odpowiedziałby w tej chwili na „wysłać klientowi mail o anulowaniu?” (filtr z żądania FotoZleceń).
					update_option( FZ_E2E_MAIL, array_merge( (array) get_option( FZ_E2E_MAIL, array() ), array( (bool) apply_filters( 'woocommerce_email_enabled_customer_cancelled_order', true, null, null ) ) ), false );
					return 902 === $id ? new WP_Error( 'atrapa', 'Atrapa kasy: odmowa.' ) : true;
				},
			)
		);
	},
	99
);

add_action(
	'admin_post_fz_e2e_anulowanie',
	static function (): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Brak uprawnień.', 403 );
		}
		$krok = sanitize_key( wp_unslash( $_GET['krok'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- tylko lokalny WordPress testów.
		if ( 'przygotuj' === $krok ) {
			fz_e2e_sprzataj();
			wp_send_json( fz_e2e_przygotuj() );
		}
		if ( 'stan' === $krok ) {
			wp_send_json( fz_e2e_stan() );
		}
		if ( 'sprzataj' === $krok ) {
			fz_e2e_sprzataj();
			wp_send_json( fz_e2e_stan() );
		}
		wp_send_json( array( 'blad' => 'krok: przygotuj | stan | sprzataj' ), 400 );
	}
);

/** @return array<string, int> nazwa → id zamówienia sprzedaży */
function fz_e2e_przygotuj(): array {
	global $wpdb;
	$g   = \FotoPanel\Data\create_gallery( 'fotowybor-sprzedaz', FZ_E2E_SESJA, 'qnap', '/Testy/anulowanie' );
	$gmt = static fn ( int $h ): string => gmdate( 'Y-m-d H:i:s', time() - $h * HOUR_IN_SECONDS );
	$zam = static function ( int $kasa_id, string $status, int $h, ?int $oplacone = null ) use ( $wpdb, $g, $gmt ): int {
		$wpdb->insert( \FotoWybor\Sprzedaz\Db\table( 'baskets' ), array( 'gallery_id' => $g, 'code_id' => 0, 'status' => 'ordered', 'total' => 2500, 'created_at' => $gmt( $h ) ) );
		$wpdb->insert( \FotoWybor\Sprzedaz\Db\table( 'sale_orders' ), array( 'basket_id' => (int) $wpdb->insert_id, 'gallery_id' => $g, 'kasa' => 'fc', 'kasa_order_id' => $kasa_id, 'status' => $status, 'paid_at' => null === $oplacone ? null : $gmt( $oplacone ), 'created_at' => $gmt( $h ) ) );
		return (int) $wpdb->insert_id;
	};
	$ids = array( 'X' => $zam( 901, 'pending', 5 ), 'X2' => $zam( 901, 'pending', 5 ), 'Y' => $zam( 902, 'pending', 4 ), 'Z' => $zam( 903, 'paid', 3, 2 ) );
	update_option( FZ_E2E_SERIA, $ids + array( 'galeria' => $g ), false );
	delete_option( FZ_E2E_WOLANE );
	delete_option( FZ_E2E_MAIL );
	return $ids;
}

/** @return array{statusy: array<string, string>, wolane: list<int>, mail_klienta: list<bool>} */
function fz_e2e_stan(): array {
	$statusy = array();
	foreach ( (array) get_option( FZ_E2E_SERIA, array() ) as $nazwa => $id ) {
		if ( 'galeria' !== $nazwa ) {
			$o                 = \FotoWybor\Sprzedaz\sale_order( (int) $id );
			$statusy[ $nazwa ] = null === $o ? 'brak' : (string) $o['status'];
		}
	}
	return array( 'statusy' => $statusy, 'wolane' => array_map( 'intval', (array) get_option( FZ_E2E_WOLANE, array() ) ), 'mail_klienta' => array_map( 'boolval', (array) get_option( FZ_E2E_MAIL, array() ) ) );
}

function fz_e2e_sprzataj(): void {
	global $wpdb;
	$seria = (array) get_option( FZ_E2E_SERIA, array() );
	foreach ( $seria as $nazwa => $id ) {
		$o = 'galeria' === $nazwa ? null : \FotoWybor\Sprzedaz\sale_order( (int) $id );
		if ( null !== $o ) {
			$wpdb->delete( \FotoWybor\Sprzedaz\Db\table( 'baskets' ), array( 'id' => (int) $o['basket_id'] ) );
			$wpdb->delete( \FotoWybor\Sprzedaz\Db\table( 'sale_orders' ), array( 'id' => (int) $o['id'] ) );
		}
	}
	$wpdb->delete( \FotoPanel\Data\table( 'galleries' ), array( 'name' => FZ_E2E_SESJA ) );
	delete_option( FZ_E2E_SERIA );
}
