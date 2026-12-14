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
// 2.21.0: wymaganie odwrócone — do 2.20.0 znaczek znikał po udanym nadaniu; teraz zostaje i mówi, kiedy wyszedł mail.
$slad_html = $R::znaczek_wydania( array( 'stan' => 'gotowe', 'opis' => 'Dostęp nadany 14.12.2026 01:07.', 'tekst' => '✅ dostęp nadany · ✉ wysłano 14.12.2026 01:07', 'mail' => 'jest' ), 7 );
t_assert( 'znaczek wydania 2.21.0: po udanym nadaniu zostaje na liście — napis ze śladu (kiedy wyszedł mail) i stan maila w atrybucie', $slad_html, '<span class="fz-wydanie-slot" data-order="7"><span class="fz-wydanie" data-fz-wydanie="gotowe" data-fz-mail="jest" title="Dostęp nadany 14.12.2026 01:07.">✅ dostęp nadany · ✉ wysłano 14.12.2026 01:07</span></span>' );
t_assert( 'znaczek wydania: sam stan bez śladu → zwykły napis stanu, bez atrybutu maila', $R::znaczek_wydania( array( 'stan' => 'gotowe', 'opis' => 'ok' ), 7 ), '<span class="fz-wydanie-slot" data-order="7"><span class="fz-wydanie" data-fz-wydanie="gotowe" title="ok">✅ dostęp nadany</span></span>' );
t_assert( 'error: bez zapisu — puste miejsce na znaczek', $R::znaczek_wydania( array( 'stan' => '', 'opis' => '' ), 7 ), '<span class="fz-wydanie-slot" data-order="7"></span>' );
t_assert( 'error: napis śladu z HTML-em i nieznany stan maila → znaki zamienione, atrybutu maila nie ma', $R::znaczek_wydania( array( 'stan' => 'gotowe', 'opis' => '', 'tekst' => '<b>x</b>', 'mail' => '"><script>' ), 7 ), '<span class="fz-wydanie-slot" data-order="7"><span class="fz-wydanie" data-fz-wydanie="gotowe" title="">&lt;b&gt;x&lt;/b&gt;</span></span>' );
t_assert( 'error: numer zamówienia z HTML-em → sama liczba', $R::znaczek_wydania( array( 'stan' => '', 'opis' => '' ), '12"><script>' ), '<span class="fz-wydanie-slot" data-order="12"></span>' );

/* --- edycja zamówienia (2.16.0): pozycje zachowane po id, nowe jak przy dodawaniu, zmiana rodzaju */
$ist = array(
	11 => array( 'nazwa' => '01_Jan K', 'format' => '15x23' ),
	12 => array( 'nazwa' => '02_Jan K', 'format' => '9x13' ), // Format, którego nie ma już w ustawieniach.
	13 => array( 'nazwa' => 'IMG_1', 'sciezka' => '/M/RAW/sesja 1/IMG_1.CR3' ),
);
$wej = array(
	array( 'item' => 11, 'file' => '01_Jan K', 'format' => '10x15', 'qty' => 4 ),
	array( 'item' => '12', 'format' => '9x13', 'qty' => 0 ),
	array( 'item' => 11, 'format' => '15x23', 'qty' => 1 ),
	array( 'item' => 99, 'format' => '15x23', 'qty' => 1 ),
	array( 'item' => 13 ),
	array( 'item' => array( 11 ), 'format' => '15x23' ),
	array( 'file' => '03_Jan K.jpg', 'dir' => '/M/S/a', 'format' => '15x23', 'qty' => 2 ),
);
t_assert( 'edycja odbitek: zachowane po id — nowy format i ilość; dotychczasowy format spoza ustawień zostaje; ilość co najmniej 1; powtórka, cudze id i plik RAW odpadają', $R::zachowane( $wej, $ist, 'zwykle', $formaty ), array( 11 => array( 'nazwa' => '01_Jan K', 'plik' => '01_Jan K', 'format' => '10x15', 'ile' => 4 ), 12 => array( 'nazwa' => '02_Jan K', 'plik' => '02_Jan K', 'format' => '9x13', 'ile' => 1 ) ) );
t_assert( 'error: nieznany format przy zachowanej odbitce → pozycja odpada', $R::zachowane( array( array( 'item' => 11, 'format' => '<b>', 'qty' => 1 ) ), $ist, 'zwykle', $formaty ), array() );
t_assert( 'edycja RAW: plik zostaje ze swoją ścieżką (ścieżka z okna jest ignorowana); odbitka w zamówieniu RAW odpada', $R::zachowane( array( array( 'item' => 13, 'file' => 'x', 'dir' => '/inny' ), array( 'item' => 11, 'format' => '15x23' ) ), $ist, 'raw', $formaty ), array( 13 => array( 'nazwa' => 'IMG_1', 'plik' => 'IMG_1.CR3', 'sciezka' => '/M/RAW/sesja 1/IMG_1.CR3' ) ) );
$po = $R::sprawdz( array( 'rodzaj' => 'zwykle', 'klient' => 'Jan Kowalski', 'email' => '', 'telefon' => '', 'kwota' => '30', 'uwagi' => '', 'pozycje' => array_merge( $wej, array( array( 'item' => 99, 'file' => '04_Jan K.jpg', 'format' => '15x23', 'qty' => 1 ) ) ) ), $formaty, '/M/S', $R::zachowane( $wej, $ist, 'zwykle', $formaty ) );
t_assert( 'edycja: sprawdz() oddaje tylko nowe pozycje — pozycja z `item` (także z nieznanym id i nazwą pliku) nie wraca jako nowa', array_column( $po['pozycje'], 'nazwa' ), array( '03_Jan K' ) );
$rz = $R::zachowane( array( array( 'item' => 13 ) ), $ist, 'raw', $formaty );
$pr = $R::sprawdz( array( 'rodzaj' => 'raw', 'klient' => 'Anna Matula', 'email' => 'anna@example.com', 'kwota' => '', 'pozycje' => array( array( 'item' => 13 ), array( 'file' => 'IMG_1.CR3', 'dir' => '/M/RAW/sesja 1' ), array( 'file' => 'IMG_2.CR3', 'dir' => '/M/RAW/sesja 1' ) ) ), $formaty, '/M/RAW', $rz );
t_assert( 'edycja RAW: plik, który już jest w zamówieniu, nie dochodzi drugi raz jako nowy', array_column( $pr['pozycje'], 'sciezka' ), array( '/M/RAW/sesja 1/IMG_2.CR3' ) );
t_assert( 'edycja RAW: sam zachowany plik wystarcza', isset( $R::sprawdz( array( 'rodzaj' => 'raw', 'klient' => 'Anna Matula', 'email' => 'anna@example.com', 'pozycje' => array( array( 'item' => 13 ) ) ), $formaty, '/M/RAW', $rz )['blad'] ), false );
t_assert( 'error: edycja RAW po usunięciu wszystkich plików → błąd', $R::sprawdz( array( 'rodzaj' => 'raw', 'klient' => 'Anna Matula', 'email' => 'anna@example.com', 'pozycje' => array( array( 'item' => 13 ) ) ), $formaty, '/M/RAW', array() ), array( 'blad' => 'Wybierz przynajmniej jeden plik RAW.' ) );
t_assert( 'zmiana rodzaju: zwykłe ↔ prywatne, RAW zostaje RAW', array( $R::rodzaj_po_edycji( 'zwykle', 'prywatne' ), $R::rodzaj_po_edycji( 'prywatne', 'zwykle' ), $R::rodzaj_po_edycji( 'raw', 'raw' ) ), array( 'prywatne', 'zwykle', 'raw' ) );
t_assert( 'error: RAW → odbitki i odbitki → RAW nie wolno; śmieć w rodzaju liczy się jak zwykłe', array( $R::rodzaj_po_edycji( 'raw', 'zwykle' ), $R::rodzaj_po_edycji( 'zwykle', 'raw' ), $R::rodzaj_po_edycji( 'prywatne', array() ), $R::rodzaj_po_edycji( 'raw', '' ) ), array( '', '', 'zwykle', '' ) );

/* --- zapis (2.16.0): klucz jednorazowy „Dodaj”, pozycja bez zmian, uwaga po poprawce */
require_once dirname( __DIR__ ) . '/admin/class-fz-zamowienie-reczne-zapis.php';
$Z = 'FotoZlecenia_Zamowienie_Reczne_Zapis';
t_assert( 'klucz z okna: 16–64 znaki szesnastkowe', array( $Z::klucz( '0123456789abcdef' ), $Z::klucz( str_repeat( 'a1', 32 ) ) ), array( '0123456789abcdef', str_repeat( 'a1', 32 ) ) );
t_assert( 'error: klucz za krótki, za długi, z wielką literą, ze znakiem SQL, tablica → brak klucza', array( $Z::klucz( '0123456789abcde' ), $Z::klucz( str_repeat( 'a', 65 ) ), $Z::klucz( '0123456789ABCDEF' ), $Z::klucz( "0123456789abcdef' OR 1" ), $Z::klucz( array( '0123456789abcdef' ) ) ), array( '', '', '', '', '' ) );
t_assert( 'wartość klucza „id|czas” → id zamówienia', $Z::id_z_wartosci( '2561|1796860000' ), 2561 );
t_assert( 'error: klucz zajęty, zamówienia jeszcze nie ma („0|czas”), brak wiersza (null), śmieć → 0', array( $Z::id_z_wartosci( '0|1796860000' ), $Z::id_z_wartosci( null ), $Z::id_z_wartosci( '12' ), $Z::id_z_wartosci( '12|x' ), $Z::id_z_wartosci( '-3|5' ) ), array( 0, 0, 0, 0, 0 ) );
t_assert( 'pozycja bez zmian: ten sam format i ilość; plik RAW zawsze', array( $Z::bez_zmian( array( 'nazwa' => 'a', 'format' => '15x23', 'ile' => 2 ), array( 'nazwa' => 'a', 'plik' => 'a', 'format' => '15x23', 'ile' => 2 ) ), $Z::bez_zmian( array( 'nazwa' => 'r', 'sciezka' => '/M/RAW/r.CR3' ), array( 'nazwa' => 'r', 'plik' => 'r.CR3', 'sciezka' => '/M/RAW/r.CR3' ) ) ), array( true, true ) );
t_assert( 'error: inny format albo inna ilość → pozycja zmieniona', array( $Z::bez_zmian( array( 'format' => '15x23', 'ile' => 2 ), array( 'format' => '10x15', 'ile' => 2 ) ), $Z::bez_zmian( array( 'format' => '15x23', 'ile' => 2 ), array( 'format' => '15x23', 'ile' => 3 ) ) ), array( false, false ) );
$d1 = array( 'klient' => 'Jan Kowalski', 'pozycje' => array( array( 'nazwa' => '01_Jan K', 'format' => '10x15', 'ile' => 1 ) ) );
$d2 = array( 'klient' => 'Jan Kowalski', 'pozycje' => array( array( 'nazwa' => '01_Jan K', 'format' => '10x15', 'ile' => 2 ) ) );
t_assert( 'klucz żądania: ten sam klucz okna i te same dane → ten sam klucz (32 znaki szesnastkowe)', array( $Z::klucz_zadania( '0123456789abcdef', $d1 ) === $Z::klucz_zadania( '0123456789abcdef', $d1 ), $Z::klucz( $Z::klucz_zadania( '0123456789abcdef', $d1 ) ) === $Z::klucz_zadania( '0123456789abcdef', $d1 ), strlen( $Z::klucz_zadania( '0123456789abcdef', $d1 ) ) ), array( true, true, 32 ) );
t_assert( 'klucz żądania: to samo okno z poprawionymi danymi (inna ilość) albo inne okno z tymi samymi → inny klucz', array( $Z::klucz_zadania( '0123456789abcdef', $d1 ) === $Z::klucz_zadania( '0123456789abcdef', $d2 ), $Z::klucz_zadania( '0123456789abcdef', $d1 ) === $Z::klucz_zadania( 'fedcba9876543210', $d1 ) ), array( false, false ) );
t_assert( 'error: żądanie bez klucza okna albo ze złym kluczem → brak klucza żądania (bez ochrony), jakiekolwiek dane', array( $Z::klucz_zadania( '', $d1 ), $Z::klucz_zadania( 'ZŁY KLUCZ', $d1 ), $Z::klucz_zadania( array( 'a' ), $d1 ) ), array( '', '', '' ) );
$odp = array( 'order_id' => 2561, 'message' => 'Zapisano zamówienie #2561.', 'zmiany' => array( 'dodane' => 1, 'usuniete' => 0, 'zmienione' => 0 ), 'uwaga' => '' );
t_assert( 'zapis poprawki z kluczem, który już raz zapisał → odpowiedź pierwszego zapisu z dopiskiem „powtórka”', $Z::wynik_powtorki( '0123456789abcdef', array( 'klucz' => '0123456789abcdef', 'odp' => $odp ) ), array( 'powtorka' => true ) + $odp );
t_assert( 'error: inny klucz, brak klucza w żądaniu, zamówienie bez zapisu, zapis bez odpowiedzi → to nie powtórka', array( $Z::wynik_powtorki( 'fedcba9876543210', array( 'klucz' => '0123456789abcdef', 'odp' => $odp ) ), $Z::wynik_powtorki( '', array( 'klucz' => '', 'odp' => $odp ) ), $Z::wynik_powtorki( '0123456789abcdef', '' ), $Z::wynik_powtorki( '0123456789abcdef', array( 'klucz' => '0123456789abcdef' ) ) ), array( null, null, null, null ) );
$bez = array( 'dodane' => 0, 'usuniete' => 0, 'zmienione' => 0 );
t_assert( 'uwaga po poprawce odbitek w paczce druku: folder paczki się nie zmienił', $Z::uwaga_po_edycji( 'zwykle', array( 'zmienione' => 1 ) + $bez, false, '', '26ZiNMW3' ), 'Zamówienie jest już w paczce druku 26ZiNMW3 — jej folder się nie zmienił.' );
t_assert( 'error: bez paczki, bez zmian w pozycjach (sam telefon) → bez uwagi', array( $Z::uwaga_po_edycji( 'zwykle', array( 'dodane' => 2 ) + $bez, false, '', '' ), $Z::uwaga_po_edycji( 'prywatne', $bez, false, '', '26ZiNMW3' ) ), array( '', '' ) );
t_assert( 'uwaga po poprawce RAW z nadanym dostępem: nowe pliki po 🔓, usunięte zostają w folderze klienta', $Z::uwaga_po_edycji( 'raw', array( 'dodane' => 1, 'usuniete' => 2 ) + $bez, true, '/MójKadr/Klienci/2561_Matula', '' ), 'Dostęp był już nadany: nowe pliki trafią do klienta dopiero po kliknięciu 🔓 (dostanie maila z linkiem jeszcze raz). Usunięte pliki zostały w folderze klienta na NAS-ie (/MójKadr/Klienci/2561_Matula) — usuń je tam ręcznie.' );
t_assert( 'error: RAW bez nadanego dostępu → bez uwagi (pliki pójdą przy pierwszym 🔓); samo usunięcie nie każe klikać 🔓', array( $Z::uwaga_po_edycji( 'raw', array( 'dodane' => 1, 'usuniete' => 1 ) + $bez, false, '', '' ), $Z::uwaga_po_edycji( 'raw', array( 'usuniete' => 1 ) + $bez, true, '', '' ) ), array( '', 'Usunięte pliki zostały w folderze klienta na NAS-ie — usuń je tam ręcznie.' ) );
