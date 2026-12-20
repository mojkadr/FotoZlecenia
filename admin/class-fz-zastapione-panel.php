<?php
/**
 * Zamówienie zastąpione (2.24.0) na liście: znaczek pod „Czeka na wpłatę” i jeden komunikat nad listą ze wszystkimi
 * takimi zamówieniami. Logika: `FotoZlecenia_Zastapione`. Anuluje albo usuwa fotograf („Anuluj zaznaczone” od 2.25.0,
 * „Usuń zaznaczone”), nic nie dzieje się samo.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zastapione_Panel {

    /** Tekst przy zamówieniu; `$data` = dzień wpłaty nowego zamówienia („14.12”). */
    public static function opis( array $info, $data ) {
        $numery = '#' . implode( ', #', $info['numery'] );
        return $info['ta_sama_sesja']
            ? sprintf( 'Prawdopodobnie zastąpione przez %s (opłacone %s): ten sam e-mail i sesja. Nie przypominaj o wpłacie — do anulowania albo usunięcia.', $numery, $data )
            : sprintf( 'Ten sam e-mail opłacił później %s (%s, inna sesja). Sprawdź, zanim przypomnisz o wpłacie.', $numery, $data );
    }

    /** Znaczek pod „Czeka na wpłatę”; pole `zastapione` dokłada `FotoZlecenia_Lista_Galerie::dla_listy()`. */
    public static function znaczek( array $z ) {
        $info = $z['zastapione'] ?? null;
        if ( ! is_array( $info ) ) {
            return '';
        }
        $opis  = self::opis( $info, get_date_from_gmt( $info['oplacone'], 'd.m' ) );
        $glowa = $info['ta_sama_sesja'] ? 'Prawdopodobnie zastąpione' : 'Ten sam e-mail'; // Początek opisu — pogrubiony.
        return '<br><span style="color:#996800;font-size:12px" data-fz-zastapione="' . esc_attr( implode( ',', $info['numery'] ) ) . '">⚠ <strong>' . esc_html( $glowa ) . '</strong>' . esc_html( substr( $opis, strlen( $glowa ) ) ) . '</span>';
    }

    /** Wyszukiwanie z komunikatu (2.25.0): stare zamówienie i te, które je zastąpiły — „102, 146” (lista szuka kilku numerów). */
    public static function fraza( $numer, array $info ) {
        return implode( ', ', array_merge( array( (string) $numer ), $info['numery'] ) );
    }

    /**
     * Komunikat nad listą: wszystkie takie zamówienia z zakresu dat listy, każde z linkiem do listy wyszukanej po starym
     * i nowych numerach (2.25.0; wcześniej tylko po starym).
     *
     * @param array<string, array> $do_komunikatu `FotoZlecenia_Zastapione::do_komunikatu()`
     */
    public static function komunikat( array $do_komunikatu ) {
        if ( array() === $do_komunikatu ) {
            return;
        }
        $pozycje = array();
        foreach ( $do_komunikatu as $numer => $info ) {
            $url       = admin_url( 'admin.php?page=' . FotoZlecenia_Orders_Dashboard::PAGE_SLUG . '&search=' . rawurlencode( self::fraza( $numer, $info ) ) );
            $pozycje[] = '<li data-fz-zastapione-poz="' . esc_attr( (string) $numer ) . '"><a href="' . esc_url( $url ) . '">#' . esc_html( (string) $numer ) . '</a> — ' . esc_html( self::opis( $info, get_date_from_gmt( $info['oplacone'], 'd.m' ) ) ) . '</li>';
        }
        echo '<div class="notice notice-warning" data-fz-zastapione-komunikat="' . count( $pozycje ) . '"><p><strong>' . esc_html( sprintf( 'Zamówienia z galerii czekają na wpłatę, choć klient zapłacił już za inne: %d', count( $pozycje ) ) ) . '</strong><br>' . esc_html( 'Zwykle klient złożył zamówienie od nowa. Stare anuluj (zaznacz na liście → „Anuluj zaznaczone”) albo usuń, zamiast przypominać o wpłacie. Anulowane zostaje w kasie i na liście.' ) . '</p><ul style="list-style:disc;margin-left:20px">' . implode( '', $pozycje ) . '</ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pozycje składane z esc_*.
    }
}
