<?php
/**
 * Części zamówienia z galerii (2.20.0, API zleceń 10): wspólna kasa robi z jednej wpłaty zamówienie na sesję, wszystkie
 * z jednym numerem. Która to część, klucz wpłaty, numer do nazwy pliku druku (dwa zdjęcia o tej samej nazwie z dwóch
 * sesji), kwota wpłaty, części do dociągnięcia, wpłaty do dopasowania z wyciągiem, wiersz sprawdzenia paczki.
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/wp-error.php';
require_once __DIR__ . '/../includes/class-pjo-qnap-client.php';
require_once __DIR__ . '/../includes/class-pjo-folder-builder.php';
require_once __DIR__ . '/../includes/class-pjo-bank-statement.php';
require_once __DIR__ . '/../includes/class-fz-czesci.php';
require_once __DIR__ . '/../includes/class-fz-galerie.php';
require_once __DIR__ . '/../includes/class-fz-druk-sprawdzenie.php';

$C      = 'FotoZlecenia_Czesci';
$wplata = array( array( 'id' => 21, 'sesja' => 'Zimowa 2025', 'kwota' => 3500 ), array( 'id' => 22, 'sesja' => 'Wiosenna 2026', 'kwota' => '3000' ) );
$linia  = static fn ( string $plik, int $szt ): array => array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka 15×23', 'dziecko' => 'Zosia K', 'sztuki' => $szt, 'zdjecia' => array( array( 'id' => 1, 'plik' => $plik, 'sztuki' => $szt ) ) );
$a      = array( 'id' => 21, 'numer' => '900', 'status' => 'paid', 'kwota' => 3500, 'klient' => 'Zosia Kowalska', 'sesja' => 'Zimowa 2025', 'folder' => '/MójKadr/SESJE/Zimowa', 'czesci' => $wplata, 'linie' => array( $linia( 'Zosia K/01_AB.jpg', 2 ) ) );
$b      = array( 'id' => 22, 'kwota' => 3000, 'klient' => 'Antoni Kowalski', 'sesja' => 'Wiosenna 2026', 'folder' => '/MójKadr/SESJE/Wiosenna', 'linie' => array( $linia( 'Antoni K/01_AB.jpg', 1 ) ) ) + $a;
$sam    = array( 'id' => 30, 'numer' => '901', 'czesci' => array() ) + $a;
$stary  = array_diff_key( $sam, array( 'czesci' => 1 ) ); // FotoWybór sprzed 0.3.0: pola nie ma.
$obcy   = array( 'id' => 77 ) + $a;                       // Rozjechane dane: zamówienia nie ma na własnej liście części.

/* --- która część i klucz wpłaty */
t_assert( 'która część: pierwsza, druga; zamówienie z jednej sesji i starszy FotoWybór (bez pola) → 0', array( $C::ktora( $a ), $C::ktora( $b ), $C::ktora( $sam ), $C::ktora( $stary ) ), array( 1, 2, 0, 0 ) );
t_assert( 'opis: „część n z m”; jedna sesja → pusty', array( $C::opis( $a ), $C::opis( $b ), $C::opis( $sam ) ), array( 'część 1 z 2', 'część 2 z 2', '' ) );
t_assert( 'klucz wpłaty = pierwsza część (dla każdej części ten sam); jedna sesja → samo zamówienie', array( $C::pierwsza( $a ), $C::pierwsza( $b ), $C::pierwsza( $sam ), $C::pierwsza( $stary ) ), array( 21, 21, 30, 30 ) );
t_assert( 'error: lista części z jednym wpisem to nie części', array( $C::lista( array( 'czesci' => array( $wplata[0] ) ) + $a ), $C::ktora( array( 'czesci' => array( $wplata[0] ) ) + $a ) ), array( array(), 0 ) );
t_assert( 'odsyłacz „dokument przy części 1”: tylko przy kolejnej części (pierwsza i zamówienie z jednej sesji go nie mają)', array( $C::odsylacz_dokumentu( $b, true ), $C::odsylacz_dokumentu( $a, true ), $C::odsylacz_dokumentu( $sam, true ) ), array( true, false, false ) );
t_assert( 'error: dokumenty sprzedaży nie są w użyciu (Kwitek niepodłączony) → przy kolejnej części nie ma odsyłacza', $C::odsylacz_dokumentu( $b, false ), false );
t_assert( 'error: zamówienia nie ma na własnej liście części → traktowane jak z jednej sesji (klucz i kwota własne)', array( $C::ktora( $obcy ), $C::pierwsza( $obcy ), $C::kwota_wplaty( $obcy ), $C::numer_pliku( $obcy ), $C::brakujace( array( $obcy ) ) ), array( 0, 77, 3500, '900', array() ) );

/* --- druk: numer w nazwie pliku */
t_assert( 'numer do nazwy pliku: części „900-1” i „900-2”, jedna sesja — sam numer', array( $C::numer_pliku( $a ), $C::numer_pliku( $b ), $C::numer_pliku( $sam ) ), array( '900-1', '900-2', '901' ) );
$cel = static fn ( array $zam ): string => FotoZlecenia_Galerie::plan( $zam, '/Druk/26ZiW1' )['rows'][0]['target_dir_full'] . '/' . FotoZlecenia_Galerie::plan( $zam, '/Druk/26ZiW1' )['rows'][0]['target_filename'];
t_assert( 'plan druku: to samo „01_AB.jpg” z dwóch sesji ląduje w jednym folderze formatu pod RÓŻNYMI nazwami', array( $cel( $a ), $cel( $b ) ), array( '/Druk/26ZiW1/Wydruk odbitki/15x23/15x23-2x_900-1_01_AB.jpg', '/Druk/26ZiW1/Wydruk odbitki/15x23/15x23-1x_900-2_01_AB.jpg' ) );
t_assert( 'plan druku zamówienia z jednej sesji bez zmian (numer bez dopisku)', $cel( $sam ), '/Druk/26ZiW1/Wydruk odbitki/15x23/15x23-2x_901_01_AB.jpg' );
t_assert( 'plan: wiersz dalej niesie numer zamówienia z kasy (do komunikatów), nie numer pliku', FotoZlecenia_Galerie::plan( $b, '/D' )['rows'][0]['numer'], '900' );

/* --- kwota wpłaty i części do dociągnięcia */
t_assert( 'kwota wpłaty = suma części (ta sama przy każdej części); jedna sesja → kwota zamówienia', array( $C::kwota_wplaty( $a ), $C::kwota_wplaty( $b ), $C::kwota_wplaty( $sam ) ), array( 6500, 6500, 3500 ) );
t_assert( 'do dociągnięcia: zaznaczona jedna część → druga; zaznaczone obie albo zamówienie z jednej sesji → nic', array( $C::brakujace( array( $a ) ), $C::brakujace( array( $b, $sam ) ), $C::brakujace( array( $a, $b ) ), $C::brakujace( array( $sam ) ), $C::brakujace( array() ) ), array( array( 22 ), array( 21 ), array(), array(), array() ) );

/* --- wpłaty z wyciągu */
$czeka = static fn ( array $z ): array => array( 'status' => 'pending' ) + $z;
t_assert( 'wpłaty: części scalone w jedną (dzieci z obu, kwota całej wpłaty), zamówienie z jednej sesji osobno', array_values( $C::wplaty( array( $czeka( $a ), $czeka( $b ), $czeka( $sam ) ) ) ), array( array( 'numer' => '900', 'klient' => 'Zosia Kowalska, Antoni Kowalski', 'kwota' => 6500 ), array( 'numer' => '901', 'klient' => 'Zosia Kowalska', 'kwota' => 3500 ) ) );
t_assert( 'wpłaty: na liście tylko jedna część (druga poza zakresem dat) → kwota i tak całej wpłaty', array_values( $C::wplaty( array( $czeka( $b ) ) ) ), array( array( 'numer' => '900', 'klient' => 'Antoni Kowalski', 'kwota' => 6500 ) ) );
t_assert( 'error: to samo dziecko w obu częściach nie jest wpisane dwa razy', array_values( $C::wplaty( array( $czeka( $a ), array( 'klient' => 'Zosia Kowalska' ) + $czeka( $b ) ) ) )[0]['klient'], 'Zosia Kowalska' );
$przelew = array( array( 'date' => '2026-12-10', 'text' => 'PRZELEW zdjecia ZOSIA KOWALSKA ANTONI KOWALSKI 65,00' ) );
t_assert( 'propozycja bez numeru: przelew na SUMĘ części z dziećmi z obu sesji → jedna propozycja na numer', FotoZlecenia_Galerie::propozycje( $przelew, array( $czeka( $a ), $czeka( $b ) ) ), array( '900' => '2026-12-10' ) );
t_assert( 'error: przelew na kwotę jednej części (35,00) to nie wpłata za zamówienie 65,00', FotoZlecenia_Galerie::propozycje( array( array( 'date' => '2026-12-10', 'text' => 'PRZELEW zdjecia ZOSIA KOWALSKA ANTONI KOWALSKI 35,00' ) ), array( $czeka( $a ), $czeka( $b ) ) ), array() );
$dwa = array( array( 'date' => '2026-12-10', 'text' => 'PRZELEW Zamówienie nr 900' ), array( 'date' => '2026-12-12', 'text' => 'PRZELEW Zamówienie nr 900 jeszcze raz' ) );
t_assert( 'propozycja po numerze: dwie części nie zużywają dwóch przelewów — zostaje data pierwszego', FotoZlecenia_Galerie::propozycje( $dwa, array( $czeka( $a ), $czeka( $b ) ) ), array( '900' => '2026-12-10' ) );

/* --- sprawdzenie paczki druku */
$S    = 'FotoZlecenia_Druk_Sprawdzenie';
$plan = FotoZlecenia_Galerie::plan( $b, '/D' );
t_assert( 'sprawdzenie: część ma przy numerze, która to część i z której sesji', $S::z_planu_galerii( $b, $plan )['numer'], '#900 · część 2 z 2 · Wiosenna 2026' );
t_assert( 'sprawdzenie: część dołożona sama (nie była zaznaczona) ma uwagę, skąd się wzięła; zaznaczona — nie', array( $S::z_planu_galerii( $b, $plan, true )['ostrzezenia'], $S::z_planu_galerii( $b, $plan )['ostrzezenia'] ), array( array( 'Dołożona sama — to część tego samego zamówienia (jedna paczka do klienta).' ), array() ) );
t_assert( 'sprawdzenie zamówienia z jednej sesji bez zmian (sam numer)', $S::z_planu_galerii( $sam, FotoZlecenia_Galerie::plan( $sam, '/D' ) )['numer'], '#901' );

/* --- opisy dla ludzi: aplikacja, pytanie przed potwierdzeniem wpłaty i komunikat po nim */
t_assert( 'sesja z dopiskiem części (aplikacja); jedna sesja → sama sesja', array( $C::sesja( $b ), $C::sesja( $sam ) ), array( 'Wiosenna 2026 · część 2 z 2', 'Zimowa 2025' ) );
t_assert( 'pytanie „Potwierdzić wpłatę?” przy części mówi, że wpłata jest jedna i ile wynosi', $C::przed_wplata( $a ), 'To zamówienie z 2 sesji na 65,00 zł — wpłata jest jedna, opłacone będą wszystkie części.' );
t_assert( 'komunikat po potwierdzeniu mówi o wszystkich częściach; zamówienie z jednej sesji → bez dopisków', array( $C::po_wplacie( $b ), $C::po_wplacie( $sam ), $C::przed_wplata( $sam ) ), array( 'To zamówienie z 2 sesji — wpłata jest jedna, opłacone są wszystkie części.', '', '' ) );
