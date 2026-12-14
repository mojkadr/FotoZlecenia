<?php
/**
 * Sprawdzenie przed budowaniem paczki druku (2.16.0): wiersze podsumowania z planów sklepu i galerii, reguła pełnego
 * skanu magazynu, kontekst numeru paczki z folderu zdjęcia (zamówienie spoza sklepu nie ma kategorii produktu).
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-czesci.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-druk-sprawdzenie.php';
require_once dirname( __DIR__ ) . '/includes/class-pjo-print-batch.php';

$S = 'FotoZlecenia_Druk_Sprawdzenie';

/* --- wiersz z planu sklepu */
$plan = array(
	'order_no'    => '2473',
	'source_root' => '/MójKadr/SESJE',
	'warnings'    => array( 'Magazyn zwrócił 0 plików' ),
	'items'       => array(
		array( 'source_name' => '013_Gabriela K', 'skip' => false, 'source_found' => true, 'source_dir' => '/MójKadr/SESJE/Zielony i Niebieski Motylek/2026/Zimowa/Bałtycka/Żłobek' ),
		array( 'source_name' => '010_Gabriela K', 'skip' => false, 'source_found' => true, 'source_dir' => '/MójKadr/SESJE/Zielony i Niebieski Motylek/2026/Zimowa/Bałtycka/Żłobek' ),
		array( 'source_name' => '099_Nie Ma', 'skip' => false, 'source_found' => false, 'reason' => 'Plik nie znaleziony w magazynie źródłowym.' ),
		array( 'source_name' => 'IMG_1', 'skip' => true, 'reason' => 'Brak pozycji do druku (np. tylko wersja elektroniczna).', 'source_found' => null ),
	),
);
$w = $S::z_planu_sklepu( $plan );
t_assert( 'sklep: numer, pliki gotowe, brakujący po nazwie, pominięty z powodem, ostrzeżenia planu', $w, array( 'numer' => '#2473', 'gotowe' => 2, 'brak' => array( '099_Nie Ma' ), 'pominiete' => array( 'IMG_1 — Brak pozycji do druku (np. tylko wersja elektroniczna).' ), 'ostrzezenia' => array( 'Magazyn zwrócił 0 plików' ), 'poza' => '' ) );
t_assert( 'error: plan bez spisu magazynu (source_found = null) nie udaje plików gotowych', $S::z_planu_sklepu( array( 'order_no' => '7', 'items' => array( array( 'source_name' => 'a', 'skip' => false, 'source_found' => null ) ) ) )['brak'], array( 'a' ) );
t_assert( 'error: pusty plan → wiersz z zerami, bez ostrzeżeń PHP, poza paczką (nic do druku)', $S::z_planu_sklepu( array() ), array( 'numer' => '#', 'gotowe' => 0, 'brak' => array(), 'pominiete' => array(), 'ostrzezenia' => array(), 'poza' => 'bez odbitek' ) );

/* --- 2.19.0: do druku tylko zamówienia z odbitkami (JPG i RAW nie idą do drukarni) */
$raw = array( 'order_no' => '2480', 'items' => array(
	array( 'source_name' => 'TEST_0001', 'type' => '', 'skip' => true, 'reason' => 'Brak pozycji do druku (np. tylko wersja elektroniczna).' ),
	array( 'source_name' => 'TEST_0002', 'type' => '', 'skip' => true, 'reason' => 'Brak pozycji do druku (np. tylko wersja elektroniczna).' ),
) );
t_assert( 'sklep: zamówienie RAW (same pozycje bez wydruku) → bez odbitek, poza paczką', array( $S::sklep_ma_odbitki( $raw ), $S::z_planu_sklepu( $raw )['poza'] ), array( false, 'bez odbitek' ) );
t_assert( 'sklep: jedna odbitka obok wersji elektronicznej wystarcza → w paczce', array( $S::sklep_ma_odbitki( $plan ), $w['poza'] ), array( true, '' ) );
$bez_rozmiaru = array( 'items' => array( array( 'source_name' => 'a', 'type' => 'Wydruk odbitki', 'skip' => true, 'reason' => 'Brak rozmiaru/wariantu (meta WAPF) — pozycja pominięta.' ) ) );
t_assert( 'error: odbitka bez rozmiaru to nadal odbitka — zostaje w paczce, żeby błąd było widać', $S::sklep_ma_odbitki( $bez_rozmiaru ), true );

/* --- 2.19.1: zamówienie z numerem wydruku innej paczki nie wchodzi drugi raz */
t_assert( 'paczka: numer innej paczki przy nowej paczce i przy „Dodaj” do innej → poza', array( $S::w_innej_paczce( '26ZiNMW4', '' ), $S::w_innej_paczce( '26ZiNMW4', '26ZiNMW7' ) ), array( true, true ) );
t_assert( 'error: bez numeru wydruku albo „Dodaj” do tej samej paczki (dokończenie brakujących plików) → wchodzi', array( $S::w_innej_paczce( '', '' ), $S::w_innej_paczce( '  ', '26ZiNMW4' ), $S::w_innej_paczce( '26ZiNMW4', '26ZiNMW4' ), $S::w_innej_paczce( ' 26ZiNMW4 ', '26ZiNMW4' ) ), array( false, false, false, false ) );
$wp = $S::oznacz_paczke( $w, '26ZiNMW4', '' );
t_assert( 'paczka: wiersz z odbitkami i numerem innej paczki → poza „już w paczce” z numerem tej paczki', array( $wp['poza'], $wp['paczka'], $S::razem( array( $wp ) ) ), array( 'już w paczce', '26ZiNMW4', array( 'gotowe' => 0, 'brak' => 0, 'pominiete' => 0 ) ) );
t_assert( 'error: bez numeru i ta sama paczka → wiersz bez zmian; RAW z numerem zostaje „bez odbitek”', array( $S::oznacz_paczke( $w, '', '' ), $S::oznacz_paczke( $w, '26ZiNMW4', '26ZiNMW4' ), $S::oznacz_paczke( $S::z_planu_sklepu( $raw ), '26ZiNMW4', '' )['poza'] ), array( $w, $w, 'bez odbitek' ) );

/* --- wiersz z planu galerii */
$zam   = array( 'numer' => '122', 'status' => 'paid' );
$gplan = array(
	'rows'      => array( array( 'opis' => 'Odbitka 15x23 — 01.jpg', 'blad' => '' ), array( 'opis' => 'Odbitka 15x23 — zdjęcie nr 9', 'blad' => 'Zdjęcia nie ma już w galerii — sprawdź sesję w FotoWyborze.' ) ),
	'pominiete' => array( 'Wersja cyfrowa: 3 zdj. (wersję cyfrową wydaje FotoDostęp)' ),
	'dodatki'   => array( 'Ramka × 2' ),
);
t_assert( 'galeria opłacona: gotowe, zdjęcie spoza galerii jako brak z powodem, cyfrowe i dodatki jako pominięte', $S::z_planu_galerii( $zam, $gplan ), array( 'numer' => '#122', 'gotowe' => 1, 'brak' => array( 'Odbitka 15x23 — zdjęcie nr 9 — Zdjęcia nie ma już w galerii — sprawdź sesję w FotoWyborze.' ), 'pominiete' => array( 'Wersja cyfrowa: 3 zdj. (wersję cyfrową wydaje FotoDostęp)', 'Ramka × 2 — bez pliku do druku, do dołożenia ręcznie' ), 'ostrzezenia' => array(), 'poza' => '' ) );
$niezapl = $S::z_planu_galerii( array( 'numer' => '121', 'status' => 'pending' ), $gplan );
t_assert( 'error: galeria nieopłacona — zero plików gotowych, ostrzeżenie i poza paczką (budowanie ją pominie)', array( $niezapl['gotowe'], $niezapl['ostrzezenia'], $niezapl['poza'] ), array( 0, array( 'Nieopłacone — nie wejdzie do paczki.' ), 'nieopłacone' ) );
$jpg = $S::z_planu_galerii( array( 'numer' => '126', 'status' => 'paid' ), array( 'rows' => array(), 'pominiete' => array( 'JPG: 1 zdj. (wersję cyfrową wydaje FotoDostęp)' ), 'dodatki' => array() ) );
t_assert( 'galeria opłacona, same JPG → poza paczką „bez odbitek” (2.19.0)', array( $jpg['gotowe'], $jpg['poza'], $S::galeria_ma_odbitki( array( 'rows' => array() ) ) ), array( 0, 'bez odbitek', false ) );
t_assert( 'galeria: same dodatki (pudełko) też bez odbitek; wiersz z błędem zdjęcia to odbitka', array( $S::galeria_ma_odbitki( array( 'rows' => array(), 'dodatki' => array( 'Pudełko × 1' ) ) ), $S::galeria_ma_odbitki( array( 'rows' => array( array( 'blad' => 'Zdjęcia nie ma już w galerii' ) ) ) ) ), array( false, true ) );

/* --- suma */
t_assert( 'razem: pliki gotowe, brakujące i pominięte ze wszystkich zamówień', $S::razem( array( $w, $S::z_planu_galerii( $zam, $gplan ), $niezapl ) ), array( 'gotowe' => 3, 'brak' => 2, 'pominiete' => 3 ) );
t_assert( 'razem (2.19.0): zamówienia poza paczką nie liczą się do pominiętych (JPG, RAW)', $S::razem( array( $w, $jpg, $S::z_planu_sklepu( $raw ) ) ), array( 'gotowe' => 2, 'brak' => 1, 'pominiete' => 1 ) );
t_assert( 'error: brak zamówień → same zera', $S::razem( array() ), array( 'gotowe' => 0, 'brak' => 0, 'pominiete' => 0 ) );

/* --- lista błędów po budowaniu */
$wyniki = array(
	array( 'name' => '013_Gabriela K', 'status' => 'ok', 'msg' => '/Wydruk/26X1/a.jpg', 'order' => '2473' ),
	array( 'name' => '099_Nie Ma', 'status' => 'missing', 'msg' => 'Plik nie znaleziony w magazynie źródłowym.', 'order' => '2473' ),
	array( 'name' => 'IMG_1', 'status' => 'skip', 'msg' => 'Brak pozycji do druku', 'order' => '2472' ),
	array( 'name' => '#77', 'status' => 'error', 'msg' => 'Nie znaleziono zamówienia.' ),
);
t_assert( 'po budowaniu: pliki z błędem po nazwie i z numerem zamówienia; skopiowane i pominięte nie są błędami', $S::bledy_z_wynikow( $wyniki ), array( '#2473: 099_Nie Ma — Plik nie znaleziony w magazynie źródłowym.', '#77 — Nie znaleziono zamówienia.' ) );
t_assert( 'error: brak wyników i wynik bez pól → pusta lista, bez ostrzeżeń PHP', array( $S::bledy_z_wynikow( array() ), $S::bledy_z_wynikow( array( array() ) ) ), array( array(), array() ) );

/* --- pełny skan magazynu */
t_assert( 'skan: brakuje pliku, a spis ma 15 minut lub więcej', array( $S::trzeba_skanowac( 1, 900, 900 ), $S::trzeba_skanowac( 3, 86400, 900 ) ), array( true, true ) );
t_assert( 'error: komplet plików ze starego spisu, brak pliku przy świeżym spisie, spis dopiero co zbudowany (null) → bez skanu', array( $S::trzeba_skanowac( 0, 86400, 900 ), $S::trzeba_skanowac( 2, 120, 900 ), $S::trzeba_skanowac( 2, null, 900 ) ), array( false, false, false ) );

/* --- kontekst numeru paczki z folderu zdjęcia */
$dir = '/MójKadr/SESJE/Zielony i Niebieski Motylek/2026/Zimowa/Bałtycka/Żłobek/Starsza/Gabriela K';
t_assert( 'kontekst: klient, rok i sezon z folderu pod magazynem', $S::kontekst_ze_sciezki( $dir, '/MójKadr/SESJE' ), array( 'client' => 'Zielony i Niebieski Motylek', 'season' => 'Zimowa', 'year' => '2026' ) );
t_assert( 'kontekst: magazyn ustawiony na folder klienta (pierwszy folder to rok)', $S::kontekst_ze_sciezki( $dir, '/MójKadr/SESJE/Zielony i Niebieski Motylek/' ), array( 'client' => 'Zielony i Niebieski Motylek', 'season' => 'Zimowa', 'year' => '2026' ) );
t_assert( 'kontekst: folder za rokiem, który nie jest sezonem, nie staje się sezonem', $S::kontekst_ze_sciezki( '/M/S/Motylki/2026/Bałtycka', '/M/S' ), array( 'client' => 'Motylki', 'season' => '', 'year' => '2026' ) );
t_assert( 'kontekst: bez folderu roku zostaje sam klient', $S::kontekst_ze_sciezki( '/M/S/Rodzina/Wigilia', '/M/S' ), array( 'client' => 'Rodzina', 'season' => '', 'year' => '' ) );
t_assert( 'error: folder poza magazynem, folder o podobnej nazwie, sam magazyn, pusty magazyn → pusty kontekst', array( $S::kontekst_ze_sciezki( '/Inny/Motylki/2026/Zimowa', '/M/S' ), $S::kontekst_ze_sciezki( '/M/SESJE2/Motylki/2026', '/M/SESJE' ), $S::kontekst_ze_sciezki( '/M/S', '/M/S' ), $S::kontekst_ze_sciezki( '/M/S/Motylki', '' ) ), array_fill( 0, 4, array( 'client' => '', 'season' => '', 'year' => '' ) ) );
t_assert( 'kontekst z planu: najczęstszy wśród znalezionych plików', $S::kontekst_z_planu( $plan ), array( 'client' => 'Zielony i Niebieski Motylek', 'season' => 'Zimowa', 'year' => '2026' ) );
t_assert( 'error: plan bez znalezionych plików → pusty kontekst', $S::kontekst_z_planu( array( 'source_root' => '/M/S', 'items' => array( array( 'source_found' => false, 'source_dir' => '' ) ) ) ), array( 'client' => '', 'season' => '', 'year' => '' ) );

/* --- numer paczki z takiego kontekstu (litery; licznik żyje w bazie) */
$k = $S::kontekst_ze_sciezki( $dir, '/MójKadr/SESJE' );
t_assert( 'numer paczki: inicjały klienta i litera sezonu jak w paczkach ze sklepu (26ZiNMZ…)', FotoZlecenia_Print_Batch::client_initials( $k['client'] ) . FotoZlecenia_Print_Batch::season_letter( $k['season'] ), 'ZiNMZ' );
$mieszany = array( 'source_root' => '/M/S', 'items' => array(
	array( 'source_found' => true, 'source_dir' => '/M/S/Rodzina/2025/Letnia' ),
	array( 'source_found' => true, 'source_dir' => '/M/S/Motylki/2026/Zimowa/a' ),
	array( 'source_found' => true, 'source_dir' => '/M/S/Motylki/2026/Zimowa/b' ),
) );
t_assert( 'kontekst z planu: pliki z dwóch sesji → wygrywa sesja z większością plików, nie pierwsza z brzegu', $S::kontekst_z_planu( $mieszany ), array( 'client' => 'Motylki', 'season' => 'Zimowa', 'year' => '2026' ) );
t_assert( 'prefiks numeru paczki: rok z folderu sesji (dwie cyfry), inicjały, litera sezonu', FotoZlecenia_Print_Batch::prefiks( 'Zielony i Niebieski Motylek', 'Zimowa', '2031' ), array( '31', 'ZiNM', 'Z' ) );
t_assert( 'error: prefiks bez klienta i sezonu → X i brak litery (jak dotąd dla zamówień bez sesji)', array_slice( FotoZlecenia_Print_Batch::prefiks( '', '', '2031' ), 1 ), array( 'X', '' ) );

/* --- 2.21.0: druk bez wpłaty po zatwierdzeniu */
$plan_w   = array(
	'rows'      => array( array( 'opis' => 'Odbitka 15x23 — 01.jpg', 'blad' => '' ), array( 'opis' => 'Odbitka 15x23 — zdjęcie nr 9', 'blad' => 'Zdjęcia nie ma już w galerii — sprawdź sesję w FotoWyborze.' ) ),
	'pominiete' => array( 'Wersja cyfrowa: 3 zdj. (wersję cyfrową wydaje FotoDostęp)' ),
	'dodatki'   => array( 'Ramka × 2' ),
);
$czeka_w  = array( 'id' => 40, 'numer' => '144', 'status' => 'pending' );
$oplac_w  = array( 'id' => 12, 'numer' => '122', 'status' => 'paid' );
$bez      = $S::z_planu_galerii( $czeka_w, $plan_w, false, true );
t_assert( 'bez wpłaty, zatwierdzone: liczone jak opłacone, z uwagą i znacznikiem w wierszu', array( $bez['gotowe'], $bez['poza'], $bez['bez_wplaty'] ?? null, $bez['ostrzezenia'] ), array( 1, '', true, array( 'Nieopłacone — idzie do druku bez wpłaty (zatwierdzone przez Ciebie).' ) ) );
$do_zgody = $S::z_planu_galerii( $czeka_w, $plan_w );
t_assert( 'error: czekające bez zatwierdzenia zostaje poza paczką i niesie numer do pola zatwierdzenia', array( $do_zgody['poza'], $do_zgody['galeria'] ?? null, $do_zgody['gotowe'], isset( $do_zgody['bez_wplaty'] ) ), array( 'nieopłacone', 40, 0, false ) );
$anul = $S::z_planu_galerii( array( 'id' => 41, 'numer' => '145', 'status' => 'cancelled' ), $plan_w, false, true );
t_assert( 'error: anulowane „zatwierdzone” i tak poza paczką, bez pola zatwierdzenia', array( $anul['poza'], array_key_exists( 'galeria', $anul ), $anul['gotowe'] ), array( 'nieopłacone', false, 0 ) );
t_assert( 'error: opłacone z „zatwierdzeniem” to zwykły wiersz — bez uwagi o braku wpłaty', $S::z_planu_galerii( $oplac_w, $plan_w, false, true ), $S::z_planu_galerii( $oplac_w, $plan_w ) );
t_assert( 'razem: zatwierdzone bez wpłaty liczy się w podsumowaniu paczki, niezatwierdzone — nie', $S::razem( array( $bez, $do_zgody ) ), array( 'gotowe' => 1, 'brak' => 1, 'pominiete' => 2 ) );
