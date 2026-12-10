<?php
/**
 * Duble zamówień na ekranach (2.17.0): znaczek „⧉ dubel” przy wierszu listy, pasek z zaległymi dublami i przyciskiem
 * „Przenieś do kosza” oraz przełącznik automatu w Ustawieniach → Firma. Reguły: `FotoZlecenia_Duble`, baza i kosz:
 * `FotoZlecenia_Duble_Baza`. Przycisk nie przyjmuje numerów z przeglądarki — serwer liczy duble od nowa.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Duble_Panel {

    const AKCJA = 'fotozlecenia_duble_do_kosza';
    const CAP   = 'fotozlecenia_manage_orders';

    public static function boot() {
        add_action( 'wp_ajax_' . self::AKCJA, array( __CLASS__, 'ajax' ) );
    }

    public static function ajax() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ), 403 );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $plan   = FotoZlecenia_Duble_Baza::zalegle( true );
        $wynik  = FotoZlecenia_Duble_Baza::do_kosza( $plan['kosz'] );
        wp_send_json_success( array( 'tekst' => self::podsumowanie( count( $wynik['ok'] ), $wynik['bledy'] ), 'bledy' => count( $wynik['bledy'] ) ) );
    }

    /* ---------------------------------------------------------------- czysta logika */

    /** „2 zamówienia bez wpłaty to duble zamówień już opłaconych” — z polską odmianą. */
    public static function ile( $n ) {
        $n = (int) $n;
        if ( 1 === $n ) {
            return '1 zamówienie bez wpłaty to dubel zamówienia już opłaconego';
        }
        $kilka = $n % 10 >= 2 && $n % 10 <= 4 && ( $n % 100 < 12 || $n % 100 > 14 );
        return $n . ( $kilka ? ' zamówienia' : ' zamówień' ) . ' bez wpłaty to duble zamówień już opłaconych';
    }

    /** „#2471 (opłacone: #2472), #2480 (opłacone: #2472)”. */
    public static function pary( array $pary ) {
        $out = array();
        foreach ( $pary as $dubel => $oplacony ) {
            $out[] = sprintf( '#%d (opłacone: #%d)', $dubel, $oplacony );
        }
        return implode( ', ', $out );
    }

    /** Komunikat po „Przenieś do kosza”. */
    public static function podsumowanie( $ok, array $bledy ) {
        $czesci = array( 0 === (int) $ok && empty( $bledy ) ? 'Nie ma już dubli do przeniesienia.' : sprintf( 'Do kosza przeniesiono: %d.', $ok ) );
        foreach ( $bledy as $numer => $powod ) {
            $czesci[] = sprintf( '#%d: %s', $numer, $powod );
        }
        return implode( ' ', $czesci );
    }

    /** Znaczek przy kliencie; `zbedny` = nieopłacony dubel opłaconego zamówienia (wiersz wyszarzony). */
    public static function znaczek_html( $oid, array $zalegle ) {
        $oid       = (int) $oid;
        $blizniaki = $zalegle['znaczki'][ $oid ] ?? array();
        if ( empty( $blizniaki ) ) {
            return '';
        }
        $zbedny = isset( $zalegle['kosz'][ $oid ] ) || isset( $zalegle['pominiete'][ $oid ] );
        $opis   = 'Ten sam klient i te same pozycje: #' . implode( ', #', array_map( 'intval', $blizniaki ) ) . ( $zbedny ? ' — to zamówienie czeka na wpłatę, tamto jest opłacone' : '' );
        return '<span class="pjo-dup-badge fz-dubel' . ( $zbedny ? ' fz-dubel-zbedny' : '' ) . '" data-fz-dubel="' . implode( ',', array_map( 'intval', $blizniaki ) ) . '" title="' . htmlspecialchars( $opis, ENT_QUOTES, 'UTF-8' ) . '">⧉ dubel</span>';
    }

    /* ---------------------------------------------------------------- ekrany */

    public static function znaczek( $oid ) {
        return self::znaczek_html( $oid, FotoZlecenia_Duble_Baza::zalegle() );
    }

    /** Pasek nad listą zamówień — tylko gdy są zaległe duble. */
    public static function pasek() {
        $z = FotoZlecenia_Duble_Baza::zalegle();
        echo '<style>.pjo-dup-badge.fz-dubel{background:#c92a2a}.pjo-orders-table tr:has(.fz-dubel-zbedny){opacity:.6}</style>';
        if ( empty( $z['kosz'] ) && empty( $z['pominiete'] ) ) {
            return;
        }
        ?>
        <div class="notice notice-warning inline" data-fz-duble-pasek style="margin:10px 0;padding:8px 12px;">
            <?php if ( ! empty( $z['kosz'] ) ) : ?>
                <p><strong>⧉ <?php echo esc_html( self::ile( count( $z['kosz'] ) ) ); ?></strong> (<?php esc_html_e( 'ten sam klient, te same pozycje', 'fotozlecenia' ); ?>):
                    <span data-fz-duble-lista><?php echo esc_html( self::pary( $z['kosz'] ) ); ?></span>.
                    <button type="button" class="button" data-fz-duble-kosz data-nonce="<?php echo esc_attr( wp_create_nonce( 'fotozlecenia_dashboard' ) ); ?>"><?php esc_html_e( 'Przenieś do kosza', 'fotozlecenia' ); ?></button>
                    <span data-fz-duble-wynik style="margin-left:8px;"></span></p>
                <p class="description"><?php esc_html_e( 'Do kosza WooCommerce — da się przywrócić (WooCommerce → Zamówienia → Kosz). Klient nie dostaje wiadomości.', 'fotozlecenia' ); ?>
                    <?php echo esc_html( FotoZlecenia_Duble_Baza::wlaczone() ? __( 'Nowe duble sprzątają się same po wpłacie.', 'fotozlecenia' ) : __( 'Żeby duble sprzątały się same po wpłacie, włącz to w Ustawienia → Firma.', 'fotozlecenia' ) ); ?></p>
            <?php endif; ?>
            <?php if ( ! empty( $z['pominiete'] ) ) : ?>
                <p data-fz-duble-pominiete><?php esc_html_e( 'Duble będące już w paczce druku zostają — zdecyduj ręcznie:', 'fotozlecenia' ); ?> <?php echo esc_html( self::pary( $z['pominiete'] ) ); ?>.</p>
            <?php endif; ?>
        </div>
        <script>
        (function(){
            var b = document.querySelector('[data-fz-duble-kosz]');
            if (!b) { return; }
            b.addEventListener('click', function(){
                var out = document.querySelector('[data-fz-duble-wynik]');
                var fd = new FormData();
                fd.append('action', '<?php echo esc_js( self::AKCJA ); ?>');
                fd.append('nonce', b.getAttribute('data-nonce'));
                b.disabled = true; out.textContent = '⏳';
                fetch('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', credentials: 'same-origin', body: fd })
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        out.textContent = j.success ? j.data.tekst : ((j.data && j.data.message) || 'Błąd');
                        if (j.success && !j.data.bledy) { setTimeout(function(){ location.reload(); }, 1200); } else { b.disabled = false; }
                    })
                    .catch(function(e){ b.disabled = false; out.textContent = e.message; });
            });
        })();
        </script>
        <?php
    }

    /** Ustawienia → Firma: przełącznik automatu. */
    public static function wiersz_ustawien() {
        ?>
        <tr><th><?php esc_html_e( 'Duble zamówień', 'fotozlecenia' ); ?></th>
            <td><label><input type="checkbox" name="fz_duble_auto" value="1" data-fz-duble-auto <?php checked( FotoZlecenia_Duble_Baza::wlaczone() ); ?>>
                <?php esc_html_e( 'Po wpłacie za zamówienie przenoś do kosza jego nieopłacone duble', 'fotozlecenia' ); ?></label>
                <p class="description"><?php esc_html_e( 'Dubel = zamówienie tego samego klienta (ten sam e-mail albo imię i nazwisko) z tymi samymi zdjęciami, formatami i ilościami. Do kosza idą tylko zamówienia bez wpłaty, które istniały w chwili wpłaty; opłacone, późniejsze, będące już w paczce druku i zamówienia z galerii zostają. Kosz WooCommerce da się przywrócić, klient nie dostaje wiadomości. Wyłączone: duble są tylko oznaczane na liście zamówień, z przyciskiem do ręcznego przeniesienia.', 'fotozlecenia' ); ?></p>
            </td></tr>
        <?php
    }

    public static function zapisz_ustawienie() {
        update_option( FotoZlecenia_Duble::OPCJA, isset( $_POST['fz_duble_auto'] ) ? '1' : '0' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce sprawdza handle_save.
    }
}
