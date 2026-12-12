<?php
/**
 * Dokumenty sprzedaży z Kwitka (2.18.0), czysta logika: pozycje zgodne z wpłatą co do grosza, identyfikatory,
 * treść potwierdzenia i faktury, dane firmy, przerwy między próbami, stany po odpowiedzi i po cofnięciu zamówienia.
 * NIP 6462405906 ma poprawną sumę kontrolną (dane testowe).
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/wp-error.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-kwitek.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-dokumenty.php';

$dk_linia = static function ( string $n, int $ile, int $kwota ): array { return array( 'nazwa' => $n, 'ilosc' => $ile, 'kwota' => $kwota ); };
$dk_skrot = static function ( array $poz ): array { return array_map( static function ( $p ) { return array( $p['nazwa'], $p['ilosc'], $p['wartoscBruttoGrosze'] ); }, $poz ); };

/* --- pozycje */
$dk_poz = FotoZlecenia_Dokumenty::pozycje( array( $dk_linia( 'Odbitka 15×23', 2, 3500 ), $dk_linia( 'Odbitka 15×23', 1, 2500 ), $dk_linia( 'Odbitka 10×15 (w pakiecie)', 3, 0 ), $dk_linia( 'JPG', 1, 3500 ) ), 9500, '24' );
t_assert( 'pozycje: ta sama nazwa u dwójki dzieci scalona, składnik pakietu za 0 zł pominięty', $dk_skrot( $dk_poz ), array( array( 'Odbitka 15×23', 3, 6000 ), array( 'JPG', 1, 3500 ) ) );
t_assert( 'pozycje: sprzedawca zwolniony z VAT → każda pozycja „zw”', array_unique( array_column( $dk_poz, 'stawkaVat' ) ), array( 'zw' ) );
$dk_rabat = FotoZlecenia_Dokumenty::pozycje( array( $dk_linia( 'A', 1, 3333 ), $dk_linia( 'B', 1, 3333 ), $dk_linia( 'C', 1, 3334 ) ), 8999, '1' );
t_assert( 'rabat w kasie: różnica rozłożona proporcjonalnie, suma pozycji = wpłata co do grosza', array( $dk_skrot( $dk_rabat ), array_sum( array_column( $dk_rabat, 'wartoscBruttoGrosze' ) ) ), array( array( array( 'A', 1, 3000 ), array( 'B', 1, 2999 ), array( 'C', 1, 3000 ) ), 8999 ) ); // Ułamki: ,37 ,37 ,27 — grosz dla pierwszego największego.
$dk_sumy = array();
foreach ( array( 1, 2, 99, 7777, 123456, 99999999 ) as $dk_razem ) {
	$dk_sumy[] = array_sum( FotoZlecenia_Dokumenty::rozloz( array( 1, 2500, 999, 100000000 ), $dk_razem ) );
}
t_assert( 'podział: suma zawsze równa wpłacie, także 1 gr na cztery pozycje i milion złotych', $dk_sumy, array( 1, 2, 99, 7777, 123456, 99999999 ) );
t_assert( 'zamówienie bez wycenionych pozycji (spoza sklepu) → jedna pozycja zbiorcza na kwotę wpłaty', $dk_skrot( FotoZlecenia_Dokumenty::pozycje( array( $dk_linia( '01_AB_Zosia K.jpg', 2, 0 ) ), 5000, '2471' ) ), array( array( 'Usługa fotograficzna — zamówienie nr 2471', 1, 5000 ) ) );
$dk_duzo = array();
for ( $i = 0; $i < 201; $i++ ) {
	$dk_duzo[] = $dk_linia( "Pozycja $i", 1, 100 );
}
t_assert( 'error: ponad 200 różnych pozycji (granica Kwitka) → jedna zbiorcza', $dk_skrot( FotoZlecenia_Dokumenty::pozycje( $dk_duzo, 20100, '9' ) ), array( array( 'Usługa fotograficzna — zamówienie nr 9', 1, 20100 ) ) );
t_assert( 'error: enter i tabulator w nazwie (Kwitek odrzuca znaki sterujące) → spacja; nazwa przycięta do limitu w znakach', array( $dk_skrot( FotoZlecenia_Dokumenty::pozycje( array( $dk_linia( " Karta\tFolio\nBOX ", 1, 100 ) ), 100, '9' ) )[0][0], mb_strlen( FotoZlecenia_Dokumenty::pozycje( array( $dk_linia( str_repeat( 'ż', 300 ), 1, 100 ) ), 100, '9' )[0]['nazwa'] ) ), array( 'Karta Folio BOX', 180 ) );

/* --- identyfikator */
t_assert( 'identyfikator: strona, źródło i numer; ponowna wpłata po anulowaniu → nowy', array( FotoZlecenia_Dokumenty::zewnetrzny_id( 'Sesje.MojKadr.eu', 'galeria', 123 ), FotoZlecenia_Dokumenty::nastepny_id( 'sesje.mojkadr.eu-galeria-123' ), FotoZlecenia_Dokumenty::nastepny_id( 'sesje.mojkadr.eu-galeria-123/2' ) ), array( 'sesje.mojkadr.eu-galeria-123', 'sesje.mojkadr.eu-galeria-123/2', 'sesje.mojkadr.eu-galeria-123/3' ) );

/* --- treść zleceń */
$dk_zam = array( 'numer' => '1534', 'kupujacy' => 'Anna Nowak', 'kwota' => 3500, 'platnosc' => 'karta', 'linie' => array( $dk_linia( 'JPG', 1, 3500 ) ) );
$dk_p   = FotoZlecenia_Dokumenty::potwierdzenie( $dk_zam, 'x-galeria-1' );
t_assert( 'potwierdzenie: pola Kwitka, kupujący i numer zamówienia', array( array_keys( $dk_p ), $dk_p['kupujacy'], $dk_p['numerZamowienia'], $dk_p['sumaBruttoGrosze'] ), array( array( 'zewnetrznyId', 'numerZamowienia', 'kupujacy', 'pozycje', 'sumaBruttoGrosze' ), 'Anna Nowak', '1534', 3500 ) );
t_assert( 'error: kupujący nieznany → pole pominięte (Kwitek odrzuca pusty tekst)', array_key_exists( 'kupujacy', FotoZlecenia_Dokumenty::potwierdzenie( array( 'kupujacy' => '  ' ) + $dk_zam, 'x' ) ), false );
$dk_firma = array( 'nazwa' => 'Papiernik sp. z o.o.', 'nip' => '6462405906', 'ulica' => 'Długa 2', 'kod' => '00-001', 'miasto' => 'Warszawa' );
$dk_f     = FotoZlecenia_Dokumenty::faktura( $dk_zam, $dk_firma, 'x-galeria-1' );
t_assert( 'faktura: nabywca-firma z adresem, metoda płatności z zamówienia', array( $dk_f['nabywca'], $dk_f['metodaPlatnosci'], $dk_f['sumaBruttoGrosze'] ), array( array( 'rodzaj' => 'firma', 'nazwa' => 'Papiernik sp. z o.o.', 'nip' => '6462405906', 'adres' => array( 'ulica' => 'Długa 2', 'kodPocztowy' => '00-001', 'miasto' => 'Warszawa' ) ), 'karta', 3500 ) );

/* --- dane firmy z panelu */
t_assert( 'firma z formularza: NIP z myślnikami i kod bez myślnika → postać dla Kwitka', FotoZlecenia_Dokumenty::firma( array( 'nip' => '646-240-59-06', 'kod' => '00001' ) + $dk_firma ), $dk_firma );
t_assert( 'error: zły NIP, zły kod, brak nazwy, tablica w polu → komunikat, czego brakuje', array( FotoZlecenia_Dokumenty::firma( array( 'nip' => '6462405907' ) + $dk_firma ), FotoZlecenia_Dokumenty::firma( array( 'kod' => '0001' ) + $dk_firma ), FotoZlecenia_Dokumenty::firma( array( 'nazwa' => ' ' ) + $dk_firma ), FotoZlecenia_Dokumenty::firma( array( 'miasto' => array( 'x' ) ) + $dk_firma ) ), array( 'NIP jest niepoprawny — sprawdź cyfry.', 'Podaj kod pocztowy w postaci 00-000.', 'Podaj nazwę firmy.', 'Podaj miejscowość.' ) );

/* --- przerwy i stany */
t_assert( 'przerwy: 3 min, 10 min … 6 godzin i dalej co 6 godzin', array_map( array( 'FotoZlecenia_Dokumenty', 'przerwa' ), array( 1, 2, 3, 6, 50 ) ), array( 180, 600, 1800, 21600, 21600 ) );
$dk_teraz = gmmktime( 10, 0, 0, 12, 11, 2026 );
$dk_w     = array( 'rodzaj' => 'potwierdzenie', 'stan' => 'czeka', 'mail' => '', 'proby' => 0, 'zewnetrzny_id' => 'x-galeria-1', 'email' => 'rodzic@example.com', 'numer' => '', 'numer_zamowienia' => '1534' );
$dk_ok    = FotoZlecenia_Dokumenty::po_wystawieniu( $dk_w, array( 'id' => 'uuid-1', 'numer' => 'PS/1/12/2026', 'status' => 'WYSTAWIONE' ), $dk_teraz );
t_assert( 'wystawione → numer, mail do wysłania, treść z danymi klienta znika z kolejki', $dk_ok, array( 'kwitek_id' => 'uuid-1', 'numer' => 'PS/1/12/2026', 'blad' => '', 'proby' => 0, 'nastepna' => '2026-12-11 10:00:00', 'tresc' => '', 'stan' => 'wystawiony', 'mail' => 'czeka' ) );
t_assert( 'zamówienie bez adresu e-mail → wystawione, mail „brak”', FotoZlecenia_Dokumenty::po_wystawieniu( array( 'email' => '' ) + $dk_w, array( 'id' => 'a', 'numer' => 'n', 'status' => 'WYSTAWIONE' ), $dk_teraz )['mail'], 'brak' );
$dk_nie = FotoZlecenia_Dokumenty::po_wystawieniu( array( 'proby' => 1 ) + $dk_w, FotoZlecenia_Kwitek::blad( 0, 'SIEC', 'Kwitek nie odpowiada.' ), $dk_teraz );
t_assert( 'error: Kwitek nie odpowiada → stan bez zmian, druga próba za 10 minut, powód widoczny', $dk_nie, array( 'proby' => 2, 'nastepna' => '2026-12-11 10:10:00', 'blad' => 'Kwitek nie odpowiada.' ) );
t_assert( 'error: odmowa Kwitka → błąd bez ponawiania', FotoZlecenia_Dokumenty::po_wystawieniu( $dk_w, FotoZlecenia_Kwitek::blad( 409, 'INNA_TRESC', 'Inna treść.' ), $dk_teraz ), array( 'stan' => 'blad', 'blad' => 'Inna treść.' ) );
t_assert( 'do zamówienia jest już faktura → potwierdzenie zastąpione, bez maila', FotoZlecenia_Dokumenty::po_wystawieniu( $dk_w, FotoZlecenia_Kwitek::blad( 409, 'JEST_FAKTURA', 'x' ), $dk_teraz ), array( 'stan' => 'zastapiony', 'blad' => '', 'tresc' => '', 'mail' => '' ) );
$dk_anul = FotoZlecenia_Dokumenty::po_wystawieniu( $dk_w, array( 'id' => 'a', 'numer' => 'n', 'status' => 'ANULOWANE' ), $dk_teraz );
t_assert( 'error: Kwitek oddał anulowany dokument → klient nie dostaje go mailem', array( $dk_anul['stan'], $dk_anul['mail'] ), array( 'anulowany', '' ) );

/* --- cofnięte zamówienie */
$dk_cof = static function ( array $w ) use ( $dk_w, $dk_teraz ) { $z = FotoZlecenia_Dokumenty::po_cofnieciu( $w + $dk_w, $dk_teraz ); return null === $z ? null : $z['stan']; };
t_assert( 'zwrot: dokument, którego Kwitek jeszcze nie widział albo odmówił → od razu anulowany u nas', array( $dk_cof( array( 'zewnetrzny_id' => '' ) ), $dk_cof( array( 'stan' => 'blad' ) ) ), array( 'anulowany', 'anulowany' ) );
t_assert( 'zwrot: wystawiony i „nie wiadomo, czy powstał” → do anulowania w Kwitku', array( $dk_cof( array( 'stan' => 'wystawiony' ) ), $dk_cof( array( 'proby' => 2 ) ) ), array( 'do_anulowania', 'do_anulowania' ) );
t_assert( 'zwrot drugi raz, dokument zastąpiony fakturą → bez zmian', array( $dk_cof( array( 'stan' => 'anulowany' ) ), $dk_cof( array( 'stan' => 'do_anulowania' ) ), $dk_cof( array( 'stan' => 'zastapiony' ) ) ), array( null, null, null ) );
$dk_fv = FotoZlecenia_Dokumenty::po_cofnieciu( array( 'rodzaj' => 'faktura', 'stan' => 'wystawiony' ) + $dk_w, $dk_teraz );
t_assert( 'error: zwrot po fakturze → faktura zostaje, komunikat o korekcie (Kwitek faktur nie anuluje)', array( array_keys( $dk_fv ), strpos( $dk_fv['blad'], 'korektę' ) > 0 ), array( array( 'blad' ), true ) );
t_assert( 'zwrot w trakcie wystawiania faktury → błąd do sprawdzenia, bez ponawiania', $dk_cof( array( 'rodzaj' => 'faktura', 'proby' => 1 ) ), 'blad' );
t_assert( 'zwrot częściowy: wystawiony dokument zostaje z ostrzeżeniem, niewystawiony czeka na człowieka', array( FotoZlecenia_Dokumenty::po_czesciowym_zwrocie( array( 'numer' => 'PS/1' ) + $dk_w )['stan'], FotoZlecenia_Dokumenty::po_czesciowym_zwrocie( $dk_w )['stan'] ), array( 'wystawiony', 'blad' ) );
$dk_cz = static function ( array $w ) use ( $dk_w ) { $z = FotoZlecenia_Dokumenty::po_zwrocie_czesci( $w + $dk_w ); return null === $z ? null : ( $z['stan'] ?? 'stan bez zmian' ) . ' | ' . $z['blad']; };
t_assert( 'error: zwrot części (FotoWybór 0.2.22) przed wysłaniem do Kwitka → nie anulowany, czeka na człowieka', $dk_cz( array( 'zewnetrzny_id' => '' ) ), 'blad | Częściowy zwrot przed wystawieniem — dokumentu na pełną kwotę automat nie wystawi; sprzedaż rozlicz ręcznie.' );
t_assert( 'zwrot części po wystawieniu → ostrzeżenie od razu (przy fakturze o korekcie), bez kolejki i bez anulowania', array( $dk_cz( array( 'stan' => 'wystawiony' ) ), $dk_cz( array( 'stan' => 'wystawiony', 'rodzaj' => 'faktura' ) ) ), array( 'stan bez zmian | Częściowy zwrot po wystawieniu — dokument jest na pełną kwotę.', 'stan bez zmian | Częściowy zwrot po wystawieniu faktury — wystaw korektę w programie księgowym.' ) );
t_assert( 'error: zwrot części w trakcie wystawiania (Kwitek mógł już go wystawić), przy błędzie i w stanach końcowych → bez zmian', array( $dk_cz( array( 'proby' => 2 ) ), $dk_cz( array( 'stan' => 'blad' ) ), $dk_cz( array( 'stan' => 'do_anulowania' ) ), $dk_cz( array( 'stan' => 'anulowany', 'zewnetrzny_id' => '' ) ), $dk_cz( array( 'stan' => 'zastapiony' ) ) ), array( null, null, null, null, null ) );

/* --- plik i mail */
$dk_dok = array( 'numer' => 'PS/1/12/2026' ) + $dk_w;
t_assert( 'plik PDF: rodzaj i numer bez ukośników', array( FotoZlecenia_Dokumenty::plik( $dk_dok ), FotoZlecenia_Dokumenty::plik( array( 'rodzaj' => 'faktura', 'numer' => 'FV 12/2026/' ) + $dk_w ) ), array( 'potwierdzenie-PS-1-12-2026.pdf', 'faktura-FV-12-2026.pdf' ) );
t_assert( 'treść maila: rodzaj, numer dokumentu i zamówienia', FotoZlecenia_Dokumenty::tresc_maila( $dk_dok ), "Dzień dobry,\n\nw załączniku jest potwierdzenie sprzedaży nr PS/1/12/2026 do zamówienia #1534.\n\nDziękujemy za zakupy." );
