<?php
/**
 * Aplikacja na telefon (2.14.0) — czysta logika zakładek „Pakowanie” i „Wiadomości”. Pakowanie: opłacone zamówienia
 * z galerii, w których jest co włożyć do paczki (odbitki, karty, dodatki) — ze zdjęciami do rozpoznania; wersji
 * cyfrowej tu nie ma, bo wysyła się sama. Wiadomości: wątki zamówień z odpowiedziami klientów i wątek jednego
 * zamówienia w kolejności rozmowy. Karty nie niosą ścieżek NAS-a, kwot ani adresu klienta. API:
 * class-fz-aplikacja-zlecenia-api.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Aplikacja_Zlecenia {

    /** Cyfrowa wysyła się sama; „pakiet” to nagłówek z ceną — jego składniki są osobnymi liniami. */
    const BEZ_PAKOWANIA = array( 'cyfrowa', 'pakiet' );
    const SKROT         = 90; // Znaków ostatniej wiadomości na liście wątków.
    const WARIANTY      = array( 'thumb', 'preview' );

    /* ---------------------------------------------------------------- pakowanie */

    /** Opłacone zamówienie zostaje w pakowaniu, dopóki nie jest zrealizowane. */
    public static function do_spakowania( $status ) {
        return 'zrealizowane' !== $status;
    }

    /**
     * Zamówienie z kontraktu FotoWyboru → karta pakowania; null, gdy nie ma czego pakować (sama wersja cyfrowa).
     *
     * @param array         $z       zamówienie (`zamowienia_do_zlecen`)
     * @param string        $status  nazwa statusu realizacji do pokazania
     * @param string        $data    dzień wpłaty w czasie strony
     * @param int           $nowe    nieprzeczytane odpowiedzi klienta w tym zamówieniu
     * @param callable|null $podglad id zdjęcia → adres większego podglądu (bez niego sama miniatura)
     */
    public static function pakowanie( array $z, $status, $data, $nowe, ?callable $podglad = null ) {
        $linie = array();
        $sztuk = 0;
        foreach ( (array) ( $z['linie'] ?? array() ) as $l ) {
            if ( in_array( (string) ( $l['rodzaj'] ?? '' ), self::BEZ_PAKOWANIA, true ) ) {
                continue;
            }
            $zdjecia = array();
            foreach ( (array) ( $l['zdjecia'] ?? array() ) as $f ) {
                $jest      = '' !== (string) $f['plik'];
                $zdjecia[] = array( 'plik' => basename( (string) $f['plik'] ), 'sztuki' => (int) $f['sztuki'], 'miniatura' => (string) $f['miniatura'], 'podglad' => $jest && null !== $podglad ? (string) $podglad( (int) $f['id'] ) : '' );
            }
            $linie[] = array( 'nazwa' => FotoZlecenia_Galerie::nazwa_pozycji( $l ), 'dziecko' => basename( (string) ( $l['dziecko'] ?? '' ) ), 'sztuki' => (int) $l['sztuki'], 'zdjecia' => $zdjecia );
            $sztuk  += (int) $l['sztuki'];
        }
        if ( array() === $linie ) {
            return null;
        }
        return array(
            'id'     => (int) $z['id'],
            'numer'  => (string) $z['numer'],
            'klient' => (string) $z['klient'],
            'sesja'  => FotoZlecenia_Czesci::sesja( $z ), // 2.20.0: „· część 1 z 2”.
            'kiedy'  => (string) $data,
            'status' => (string) $status,
            'sztuk'  => $sztuk,
            'pisz'   => '' !== (string) ( $z['email'] ?? '' ),
            'nowe'   => (int) $nowe,
            'odbior' => FotoZlecenia_Realizacja::odbior( $z['odbior'] ?? null ), // 2.26.0: oddział, sposób, dzień i zdjęcie oddziału.
            'linie'  => $linie,
        );
    }

    /* ---------------------------------------------------------------- wiadomości */

    /** Treść w jednej linii, przycięta do `SKROT` znaków (z wielokropkiem). */
    public static function skrot( $tresc ) {
        $linia = trim( (string) preg_replace( '/\s+/u', ' ', (string) $tresc ) );
        return mb_strlen( $linia ) > self::SKROT ? mb_substr( $linia, 0, self::SKROT ) . '…' : $linia;
    }

    /**
     * Lista wątków: wiersze z bazy wiadomości (kolejność zostaje — nowe odpowiedzi pierwsze) + dzieci i sesja z zamówień.
     *
     * @param list<array{galeria_id: int, numer: string, nowe: int, ostatnia: string, tresc: string, od_klienta: bool}> $wiersze
     * @param list<array> $zamowienia zamówienia z kontraktu (te z wątków)
     * @param callable    $data       czas GMT z bazy → tekst w czasie strony
     */
    public static function watki( array $wiersze, array $zamowienia, callable $data ) {
        $po_id = array();
        foreach ( $zamowienia as $z ) {
            $po_id[ (int) $z['id'] ] = $z;
        }
        $out = array();
        foreach ( $wiersze as $w ) {
            $z     = $po_id[ (int) $w['galeria_id'] ] ?? array();
            $out[] = array( 'id' => (int) $w['galeria_id'], 'numer' => (string) $w['numer'], 'klient' => (string) ( $z['klient'] ?? '' ), 'sesja' => (string) ( $z['sesja'] ?? '' ), 'kiedy' => (string) $data( (string) $w['ostatnia'] ), 'skrot' => self::skrot( $w['tresc'] ), 'od_klienta' => (bool) $w['od_klienta'], 'nowe' => (int) $w['nowe'] );
        }
        return $out;
    }

    /**
     * Wątek jednego zamówienia: nagłówek i wpisy od najstarszego (historia panelu jest od najnowszego).
     *
     * @param array $z        zamówienie z kontraktu
     * @param list<array{kiedy: string, kto: string, tresc: string, ok: bool|null, od_klienta?: bool}> $historia
     * @param bool  $pisz     czy zamówienie ma adres klienta
     */
    public static function watek( array $z, array $historia, $pisz ) {
        $wpisy = array();
        foreach ( array_reverse( $historia ) as $w ) {
            $wpisy[] = array( 'kiedy' => (string) $w['kiedy'], 'kto' => (string) $w['kto'], 'tresc' => (string) $w['tresc'], 'od_klienta' => ! empty( $w['od_klienta'] ), 'niewyslana' => false === $w['ok'] );
        }
        return array( 'id' => (int) $z['id'], 'numer' => (string) $z['numer'], 'klient' => (string) $z['klient'], 'sesja' => (string) $z['sesja'], 'pisz' => (bool) $pisz, 'wpisy' => $wpisy );
    }

    /* ---------------------------------------------------------------- miniatury */

    /**
     * Odpowiedź na filtr rdzenia `fotopanel_file_access` (rdzeń pyta tylko przy ważnym podpisie adresu): połączony
     * telefon dostaje miniaturę i podgląd zdjęcia. Zgody innego modułu nie odbiera.
     */
    public static function plik_dla_urzadzenia( $juz, $polaczone, $wariant ) {
        return true === $juz || ( true === $polaczone && in_array( $wariant, self::WARIANTY, true ) );
    }
}
