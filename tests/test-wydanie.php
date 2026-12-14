<?php
/**
 * Trwały ślad nadania dostępu przy zamówieniu (2.21.0): znaczek „dostęp nadany” zostaje na liście po przeładowaniu
 * i mówi, kiedy do klienta wyszedł mail z linkiem — albo ostrzega, że nie wyszedł.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-pjo-qnap-client.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-zamowienie-reczne.php';
require_once dirname( __DIR__ ) . '/includes/class-fz-wydanie.php';

$W      = 'FotoZlecenia_Wydanie';
$gotowe = array( 'stan' => 'gotowe', 'opis' => '[FotoDostęp] Mail z dostępem wysłany.' );
$nadano = '2026-12-14 01:07:40';

/* --- data z zapisu przy zamówieniu */
t_assert( 'data: zapis z bazy → dzień.miesiąc.rok godzina:minuta', $W::data( '2026-12-14 01:07:33' ), '14.12.2026 01:07' );
t_assert( 'error: pusty zapis, sama data bez godziny, śmieci → pusty napis (daty nie zgadujemy)', array_map( array( $W, 'data' ), array( '', null, '2026-12-14', 'wczoraj', '<b>2026</b>' ) ), array( '', '', '', '', '' ) );

/* --- znaczek po udanym nadaniu */
$slad = $W::slad( $gotowe, '', $nadano, '2026-12-14 01:07:33' );
t_assert( 'ślad: mail wyszedł przy nadaniu → znaczek mówi kiedy; data nadania i notatki w podpowiedzi', array( $slad['stan'], $slad['tekst'], $slad['mail'], $slad['opis'] ), array( 'gotowe', '✅ dostęp nadany · ✉ wysłano 14.12.2026 01:07', 'jest', 'Dostęp nadany 14.12.2026 01:07. [FotoDostęp] Mail z dostępem wysłany.' ) );
$brak = $W::slad( $gotowe, '', $nadano, '' );
t_assert( 'error: przy zamówieniu nie ma zapisu o mailu (poczta padła albo wtyczka wydająca go nie zapisuje) → ostrzeżenie, nie „wysłano”', array( $brak['tekst'], $brak['mail'] ), array( '✅ dostęp nadany 14.12.2026 01:07 · ⚠ brak zapisu o wysłaniu maila', 'brak' ) );
$stary = $W::slad( $gotowe, '2026-12-10 00:05:53', $nadano, '2026-12-10 00:05:53' );
t_assert( 'error: ponowne nadanie, przy którym mail nie wyszedł (zapis taki sam jak przed nadaniem) → ostrzeżenie z datą ostatniego maila', array( $stary['tekst'], $stary['mail'] ), array( '✅ dostęp nadany 14.12.2026 01:07 · ⚠ mail nie wyszedł (ostatni 10.12.2026 00:05)', 'brak' ) );
t_assert( 'ślad: nadanie sprzed 2.21.0 (bez zapisu „przed”) i późniejsze „wyślij ponownie” → data ostatniego maila', array( $W::slad( $gotowe, null, $nadano, '2026-12-10 00:05:53' )['tekst'], $W::slad( $gotowe, '2026-12-10 00:05:53', $nadano, '2026-12-15 09:30:00' )['tekst'] ), array( '✅ dostęp nadany · ✉ wysłano 10.12.2026 00:05', '✅ dostęp nadany · ✉ wysłano 15.12.2026 09:30' ) );
$bez_daty = $W::slad( array( 'stan' => 'gotowe', 'opis' => '' ), null, '', '' );
t_assert( 'error: nieznany czas nadania → znaczek i podpowiedź bez zmyślonej daty', array( $bez_daty['tekst'], $bez_daty['opis'] ), array( '✅ dostęp nadany · ⚠ brak zapisu o wysłaniu maila', '' ) );

/* --- odczyt śladu z zamówienia: to woła lista przy każdym wierszu i odpytanie znaczka */
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( string $format, ?int $czas = null ): string { return gmdate( $format, (int) $czas + 3600 ); } // Czas strony: zima, UTC+1.
}
require_once dirname( __DIR__ ) . '/admin/class-fz-zamowienie-reczne-panel.php';

$P          = 'FotoZlecenia_Zamowienie_Reczne_Panel';
$od         = gmmktime( 0, 7, 40, 12, 14, 2026 ); // 01:07:40 czasu strony.
$zamowienie = static fn ( $zapis, string $mail = '' ): object => new class( $zapis, $mail ) {
	private $meta;
	public function __construct( $zapis, string $mail ) { $this->meta = array( '_fz_wydanie_w_tle' => $zapis, '_fotodostep_mail_at' => $mail ); }
	public function get_meta( string $klucz ) { return $this->meta[ $klucz ] ?? ''; }
};

$nadane = $P::stan_zamowienia( $zamowienie( array( 'stan' => 'gotowe', 'od' => $od, 'opis' => 'Mail z dostępem wysłany.', 'mail_przed' => '' ), '2026-12-14 01:07:33' ) );
t_assert( 'zamówienie: nadane, mail wyszedł → napis z datą maila, czas nadania w czasie strony', $nadane, array( 'stan' => 'gotowe', 'opis' => 'Dostęp nadany 14.12.2026 01:07. Mail z dostępem wysłany.', 'tekst' => '✅ dostęp nadany · ✉ wysłano 14.12.2026 01:07', 'mail' => 'jest' ) );
t_assert( 'error: zamówienie bez zapisu nadawania i ze śmieciami w zapisie → pusty stan, wiersz listy bez znaczka', array( $P::stan_zamowienia( $zamowienie( '' ) ), $P::stan_zamowienia( $zamowienie( 'gotowe', '2026-12-14 01:07:33' ) ) ), array_fill( 0, 2, array( 'stan' => '', 'opis' => '' ) ) );
t_assert( 'zamówienie: nadawanie trwa → sam stan, bez napisu o mailu', $P::stan_zamowienia( $zamowienie( array( 'stan' => 'w_toku', 'od' => time(), 'opis' => '' ), '2026-12-10 00:05:53' ) ), array( 'stan' => 'w_toku', 'opis' => '' ) );
$ponowne = $P::stan_zamowienia( $zamowienie( array( 'stan' => 'gotowe', 'od' => $od, 'opis' => '', 'mail_przed' => '2026-12-10 00:05:53' ), '2026-12-10 00:05:53' ) );
t_assert( 'error: zamówienie nadane ponownie, zapis maila ten sam co przed nadaniem → ostrzeżenie, nie „wysłano”', array( $ponowne['tekst'], $ponowne['mail'] ), array( '✅ dostęp nadany 14.12.2026 01:07 · ⚠ mail nie wyszedł (ostatni 10.12.2026 00:05)', 'brak' ) );
$stare = $P::stan_zamowienia( $zamowienie( array( 'stan' => 'gotowe' ) ) );
t_assert( 'error: zapis sprzed 2.21.0 bez czasu, pola „przed” i maila → znaczek bez daty, z ostrzeżeniem (lista się nie wywraca)', array( $stare['tekst'], $stare['mail'], $stare['opis'] ), array( '✅ dostęp nadany · ⚠ brak zapisu o wysłaniu maila', 'brak', '' ) );
