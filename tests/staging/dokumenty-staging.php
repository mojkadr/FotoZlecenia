<?php
/**
 * Staging `foto.` — 2.18.0: dokumenty sprzedaży z Kwitka (E2E: tests/e2e/dokumenty.e2e.js).
 *   wp eval-file ~/dokumenty-staging.php prepare <email…> → sprawdza, że Kwitek nie był tu podłączony (tabela i opcja
 *        puste), zakłada dopis mu-plugins zapisujący maile z załącznikami do pliku; wypisuje IDS= zamówień testu
 *   wp eval-file ~/dokumenty-staging.php ids <email…>     → same IDS=
 *   wp eval-file ~/dokumenty-staging.php zwrot <email> <calosc|czesc> → prawdziwy zwrot Fluent Carta (przelew = tylko zapis)
 *   wp eval-file ~/dokumenty-staging.php stan             → dokumenty w kolejce, zadania crona, maile testu z załącznikami
 *   wp eval-file ~/dokumenty-staging.php cleanup          → wiersze dokumentów, opcja Kwitka, cron, dopis i plik maili
 * Zamówienia testu zakłada E2E kasy (repo FotoPanelu: fotowybor-kasa-kupujacy.e2e.js), a kasuje tamtejszy
 * `sprzedaz-kasa-widok-e2e.sh cleanup`. Maile nie wychodzą: blokuje je mk-staging.php; dopis tylko notuje.
 * Bez declare(strict_types) — eval-file go nie przyjmuje.
 */

global $wpdb;
$stage  = (string) ( $args[0] ?? '' );
$tabela = $wpdb->prefix . 'fotozlecenia_dokumenty';
$mu     = WPMU_PLUGIN_DIR . '/fz-e2e-dokumenty-maile.php';
$log    = rtrim( FotoPanel\Storage\base_dir(), '/' ) . '/fz-e2e-dokumenty-maile.log';
$znak   = 'fz_e2e_218';

if ( false === strpos( (string) home_url(), 'foto.margol.xce.pl' ) ) {
	echo 'BŁĄD: to nie jest staging foto. — skrypt nic nie robi.' . PHP_EOL;
	return;
}

$fc_id = static function ( string $email ) use ( $wpdb ): int {
	return 0 === strpos( $email, 'fd-kasa-widok-e2e-' ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT o.id FROM {$wpdb->prefix}fct_orders o JOIN {$wpdb->prefix}fct_customers c ON c.id = o.customer_id WHERE c.email = %s ORDER BY o.id DESC LIMIT 1", $email ) ) : 0;
};
$ids   = static function ( array $emaile ) use ( $wpdb, $fc_id ): string {
	return 'IDS=' . implode( ',', array_map( static fn ( $e ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . FotoWybor\Sprzedaz\Db\table( 'sale_orders' ) . " WHERE kasa = 'fc' AND kasa_order_id = %d", $fc_id( $e ) ) ), $emaile ) );
};

if ( 'prepare' === $stage ) {
	if ( ! has_filter( 'pre_wp_mail' ) ) {
		echo 'BŁĄD: brak blokady maili stagingu (mk-staging.php) — przerywam.' . PHP_EOL;
		return;
	}
	if ( ! get_option( $znak ) && ( false !== get_option( FotoZlecenia_Kwitek::OPCJA ) || (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tabela" ) > 0 ) ) {
		echo 'BŁĄD: Kwitek jest już tu ustawiony albo tabela dokumentów nie jest pusta — przerywam.' . PHP_EOL;
		return;
	}
	update_option( $znak, '1', false );
	file_put_contents( $mu, "<?php // TYMCZASOWE — test E2E dokumentów; `dokumenty-staging.php cleanup` kasuje ten plik. Tylko notuje, maile blokuje mk-staging.php.\nadd_filter( 'pre_wp_mail', static function ( \$r, \$a ) { \$z = array_map( static fn ( \$p ) => basename( \$p ) . ':' . substr( (string) file_get_contents( \$p ), 0, 5 ) . ':' . filesize( \$p ), (array) \$a['attachments'] ); file_put_contents( " . var_export( $log, true ) . ", wp_json_encode( array( 'do' => \$a['to'], 'temat' => \$a['subject'], 'zalaczniki' => \$z, 'tresc' => wp_strip_all_tags( \$a['message'] ) ), JSON_UNESCAPED_UNICODE ) . \"\\n\", FILE_APPEND ); return \$r; }, 0, 2 );\n" );
	$kolumny = $wpdb->get_results( "SHOW COLUMNS FROM $tabela" );
	$indeksy = $wpdb->get_results( "SHOW INDEX FROM $tabela" );
	echo 'wersja=' . FOTOZLECENIA_VERSION . ' kolumny=' . implode( ',', wp_list_pluck( $kolumny, 'Field' ) ) . ' indeksy=' . implode( ',', array_unique( wp_list_pluck( $indeksy, 'Key_name' ) ) ) . ' notes_maili=' . (int) is_file( $mu ) . PHP_EOL;
	echo $ids( array_slice( $args, 1 ) ) . PHP_EOL;
} elseif ( 'ids' === $stage ) {
	echo $ids( array_slice( $args, 1 ) ) . PHP_EOL;
} elseif ( 'zwrot' === $stage ) {
	$order = \FluentCart\App\Models\Order::query()->find( $fc_id( (string) ( $args[1] ?? '' ) ) );
	$wplata = null === $order ? null : \FluentCart\App\Models\OrderTransaction::query()->where( 'order_id', $order->id )->where( 'transaction_type', 'charge' )->first();
	if ( null === $wplata ) {
		echo 'BŁĄD: nie ma takiego zamówienia testu albo wpłaty.' . PHP_EOL;
		return;
	}
	$ile   = 'czesc' === ( $args[2] ?? '' ) ? 500 : (int) $order->total_paid;
	$wynik = ( new \FluentCart\App\Services\Payments\Refund() )->processRefund( $wplata, $ile, array( 'reason' => 'test E2E' ) );
	echo 'zwrot=' . ( is_wp_error( $wynik ) ? $wynik->get_error_message() : $ile ) . ' stan_fc=' . \FluentCart\App\Models\Order::query()->find( $order->id )->payment_status . PHP_EOL;
} elseif ( 'stan' === $stage ) {
	foreach ( (array) $wpdb->get_results( "SELECT * FROM $tabela ORDER BY id", ARRAY_A ) as $w ) {
		echo implode( ' | ', array( $w['zamowienie'], $w['rodzaj'], $w['stan'], $w['numer'], 'mail=' . $w['mail'], 'próby=' . $w['proby'], 'treść=' . ( '' === (string) $w['tresc'] ? 'wyczyszczona' : 'jest' ), $w['zewnetrzny_id'], $w['blad'] ) ) . PHP_EOL;
	}
	foreach ( array( FotoZlecenia_Dokumenty_Kolejka::HAK, FotoZlecenia_Dokumenty_Kolejka::TERAZ ) as $hak ) {
		$kiedy = wp_next_scheduled( $hak );
		echo $hak . '=' . ( false === $kiedy ? 'brak' : 'za ' . ( $kiedy - time() ) . ' s' ) . PHP_EOL;
	}
	foreach ( is_file( $log ) ? file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $l ) {
		$m = (array) json_decode( $l, true );
		if ( array() !== $m['zalaczniki'] ) {
			echo 'MAIL do=' . implode( ',', (array) $m['do'] ) . ' temat=' . $m['temat'] . ' zalacznik=' . implode( ',', $m['zalaczniki'] ) . PHP_EOL;
		}
	}
	echo 'pliki_tymczasowe=' . count( (array) glob( get_temp_dir() . 'fz-*' ) ) . PHP_EOL;
} elseif ( 'cleanup' === $stage ) {
	if ( get_option( $znak ) ) {
		$wpdb->query( "DELETE FROM $tabela" ); // Przed testem tabela była pusta (pilnuje tego `prepare`).
		delete_option( FotoZlecenia_Kwitek::OPCJA );
		delete_option( $znak );
	}
	wp_clear_scheduled_hook( FotoZlecenia_Dokumenty_Kolejka::HAK );
	wp_clear_scheduled_hook( FotoZlecenia_Dokumenty_Kolejka::TERAZ );
	foreach ( array( $mu, $log ) as $plik ) {
		is_file( $plik ) && unlink( $plik );
	}
	echo 'dokumenty=' . (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tabela" ) . ' kwitek=' . ( false === get_option( FotoZlecenia_Kwitek::OPCJA ) ? 'niepodłączony' : 'ZOSTAŁ' ) . ' dopis=' . (int) is_file( $mu ) . ' plik_maili=' . (int) is_file( $log ) . PHP_EOL;
} else {
	echo 'użycie: prepare <email…> | ids <email…> | zwrot <email> <calosc|czesc> | stan | cleanup' . PHP_EOL;
}
