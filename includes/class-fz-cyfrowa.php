<?php
/**
 * Wersja elektroniczna do zamówienia z wydrukiem (2.27.0) — czysta logika. Klient zamówił odbitki z galerii, ale nie
 * odbierze ich na czas (choroba przed świętami) — fotograf jednym kliknięciem wysyła mu wersję elektroniczną tych zdjęć,
 * bez opłaty. Wydaje FotoDostęp 0.3.9 (`FotoDostep\Wydanie\deliver_on_request`): kopie na NAS-ie, link ważny rok,
 * mail „Twoje zdjęcia w wersji cyfrowej”. Przycisk i AJAX: admin/class-fz-cyfrowa-panel.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Cyfrowa {

    const MODUL = 'fotowybor'; // Moduł sprzedający zamówień z galerii w kontrakcie zamówień FotoPanelu.
    const STANY = array( 'done' => 'wysłana', 'pending' => 'w przygotowaniu', 'error' => 'błąd — kliknij, żeby ponowić', 'revoked' => 'cofnięta (zwrot)' );

    /** Stan wydania przy przycisku (pole `wydanie` zamówienia z listy); bez wydania — pusto. */
    public static function stan( $wydanie ) {
        return self::STANY[ (string) $wydanie ] ?? '';
    }

    /**
     * Co fotograf widzi po kliknięciu. `$w` = odpowiedź FotoDostępu (plan, state, error, link), `$do_kiedy` = termin
     * linku do pokazania. Link tylko przy wydanym — do wklejenia w wiadomości, gdy klient zgubi maila.
     *
     * @return array{typ: string, tekst: string, link: string, stan: string} `typ`: ok | info | blad
     */
    public static function komunikat( array $w, $do_kiedy ) {
        $stan  = (string) $w['state'];
        $teraz = in_array( $w['plan'], array( 'create', 'extend' ), true );
        if ( 'done' === $stan ) {
            $tekst = $teraz ? 'Wysłane — klient dostał mail z linkiem do zdjęć, ważnym do ' . $do_kiedy . '.' : 'Ta wersja elektroniczna już poszła do klienta — drugiego maila nie wysyłam. Link, ważny do ' . $do_kiedy . ', wkleisz w wiadomości:';
            return array( 'typ' => $teraz ? 'ok' : 'info', 'tekst' => $tekst, 'link' => (string) $w['link'], 'stan' => self::stan( $stan ) );
        }
        if ( 'error' === $stan ) {
            return array( 'typ' => 'blad', 'tekst' => 'Wysyłka nie wyszła: ' . $w['error'] . '. Sprawdź połączenie z NAS-em w FotoPanelu i kliknij jeszcze raz.', 'link' => '', 'stan' => self::stan( $stan ) );
        }
        $tekst = 'busy' === $w['plan'] ? 'Inna wysyłka tego zamówienia jest w toku — kliknij jeszcze raz za kilka minut.' : 'Wysyłka tego zamówienia już trwa — mail pójdzie sam.';
        if ( $teraz && '' !== (string) $w['error'] ) {
            $tekst = 'Kopiowanie na NAS nie wyszło (' . $w['error'] . '). FotoDostęp spróbuje znowu za kilka minut — mail pójdzie sam, gdy link będzie gotowy.';
        }
        return array( 'typ' => 'info', 'tekst' => $tekst, 'link' => '', 'stan' => self::stan( $stan ) );
    }

    /** Czy przy zamówieniu stoi przycisk: opłacone i ma zdjęcia w pozycji innej niż wersja cyfrowa (JPG wydaje automat po wpłacie). */
    public static function dotyczy( array $z ) {
        if ( 'paid' !== ( $z['status'] ?? '' ) ) {
            return false;
        }
        foreach ( (array) ( $z['linie'] ?? array() ) as $linia ) {
            if ( 'cyfrowa' !== $linia['rodzaj'] && array() !== self::zdjecia_linii( $linia ) ) {
                return true;
            }
        }
        return false;
    }

    /** @return int[] Zdjęcia zamówienia do wydania — każde raz; usunięte z galerii (pusty plik) pomijamy. */
    public static function zdjecia( array $z ) {
        $ids = array();
        foreach ( (array) ( $z['linie'] ?? array() ) as $linia ) {
            $ids = array_merge( $ids, self::zdjecia_linii( $linia ) );
        }
        return array_values( array_unique( $ids ) );
    }

    /** Dziecko z pierwszej pozycji ze zdjęciami — ostatni człon trafia do nazwy folderu wydania (jak przy kupionej cyfrowej). */
    public static function etykieta( array $z ) {
        foreach ( (array) ( $z['linie'] ?? array() ) as $linia ) {
            if ( array() !== self::zdjecia_linii( $linia ) ) {
                return (string) $linia['dziecko'];
            }
        }
        return '';
    }

    /** Powód odmowy przed wydaniem albo null (można wysłać). */
    public static function odmowa( array $z, $fotodostep ) {
        if ( ! $fotodostep ) {
            return 'Wersję elektroniczną wysyła FotoDostęp 0.3.9 lub nowszy — zaktualizuj go w FotoPanelu.';
        }
        if ( 'paid' !== ( $z['status'] ?? '' ) ) {
            return 'Wersję elektroniczną wyślesz po opłaceniu zamówienia z wydrukiem.';
        }
        if ( 'revoked' === ( $z['wydanie'] ?? '' ) ) {
            return 'Zamówienie zostało zwrócone — wersji elektronicznej nie wysyłam.';
        }
        if ( '' === trim( (string) ( $z['email'] ?? '' ) ) ) {
            return 'Zamówienie nie ma adresu e-mail klienta — link nie miałby dokąd pójść.';
        }
        return array() === self::zdjecia( $z ) ? 'W zamówieniu nie ma zdjęć z galerii — nie ma czego wysłać.' : null;
    }

    /** @return int[] */
    private static function zdjecia_linii( array $linia ) {
        $ids = array();
        foreach ( (array) ( $linia['zdjecia'] ?? array() ) as $zdjecie ) {
            if ( '' !== (string) $zdjecie['plik'] && (int) $zdjecie['id'] > 0 ) {
                $ids[] = (int) $zdjecie['id'];
            }
        }
        return $ids;
    }
}
