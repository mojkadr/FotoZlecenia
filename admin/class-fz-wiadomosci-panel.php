<?php
/**
 * „Wiadomości do klienta” na liście zamówień (2.7.0): panel w rozwiniętym wierszu (historia + pole + „Wyślij do klienta”),
 * przycisk ✉ w akcjach wiersza i AJAX (historia, wysyłka). Tylko dla zarządzających zamówieniami — pracownik recepcji
 * panelu nie dostaje. Logika, baza i wysyłka: includes/class-fz-wiadomosci.php.
 * 2.22.0: na komputerze panel stoi po prawej stronie rozwiniętego wiersza (najwyżej połowa szerokości), obok pozycji
 * zamówienia; nad polem treści lista szablonów (Ustawienia → „Szablony wiadomości”, includes/class-fz-szablony.php).
 * 2.22.1: dwie części wiersza zajmują tylko widoczną szerokość listy (lista bywa szersza niż ekran) i zostają na ekranie
 * po przewinięciu listy w bok, więc otwarcie okna nie przesuwa widoku; lista szablonów stoi w linii adresu, po prawej.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Wiadomosci_Panel {

    const CAP   = 'fotozlecenia_manage_orders';
    const NONCE = 'fotozlecenia_wiadomosci';

    public static function boot() {
        add_action( 'wp_ajax_fotozlecenia_wiadomosci', array( __CLASS__, 'ajax_historia' ) );
        add_action( 'wp_ajax_fotozlecenia_wyslij_wiadomosc', array( __CLASS__, 'ajax_wyslij' ) );
    }

    /** Wspólne wejście AJAX: uprawnienie, nonce, zamówienie. @return array{0: string, 1: int} */
    private static function wejscie() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_send_json_error( array( 'komunikat' => __( 'Brak uprawnień.', 'fotozlecenia' ) ), 403 );
        }
        check_ajax_referer( self::NONCE, 'nonce' );
        $cel = FotoZlecenia_Wiadomosci::cel( wp_unslash( $_POST['cel'] ?? '' ) );
        if ( null === $cel ) {
            wp_send_json_error( array( 'komunikat' => __( 'Nieznane zamówienie.', 'fotozlecenia' ) ), 400 );
        }
        return $cel;
    }

    public static function ajax_historia() {
        list( $zrodlo, $id ) = self::wejscie();
        $email = FotoZlecenia_Wiadomosci::adres( $zrodlo, $id );
        if ( is_wp_error( $email ) ) {
            wp_send_json_error( array( 'komunikat' => $email->get_error_message() ) );
        }
        $historia = FotoZlecenia_Wiadomosci::historia_html( FotoZlecenia_Wiadomosci::historia( $zrodlo, $id ) );
        if ( 'galeria' === $zrodlo ) {
            FotoZlecenia_Wiadomosci::przeczytane( $id ); // 2.12.0: otwarta historia = odpowiedzi klienta przeczytane.
        }
        wp_send_json_success( array( 'historia' => $historia, 'do' => $email ) );
    }

    /** Nad listą: zamówienia z nieprzeczytaną odpowiedzią klienta (2.12.0) — także spoza filtra dat listy. */
    public static function powiadomienie() {
        $nowe = FotoZlecenia_Wiadomosci::nowe_odpowiedzi();
        if ( array() === $nowe ) {
            return;
        }
        $numery = implode( ', ', array_map( static fn ( array $n ): string => '#' . $n['numer'], $nowe ) );
        echo '<div class="notice notice-info inline" data-fz-nowe-odpowiedzi="' . (int) array_sum( array_column( $nowe, 'ile' ) ) . '"><p>' . esc_html( sprintf( 'Nowe odpowiedzi klientów do zamówień: %s. Kliknij ✉ przy zamówieniu, żeby przeczytać.', $numery ) ) . '</p></div>';
    }

    public static function ajax_wyslij() {
        list( $zrodlo, $id ) = self::wejscie();
        $tresc = FotoZlecenia_Wiadomosci::tekst( wp_unslash( $_POST['tresc'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- czysty tekst, escapowany przy wyświetleniu.
        $wynik = FotoZlecenia_Wiadomosci::wyslij( $zrodlo, $id, $tresc, get_current_user_id() );
        if ( is_wp_error( $wynik ) ) {
            wp_send_json_error( array( 'komunikat' => $wynik->get_error_message() ) );
        }
        wp_send_json_success( $wynik + array( 'historia' => FotoZlecenia_Wiadomosci::historia_html( FotoZlecenia_Wiadomosci::historia( $zrodlo, $id ) ) ) );
    }

    /** Panel w rozwiniętym wierszu — obok pozycji (te nadpisuje ładowanie pozycji), ładuje się przy pierwszym rozwinięciu. */
    public static function panel( $zrodlo, $id ) {
        $html  = '<div class="fz-wiad" data-fz-wiad="' . esc_attr( $zrodlo . ':' . (int) $id ) . '" data-loaded="0"><h4>' . esc_html__( 'Wiadomości z klientem', 'fotozlecenia' ) . '</h4>';
        $html .= '<div data-fz-wiad-historia></div><div class="fz-wiad-nad-polem"><p class="fz-wiad-do" data-fz-wiad-do></p>' . self::wybor_szablonu( FotoZlecenia_Szablony::lista() ) . '</div>';
        $html .= '<textarea rows="5" maxlength="' . (int) FotoZlecenia_Wiadomosci::MAX . '" placeholder="' . esc_attr__( 'Treść wiadomości — pójdzie mailem na adres z zamówienia.', 'fotozlecenia' ) . '" data-fz-wiad-tresc></textarea>';
        return $html . '<p><button type="button" class="button button-primary" data-fz-wiad-wyslij>' . esc_html__( 'Wyślij do klienta', 'fotozlecenia' ) . '</button> <span data-fz-wiad-komunikat></span></p></div>';
    }

    /**
     * Lista szablonów nad polem treści (2.22.0). Wartość pozycji to numer szablonu — treści ma skrypt panelu.
     * Bez zapisanych szablonów (2.22.1): odnośnik do zakładki ustawień, żeby było widać, skąd je wziąć.
     *
     * @param list<array{nazwa: string, tresc: string}> $szablony
     */
    public static function wybor_szablonu( array $szablony ) {
        if ( array() === $szablony ) {
            return '<p class="fz-wiad-szablony" data-fz-wiad-bez-szablonow>' . esc_html__( 'Szablon:', 'fotozlecenia' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=fotozlecenia-settings&tab=szablony' ) ) . '">' . esc_html__( 'dodaj pierwszy w ustawieniach', 'fotozlecenia' ) . '</a></p>';
        }
        $html = '<p class="fz-wiad-szablony"><label>' . esc_html__( 'Szablon:', 'fotozlecenia' ) . ' <select data-fz-wiad-szablon><option value="">' . esc_html__( '— wybierz gotową treść —', 'fotozlecenia' ) . '</option>';
        foreach ( array_values( $szablony ) as $i => $szablon ) {
            $html .= '<option value="' . (int) $i . '">' . esc_html( $szablon['nazwa'] ) . '</option>';
        }
        return $html . '</select></label></p>';
    }

    /**
     * Rozwinięty wiersz w dwóch częściach (2.22.0): po lewej pozycje zamówienia z dokumentem sprzedaży, po prawej
     * wiadomości. Na komputerze stoją obok siebie — okno wiadomości od linii kolumny „Kwota” (2.22.1; bez tej kolumny
     * po połowie), na wąskim ekranie wiadomości schodzą pod pozycje.
     * Bez panelu wiadomości (pracownik recepcji) pozycje zostają na całą szerokość.
     */
    public static function obok( $lewa, $wiadomosci ) {
        return '' === $wiadomosci ? $lewa : '<div class="fz-rozwin"><div class="fz-rozwin-lewa">' . $lewa . '</div><div class="fz-rozwin-prawa">' . $wiadomosci . '</div></div>';
    }

    /**
     * Przycisk ✉ w akcjach: rozwija wiersz (`$wiersz` = `data-order` przycisku „+”) i stawia kursor w polu wiadomości.
     * `$nowe` > 0 (2.12.0): znaczek z liczbą nieprzeczytanych odpowiedzi klienta.
     */
    public static function przycisk( $wiersz, $nowe = 0 ) {
        $znaczek = (int) $nowe > 0 ? ' <span class="fz-wiad-nowe" data-fz-wiad-nowe>' . (int) $nowe . '</span>' : '';
        $tytul   = (int) $nowe > 0 ? __( 'Nowa odpowiedź klienta', 'fotozlecenia' ) : __( 'Wiadomość do klienta', 'fotozlecenia' );
        return '<button type="button" class="button button-small" data-fz-wiad-otworz="' . esc_attr( $wiersz ) . '" title="' . esc_attr( $tytul ) . '">✉' . $znaczek . '</button>';
    }

    /** Styl i skrypt panelu — raz na stronie listy, po tabeli. */
    public static function skrypt() {
        ?>
        <style>
        .fz-wiad { margin-top:12px; padding-top:10px; border-top:1px solid #dcdcde; max-width:760px; }
        .fz-wiad h4 { margin:0 0 8px; }
        .fz-wiad-lista { margin:0 0 10px; padding:0; list-style:none; }
        .fz-wiad-lista li { margin:0 0 8px; padding:8px 10px; background:#f6f7f7; border-left:3px solid #2271b1; }
        .fz-wiad-meta { font-size:12px; color:#646970; margin-bottom:2px; }
        .fz-wiad-ok { color:#007017; } .fz-wiad-blad { color:#b32d2e; font-weight:600; }
        .fz-wiad-lista li.fz-wiad-klient { background:#edfaef; border-left-color:#00a32a; }
        .fz-wiad-nowe { display:inline-block; min-width:16px; margin-left:2px; padding:0 4px; border-radius:8px; background:#d63638; color:#fff; font-size:11px; line-height:16px; text-align:center; }
        .fz-wiad-nad-polem { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:4px 16px; margin:0 0 6px; }
        .fz-wiad-nad-polem p { margin:0; }
        .fz-wiad-do { color:#646970; }
        .fz-wiad textarea { width:100%; box-sizing:border-box; }
        .fz-wiad-szablony select { max-width:100%; }
        .fz-rozwin { max-width:var(--fz-widok, none); position:sticky; left:var(--fz-lewa, 0px); }
        @media (min-width:1101px) {
            .fz-rozwin { display:grid; grid-template-columns:var(--fz-kol, minmax(0,1fr)) minmax(0,1fr); align-items:start; }
            .fz-rozwin-prawa .fz-wiad { margin-top:0; border-top:0; border-left:1px solid #dcdcde; padding:12px 24px; max-width:420px; }
        }
        </style>
        <script>
        (function () {
            var nonce = <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>;
            var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
            var szablony = <?php echo wp_json_encode( array_column( FotoZlecenia_Szablony::lista(), 'tresc' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>; // 2.22.0: treści w kolejności listy wyboru.
            // 2.22.1: lista bywa szersza niż ekran (dużo kolumn, powiększenie strony). Rozwinięty wiersz zajmuje tylko widoczną
            // szerokość listy i trzyma się jej lewej krawędzi także po przewinięciu listy w bok (✉ stoi w kolumnie akcji,
            // po prawej) — okno wiadomości nie wychodzi za ekran i przejście do niego nie przesuwa widoku.
            var tabela = (document.querySelector('.fz-rozwin') || document.body).closest('table');
            if (tabela && window.ResizeObserver) {
                // 2.22.1: okno wiadomości zaczyna się w linii kolumny „Kwota”. `--fz-kol` (jedno na listę) = odległość tej
                // kolumny od pierwszej — komórka rozwiniętego wiersza nie ma wcięcia (`.pjo-line-items-row td { padding:0 }`).
                // Liczone z nagłówka, więc wiersz rozwija się od razu na właściwym miejscu. Bez kolumny „Kwota” (recepcja) — po połowie.
                var kwota = tabela.querySelector('[data-fz-kol-kwota]'), pierwsza = tabela.querySelector('thead th');
                var wyrownaj = function () {
                    tabela.style.setProperty('--fz-kol', (kwota.getBoundingClientRect().left - pierwsza.getBoundingClientRect().left).toFixed(2) + 'px');
                };
                new ResizeObserver(function () {
                    tabela.style.setProperty('--fz-widok', tabela.parentNode.clientWidth + 'px');
                    tabela.style.setProperty('--fz-lewa', (tabela.parentNode.getBoundingClientRect().left + window.scrollX) + 'px');
                    if (kwota) { requestAnimationFrame(wyrownaj); } // Poza obsługą pomiaru — bez pętli obserwatora.
                }).observe(tabela.parentNode);
            }
            function post(dane) {
                var fd = new FormData();
                fd.append('nonce', nonce);
                Object.keys(dane).forEach(function (k) { fd.append(k, dane[k]); });
                return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
                    return r.json().catch(function () { return { success: false, data: { komunikat: 'Błąd serwera (' + r.status + ').' } }; });
                });
            }
            function zaladuj(box) {
                if (box.fzLaduje) return box.fzLaduje;
                var hist = box.querySelector('[data-fz-wiad-historia]');
                hist.textContent = '⏳ Ładuję wiadomości…';
                box.fzLaduje = post({ action: 'fotozlecenia_wiadomosci', cel: box.getAttribute('data-fz-wiad') }).then(function (j) {
                    if (!j.success) { hist.textContent = '❌ ' + ((j.data && j.data.komunikat) || 'Błąd'); box.fzLaduje = null; return; }
                    hist.innerHTML = j.data.historia;
                    box.setAttribute('data-loaded', '1');
                    var znaczek = document.querySelector('[data-fz-wiad-otworz="' + box.closest('tr').id.replace('pjo-items-', '') + '"] [data-fz-wiad-nowe]');
                    if (znaczek) znaczek.remove(); // Odpowiedzi przeczytane — serwer już je oznaczył.
                    box.setAttribute('data-fz-wiad-adres', j.data.do);
                    var bez = !j.data.do;
                    box.querySelector('[data-fz-wiad-do]').textContent = bez ? 'To zamówienie nie ma adresu e-mail klienta — napisz z poczty albo zadzwoń.' : 'Do: ' + j.data.do;
                    box.querySelector('[data-fz-wiad-tresc]').disabled = bez;
                    box.querySelector('[data-fz-wiad-wyslij]').disabled = bez;
                    var lista = box.querySelector('[data-fz-wiad-szablon]');
                    if (lista) lista.disabled = bez;
                });
                return box.fzLaduje;
            }
            function wyslij(btn) {
                var box = btn.closest('[data-fz-wiad]'), ta = box.querySelector('[data-fz-wiad-tresc]'), kom = box.querySelector('[data-fz-wiad-komunikat]');
                if (!ta.value.trim()) { kom.textContent = 'Wpisz treść wiadomości.'; ta.focus(); return; }
                if (!window.confirm('Wysłać wiadomość na adres ' + box.getAttribute('data-fz-wiad-adres') + '?')) return;
                btn.disabled = true;
                kom.textContent = '⏳ Wysyłam…';
                post({ action: 'fotozlecenia_wyslij_wiadomosc', cel: box.getAttribute('data-fz-wiad'), tresc: ta.value }).then(function (j) {
                    var d = j.data || {};
                    btn.disabled = false;
                    kom.setAttribute('data-fz-wiad-wynik', j.success ? (d.ok ? 'ok' : 'nie-wyszlo') : 'odmowa');
                    kom.textContent = (j.success && d.ok ? '✅ ' : '⚠️ ') + (d.komunikat || 'Błąd');
                    if (j.success) box.querySelector('[data-fz-wiad-historia]').innerHTML = d.historia;
                    if (j.success && d.ok) { ta.value = ''; wyczyscSzablon(box); }
                }).catch(function (e) { btn.disabled = false; kom.textContent = '❌ ' + e.message; });
            }
            function wyczyscSzablon(box) {
                var lista = box.querySelector('[data-fz-wiad-szablon]');
                if (lista) lista.value = '';
                box.fzSzablon = { numer: '', tresc: '' };
            }
            // 2.22.0: wybrany szablon wskakuje do pola treści. Własny tekst (inny niż ostatnio wstawiony szablon) zastępuje dopiero po potwierdzeniu.
            document.addEventListener('change', function (e) {
                var lista = e.target.closest ? e.target.closest('[data-fz-wiad-szablon]') : null;
                if (!lista) return;
                var box = lista.closest('[data-fz-wiad]'), ta = box.querySelector('[data-fz-wiad-tresc]'), tresc = szablony[lista.value];
                var ostatni = box.fzSzablon || { numer: '', tresc: '' };
                if (null == tresc) { box.fzSzablon = { numer: '', tresc: ostatni.tresc }; return; }
                if (ta.value.trim() && ta.value !== ostatni.tresc && !window.confirm('Zastąpić wpisaną treść szablonem?')) { lista.value = ostatni.numer; return; }
                ta.value = tresc;
                box.fzSzablon = { numer: lista.value, tresc: tresc };
                ta.focus();
            });
            document.addEventListener('click', function (e) {
                var t = e.target.closest ? e.target : null;
                var rozwin = t && t.closest('.pjo-expand-btn');
                if (rozwin) {
                    var row = document.getElementById('pjo-items-' + rozwin.getAttribute('data-order'));
                    var box = row && row.querySelector('[data-fz-wiad]');
                    if (box && 'table-row' === row.style.display) zaladuj(box);
                    return;
                }
                var otworz = t && t.closest('[data-fz-wiad-otworz]');
                if (otworz) {
                    var id = otworz.getAttribute('data-fz-wiad-otworz'), wiersz = document.getElementById('pjo-items-' + id);
                    if ('table-row' !== wiersz.style.display) document.querySelector('.pjo-expand-btn[data-order="' + id + '"]').click();
                    var b = wiersz.querySelector('[data-fz-wiad]');
                    zaladuj(b).then(function () { var ta = b.querySelector('[data-fz-wiad-tresc]'); b.scrollIntoView({ block: 'center' }); if (!ta.disabled) ta.focus(); });
                    return;
                }
                var w = t && t.closest('[data-fz-wiad-wyslij]');
                if (w) wyslij(w);
            });
        })();
        </script>
        <?php
    }
}
