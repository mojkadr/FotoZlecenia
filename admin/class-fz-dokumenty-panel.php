<?php
/**
 * Dokumenty sprzedaży na liście zamówień (2.18.0): znaczek z numerem w kolumnie „Uwagi / FV”, a w rozwiniętym wierszu
 * stan, PDF, „Wystaw potwierdzenie”, faktura na firmę i ponowna wysyłka. Tylko dla zarządzających zamówieniami.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Dokumenty_Panel {

    const CAP   = 'fotozlecenia_manage_orders';
    const NONCE = 'fotozlecenia_dokumenty';
    const PDF   = 'fotozlecenia_dokument_pdf';
    const POLA  = array( 'nazwa' => 'Nazwa firmy', 'nip' => 'NIP', 'ulica' => 'Ulica i numer', 'kod' => 'Kod pocztowy', 'miasto' => 'Miejscowość' );
    const MAIL  = array( 'czeka' => 'mail do klienta w kolejce', 'wyslany' => 'wysłane do klienta', 'blad' => 'mail nie wyszedł', 'brak' => 'zamówienie nie ma adresu e-mail' );

    /** @var array<string, array<int, array<string, array>>> źródło → id zamówienia → rodzaj → wiersz */
    private static $dokumenty = array();

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_dokument', array( __CLASS__, 'ajax' ) );
        add_action( 'admin_post_' . self::PDF, array( __CLASS__, 'pdf' ) );
    }

    /** Dokumenty wszystkich zamówień strony listy naraz. @param array<string, int[]> $ids źródło → id zamówień */
    public static function wczytaj( array $ids ) {
        foreach ( $ids as $zrodlo => $lista ) {
            self::$dokumenty[ $zrodlo ] = FotoZlecenia_Dokumenty_Baza::dla_listy( $zrodlo, $lista );
        }
    }

    /* ---------------------------------------------------------------- opis stanu (czysta logika) */

    /** Stan dokumentu słowami. @param string $nastepna godzina następnej próby */
    public static function stan_tekst( array $w, $nastepna ) {
        $powod = '' === (string) $w['blad'] ? '' : ' ' . $w['blad'];
        if ( 'czeka' === $w['stan'] || 'do_anulowania' === $w['stan'] ) {
            return ( 'czeka' === $w['stan'] ? 'czeka na wystawienie' : 'czeka na anulowanie' ) . ( '' === $powod ? '' : ', następna próba ' . $nastepna . '.' . $powod );
        }
        if ( 'wystawiony' === $w['stan'] ) {
            return ( self::MAIL[ $w['mail'] ] ?? 'wystawione' ) . ( '' === $powod ? '' : '.' . $powod );
        }
        return array( 'anulowany' => 'anulowane', 'zastapiony' => 'zastąpione fakturą' )[ $w['stan'] ] ?? 'nie wystawiono.' . $powod;
    }

    /** Dokument, który obowiązuje: faktura przed potwierdzeniem; anulowany tylko wtedy, gdy nie ma innego. */
    public static function glowny( array $wiersze ) {
        $faktura = $wiersze[ FotoZlecenia_Dokumenty::FAKTURA ] ?? null;
        return null !== $faktura && 'anulowany' !== $faktura['stan'] ? $faktura : ( $wiersze[ FotoZlecenia_Dokumenty::POTWIERDZENIE ] ?? $faktura );
    }

    /* ---------------------------------------------------------------- znaczek i panel */

    private static function wiersze( $zrodlo, $id ) {
        return self::$dokumenty[ $zrodlo ][ (int) $id ] ?? array();
    }

    private static function url_pdf( $id ) {
        return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::PDF . '&dokument=' . (int) $id ), self::PDF . (int) $id );
    }

    private static function opis( array $w ) {
        return self::stan_tekst( $w, get_date_from_gmt( $w['nastepna'], 'd.m H:i' ) );
    }

    public static function znacznik( $zrodlo, $id ) {
        $w    = self::glowny( self::wiersze( $zrodlo, $id ) );
        $html = '';
        if ( null !== $w ) {
            $uwaga  = 'blad' === $w['stan'] || 'blad' === $w['mail'] || ( 'wystawiony' === $w['stan'] && '' !== (string) $w['blad'] );
            $ikona  = $uwaga ? '⚠️' : ( in_array( $w['stan'], array( 'czeka', 'do_anulowania' ), true ) ? '⏳' : '🧾' );
            $napis  = $ikona . ' ' . ( '' === (string) $w['numer'] ? FotoZlecenia_Dokumenty::nazwa( $w['rodzaj'] ) : $w['numer'] );
            $napis  = 'anulowany' === $w['stan'] ? '<s>' . esc_html( $napis ) . '</s>' : esc_html( $napis );
            $html   = 'wystawiony' === $w['stan'] ? '<a href="' . esc_url( self::url_pdf( $w['id'] ) ) . '" target="_blank">' . $napis . '</a>' : $napis;
            $html   = '<small title="' . esc_attr( self::opis( $w ) ) . '" data-fz-dok-stan="' . esc_attr( $w['stan'] ) . '">' . $html . '</small>';
        }
        return '<span data-fz-dok-znacznik="' . esc_attr( $zrodlo . ':' . (int) $id ) . '">' . $html . '</span>';
    }

    /** Panel w rozwiniętym wierszu; bez podłączonego Kwitka i bez dokumentów — nic. @param bool $oplacone */
    public static function panel( $zrodlo, $id, $oplacone ) {
        $wiersze = self::wiersze( $zrodlo, $id );
        if ( array() === $wiersze && ! FotoZlecenia_Kwitek::wlaczone() ) {
            return '';
        }
        $html = '<div class="fz-wiad" data-fz-dok="' . esc_attr( $zrodlo . ':' . (int) $id ) . '"><h4>' . esc_html__( 'Dokument sprzedaży', 'fotozlecenia' ) . '</h4>';
        foreach ( $wiersze as $w ) {
            $html .= self::dokument_html( $w );
        }
        $html .= $oplacone ? self::akcje_html( $wiersze ) : '<p class="fz-wiad-do">' . esc_html__( 'Dokument można wystawić po wpłacie.', 'fotozlecenia' ) . '</p>';
        return $html . '<p data-fz-dok-komunikat role="status"></p></div>';
    }

    private static function przycisk( $co, $napis, $id = 0 ) {
        return ' <button type="button" class="button button-small" data-fz-dok-co="' . esc_attr( $co ) . '" data-fz-dok-id="' . (int) $id . '">' . esc_html( $napis ) . '</button>';
    }

    private static function dokument_html( array $w ) {
        $html = '<p data-fz-dok-wiersz="' . esc_attr( $w['rodzaj'] ) . '"><strong>' . esc_html( trim( FotoZlecenia_Dokumenty::nazwa( $w['rodzaj'] ) . ' ' . $w['numer'] ) ) . '</strong> — ' . esc_html( self::opis( $w ) );
        if ( 'wystawiony' === $w['stan'] ) {
            $html .= ' <a class="button button-small" href="' . esc_url( self::url_pdf( $w['id'] ) ) . '" target="_blank" data-fz-dok-pdf>PDF</a>' . self::przycisk( 'mail', 'wyslany' === $w['mail'] ? 'Wyślij jeszcze raz' : 'Wyślij do klienta', $w['id'] );
        }
        return $html . ( 'czeka' === $w['stan'] ? self::przycisk( 'ponow', 'Spróbuj teraz', $w['id'] ) : '' ) . '</p>';
    }

    /** Czego jeszcze nie wystawiono: potwierdzenie (gdy nie ma żadnego dokumentu) i faktura na firmę. */
    private static function akcje_html( array $wiersze ) {
        $wolny = static function ( $rodzaj ) use ( $wiersze ) { return in_array( $wiersze[ $rodzaj ]['stan'] ?? 'anulowany', array( 'anulowany', 'blad' ), true ); };
        if ( ! $wolny( FotoZlecenia_Dokumenty::FAKTURA ) ) {
            return '';
        }
        $html   = $wolny( FotoZlecenia_Dokumenty::POTWIERDZENIE ) ? '<p>' . self::przycisk( FotoZlecenia_Dokumenty::POTWIERDZENIE, 'Wystaw potwierdzenie sprzedaży' ) . '</p>' : '';
        $n      = json_decode( (string) ( $wiersze[ FotoZlecenia_Dokumenty::FAKTURA ]['tresc'] ?? '' ), true )['nabywca'] ?? array();
        $dane   = array( 'nazwa' => $n['nazwa'] ?? '', 'nip' => $n['nip'] ?? '', 'ulica' => $n['adres']['ulica'] ?? '', 'kod' => $n['adres']['kodPocztowy'] ?? '', 'miasto' => $n['adres']['miasto'] ?? '' );
        $html  .= '<details data-fz-dok-faktura><summary>' . esc_html__( 'Faktura na firmę (NIP)', 'fotozlecenia' ) . '</summary>';
        foreach ( self::POLA as $pole => $etykieta ) {
            $html .= '<p><label>' . esc_html( $etykieta ) . '<br><input type="text" class="regular-text" data-fz-dok-pole="' . esc_attr( $pole ) . '" value="' . esc_attr( $dane[ $pole ] ) . '"></label></p>';
        }
        return $html . '<p>' . self::przycisk( FotoZlecenia_Dokumenty::FAKTURA, 'Wystaw fakturę' ) . '</p></details>';
    }

    /* ---------------------------------------------------------------- żądania */

    private static function odmow( $komunikat, $http = 200 ) {
        wp_send_json_error( array( 'komunikat' => $komunikat ), $http );
    }

    public static function ajax() {
        if ( ! current_user_can( self::CAP ) ) {
            self::odmow( 'Brak uprawnień.', 403 );
        }
        check_ajax_referer( self::NONCE, 'nonce' );
        $cel = FotoZlecenia_Wiadomosci::cel( wp_unslash( $_POST['cel'] ?? '' ) );
        if ( null === $cel ) {
            self::odmow( 'Nieznane zamówienie.', 400 );
        }
        $w = self::wykonaj( $cel[0], $cel[1], sanitize_key( $_POST['co'] ?? '' ) );
        if ( is_wp_error( $w ) ) {
            self::odmow( $w->get_error_message() );
        }
        self::wczytaj( array( $cel[0] => array( $cel[1] ) ) );
        wp_send_json_success( array(
            'ok'        => 'wystawiony' === $w['stan'] && 'blad' !== $w['mail'],
            'komunikat' => trim( FotoZlecenia_Dokumenty::nazwa( $w['rodzaj'] ) . ' ' . $w['numer'] ) . ' — ' . self::opis( $w ),
            'panel'     => self::panel( $cel[0], $cel[1], true ),
            'znacznik'  => self::znacznik( $cel[0], $cel[1] ),
        ) );
    }

    /** @return array|WP_Error wiersz dokumentu po wykonaniu */
    private static function wykonaj( $zrodlo, $id, $co ) {
        if ( FotoZlecenia_Dokumenty::POTWIERDZENIE === $co ) {
            return FotoZlecenia_Dokumenty_Kolejka::zlec( $zrodlo, $id, $co );
        }
        if ( FotoZlecenia_Dokumenty::FAKTURA === $co ) {
            $firma = FotoZlecenia_Dokumenty::firma( (array) wp_unslash( $_POST['firma'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- firma() waliduje każde pole.
            return is_string( $firma ) ? new WP_Error( 'fotozlecenia_firma', $firma ) : FotoZlecenia_Dokumenty_Kolejka::zlec( $zrodlo, $id, $co, $firma );
        }
        $w = FotoZlecenia_Dokumenty_Baza::wiersz( absint( $_POST['dokument'] ?? 0 ) );
        if ( null === $w || $w['zrodlo'] !== $zrodlo || (int) $w['zamowienie'] !== $id || ! in_array( $co, array( 'ponow', 'mail' ), true ) ) {
            return new WP_Error( 'fotozlecenia_brak', 'Nie ma takiego dokumentu — odśwież listę.' );
        }
        return 'mail' === $co ? FotoZlecenia_Dokumenty_Kolejka::wyslij_ponownie( $w ) : FotoZlecenia_Dokumenty_Kolejka::teraz( $w['id'] );
    }

    /** PDF dokumentu prosto z Kwitka. */
    public static function pdf() {
        $id = absint( $_GET['dokument'] ?? 0 );
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) );
        }
        check_admin_referer( self::PDF . $id );
        $w   = FotoZlecenia_Dokumenty_Baza::wiersz( $id );
        $pdf = null === $w || '' === $w['kwitek_id'] ? new WP_Error( 'fotozlecenia_brak', 'Nie ma takiego dokumentu.' ) : FotoZlecenia_Kwitek::pdf( $w['rodzaj'], $w['kwitek_id'] );
        if ( is_wp_error( $pdf ) ) {
            wp_die( esc_html( $pdf->get_error_message() ), '', array( 'response' => 502, 'back_link' => true ) );
        }
        nocache_headers();
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: inline; filename="' . FotoZlecenia_Dokumenty::plik( $w ) . '"' );
        header( 'Content-Length: ' . strlen( $pdf ) );
        echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plik PDF.
        exit;
    }

    /** Skrypt panelu — raz na stronie listy, po tabeli. */
    public static function skrypt() {
        ?>
        <script>
        (function () {
            var nonce = <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>, ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
            var PYTANIA = { potwierdzenie: 'Wystawić potwierdzenie sprzedaży? Klient dostanie je mailem.', faktura: 'Wystawić fakturę na tę firmę? Klient dostanie ją mailem.', mail: 'Wysłać dokument mailem do klienta?' };
            function dane(box, btn) {
                var fd = new FormData();
                fd.append('action', 'fotozlecenia_dokument');
                fd.append('nonce', nonce);
                fd.append('cel', box.getAttribute('data-fz-dok'));
                fd.append('co', btn.getAttribute('data-fz-dok-co'));
                fd.append('dokument', btn.getAttribute('data-fz-dok-id'));
                box.querySelectorAll('[data-fz-dok-pole]').forEach(function (p) { fd.append('firma[' + p.getAttribute('data-fz-dok-pole') + ']', p.value); });
                return fd;
            }
            function pokaz(box, j) {
                var d = j.data || {}, cel = box.getAttribute('data-fz-dok');
                if (d.panel) {
                    box.outerHTML = d.panel;
                    box = document.querySelector('[data-fz-dok="' + cel + '"]');
                    document.querySelector('[data-fz-dok-znacznik="' + cel + '"]').outerHTML = d.znacznik;
                }
                var kom = box.querySelector('[data-fz-dok-komunikat]');
                kom.setAttribute('data-fz-dok-wynik', j.success ? (d.ok ? 'ok' : 'nie-wyszlo') : 'odmowa');
                kom.textContent = (j.success && d.ok ? '✅ ' : '⚠️ ') + (d.komunikat || 'Błąd');
            }
            document.addEventListener('click', function (e) {
                var btn = e.target.closest ? e.target.closest('[data-fz-dok-co]') : null;
                if (!btn) return;
                var box = btn.closest('[data-fz-dok]'), pytanie = PYTANIA[btn.getAttribute('data-fz-dok-co')];
                if (pytanie && !window.confirm(pytanie)) return;
                btn.disabled = true;
                box.querySelector('[data-fz-dok-komunikat]').textContent = '⏳ Łączę się z Kwitkiem…';
                fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: dane(box, btn) }).then(function (r) {
                    return r.json().catch(function () { return { success: false, data: { komunikat: 'Błąd serwera (' + r.status + ').' } }; });
                }).catch(function (err) { return { success: false, data: { komunikat: err.message } }; }).then(function (j) { btn.disabled = false; pokaz(box, j); });
            });
        })();
        </script>
        <?php
    }
}
