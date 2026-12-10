<?php
/**
 * Ustawienia → NAS i ścieżki: wiersze folderów (2.17.0, wyniesione z `class-pjo-settings.php`).
 *
 * Z FotoPanelem (ekran „Foldery na NAS-ie”, API v17) pól tu nie ma — jest podgląd obowiązujących folderów i odsyłacz
 * do FotoPanel → Połączenie z NAS, a zapis zakładki nie rusza ścieżek. Bez FotoPanelu: magazyn zdjęć z „Przeglądaj”,
 * folder plików RAW i folder druku, jak do 2.16.0 (bez „Ścieżki folderów klientów”, której nic nie czytało).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Ustawienia_Sciezki {

    /** Ścieżki z formularza do opcji własnej; z folderami w FotoPanelu — nic (pól nie ma, dawne wartości zostają). */
    public static function z_formularza() {
        if ( FotoZlecenia_Sciezki::z_fotopanelu() ) {
            return array();
        }
        $raw = is_string( $_POST['qnap_raw_path'] ?? null ) ? wp_unslash( $_POST['qnap_raw_path'] ) : '';
        return array(
            'source_path'      => sanitize_text_field( wp_unslash( $_POST['qnap_source_path'] ?? '' ) ),
            'print_build_path' => sanitize_text_field( wp_unslash( $_POST['qnap_print_build_path'] ?? '' ) ),
            // 2.15.0: zła ścieżka („..”) = pusta = pliki RAW w magazynie zdjęć.
            'raw_path'         => FotoZlecenia_Zamowienie_Reczne::korzen( FotoZlecenia_Zamowienie_Reczne::RAW, '', $raw ),
        );
    }

    /** Wiersze tabeli ustawień: podgląd z odsyłaczem (FotoPanel) albo pola (bez FotoPanelu). */
    public static function wiersze( array $q ) {
        if ( FotoZlecenia_Sciezki::z_fotopanelu() ) {
            self::podglad();
            return;
        }
        self::pola( $q );
    }

    private static function podglad() {
        $s      = FotoZlecenia_Sciezki::odczyt();
        $adres  = admin_url( 'admin.php?page=fotopanel-nas#fp-foldery' );
        $wiersz = static function ( $klucz, $nazwa, $wartosc ) {
            return '<li>' . esc_html( $nazwa ) . ': <code data-fz-folder="' . esc_attr( $klucz ) . '">' . esc_html( $wartosc ) . '</code></li>';
        };
        ?>
        <tr><th><?php _e( 'Foldery na NAS-ie', 'fotozlecenia' ); ?></th>
            <td data-fz-foldery-fotopanel>
                <?php _e( 'Foldery ustawia się w jednym miejscu, razem z połączeniem:', 'fotozlecenia' ); ?>
                <a href="<?php echo esc_url( $adres ); ?>"><?php _e( 'FotoPanel → Połączenie z NAS → Foldery na NAS-ie', 'fotozlecenia' ); ?></a>.
                <ul style="margin:8px 0 0 18px;list-style:disc;">
                    <?php
                    echo $wiersz( 'magazyn', __( 'Folder z sesjami (tu budowniczy szuka zdjęć)', 'fotozlecenia' ), $s['magazyn'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- złożone z esc_html/esc_attr.
                    echo $wiersz( 'raw', __( 'Folder plików RAW', 'fotozlecenia' ), '' === $s['raw'] ? __( 'nie ustawiony — pliki RAW leżą w folderze z sesjami', 'fotozlecenia' ) : $s['raw'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo $wiersz( 'druk', __( 'Folder druku (tu powstają paczki)', 'fotozlecenia' ), $s['druk'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    ?>
                </ul>
            </td></tr>
        <?php
    }

    private static function pola( array $q ) {
        ?>
        <tr><th><label for="qnap_source_path"><?php _e( 'Ścieżka magazynu zdjęć', 'fotozlecenia' ); ?></label></th>
            <td><input type="text" class="regular-text" id="qnap_source_path" name="qnap_source_path" value="<?php echo esc_attr( $q['source_path'] ?? '' ); ?>" placeholder="/SESJE/Zielony i Niebieski Motylek">
                <button type="button" class="button" id="pjo-qnap-browse">📂 <?php _e( 'Przeglądaj', 'fotozlecenia' ); ?></button>
                <p class="description"><?php _e( 'Źródło — tu leżą oryginały sesji (Folder Builder szuka tu plików po nazwie produktu, rekurencyjnie po podfolderach lat/sezonów). To <strong>ścieżka File Station</strong> zaczynająca się od nazwy zasobu współdzielonego — np. dysk <code>M:\SESJE\Zielony i Niebieski Motylek</code> = <code>/SESJE/Zielony i Niebieski Motylek</code>. Bez ustawienia leci domyślne <code>/MójKadr/Sesje</code>. „Przeglądaj" pokaże, co NAS realnie widzi (klik w folder = wejdź głębiej).', 'fotozlecenia' ); ?></p>
                <div id="pjo-qnap-browse-result" style="margin-top:8px;"></div>
            </td></tr>
        <tr><th><label for="qnap_raw_path"><?php _e( 'Folder plików RAW', 'fotozlecenia' ); ?></label></th>
            <td><input type="text" class="regular-text" id="qnap_raw_path" name="qnap_raw_path" value="<?php echo esc_attr( $q['raw_path'] ?? '' ); ?>" placeholder="/MójKadr/RAW">
                <p class="description"><?php _e( 'Stąd wybiera się pliki w zamówieniu „Pliki RAW” (Zamówienia → Dodaj zamówienie spoza sklepu). Ścieżka File Station, jak wyżej. Puste = pliki RAW leżą w magazynie zdjęć.', 'fotozlecenia' ); ?></p>
            </td></tr>
        <tr><th><label for="qnap_print_build_path"><?php _e( 'Ścieżka budowania druku', 'fotozlecenia' ); ?></label></th>
            <td><input type="text" class="regular-text" id="qnap_print_build_path" name="qnap_print_build_path" value="<?php echo esc_attr( $q['print_build_path'] ?? '' ); ?>" placeholder="/MójKadr/Druk">
                <p class="description"><?php _e( 'Cel — Folder Builder tworzy tu strukturę <code>{NUMER}/{Typ}/{Rozmiar}/…</code> i kopiuje przemianowane pliki do druku.', 'fotozlecenia' ); ?></p>
            </td></tr>
        <?php
    }

    /** Przeglądarka ścieżki magazynu (tylko gdy pola są na stronie) — właściwa ścieżka File Station bez zgadywania. */
    public static function skrypt() {
        if ( FotoZlecenia_Sciezki::z_fotopanelu() ) {
            return;
        }
        ?>
        <script>
        (function(){
            var input = document.getElementById('qnap_source_path');
            var box = document.getElementById('pjo-qnap-browse-result');
            var nonce = '<?php echo esc_js( wp_create_nonce( 'fotozlecenia_qnap_test' ) ); ?>';
            var ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
            function esc(s){ return (s==null?'':String(s)).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
            function wyslij(akcja, path) {
                var fd = new FormData();
                fd.append('action', akcja);
                fd.append('nonce', nonce);
                fd.append('path', path);
                return fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body:fd }).then(function(r){ return r.json(); });
            }
            function lista(d) {
                var html = '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:8px 10px;max-width:640px;">';
                html += '<div style="margin-bottom:6px;"><strong><?php echo esc_js( __( 'Ścieżka:', 'fotozlecenia' ) ); ?></strong> <code>' + esc(d.path) + '</code> · <?php echo esc_js( __( 'plików tutaj:', 'fotozlecenia' ) ); ?> <strong>' + d.file_count + '</strong></div>';
                if (d.path !== '/') {
                    html += '<div><a href="#" class="pjo-br-up" data-path="' + esc(d.path.replace(/\/[^\/]+$/, '') || '/') + '">⬆ <?php echo esc_js( __( 'do góry', 'fotozlecenia' ) ); ?></a></div>';
                }
                if (!d.folders || !d.folders.length) {
                    html += '<div style="margin-top:4px;color:#888;"><?php echo esc_js( __( 'Brak podfolderów.', 'fotozlecenia' ) ); ?></div>';
                } else {
                    html += '<div style="margin-top:4px;"><strong><?php echo esc_js( __( 'Podfoldery (klik = wejdź):', 'fotozlecenia' ) ); ?></strong></div><div style="max-height:240px;overflow:auto;">';
                    d.folders.forEach(function(f){
                        html += '<div>📁 <a href="#" class="pjo-br-dir" data-path="' + esc((d.path === '/' ? '' : d.path) + '/' + f) + '">' + esc(f) + '</a></div>';
                    });
                    html += '</div>';
                }
                return html + '<div style="margin-top:8px;"><button type="button" class="button button-small pjo-br-use" data-path="' + esc(d.path) + '">✅ <?php echo esc_js( __( 'Użyj tej ścieżki jako magazynu', 'fotozlecenia' ) ); ?></button></div></div>';
            }
            function blad(tekst) { box.innerHTML = '<div style="color:#c92a2a;">❌ ' + esc(tekst) + '</div>'; }
            function browse(path) {
                box.innerHTML = '⏳ <?php echo esc_js( __( 'Listuję…', 'fotozlecenia' ) ); ?>';
                wyslij('fotozlecenia_browse_qnap', path)
                    .then(function(j){ if (j.success) { box.innerHTML = lista(j.data); } else { blad(j.data && j.data.message ? j.data.message : 'Błąd'); } })
                    .catch(function(e){ blad(e.message); });
            }
            // Zapis od ręki — bez szukania „Zapisz zmiany" na dole.
            function uzyj(use) {
                var p = use.getAttribute('data-path');
                input.value = p;
                input.style.background = '#dff0d8';
                use.disabled = true; use.textContent = '⏳ Zapisuję…';
                wyslij('fotozlecenia_set_source_path', p)
                    .then(function(j){
                        use.disabled = false;
                        if (!j.success) {
                            use.textContent = '✅ <?php echo esc_js( __( 'Użyj tej ścieżki jako magazynu', 'fotozlecenia' ) ); ?>';
                            alert('Błąd zapisu: ' + (j.data && j.data.message ? j.data.message : '?'));
                            return;
                        }
                        use.textContent = '✅ <?php echo esc_js( __( 'Zapisano jako magazyn', 'fotozlecenia' ) ); ?>';
                        setTimeout(function(){ input.style.background=''; }, 1500);
                    })
                    .catch(function(err){ use.disabled = false; alert(err.message); });
            }
            document.getElementById('pjo-qnap-browse').addEventListener('click', function(){ browse(input.value || '/'); });
            box.addEventListener('click', function(e){
                var dir = e.target.closest ? e.target.closest('.pjo-br-dir, .pjo-br-up') : null;
                if (dir) { e.preventDefault(); browse(dir.getAttribute('data-path')); return; }
                var use = e.target.closest ? e.target.closest('.pjo-br-use') : null;
                if (use) { e.preventDefault(); uzyj(use); }
            });
        })();
        </script>
        <?php
    }
}
