<?php
/**
 * Formularz raportu miesięcznego (2.24.0): kilka plików naraz z $_FILES, tylko pliki MT940 do 5 MB, zakres zamówień
 * od 92 dni przed pierwszą operacją, tryb zwrotów tylko z listy. Dane zmyślone.
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs/wp-error.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wyciag-mt940.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-raport-miesieczny-strona.php';

$fz_files = array(
	'name'     => array( 'Wyciag_listopad.sta', '', 'grudzien.MT940' ),
	'type'     => array( 'application/octet-stream', '', 'text/plain' ),
	'tmp_name' => array( '/tmp/php1', '', '/tmp/php2' ),
	'error'    => array( UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK ),
	'size'     => array( 18054, 0, 900 ),
);
t_assert( 'pliki: kilka plików z jednego pola, puste pole pominięte', array_column( FotoZlecenia_Raport_Miesieczny_Strona::pliki( $fz_files ), 'name' ), array( 'Wyciag_listopad.sta', 'grudzien.MT940' ) );
t_assert( 'pliki: jeden plik (pole bez [])', array_column( FotoZlecenia_Raport_Miesieczny_Strona::pliki( array( 'name' => 'a.sta', 'tmp_name' => '/tmp/x', 'error' => UPLOAD_ERR_OK, 'size' => 10 ) ), 'name' ), array( 'a.sta' ) );
t_assert( 'error: pliki — brak pola', FotoZlecenia_Raport_Miesieczny_Strona::pliki( null ), array() );

$fz_plik = static fn ( string $nazwa, int $blad = UPLOAD_ERR_OK, int $rozmiar = 100 ): ?string => FotoZlecenia_Raport_Miesieczny_Strona::sprawdz_plik( array( 'name' => $nazwa, 'tmp_name' => '/tmp/x', 'error' => $blad, 'size' => $rozmiar ) );
t_assert( 'plik .sta i .mt940 przyjęty', array( $fz_plik( 'Wyciag.sta' ), $fz_plik( 'wyciag.MT940' ), $fz_plik( 'wyciag.txt' ) ), array( null, null, null ) );
t_assert( 'error: PDF zamiast MT940 — komunikat, co pobrać z banku', $fz_plik( 'wyciag.pdf' ), 'To nie jest plik MT940. Pobierz z banku wyciąg w formacie MT940 (plik .sta).' );
t_assert( 'error: plik ponad 5 MB', $fz_plik( 'wyciag.sta', UPLOAD_ERR_OK, FotoZlecenia_Wyciag_Mt940::MAKS_ROZMIAR + 1 ), 'Plik jest za duży (limit 5 MB).' );
t_assert( 'error: błąd wgrywania', $fz_plik( 'wyciag.sta', UPLOAD_ERR_PARTIAL ), 'Plik nie wgrał się do końca — spróbuj jeszcze raz.' );

t_assert( 'zakres zamówień: od 92 dni przed pierwszą operacją do ostatniej', FotoZlecenia_Raport_Miesieczny_Strona::zakres( array( array( 'data' => '2026-11-30' ), array( 'data' => '2026-12-16' ) ) ), array( 'od' => '2026-08-30', 'do' => '2026-12-16' ) );
t_assert( 'tryb zwrotów: „pomniejsz”', FotoZlecenia_Raport_Miesieczny_Strona::tryb_zwrotow( 'pomniejsz' ), 'pomniejsz' );
t_assert( 'error: tryb zwrotów spoza listy — osobno', FotoZlecenia_Raport_Miesieczny_Strona::tryb_zwrotow( 'cokolwiek' ), 'osobno' );
