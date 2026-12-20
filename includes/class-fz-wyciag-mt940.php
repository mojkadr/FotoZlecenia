<?php
/**
 * Wyciąg bankowy MT940 (2.24.0) → operacje z datą księgowania, kwotą, tytułem i kontrahentem. Podstawa raportu
 * miesięcznego według wpłat: MT940 ma ten sam układ w każdym banku, datę księgowania w stałym miejscu i saldo
 * otwarcia + saldo zamknięcia, więc plik sam pokazuje, czy jest kompletny — niezgodne saldo = plik odrzucony.
 *
 * Kodowanie: UTF-8 bez zmian; inaczej CP852 (ING) albo CP1250 — wygrywa to, w którym więcej bajtów to polskie litery.
 * Pole :86: z podpolami (~NN w ING, ?NN, ^NN): tytuł = 20–25, kontrahent = 27–29 i 32–33. Bez podpól — cały tekst
 * jako tytuł. Pola :86: po :62F: (informacje o rachunku) nie należą do żadnej operacji.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Wyciag_Mt940 {

    const MAKS_ROZMIAR = 5242880; // 5 MB — wyciąg z roku to kilkaset kB.

    const CP852 = array(
        "\xA4" => 'Ą', "\xA5" => 'ą', "\x8F" => 'Ć', "\x86" => 'ć', "\xA8" => 'Ę', "\xA9" => 'ę', "\x9D" => 'Ł', "\x88" => 'ł', "\xE3" => 'Ń',
        "\xE4" => 'ń', "\xE0" => 'Ó', "\xA2" => 'ó', "\x97" => 'Ś', "\x98" => 'ś', "\x8D" => 'Ź', "\xAB" => 'ź', "\xBD" => 'Ż', "\xBE" => 'ż',
    );

    const CP1250 = array(
        "\xA5" => 'Ą', "\xB9" => 'ą', "\xC6" => 'Ć', "\xE6" => 'ć', "\xCA" => 'Ę', "\xEA" => 'ę', "\xA3" => 'Ł', "\xB3" => 'ł', "\xD1" => 'Ń',
        "\xF1" => 'ń', "\xD3" => 'Ó', "\xF3" => 'ó', "\x8C" => 'Ś', "\x9C" => 'ś', "\x8F" => 'Ź', "\x9F" => 'ź', "\xAF" => 'Ż', "\xBF" => 'ż',
    );

    /**
     * @param string $tresc zawartość pliku wyciągu
     * @return array{operacje: list<array{data: string, kwota: int, tytul: string, kontrahent: string, klucz: string}>}|WP_Error
     */
    public static function czytaj( $tresc ) {
        $tresc = (string) $tresc;
        if ( strlen( $tresc ) > self::MAKS_ROZMIAR ) {
            return self::blad( 'rozmiar', 'Plik wyciągu jest za duży (limit 5 MB).' );
        }
        $pola = self::pola( self::na_utf8( $tresc ) );
        if ( ! in_array( '60F', array_column( $pola, 0 ), true ) || ! in_array( '62F', array_column( $pola, 0 ), true ) ) {
            return self::blad( 'format', 'To nie jest wyciąg MT940 (brak salda otwarcia albo zamknięcia). Pobierz z banku wyciąg w formacie MT940 — plik .sta albo .mt940.' );
        }
        $operacje = array();
        foreach ( self::bloki( $pola ) as $blok ) {
            $wyciag = self::wyciag( $blok );
            if ( is_wp_error( $wyciag ) ) {
                return $wyciag;
            }
            $operacje = array_merge( $operacje, $wyciag );
        }
        if ( array() === $operacje ) {
            return self::blad( 'puste', 'Wyciąg nie ma żadnej operacji.' );
        }
        return array( 'operacje' => $operacje );
    }

    /**
     * Operacje z kilku wyciągów razem, bez powtórek (ta sama operacja w dwóch plikach o zachodzących okresach),
     * od najstarszej. Powtórka w JEDNYM pliku to dwie operacje (bank bez numeru referencyjnego w `:61:`, dwa takie same
     * przelewy jednego dnia), więc liczy się krotność w pliku: n-te wystąpienie dostaje klucz „klucz#n”.
     *
     * @param list<list<array>> $listy
     * @return list<array>
     */
    public static function scal( array $listy ) {
        $wszystkie = array();
        foreach ( $listy as $operacje ) {
            $w_pliku = array();
            foreach ( $operacje as $o ) {
                $n                      = ( $w_pliku[ $o['klucz'] ] ?? 0 ) + 1;
                $w_pliku[ $o['klucz'] ] = $n;
                $o['klucz']            .= $n > 1 ? '#' . $n : '';
                $wszystkie[ $o['klucz'] ] = $o;
            }
        }
        $wszystkie = array_values( $wszystkie );
        usort( $wszystkie, static fn ( array $a, array $b ): int => strcmp( $a['data'], $b['data'] ) );
        return $wszystkie;
    }

    /* ---------------------------------------------------------------- układ pliku */

    /** Pola wyciągu [znacznik, wartość]; linia bez znacznika to ciąg dalszy poprzedniego pola. @return list<array{0: string, 1: string}> */
    private static function pola( $tekst ) {
        $pola = array();
        foreach ( preg_split( '/\r\n|\r|\n/', $tekst ) as $linia ) {
            if ( 1 === preg_match( '/^:(\d\d[A-Z]?):(.*)$/', $linia, $m ) ) {
                $pola[] = array( $m[1], $m[2] );
                continue;
            }
            if ( array() !== $pola && '-' !== trim( $linia ) ) {
                $pola[ count( $pola ) - 1 ][1] .= "\n" . $linia;
            }
        }
        return $pola;
    }

    /** Plik może nieść kilka wyciągów (np. dzienne) — każdy zaczyna się od :20:. @return list<list<array>> */
    private static function bloki( array $pola ) {
        $bloki = array();
        foreach ( $pola as $pole ) {
            if ( '20' === $pole[0] || array() === $bloki ) {
                $bloki[] = array();
            }
            $bloki[ count( $bloki ) - 1 ][] = $pole;
        }
        return $bloki;
    }

    /** Operacje jednego wyciągu, gdy saldo otwarcia + obroty = saldo zamknięcia. @return list<array>|WP_Error */
    private static function wyciag( array $blok ) {
        $otwarcie   = null;
        $zamkniecie = null;
        $surowe     = array(); // [linia :61:, tekst :86:]
        $biezaca    = null;
        foreach ( $blok as $pole ) {
            list( $znacznik, $wartosc ) = $pole;
            if ( '61' === $znacznik ) {
                $surowe[] = array( $wartosc, '' );
                $biezaca  = count( $surowe ) - 1;
            } elseif ( '86' === $znacznik && null !== $biezaca ) {
                $surowe[ $biezaca ][1] .= ( '' === $surowe[ $biezaca ][1] ? '' : "\n" ) . $wartosc;
            } elseif ( in_array( $znacznik, array( '60F', '60M' ), true ) && null === $otwarcie ) {
                $otwarcie = self::saldo( $wartosc );
            } elseif ( in_array( $znacznik, array( '62F', '62M' ), true ) ) {
                $zamkniecie = self::saldo( $wartosc );
                $biezaca    = null;
            }
        }
        return self::sprawdzone( $surowe, $otwarcie, $zamkniecie );
    }

    /** @return list<array>|WP_Error */
    private static function sprawdzone( array $surowe, $otwarcie, $zamkniecie ) {
        if ( null === $otwarcie || null === $zamkniecie ) {
            return self::blad( 'saldo', 'Nieczytelne saldo otwarcia albo zamknięcia wyciągu.' );
        }
        $operacje = array();
        foreach ( $surowe as $s ) {
            $operacja = self::operacja( $s[0], $s[1] );
            if ( null === $operacja ) {
                return self::blad( 'operacja', 'Nieczytelna operacja w wyciągu: ' . substr( $s[0], 0, 40 ) );
            }
            $operacje[] = $operacja;
        }
        if ( $otwarcie + array_sum( array_column( $operacje, 'kwota' ) ) !== $zamkniecie ) {
            return self::blad( 'saldo', 'Saldo się nie zgadza: saldo otwarcia + operacje ≠ saldo zamknięcia. Plik jest niekompletny albo uszkodzony — pobierz wyciąg z banku jeszcze raz.' );
        }
        return $operacje;
    }

    /* ---------------------------------------------------------------- pola */

    /** Saldo :60F:/:62F: „C261130PLN100,00” → grosze ze znakiem; null = nieczytelne. */
    private static function saldo( $wartosc ) {
        if ( 1 !== preg_match( '/^([CD])\d{6}[A-Z]{3}(\d+,\d{0,2})\s*$/', trim( $wartosc ), $m ) ) {
            return null;
        }
        return ( 'D' === $m[1] ? -1 : 1 ) * self::grosze( $m[2] );
    }

    private static function grosze( $kwota ) {
        list( $zl, $gr ) = explode( ',', $kwota );
        return (int) $zl * 100 + (int) str_pad( $gr, 2, '0' );
    }

    /** Linia :61: + tekst :86: → operacja; null = nieczytelna linia :61:. */
    private static function operacja( $linia61, $tekst86 ) {
        if ( 1 !== preg_match( '/^(\d\d)(\d\d)(\d\d)(\d\d\d\d)?(R?[CD])[A-Z]?(\d+,\d{0,2})/', $linia61, $m ) ) {
            return null;
        }
        $data = self::data_ksiegowania( (int) $m[1], (int) $m[2], (int) $m[3], (string) $m[4] );
        if ( null === $data ) {
            return null;
        }
        // C = uznanie, D = obciążenie; RC = storno uznania (zmniejsza saldo), RD = storno obciążenia (zwiększa).
        $znak = in_array( $m[5], array( 'C', 'RD' ), true ) ? 1 : -1;
        $opis = self::opis( $tekst86 );
        return array(
            'data'       => $data,
            'kwota'      => $znak * self::grosze( $m[6] ),
            'tytul'      => $opis['tytul'],
            'kontrahent' => $opis['kontrahent'],
            'klucz'      => md5( $linia61 . "\n" . $tekst86 ),
        );
    }

    /** Data księgowania (MMDD), a bez niej data waluty; księgowanie 02.01 dla waluty 31.12 to już następny rok. */
    private static function data_ksiegowania( $rr, $mm, $dd, $ksiegowanie ) {
        $rok = 2000 + $rr;
        if ( '' !== $ksiegowanie ) {
            $km  = (int) substr( $ksiegowanie, 0, 2 );
            $rok += ( 1 === $km && 12 === $mm ) ? 1 : ( ( 12 === $km && 1 === $mm ) ? -1 : 0 );
            $mm  = $km;
            $dd  = (int) substr( $ksiegowanie, 2, 2 );
        }
        return checkdate( $mm, $dd, $rok ) ? sprintf( '%04d-%02d-%02d', $rok, $mm, $dd ) : null;
    }

    /** Tekst :86: → tytuł (podpola 20–25) i kontrahent (27–29, 32–33). @return array{tytul: string, kontrahent: string} */
    private static function opis( $tekst ) {
        $tekst = str_replace( "\n", '', $tekst ); // Bank łamie długie podpola w pół słowa — sklejone bez odstępu.
        if ( 1 !== preg_match( '/([~?^])\d\d/', $tekst, $m ) ) {
            return array( 'tytul' => self::odstepy( $tekst ), 'kontrahent' => '' );
        }
        $sep = preg_quote( $m[1], '/' );
        preg_match_all( '/' . $sep . '(\d\d)([^' . $sep . ']*)/', $tekst, $podpola, PREG_SET_ORDER );
        $tytul      = '';
        $kontrahent = array();
        foreach ( $podpola as $p ) {
            $nr = (int) $p[1];
            if ( $nr >= 20 && $nr <= 25 ) {
                $tytul .= $p[2];
            } elseif ( in_array( $nr, array( 27, 28, 29, 32, 33 ), true ) ) {
                $kontrahent[] = $p[2];
            }
        }
        return array( 'tytul' => self::odstepy( $tytul ), 'kontrahent' => self::odstepy( implode( ' ', $kontrahent ) ) );
    }

    private static function odstepy( $tekst ) {
        return trim( (string) preg_replace( '/\s+/u', ' ', $tekst ) );
    }

    /* ---------------------------------------------------------------- kodowanie */

    private static function na_utf8( $tekst ) {
        $tekst = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $tekst );
        if ( 1 === preg_match( '//u', $tekst ) ) {
            return $tekst;
        }
        $mapa = self::trafienia( $tekst, self::CP1250 ) > self::trafienia( $tekst, self::CP852 ) ? self::CP1250 : self::CP852;
        return (string) preg_replace_callback( '/[\x80-\xFF]/', static fn ( array $b ): string => $mapa[ $b[0] ] ?? '?', $tekst );
    }

    /** Ile bajtów spoza ASCII to polskie litery w danym kodowaniu. */
    private static function trafienia( $tekst, array $mapa ) {
        preg_match_all( '/[\x80-\xFF]/', $tekst, $bajty );
        return count( array_intersect( $bajty[0], array_keys( $mapa ) ) );
    }

    private static function blad( $kod, $komunikat ) {
        return new WP_Error( 'fotozlecenia_mt940_' . $kod, $komunikat );
    }
}
