<?php
/**
 * Kolejka dokumentów z Kwitka (2.18.0): wpłata → dokument → mail, awarie, zwroty, dokumenty z panelu. Kwitek jest tu
 * atrapą trzymającą dokumenty po identyfikatorze — jak prawdziwy: powtórka oddaje ten sam dokument, inna treść = odmowa.
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/sklep.php';

/** Atrapa Kwitka; `awaria` = odpowiedzi podstawiane po kolei zamiast prawdziwych (null = brak sieci). */
final class FZ_Atrapa_Kwitka {
	public array $dokumenty = array();
	public array $zadania = array();
	public array $awaria = array();
	/** @var callable|null wołane w trakcie żądania POST — np. zwrot przychodzący podczas wystawiania */
	public $w_trakcie = null;

	public function __invoke( string $url, array $a ): mixed {
		$sciezka = (string) preg_replace( '#^https://[^/]+#', '', $url );
		$this->zadania[] = $a['method'] . ' ' . $sciezka;
		if ( null !== $this->w_trakcie && 'POST' === $a['method'] ) {
			( $this->w_trakcie )();
			$this->w_trakcie = null;
		}
		if ( array() !== $this->awaria ) {
			$o = array_shift( $this->awaria );
			return null === $o ? new WP_Error( 'http_request_failed', 'timeout' ) : self::blad( ...$o );
		}
		return $this->obsluz( $a['method'], $sciezka, (string) ( $a['body'] ?? '' ) );
	}

	private static function blad( int $http, string $kod, string $opis = 'Odmowa.' ): array { return array( 'code' => $http, 'body' => (string) json_encode( array( 'data' => null, 'error' => array( 'code' => $kod, 'message' => $opis ) ) ) ); }
	private static function ok( int $http, array $dane ): array { return array( 'code' => $http, 'body' => (string) json_encode( array( 'data' => $dane, 'error' => null ) ) ); }

	private function obsluz( string $metoda, string $sciezka, string $cialo ): array {
		if ( 1 === preg_match( '#^/(potwierdzenia|faktury)/([^/]+)/(pdf|anuluj)$#', $sciezka, $m ) ) {
			if ( 'pdf' === $m[3] ) {
				return array( 'code' => 200, 'body' => '%PDF-1.7 ' . $m[2] );
			}
			$this->dokumenty[ $m[2] ]['status'] = 'WYSTAWIONE' === $this->dokumenty[ $m[2] ]['status'] ? 'ANULOWANE' : $this->dokumenty[ $m[2] ]['status'];
			return self::ok( 200, $this->dokumenty[ $m[2] ] );
		}
		if ( 'GET' === $metoda ) {
			$id = 'potwierdzenia|' . rawurldecode( (string) substr( $sciezka, strlen( '/potwierdzenia?zewnetrznyId=' ) ) );
			return isset( $this->dokumenty[ md5( $id ) ] ) ? self::ok( 200, $this->dokumenty[ md5( $id ) ] ) : self::blad( 404, 'NIE_ZNALEZIONO' );
		}
		$klucz = md5( ltrim( $sciezka, '/' ) . '|' . json_decode( $cialo, true )['zewnetrznyId'] );
		$jest  = $this->dokumenty[ $klucz ] ?? null;
		if ( null !== $jest ) {
			return $jest['cialo'] === $cialo ? self::ok( 200, $jest ) : self::blad( 409, 'INNA_TRESC' );
		}
		$this->dokumenty[ $klucz ] = array( 'id' => $klucz, 'numer' => ( '/faktury' === $sciezka ? 'FV/' : 'PS/' ) . ( count( $this->dokumenty ) + 1 ) . '/12/2026', 'status' => 'WYSTAWIONE', 'cialo' => $cialo );
		return self::ok( 201, $this->dokumenty[ $klucz ] );
	}

	/** @return list<array> zlecenia przyjęte przez Kwitka, po kolei */
	public function przyjete(): array { return array_values( array_map( static fn ( array $d ): array => json_decode( $d['cialo'], true ), $this->dokumenty ) ); }
}

/** Czysty sklep z podłączonym Kwitkiem. */
$fz_od_nowa = static function (): FZ_Atrapa_Kwitka {
	FotoZlecenia_Dokumenty_Baza::$wiersze = array();
	$GLOBALS['fz_zamowienia'] = $GLOBALS['fz_maile'] = $GLOBALS['fz_cron'] = array();
	$GLOBALS['fz_poczta'] = true;
	$GLOBALS['fz_opcje'][ FotoZlecenia_Kwitek::OPCJA ] = array( 'adres' => 'https://kwitek.example', 'klucz' => strrev( 'kw_test' ), 'od' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) );
	return $GLOBALS['fz_http'] = new FZ_Atrapa_Kwitka();
};
$fz_w        = static fn ( int $id, string $rodzaj = 'potwierdzenie', string $zrodlo = 'galeria' ): ?array => FotoZlecenia_Dokumenty_Baza::zamowienia( $zrodlo, $id )[ $rodzaj ] ?? null;
$fz_wplata   = static function ( int $id ): void { FotoZlecenia_Dokumenty_Kolejka::oplacone( array( 'module' => 'fotowybor', 'id' => $id ) ); };
$fz_przebieg = static function (): void { // Termin następnej próby „minął”.
	foreach ( array_keys( FotoZlecenia_Dokumenty_Baza::$wiersze ) as $id ) {
		FotoZlecenia_Dokumenty_Baza::$wiersze[ $id ]['nastepna'] = '2026-01-01 00:00:00';
	}
	FotoZlecenia_Dokumenty_Kolejka::przebieg();
};
/* --- wpłata */
$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
$fz_wplata( 1 );
t_assert( 'wpłata: kasa nie czeka na Kwitka — sam wiersz w kolejce i zadanie w tle', array( $k->zadania, $fz_w( 1 )['stan'], $GLOBALS['fz_cron'] ), array( array(), 'czeka', array( 'fotozlecenia_dokumenty_teraz' ) ) );
$fz_wplata( 1 );
$fz_przebieg();
$fz_wplata( 1 );
$fz_przebieg();
t_assert( 'wpłata ogłoszona trzy razy („Ponów wydanie”) → jeden dokument i jeden mail', array( count( $k->dokumenty ), count( $GLOBALS['fz_maile'] ), $fz_w( 1 )['stan'], $fz_w( 1 )['mail'] ), array( 1, 1, 'wystawiony', 'wyslany' ) );
t_assert( 'treść: kupujący z kasy, numer zamówienia, pozycje z formatem, identyfikator ze stroną', array( $k->przyjete()[0]['kupujacy'], $k->przyjete()[0]['numerZamowienia'], array_column( $k->przyjete()[0]['pozycje'], 'nazwa' ), $k->przyjete()[0]['zewnetrznyId'] ), array( 'Anna Nowak', '1501', array( 'Odbitka 15×23', 'JPG' ), 'sesje.example-galeria-1' ) );
$m = $GLOBALS['fz_maile'][0];
t_assert( 'mail: adres z kasy, „#NR” w temacie (odpowiedź wraca do zamówienia), PDF z czytelną nazwą', array( $m['do'], $m['temat'], $m['plik'], substr( $m['pdf'], 0, 5 ) ), array( 'klient1@example.com', 'Potwierdzenie sprzedaży PS/1/12/2026 do zamówienia #1501 — Sklep testowy', 'potwierdzenie-PS-1-12-2026.pdf', '%PDF-' ) );
t_assert( 'po wysłaniu: PDF znika z dysku, treść z danymi klienta z kolejki, wpis w historii zamówienia', array( file_exists( $m['sciezka'] ), is_dir( dirname( $m['sciezka'] ) ), $fz_w( 1 )['tresc'], $GLOBALS['fz_historia'][0]['tresc'] ), array( false, false, '', 'Wysłano PDF: Potwierdzenie sprzedaży PS/1/12/2026.' ) );

/* --- czego automat nie rusza */
$k = $fz_od_nowa();
fz_sklep_zamowienie( 1, array( 'oplacone' => '2026-01-01 10:00:00' ) );
fz_sklep_zamowienie( 2, array( 'dokument' => array( 'kwota' => 0 ) ) );
fz_sklep_zamowienie( 3 );
$GLOBALS['fz_zamowienia'][3]['dokument'] = null; // Kasa bez danych do dokumentu (pakiet opłacony z góry, WooCommerce).
array_map( $fz_wplata, array( 1, 2, 3 ) );
fz_sklep_zamowienie( 4 );
FotoZlecenia_Dokumenty_Kolejka::oplacone( array( 'module' => 'inny', 'id' => 4 ) );
$fz_przebieg();
t_assert( 'error: zamówienie sprzed podłączenia, za 0 zł, z kasy bez danych, z cudzego modułu → bez dokumentu i śladu w kolejce', array( $k->zadania, FotoZlecenia_Dokumenty_Baza::$wiersze ), array( array(), array() ) );
$GLOBALS['fz_opcje'][ FotoZlecenia_Kwitek::OPCJA ]['klucz'] = '';
fz_sklep_zamowienie( 5 );
$fz_wplata( 5 );
t_assert( 'error: Kwitek niepodłączony → wpłata nic nie dopisuje', FotoZlecenia_Dokumenty_Baza::$wiersze, array() );

/* --- awarie */
$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
fz_sklep_zamowienie( 2 );
array_map( $fz_wplata, array( 1, 2 ) );
$k->awaria = array( null );
$fz_przebieg();
t_assert( 'error: Kwitek nie odpowiada → przebieg staje po pierwszym, dokument czeka z powodem', array( count( $k->zadania ), $fz_w( 1 )['stan'], $fz_w( 1 )['proby'], $fz_w( 1 )['blad'] ), array( 1, 'czeka', 1, 'Kwitek nie odpowiada: timeout' ) );
$GLOBALS['fz_zamowienia'][1]['dokument']['kupujacy'] = 'Zmienione Nazwisko';
$fz_przebieg();
t_assert( 'ponowienie wysyła tę samą, zamrożoną treść — także gdy zamówienie się zmieniło', array( $fz_w( 1 )['stan'], $fz_w( 2 )['stan'], $k->przyjete()[0]['kupujacy'] ), array( 'wystawiony', 'wystawiony', 'Anna Nowak' ) );

$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
fz_sklep_zamowienie( 2 );
array_map( $fz_wplata, array( 1, 2 ) );
$k->awaria = array( array( 422, 'STAWKA_U_ZWOLNIONEGO', 'Zwolniony z VAT.' ) );
$fz_przebieg();
t_assert( 'error: odmowa jednego dokumentu → błąd bez ponawiania, następny idzie', array( $fz_w( 1 )['stan'], $fz_w( 1 )['blad'], $fz_w( 2 )['stan'] ), array( 'blad', 'Zwolniony z VAT.', 'wystawiony' ) );
$w = FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 1, 'potwierdzenie' );
t_assert( 'błąd poprawiony przyciskiem „Wystaw potwierdzenie” → wystawione i wysłane od razu', array( $w['stan'], $w['mail'] ), array( 'wystawiony', 'wyslany' ) );

$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
$fz_wplata( 1 );
$GLOBALS['fz_poczta'] = false;
$fz_przebieg();
t_assert( 'error: poczta nie przyjęła → dokument wystawiony, mail ponowi się sam', array( $fz_w( 1 )['stan'], $fz_w( 1 )['mail'], $fz_w( 1 )['proby'] ), array( 'wystawiony', 'czeka', 1 ) );
for ( $i = 0; $i < 20; $i++ ) {
	$fz_przebieg();
}
t_assert( 'error: poczta leży cały czas → po 12 próbach koniec i błąd, dokument w Kwitku jeden', array( $fz_w( 1 )['mail'], count( $GLOBALS['fz_maile'] ), count( $k->dokumenty ) ), array( 'blad', 12, 1 ) );
$GLOBALS['fz_poczta'] = true;
$GLOBALS['fz_zamowienia'][1]['email'] = 'poprawiony@example.com';
$w = FotoZlecenia_Dokumenty_Kolejka::wyslij_ponownie( $fz_w( 1 ) );
t_assert( '„Wyślij do klienta” po poprawieniu adresu → na nowy adres', array( $w['mail'], end( $GLOBALS['fz_maile'] )['do'] ), array( 'wyslany', 'poprawiony@example.com' ) );

/* --- zwroty */
$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
fz_sklep_zamowienie( 2 );
array_map( $fz_wplata, array( 1, 2 ) );
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 2 );
$fz_przebieg();
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'inny', 1 );
$fz_przebieg();
t_assert( 'zwrot przed wystawieniem → dokument nie powstaje; zwrot cudzego modułu o tym samym numerze nic nie rusza', array( $fz_w( 2 )['stan'], count( $k->dokumenty ), $fz_w( 1 )['stan'] ), array( 'anulowany', 1, 'wystawiony' ) );
$GLOBALS['fz_zamowienia'][1]['status'] = 'cancelled';
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1 );
$fz_przebieg();
t_assert( 'zwrot po wystawieniu → anulowane w Kwitku', array( $fz_w( 1 )['stan'], array_column( $k->dokumenty, 'status' ) ), array( 'anulowany', array( 'ANULOWANE' ) ) );
$GLOBALS['fz_zamowienia'][1]['status'] = 'paid';
$fz_wplata( 1 );
$fz_przebieg();
t_assert( 'ponowna wpłata po anulowaniu → nowy dokument pod nowym identyfikatorem', array( $fz_w( 1 )['stan'], $fz_w( 1 )['numer'], $fz_w( 1 )['zewnetrzny_id'] ), array( 'wystawiony', 'PS/2/12/2026', 'sesje.example-galeria-1/2' ) );

$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
$fz_wplata( 1 );
$k->w_trakcie = static function (): void { $GLOBALS['fz_zamowienia'][1]['status'] = 'cancelled'; FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1 ); };
$fz_przebieg();
t_assert( 'zwrot w trakcie wystawiania → klient nie dostaje maila, dokument czeka na anulowanie', array( $fz_w( 1 )['stan'], $GLOBALS['fz_maile'] ), array( 'do_anulowania', array() ) );
$fz_przebieg();
t_assert( '…następny przebieg znajduje go w Kwitku po identyfikatorze i anuluje', array( $fz_w( 1 )['stan'], array_column( $k->dokumenty, 'status' ) ), array( 'anulowany', array( 'ANULOWANE' ) ) );

$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
$fz_wplata( 1 );
$fz_przebieg();
$GLOBALS['fz_zamowienia'][1]['dokument']['zwrot_czesciowy'] = true;
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1 );
$fz_przebieg();
t_assert( 'error: zwrot częściowy → potwierdzenie nie jest anulowane, zostaje ostrzeżenie', array( $fz_w( 1 )['stan'], '' !== $fz_w( 1 )['blad'], array_column( $k->dokumenty, 'status' ) ), array( 'wystawiony', true, array( 'WYSTAWIONE' ) ) );

$k = $fz_od_nowa(); // FotoWybór 0.2.22 ogłasza zwrot części osobno, a zamówienie zostaje opłacone.
array_map( 'fz_sklep_zamowienie', array( 1, 2 ) );
array_map( $fz_wplata, array( 1, 2 ) );
$GLOBALS['fz_zamowienia'][2]['dokument']['zwrot_czesciowy'] = true;
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 2, true ); // Zanim kolejka przygotowała dokument.
$fz_przebieg();
$GLOBALS['fz_zamowienia'][1]['dokument']['zwrot_czesciowy'] = true;
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1, true );
$fz_dok = $GLOBALS['fz_zamowienia'][1]['dokument'];
$GLOBALS['fz_zamowienia'][1]['dokument'] = null; // Kasa chwilowo nie podaje danych (np. sprzedaż wstrzymana) — to nie może skończyć się anulowaniem.
$fz_przebieg();
t_assert( 'zwrot części przed wystawieniem → nic do Kwitka ani do klienta, czeka na człowieka (nie „anulowany”)', array( $fz_w( 2 )['stan'], str_contains( (string) $fz_w( 2 )['blad'], 'ręcznie' ), count( $k->dokumenty ), array_column( $GLOBALS['fz_maile'], 'do' ) ), array( 'blad', true, 1, array( 'klient1@example.com' ) ) );
t_assert( 'error: zwrot części po wystawieniu, a kasa nie podaje danych → dokument zostaje z ostrzeżeniem, w Kwitku nieanulowany', array( $fz_w( 1 )['stan'], $fz_w( 1 )['blad'], array_column( $k->dokumenty, 'status' ) ), array( 'wystawiony', 'Częściowy zwrot po wystawieniu — dokument jest na pełną kwotę.', array( 'WYSTAWIONE' ) ) );
$GLOBALS['fz_zamowienia'][1]['dokument'] = array( 'zwrot_czesciowy' => false ) + $fz_dok;
$GLOBALS['fz_zamowienia'][1]['status']   = 'cancelled';
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1 ); // Drugi zwrot dopełnia kwotę: FotoWybór anuluje zamówienie.
$fz_przebieg();
t_assert( '…zwrot reszty kwoty → anulowane w Kwitku', array( $fz_w( 1 )['stan'], array_column( $k->dokumenty, 'status' ) ), array( 'anulowany', array( 'ANULOWANE' ) ) );

$k = $fz_od_nowa(); // Zwrot części przychodzi, gdy Kwitek właśnie wystawia (albo odpowiedź zginęła i czeka ponowienie).
fz_sklep_zamowienie( 1 );
$fz_wplata( 1 );
$k->w_trakcie = static function (): void { $GLOBALS['fz_zamowienia'][1]['dokument']['zwrot_czesciowy'] = true; FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1, true ); };
$fz_przebieg();
$fz_przebieg();
t_assert( 'error: zwrot części w trakcie wystawiania → dokument, który Kwitek wystawił, ma u nas numer (nie „nie wystawiono”)', array( $fz_w( 1 )['stan'], $fz_w( 1 )['numer'], array_column( $k->dokumenty, 'status' ) ), array( 'wystawiony', 'PS/1/12/2026', array( 'WYSTAWIONE' ) ) );
$GLOBALS['fz_zamowienia'][1]['status']                      = 'cancelled';
$GLOBALS['fz_zamowienia'][1]['dokument']['zwrot_czesciowy'] = false; // Kasa po zwrocie całości: `refunded`, nie `partially_refunded`.
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1 );
$fz_przebieg();
t_assert( '…zwrot reszty → ten dokument anulowany w Kwitku, nie zostaje ważny', array( $fz_w( 1 )['stan'], array_column( $k->dokumenty, 'status' ) ), array( 'anulowany', array( 'ANULOWANE' ) ) );

$k = $fz_od_nowa();
array_map( 'fz_sklep_zamowienie', array( 1, 2 ) );
array_map( $fz_wplata, array( 1, 2 ) );
$fz_przebieg();
FotoZlecenia_Dokumenty_Kolejka::usuniete( 'inny', array( 2 ) );
unset( $GLOBALS['fz_zamowienia'][1] );
FotoZlecenia_Dokumenty_Kolejka::usuniete( 'fotowybor', array( 1 ) );
$fz_przebieg();
t_assert( 'zamówienie skasowane → dokument anulowany, adres klienta znika z kolejki; cudzy moduł nic nie kasuje', array( $fz_w( 1 )['stan'], $fz_w( 1 )['email'], array_column( $k->dokumenty, 'status' ), $fz_w( 2 )['email'] ), array( 'anulowany', '', array( 'ANULOWANE', 'WYSTAWIONE' ), 'klient2@example.com' ) );

/* --- faktury */
$fz_firma = array( 'nazwa' => 'Firma', 'nip' => '6462405906', 'ulica' => 'Długa 2', 'kod' => '00-001', 'miasto' => 'Warszawa' );
$k = $fz_od_nowa();
fz_sklep_zamowienie( 1, array( 'dokument' => array( 'faktura' => $fz_firma ) ) );
$fz_wplata( 1 );
$k->awaria = array( array( 409, 'BRAK_PROGRAMU_KSIEGOWEGO', 'Firma nie ma połączonego programu księgowego.' ) );
$fz_przebieg();
t_assert( 'faktura z kasy, program księgowy niepodpięty → czeka z powodem, bez potwierdzenia', array( $fz_w( 1 ), $fz_w( 1, 'faktura' )['stan'], $fz_w( 1, 'faktura' )['proby'] ), array( null, 'czeka', 1 ) );
$fz_przebieg();
t_assert( '…po podpięciu wychodzi faktura z danymi firmy', array( $fz_w( 1, 'faktura' )['numer'], $k->przyjete()[0]['nabywca']['nip'], end( $GLOBALS['fz_maile'] )['plik'] ), array( 'FV/1/12/2026', '6462405906', 'faktura-FV-1-12-2026.pdf' ) );

$k = $fz_od_nowa();
fz_sklep_zamowienie( 1 );
$fz_wplata( 1 );
$fz_przebieg();
$w = FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 1, 'faktura', $fz_firma );
t_assert( 'faktura po potwierdzeniu: ten sam identyfikator (Kwitek zastępuje), potwierdzenie oznaczone jako zastąpione', array( $w['stan'], $k->przyjete()[0]['zewnetrznyId'] === $k->przyjete()[1]['zewnetrznyId'], $fz_w( 1 )['stan'] ), array( 'wystawiony', true, 'zastapiony' ) );
$fz_dwa = array( FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 1, 'faktura', $fz_firma ), FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 1, 'potwierdzenie' ) );
t_assert( 'error: druga faktura i potwierdzenie obok faktury → odmowa, nic nie idzie do Kwitka', array( is_wp_error( $fz_dwa[0] ), is_wp_error( $fz_dwa[1] ), count( $k->dokumenty ) ), array( true, true, 2 ) );
fz_sklep_zamowienie( 2, array( 'status' => 'pending' ) );
$fz_nie = FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 2, 'potwierdzenie' );
t_assert( 'error: dokument do nieopłaconego zamówienia → odmowa bez śladu w kolejce', array( is_wp_error( $fz_nie ), $fz_w( 2 ) ), array( true, null ) );
fz_sklep_zamowienie( 3, array( 'oplacone' => '2026-01-01 10:00:00' ) );
t_assert( 'zamówienie sprzed podłączenia: przyciskiem wolno', FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 3, 'potwierdzenie' )['stan'], 'wystawiony' );

/* --- zamówienie WooCommerce → metoda płatności */
t_assert( 'metoda płatności WooCommerce → słownik Kwitka; nieznana i pusta = przelew', array_map( array( 'FotoZlecenia_Dokumenty_Dane', 'platnosc_woo' ), array( 'stripe', 'stripe_blik', 'bacs', 'cod', '' ) ), array( 'karta', 'blik', 'przelew', 'gotowka', 'przelew' ) );

/* --- opis na liście */
require_once dirname( __DIR__ ) . '/admin/class-fz-dokumenty-panel.php';
$fz_st = static fn ( array $x ): string => FotoZlecenia_Dokumenty_Panel::stan_tekst( $x + array( 'stan' => 'czeka', 'mail' => '', 'blad' => '' ), '11.12 14:30' );
t_assert( 'stan słowami: kolejka, awaria z godziną próby, wysłane, odmowa z powodem', array( $fz_st( array() ), $fz_st( array( 'blad' => 'Kwitek nie odpowiada.' ) ), $fz_st( array( 'stan' => 'wystawiony', 'mail' => 'wyslany' ) ), $fz_st( array( 'stan' => 'blad', 'blad' => 'Zły NIP.' ) ) ), array( 'czeka na wystawienie', 'czeka na wystawienie, następna próba 11.12 14:30. Kwitek nie odpowiada.', 'wysłane do klienta', 'nie wystawiono. Zły NIP.' ) );
$fz_gl = static fn ( array $w ): ?string => FotoZlecenia_Dokumenty_Panel::glowny( $w )['rodzaj'] ?? null;
t_assert( 'na liście obowiązuje faktura, a anulowana faktura ustępuje potwierdzeniu', array( $fz_gl( array( 'potwierdzenie' => array( 'rodzaj' => 'potwierdzenie', 'stan' => 'zastapiony' ), 'faktura' => array( 'rodzaj' => 'faktura', 'stan' => 'czeka' ) ) ), $fz_gl( array( 'potwierdzenie' => array( 'rodzaj' => 'potwierdzenie', 'stan' => 'wystawiony' ), 'faktura' => array( 'rodzaj' => 'faktura', 'stan' => 'anulowany' ) ) ), $fz_gl( array() ) ), array( 'faktura', 'potwierdzenie', null ) );

/* --- 2.20.0: zamówienie z kilku sesji (części z jednym numerem, wspólna kasa) → jeden dokument na wpłatę */
$k       = $fz_od_nowa();
$czesci  = array( array( 'id' => 21, 'sesja' => 'Zimowa 2025', 'kwota' => 3500 ), array( 'id' => 22, 'sesja' => 'Wiosenna 2026', 'kwota' => 3000 ) );
$wspolne = array( 'numer' => '900', 'czesci' => $czesci, 'email' => 'rodzic@example.com', 'dokument' => array( 'kwota' => 6500 ) );
fz_sklep_zamowienie( 21, $wspolne + array( 'sesja' => 'Zimowa 2025', 'kwota' => 3500 ) );
fz_sklep_zamowienie( 22, $wspolne + array( 'sesja' => 'Wiosenna 2026', 'kwota' => 3000 ) );
fz_sklep_zamowienie( 1 );
$GLOBALS['fz_zamowienia'][21]['linie'] = array( array( 'nazwa' => 'Odbitka', 'format' => '15×23', 'sztuki' => 2, 'kwota' => 3500 ) );
$GLOBALS['fz_zamowienia'][22]['linie'] = array( array( 'nazwa' => 'Odbitka', 'format' => '15×23', 'sztuki' => 1, 'kwota' => 2000 ), array( 'nazwa' => 'JPG', 'sztuki' => 1, 'kwota' => 1000 ) );
t_assert( 'klucz wpłaty: każda część → pierwsza; zamówienie z jednej sesji i takie, którego już nie ma → to samo id', array( FotoZlecenia_Dokumenty_Dane::wplata( 21 ), FotoZlecenia_Dokumenty_Dane::wplata( 22 ), FotoZlecenia_Dokumenty_Dane::wplata( 1 ), FotoZlecenia_Dokumenty_Dane::wplata( 999 ) ), array( 21, 21, 1, 999 ) );
$fz_wplata( 22 ); // FotoWybór ogłasza wpłatę każdej części.
$fz_wplata( 21 );
t_assert( 'wpłata za zamówienie z dwóch sesji: jeden wiersz w kolejce, pod pierwszą częścią', array( array_values( array_column( FotoZlecenia_Dokumenty_Baza::$wiersze, 'zamowienie' ) ), $fz_w( 22 ) ), array( array( 21 ), null ) );
$fz_przebieg();
$p = $k->przyjete();
t_assert( 'jeden dokument i jeden mail: pozycje obu części scalone po nazwie, suma = cała wpłata, jeden numer', array( count( $p ), count( $GLOBALS['fz_maile'] ), $p[0]['numerZamowienia'], $p[0]['sumaBruttoGrosze'], array_map( static fn ( array $x ): array => array( $x['nazwa'], $x['ilosc'], $x['wartoscBruttoGrosze'] ), $p[0]['pozycje'] ), $p[0]['zewnetrznyId'] ), array( 1, 1, '900', 6500, array( array( 'Odbitka 15×23', 3, 5500 ), array( 'JPG', 1, 1000 ) ), 'sesje.example-galeria-21' ) );
$w22 = FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 22, 'potwierdzenie' );
t_assert( 'error: „Wystaw potwierdzenie” wołane dla drugiej części nie robi drugiego dokumentu (ten sam klucz wpłaty)', array( $w22 instanceof WP_Error ? $w22->get_error_message() : $w22, count( $k->dokumenty ) ), array( 'Potwierdzenie do tego zamówienia już jest (albo czeka na wystawienie).', 1 ) );
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 22 ); // Zwrot też ogłasza każda część.
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 21 );
$fz_przebieg();
t_assert( 'zwrot całej wpłaty anuluje ten jeden dokument', array( $fz_w( 21 )['stan'], array_values( array_column( $k->dokumenty, 'status' ) ) ), array( 'anulowany', array( 'ANULOWANE' ) ) );

/* --- 2.20.0: druk — zaznaczona jedna część dociąga pozostałe */
$fz_ids = static fn ( array $ids ): array => array_column( FotoZlecenia_Galerie::z_czesciami( array_values( array_intersect_key( $GLOBALS['fz_zamowienia'], array_flip( $ids ) ) ) ), 'id' );
t_assert( 'druk: zaznaczona jedna część dociąga drugą (jedna wpłata = jedna paczka do klienta)', array( $fz_ids( array( 22 ) ), $fz_ids( array( 21 ) ) ), array( array( 22, 21 ), array( 21, 22 ) ) );
t_assert( 'druk: obie części zaznaczone albo zamówienie z jednej sesji → lista bez zmian', array( $fz_ids( array( 21, 22 ) ), $fz_ids( array( 1 ) ), $fz_ids( array() ) ), array( array( 21, 22 ), array( 1 ), array() ) );
