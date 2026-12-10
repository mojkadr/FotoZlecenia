<?php
/**
 * Zamówienie spoza sklepu — rodzaje (2.15.0): zwykłe (odbitki z kwotą), prywatne (odbitki dla rodziny i znajomych,
 * bez kwoty, poza raportem księgowym) i pliki RAW (wybrane pliki z folderu na NAS-ie, link przez FotoDostęp).
 * Sprawdzenie danych z formularza, folder przeglądarki NAS-a, wybór akcji wydania, wiersze raportu.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-qnap-client.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-zamowienie-reczne.php';
require_once dirname( __DIR__ ) . '/includes/class-accounting-table-generator.php';

$R = 'FotoZlecenia_Zamowienie_Reczne';

/* --- rodzaj i raport */
t_assert( 'rodzaj z formularza: zwykłe, prywatne, raw', array_map( array( $R, 'rodzaj' ), array( 'zwykle', 'prywatne', 'raw' ) ), array( 'zwykle', 'prywatne', 'raw' ) );
t_assert( 'error: nieznany rodzaj, pusty, tablica → zwykłe (z kwotą i w raporcie)', array_map( array( $R, 'rodzaj' ), array( 'gratis', '', array( 'raw' ), null ) ), array( 'zwykle', 'zwykle', 'zwykle', 'zwykle' ) );
t_assert( 'poza raportem księgowym: tylko zamówienie prywatne', $R::poza_raportem( 'prywatne' ), true );
t_assert( 'error: zwykłe, RAW i zamówienie ze sklepu (bez znacznika) zostają w raporcie', array_map( array( $R, 'poza_raportem' ), array( 'zwykle', 'raw', '', null ) ), array( false, false, false, false ) );

/* --- pliki i foldery przeglądarki NAS-a */
t_assert( 'pliki do wyboru: RAW-y w zamówieniu RAW (wielkość liter bez znaczenia), zdjęcia w zamówieniu odbitek', array( $R::plik_pasuje( 'IMG_0412.CR3', 'raw' ), $R::plik_pasuje( 'dsc_1.nef', 'raw' ), $R::plik_pasuje( '01_Jan K.jpg', 'zwykle' ), $R::plik_pasuje( '01_Jan K.JPG', 'prywatne' ) ), array( true, true, true, true ) );
t_assert( 'error: JPG w zamówieniu RAW, RAW w zamówieniu odbitek, plik bez rozszerzenia, plik ukryty', array( $R::plik_pasuje( 'IMG_0412.jpg', 'raw' ), $R::plik_pasuje( 'IMG_0412.CR3', 'zwykle' ), $R::plik_pasuje( 'README', 'raw' ), $R::plik_pasuje( '.CR3', 'raw' ) ), array( false, false, false, false ) );
t_assert( 'folder w magazynie: sam magazyn i podfolder, ścieżka znormalizowana', array( $R::w_folderze( '/MójKadr/SESJE', '/MójKadr/SESJE' ), $R::w_folderze( 'MójKadr/SESJE//2026/Motylki/', '/MójKadr/SESJE/' ) ), array( '/MójKadr/SESJE', '/MójKadr/SESJE/2026/Motylki' ) );
t_assert( 'error: „..”, inny udział, folder o podobnej nazwie, znak sterujący, pusty magazyn → poza magazynem', array( $R::w_folderze( '/MójKadr/SESJE/../Klienci', '/MójKadr/SESJE' ), $R::w_folderze( '/Public/x', '/MójKadr/SESJE' ), $R::w_folderze( '/MójKadr/SESJE2/x', '/MójKadr/SESJE' ), $R::w_folderze( "/MójKadr/SESJE/a\nb", '/MójKadr/SESJE' ), $R::w_folderze( '/MójKadr/SESJE', '' ) ), array( '', '', '', '', '' ) );
t_assert( 'folder startowy: RAW-y z własnego folderu z ustawień; bez niego i dla odbitek — magazyn zdjęć', array( $R::korzen( 'raw', '/MójKadr/SESJE', ' /MójKadr/RAW/ ' ), $R::korzen( 'raw', '/MójKadr/SESJE', '' ), $R::korzen( 'prywatne', '/MójKadr/SESJE', '/MójKadr/RAW' ) ), array( '/MójKadr/RAW', '/MójKadr/SESJE', '/MójKadr/SESJE' ) );
t_assert( 'error: folder RAW z „..” w ustawieniach → magazyn zdjęć', $R::korzen( 'raw', '/MójKadr/SESJE', '/MójKadr/../etc' ), '/MójKadr/SESJE' );

/* --- dane z formularza */
$formaty = array( '10x15', '15x23' );
$zdj     = array( array( 'file' => '01_Jan K.jpg', 'dir' => '/M/S/a', 'format' => '15x23', 'qty' => 3 ), array( 'file' => '02_Jan K.jpg', 'dir' => '/M/S/a', 'format' => '9x13', 'qty' => 1 ), 'śmieć' );
$ok      = $R::sprawdz( array( 'rodzaj' => 'zwykle', 'klient' => ' Jan Kowalski ', 'email' => 'jan@example.com', 'telefon' => '600100200', 'kwota' => '12,50', 'uwagi' => 'odbiór osobisty', 'pozycje' => $zdj ), $formaty, '/M/S' );
t_assert( 'zwykłe: klient, kontakt, kwota z przecinkiem, odbitki (pozycja z nieznanym formatem i śmieci odpadają)', $ok, array( 'rodzaj' => 'zwykle', 'klient' => 'Jan Kowalski', 'email' => 'jan@example.com', 'telefon' => '600100200', 'kwota' => 12.5, 'uwagi' => 'odbiór osobisty', 'pozycje' => array( array( 'nazwa' => '01_Jan K', 'plik' => '01_Jan K.jpg', 'format' => '15x23', 'ile' => 3 ) ) ) );
$pryw = $R::sprawdz( array( 'rodzaj' => 'prywatne', 'klient' => 'Ciocia Basia', 'email' => '', 'telefon' => '', 'kwota' => '150', 'uwagi' => '', 'pozycje' => $zdj ), $formaty, '/M/S' );
t_assert( 'prywatne: bez kwoty (wpisana jest pomijana) i bez adresu e-mail, odbitki jak w zwykłym', array( $pryw['rodzaj'], $pryw['kwota'], $pryw['email'], count( $pryw['pozycje'] ) ), array( 'prywatne', 0.0, '', 1 ) );
$surowe = array( array( 'file' => 'IMG_1.CR3', 'dir' => '/M/RAW/sesja 1' ), array( 'file' => 'IMG_1.CR3', 'dir' => '/M/RAW/sesja 1/' ), array( 'file' => 'IMG_2.cr3', 'dir' => '/M/RAW/sesja 1' ), array( 'file' => 'IMG_3.jpg', 'dir' => '/M/RAW/sesja 1' ), array( 'file' => 'IMG_4.CR3', 'dir' => '/M/Klienci/x' ), array( 'file' => '../IMG_5.CR3', 'dir' => '/M/RAW' ) );
$raw    = $R::sprawdz( array( 'rodzaj' => 'raw', 'klient' => 'Anna Matula', 'email' => 'anna@example.com', 'telefon' => '', 'kwota' => '200', 'uwagi' => '', 'pozycje' => $surowe ), $formaty, '/M/RAW' );
t_assert( 'RAW: pliki z pełną ścieżką; powtórzony plik raz, JPG, plik spoza folderu RAW i nazwa z „../” odpadają; kwota zostaje', array( $raw['kwota'], $raw['pozycje'] ), array( 200.0, array( array( 'nazwa' => 'IMG_1', 'plik' => 'IMG_1.CR3', 'sciezka' => '/M/RAW/sesja 1/IMG_1.CR3' ), array( 'nazwa' => 'IMG_2', 'plik' => 'IMG_2.cr3', 'sciezka' => '/M/RAW/sesja 1/IMG_2.cr3' ) ) ) );
$dane = array( 'rodzaj' => 'zwykle', 'klient' => 'Jan Kowalski', 'email' => '', 'telefon' => '', 'kwota' => '', 'uwagi' => '', 'pozycje' => array() );
t_assert( 'zwykłe bez zdjęć i bez kwoty przechodzi (zamówienie „żeby nie zginęło”), kwota 0', array( $R::sprawdz( $dane, $formaty, '/M/S' )['kwota'], $R::sprawdz( $dane, $formaty, '/M/S' )['pozycje'] ), array( 0.0, array() ) );
t_assert( 'error: brak klienta', $R::sprawdz( array( 'klient' => '   ' ) + $dane, $formaty, '/M/S' ), array( 'blad' => 'Podaj imię i nazwisko klienta.' ) );
t_assert( 'error: zły adres e-mail (także z enterem)', array( $R::sprawdz( array( 'email' => 'jan(at)example' ) + $dane, $formaty, '/M/S' ), $R::sprawdz( array( 'email' => "jan@example.com\nBcc: x@example.com" ) + $dane, $formaty, '/M/S' ) ), array( array( 'blad' => 'Nieprawidłowy adres e-mail.' ), array( 'blad' => 'Nieprawidłowy adres e-mail.' ) ) );
t_assert( 'error: kwota — tekst, ujemna, ponad limit', array_map( static fn ( string $k ): array => $R::sprawdz( array( 'kwota' => $k ) + $dane, $formaty, '/M/S' ), array( 'sto', '-5', '1000001' ) ), array_fill( 0, 3, array( 'blad' => 'Nieprawidłowa kwota.' ) ) );
t_assert( 'error: RAW bez adresu e-mail (link nie miałby dokąd pójść)', $R::sprawdz( array( 'rodzaj' => 'raw', 'pozycje' => $surowe ) + $dane, $formaty, '/M/RAW' ), array( 'blad' => 'Zamówienie plików RAW wymaga adresu e-mail klienta — na ten adres idzie link do pobrania.' ) );
t_assert( 'error: RAW bez ani jednego poprawnego pliku', $R::sprawdz( array( 'rodzaj' => 'raw', 'email' => 'a@example.com', 'pozycje' => array( array( 'file' => 'IMG_3.jpg', 'dir' => '/M/RAW' ) ) ) + $dane, $formaty, '/M/RAW' ), array( 'blad' => 'Wybierz przynajmniej jeden plik RAW.' ) );
t_assert( 'error: ponad 500 pozycji w jednym zamówieniu', $R::sprawdz( array( 'pozycje' => array_fill( 0, 501, $zdj[0] ) ) + $dane, $formaty, '/M/S' ), array( 'blad' => 'Za dużo pozycji w jednym zamówieniu (najwyżej 500).' ) );
t_assert( 'ilość odbitek w granicach 1–999', array_column( $R::sprawdz( array( 'pozycje' => array( array( 'file' => 'a.jpg', 'format' => '10x15', 'qty' => 0 ), array( 'file' => 'b.jpg', 'format' => '10x15', 'qty' => 5000 ) ) ) + $dane, $formaty, '/M/S' )['pozycje'], 'ile' ), array( 1, 999 ) );

/* --- imię i nazwisko (nazwisko trafia do nazwy folderu klienta) */
t_assert( 'ostatnie słowo = nazwisko, reszta = imię', $R::imie_nazwisko( 'Jan Maria Kowalski' ), array( 'Jan Maria', 'Kowalski' ) );
t_assert( 'error: jedno słowo → nazwisko (folder klienta nie nazywa się „Klient”)', $R::imie_nazwisko( '  Matula ' ), array( '', 'Matula' ) );

/* --- wydanie plików: która akcja FotoDostępu */
t_assert( 'RAW: wydaje FotoDostęp, który zna plik wskazany przy pozycji', $R::akcja_wydania( 'raw', true, true, true ), 'fotodostep_force_grant' );
t_assert( 'error: RAW przy samym Photo Access albo starym FotoDostępie → brak akcji (szukałby pliku po nazwie i wydał JPG zamiast RAW-u)', array( $R::akcja_wydania( 'raw', false, true, false ), $R::akcja_wydania( 'raw', true, true, false ), $R::akcja_wydania( 'raw', false, false, true ) ), array( '', '', '' ) );
t_assert( 'zamówienie sklepu i zwykłe ręczne: przycisk 🔓 woła akcję jak dotąd', array( $R::akcja_wydania( 'zwykle', true, true, true ), $R::akcja_wydania( '', false, true, false ) ), array( 'ada_force_reprocess', 'ada_force_reprocess' ) );
t_assert( 'error: nic nie wydaje zamówień (brak Photo Access i FotoDostępu) → brak akcji', $R::akcja_wydania( 'zwykle', false, false, false ), '' );

/* --- wynik wydania: ze stanu zamówienia i jego notatek, nie z komunikatu „odpalone” */
t_assert( 'dostęp nadany: opis z notatek wydania, w kolejności powstania', $R::opis_wydania( true, array( '[FotoDostęp] Wymuszone ponowne przyznanie dostępu.', '[FotoDostęp] Dostęp do zdjęć przyznany automatycznie. Mail z dostępem wysłany.' ) ), array( 'ok' => true, 'opis' => '[FotoDostęp] Wymuszone ponowne przyznanie dostępu. [FotoDostęp] Dostęp do zdjęć przyznany automatycznie. Mail z dostępem wysłany.' ) );
t_assert( 'dostęp nadany bez notatek (Photo Access ich nie zostawia) → krótkie potwierdzenie', $R::opis_wydania( true, array() ), array( 'ok' => true, 'opis' => 'Dostęp nadany.' ) );
t_assert( 'error: brak znacznika „dostęp przyznany” → niepowodzenie z powodem z notatek (HTML z notatki jako tekst)', $R::opis_wydania( false, array( "[FotoDostęp] Problemy przy wydaniu: IMG_1: <b>wskazanego pliku nie ma na NAS-ie</b>\n(IMG_1.CR3)" ) ), array( 'ok' => false, 'opis' => '[FotoDostęp] Problemy przy wydaniu: IMG_1: wskazanego pliku nie ma na NAS-ie (IMG_1.CR3)' ) );
t_assert( 'error: nic się nie stało (brak znacznika i notatek) → jasny komunikat zamiast „OK”', $R::opis_wydania( false, array() ), array( 'ok' => false, 'opis' => 'Dostęp nie został nadany: wtyczka wydająca pliki nie zostawiła śladu przy zamówieniu (wymaga uprawnienia do edycji zamówień WooCommerce).' ) );

/* --- folder RAW dla FotoDostępu (filtr `fotodostep_woo_file_roots`) */
t_assert( 'folder, z którego wybiera się RAW-y, dopisany do dozwolonych folderów FotoDostępu (raz)', array( $R::dopisz_korzen( array( '/M/SESJE' ), '/M/RAW' ), $R::dopisz_korzen( array( '/M/SESJE', '/M/RAW' ), '/M/RAW' ) ), array( array( '/M/SESJE', '/M/RAW' ), array( '/M/SESJE', '/M/RAW' ) ) );
t_assert( 'error: filtr dostał śmieci zamiast listy; folder z „..” → bez dopisku', array( $R::dopisz_korzen( 'tekst', '/M/RAW' ), $R::dopisz_korzen( array( '/M/SESJE' ), '/M/../etc' ), $R::dopisz_korzen( array( '/M/SESJE' ), '' ) ), array( array( '/M/RAW' ), array( '/M/SESJE' ), array( '/M/SESJE' ) ) );

/* --- znaczek na liście */
t_assert( 'znaczek: prywatne i RAW opisane, z atrybutem do testów', array( 1 === preg_match( '/data-fz-rodzaj="prywatne".*poza raportem/u', $R::znaczek( 'prywatne' ) ), 1 === preg_match( '/data-fz-rodzaj="raw".*RAW/u', $R::znaczek( 'raw' ) ) ), array( true, true ) );
t_assert( 'error: zwykłe i zamówienie ze sklepu bez dodatkowego znaczka; wartość spoza listy nie trafia do HTML-a', array( $R::znaczek( 'zwykle' ), $R::znaczek( '' ), $R::znaczek( '"><script>' ) ), array( '', '', '' ) );

/* --- raport księgowy: zamówienie prywatne nie jest przychodem */
if ( ! class_exists( 'FZ_Test_Zamowienie', false ) ) {
	/** Atrapa zamówienia sklepu: tyle metod, ile czyta raport. */
	class FZ_Test_Zamowienie {
		public function __construct( private string $numer, private string $rodzaj, private float $kwota ) {}
		public function get_meta( string $klucz ): string { return '_fz_rodzaj' === $klucz ? $this->rodzaj : ''; }
		public function get_date_created(): ?object { return null; }
		public function get_order_number(): string { return $this->numer; }
		public function get_status(): string { return 'processing'; }
		public function get_billing_first_name(): string { return 'Jan'; }
		public function get_billing_last_name(): string { return 'Kowalski'; }
		public function get_billing_email(): string { return 'jan@example.com'; }
		public function get_total(): float { return $this->kwota; }
		public function get_total_tax(): float { return 0.0; }
		public function get_payment_method(): string { return 'bacs'; }
		public function get_payment_method_title(): string { return 'Przelew'; }
	}
}
$wiersze = FotoZlecenia_Accounting_Table_Generator::get_instance()->wiersze( array( new FZ_Test_Zamowienie( '101', '', 70.0 ), new FZ_Test_Zamowienie( '102', 'prywatne', 0.0 ), new FZ_Test_Zamowienie( '103', 'raw', 200.0 ), new FZ_Test_Zamowienie( '104', 'zwykle', 0.0 ), null ) );
t_assert( 'raport: zamówienie prywatne pominięte; ze sklepu, RAW i zwykłe ręczne (także za 0 zł) zostają', array_column( $wiersze, 'order_number' ), array( '101', '103', '104' ) );
t_assert( 'error: prywatne z wpisaną w WooCommerce kwotą dalej poza raportem (przychód się nie zawyża)', array_column( FotoZlecenia_Accounting_Table_Generator::get_instance()->wiersze( array( new FZ_Test_Zamowienie( '105', 'prywatne', 300.0 ) ) ), 'total_gross' ), array() );

/* --- 2.15.1: nadawanie dostępu w tle — stan przy zamówieniu i znaczek na liście */
$teraz = 1800000000;
t_assert( 'wydanie w tle: zapis „w toku” sprzed minuty → w toku', $R::stan_wydania( array( 'stan' => 'w_toku', 'od' => $teraz - 60, 'opis' => '' ), $teraz ), array( 'stan' => 'w_toku', 'opis' => '' ) );
t_assert( 'error: „w toku” dłużej niż limit → błąd (proces padł, 🔓 ma znów działać); równo na limicie jeszcze w toku', array( $R::stan_wydania( array( 'stan' => 'w_toku', 'od' => $teraz - $R::WYDANIE_LIMIT - 1, 'opis' => '' ), $teraz )['stan'], $R::stan_wydania( array( 'stan' => 'w_toku', 'od' => $teraz - $R::WYDANIE_LIMIT, 'opis' => '' ), $teraz )['stan'] ), array( 'blad', 'w_toku' ) );
t_assert( 'wydanie w tle: wynik z opisem przechodzi (gotowe i błąd; stary wynik się nie przeterminowuje)', array( $R::stan_wydania( array( 'stan' => 'gotowe', 'od' => 1, 'opis' => 'Dostęp nadany.' ), $teraz ), $R::stan_wydania( array( 'stan' => 'blad', 'od' => 1, 'opis' => 'Brak połączenia z NAS-em' ), $teraz ) ), array( array( 'stan' => 'gotowe', 'opis' => 'Dostęp nadany.' ), array( 'stan' => 'blad', 'opis' => 'Brak połączenia z NAS-em' ) ) );
t_assert( 'error: brak zapisu, napis, nieznany stan, stan-tablica → nic się nie dzieje', array_map( static fn ( $z ) => $R::stan_wydania( $z, $teraz )['stan'], array( '', null, 'w_toku', array( 'stan' => 'kolejka' ), array( 'stan' => array( 'w_toku' ) ), array() ) ), array( '', '', '', '', '', '' ) );
$znaczek = $R::znaczek_wydania( array( 'stan' => 'w_toku', 'opis' => '' ), '2472' );
t_assert( 'znaczek wydania: „w toku” z numerem zamówienia i stanem w atrybucie (skrypt listy odpytuje po nim)', array( substr_count( $znaczek, 'data-order="2472"' ), substr_count( $znaczek, 'data-fz-wydanie="w_toku"' ) ), array( 1, 1 ) );
t_assert( 'znaczek wydania: błąd pokazuje opis w podpowiedzi, znaki HTML zamienione', substr_count( $R::znaczek_wydania( array( 'stan' => 'blad', 'opis' => 'NAS <b>"padł"</b>' ), 7 ), 'data-fz-wydanie="blad" title="NAS &lt;b&gt;&quot;padł&quot;&lt;/b&gt;"' ), 1 );
t_assert( 'error: po udanym nadaniu i bez zapisu — puste miejsce na znaczek (lista pokazuje zwykły stan zamówienia)', array( $R::znaczek_wydania( array( 'stan' => 'gotowe', 'opis' => 'ok' ), 7 ), $R::znaczek_wydania( array( 'stan' => '', 'opis' => '' ), 7 ) ), array( '<span class="fz-wydanie-slot" data-order="7"></span>', '<span class="fz-wydanie-slot" data-order="7"></span>' ) );
t_assert( 'error: numer zamówienia z HTML-em → sama liczba', $R::znaczek_wydania( array( 'stan' => '', 'opis' => '' ), '12"><script>' ), '<span class="fz-wydanie-slot" data-order="12"></span>' );
