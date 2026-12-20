<?php
/** Zmyślone zamówienia raportu i operacje z wyciągu — wspólne dla testów dopasowania i raportu miesięcznego (2.24.0). */

declare(strict_types=1);

function fz_zam( string $numer, string $data, float $brutto, string $klient = 'Anna Nowak', ?float $netto = null ): array {
	return array( 'date_purchase' => $data, 'order_number' => $numer, 'status' => 'Opłacone', 'customer' => $klient, 'revenue_net' => $netto ?? $brutto, 'total_gross' => $brutto, 'payment_method' => 'Fluent Cart — galeria Motylki' );
}

function fz_op( string $data, int $kwota, string $tytul, string $kontrahent = 'Jan Kowalski', string $klucz = '' ): array {
	return array( 'data' => $data, 'kwota' => $kwota, 'tytul' => $tytul, 'kontrahent' => $kontrahent, 'klucz' => '' !== $klucz ? $klucz : md5( $data . $kwota . $tytul ) );
}
