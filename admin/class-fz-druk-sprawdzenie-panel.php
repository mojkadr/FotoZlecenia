<?php
/**
 * Sprawdzenie przed budowaniem paczki druku (2.16.0). „Zbuduj NOWY folder druku” i „Dodaj” najpierw pokazują,
 * dokąd pójdą pliki, ile ich jest, których brakuje w magazynie i co jest pomijane — dopiero „Buduj” kopiuje.
 * 2.19.0: zamówienia bez odbitek (same JPG, pliki RAW) i nieopłacone z galerii — jedna linia „Poza paczką” pod tabelą.
 * 2.19.1: w tej linii także zamówienia z numerem wydruku innej paczki („Dodaj” do tej samej paczki je przyjmuje).
 * 2.21.0: czekające na wpłatę można dodać do paczki na własne ryzyko — pole przy numerze i „Dodaj zaznaczone mimo braku wpłaty”.
 * Zastępuje podgląd 🗂 w wierszu zamówienia: działa także dla zamówień z galerii i niczego nie skanuje bez potrzeby
 * (spis magazynu zapamiętany bez limitu wieku; pełny skan tylko gdy pliku brakuje, a spis jest stary).
 *
 * Czysta logika: FotoZlecenia_Druk_Sprawdzenie. Budowanie: FotoZlecenia_Orders_Dashboard (ajax_build_bulk / append).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Druk_Sprawdzenie_Panel {

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_build_check', array( __CLASS__, 'ajax_sprawdz' ) );
    }

    /**
     * Spis magazynu dla paczki i plany zamówień sklepu. Budowanie woła to samo, więc po sprawdzeniu ma gotowy spis.
     *
     * @param int[] $ids
     * @return array<int, array|WP_Error>
     */
    public static function plany( FotoZlecenia_QNAP_Client $qnap, array $ids, $swiezy = false ) {
        $root = FotoZlecenia_Folder_Builder::source_root();
        $qnap->przygotuj_spis( $root, $swiezy );
        $plany = FotoZlecenia_Folder_Builder::plany_paczki( $ids, $qnap );
        if ( $swiezy || ! FotoZlecenia_Druk_Sprawdzenie::trzeba_skanowac( self::brakuje( $plany ), $qnap->wiek_spisu( $root ), FotoZlecenia_QNAP_Client::INDEX_TTL ) ) {
            return $plany;
        }
        $qnap->przygotuj_spis( $root, true );
        return FotoZlecenia_Folder_Builder::plany_paczki( $ids, $qnap );
    }

    private static function brakuje( array $plany ) {
        $ile = 0;
        foreach ( $plany as $plan ) {
            $ile += is_wp_error( $plan ) ? 0 : count( FotoZlecenia_Druk_Sprawdzenie::z_planu_sklepu( $plan )['brak'] );
        }
        return $ile;
    }

    /** Tylko odczyt: niczego nie kopiuje i nie nadaje numeru paczki. */
    public static function ajax_sprawdz() {
        if ( ! current_user_can( 'fotozlecenia_manage_orders' ) ) {
            wp_send_json_error( array( 'message' => __( 'Brak uprawnień.', 'fotozlecenia' ) ) );
        }
        check_ajax_referer( 'fotozlecenia_dashboard', 'nonce' );
        $ids = array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['order_ids'] ?? array() ) ) ) ) );
        $gal = FotoZlecenia_Lista_Galerie::ids_z_posta();
        if ( array() === $ids && array() === $gal ) {
            wp_send_json_error( array( 'message' => __( 'Nie zaznaczono zamówień.', 'fotozlecenia' ) ) );
        }
        $batch   = sanitize_text_field( wp_unslash( is_string( $_POST['batch_number'] ?? null ) ? $_POST['batch_number'] : '' ) );
        $cel     = FotoZlecenia_Galerie_Druk::print_root();
        $galeria = self::galeria( $gal, $cel, $batch, FotoZlecenia_Lista_Galerie::bez_wplaty_z_posta() );
        $sklep   = array() === $ids
            ? array( 'wiersze' => array(), 'kontekst' => $galeria['kontekst'], 'spis' => null )
            : self::sklep( $ids, ! empty( $_POST['refresh'] ), $galeria['kontekst'], $batch );
        if ( is_wp_error( $sklep ) ) {
            wp_send_json_error( array( 'message' => $sklep->get_error_message() ) );
        }
        $wiersze = array_merge( $sklep['wiersze'], $galeria['wiersze'] );
        $k       = $sklep['kontekst'];
        wp_send_json_success( array(
            'cel'          => $cel,
            'batch'        => $batch,
            'prefiks'      => '' !== $batch || ! isset( $k['client'] ) ? '' : implode( '', FotoZlecenia_Print_Batch::prefiks( $k['client'], $k['season'], $k['year'] ) ),
            'wiersze'      => $wiersze,
            'razem'        => FotoZlecenia_Druk_Sprawdzenie::razem( $wiersze ),
            'spis'         => $sklep['spis'],
            'galeria_blad' => $galeria['blad'],
        ) );
    }

    /**
     * Zamówienia sklepu i spoza sklepu: plany ze spisu magazynu.
     *
     * @return array{wiersze: list<array>, kontekst: array, spis: array}|WP_Error
     */
    private static function sklep( array $ids, $swiezy, array $zapas, $batch ) {
        $qnap = new FotoZlecenia_QNAP_Client();
        if ( ! $qnap->is_configured() ) {
            return new WP_Error( 'fotozlecenia_nas', __( 'QNAP nie jest skonfigurowany — uzupełnij host/użytkownika/hasło w Ustawienia → QNAP.', 'fotozlecenia' ) );
        }
        if ( ! $qnap->login() ) {
            return new WP_Error( 'fotozlecenia_nas', __( 'Logowanie do QNAP nieudane: ', 'fotozlecenia' ) . $qnap->last_error );
        }
        if ( function_exists( 'set_time_limit' ) ) {
            set_time_limit( 0 ); // Pełny skan magazynu trwa ponad minutę.
        }
        $root    = FotoZlecenia_Folder_Builder::source_root();
        $wiersze = array();
        $plany   = self::plany( $qnap, $ids, $swiezy );
        $numery  = FotoZlecenia_Folder_Builder::numery_wydruku( array_keys( $plany ) ); // 2.19.1: już w innej paczce.
        foreach ( $plany as $oid => $plan ) {
            $w = is_wp_error( $plan )
                ? array( 'numer' => '#' . $oid, 'gotowe' => 0, 'brak' => array(), 'pominiete' => array(), 'ostrzezenia' => array( $plan->get_error_message() ) )
                : FotoZlecenia_Druk_Sprawdzenie::z_planu_sklepu( $plan );
            $wiersze[] = FotoZlecenia_Druk_Sprawdzenie::oznacz_paczke( $w, $numery[ $oid ] ?? '', $batch );
        }
        $out = array(
            'wiersze'  => $wiersze,
            'kontekst' => FotoZlecenia_Folder_Builder::kontekst_paczki( $ids, $qnap, $zapas ),
            'spis'     => array( 'plikow' => count( $qnap->index_source_files( $root ) ), 'wiek' => $qnap->wiek_spisu( $root ) ),
        );
        $qnap->logout();
        return $out;
    }

    /**
     * Zamówienia z galerii: plan zna ścieżkę pliku, magazynu nie trzeba skanować.
     *
     * @return array{wiersze: list<array>, kontekst: array, blad: string}
     */
    private static function galeria( array $gal, $cel, $batch, array $bez_wplaty ) {
        $out = array( 'wiersze' => array(), 'kontekst' => array(), 'blad' => '' );
        if ( array() === $gal ) {
            return $out;
        }
        $zamowienia = FotoZlecenia_Galerie::zamowienia( array( 'ids' => $gal, 'status' => 'all', 'limit' => count( $gal ) ) );
        if ( is_wp_error( $zamowienia ) ) {
            $out['blad'] = $zamowienia->get_error_message();
            return $out;
        }
        $z_czesciami = FotoZlecenia_Galerie::z_czesciami( $zamowienia ); // 2.20.0: budowanie dociągnie części tej samej wpłaty — sprawdzenie pokazuje to samo.
        $zamowienia  = is_wp_error( $z_czesciami ) ? $zamowienia : $z_czesciami;
        $mapa = FotoZlecenia_Galerie_Druk::zbudowane(); // 2.19.1: już w innej paczce.
        foreach ( $zamowienia as $zam ) {
            $w                = FotoZlecenia_Druk_Sprawdzenie::z_planu_galerii( $zam, FotoZlecenia_Galerie::plan( $zam, $cel ), ! in_array( (int) $zam['id'], $gal, true ), FotoZlecenia_Galerie_Druk::idzie_do_druku( $zam, $bez_wplaty ) );
            $out['wiersze'][] = FotoZlecenia_Druk_Sprawdzenie::oznacz_paczke( $w, $mapa[ (int) $zam['id'] ] ?? '', $batch );
        }
        $oplacone        = FotoZlecenia_Galerie_Druk::do_druku( $zamowienia, $bez_wplaty ); // 2.21.0: z zatwierdzonymi bez wpłaty.
        $out['kontekst'] = array() === $oplacone ? array() : FotoZlecenia_Galerie_Druk::kontekst( $oplacone );
        return $out;
    }

    /** Skrypt paska „Zaznaczone”: sprawdzenie → „Buduj” / „Anuluj”; wynik z nazwami plików zostaje na ekranie. */
    public static function skrypt() {
        $cfg = array( 'nonce' => wp_create_nonce( 'fotozlecenia_dashboard' ), 'ajax' => admin_url( 'admin-ajax.php' ) );
        ?>
        <script>
        (function() {
            var cfg = <?php echo wp_json_encode( $cfg ); ?>;
            var el = function(id) { return document.getElementById(id); };
            var build = el('pjo-pack-build'), append = el('pjo-pack-append'), wybrany = el('pjo-append-batch'), box = el('pjo-druk-sprawdzenie');
            if (!build || !box) return;
            var stan = { w: { woo: [], galeria: [] }, batch: '', bez: [] };
            function esc(s) { return (s == null ? '' : String(s)).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
            function wybor() {
                var out = { woo: [], galeria: [] };
                document.querySelectorAll('.pjo-pack-cb:checked').forEach(function(c) {
                    var g = c.getAttribute('data-galeria');
                    if (g) { out.galeria.push(g); } else if (c.value) { out.woo.push(c.value); }
                });
                return out;
            }
            function post(akcja, dodatki) {
                var fd = new FormData();
                fd.append('action', akcja);
                fd.append('nonce', cfg.nonce);
                stan.w.woo.forEach(function(id) { fd.append('order_ids[]', id); });
                stan.w.galeria.forEach(function(id) { fd.append('galeria_ids[]', id); });
                stan.bez.forEach(function(id) { fd.append('bez_wplaty[]', id); }); // 2.21.0: zatwierdzone do druku bez wpłaty.
                Object.keys(dodatki).forEach(function(k) { fd.append(k, dodatki[k]); });
                return fetch(cfg.ajax, { method:'POST', credentials:'same-origin', body:fd }).then(function(r) { return r.json(); });
            }
            function pokaz(nazwa, html) { box.setAttribute('data-fz-druk-stan', nazwa); box.innerHTML = html; box.style.display = 'block'; }
            function zajety() { var s = box.getAttribute('data-fz-druk-stan'); return 'sprawdzam' === s || 'buduje' === s; }
            function blad(msg) { pokaz('blad', '<span class="pjo-st-error">❌ ' + esc(msg) + '</span> <button type="button" class="button button-small" data-fz-druk="anuluj">Zamknij</button>'); }
            function lista(pozycje) { return (pozycje || []).map(function(p) { return '<div>' + esc(p) + '</div>'; }).join(''); }
            function wiek(s) { return s < 3600 ? Math.round(s / 60) + ' min' : (s < 172800 ? Math.round(s / 3600) + ' godz.' : Math.round(s / 86400) + ' dni'); }
            function wiersz(w) {
                return '<tr data-fz-druk-wiersz="' + esc(w.numer) + '" data-gotowe="' + w.gotowe + '" data-brak="' + w.brak.length + '"><td><strong>' + esc(w.numer) + '</strong></td>'
                    + '<td class="pjo-st-ok">' + w.gotowe + '</td><td class="pjo-st-missing">' + lista(w.brak) + '</td>'
                    + '<td class="pjo-st-skip">' + lista(w.pominiete) + '</td><td>' + lista(w.ostrzezenia) + '</td></tr>';
            }
            // 2.19.0: zamówienia bez odbitek (same JPG, pliki RAW) i nieopłacone z galerii nie wchodzą do paczki — jedna linia pod tabelą.
            // 2.19.1: także zamówienia z numerem wydruku innej paczki (przy numerze — która paczka).
            var POZA = { 'bez odbitek': 'bez odbitek — same JPG lub pliki RAW, do drukarni nie idą', 'nieopłacone': 'nieopłacone', 'już w paczce': 'już w paczce — nie drukujemy drugi raz' };
            // 2.21.0: czekające na wpłatę można dodać do paczki na własne ryzyko — pole przy numerze i przycisk; serwer sprawdza od nowa.
            var ZGODA = '<div data-fz-druk-zgoda style="margin:6px 0;">Przelew jeszcze nie doszedł, a druk nie może czekać? Zaznacz nieopłacone przy numerach wyżej i <button type="button" class="button button-small" data-fz-druk="bez-wplaty">Dodaj zaznaczone mimo braku wpłaty</button> <span class="pjo-st-error" data-fz-druk-zgoda-uwaga></span></div>';
            function poza(wiersze) {
                var grupy = {};
                wiersze.forEach(function(w) { (grupy[w.poza] = grupy[w.poza] || []).push(w); });
                return '<div class="pjo-druk-poza" data-fz-druk-poza style="margin:6px 0;color:#646970;">Poza paczką (' + wiersze.length + '): '
                    + Object.keys(grupy).map(function(k) {
                        return '<span data-fz-druk-poza-powod="' + esc(k) + '">' + esc(POZA[k] || k) + ': ' + grupy[k].map(function(w) {
                            var numer = '<strong data-fz-druk-poza-numer>' + esc(w.numer) + '</strong>' + (w.paczka ? ' (🖨 <span data-fz-druk-poza-paczka>' + esc(w.paczka) + '</span>)' : '');
                            return w.galeria ? '<label style="white-space:nowrap;"><input type="checkbox" data-fz-druk-bez-wplaty value="' + parseInt(w.galeria, 10) + '"> ' + numer + '</label>' : numer;
                        }).join(', ') + '</span>';
                    }).join(' · ') + '</div>' + (wiersze.some(function(w) { return w.galeria; }) ? ZGODA : '');
            }
            function sprawdzone(d) {
                var cel = d.cel + '/' + (d.batch ? d.batch : (d.prefiks ? d.prefiks + '…' : '{nowy numer}'));
                var wPaczce = d.wiersze.filter(function(w) { return !w.poza; });
                var pozaPaczka = d.wiersze.filter(function(w) { return !!w.poza; });
                var html = '<h4 style="margin:0 0 6px;">🗂 Sprawdzenie paczki druku — nic jeszcze nie zostało zbudowane</h4>';
                html += '<div class="pjo-build-meta">' + (d.batch ? 'Dopisanie do folderu' : 'Nowy folder') + ': <code data-fz-druk-cel>' + esc(cel) + '</code>';
                if (d.spis) html += ' · spis magazynu: ' + d.spis.plikow + ' plików' + (d.spis.wiek == null ? '' : ', sprzed ' + wiek(d.spis.wiek));
                html += '</div>';
                if (d.galeria_blad) html += '<div class="pjo-warn">⚠ Zamówienia z galerii: ' + esc(d.galeria_blad) + '</div>';
                if (wPaczce.length) html += '<table class="pjo-build-table"><thead><tr><th>Zamówienie</th><th>Plików do druku</th><th>Brak w magazynie</th><th>Pominięte</th><th>Uwagi</th></tr></thead><tbody>' + wPaczce.map(wiersz).join('') + '</tbody></table>';
                else html += '<div class="pjo-warn" data-fz-druk-pusto>Wśród zaznaczonych nie ma opłaconych zamówień z odbitkami, których nie ma jeszcze w paczce — nie ma czego drukować.</div>';
                if (pozaPaczka.length) html += poza(pozaPaczka);
                var bezWplaty = wPaczce.filter(function(w) { return w.bez_wplaty; });
                if (bezWplaty.length) html += '<div class="pjo-warn" data-fz-druk-bez-wplaty-w-paczce="' + bezWplaty.length + '">⚠ Bez wpłaty w tej paczce: ' + bezWplaty.map(function(w) { return esc(w.numer); }).join(', ') + ' — drukujesz na własne ryzyko. Wpłatę potwierdzisz potem jak zwykle; drugi raz do druku nie pójdą.</div>';
                html += '<div class="pjo-build-actions" style="flex-wrap:wrap;">';
                if (d.razem.gotowe > 0) html += '<button type="button" class="button button-primary" data-fz-druk="buduj">' + (d.batch ? '➕ Dopisz' : '🗂 Buduj') + ' (' + d.razem.gotowe + ' plik.)</button>';
                html += '<button type="button" class="button" data-fz-druk="anuluj">Anuluj</button>';
                if (d.spis) html += '<button type="button" class="button" data-fz-druk="odswiez" title="Pełny skan magazynu — po dodaniu nowych sesji; trwa ponad minutę">🔄 Odśwież spis magazynu</button>';
                html += '<span>Do druku: <strong class="pjo-st-ok" data-fz-druk-gotowe>' + d.razem.gotowe + '</strong> · brak: <strong class="pjo-st-missing" data-fz-druk-brak>' + d.razem.brak + '</strong> · pominięte: <strong>' + d.razem.pominiete + '</strong></span></div>';
                pokaz('sprawdzone', html);
            }
            function zbudowane(d) {
                var html = '✅ Wydruk <strong data-fz-druk-numer>' + esc(d.batch_number) + '</strong> — ' + d.orders + ' zam., skopiowano <strong data-fz-druk-skopiowane>' + d.copied + '</strong> do <code>' + esc(d.base_path) + '</code>';
                if (!d.errors) {
                    pokaz('zbudowane', html + ' — odświeżam…');
                    setTimeout(function() { location.reload(); }, 1600);
                    return;
                }
                html += '<div class="pjo-st-error" style="margin-top:6px;">Nie weszło do paczki (' + d.errors + '):</div><div data-fz-druk-bledy>' + lista(d.bledy_lista) + (d.galeria_blad ? '<div>' + esc('Galerie: ' + d.galeria_blad) + '</div>' : '') + '</div>';
                html += '<div class="pjo-build-actions"><button type="button" class="button" data-fz-druk="lista">Odśwież listę zamówień</button></div>';
                pokaz('zbudowane', html);
            }
            function odpowiedz(j, dalej) {
                if (!j.success) { blad(j.data && j.data.message ? j.data.message : 'Błąd'); return; }
                dalej(j.data);
            }
            function sprawdz(odswiez) {
                pokaz('sprawdzam', odswiez ? '⏳ Skanuję magazyn od nowa — to trwa ponad minutę…' : '⏳ Sprawdzam pliki do druku… (gdy spis magazynu jest stary, a pliku w nim nie ma, skan trwa ponad minutę)');
                post('fotozlecenia_build_check', { batch_number: stan.batch, refresh: odswiez ? '1' : '' })
                    .then(function(j) { odpowiedz(j, sprawdzone); }).catch(function(e) { blad(e.message); });
            }
            function buduj() {
                pokaz('buduje', '⏳ ' + (stan.batch ? 'Dopisuję do ' + esc(stan.batch) : 'Buduję folder druku') + '…');
                post(stan.batch ? 'fotozlecenia_build_append' : 'fotozlecenia_build_bulk', stan.batch ? { batch_number: stan.batch } : {})
                    .then(function(j) { odpowiedz(j, zbudowane); }).catch(function(e) { blad(e.message); });
            }
            function start(batch) {
                if (zajety()) return;
                var w = wybor();
                if (w.woo.length + w.galeria.length < 1) { blad('Najpierw zaznacz zamówienia.'); return; }
                stan = { w: w, batch: batch, bez: [] };
                sprawdz(false);
            }
            build.addEventListener('click', function() { start(''); });
            if (append) append.addEventListener('click', function() {
                var batch = wybrany ? wybrany.value : '';
                if (!batch) { if (!zajety()) blad('Wybierz istniejący folder wydruku z listy.'); return; }
                start(batch);
            });
            box.addEventListener('click', function(e) {
                var b = e.target.closest ? e.target.closest('[data-fz-druk]') : null;
                if (!b || zajety()) return;
                var co = b.getAttribute('data-fz-druk');
                if ('buduj' === co) { buduj(); return; }
                if ('odswiez' === co) { sprawdz(true); return; }
                if ('lista' === co) { location.reload(); return; }
                if ('bez-wplaty' === co) {
                    var zgody = Array.prototype.map.call(box.querySelectorAll('[data-fz-druk-bez-wplaty]:checked'), function(c) { return c.value; });
                    var uwaga = box.querySelector('[data-fz-druk-zgoda-uwaga]');
                    if (!zgody.length) { if (uwaga) uwaga.textContent = 'Najpierw zaznacz przy numerach, które zamówienia dodać.'; return; }
                    stan.bez = stan.bez.concat(zgody);
                    sprawdz(false);
                    return;
                }
                pokaz('anulowane', 'Anulowano — nic nie zostało zbudowane.');
            });
        })();
        </script>
        <?php
    }
}
