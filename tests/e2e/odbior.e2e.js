// Odbiór odbitek (FotoWybór 0.3.6 + FotoZlecenia 2.26.0) na stagingu foto. za bramką, od ustawienia do wiadomości:
//   kokpit (Edge, tymczasowy admin) → zakładka „Odbiór odbitek”: nowy sposób z treścią ze skrótami; ekran sesji:
//                „Sesja ma oddziały” przełącza tabele bez przeładowania; odbiór oddziału i zdjęcie oddziału wybrane
//                w oknie biblioteki mediów (tylko JPG, PNG, GIF) zapisane formularzem; podsunięty AVIF z biblioteki
//                serwer pomija i mówi to w komunikacie; zapis bez miejsca ostrzega o pustym {miejsce_odbioru}; lista galerii: „Oddziały: tak · wyłącz” i z powrotem, link z cudzym podpisem = 403
//   telefon (iPhone 13 w WebKit) → karta pakowania pokazuje oddział, sposób, dzień i miejsce oraz zdjęcie oddziału;
//                pytanie „zrealizowane?” mówi, że klient dostanie wiadomość o odbiorze; po potwierdzeniu komunikat
//   lista FotoZleceń → „Odbiór: oddział · sposób · dzień” przy statusie
// Treść maila i zdjęcie w nim sprawdza po teście `odbior-staging.php mail <id>` (z pliku blokady maili).
// Dane: pakowanie-staging.php prepare, aplikacja-zlecenia-staging.php oplac <id>, odbior-staging.php zapamietaj.
//   tests\staging\e2e-zlecenia.ps1 odbior <ciasteczka admina> <zrzuty> <GALERIA> <id zamówienia> <numer>
const fs = require('fs');
const path = require('path');
const { chromium, webkit, devices } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl';
const FW = `${SITE}/wp-admin/admin.php?page=fotopanel-fotowybor`;
const APP = `${SITE}/fotozlecenia-app/`;
const [cookieFile, shotDir, galeria, id, numer] = process.argv.slice(2);
const ODDZIAL = 'Żłobek';
const SPOSOB = 'E2E odbiór w placówce';
const DZIEN = '2027-01-12';
const KIEDY = 'wtorek, 12 stycznia 2027';
const MIEJSCE = 'Sala E2E, 14:00–16:00';
const TRESC = 'Zamówienie {numer}: odbiór w oddziale {oddzial}, {data_odbioru}, {miejsce_odbioru}.\n\n{zdjecie_oddzialu}\n\nDziękuję!';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const bramka = () => (process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : []);

(async () => {
  fs.mkdirSync(shotDir, { recursive: true });
  const edge = await chromium.launch({ channel: 'msedge' });
  const wk = await webkit.launch();
  const admin = await edge.newContext({ viewport: { width: 1280, height: 900 } });
  await admin.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka()]);
  const panel = await admin.newPage();
  const errors = [];
  panel.on('pageerror', (e) => errors.push(`kokpit: ${e.message}`));
  panel.on('console', (m) => { if (m.type() === 'error') errors.push(`kokpit: ${m.text()}`); });
  const flash = () => panel.locator('[data-fd-flash], .fw-notice').first().innerText().catch(() => '');
  const wyslij = (sel) => Promise.all([panel.waitForNavigation(), panel.click(sel)]);

  console.log('-- sposób odbioru --');
  await panel.goto(`${FW}&view=odbior`);
  check('zakładka „Odbiór odbitek” z listą skrótów (8)', 8 === await panel.locator('[data-fd-odbior-pola] li').count(), String(await panel.locator('[data-fd-odbior-pola] li').count()));
  const nowy = panel.locator('tr[data-fd-sposob="0"]');
  await nowy.locator('input[name$="[nazwa]"]').fill(SPOSOB);
  await nowy.locator('textarea').fill(TRESC);
  await wyslij('[data-fd-sposoby-zapisz]');
  const nazwy = await panel.locator('tr[data-fd-sposob] input[name$="[nazwa]"]').evaluateAll((els) => els.map((e) => e.value));
  check('po zapisie: komunikat i nowy sposób na liście (z id), pusty wiersz na kolejny', /Zapisane sposoby odbioru: \d+/.test(await flash()) && nazwy.includes(SPOSOB) && '' === nazwy[nazwy.length - 1] && 0 === await panel.locator(`tr[data-fd-sposob="0"] input[value="${SPOSOB}"]`).count(), `${await flash()} | ${nazwy.join(' / ')}`);

  console.log('-- ekran sesji --');
  const SESJA = `${FW}&view=sesje&gallery=${galeria}`;
  await panel.goto(SESJA);
  const pole = panel.locator('[data-fd-oddzialy]');
  const sesjaTab = panel.locator('[data-fd-odbior-sesja]');
  const oddzTab = panel.locator('[data-fd-odbior-oddzialy]');
  check('sesja bez oddziałów: widać odbiór całej sesji, tabela oddziałów ukryta', !(await pole.isChecked()) && await sesjaTab.isVisible() && await oddzTab.isHidden());
  await pole.check();
  check('„Sesja ma oddziały” przełącza tabele bez przeładowania', await sesjaTab.isHidden() && await oddzTab.isVisible());
  const wiersz = panel.locator(`tr[data-fd-oddzial="${ODDZIAL}"]`);
  check(`wiersz oddziału „${ODDZIAL}” (główny folder sesji)`, 1 === await wiersz.count(), String(await wiersz.count()));
  const media = wiersz.locator('[data-fd-media-id]');
  const podglad = wiersz.locator('[data-fd-media-podglad]');
  check('bez zdjęcia oddziału: „Wybierz z biblioteki”, bez podglądu', 'Wybierz z biblioteki' === (await wiersz.locator('[data-fd-media-wybierz]').innerText()).trim() && '0' === await media.inputValue() && await podglad.isHidden());
  await wiersz.locator('[data-fd-odbior-sposob]').selectOption({ label: SPOSOB });
  await wiersz.locator('[data-fd-odbior-data]').fill(DZIEN);
  await wiersz.locator('[data-fd-media-wybierz]').click();
  const okno = panel.locator('.media-modal:visible');
  await okno.locator('li.attachment').first().waitFor({ state: 'visible', timeout: 30000 });
  const typy = await okno.locator('li.attachment .attachment-preview').evaluateAll((els) => [...new Set(els.map((e) => [...e.classList].find((c) => c.startsWith('subtype-')) || '?'))]);
  check('„Wybierz z biblioteki” otwiera bibliotekę mediów tylko z JPG, PNG i GIF (bez AVIF, WebP, SVG, PDF)', typy.length > 0 && typy.every((t) => ['subtype-jpeg', 'subtype-png', 'subtype-gif'].includes(t)), typy.join(', '));
  await okno.locator('li.attachment').first().click();
  await okno.locator('.media-button-select').click();
  await okno.waitFor({ state: 'hidden', timeout: 10000 }).catch(() => {});
  const wybrane = await media.inputValue();
  check('po wyborze: id zdjęcia w polu, podgląd, przycisk „Zmień”', Number(wybrane) > 0 && await podglad.isVisible() && 'Zmień' === (await wiersz.locator('[data-fd-media-wybierz]').innerText()).trim(), wybrane);
  await wyslij('[data-fd-odbior-zapisz]');
  const bezMiejsca = await flash();
  check('zapis bez miejsca: ostrzeżenie, że {miejsce_odbioru} będzie pusty', bezMiejsca.includes('Bez miejsca odbioru: 1 — skrót {miejsce_odbioru} będzie pusty.'), bezMiejsca);
  await wiersz.locator('[data-fd-odbior-miejsce]').fill(MIEJSCE);
  const drugi = panel.locator(`tr[data-fd-oddzial]:not([data-fd-oddzial="${ODDZIAL}"])`).first();
  const avif = await panel.evaluate(async () => { // AVIF z biblioteki (obraz, ale nie do maila) podsunięty w formularzu
    const r = await fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'query-attachments', 'query[post_mime_type]': 'image/avif', 'query[posts_per_page]': '1' }) });
    const j = await r.json();
    return j.success && j.data[0] ? String(j.data[0].id) : '';
  });
  check('w bibliotece stagingu jest AVIF do sprawdzenia odmowy', '' !== avif);
  await drugi.locator('[data-fd-media-id]').evaluate((el, v) => { el.value = v; }, avif);
  await wyslij('[data-fd-odbior-zapisz]');
  const komunikat = await flash();
  check('zapis z miejscem: komunikat z liczbą oddziałów ze sposobem i o pominiętym zdjęciu (AVIF), bez ostrzeżenia o miejscu', /Odbiór zapisany: oddziały ze sposobem odbioru: 1 z \d+\./.test(komunikat) && komunikat.includes('Zdjęcie oddziału pominięte: 1 — tylko JPG, PNG albo GIF') && !komunikat.includes('Bez miejsca'), komunikat);
  const zapisane = { tak: await pole.isChecked(), sposob: await wiersz.locator('[data-fd-odbior-sposob] option:checked').innerText(), dzien: await wiersz.locator('[data-fd-odbior-data]').inputValue(), miejsce: await wiersz.locator('[data-fd-odbior-miejsce]').inputValue(), media: await media.inputValue() };
  check('po przeładowaniu: oddziały włączone, sposób, dzień, miejsce i zdjęcie oddziału zapisane', zapisane.tak && SPOSOB === zapisane.sposob && DZIEN === zapisane.dzien && MIEJSCE === zapisane.miejsce && wybrane === zapisane.media, JSON.stringify(zapisane));
  await panel.waitForFunction((sel) => { const i = document.querySelector(sel); return i && i.complete && i.naturalWidth > 0; }, `tr[data-fd-oddzial="${ODDZIAL}"] img[data-fd-media-podglad]`, { timeout: 20000 }).catch(() => {});
  check('miniatura zdjęcia oddziału z biblioteki w wierszu (wczytana)', await podglad.isVisible() && await podglad.evaluate((i) => i.naturalWidth > 0).catch(() => false));
  check('error: podsunięty AVIF nie zapisał się (drugi oddział bez zdjęcia)', '0' === await drugi.locator('[data-fd-media-id]').inputValue() && await drugi.locator('[data-fd-media-podglad]').isHidden(), await drugi.locator('[data-fd-media-id]').inputValue());
  check('drzewo sesji bez „☆ zdjęcie oddziału” (zdjęcia dzieci nie są zdjęciem oddziału)', 0 === await panel.locator('[data-fd-oddzial-wybierz], [data-fd-oddzial-foto]').count());
  await panel.locator('#fd-odbior').scrollIntoViewIfNeeded();
  await panel.screenshot({ path: path.join(shotDir, 'odbior-1-sesja.png') });

  console.log('-- lista galerii --');
  const link = () => panel.locator(`a[href*="action=fotowybor_sesja_oddzialy"][href*="gallery=${galeria}&"]`);
  await panel.goto(FW);
  check('akcja wiersza „Oddziały: tak · wyłącz”', 'Oddziały: tak · wyłącz' === (await link().innerText().catch(() => '')).trim(), await link().innerText().catch(() => 'brak linku'));
  const obcy = (await link().getAttribute('href')).replace(/_wpnonce=[^&]+/, '_wpnonce=0000000000');
  check('link z cudzym podpisem = 403', 403 === (await admin.request.get(obcy, { maxRedirects: 0 })).status());
  await Promise.all([panel.waitForNavigation(), link().click()]);
  await panel.goto(FW);
  check('po kliknięciu: „Oddziały: nie · włącz”', 'Oddziały: nie · włącz' === (await link().innerText().catch(() => '')).trim(), await link().innerText().catch(() => 'brak linku'));
  await panel.goto(SESJA);
  check('ekran sesji: oddziały wyłączone, wpisy oddziału zostały', !(await pole.isChecked()) && await sesjaTab.isVisible() && MIEJSCE === await wiersz.locator('[data-fd-odbior-miejsce]').inputValue());
  await panel.goto(FW);
  await Promise.all([panel.waitForNavigation(), link().click()]);
  await panel.goto(FW);
  check('i z powrotem: „Oddziały: tak · wyłącz”', 'Oddziały: tak · wyłącz' === (await link().innerText().catch(() => '')).trim());

  console.log('-- telefon --');
  const tel = await wk.newContext({ ...devices['iPhone 13'] });
  await tel.addCookies(bramka());
  const app = await tel.newPage();
  app.on('pageerror', (e) => errors.push(`aplikacja: ${e.message}`));
  app.on('console', (m) => { if (m.type() === 'error' && !/(401|403) \(/.test(m.text()) && !/status of 4\d\d/.test(m.text())) errors.push(`aplikacja: ${m.text()}`); });
  const toast = () => app.locator('[data-toast]').innerText().catch(() => '');
  await panel.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-aplikacja`);
  await Promise.all([panel.waitForNavigation(), panel.click('[data-fz-aplikacja-nowy]')]);
  const kod = (await panel.locator('[data-fz-aplikacja-kod]').innerText()).trim();
  await app.goto(APP);
  await app.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });
  await app.fill('[data-kod]', kod);
  await app.fill('[data-nazwa]', 'iPhone E2E');
  await app.click('[data-paruj]');
  await app.locator('[data-ekran="wplaty"]').waitFor({ state: 'visible', timeout: 20000 });
  await app.click('[data-zakladka="pakowanie"]');
  const karta = app.locator(`[data-pakowanie="${id}"]`);
  await karta.waitFor({ state: 'visible', timeout: 20000 });
  const odb = karta.locator('[data-odbior]');
  const odbTekst = (await odb.innerText().catch(() => '')).replace(/\s+/g, ' ').trim();
  check('karta: oddział, sposób, dzień i miejsce odbioru', `${ODDZIAL} · ${SPOSOB} · ${KIEDY} · ${MIEJSCE}` === odbTekst, odbTekst || 'brak [data-odbior]');
  const src = await odb.locator('img').getAttribute('src').catch(() => null);
  const obraz = src ? await tel.request.get(src) : null;
  // WebKit z Playwrighta na Windowsie nie dekoduje AVIF (podglądy rdzenia) — liczy się odpowiedź serwera dla telefonu.
  check('zdjęcie oddziału (z biblioteki mediów) na karcie: serwer oddaje telefonowi obraz (200)', null !== obraz && 200 === obraz.status() && /^image\//.test(obraz.headers()['content-type'] || ''), obraz ? `${obraz.status()} ${obraz.headers()['content-type']}` : 'brak <img>');
  check('karta bez przewijania w poziomie (390 px)', await app.evaluate(() => document.scrollingElement.scrollWidth <= window.innerWidth + 1));
  await app.screenshot({ path: path.join(shotDir, 'odbior-2-karta.png'), fullPage: true });
  await karta.locator('[data-zrealizuj]').click();
  const opis = await app.locator('[data-arkusz-opis]').innerText();
  check('pytanie: klient dostanie wiadomość o odbiorze (sposób, dzień)', opis.includes(`klient dostanie wiadomość o odbiorze: ${SPOSOB}, ${KIEDY}.`), opis);
  await app.click('[data-arkusz-tak]');
  await karta.waitFor({ state: 'detached', timeout: 20000 }).catch(() => {});
  check('po potwierdzeniu: komunikat o wysłanej wiadomości, karta znika z pakowania', /Zrealizowane\. Wiadomość do klienta: Wysłano na /.test(await toast()) && 0 === await app.locator(`[data-pakowanie="${id}"]`).count(), await toast());
  await app.click('[data-zakladka="urzadzenie"]');
  await app.click('[data-odlacz]');
  await app.click('[data-arkusz-tak]');
  await app.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });

  console.log('-- lista FotoZleceń --');
  await panel.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-orders`);
  const lista = (await panel.locator(`tr[data-fz-galeria-wiersz="${id}"] [data-fz-odbior]`).innerText().catch(() => '')).trim();
  check(`wiersz #${numer}: „Odbiór: oddział · sposób · dzień”`, `Odbiór: ${ODDZIAL} · ${SPOSOB} · ${KIEDY}` === lista, lista || 'brak [data-fz-odbior]');

  check('bez błędów JS i konsoli (kokpit i aplikacja)', 0 === errors.length, errors.slice(0, 3).join(' | '));
  await edge.close();
  await wk.close();
  console.log(fails ? `\n${fails} FAIL` : '\nWSZYSTKO OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
