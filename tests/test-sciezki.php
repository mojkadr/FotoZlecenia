<?php
/**
 * Foldery na NAS-ie (2.17.0): z FotoPanelem obowiązują foldery z jego ekranu „Foldery na NAS-ie”, bez niego —
 * opcja własna FotoZleceń. Przeniesienie dotychczasowych wartości do FotoPanelu niczego nie nadpisuje.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-sciezki.php';

$S        = 'FotoZlecenia_Sciezki';
$domyslne = array( 'magazyn' => '/MójKadr/Sesje', 'raw' => '', 'druk' => '/MójKadr/Druk' );
$wlasne   = array( 'source_path' => 'MójKadr/SESJE/', 'raw_path' => '/MójKadr/RAW', 'print_build_path' => '/MójKadr/Wydruk/', 'host' => 'nas.example' );

/* --- które foldery obowiązują */
t_assert( 'bez FotoPanelu: foldery z opcji własnej, ukośniki uporządkowane', $S::wybierz( $wlasne, null ), array( 'magazyn' => '/MójKadr/SESJE', 'raw' => '/MójKadr/RAW', 'druk' => '/MójKadr/Wydruk' ) );
t_assert( 'error: pusta, zepsuta i niepełna opcja własna → foldery domyślne, RAW pusty', array( $S::wybierz( array(), null ), $S::wybierz( false, null ), $S::wybierz( array( 'source_path' => array( 'x' ), 'raw_path' => 7, 'print_build_path' => ' / ' ), null ) ), array( $domyslne, $domyslne, $domyslne ) );
t_assert( 'z FotoPanelem: obowiązują foldery z jego ekranu, opcja własna nie ma głosu', $S::wybierz( $wlasne, array( 'source_path' => '/Foto/Sesje', 'raw_path' => '/Foto/RAW', 'print_build_path' => '/Foto/Druk' ) ), array( 'magazyn' => '/Foto/Sesje', 'raw' => '/Foto/RAW', 'druk' => '/Foto/Druk' ) );
t_assert( 'error: puste pola w FotoPanelu → foldery domyślne, a nie stare wartości z opcji własnej', $S::wybierz( $wlasne, array( 'source_path' => '', 'raw_path' => '', 'print_build_path' => '' ) ), $domyslne );

/* --- przeniesienie dotychczasowych folderów do FotoPanelu */
$brak = array( 'magazyn' => false, 'raw' => false, 'druk' => false );
t_assert( 'przeniesienie: FotoPanel bez folderów dostaje wszystkie trzy z FotoZleceń', $S::plan_przeniesienia( $wlasne, $brak ), array( 'magazyn' => '/MójKadr/SESJE', 'raw' => '/MójKadr/RAW', 'druk' => '/MójKadr/Wydruk' ) );
t_assert( 'przeniesienie: pusty „Folder z sesjami” rdzenia też dostaje magazyn FotoZleceń', $S::plan_przeniesienia( $wlasne, array( 'magazyn' => '', 'raw' => '/Foto/RAW', 'druk' => '/Foto/Druk' ) ), array( 'magazyn' => '/MójKadr/SESJE' ) );
t_assert( 'error: folder z sesjami ustawiony w FotoPanelu nie jest nadpisywany magazynem FotoZleceń', $S::plan_przeniesienia( $wlasne, array( 'magazyn' => '/Foto/Sesje' ) + $brak ), array( 'raw' => '/MójKadr/RAW', 'druk' => '/MójKadr/Wydruk' ) );
t_assert( 'error: folder RAW wyczyszczony w FotoPanelu (opcja istnieje, pusta) nie wraca ze starych ustawień', $S::plan_przeniesienia( $wlasne, array( 'raw' => '' ) + $brak ), array( 'magazyn' => '/MójKadr/SESJE', 'druk' => '/MójKadr/Wydruk' ) );
t_assert( 'error: puste i zepsute ustawienia FotoZleceń → nic do przeniesienia', array( $S::plan_przeniesienia( array( 'source_path' => '', 'raw_path' => ' / ' ), $brak ), $S::plan_przeniesienia( false, $brak ), $S::plan_przeniesienia( array( 'print_build_path' => array( 'x' ) ), $brak ) ), array( array(), array(), array() ) );
t_assert( 'error: foldery domyślne z aktywacji (nowa instalacja) nie są wpisywane do FotoPanelu', $S::plan_przeniesienia( array( 'source_path' => '/MójKadr/Sesje', 'print_build_path' => '/MójKadr/Druk', 'raw_path' => '' ), $brak ), array() );
t_assert( 'komunikat o magazynie wskazuje miejsce, w którym naprawdę ustawia się folder', array( $S::opis_miejsca( true ), $S::opis_miejsca( false ) ), array( 'FotoPanel → Połączenie z NAS → „Folder z sesjami”', 'FotoZlecenia → Ustawienia → NAS i ścieżki → „Ścieżka magazynu zdjęć”' ) );

/* --- pola na ekranie „Foldery na NAS-ie” FotoPanelu */
$rdzen = array( 'sessions' => array( 'label' => 'Folder z sesjami', 'help' => 'Tu wrzucasz foldery kolejnych sesji.', 'option' => 'fotopanel_sessions_folder', 'default' => '', 'write' => false ) );
$pola  = $S::pola_fotopanelu( $rdzen );
t_assert( 'pola: FotoZlecenia dopisują folder RAW (odczyt) i folder druku (zapis), każdy z własną opcją', array( array_keys( $pola ), $pola['fz_raw']['option'], $pola['fz_raw']['write'], $pola['fz_druk']['option'], $pola['fz_druk']['write'], $pola['fz_druk']['default'] ), array( array( 'sessions', 'fz_raw', 'fz_druk' ), 'fotozlecenia_nas_raw', false, 'fotozlecenia_nas_druk', true, '/MójKadr/Druk' ) );
t_assert( 'pola: opis folderu z sesjami mówi, że FotoZlecenia szukają tam zdjęć; opcja rdzenia nietknięta', array( str_starts_with( $pola['sessions']['help'], 'Tu wrzucasz foldery kolejnych sesji. FotoZlecenia szukają tu zdjęć do druku' ), $pola['sessions']['option'], $pola['sessions']['label'] ), array( true, 'fotopanel_sessions_folder', 'Folder z sesjami' ) );
t_assert( 'error: filtr dostał śmieci zamiast listy pól → same pola FotoZleceń, bez błędu', array_keys( $S::pola_fotopanelu( 'x' ) ), array( 'fz_raw', 'fz_druk' ) );
