<?php
/**
 * Pasek „Zaznaczone” nad listą zamówień (2.21.1, wydzielony z kokpitu): ile zaznaczono, druk — nowy folder albo
 * dopisanie do istniejącego — grupa pakowania, anulowanie (2.25.0) i usuwanie.
 * Wyróżniony przycisk idzie za wyborem: bez folderu na liście „Zbuduj NOWY folder druku”, po wybraniu folderu
 * „Dodaj do <numer>”. Do 2.21.0 wyróżniony był zawsze „Zbuduj NOWY”, także w trakcie dopisywania do istniejącego.
 *
 * Kliknięcia: druk — FotoZlecenia_Druk_Sprawdzenie_Panel::skrypt(); licznik, grupa pakowania, anulowanie i usuwanie — skrypt
 * kokpitu (FotoZlecenia_Orders_Dashboard). Identyfikatory przycisków są wspólne z tymi skryptami.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Pasek_Zaznaczonych {

    /**
     * Pozycja listy folderów druku: „26TZ7 · 75 plik. · 14.12”. Dzień z zapisu bazy; bez czytelnej daty — bez dnia.
     *
     * @param array{number?: string, file_count?: int|string, created_at?: string} $paczka
     */
    public static function opis_paczki( array $paczka ) {
        $dzien = 1 === preg_match( '/^\d{4}-(\d{2})-(\d{2})/', (string) ( $paczka['created_at'] ?? '' ), $m ) ? ' · ' . $m[2] . '.' . $m[1] : '';
        return (string) ( $paczka['number'] ?? '' ) . ' · ' . (int) ( $paczka['file_count'] ?? 0 ) . ' plik.' . $dzien;
    }

    /**
     * Pasek ze stylami i skryptem wyróżnienia. Startuje ukryty — kokpit pokazuje go, gdy coś jest zaznaczone.
     *
     * @param list<array> $paczki ostatnie foldery druku, od najnowszego (FotoZlecenia_Print_Batch::recent)
     */
    public static function render( array $paczki ) {
        self::styl();
        ?>
        <div id="pjo-pack-bar" class="fz-pasek-zaznaczonych" style="display:none;">
            <div class="fz-pasek">
                <strong class="fz-pasek-ile"><?php esc_html_e( 'Zaznaczone:', 'fotozlecenia' ); ?> <span id="pjo-pack-count">0</span></strong>
                <div class="fz-pasek-druk" data-fz-pasek-cel="nowy">
                    <span class="fz-pasek-etykieta"><?php esc_html_e( 'Druk', 'fotozlecenia' ); ?></span>
                    <button type="button" class="button button-primary" id="pjo-pack-build">🗂 <?php esc_html_e( 'Zbuduj NOWY folder druku', 'fotozlecenia' ); ?></button>
                    <label class="fz-pasek-istniejacy"><span><?php esc_html_e( 'albo dodaj do istniejącego:', 'fotozlecenia' ); ?></span>
                        <select id="pjo-append-batch">
                            <option value=""><?php esc_html_e( '— wybierz folder —', 'fotozlecenia' ); ?></option>
                            <?php foreach ( $paczki as $paczka ) : ?>
                                <option value="<?php echo esc_attr( $paczka['number'] ); ?>"><?php echo esc_html( self::opis_paczki( $paczka ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="button" class="button" id="pjo-pack-append" data-fz-tekst="+ <?php echo esc_attr( __( 'Dodaj', 'fotozlecenia' ) ); ?>" data-fz-tekst-do="+ <?php echo esc_attr( __( 'Dodaj do %s', 'fotozlecenia' ) ); ?>">+ <?php esc_html_e( 'Dodaj', 'fotozlecenia' ); ?></button>
                </div>
                <button type="button" class="button" id="pjo-pack-link">📦 <?php esc_html_e( 'Połącz w grupę pakowania', 'fotozlecenia' ); ?></button>
                <button type="button" class="button fz-pasek-anuluj" id="pjo-anuluj" data-fz-anuluj>⊘ <?php esc_html_e( 'Anuluj zaznaczone', 'fotozlecenia' ); ?></button>
                <button type="button" class="button button-link-delete fz-pasek-usun" id="pjo-usun" data-fz-usun>🗑 <?php esc_html_e( 'Usuń zaznaczone', 'fotozlecenia' ); ?></button>
                <span id="pjo-pack-result"></span>
            </div>
        </div>
        <?php
        self::skrypt();
    }

    private static function styl() {
        ?>
        <style>
        .fz-pasek-zaznaczonych { background:#fff; border:1px solid #c3c4c7; border-left:4px solid #2271b1; padding:10px 12px; margin:10px 0; border-radius:4px; }
        .fz-pasek { display:flex; flex-wrap:wrap; align-items:center; gap:8px 14px; }
        .fz-pasek-ile { background:#f0f6fc; border:1px solid #c5d9ed; border-radius:999px; padding:4px 12px; white-space:nowrap; }
        .fz-pasek-druk { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; background:#f6f7f7; border:1px solid #dcdcde; border-radius:4px; padding:6px 10px; }
        .fz-pasek-etykieta { color:#646970; font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; }
        .fz-pasek-istniejacy { display:inline-flex; flex-wrap:wrap; align-items:center; gap:6px; color:#50575e; }
        .fz-pasek-istniejacy select { max-width:260px; }
        .fz-pasek-druk[data-fz-pasek-cel="istniejacy"] select { border-color:#2271b1; box-shadow:0 0 0 1px #2271b1; }
        .fz-pasek .fz-pasek-anuluj { margin-left:auto; } /* 2.25.0: „Anuluj” i „Usuń” razem przy prawej krawędzi. */
        .wp-core-ui .fz-pasek .button.fz-pasek-usun { color:#b32d2e; border-color:#b32d2e; background:#fff; }
        .wp-core-ui .fz-pasek .button.fz-pasek-usun:hover { background:#fcf0f1; }
        #pjo-pack-result { flex-basis:100%; font-size:12px; }
        #pjo-pack-result:empty { display:none; }
        </style>
        <?php
    }

    private static function skrypt() {
        ?>
        <script>
        (function() {
            var el = function(id) { return document.getElementById(id); };
            var build = el('pjo-pack-build'), append = el('pjo-pack-append'), wybrany = el('pjo-append-batch');
            if (!build || !append || !wybrany) return;
            function cel() {
                var batch = wybrany.value;
                build.classList.toggle('button-primary', !batch);
                append.classList.toggle('button-primary', !!batch);
                append.textContent = batch ? append.getAttribute('data-fz-tekst-do').replace('%s', batch) : append.getAttribute('data-fz-tekst');
                build.parentNode.setAttribute('data-fz-pasek-cel', batch ? 'istniejacy' : 'nowy');
            }
            wybrany.addEventListener('change', cel);
            window.addEventListener('pageshow', cel); // Po odświeżeniu przeglądarka sama przywraca wybór z listy — bez zdarzenia zmiany.
            cel();
        })();
        </script>
        <?php
    }
}
