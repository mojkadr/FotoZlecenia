<?php
/**
 * Dopasowanie operacji z wyciągu do zamówień raportu (2.24.0): numer zamówienia z tytułu przelewu (tylko po słowie
 * „zamówienie”/„nr”/„numer”), a bez numeru — nadawca i kwota. Wypłata z numerem zamówienia = zwrot. Dane zmyślone.
 */

declare(strict_types=1);

require_once __DIR__ . '/pomocnicy-wplaty.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wplaty-dopasowanie.php';

$fz_grupy = FotoZlecenia_Wplaty_Dopasowanie::grupy( array(
	fz_zam( '15', '2026-11-30', 120.00 ),
	fz_zam( '146', '2026-12-14', 80.00, 'Ewa Zielińska' ),
	fz_zam( '146', '2026-12-14', 40.00, 'Ewa Zielińska' ), // druga część tej samej wpłaty (zamówienie z dwóch sesji)
	fz_zam( '12', '2026-12-01', 55.50, 'Piotr Wiśniewski' ),
) );

t_assert( 'grupy: części z jednym numerem to jedna wpłata — kwoty zsumowane', array( $fz_grupy['146']['brutto'], $fz_grupy['146']['netto'], $fz_grupy['15']['brutto'] ), array( 12000, 12000, 12000 ) );

$fz_d = FotoZlecenia_Wplaty_Dopasowanie::dopasuj( array(
	fz_op( '2026-12-01', 12000, 'ZAMÓWIENIE NR 15' ),
	fz_op( '2026-12-14', 12000, 'Zamowienie numer 146 Ola i Kuba' ),
	fz_op( '2026-12-02', 5550, 'Opłata za zdjęcia', 'PIOTR WISNIEWSKI UL. DLUGA 12' ),        // bez numeru: nadawca + kwota
	fz_op( '2026-12-03', 9900, 'Płatność BLIK 03.12.2026 Nr transakcji 12345678901' ),         // obcy wpływ
	fz_op( '2026-12-05', -4000, 'Zwrot za zamówienie nr 146' ),
	fz_op( '2026-12-06', -10000, 'Przelew na konto oszczędnościowe', 'Mój Kadr' ),             // wypłata spoza sklepu
), $fz_grupy );

t_assert( 'numer z tytułu: „ZAMÓWIENIE NR 15” i „Zamowienie numer 146”', array_map( 'strval', array_keys( $fz_d['wplaty'] ) ), array( '15', '146', '12' ) );
t_assert( 'bez numeru w tytule: nadawca (bez polskich znaków, wielkimi) + kwota = zamówienie', $fz_d['wplaty']['12'][0]['data'], '2026-12-02' );
t_assert( 'wpływ bez zamówienia (BLIK, „Nr transakcji” to nie numer zamówienia) — do sprawdzenia', array_column( $fz_d['bez_zamowienia'], 'kwota' ), array( 9900 ) );
t_assert( 'wypłata z numerem zamówienia = zwrot do tego zamówienia', array_map( static fn ( array $z ): array => array( $z['numer'], $z['operacja']['kwota'] ), $fz_d['zwroty'] ), array( array( '146', -4000 ) ) );
t_assert( 'wypłata spoza sklepu nie jest zwrotem', count( $fz_d['zwroty'] ), 1 );

$fz_bez = static fn ( array $ops, ?array $grupy = null ): array => array_column( FotoZlecenia_Wplaty_Dopasowanie::dopasuj( $ops, $grupy ?? $fz_grupy )['bez_zamowienia'], 'tytul' );
t_assert( 'error: goła liczba w tytule („Zdjęcia 15”) nie jest numerem zamówienia', $fz_bez( array( fz_op( '2026-12-01', 12000, 'Zdjęcia 15' ) ) ), array( 'Zdjęcia 15' ) );
t_assert( 'error: data w tytule („12.12.2026”) przy zamówieniu nr 12 — bez dopasowania', $fz_bez( array( fz_op( '2026-12-12', 5550, 'Przelew 12.12.2026' ) ) ), array( 'Przelew 12.12.2026' ) );
t_assert( 'numer z zerem na przodzie („nr 015”) = zamówienie 15', array_map( 'strval', array_keys( FotoZlecenia_Wplaty_Dopasowanie::dopasuj( array( fz_op( '2026-12-01', 12000, 'zam nr 015' ) ), $fz_grupy )['wplaty'] ) ), array( '15' ) );

$fz_dwa = FotoZlecenia_Wplaty_Dopasowanie::dopasuj( array( fz_op( '2026-12-01', 17550, 'Zamówienie nr 15 i nr 12', 'Jan Kowalski', 'k1' ) ), $fz_grupy );
t_assert( 'jeden przelew za dwa zamówienia — wpłata przy obu, przelew pamięta oba numery', array( array_map( 'strval', array_keys( $fz_dwa['wplaty'] ) ), $fz_dwa['przelewy']['k1'] ), array( array( '15', '12' ), array( '15', '12' ) ) );

$fz_blizniaki = FotoZlecenia_Wplaty_Dopasowanie::grupy( array( fz_zam( '20', '2026-12-01', 50.00, 'Anna Nowak' ), fz_zam( '21', '2026-12-02', 50.00, 'Anna Nowak' ) ) );
t_assert( 'error: dwa zamówienia klienta na tę samą kwotę, przelew bez numeru — nie zgadujemy', $fz_bez( array( fz_op( '2026-12-03', 5000, 'Zdjęcia', 'ANNA NOWAK' ) ), $fz_blizniaki ), array( 'Zdjęcia' ) );
t_assert( 'error: zamówienie opłacone przelewem z numerem nie bierze drugiego przelewu „po nazwisku”', $fz_bez( array( fz_op( '2026-12-01', 12000, 'Zamowienie nr 15', 'ANNA NOWAK', 'a' ), fz_op( '2026-12-02', 12000, 'Zdjęcia', 'ANNA NOWAK', 'b' ) ) ), array( 'Zdjęcia' ) );
t_assert( 'error: jedno słowo w nazwisku klienta („Janek M”) — po nadawcy nie dopasowujemy', $fz_bez( array( fz_op( '2026-12-03', 5000, 'Zdjęcia', 'JANEK MALINOWSKI' ) ), FotoZlecenia_Wplaty_Dopasowanie::grupy( array( fz_zam( '30', '2026-12-01', 50.00, 'Janek M' ) ) ) ), array( 'Zdjęcia' ) );
t_assert( 'error: imię jako fragment innego słowa („Ola Kot” ≠ „OLAF KOTLAREK”)', $fz_bez( array( fz_op( '2026-12-03', 5000, 'Zdjęcia', 'OLAF KOTLAREK' ) ), FotoZlecenia_Wplaty_Dopasowanie::grupy( array( fz_zam( '31', '2026-12-01', 50.00, 'Ola Kot' ) ) ) ), array( 'Zdjęcia' ) );
t_assert( 'zwrot bez numeru w tytule, do klienta zamówienia (kwota częściowa)', array_column( FotoZlecenia_Wplaty_Dopasowanie::dopasuj( array( fz_op( '2026-12-05', -1000, 'Zwrot', 'Piotr Wiśniewski' ) ), $fz_grupy )['zwroty'], 'numer' ), array( '12' ) );

$fz_zwroty = static fn ( array $ops ): array => array_column( FotoZlecenia_Wplaty_Dopasowanie::dopasuj( $ops, $fz_grupy )['zwroty'], 'numer' );
t_assert( 'error: wypłata „FV nr 15/2026” (faktura — bez „zamówienie” ani „zwrot”) przy zamówieniu nr 15 nie jest zwrotem', $fz_zwroty( array( fz_op( '2026-12-10', -3000, 'FV nr 15/2026 odbitki', 'Fotolab' ) ) ), array() );
t_assert( 'error: wypłata większa niż zamówienie nie jest zwrotem — z numerem ani do klienta o tym nazwisku (pensja)', $fz_zwroty( array( fz_op( '2026-12-10', -50000, 'Zwrot za zamówienie nr 15' ), fz_op( '2026-12-11', -900000, 'Wynagrodzenie grudzień', 'Piotr Wiśniewski' ) ) ), array() );
t_assert( 'zwrot całego zamówienia (kwota równa zamówieniu), tytuł „Zwrot nr 15”', $fz_zwroty( array( fz_op( '2026-12-10', -12000, 'Zwrot nr 15' ) ) ), array( '15' ) );
$fz_czeka = FotoZlecenia_Wplaty_Dopasowanie::grupy( array( fz_zam( '50', '2026-12-01', 10.00 ), fz_zam( '50', '2026-12-01', 5.00 ) + array( 'oczekuje' => true ), fz_zam( '51', '2026-12-01', 10.00 ) ) );
t_assert( 'grupy: zamówienie czekające w sklepie na wpłatę (pole „oczekuje” w dowolnej części) — grupa czeka', array( $fz_czeka['50']['oczekuje'], $fz_czeka['51']['oczekuje'] ), array( true, false ) );
