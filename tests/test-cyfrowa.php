<?php
/**
 * Wersja elektroniczna do zamówienia z wydrukiem (2.27.0): które zamówienia dostają przycisk, jakie zdjęcia idą do
 * FotoDostępu, kiedy odmowa i co fotograf widzi po wydaniu. Wydanie (kopie na NAS-ie, link, mail): FotoDostęp 0.3.9,
 * tests/test-fotodostep-wydanie-reczne.php w repo FotoPanelu; przycisk na liście: staging.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-cyfrowa.php';

$zd  = static fn ( int $id, string $plik = 'Motylki/Franciszek M/004.jpg' ): array => array( 'id' => $id, 'plik' => $plik, 'sztuki' => 2 );
$zam = array(
	'id'      => 142,
	'numer'   => '139',
	'status'  => 'paid',
	'email'   => 'klient@example.com',
	'wydanie' => '',
	'linie'   => array(
		array( 'rodzaj' => 'odbitka', 'dziecko' => 'Motylki/Franciszek M', 'zdjecia' => array( $zd( 11 ), $zd( 12 ) ) ),
		array( 'rodzaj' => 'odbitka', 'dziecko' => 'Motylki/Franciszek M', 'zdjecia' => array( $zd( 11 ) ) ),
		array( 'rodzaj' => 'dodatek', 'dziecko' => '', 'zdjecia' => array() ),
	),
);

echo "-- które zamówienia i jakie zdjęcia --\n";
t_assert( 'opłacone z odbitkami → przycisk', FotoZlecenia_Cyfrowa::dotyczy( $zam ), true );
t_assert( 'error: nieopłacone, anulowane, same JPG (te wydaje automat po wpłacie), same dodatki → bez przycisku', array( FotoZlecenia_Cyfrowa::dotyczy( array( 'status' => 'pending' ) + $zam ), FotoZlecenia_Cyfrowa::dotyczy( array( 'status' => 'cancelled' ) + $zam ), FotoZlecenia_Cyfrowa::dotyczy( array( 'linie' => array( array( 'rodzaj' => 'cyfrowa', 'dziecko' => '', 'zdjecia' => array( $zd( 11 ) ) ) ) ) + $zam ), FotoZlecenia_Cyfrowa::dotyczy( array( 'linie' => array( $zam['linie'][2] ) ) + $zam ) ), array( false, false, false, false ) );
t_assert( 'zdjęcia: każde raz, z wszystkich pozycji', FotoZlecenia_Cyfrowa::zdjecia( $zam ), array( 11, 12 ) );
t_assert( 'error: zdjęcie usunięte z galerii (pusty plik) nie idzie do wydania', FotoZlecenia_Cyfrowa::zdjecia( array( 'linie' => array( array( 'rodzaj' => 'odbitka', 'dziecko' => '', 'zdjecia' => array( $zd( 11 ), $zd( 13, '' ) ) ) ) ) + $zam ), array( 11 ) );
t_assert( 'etykieta wydania: dziecko z pierwszej pozycji ze zdjęciami (nazwa folderu na NAS-ie)', FotoZlecenia_Cyfrowa::etykieta( array( 'linie' => array( $zam['linie'][2], $zam['linie'][0] ) ) + $zam ), 'Motylki/Franciszek M' );

echo "-- odmowa przed wydaniem --\n";
t_assert( 'opłacone, z adresem, FotoDostęp jest → można', FotoZlecenia_Cyfrowa::odmowa( $zam, true ), null );
t_assert( 'error: bez FotoDostępu 0.3.9', FotoZlecenia_Cyfrowa::odmowa( $zam, false ), 'Wersję elektroniczną wysyła FotoDostęp 0.3.9 lub nowszy — zaktualizuj go w FotoPanelu.' );
t_assert( 'error: bez adresu klienta — link nie miałby dokąd pójść', FotoZlecenia_Cyfrowa::odmowa( array( 'email' => '' ) + $zam, true ), 'Zamówienie nie ma adresu e-mail klienta — link nie miałby dokąd pójść.' );
t_assert( 'error: nieopłacone (żądanie spoza listy)', FotoZlecenia_Cyfrowa::odmowa( array( 'status' => 'pending' ) + $zam, true ), 'Wersję elektroniczną wyślesz po opłaceniu zamówienia z wydrukiem.' );
t_assert( 'error: cofnięte wydanie (zwrot)', FotoZlecenia_Cyfrowa::odmowa( array( 'wydanie' => 'revoked' ) + $zam, true ), 'Zamówienie zostało zwrócone — wersji elektronicznej nie wysyłam.' );

echo "-- co fotograf widzi po kliknięciu --\n";
$link = 'https://nas.example/share.cgi?ssid=abc';
$w    = static fn ( string $plan, string $stan, string $blad = '' ): array => array( 'plan' => $plan, 'state' => $stan, 'error' => $blad, 'link' => 'done' === $stan ? $link : '', 'expires_at' => 1829000000 );
t_assert( 'wysłane teraz: mail z linkiem, termin, link do skopiowania, stan „wysłana”', FotoZlecenia_Cyfrowa::komunikat( $w( 'create', 'done' ), '22.12.2027' ), array( 'typ' => 'ok', 'tekst' => 'Wysłane — klient dostał mail z linkiem do zdjęć, ważnym do 22.12.2027.', 'link' => $link, 'stan' => 'wysłana' ) );
t_assert( 'dołożone do kupionej cyfrowej: ten sam komunikat (mail z tym samym linkiem)', FotoZlecenia_Cyfrowa::komunikat( $w( 'extend', 'done' ), '22.12.2027' )['typ'], 'ok' );
t_assert( 'error: już wysłane — bez drugiego maila, link do wklejenia w wiadomości', FotoZlecenia_Cyfrowa::komunikat( $w( 'already', 'done' ), '22.12.2027' ), array( 'typ' => 'info', 'tekst' => 'Ta wersja elektroniczna już poszła do klienta — drugiego maila nie wysyłam. Link, ważny do 22.12.2027, wkleisz w wiadomości:', 'link' => $link, 'stan' => 'wysłana' ) );
t_assert( 'error: NAS nie odpowiedział za pierwszym razem — FotoDostęp ponowi, mail pójdzie sam', FotoZlecenia_Cyfrowa::komunikat( $w( 'create', 'pending', 'NAS nie odpowiada' ), '' ), array( 'typ' => 'info', 'tekst' => 'Kopiowanie na NAS nie wyszło (NAS nie odpowiada). FotoDostęp spróbuje znowu za kilka minut — mail pójdzie sam, gdy link będzie gotowy.', 'link' => '', 'stan' => 'w przygotowaniu' ) );
t_assert( 'error: po wszystkich próbach — błąd z powodem i co zrobić', FotoZlecenia_Cyfrowa::komunikat( $w( 'extend', 'error', 'kopia padła' ), '' ), array( 'typ' => 'blad', 'tekst' => 'Wysyłka nie wyszła: kopia padła. Sprawdź połączenie z NAS-em w FotoPanelu i kliknij jeszcze raz.', 'link' => '', 'stan' => 'błąd — kliknij, żeby ponowić' ) );
t_assert( 'error: wysyłka już trwa (drugie kliknięcie, inne okno) albo inna w toku', array( FotoZlecenia_Cyfrowa::komunikat( $w( 'already', 'pending' ), '' )['tekst'], FotoZlecenia_Cyfrowa::komunikat( $w( 'busy', 'pending' ), '' )['tekst'] ), array( 'Wysyłka tego zamówienia już trwa — mail pójdzie sam.', 'Inna wysyłka tego zamówienia jest w toku — kliknij jeszcze raz za kilka minut.' ) );
t_assert( 'stan przy przycisku z pola `wydanie` listy; bez wydania — pusto', array_map( array( 'FotoZlecenia_Cyfrowa', 'stan' ), array( 'done', 'pending', 'revoked', '', 'cos' ) ), array( 'wysłana', 'w przygotowaniu', 'cofnięta (zwrot)', '', '' ) );
