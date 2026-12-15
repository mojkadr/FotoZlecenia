<?php
/**
 * Szablony wiadomości do klienta (2.22.0): gotowe treści powtarzalnych wiadomości. Fotograf zapisuje je w
 * Ustawienia → „Szablony wiadomości”, a w oknie wiadomości przy zamówieniu wybiera z listy — treść wskakuje do pola
 * i można ją poprawić przed wysłaniem. Szablon to nazwa (na liście wyboru) i treść (czysty tekst, jak wiadomość).
 *
 * Czysta logika (testy bez WordPressa). Zakładka: admin/class-fz-szablony-panel.php; wybór w oknie wiadomości:
 * admin/class-fz-wiadomosci-panel.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Szablony {

    const OPCJA     = 'fotozlecenia_szablony_wiadomosci';
    const MAX_ILE   = 30;
    const MAX_NAZWA = 60; // Znaków nazwy na liście wyboru.

    /** Zapisane szablony, w kolejności z ustawień. Zapis uszkodzony albo cudzy = pusta lista. @return list<array{nazwa: string, tresc: string}> */
    public static function lista() {
        return self::oczysc( get_option( self::OPCJA, array() ) );
    }

    /**
     * Wiersze z formularza ustawień (albo zapis z bazy) → lista do zapisu. Wiersz bez treści i wiersz zaznaczony do
     * usunięcia odpadają; treść jest czyszczona jak wiadomość i przycinana do jej limitu.
     *
     * @param mixed $surowe lista wierszy `nazwa`, `tresc`, opcjonalnie `usun`
     * @return list<array{nazwa: string, tresc: string}>
     */
    public static function oczysc( $surowe ) {
        $out = array();
        foreach ( is_array( $surowe ) ? $surowe : array() as $wiersz ) {
            if ( ! is_array( $wiersz ) || ! empty( $wiersz['usun'] ) || count( $out ) >= self::MAX_ILE ) {
                continue;
            }
            $tresc = trim( mb_substr( FotoZlecenia_Wiadomosci::tekst( $wiersz['tresc'] ?? '' ), 0, FotoZlecenia_Wiadomosci::MAX ) );
            if ( '' !== $tresc ) {
                $out[] = array( 'nazwa' => self::nazwa( $wiersz['nazwa'] ?? '', $tresc ), 'tresc' => $tresc );
            }
        }
        return $out;
    }

    /** Nazwa w jednej linii, przycięta. Pusta — początek treści, żeby szablon dało się rozpoznać na liście. */
    private static function nazwa( $raw, $tresc ) {
        $nazwa = self::linia( FotoZlecenia_Wiadomosci::tekst( $raw ) );
        if ( '' !== $nazwa ) {
            return trim( mb_substr( $nazwa, 0, self::MAX_NAZWA ) );
        }
        $poczatek = self::linia( strtok( $tresc, "\n" ) );
        return mb_strlen( $poczatek ) > 40 ? trim( mb_substr( $poczatek, 0, 40 ) ) . '…' : $poczatek;
    }

    private static function linia( $tekst ) {
        return trim( (string) preg_replace( '/\s+/u', ' ', (string) $tekst ) );
    }
}
