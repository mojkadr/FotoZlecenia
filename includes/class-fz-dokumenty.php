<?php
/**
 * Dokumenty sprzedaży z Kwitka (2.18.0) — czysta logika: treść zlecenia (pozycje zgodne z wpłatą co do grosza),
 * identyfikator zamówienia dla Kwitka, przerwy między próbami i zmiana wiersza kolejki po odpowiedzi.
 *
 * Wiersz kolejki (tabela `fotozlecenia_dokumenty`) = jeden dokument jednego zamówienia. Stany:
 *  czeka → wystawiony | blad;  wystawiony → do_anulowania → anulowany;  potwierdzenie → zastapiony (jest faktura).
 * Osobno `mail`: '' (nic do wysłania), czeka, wyslany, blad, brak (zamówienie bez adresu).
 *
 * Treść zlecenia jest zamrażana przed pierwszą próbą: Kwitek rozpoznaje powtórkę po identyfikatorze i treści, więc
 * ponowienie po zerwanym połączeniu musi być identyczne, nawet gdy zamówienie w międzyczasie się zmieniło.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Dokumenty {

    const POTWIERDZENIE = 'potwierdzenie';
    const FAKTURA       = 'faktura';
    const STAWKA        = 'zw'; // Mój Kadr jest zwolniony z VAT.
    const PRZERWY       = array( 3, 10, 30, 60, 180, 360 ); // Minuty do następnej próby; dalej co 6 godzin, bez końca.
    const PROB_MAILA    = 12;
    const POZYCJI_MAX   = 200; // Granice Kwitka.
    const NAZWA_MAX     = 180;
    const ILOSC_MAX     = 99999;
    const WAGI_NIP      = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );

    /* ---------------------------------------------------------------- treść zlecenia */

    /** Tekst w jednej linii, bez znaków sterujących, przycięty do `$max` znaków. */
    public static function tekst( $raw, $max ) {
        $t = (string) preg_replace( '/[\s\p{Cc}]+/u', ' ', (string) $raw );
        return trim( mb_substr( trim( $t ), 0, $max ) );
    }

    /** Identyfikator zamówienia dla Kwitka: stały i z nazwą strony — „sesje.mojkadr.eu-galeria-123”. */
    public static function zewnetrzny_id( $host, $zrodlo, $id ) {
        return substr( strtolower( (string) $host ), 0, 60 ) . '-' . $zrodlo . '-' . (int) $id;
    }

    /** Zamówienie opłacone ponownie po anulowaniu dokumentu: stary identyfikator zwracałby w Kwitku anulowany dokument. */
    public static function nastepny_id( $zewnetrzny_id ) {
        return preg_match( '/^(.+)\/(\d+)\z/', (string) $zewnetrzny_id, $m ) ? $m[1] . '/' . ( (int) $m[2] + 1 ) : $zewnetrzny_id . '/2';
    }

    /**
     * Pozycje dokumentu: te same nazwy scalone (bez imion dzieci), składniki pakietu za 0 zł pominięte. Gdy wpłata
     * różni się od sumy pozycji (rabat w kasie) — różnica rozłożona proporcjonalnie, suma zawsze równa wpłacie.
     *
     * @param list<array{nazwa: string, ilosc: int, kwota: int}> $linie kwoty w groszach
     * @return list<array{nazwa: string, ilosc: int, wartoscBruttoGrosze: int, stawkaVat: string}>
     */
    public static function pozycje( array $linie, $kwota, $numer ) {
        $scalone = array();
        foreach ( $linie as $l ) {
            $nazwa = self::tekst( $l['nazwa'], self::NAZWA_MAX );
            if ( (int) $l['kwota'] <= 0 || '' === $nazwa ) {
                continue;
            }
            $s = $scalone[ $nazwa ] ?? array( 'ilosc' => 0, 'kwota' => 0 );
            $scalone[ $nazwa ] = array( 'ilosc' => $s['ilosc'] + max( 1, (int) $l['ilosc'] ), 'kwota' => $s['kwota'] + (int) $l['kwota'] );
        }
        if ( array() === $scalone || count( $scalone ) > self::POZYCJI_MAX ) {
            $scalone = array( 'Usługa fotograficzna — zamówienie nr ' . self::tekst( $numer, 40 ) => array( 'ilosc' => 1, 'kwota' => (int) $kwota ) );
        }
        $kwoty = self::rozloz( array_column( $scalone, 'kwota' ), (int) $kwota );
        $out   = array();
        foreach ( array_keys( $scalone ) as $i => $nazwa ) {
            $out[] = array( 'nazwa' => (string) $nazwa, 'ilosc' => min( self::ILOSC_MAX, $scalone[ $nazwa ]['ilosc'] ), 'wartoscBruttoGrosze' => $kwoty[ $i ], 'stawkaVat' => self::STAWKA );
        }
        return $out;
    }

    /** Podział `$razem` groszy proporcjonalnie do `$kwoty` (dodatnich): reszta po groszu tam, gdzie ułamek największy. */
    public static function rozloz( array $kwoty, $razem ) {
        $suma = array_sum( $kwoty );
        if ( $suma === $razem ) {
            return $kwoty;
        }
        $czesci = array_map( static function ( $k ) use ( $suma, $razem ) { return intdiv( $k * $razem, $suma ); }, $kwoty );
        $reszty = array_map( static function ( $k ) use ( $suma, $razem ) { return ( $k * $razem ) % $suma; }, $kwoty );
        arsort( $reszty );
        foreach ( array_slice( array_keys( $reszty ), 0, $razem - array_sum( $czesci ) ) as $i ) {
            $czesci[ $i ]++;
        }
        return $czesci;
    }

    /**
     * Treść zlecenia potwierdzenia sprzedaży.
     *
     * @param array $zam zamówienie z FotoZlecenia_Dokumenty_Dane::zamowienie()
     */
    public static function potwierdzenie( array $zam, $zewnetrzny_id ) {
        $z = array(
            'zewnetrznyId'     => (string) $zewnetrzny_id,
            'numerZamowienia'  => self::tekst( $zam['numer'], 100 ),
            'kupujacy'         => self::tekst( $zam['kupujacy'], 200 ),
            'pozycje'          => self::pozycje( $zam['linie'], $zam['kwota'], $zam['numer'] ),
            'sumaBruttoGrosze' => (int) $zam['kwota'],
        );
        return array_filter( $z, static function ( $v ) { return '' !== $v; } );
    }

    /** Treść zlecenia faktury. @param array{nazwa: string, nip: string, ulica: string, kod: string, miasto: string} $firma */
    public static function faktura( array $zam, array $firma, $zewnetrzny_id ) {
        return array(
            'zewnetrznyId'     => (string) $zewnetrzny_id,
            'nabywca'          => array(
                'rodzaj' => 'firma',
                'nazwa'  => $firma['nazwa'],
                'nip'    => $firma['nip'],
                'adres'  => array( 'ulica' => $firma['ulica'], 'kodPocztowy' => $firma['kod'], 'miasto' => $firma['miasto'] ),
            ),
            'pozycje'          => self::pozycje( $zam['linie'], $zam['kwota'], $zam['numer'] ),
            'sumaBruttoGrosze' => (int) $zam['kwota'],
            'metodaPlatnosci'  => (string) $zam['platnosc'],
        );
    }

    /* ---------------------------------------------------------------- dane firmy wpisane w panelu */

    /** NIP jako 10 cyfr; zła suma kontrolna = ''. */
    public static function nip( $raw ) {
        $c = is_string( $raw ) ? (string) preg_replace( '/^PL|[\s-]/iu', '', trim( $raw ) ) : '';
        if ( 1 !== preg_match( '/^\d{10}\z/', $c ) || '0000000000' === $c ) {
            return '';
        }
        $suma = 0;
        foreach ( self::WAGI_NIP as $i => $waga ) {
            $suma += $waga * (int) $c[ $i ];
        }
        return $suma % 11 === (int) $c[9] ? $c : '';
    }

    /** Formularz firmy → sprawdzone dane albo komunikat, czego brakuje. @return array<string, string>|string */
    public static function firma( array $form ) {
        $pole  = static function ( $k, $max ) use ( $form ) { return is_string( $form[ $k ] ?? null ) ? self::tekst( $form[ $k ], $max ) : ''; };
        $kod   = preg_match( '/^(\d{2})\s*-?\s*(\d{3})\z/', $pole( 'kod', 20 ), $m ) ? $m[1] . '-' . $m[2] : '';
        $firma = array( 'nazwa' => $pole( 'nazwa', 200 ), 'nip' => self::nip( $form['nip'] ?? '' ), 'ulica' => $pole( 'ulica', 200 ), 'kod' => $kod, 'miasto' => $pole( 'miasto', 100 ) );
        $braki = array( 'nazwa' => 'Podaj nazwę firmy.', 'nip' => 'NIP jest niepoprawny — sprawdź cyfry.', 'ulica' => 'Podaj ulicę i numer.', 'kod' => 'Podaj kod pocztowy w postaci 00-000.', 'miasto' => 'Podaj miejscowość.' );
        foreach ( $braki as $k => $komunikat ) {
            if ( '' === $firma[ $k ] ) {
                return $komunikat;
            }
        }
        return $firma;
    }

    /* ---------------------------------------------------------------- kolejka */

    /** Sekundy do następnej próby po `$proby` nieudanych. */
    public static function przerwa( $proby ) {
        return 60 * self::PRZERWY[ max( 0, min( count( self::PRZERWY ) - 1, (int) $proby - 1 ) ) ];
    }

    /** Zmiany „ponów później”: kolejna próba po przerwie, powód widoczny w panelu. */
    public static function pozniej( array $wiersz, $powod, $teraz ) {
        $proby = (int) $wiersz['proby'] + 1;
        return array( 'proby' => $proby, 'nastepna' => gmdate( 'Y-m-d H:i:s', (int) $teraz + self::przerwa( $proby ) ), 'blad' => (string) $powod );
    }

    /**
     * Zmiany wiersza po odpowiedzi na wystawienie.
     *
     * @param array          $wiersz wiersz kolejki
     * @param array|WP_Error $wynik  dokument z Kwitka albo błąd z `dalej`
     * @param int            $teraz  czas (sekundy)
     * @return array<string, mixed> kolumny do zapisania
     */
    public static function po_wystawieniu( array $wiersz, $wynik, $teraz ) {
        if ( is_wp_error( $wynik ) ) {
            if ( 'JEST_FAKTURA' === $wynik->get_error_code() ) {
                return array( 'stan' => 'zastapiony', 'blad' => '', 'tresc' => '', 'mail' => '' );
            }
            $stop = 'stop' === ( $wynik->get_error_data()['dalej'] ?? 'stop' );
            return $stop ? array( 'stan' => 'blad', 'blad' => $wynik->get_error_message() ) : self::pozniej( $wiersz, $wynik->get_error_message(), $teraz );
        }
        $zmiany = array( 'kwitek_id' => (string) ( $wynik['id'] ?? '' ), 'numer' => (string) ( $wynik['numer'] ?? '' ), 'blad' => '', 'proby' => 0, 'nastepna' => gmdate( 'Y-m-d H:i:s', (int) $teraz ), 'tresc' => '' );
        $inny   = array( 'ANULOWANE' => 'anulowany', 'ZASTAPIONE_FAKTURA' => 'zastapiony' )[ (string) ( $wynik['status'] ?? '' ) ] ?? null;
        if ( null !== $inny ) {
            return $zmiany + array( 'stan' => $inny, 'mail' => '' );
        }
        return $zmiany + array( 'stan' => 'wystawiony', 'mail' => '' === (string) $wiersz['email'] ? 'brak' : 'czeka' );
    }

    /**
     * Zamówienie cofnięte (zwrot, anulowanie): co z dokumentem — null = nic, inaczej kolumny do zapisania. Sam zwrot
     * rozstrzyga kolejka: dopiero wtedy kasa wie, czy był częściowy, a Kwitek — czy dokument w ogóle powstał
     * (próba bez odpowiedzi mogła się udać).
     */
    public static function po_cofnieciu( array $wiersz, $teraz ) {
        if ( 'blad' === $wiersz['stan'] || '' === (string) $wiersz['zewnetrzny_id'] ) {
            return 'anulowany' === $wiersz['stan'] ? null : array( 'stan' => 'anulowany', 'blad' => '', 'mail' => '', 'tresc' => '' );
        }
        if ( ! in_array( $wiersz['stan'], array( 'czeka', 'wystawiony' ), true ) ) {
            return null;
        }
        if ( self::FAKTURA === $wiersz['rodzaj'] ) {
            return 'wystawiony' === $wiersz['stan']
                ? array( 'blad' => 'Zamówienie cofnięto po wystawieniu faktury — wystaw korektę w programie księgowym.' )
                : array( 'stan' => 'blad', 'blad' => 'Zamówienie cofnięto w trakcie wystawiania faktury — sprawdź w programie księgowym, czy powstała.' );
        }
        return array( 'stan' => 'do_anulowania', 'proby' => 0, 'nastepna' => gmdate( 'Y-m-d H:i:s', (int) $teraz ), 'blad' => '' );
    }

    /**
     * Zwrot części kwoty ogłoszony przez FotoWybór 0.2.22: sprzedaż zostaje, więc rozstrzygamy od razu — bez kolejki
     * i bez ponownego odczytu kasy, który mógłby się nie udać i skończyć anulowaniem. Dokument w trakcie wystawiania czeka
     * dalej: ponowienie z tą samą treścią znajdzie go w Kwitku, gdyby już powstał. Błąd i stany końcowe bez zmian.
     */
    public static function po_zwrocie_czesci( array $wiersz ) {
        if ( 'wystawiony' === $wiersz['stan'] ) {
            return array( 'blad' => self::FAKTURA === $wiersz['rodzaj'] ? 'Częściowy zwrot po wystawieniu faktury — wystaw korektę w programie księgowym.' : 'Częściowy zwrot po wystawieniu — dokument jest na pełną kwotę.' );
        }
        $nie_wyslany = 'czeka' === $wiersz['stan'] && '' === (string) $wiersz['zewnetrzny_id'];
        return $nie_wyslany ? array( 'stan' => 'blad', 'mail' => '', 'blad' => 'Częściowy zwrot przed wystawieniem — dokumentu na pełną kwotę automat nie wystawi; sprzedaż rozlicz ręcznie.' ) : null;
    }

    /** Zwrot częściowy: sprzedaż zostaje, więc dokument też — kwotę rozstrzyga człowiek. */
    public static function po_czesciowym_zwrocie( array $wiersz ) {
        return '' === (string) $wiersz['numer']
            ? array( 'stan' => 'blad', 'mail' => '', 'blad' => 'Częściowy zwrot przed wystawieniem dokumentu — wystaw go ręcznie na właściwą kwotę.' )
            : array( 'stan' => 'wystawiony', 'blad' => 'Częściowy zwrot po wystawieniu — dokument jest na pełną kwotę.' );
    }

    /* ---------------------------------------------------------------- mail i nazwy */

    public static function nazwa( $rodzaj ) {
        return self::FAKTURA === $rodzaj ? 'Faktura' : 'Potwierdzenie sprzedaży';
    }

    /** Nazwa pliku PDF: „potwierdzenie-PS-1-12-2026.pdf”. */
    public static function plik( array $wiersz ) {
        return $wiersz['rodzaj'] . '-' . trim( (string) preg_replace( '/[^0-9A-Za-z]+/', '-', (string) $wiersz['numer'] ), '-' ) . '.pdf';
    }

    public static function tresc_maila( array $wiersz ) {
        $co = self::FAKTURA === $wiersz['rodzaj'] ? 'faktura' : 'potwierdzenie sprzedaży';
        return sprintf( "Dzień dobry,\n\nw załączniku jest %s nr %s do zamówienia #%s.\n\nDziękujemy za zakupy.", $co, $wiersz['numer'], $wiersz['numer_zamowienia'] );
    }
}
