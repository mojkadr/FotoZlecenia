<?php
/**
 * Próba kolejki dokumentów na PRAWDZIWYM Kwitku (2.18.0), bez WordPressa: sklep z tests/stubs/sklep.php, żądania po
 * HTTP. Uruchamia ją kwitek.mjs — stawia Kwitka z testową bazą i atrapą fakturowni i podaje klucze dwóch firm: bez
 * programu księgowego i z programem. Nie puszczać na kwitek.work — powstałyby prawdziwe dokumenty.
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/stubs/sklep.php';

$adres = (string) getenv( 'KWITEK_ADRES' );
if ( 0 !== strpos( $adres, 'http://127.0.0.1:' ) ) {
	exit( "Próba działa tylko na lokalnym Kwitku (uruchom kwitek.mjs).\n" );
}
$gubi = false; // true = Kwitek dostaje żądanie, sklep nie dostaje odpowiedzi.
$GLOBALS['fz_http'] = static function ( string $url, array $a ) use ( &$gubi ): mixed {
	$nagl  = array_map( static fn ( string $k, string $v ): string => "$k: $v", array_keys( $a['headers'] ), $a['headers'] );
	$tresc = file_get_contents( $url, false, stream_context_create( array( 'http' => array( 'method' => $a['method'], 'header' => implode( "\r\n", $nagl ), 'content' => $a['body'] ?? '', 'timeout' => $a['timeout'], 'ignore_errors' => true ) ) ) );
	preg_match( '#^HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m );
	return $gubi || false === $tresc ? new WP_Error( 'http_request_failed', 'odpowiedź zgubiona' ) : array( 'code' => (int) ( $m[1] ?? 0 ), 'body' => $tresc );
};
$bledy = 0;
function sprawdz( string $opis, mixed $jest, mixed $ma_byc ): void {
	global $bledy;
	$ok     = $jest === $ma_byc;
	$bledy += $ok ? 0 : 1;
	echo ( $ok ? '  OK   ' : '  FAIL ' ) . $opis . ( $ok ? '' : ' — jest ' . var_export( $jest, true ) ) . "\n";
}
function podlacz( string $klucz ): array {
	FotoZlecenia_Kwitek::zapisz( (string) getenv( 'KWITEK_ADRES' ), $klucz, false, true );
	return FotoZlecenia_Kwitek::sprawdz();
}
function wiersz( int $id, string $rodzaj = 'potwierdzenie' ): ?array { return FotoZlecenia_Dokumenty_Baza::zamowienia( 'galeria', $id )[ $rodzaj ] ?? null; }
function w_kwitku( int $id ): string { return FotoZlecenia_Kwitek::znajdz( wiersz( $id )['zewnetrzny_id'] )['status'] ?? 'brak'; }
function przebieg(): void {
	foreach ( array_keys( FotoZlecenia_Dokumenty_Baza::$wiersze ) as $id ) {
		FotoZlecenia_Dokumenty_Baza::$wiersze[ $id ]['nastepna'] = '2026-01-01 00:00:00';
	}
	FotoZlecenia_Dokumenty_Kolejka::przebieg();
}
function wplata( int $id, array $zmiany = array() ): void {
	fz_sklep_zamowienie( $id, $zmiany );
	FotoZlecenia_Dokumenty_Kolejka::oplacone( array( 'module' => 'fotowybor', 'id' => $id ) );
}

$bez_programu = (string) getenv( 'KWITEK_KLUCZ' );
$zly          = podlacz( 'kw_' . str_repeat( 'x', 43 ) );
sprawdz( 'zły klucz → brak połączenia z powodem od Kwitka', array( $zly['ok'], FotoZlecenia_Kwitek::ustawienia()['firma'] ), array( false, '' ) );
$dobry = podlacz( $bez_programu );
sprawdz( 'dobry klucz → nazwa firmy i NIP', array( $dobry['ok'], FotoZlecenia_Kwitek::ustawienia()['firma'] ), array( true, 'Próbna zwolniona (NIP 6462405906)' ) );

wplata( 1, array( 'linie' => array( array( 'nazwa' => "Karta Folio BOX — „biała”\tramka" ) ), 'dokument' => array( 'kwota' => 6999 ) ) ); // 1 gr rabatu, cudzysłowy, tabulator.
przebieg();
sprawdz( 'wpłata → potwierdzenie z numerem i mail z prawdziwym PDF-em', array( wiersz( 1 )['stan'], preg_match( '#^PS/\d+/\d{2}/\d{4}$#', wiersz( 1 )['numer'] ), wiersz( 1 )['mail'], strlen( end( $GLOBALS['fz_maile'] )['pdf'] ) > 1000 ), array( 'wystawiony', 1, 'wyslany', true ) );

wplata( 2 );
$gubi = true;
przebieg();
$gubi = false;
sprawdz( 'odpowiedź zgubiona → u nas czeka, w Kwitku dokument już jest', array( wiersz( 2 )['stan'], w_kwitku( 2 ) ), array( 'czeka', 'WYSTAWIONE' ) );
przebieg();
sprawdz( 'ponowienie → ten sam dokument, nie drugi', wiersz( 2 )['numer'], FotoZlecenia_Kwitek::znajdz( wiersz( 2 )['zewnetrzny_id'] )['numer'] );

$GLOBALS['fz_zamowienia'][1]['status'] = 'cancelled';
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 1 );
przebieg();
sprawdz( 'zwrot → anulowane w Kwitku', array( wiersz( 1 )['stan'], w_kwitku( 1 ) ), array( 'anulowany', 'ANULOWANE' ) );
$GLOBALS['fz_zamowienia'][1]['status'] = 'paid';
FotoZlecenia_Dokumenty_Kolejka::oplacone( array( 'module' => 'fotowybor', 'id' => 1 ) );
przebieg();
sprawdz( 'ponowna wpłata → nowy ważny dokument', array( wiersz( 1 )['stan'], w_kwitku( 1 ) ), array( 'wystawiony', 'WYSTAWIONE' ) );
wplata( 3 );
$gubi = true;
przebieg();
$gubi = false;
$GLOBALS['fz_zamowienia'][3]['status'] = 'cancelled';
FotoZlecenia_Dokumenty_Kolejka::cofniete( 'fotowybor', 3 );
przebieg();
sprawdz( 'zgubiona odpowiedź, potem zwrot → dokument odnaleziony i anulowany', array( wiersz( 3 )['stan'], w_kwitku( 3 ) ), array( 'anulowany', 'ANULOWANE' ) );

$firma = array( 'nazwa' => 'Papiernik sp. z o.o.', 'nip' => '5252248481', 'ulica' => 'Długa 2', 'kod' => '00-001', 'miasto' => 'Warszawa' );
wplata( 4, array( 'dokument' => array( 'faktura' => $firma ) ) );
przebieg();
sprawdz( 'faktura bez programu księgowego → czeka', array( wiersz( 4, 'faktura' )['stan'], wiersz( 4, 'faktura' )['proby'] ), array( 'czeka', 1 ) );

podlacz( (string) getenv( 'KWITEK_KLUCZ_KSIEGOWY' ) );
przebieg();
sprawdz( 'program podpięty, ale nie odpowiada → dalej czeka', array( wiersz( 4, 'faktura' )['stan'], wiersz( 4, 'faktura' )['proby'] ), array( 'czeka', 2 ) );
przebieg();
sprawdz( 'ponowienie → faktura i PDF w mailu', array( wiersz( 4, 'faktura' )['stan'], wiersz( 4, 'faktura' )['mail'] ), array( 'wystawiony', 'wyslany' ) );
wplata( 5 );
przebieg();
$faktura = FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 5, 'faktura', $firma );
sprawdz( 'faktura z panelu po potwierdzeniu → od razu, potwierdzenie zastąpione u nas i w Kwitku', array( $faktura['stan'], $faktura['mail'], wiersz( 5 )['stan'], w_kwitku( 5 ) ), array( 'wystawiony', 'wyslany', 'zastapiony', 'ZASTAPIONE_FAKTURA' ) );
$nic = FotoZlecenia_Dokumenty_Kolejka::zlec( 'galeria', 5, 'potwierdzenie' );
sprawdz( 'potwierdzenie obok faktury → odmowa', is_wp_error( $nic ), true );

echo 0 === $bledy ? "PRÓBA ZALICZONA\n" : "PRÓBA NIEZALICZONA: $bledy\n";
exit( 0 === $bledy ? 0 : 1 );
