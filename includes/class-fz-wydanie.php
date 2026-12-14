<?php
/**
 * Trwały ślad nadania dostępu przy zamówieniu na liście (2.21.0). Do 2.20.0 znaczek „✅ dostęp nadany” pokazywał się
 * tylko na żywo i znikał po przeładowaniu — nie było widać, czy klient dostał maila z linkiem ani kiedy.
 * Teraz zostaje: czas nadania z zapisu FotoZleceń, czas maila z zapisu wtyczki wydającej (FotoDostęp zapisuje każdą
 * udaną wysyłkę do klienta, także „wyślij ponownie” ze swojego ekranu).
 *
 * Czysta logika (testy bez WordPressa). Odczyt z zamówienia: FotoZlecenia_Zamowienie_Reczne_Panel::stan_zamowienia().
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Wydanie {

    const META_MAILA = '_fotodostep_mail_at'; // FotoDostęp: ostatnia udana wysyłka maila z dostępem do klienta (czas strony).

    /** „2026-12-14 01:07:33” → „14.12.2026 01:07”; każdy inny kształt (także pusty) → ''. */
    public static function data( $zapis ) {
        return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/', trim( (string) $zapis ), $m ) ? "{$m[3]}.{$m[2]}.{$m[1]} {$m[4]}:{$m[5]}" : '';
    }

    /**
     * Stan udanego nadania z napisem znaczka: kiedy wyszedł mail z linkiem albo ostrzeżenie, że nie wyszedł.
     *
     * @param array{stan: string, opis: string} $stan       wynik stan_wydania() dla stanu „gotowe”
     * @param string|null                       $mail_przed zapis wysyłki sprzed tego nadania (null = nadanie sprzed 2.21.0)
     * @param string                            $nadano     kiedy zapisano wynik nadania, czas strony ('' = nieznany)
     * @param string                            $mail       ostatnia udana wysyłka maila z dostępem ('' = brak zapisu)
     * @return array{stan: string, opis: string, tekst: string, mail: string} mail: 'jest' | 'brak'
     */
    public static function slad( array $stan, $mail_przed, $nadano, $mail ) {
        $nadany  = FotoZlecenia_Zamowienie_Reczne::ZNACZKI_WYDANIA['gotowe'];
        $kiedy   = self::data( $nadano );
        $wyslano = self::data( $mail );
        $z_data  = $nadany . ( '' === $kiedy ? '' : ' ' . $kiedy );
        $stan['opis'] = trim( ( '' === $kiedy ? '' : 'Dostęp nadany ' . $kiedy . '. ' ) . $stan['opis'] );
        if ( '' === $wyslano ) {
            return $stan + array( 'tekst' => $z_data . ' · ⚠ brak zapisu o wysłaniu maila', 'mail' => 'brak' );
        }
        if ( is_string( $mail_przed ) && trim( $mail_przed ) === trim( (string) $mail ) ) {
            return $stan + array( 'tekst' => $z_data . ' · ⚠ mail nie wyszedł (ostatni ' . $wyslano . ')', 'mail' => 'brak' );
        }
        return $stan + array( 'tekst' => $nadany . ' · ✉ wysłano ' . $wyslano, 'mail' => 'jest' );
    }
}
