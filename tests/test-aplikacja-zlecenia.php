<?php
/**
 * Aplikacja na telefon (2.14.0) — czysta logika zakładek „Pakowanie” i „Wiadomości”: co z opłaconego zamówienia
 * trafia do pakowania (odbitki i dodatki ze zdjęciami — bez wersji cyfrowej, która wysyła się sama), lista wątków
 * z odpowiedziami klientów, wątek jednego zamówienia i dostęp telefonu do miniatur. API i ekrany: E2E
 * (tests/e2e/aplikacja-zlecenia.e2e.js). Dane fikcyjne.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-czesci.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-galerie.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-aplikacja-zlecenia.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-realizacja.php'; // 2.26.0: odbiór na karcie pakowania.

$az_zdjecie = static fn ( int $id, string $plik, int $sztuki ): array => array( 'id' => $id, 'plik' => $plik, 'sztuki' => $sztuki, 'miniatura' => '' === $plik ? '' : "https://sklep.example/?fotopanel_file={$id}&v=thumb", 'kwota' => 2500 );
$az_zam     = array(
	'id' => 146, 'numer' => '103', 'status' => 'paid', 'kwota' => 14500, 'utworzone' => '2026-12-02 07:53:00', 'oplacone' => '2026-12-02 13:14:00', 'sesja' => 'Motylki — sesja zimowa', 'folder' => '/MójKadr/SESJE/Motylki',
	'klient' => 'Antoni G, Zosia G', 'email' => 'rodzic@example.com', 'telefon' => '600100200', 'wydanie' => 'done',
	'linie' => array(
		array( 'rodzaj' => 'cyfrowa', 'nazwa' => 'Wersja cyfrowa', 'format' => 'JPG', 'dziecko' => 'Motylki/Antoni G', 'sztuki' => 2, 'kwota' => 7000, 'zdjecia' => array( $az_zdjecie( 11, 'Motylki/Antoni G/01_Antoni G.jpg', 1 ), $az_zdjecie( 12, 'Motylki/Antoni G/02_Antoni G.jpg', 1 ) ) ),
		array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka', 'format' => '15×23', 'dziecko' => 'Motylki/Antoni G', 'sztuki' => 3, 'kwota' => 4500, 'zdjecia' => array( $az_zdjecie( 11, 'Motylki/Antoni G/01_Antoni G.jpg', 2 ), $az_zdjecie( 13, '', 1 ) ) ),
		array( 'rodzaj' => 'pakiet', 'nazwa' => 'Pakiet Folio', 'format' => '', 'dziecko' => 'Motylki/Zosia G', 'sztuki' => 1, 'kwota' => 3000, 'zdjecia' => array() ),
		array( 'rodzaj' => 'dodatek', 'nazwa' => 'Karta Folio (w pakiecie)', 'format' => '', 'dziecko' => 'Motylki/Zosia G', 'sztuki' => 1, 'kwota' => 0, 'zdjecia' => array( $az_zdjecie( 21, 'Motylki/Zosia G/05_Zosia G.jpg', 1 ) ) ),
		array( 'rodzaj' => 'dodatek', 'nazwa' => 'Pudełko Folio BOX', 'format' => '', 'dziecko' => '', 'sztuki' => 1, 'kwota' => 0, 'zdjecia' => array() ),
	),
);
$az_podglad = static fn ( int $id ): string => "https://sklep.example/?fotopanel_file={$id}&v=preview";
$az_karta   = FotoZlecenia_Aplikacja_Zlecenia::pakowanie( $az_zam, 'Opłacone', '02.12', 1, $az_podglad );

/* --- pakowanie */
t_assert( 'karta pakowania: numer, dzieci, sesja, dzień wpłaty, status, liczba nowych odpowiedzi, czy da się napisać', array( $az_karta['id'], $az_karta['numer'], $az_karta['klient'], $az_karta['sesja'], $az_karta['kiedy'], $az_karta['status'], $az_karta['nowe'], $az_karta['pisz'] ), array( 146, '103', 'Antoni G, Zosia G', 'Motylki — sesja zimowa', '02.12', 'Opłacone', 1, true ) );
t_assert( 'do pakowania idą odbitki i dodatki; wersja cyfrowa i nagłówek pakietu — nie', array_column( $az_karta['linie'], 'nazwa' ), array( 'Odbitka 15×23', 'Karta Folio (w pakiecie)', 'Pudełko Folio BOX' ) );
t_assert( 'liczba sztuk do spakowania bez cyfrowej i bez nagłówka pakietu', $az_karta['sztuk'], 5 );
t_assert( 'linia: dziecko bez ścieżki oddziału, sztuki, zdjęcia z nazwą pliku, liczbą odbitek, miniaturą i podglądem', $az_karta['linie'][0], array( 'nazwa' => 'Odbitka 15×23', 'dziecko' => 'Antoni G', 'sztuki' => 3, 'zdjecia' => array( array( 'plik' => '01_Antoni G.jpg', 'sztuki' => 2, 'miniatura' => 'https://sklep.example/?fotopanel_file=11&v=thumb', 'podglad' => 'https://sklep.example/?fotopanel_file=11&v=preview' ), array( 'plik' => '', 'sztuki' => 1, 'miniatura' => '', 'podglad' => '' ) ) ) );
t_assert( 'dodatek bez zdjęć (pudełko) zostaje na liście — też trzeba go włożyć do paczki', $az_karta['linie'][2], array( 'nazwa' => 'Pudełko Folio BOX', 'dziecko' => '', 'sztuki' => 1, 'zdjecia' => array() ) );
t_assert( 'karta nie zdradza ścieżek NAS-a, kwot ani danych kontaktowych klienta', array( str_contains( (string) json_encode( $az_karta ), 'MójKadr' ), str_contains( (string) json_encode( $az_karta ), 'rodzic@' ), str_contains( (string) json_encode( $az_karta ), '600100200' ), isset( $az_karta['kwota'] ) ), array( false, false, false, false ) );
$az_jpg = array( 'linie' => array( $az_zam['linie'][0] ) ) + $az_zam;
t_assert( 'error: zamówienie z samą wersją cyfrową nie trafia do pakowania', FotoZlecenia_Aplikacja_Zlecenia::pakowanie( $az_jpg, 'Opłacone', '02.12', 0, $az_podglad ), null );
t_assert( 'error: zamówienie bez linii albo z samym nagłówkiem pakietu → nic do pakowania', array( FotoZlecenia_Aplikacja_Zlecenia::pakowanie( array( 'linie' => array() ) + $az_zam, 'Opłacone', '', 0 ), FotoZlecenia_Aplikacja_Zlecenia::pakowanie( array( 'linie' => array( $az_zam['linie'][2] ) ) + $az_zam, 'Opłacone', '', 0 ) ), array( null, null ) );
$az_bez = FotoZlecenia_Aplikacja_Zlecenia::pakowanie( array( 'email' => '' ) + $az_zam, 'W realizacji', '02.12', 0 );
t_assert( 'error: bez adresu klienta nie da się napisać; bez funkcji podglądu zdjęcie ma samą miniaturę', array( $az_bez['pisz'], $az_bez['linie'][0]['zdjecia'][0]['podglad'], $az_bez['status'] ), array( false, '', 'W realizacji' ) );
t_assert( 'w pakowaniu zostają zamówienia opłacone i w realizacji; zrealizowane znikają', array( FotoZlecenia_Aplikacja_Zlecenia::do_spakowania( 'oplacone' ), FotoZlecenia_Aplikacja_Zlecenia::do_spakowania( 'w_realizacji' ), FotoZlecenia_Aplikacja_Zlecenia::do_spakowania( 'zrealizowane' ) ), array( true, true, false ) );

/* --- wiadomości: lista wątków */
$az_wiersze = array(
	array( 'galeria_id' => 146, 'numer' => '103', 'nowe' => 2, 'ostatnia' => '2026-12-04 21:10:00', 'tresc' => "Dzień dobry,\n\ndziękuję, link doszedł.   Pozdrawiam", 'od_klienta' => true ),
	array( 'galeria_id' => 150, 'numer' => '107', 'nowe' => 0, 'ostatnia' => '2026-12-03 09:00:00', 'tresc' => str_repeat( 'ą', 200 ), 'od_klienta' => false ),
	array( 'galeria_id' => 999, 'numer' => '55', 'nowe' => 0, 'ostatnia' => '2026-11-01 09:00:00', 'tresc' => 'Stara wiadomość', 'od_klienta' => false ),
);
$az_watki = FotoZlecenia_Aplikacja_Zlecenia::watki( $az_wiersze, array( $az_zam, array( 'id' => 150, 'klient' => 'Jan K', 'sesja' => 'Biedronki' ) + $az_zam ), static fn ( string $gmt ): string => substr( $gmt, 8, 2 ) . '.' . substr( $gmt, 5, 2 ) );
t_assert( 'wątek z odpowiedzią klienta: numer, dzieci, sesja, dzień, skrót w jednej linii, liczba nowych', $az_watki[0], array( 'id' => 146, 'numer' => '103', 'klient' => 'Antoni G, Zosia G', 'sesja' => 'Motylki — sesja zimowa', 'kiedy' => '04.12', 'skrot' => 'Dzień dobry, dziękuję, link doszedł. Pozdrawiam', 'od_klienta' => true, 'nowe' => 2 ) );
t_assert( 'długa treść przycięta do skrótu z wielokropkiem; kolejność wątków jak z bazy', array( mb_strlen( $az_watki[1]['skrot'] ), mb_substr( $az_watki[1]['skrot'], -1 ), array_column( $az_watki, 'id' ) ), array( FotoZlecenia_Aplikacja_Zlecenia::SKROT + 1, '…', array( 146, 150, 999 ) ) );
t_assert( 'error: wątek zamówienia, którego kontrakt już nie zwraca — zostaje z numerem, bez dzieci i sesji', array( $az_watki[2]['numer'], $az_watki[2]['klient'], $az_watki[2]['sesja'] ), array( '55', '', '' ) );
t_assert( 'error: brak wątków → pusta lista', FotoZlecenia_Aplikacja_Zlecenia::watki( array(), array( $az_zam ), 'strval' ), array() );

/* --- wiadomości: jeden wątek */
$az_historia = array(
	array( 'kiedy' => '04.12.2026 21:10', 'kto' => 'rodzic@example.com', 'tresc' => 'Dziękuję, doszło.', 'ok' => null, 'od_klienta' => true ),
	array( 'kiedy' => '04.12.2026 20:54', 'kto' => 'Magda', 'tresc' => 'Wysłałam link jeszcze raz.', 'ok' => true, 'od_klienta' => false ),
	array( 'kiedy' => '04.12.2026 20:50', 'kto' => 'Magda', 'tresc' => 'Pierwsza próba', 'ok' => false ),
);
$az_watek = FotoZlecenia_Aplikacja_Zlecenia::watek( $az_zam, $az_historia, true );
t_assert( 'wątek: nagłówek zamówienia i wpisy od najstarszego (jak w komunikatorze), z autorem i stanem wysyłki', array( $az_watek['numer'], $az_watek['klient'], $az_watek['sesja'], $az_watek['pisz'], array_column( $az_watek['wpisy'], 'tresc' ), $az_watek['wpisy'][0] ), array( '103', 'Antoni G, Zosia G', 'Motylki — sesja zimowa', true, array( 'Pierwsza próba', 'Wysłałam link jeszcze raz.', 'Dziękuję, doszło.' ), array( 'kiedy' => '04.12.2026 20:50', 'kto' => 'Magda', 'tresc' => 'Pierwsza próba', 'od_klienta' => false, 'niewyslana' => true ) ) );
t_assert( 'odpowiedź klienta oznaczona; wysłana wiadomość nie jest „niewysłana”', array( $az_watek['wpisy'][2]['od_klienta'], $az_watek['wpisy'][2]['niewyslana'], $az_watek['wpisy'][1]['niewyslana'] ), array( true, false, false ) );
t_assert( 'error: zamówienie bez adresu klienta — wątek do czytania, bez pisania; pusta historia = pusta lista', array( FotoZlecenia_Aplikacja_Zlecenia::watek( $az_zam, array(), false )['pisz'], FotoZlecenia_Aplikacja_Zlecenia::watek( $az_zam, array(), false )['wpisy'] ), array( false, array() ) );

/* --- miniatury na telefonie */
t_assert( 'połączony telefon dostaje miniaturę i podgląd (rdzeń pyta tylko przy ważnym podpisie adresu)', array( FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( false, true, 'thumb' ), FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( false, true, 'preview' ) ), array( true, true ) );
t_assert( 'error: telefon niepołączony albo inny wariant pliku → bez dostępu', array( FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( false, false, 'thumb' ), FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( false, true, 'original' ), FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( null, false, 'preview' ) ), array( false, false, false ) );
t_assert( 'zgoda innego modułu zostaje (filtr niczego nie odbiera)', FotoZlecenia_Aplikacja_Zlecenia::plik_dla_urzadzenia( true, false, 'thumb' ), true );
