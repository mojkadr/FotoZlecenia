<?php
/**
 * Zamówienie zastąpione (2.24.0): zamówienie z galerii czeka na wpłatę, a klient (ten sam e-mail) PO jego złożeniu
 * zapłacił za inne — stare jest prawie na pewno do usunięcia, a przypomnienie o wpłacie tylko by klienta zirytowało.
 * Dane zmyślone.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-zastapione.php';
require_once dirname( __DIR__ ) . '/admin/class-fz-zastapione-panel.php';

function fz_zg( int $id, string $numer, string $status, string $utworzone, ?string $oplacone = null, string $email = 'rodzic@example.com', string $sesja = 'Motylki — zima 2026' ): array {
	return array( 'id' => $id, 'numer' => $numer, 'status' => $status, 'utworzone' => $utworzone, 'oplacone' => $oplacone, 'email' => $email, 'sesja' => $sesja, 'kasa' => 'fc' );
}

$fz_zs = static fn ( array $lista ): array => FotoZlecenia_Zastapione::wykryj( $lista );

t_assert(
	'nieopłacone, potem opłacone z tym samym e-mailem (inna wielkość liter) — zastąpione, ta sama sesja',
	$fz_zs( array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00', ' Rodzic@Example.COM ' ) ) ),
	array( 1 => array( 'numery' => array( '146' ), 'oplacone' => '2026-12-14 09:05:00', 'ta_sama_sesja' => true ) )
);
t_assert(
	'dwa nowe opłacone zamówienia (każde dziecko osobno) — oba numery, w kolejności wpłat',
	$fz_zs( array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 3, '147', 'paid', '2026-12-14 09:10:00', '2026-12-14 09:20:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00' ) ) )[1]['numery'],
	array( '146', '147' )
);
t_assert(
	'opłacone zamówienie w dwóch częściach (dwie sesje, jeden numer) — numer raz; sesja pasuje do jednej z części',
	$fz_zs( array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00', 'rodzic@example.com', 'Biedronki — zima 2026' ), fz_zg( 3, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00' ) ) )[1],
	array( 'numery' => array( '146' ), 'oplacone' => '2026-12-14 09:05:00', 'ta_sama_sesja' => true )
);
t_assert(
	'zamówienie założone wcześniej, ale opłacone po złożeniu nieopłaconego — też zastępuje',
	array_keys( $fz_zs( array( fz_zg( 2, '101', 'paid', '2026-11-30 10:00:00', '2026-12-03 08:00:00' ), fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ) ) ) ),
	array( 1 )
);
t_assert(
	'inna sesja — oznaczone, ale bez „ta sama sesja” (rodzeństwo w innej grupie: sprawdzić przed usunięciem)',
	$fz_zs( array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00', 'rodzic@example.com', 'Biedronki — zima 2026' ) ) )[1]['ta_sama_sesja'],
	false
);
t_assert(
	'opłacone bez daty wpłaty (pakiet z góry) — liczy się data złożenia',
	$fz_zs( array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00' ) ) )[1]['oplacone'],
	'2026-12-14 09:00:00'
);
t_assert(
	'error: opłacone PRZED złożeniem nieopłaconego — to nowy zakup, nie zastąpienie',
	$fz_zs( array( fz_zg( 2, '90', 'paid', '2026-11-20 10:00:00', '2026-11-21 10:00:00' ), fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ) ) ),
	array()
);
t_assert(
	'error: inny e-mail, pusty e-mail, druga część tego samego zamówienia — nic',
	$fz_zs( array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00', 'ktos.inny@example.com' ), fz_zg( 3, '150', 'pending', '2026-12-01 10:00:00', null, '' ), fz_zg( 4, '151', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00', '' ), fz_zg( 5, '102', 'paid', '2026-12-02 10:00:00', '2026-12-02 10:00:00' ) ) ),
	array()
);
t_assert(
	'error: anulowane albo dwa nieopłacone — nic do oznaczenia',
	$fz_zs( array( fz_zg( 1, '102', 'cancelled', '2026-12-01 10:00:00' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00' ), fz_zg( 3, '103', 'pending', '2026-12-02 10:00:00', null, 'drugi@example.com' ), fz_zg( 4, '104', 'pending', '2026-12-03 10:00:00', null, 'drugi@example.com' ) ) ),
	array()
);
t_assert(
	'opis: ta sama sesja — nie przypominać; 2.25.0: do anulowania albo usunięcia (nie zawsze da się usunąć)',
	FotoZlecenia_Zastapione_Panel::opis( array( 'numery' => array( '146', '147' ), 'oplacone' => '', 'ta_sama_sesja' => true ), '14.12' ),
	'Prawdopodobnie zastąpione przez #146, #147 (opłacone 14.12): ten sam e-mail i sesja. Nie przypominaj o wpłacie — do anulowania albo usunięcia.'
);
t_assert(
	'2.25.0: link z komunikatu szuka starego zamówienia razem z nowymi — oba obok siebie na liście',
	FotoZlecenia_Zastapione_Panel::fraza( '102', array( 'numery' => array( '146', '147' ), 'oplacone' => '', 'ta_sama_sesja' => true ) ),
	'102, 146, 147'
);
t_assert(
	'opis: inna sesja — sprawdzić przed przypomnieniem',
	FotoZlecenia_Zastapione_Panel::opis( array( 'numery' => array( '146' ), 'oplacone' => '', 'ta_sama_sesja' => false ), '14.12' ),
	'Ten sam e-mail opłacił później #146 (14.12, inna sesja). Sprawdź, zanim przypomnisz o wpłacie.'
);
t_assert( 'error: znaczek bez wykrycia — pusty', FotoZlecenia_Zastapione_Panel::znaczek( array( 'zastapione' => null ) ), '' );
t_assert(
	'lista do komunikatu: numer starego zamówienia raz (dwie części), z numerami nowych',
	FotoZlecenia_Zastapione::do_komunikatu(
		array( fz_zg( 1, '102', 'pending', '2026-12-01 10:00:00' ), fz_zg( 5, '102', 'pending', '2026-12-01 10:00:00', null, 'rodzic@example.com', 'Biedronki — zima 2026' ), fz_zg( 2, '146', 'paid', '2026-12-14 09:00:00', '2026-12-14 09:05:00' ) ),
		array( 1 => array( 'numery' => array( '146' ), 'oplacone' => '2026-12-14 09:05:00', 'ta_sama_sesja' => true ), 5 => array( 'numery' => array( '146' ), 'oplacone' => '2026-12-14 09:05:00', 'ta_sama_sesja' => false ) )
	),
	array( '102' => array( 'numery' => array( '146' ), 'oplacone' => '2026-12-14 09:05:00', 'ta_sama_sesja' => true ) )
);
