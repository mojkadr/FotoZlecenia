<?php
/**
 * Zamówienie spoza sklepu — przycisk, okno i skrypt na liście „Zamówienia” (2.15.0). Rodzaj zamówienia zmienia pola:
 * prywatne nie ma kwoty, RAW wymaga adresu e-mail i wybiera pliki RAW zamiast zdjęć z formatem i ilością.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zamowienie_Reczne_Widok {

    /** Przycisk i okno (ukryte do kliknięcia). */
    public static function okno() {
        $raw_powod = FotoZlecenia_Zamowienie_Reczne_Panel::raw_niedostepny();
        ?>
        <div style="margin:8px 0;">
            <button type="button" class="button" id="pjo-add-manual">➕ <?php esc_html_e( 'Dodaj zamówienie spoza sklepu', 'fotozlecenia' ); ?></button>
            <span class="description" style="font-size:11px;margin-left:6px;"><?php esc_html_e( 'Telefon / mail / osobiście, zamówienie prywatne albo pliki RAW — trafia na listę jak każde inne.', 'fotozlecenia' ); ?></span>
        </div>
        <div id="pjo-manual-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100001;align-items:center;justify-content:center;">
            <div style="background:#fff;border-radius:6px;padding:20px 24px;width:640px;max-width:94vw;max-height:92vh;overflow:auto;box-shadow:0 8px 40px rgba(0,0,0,.35);">
                <h2 style="margin:0 0 12px;" id="pjo-m-tytul">➕ <?php esc_html_e( 'Zamówienie spoza sklepu', 'fotozlecenia' ); ?></h2>
                <fieldset style="margin:0 0 10px;line-height:1.9;">
                    <legend style="font-weight:600;"><?php esc_html_e( 'Rodzaj', 'fotozlecenia' ); ?></legend>
                    <label><input type="radio" name="pjo-m-rodzaj" value="zwykle" checked> <?php esc_html_e( 'Odbitki — zwykłe zamówienie z kwotą', 'fotozlecenia' ); ?></label><br>
                    <label><input type="radio" name="pjo-m-rodzaj" value="prywatne"> <?php esc_html_e( 'Prywatne (rodzina, znajomi) — bez kwoty, poza raportem księgowym', 'fotozlecenia' ); ?></label><br>
                    <label><input type="radio" name="pjo-m-rodzaj" value="raw"<?php disabled( '' !== $raw_powod ); ?>> <?php esc_html_e( 'Pliki RAW — klient dostaje link do pobrania (FotoDostęp)', 'fotozlecenia' ); ?></label>
                    <?php if ( '' !== $raw_powod ) : ?>
                        <br><small class="description" data-fz-raw-powod><?php echo esc_html( $raw_powod ); ?></small>
                    <?php endif; ?>
                </fieldset>
                <p style="margin:4px 0;"><label><strong><?php esc_html_e( 'Imię i nazwisko *', 'fotozlecenia' ); ?></strong><br>
                    <input type="text" id="pjo-m-name" style="width:100%;"></label></p>
                <div style="display:flex;gap:10px;">
                    <p style="margin:4px 0;flex:1;"><label><span id="pjo-m-email-label"><?php esc_html_e( 'Email', 'fotozlecenia' ); ?></span><br>
                        <input type="email" id="pjo-m-email" style="width:100%;"></label></p>
                    <p style="margin:4px 0;flex:1;"><label><?php esc_html_e( 'Telefon', 'fotozlecenia' ); ?><br>
                        <input type="text" id="pjo-m-phone" style="width:100%;"></label></p>
                    <p style="margin:4px 0;" id="pjo-m-amount-box"><label><?php esc_html_e( 'Kwota (zł)', 'fotozlecenia' ); ?><br>
                        <input type="text" id="pjo-m-amount" placeholder="0" style="width:90px;"></label></p>
                </div>
                <div style="margin:8px 0 4px;">
                    <strong id="pjo-m-pliki-tytul"></strong>
                    <span class="description" style="font-size:11px;" id="pjo-m-pliki-opis"></span>
                    <div style="border:1px solid #c3c4c7;border-radius:4px;margin-top:4px;">
                        <div id="pjo-m-crumb" style="padding:6px 10px;background:#f6f7f7;font-size:12px;border-bottom:1px solid #e0e0e0;"></div>
                        <div id="pjo-m-list" style="max-height:200px;overflow:auto;padding:4px 10px;font-size:12px;line-height:1.9;">⏳…</div>
                    </div>
                    <div id="pjo-m-selected" style="margin-top:8px;"></div>
                </div>
                <p style="margin:4px 0;"><label><?php esc_html_e( 'Uwagi', 'fotozlecenia' ); ?><br>
                    <textarea id="pjo-m-note" rows="2" style="width:100%;"></textarea></label></p>
                <p style="margin:8px 0 0;display:none;" id="pjo-m-wyslij-box"><label><input type="checkbox" id="pjo-m-wyslij" checked> <?php esc_html_e( 'Od razu nadaj dostęp i wyślij klientowi maila z linkiem do plików', 'fotozlecenia' ); ?></label>
                    <br><small class="description"><?php esc_html_e( 'Bez zaznaczenia zamówienie tylko trafi na listę — dostęp nadasz później przyciskiem 🔓.', 'fotozlecenia' ); ?></small></p>
                <p style="margin:14px 0 0;display:flex;gap:10px;align-items:center;">
                    <button type="button" class="button button-primary" id="pjo-m-save"><?php esc_html_e( 'Dodaj zamówienie', 'fotozlecenia' ); ?></button>
                    <button type="button" class="button" id="pjo-m-cancel"><?php esc_html_e( 'Zamknij', 'fotozlecenia' ); ?></button>
                    <span id="pjo-m-result" style="font-size:12px;"></span>
                </p>
            </div>
        </div>
        <?php
    }

    /** Skrypt okna — osobny od skryptu listy (własny nonce, adres i kodowanie HTML). */
    public static function skrypt() {
        $cfg = array(
            'nonce'   => wp_create_nonce( 'fotozlecenia_dashboard' ),
            'ajax'    => admin_url( 'admin-ajax.php' ),
            'formaty' => array_values( FotoZlecenia_Folder_Builder::known_formats() ),
            'wydanie' => FotoZlecenia_Zamowienie_Reczne::ZNACZKI_WYDANIA,
        );
        ?>
        <script>
        (function() {
            var cfg = <?php echo wp_json_encode( $cfg ); ?>;
            var modal = document.getElementById('pjo-manual-modal'), btn = document.getElementById('pjo-add-manual');
            if (!modal || !btn) return;
            var el = function(id) { return document.getElementById(id); };
            var save = el('pjo-m-save'), res = el('pjo-m-result'), crumb = el('pjo-m-crumb'), list = el('pjo-m-list'), selBox = el('pjo-m-selected');
            var root = '', path = '', files = [], sel = [], created = false, kolejne = 0;
            // 2.16.0: to samo okno poprawia zamówienie — `edytowane` = jego numer (0 = nowe), `stan` = odcisk wczytanych danych.
            var edytowane = 0, stan = '', radia = modal.querySelectorAll('input[name="pjo-m-rodzaj"]'), rawZablokowany = modal.querySelector('input[name="pjo-m-rodzaj"][value="raw"]').disabled;
            function esc(s) { return (s == null ? '' : String(s)).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
            function rodzaj() { var r = modal.querySelector('input[name="pjo-m-rodzaj"]:checked'); return r ? r.value : 'zwykle'; }
            function blad(msg) { res.innerHTML = '<span class="pjo-st-error">❌ ' + esc(msg) + '</span>'; }
            function post(dane) {
                var fd = new FormData();
                fd.append('nonce', cfg.nonce);
                Object.keys(dane).forEach(function(k) { fd.append(k, dane[k]); });
                return fetch(cfg.ajax, { method:'POST', credentials:'same-origin', body:fd }).then(function(r){ return r.json(); });
            }
            function komunikat(j) { return j && j.data && j.data.message ? j.data.message : 'Błąd'; }

            // 2.15.1: znaczek „nadaję dostęp” przy zamówieniu odpytuje serwer co 5 s, aż pokaże wynik (najdłużej 20 minut).
            var sledzenie = false;
            // 2.21.0: po udanym nadaniu serwer daje gotowy napis (kiedy wyszedł mail) — ten sam, który lista pokaże po przeładowaniu.
            function pokazWydanie(slot, s) {
                slot.innerHTML = cfg.wydanie[s.stan] ? '<span class="fz-wydanie" data-fz-wydanie="' + esc(s.stan) + '"' + (s.mail ? ' data-fz-mail="' + esc(s.mail) + '"' : '') + ' title="' + esc(s.opis) + '">' + esc(s.tekst || cfg.wydanie[s.stan]) + '</span>' : '';
            }
            function sledzWydania() {
                if (sledzenie) return;
                sledzenie = true;
                var ile = 0;
                (function pytaj() {
                    var w = Array.prototype.slice.call(document.querySelectorAll('.fz-wydanie-slot > [data-fz-wydanie="w_toku"]'));
                    if (!w.length || ++ile > 240) { sledzenie = false; return; }
                    post({ action:'fotozlecenia_wydanie_stan', ids:w.map(function(e) { return e.parentNode.getAttribute('data-order'); }).join(',') }).then(function(j) {
                        w.forEach(function(e) {
                            var s = j.success && j.data.stany[e.parentNode.getAttribute('data-order')];
                            if (s && s.stan !== 'w_toku') pokazWydanie(e.parentNode, s);
                        });
                    }).catch(function() { /* chwilowy błąd sieci albo wygasła sesja — następne pytanie za 5 s */ }).then(function() { setTimeout(pytaj, 5000); });
                })();
            }
            window.fzWydanieWToku = function(orderId, opis) {
                var slot = document.querySelector('.fz-wydanie-slot[data-order="' + parseInt(orderId, 10) + '"]');
                if (slot) { pokazWydanie(slot, { stan:'w_toku', opis:opis }); sledzWydania(); }
            };
            sledzWydania();

            function ustawRodzaj() {
                var r = rodzaj(), raw = r === 'raw';
                el('pjo-m-amount-box').style.display = r === 'prywatne' ? 'none' : '';
                el('pjo-m-email-label').textContent = raw ? 'Email *' : 'Email';
                el('pjo-m-wyslij-box').style.display = raw && !edytowane ? '' : 'none';
                el('pjo-m-pliki-tytul').textContent = raw ? 'Pliki RAW z NAS-a' : 'Zdjęcia z magazynu (QNAP)';
                el('pjo-m-pliki-opis').textContent = raw ? '— wejdź w folder sesji i dodaj pliki; klient dostanie je jednym linkiem.' : '— wejdź w folder sesji i dodaj zdjęcia; format i ilość ustawisz niżej.';
                modal.setAttribute('data-fz-rodzaj', r);
            }
            function renderCrumb() {
                var html = '<a href="#" data-path="' + esc(root) + '">🏠 ' + (rodzaj() === 'raw' ? 'Folder RAW' : 'Magazyn') + '</a>', acc = root;
                (path.length > root.length ? path.substring(root.length + 1).split('/') : []).forEach(function(seg) {
                    acc += '/' + seg;
                    html += ' / <a href="#" data-path="' + esc(acc) + '">' + esc(seg) + '</a>';
                });
                crumb.innerHTML = html;
            }
            function browse(p) {
                var moje = ++kolejne; // Odpowiedź na starsze zapytanie (np. sprzed zmiany rodzaju) nie nadpisuje nowszej listy.
                list.innerHTML = '⏳ Listuję…';
                list.setAttribute('data-fz-stan', 'czeka');
                post({ action:'fotozlecenia_manual_browse', path:p || '', rodzaj:rodzaj() }).then(function(j) {
                    if (moje !== kolejne) return;
                    list.setAttribute('data-fz-stan', 'gotowa');
                    if (!j.success) { list.innerHTML = '<span class="pjo-st-error">❌ ' + esc(komunikat(j)) + '</span>'; return; }
                    root = j.data.root; path = j.data.path; files = j.data.files || [];
                    renderCrumb();
                    var raw = rodzaj() === 'raw', html = '';
                    if (raw && files.length) html += '<div><button type="button" class="button button-small" id="pjo-m-add-all">➕ Dodaj wszystkie z folderu (' + files.length + ')</button></div>';
                    (j.data.folders || []).forEach(function(f) { html += '<div><a href="#" class="pjo-m-dir" data-path="' + esc(path + '/' + f) + '">📁 ' + esc(f) + '</a></div>'; });
                    files.forEach(function(f) { html += '<div>' + (raw ? '📷 ' : '🖼 ') + esc(f) + ' <button type="button" class="button button-small pjo-m-add" data-file="' + esc(f) + '" style="margin-left:6px;padding:0 6px;">➕ Dodaj</button></div>'; });
                    list.innerHTML = html || '<em>' + (raw ? 'Brak podfolderów i plików RAW w tym folderze.' : 'Pusty folder (brak podfolderów i zdjęć).') + '</em>';
                }).catch(function(e) {
                    if (moje !== kolejne) return;
                    list.setAttribute('data-fz-stan', 'gotowa');
                    list.innerHTML = '<span class="pjo-st-error">❌ ' + esc(e.message) + '</span>';
                });
            }
            function dodaj(file) {
                var raw = rodzaj() === 'raw';
                if (raw && sel.some(function(s) { return s.file === file && s.dir === path; })) return;
                sel.push(raw ? { file:file, dir:path } : { file:file, dir:path, format:cfg.formaty[0] || '15x23', qty:1 });
            }
            function renderSel() {
                if (!sel.length) { selBox.innerHTML = ''; return; }
                var raw = rodzaj() === 'raw', td = '<td style="padding:2px 4px;">';
                var html = '<table style="width:100%;border-collapse:collapse;font-size:12px;"><tr><th style="text-align:left;padding:2px 4px;">' + (raw ? 'Plik RAW' : 'Zdjęcie') + ' (' + sel.length + ')</th>'
                    + (raw ? '' : '<th style="text-align:left;padding:2px 4px;width:110px;">Format</th><th style="text-align:left;padding:2px 4px;width:70px;">Ilość</th>') + '<th style="width:30px;"></th></tr>';
                sel.forEach(function(s, i) {
                    html += '<tr style="border-top:1px solid #eee;"><td style="padding:2px 4px;" title="' + esc(s.dir) + '">' + (raw ? '📷 ' : '🖼 ') + esc(s.file) + '</td>';
                    if (!raw) {
                        html += td + '<select class="pjo-m-fmt" data-i="' + i + '">';
                        // Format, którego nie ma już w ustawieniach, zostaje przy pozycji, która go ma.
                        (cfg.formaty.indexOf(s.format) < 0 ? cfg.formaty.concat([s.format]) : cfg.formaty).forEach(function(f) { html += '<option value="' + esc(f) + '"' + (f === s.format ? ' selected' : '') + '>' + esc(f) + '</option>'; });
                        html += '</select></td>' + td + '<input type="number" class="pjo-m-qty" data-i="' + i + '" value="' + s.qty + '" min="1" max="999" style="width:60px;"></td>';
                    }
                    html += td + '<button type="button" class="button-link pjo-m-del" data-i="' + i + '" title="Usuń" style="color:#c92a2a;text-decoration:none;">✕</button></td></tr>';
                });
                selBox.innerHTML = html + '</table>';
            }
            function nadajDostep(orderId, opis) {
                res.textContent = '✅ ' + opis + ' ⏳ Zlecam nadanie dostępu…';
                post({ action:'fotozlecenia_regrant_access', order_id:orderId }).then(function(j) {
                    if (!j.success) { blad(opis + ' Dostęp NIE został nadany: ' + komunikat(j) + ' — zamówienie jest na liście, po poprawce użyj 🔓.'); return; }
                    res.innerHTML = '✅ ' + esc(opis + ' ' + komunikat(j)) + ' — odświeżam…';
                    setTimeout(function(){ location.reload(); }, 2500);
                }).catch(function(e) { blad(opis + ' Nie wiadomo, czy dostęp został nadany (' + e.message + ') — sprawdź zamówienie na liście.'); });
            }

            crumb.addEventListener('click', function(e) {
                var a = e.target.closest('a[data-path]');
                if (a) { e.preventDefault(); browse(a.getAttribute('data-path')); }
            });
            list.addEventListener('click', function(e) {
                var dir = e.target.closest('.pjo-m-dir'), add = e.target.closest('.pjo-m-add');
                if (dir) { e.preventDefault(); browse(dir.getAttribute('data-path')); return; }
                if (add) dodaj(add.getAttribute('data-file'));
                if (e.target.id === 'pjo-m-add-all') files.forEach(dodaj);
                if (add || e.target.id === 'pjo-m-add-all') renderSel();
            });
            selBox.addEventListener('click', function(e) {
                var del = e.target.closest('.pjo-m-del');
                if (del) { sel.splice(parseInt(del.getAttribute('data-i'), 10), 1); renderSel(); }
            });
            selBox.addEventListener('change', function(e) {
                var s = sel[parseInt(e.target.getAttribute('data-i') || '-1', 10)];
                if (!s) return;
                if (e.target.classList.contains('pjo-m-fmt')) s.format = e.target.value;
                if (e.target.classList.contains('pjo-m-qty')) s.qty = Math.max(1, Math.min(999, parseInt(e.target.value, 10) || 1));
            });
            modal.querySelectorAll('input[name="pjo-m-rodzaj"]').forEach(function(r) {
                r.addEventListener('change', function() {
                    var bylRaw = sel.length > 0 && !('format' in sel[0]);
                    if (bylRaw !== (rodzaj() === 'raw')) sel = []; // Zdjęcia i pliki RAW to różne listy.
                    ustawRodzaj(); renderSel(); browse('');
                });
            });
            function zamknij() { if (created) { location.reload(); return; } modal.style.display = 'none'; res.textContent = ''; }
            function tryb(id, d) {
                d = d || { rodzaj:'zwykle', klient:'', email:'', telefon:'', kwota:'', uwagi:'', pozycje:[], stan:'' };
                edytowane = id; stan = d.stan; sel = d.pozycje;
                el('pjo-m-tytul').textContent = id ? '✏️ Zamówienie #' + id + ' — poprawka' : '➕ Zamówienie spoza sklepu';
                save.textContent = id ? 'Zapisz zmiany' : 'Dodaj zamówienie';
                radia.forEach(function(r) {
                    r.checked = r.value === d.rodzaj;
                    r.disabled = id ? (r.value === 'raw') !== (d.rodzaj === 'raw') : (r.value === 'raw' && rawZablokowany); // RAW zostaje RAW, odbitki odbitkami.
                });
                el('pjo-m-name').value = d.klient; el('pjo-m-email').value = d.email; el('pjo-m-phone').value = d.telefon;
                el('pjo-m-amount').value = d.kwota; el('pjo-m-note').value = d.uwagi;
                modal.setAttribute('data-fz-edytowane', id || '');
                save.disabled = false; res.textContent = '';
                ustawRodzaj(); renderSel(); browse('');
            }
            // Klucz jednorazowy „Dodaj” i „Zapisz zmiany”: jeden na wczytanie strony (po udanym zapisie lista i tak się
            // odświeża). Przeglądarka potrafi wysłać to samo żądanie drugi raz — serwer oddaje wtedy wynik pierwszego
            // (te same dane; poprawione dane z tego samego okna są dla serwera nową operacją).
            function klucz() {
                var k = modal.getAttribute('data-fz-klucz');
                if (!k) {
                    k = Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(16)), function(b) { return ('0' + b.toString(16)).slice(-2); }).join('');
                    modal.setAttribute('data-fz-klucz', k);
                }
                return k;
            }
            function zapiszZmiany(dane) {
                dane.action = 'fotozlecenia_manual_zapisz'; dane.order_id = edytowane; dane.stan = stan; dane.klucz = klucz();
                post(dane).then(function(j) {
                    if (!j.success) { save.disabled = false; blad(komunikat(j)); return; }
                    created = true; // Zapisane — zamknięcie okna odświeża listę.
                    if (j.data.uwaga) { res.innerHTML = '✅ ' + esc(j.data.message) + '<br><strong data-fz-uwaga>⚠ ' + esc(j.data.uwaga) + '</strong>'; return; }
                    res.innerHTML = '✅ ' + esc(j.data.message) + ' — odświeżam…';
                    setTimeout(function(){ location.reload(); }, 900);
                }).catch(function(e) { save.disabled = false; blad(e.message); });
            }
            btn.addEventListener('click', function() {
                modal.style.display = 'flex';
                if (edytowane) tryb(0); else if (!root) { ustawRodzaj(); browse(''); }
                el('pjo-m-name').focus();
            });
            document.addEventListener('click', function(e) {
                var b = e.target.closest('[data-fz-edytuj]'), id = b ? parseInt(b.getAttribute('data-fz-edytuj'), 10) : 0;
                if (!id || created) return;
                e.preventDefault();
                modal.style.display = 'flex'; save.disabled = true; res.textContent = '⏳ Wczytuję zamówienie #' + id + '…';
                post({ action:'fotozlecenia_manual_dane', order_id:id }).then(function(j) {
                    tryb(j.success ? id : 0, j.success ? j.data : null); // Bez danych okno wraca do pustego „Dodaj”, z powodem niżej.
                    if (!j.success) blad(komunikat(j));
                }).catch(function(e) { tryb(0); blad(e.message); });
            });
            el('pjo-m-cancel').addEventListener('click', zamknij);
            modal.addEventListener('click', function(e) { if (e.target === modal) zamknij(); });
            save.addEventListener('click', function() {
                var r = rodzaj(), name = el('pjo-m-name').value.trim(), email = el('pjo-m-email').value.trim();
                if (!name) { blad('Podaj imię i nazwisko.'); return; }
                if (r === 'raw' && !email) { blad('Podaj adres e-mail klienta — na ten adres idzie link do plików.'); return; }
                if (r === 'raw' && !sel.length) { blad('Wybierz przynajmniej jeden plik RAW.'); return; }
                save.disabled = true; res.textContent = edytowane ? '⏳ Zapisuję…' : '⏳ Dodaję…';
                var dane = { rodzaj:r, client_name:name, client_email:email, client_phone:el('pjo-m-phone').value.trim(),
                    amount:r === 'prywatne' ? '' : el('pjo-m-amount').value.trim(), items:JSON.stringify(sel), note:el('pjo-m-note').value };
                if (edytowane) { zapiszZmiany(dane); return; }
                dane.action = 'fotozlecenia_add_manual_order'; dane.klucz = klucz();
                post(dane).then(function(j) {
                    if (!j.success) { save.disabled = false; blad(komunikat(j)); return; }
                    created = true; // Zamówienie istnieje — przycisk zostaje wyłączony, zamknięcie okna odświeża listę.
                    if (r === 'raw' && el('pjo-m-wyslij').checked) { nadajDostep(j.data.order_id, j.data.message); return; }
                    res.innerHTML = '✅ ' + esc(j.data.message) + ' — odświeżam…';
                    setTimeout(function(){ location.reload(); }, 900);
                }).catch(function(e) { save.disabled = false; blad(e.message); });
            });
        })();
        </script>
        <?php
    }
}
