<?php
/**
 * Części zamówienia z galerii (2.20.0, FotoWybór 0.3.0, API zleceń 10). Wspólna kasa: rodzic płaci raz za zdjęcia
 * z kilku sesji, a FotoWybór robi z tej wpłaty po jednym zamówieniu na sesję — wszystkie z tym samym numerem z kasy.
 * Zamówienie niesie wtedy `czesci`: listę `{id, sesja, kwota}` wszystkich części wpłaty, od pierwszej.
 *
 * Tu sama czysta logika na tym polu. Zamówienie z jednej sesji, pakiet z góry i starszy FotoWybór nie mają części —
 * wszystko działa jak przed 2.20.0.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Czesci {

    /** Części wpłaty, do której należy zamówienie; jedna sesja → pusta lista. @return list<array{id: int, sesja: string, kwota: int}> */
    public static function lista( array $zam ) {
        $czesci = isset( $zam['czesci'] ) && is_array( $zam['czesci'] ) ? array_values( $zam['czesci'] ) : array();
        return count( $czesci ) > 1 ? $czesci : array();
    }

    /** Która to część, licząc od 1; 0 = zamówienie z jednej sesji. */
    public static function ktora( array $zam ) {
        foreach ( self::lista( $zam ) as $i => $czesc ) {
            if ( (int) $czesc['id'] === (int) $zam['id'] ) {
                return $i + 1;
            }
        }
        return 0;
    }

    /** Pierwsza część = klucz całej wpłaty (dokument sprzedaży jest jeden na wpłatę). Jedna sesja → to zamówienie. */
    public static function pierwsza( array $zam ) {
        $czesci = self::lista( $zam );
        return array() === $czesci || 0 === self::ktora( $zam ) ? (int) $zam['id'] : (int) $czesci[0]['id'];
    }

    /**
     * Odsyłacz „dokument przy części 1” przy kolejnej części — tylko gdy dokumenty sprzedaży są w użyciu (podłączony
     * Kwitek). Bez nich pierwsza część też niczego nie pokazuje, więc odsyłacz prowadziłby donikąd.
     */
    public static function odsylacz_dokumentu( array $zam, $dokumenty_w_uzyciu ) {
        return (bool) $dokumenty_w_uzyciu && self::pierwsza( $zam ) !== (int) $zam['id'];
    }

    /** „część 1 z 2”; '' przy zamówieniu z jednej sesji. */
    public static function opis( array $zam ) {
        $ktora = self::ktora( $zam );
        return 0 === $ktora ? '' : sprintf( 'część %d z %d', $ktora, count( self::lista( $zam ) ) );
    }

    /** Sesja z dopiskiem części: „Zimowa 2025 · część 1 z 2” (aplikacja, wiadomości); jedna sesja → sama sesja. */
    public static function sesja( array $zam ) {
        $opis = self::opis( $zam );
        return (string) ( $zam['sesja'] ?? '' ) . ( '' === $opis ? '' : ' · ' . $opis );
    }

    /** Dopisek do pytania „Potwierdzić wpłatę?”: potwierdzenie jednej części opłaca całe zamówienie. '' przy jednej sesji. */
    public static function przed_wplata( array $zam ) {
        return 0 === self::ktora( $zam ) ? '' : sprintf( 'To zamówienie z %d sesji na %s zł — wpłata jest jedna, opłacone będą wszystkie części.', count( self::lista( $zam ) ), number_format( self::kwota_wplaty( $zam ) / 100, 2, ',', ' ' ) );
    }

    /** Dopisek po potwierdzeniu wpłaty: wpłata jest jedna, więc opłacone są wszystkie części. '' przy jednej sesji. */
    public static function po_wplacie( array $zam ) {
        return 0 === self::ktora( $zam ) ? '' : sprintf( 'To zamówienie z %d sesji — wpłata jest jedna, opłacone są wszystkie części.', count( self::lista( $zam ) ) );
    }

    /**
     * Numer zamówienia do nazwy pliku druku: części dostają „900-1”, „900-2” — dwa zdjęcia o tej samej nazwie
     * z dwóch sesji trafiają do tego samego folderu formatu i bez tego jedno zasłoniłoby drugie.
     */
    public static function numer_pliku( array $zam ) {
        $ktora = self::ktora( $zam );
        return (string) $zam['numer'] . ( 0 === $ktora ? '' : '-' . $ktora );
    }

    /** Kwota całej wpłaty w groszach: suma części (jedna sesja → kwota zamówienia). */
    public static function kwota_wplaty( array $zam ) {
        if ( 0 === self::ktora( $zam ) ) {
            return (int) $zam['kwota'];
        }
        return (int) array_sum( array_map( 'intval', array_column( self::lista( $zam ), 'kwota' ) ) );
    }

    /**
     * Części, których nie ma wśród podanych zamówień — do dociągnięcia (jedna wpłata to jedna paczka do klienta).
     *
     * @param list<array> $zamowienia
     * @return int[]
     */
    public static function brakujace( array $zamowienia ) {
        $sa   = array_map( 'intval', array_column( $zamowienia, 'id' ) );
        $brak = array();
        foreach ( $zamowienia as $zam ) {
            foreach ( 0 === self::ktora( $zam ) ? array() : self::lista( $zam ) as $czesc ) {
                if ( ! in_array( (int) $czesc['id'], $sa, true ) ) {
                    $brak[ (int) $czesc['id'] ] = true;
                }
            }
        }
        return array_keys( $brak );
    }

    /**
     * Zamówienia czekające na wpłatę jako wpłaty: części jednej wpłaty scalone w jeden wiersz (numer, dzieci ze
     * wszystkich części na liście, kwota całej wpłaty) — przelew przychodzi jeden, na sumę.
     *
     * @param list<array> $zamowienia
     * @return array<string, array{numer: string, klient: string, kwota: int}> numer → wpłata
     */
    public static function wplaty( array $zamowienia ) {
        $out = array();
        foreach ( $zamowienia as $zam ) {
            $numer  = (string) $zam['numer'];
            $klient = trim( (string) ( $zam['klient'] ?? '' ) );
            if ( ! isset( $out[ $numer ] ) ) {
                $out[ $numer ] = array( 'numer' => $numer, 'klient' => $klient, 'kwota' => self::kwota_wplaty( $zam ) );
            } elseif ( '' !== $klient && false === mb_strpos( $out[ $numer ]['klient'], $klient ) ) {
                $out[ $numer ]['klient'] = ltrim( $out[ $numer ]['klient'] . ', ' . $klient, ', ' );
            }
        }
        return $out;
    }
}
