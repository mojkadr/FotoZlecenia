<?php
/**
 * „📲 Wyślij wersję elektroniczną” (2.27.0) w rozwiniętym wierszu opłaconego zamówienia z galerii z wydrukiem: klient,
 * który nie odbierze odbitek na czas, dostaje mailem link do tych zdjęć — bez opłaty. Tylko dla zarządzających
 * zamówieniami (pracownik recepcji przycisku nie ma). Wydaje FotoDostęp 0.3.9 w tym samym żądaniu (kopie na NAS-ie, link
 * na rok, mail); drugie kliknięcie nie wysyła drugiego maila, tylko pokazuje link. Logika: includes/class-fz-cyfrowa.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Cyfrowa_Panel {

    const CAP     = 'fotozlecenia_manage_orders';
    const NONCE   = 'fotozlecenia_cyfrowa';
    const FUNKCJA = 'FotoDostep\Wydanie\deliver_on_request';

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_wyslij_cyfrowa', array( __CLASS__, 'ajax_wyslij' ) );
    }

    /** Czy FotoDostęp umie wydać wersję cyfrową na prośbę (0.3.9+). */
    public static function fotodostep() {
        return function_exists( self::FUNKCJA );
    }

    /** Pod pozycjami zamówienia: przycisk, stan wydania i miejsce na wynik. Zamówienie bez wydruku albo nieopłacone — nic. */
    public static function panel( array $z ) {
        if ( ! FotoZlecenia_Cyfrowa::dotyczy( $z ) ) {
            return '';
        }
        $odmowa  = FotoZlecenia_Cyfrowa::odmowa( $z, self::fotodostep() );
        $stan    = FotoZlecenia_Cyfrowa::stan( $z['wydanie'] ?? '' );
        $pytanie = sprintf( 'Wysłać na %s wersję elektroniczną zdjęć z zamówienia #%s (%d zdj.)?' . "\n\n" . 'FotoDostęp skopiuje je na NAS i wyśle mail z linkiem ważnym rok. Bez opłaty.', $z['email'], $z['numer'], count( FotoZlecenia_Cyfrowa::zdjecia( $z ) ) );
        $html    = '<div class="fz-cyfrowa" data-fz-cyfrowa="' . (int) $z['id'] . '"><p><button type="button" class="button" data-fz-cyfrowa-wyslij="' . (int) $z['id'] . '" data-fz-pytanie="' . esc_attr( $pytanie ) . '"' . disabled( null !== $odmowa, true, false ) . '>📲 ' . esc_html__( 'Wyślij wersję elektroniczną', 'fotozlecenia' ) . '</button>';
        $html   .= ' <span class="description" data-fz-cyfrowa-stan>' . ( '' === $stan ? '' : esc_html( __( 'Wersja elektroniczna:', 'fotozlecenia' ) . ' ' . $stan ) ) . '</span></p>';
        return $html . '<p data-fz-cyfrowa-komunikat>' . esc_html( (string) $odmowa ) . '</p></div>';
    }

    public static function ajax_wyslij() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_send_json_error( array( 'tekst' => __( 'Brak uprawnień.', 'fotozlecenia' ) ), 403 );
        }
        check_ajax_referer( self::NONCE, 'nonce' );
        $z = self::zamowienie( absint( wp_unslash( $_POST['zamowienie'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint.
        $odmowa = is_string( $z ) ? $z : FotoZlecenia_Cyfrowa::odmowa( $z, self::fotodostep() );
        if ( null !== $odmowa ) {
            wp_send_json_error( array( 'tekst' => $odmowa ) );
        }
        $wynik = \FotoDostep\Wydanie\deliver_on_request( FotoZlecenia_Cyfrowa::MODUL, (int) $z['id'], FotoZlecenia_Cyfrowa::zdjecia( $z ), FotoZlecenia_Cyfrowa::etykieta( $z ) );
        if ( is_wp_error( $wynik ) ) {
            wp_send_json_error( array( 'tekst' => $wynik->get_error_message() ) );
        }
        $komunikat = FotoZlecenia_Cyfrowa::komunikat( $wynik, $wynik['expires_at'] > 0 ? wp_date( 'j.m.Y', $wynik['expires_at'] ) : '' );
        if ( 'blad' === $komunikat['typ'] ) {
            wp_send_json_error( $komunikat );
        }
        wp_send_json_success( $komunikat );
    }

    /** @return array|string Zamówienie z galerii (przez kontrakt FotoWyboru) albo powód, czemu go nie ma. */
    private static function zamowienie( $id ) {
        if ( $id < 1 ) {
            return __( 'Nieznane zamówienie.', 'fotozlecenia' );
        }
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'ids' => array( $id ), 'status' => 'all', 'limit' => 1 ) );
        if ( is_wp_error( $lista ) ) {
            return $lista->get_error_message();
        }
        return $lista[0] ?? __( 'Nie ma takiego zamówienia z galerii.', 'fotozlecenia' );
    }

    /** Styl i skrypt — raz na stronie listy, po tabeli. */
    public static function skrypt() {
        ?>
        <style>
        .fz-cyfrowa { margin:0 24px 12px; padding-top:8px; border-top:1px dashed #dcdcde; } /* 2.27.1: wcięcie jak pozycje (.pjo-line-items-content { padding:12px 24px }) */
        .fz-cyfrowa p { margin:4px 0; }
        .fz-cyfrowa [data-fz-cyfrowa-komunikat] { max-width:560px; }
        .fz-cyfrowa [data-fz-cyfrowa-komunikat] a { word-break:break-all; }
        </style>
        <script>
        (function () {
            var nonce = <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>;
            var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
            function pokaz(box, typ, tekst, link) {
                var kom = box.querySelector('[data-fz-cyfrowa-komunikat]');
                kom.className = 'ok' === typ ? 'fz-wiad-ok' : ('blad' === typ ? 'fz-wiad-blad' : '');
                kom.setAttribute('data-fz-cyfrowa-wynik', typ);
                kom.textContent = ({ ok: '✅ ', blad: '❌ ', info: 'ℹ️ ' }[typ] || '') + tekst;
                if (link) {
                    var a = document.createElement('a');
                    a.href = link; a.target = '_blank'; a.rel = 'noopener'; a.textContent = link;
                    kom.appendChild(document.createTextNode(' '));
                    kom.appendChild(a);
                }
            }
            document.addEventListener('click', function (e) {
                var btn = e.target.closest ? e.target.closest('[data-fz-cyfrowa-wyslij]') : null;
                if (!btn || btn.disabled || !window.confirm(btn.getAttribute('data-fz-pytanie'))) return;
                var box = btn.closest('[data-fz-cyfrowa]'), fd = new FormData();
                fd.append('action', 'fotozlecenia_wyslij_cyfrowa');
                fd.append('nonce', nonce);
                fd.append('zamowienie', btn.getAttribute('data-fz-cyfrowa-wyslij'));
                btn.disabled = true;
                pokaz(box, 'czeka', '⏳ Kopiuję zdjęcia na NAS i wysyłam link — to może potrwać kilkanaście sekund…', '');
                fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
                    return r.json().catch(function () { return { success: false, data: { tekst: 'Błąd serwera (' + r.status + ') — odśwież listę i sprawdź stan, zanim klikniesz drugi raz.' } }; });
                }).then(function (j) {
                    var d = j.data || {};
                    btn.disabled = false;
                    pokaz(box, j.success ? (d.typ || 'ok') : 'blad', d.tekst || 'Błąd', d.link || '');
                    if (d.stan) box.querySelector('[data-fz-cyfrowa-stan]').textContent = 'Wersja elektroniczna: ' + d.stan;
                }).catch(function () {
                    btn.disabled = false;
                    pokaz(box, 'blad', 'Brak odpowiedzi serwera — odśwież listę i sprawdź stan, zanim klikniesz drugi raz.', '');
                });
            });
        })();
        </script>
        <?php
    }
}
