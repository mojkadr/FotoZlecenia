<?php
/**
 * Odbiór odbitek (2.26.0, API zleceń 12): po „Zrealizowane” klient dostaje wiadomość o odbiorze ustawionym przy sesji
 * (FotoWybór podaje gotową treść w `odbior.tresc`), zdjęcie oddziału w mailu w miejscu `{zdjecie_oddzialu}`, w historii
 * czytelny znacznik, na karcie pakowania i na liście — oddział, sposób i dzień. Dane fikcyjne.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-realizacja.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wiadomosci.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-czesci.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-galerie.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-aplikacja-zlecenia.php';

$od_odbior = array( 'oddzial' => 'Leśna', 'sposob' => 'Odbiór w placówce', 'data' => '2027-01-12', 'kiedy' => 'wtorek, 12 stycznia 2027', 'miejsce' => 'Sala Jeżyków', 'tresc' => "Dzień dobry,\n\nodbitki czekają: wtorek, 12 stycznia 2027, Sala Jeżyków.\n\n{zdjecie_oddzialu}\n\nDziękuję!", 'zdjecie' => 'https://sklep.example/?fotopanel_file=501&v=thumb', 'zdjecie_mail' => 'https://sklep.example/?fotowybor_mini=77.501.abc' );

/* --- treść po „Zrealizowane” */
t_assert( 'zrealizowane w sesji z odbiorem → wiadomość o odbiorze z FotoWyboru', FotoZlecenia_Realizacja::tresc( 'zrealizowane', 'A12', $od_odbior ), $od_odbior['tresc'] );
t_assert(
	'error: bez odbioru (null, pusta treść, starszy FotoWybór bez pola, treść nie-tekst) → zwykła wiadomość o realizacji',
	array_map( static fn ( $o ): string => FotoZlecenia_Realizacja::tresc( 'zrealizowane', 'A12', $o ), array( null, array( 'tresc' => '  ' ), array( 'sposob' => 'X' ), array( 'tresc' => array( 'x' ) ), 'tekst' ) ),
	array_fill( 0, 5, "Dzień dobry,\n\nTwoje zamówienie nr A12 zostało zrealizowane. Dziękujemy za zamówienie!" )
);
t_assert( 'error: „W realizacji” z odbiorem → nadal wiadomość „w realizacji” (odbiór dopiero po spakowaniu)', str_contains( FotoZlecenia_Realizacja::tresc( 'w_realizacji', 'A12', $od_odbior ), 'jest w realizacji' ), true );

/* --- odbiór do pokazania (aplikacja, lista) */
t_assert( 'odbiór na kartę: oddział, sposób, dzień, miejsce, zdjęcie i czy wyjdzie wiadomość o odbiorze', FotoZlecenia_Realizacja::odbior( $od_odbior ), array( 'oddzial' => 'Leśna', 'sposob' => 'Odbiór w placówce', 'kiedy' => 'wtorek, 12 stycznia 2027', 'miejsce' => 'Sala Jeżyków', 'zdjecie' => 'https://sklep.example/?fotopanel_file=501&v=thumb', 'wiadomosc' => true ) );
t_assert( 'error: sesja bez odbioru → null; oddział bez sposobu → bez wiadomości; pola nie-tekst → puste', array( FotoZlecenia_Realizacja::odbior( null ), FotoZlecenia_Realizacja::odbior( array( 'oddzial' => 'Słoneczna', 'tresc' => '' ) )['wiadomosc'], FotoZlecenia_Realizacja::odbior( array( 'oddzial' => array( 'x' ), 'kiedy' => 5 ) )['oddzial'] . FotoZlecenia_Realizacja::odbior( array( 'kiedy' => 5 ) )['kiedy'] ), array( null, false, '' ) );

/* --- mail ze zdjęciem oddziału */
$od_mail = FotoZlecenia_Wiadomosci::mail_galerii( 'Sklep', 'https://sklep.example/', 'A12', 'Zima 2026', $od_odbior['tresc'], $od_odbior['zdjecie_mail'] );
$od_tresc = (string) strstr( $od_mail['html'], 'data-fz-mail-tresc' ); // Treść maila bez ukrytej zapowiedzi (ta też ma „Dziękuję!”).
t_assert( 'mail: zdjęcie oddziału w miejscu skrótu (między tekstem a podziękowaniem), stały adres, bez dosłownego skrótu (także w zapowiedzi)', array( substr_count( $od_mail['html'], '<img src="https://sklep.example/?fotowybor_mini=77.501.abc"' ), str_contains( $od_mail['html'], '{zdjecie_oddzialu}' ), strpos( $od_tresc, 'Sala Jeżyków' ) < strpos( $od_tresc, '<img' ) && strpos( $od_tresc, '<img' ) < strpos( $od_tresc, 'Dziękuję!' ) ), array( 1, false, true ) );
$od_bez = FotoZlecenia_Wiadomosci::mail_galerii( 'Sklep', 'https://sklep.example/', 'A12', '', "Tekst {zdjecie_oddzialu} w zdaniu.\n\n{zdjecie_oddzialu}", '' );
$od_zly = FotoZlecenia_Wiadomosci::mail_galerii( 'Sklep', 'https://sklep.example/', 'A12', '', "{zdjecie_oddzialu}", 'javascript:alert(1)' );
t_assert( 'error: skrót bez adresu zdjęcia, skrót w środku zdania, adres nie-http → bez obrazka i bez dosłownego skrótu', array( str_contains( $od_bez['html'] . $od_zly['html'], '<img' ), str_contains( $od_bez['html'] . $od_zly['html'], '{zdjecie_oddzialu}' ), str_contains( $od_bez['html'], '>Tekst  w zdaniu.<' ), str_contains( $od_zly['html'], 'javascript' ) ), array( false, false, true, false ) );
t_assert( 'historia: skrót zdjęcia jako czytelny znacznik', FotoZlecenia_Wiadomosci::do_historii( "Odbiór jutro.\n\n{zdjecie_oddzialu}" ), "Odbiór jutro.\n\n[zdjęcie oddziału]" );

/* --- karta pakowania */
$od_zam = array( 'id' => 77, 'numer' => 'A12', 'klient' => 'Ola K', 'sesja' => 'Zima 2026', 'email' => 'rodzic@example.com', 'odbior' => $od_odbior, 'linie' => array( array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka', 'format' => '15×23', 'dziecko' => 'Leśna/Ola K', 'sztuki' => 1, 'zdjecia' => array( array( 'id' => 11, 'plik' => 'Leśna/Ola K/01.jpg', 'sztuki' => 1, 'miniatura' => '' ) ) ) ) );
t_assert( 'karta pakowania niesie odbiór (oddział, sposób, zdjęcie oddziału) bez treści wiadomości i adresu do maila', FotoZlecenia_Aplikacja_Zlecenia::pakowanie( $od_zam, 'Opłacone', '02.12', 0 )['odbior'] ?? 'brak pola', FotoZlecenia_Realizacja::odbior( $od_odbior ) );
t_assert( 'error: zamówienie ze starszego FotoWyboru (bez pola) → odbiór null', array_key_exists( 'odbior', (array) FotoZlecenia_Aplikacja_Zlecenia::pakowanie( array_diff_key( $od_zam, array( 'odbior' => 1 ) ), 'Opłacone', '02.12', 0 ) ) ? FotoZlecenia_Aplikacja_Zlecenia::pakowanie( array_diff_key( $od_zam, array( 'odbior' => 1 ) ), 'Opłacone', '02.12', 0 )['odbior'] : 'brak pola', null );
