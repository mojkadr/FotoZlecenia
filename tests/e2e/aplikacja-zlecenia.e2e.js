// Aplikacja na telefon 2.14.0 na stagingu foto. za bramką — zakładki „Pakowanie” i „Wiadomości” (iPhone 13 w WebKit,
// kod parowania z panelu w Edge na tymczasowym adminie):
//   pakowanie  → karta opłaconego zamówienia testowego: odbitki i pudełko są, wersji cyfrowej (JPG) nie ma; liczba sztuk
//                i nazwa pliku przy zdjęciu; stuknięcie otwiera zdjęcie; bez przewijania w poziomie. WebKit na Windowsie
//                nie dekoduje AVIF, więc samo wyświetlenie miniatur i powiększenia sprawdza Edge z profilem iPhone'a
//   wiadomości → znaczek „1” na zakładce; wątek z karty: wiadomość sklepu i odpowiedź klienta w kolejności rozmowy;
//                odpowiedź z telefonu (z „<b>” w treści — ma zostać tekstem) dochodzi do wątku, znaczek znika
//   odmowy     → bez urządzenia API 401 i miniatura 403 (z urządzeniem 200); POST bez nagłówka X-FZ-App = 403
// Dane: tests/staging/pakowanie-staging.php prepare + aplikacja-zlecenia-staging.php oplac <id>; dowód z bazy: `stan`.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/aplikacja-zlecenia.e2e.js <ciasteczka admina> <zrzuty> <id zamówienia> <numer> <pliki po przecinku>
const fs = require('fs');
const path = require('path');
const { chromium, webkit, devices } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl';
const APP = `${SITE}/fotozlecenia-app/`;
const API = `${SITE}/wp-json/fotozlecenia/v1/app/`;
const [cookieFile, shotDir, id, numer, plikiArg = ''] = process.argv.slice(2);
const pliki = plikiArg.split(',');
const TRESC = 'Test z telefonu <b>5 < 6</b> ąęł';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const bramka = () => (process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : []);

(async () => {
  const edge = await chromium.launch({ channel: 'msedge' });
  const wk = await webkit.launch();
  const admin = await edge.newContext({ viewport: { width: 1280, height: 900 } });
  await admin.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka()]);
  const panel = await admin.newPage();
  const tel = await wk.newContext({ ...devices['iPhone 13'] });
  await tel.addCookies(bramka());
  const app = await tel.newPage();
  const errors = [];
  const obrazy = [];
  app.on('response', (r) => { if (r.url().includes('fotopanel_file=')) obrazy.push(`${r.status()} ${r.headers()['content-type'] || ''}`); });
  app.on('pageerror', (e) => errors.push(e.message));
  app.on('console', (m) => { if (m.type() === 'error' && !/(401|403) \(/.test(m.text()) && !/status of 4\d\d/.test(m.text())) errors.push(m.text()); });
  const shot = (n) => app.screenshot({ path: path.join(shotDir, `aplikacja-zlecenia-${n}.png`), fullPage: true });
  const noHScroll = () => app.evaluate(() => document.scrollingElement.scrollWidth <= window.innerWidth + 1);
  const toast = () => app.locator('[data-toast]').innerText().catch(() => '');

  console.log('-- parowanie --');
  await panel.goto(`${SITE}/wp-admin/admin.php?page=fotozlecenia-aplikacja`);
  await Promise.all([panel.waitForNavigation(), panel.click('[data-fz-aplikacja-nowy]')]);
  const kod = (await panel.locator('[data-fz-aplikacja-kod]').innerText()).trim();
  await app.goto(APP);
  await app.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });
  await app.fill('[data-kod]', kod);
  await app.fill('[data-nazwa]', 'iPhone E2E');
  await app.click('[data-paruj]');
  await app.locator('[data-ekran="wplaty"]').waitFor({ state: 'visible', timeout: 20000 });
  check('po połączeniu pięć zakładek: Wpłaty, Pakowanie, Wiadomości, Przychód, Telefon', (await app.locator('[data-zakladka]').allInnerTexts()).map((t) => t.trim()).join('|').replace(/\s*\d+\s*/g, '') === 'Wpłaty|Pakowanie|Wiadomości|Przychód|Telefon', (await app.locator('[data-zakladka]').allInnerTexts()).join('|'));
  check('na zakładce „Wiadomości” licznik jednej nieprzeczytanej odpowiedzi', '1' === (await app.locator('[data-znaczek]').innerText()).trim() && await app.locator('[data-znaczek]').isVisible());

  console.log('-- pakowanie --');
  await app.click('[data-zakladka="pakowanie"]');
  const karta = app.locator(`[data-pakowanie="${id}"]`);
  await karta.waitFor({ state: 'visible', timeout: 20000 });
  const tekst = await karta.innerText();
  const linie = await karta.locator('[data-linia]').allInnerTexts();
  check('karta zamówienia: numer, status „Opłacone”, dziecko', tekst.includes(`#${numer}`) && tekst.includes('Opłacone') && tekst.includes('Zosia K'), tekst.slice(0, 160));
  check('do spakowania: odbitki z formatem z cennika i pudełko', linie.length === 2 && /^Odbitka 20×30 × 3 · Zosia K$/.test(linie[0]) && /^Opakowanie BOX — Eco Gift Box × 1 · Zosia K$/.test(linie[1]), linie.join(' | '));
  check('wersji cyfrowej nie ma: ani linii „JPG”, ani jej zdjęcia', !/JPG/.test(linie.join(' ')) && !tekst.includes(pliki[2]), tekst.slice(0, 300));
  const zdjecia = karta.locator('.zdjecie');
  await karta.locator('.zdjecie img').first().waitFor({ state: 'visible' });
  await app.waitForFunction((sel) => [...document.querySelectorAll(sel)].every((i) => i.complete && i.naturalWidth > 0), `[data-pakowanie="${id}"] .zdjecie img`, { timeout: 30000 }).catch(() => {});
  const wczytane = await karta.locator('.zdjecie img').evaluateAll((imgs) => imgs.map((i) => i.naturalWidth > 0));
  // WebKit z Playwrighta na Windowsie nie dekoduje AVIF (format podglądów rdzenia) — tu liczy się odpowiedź serwera,
  // a wyświetlenie zdjęć sprawdza niżej Edge z profilem iPhone'a i ciasteczkami tego samego telefonu.
  check('dwa zdjęcia odbitek; serwer oddaje telefonowi obie miniatury (200, obraz)', 2 === await zdjecia.count() && wczytane.length === 2 && 2 === obrazy.length && obrazy.every((o) => /^200 image\//.test(o)), `${JSON.stringify(wczytane)} odpowiedzi: ${obrazy.join(', ')}`);
  check('przy zdjęciu liczba odbitek i nazwa pliku', (await zdjecia.nth(0).innerText()).includes('× 2') && (await zdjecia.nth(0).innerText()).includes(pliki[0]) && (await zdjecia.nth(1).innerText()).includes('× 1') && (await zdjecia.nth(1).innerText()).includes(pliki[1]), await zdjecia.nth(0).innerText());
  check('pakowanie bez przewijania w poziomie (390 px)', await noHScroll());
  await shot('1-pakowanie');
  await zdjecia.nth(0).locator('[data-zdjecie-otworz]').click();
  await app.waitForFunction(() => { const i = document.querySelector('[data-zdjecie-img]'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 30000 }).catch(() => {});
  check('stuknięcie otwiera zdjęcie z podpisem (nazwa pliku i liczba sztuk); serwer oddaje większy podgląd', await app.locator('[data-zdjecie]').isVisible() && (await app.locator('[data-zdjecie-opis]').innerText()).includes(`${pliki[0]} × 2`) && 3 === obrazy.length && /^200 image\//.test(obrazy[2]) && /v=preview/.test(await app.locator('[data-zdjecie-img]').getAttribute('src')), obrazy.join(', '));
  await shot('2-zdjecie');
  const adresMiniatury = await zdjecia.nth(0).locator('img').getAttribute('src');
  await app.click('[data-zdjecie-zamknij]');
  check('„Zamknij” chowa zdjęcie', await app.locator('[data-zdjecie]').isHidden());

  console.log('-- wiadomości --');
  const napisz = karta.locator('[data-napisz]');
  check('karta pokazuje nową odpowiedź klienta przy przycisku wiadomości', /nowe: 1/.test(await napisz.innerText()), await napisz.innerText());
  await napisz.click();
  await app.locator('[data-ekran="watek"]').waitFor({ state: 'visible' });
  await app.locator('[data-wpis]').first().waitFor({ state: 'visible', timeout: 20000 });
  const wpisy = () => app.locator('[data-wpis]');
  check('wątek: tytuł z numerem, wiadomość sklepu, pod nią odpowiedź klienta', (await app.locator('[data-tytul]').innerText()) === `Zamówienie #${numer}` && 2 === await wpisy().count() && 'sklep' === await wpisy().nth(0).getAttribute('data-wpis') && 'klient' === await wpisy().nth(1).getAttribute('data-wpis') && (await wpisy().nth(1).innerText()).includes('dopisać jedną odbitkę'), await app.locator('[data-ekran="watek"]').innerText());
  await app.fill('[data-watek-tresc]', TRESC);
  await app.click('[data-watek-wyslij]');
  await app.waitForFunction(() => document.querySelectorAll('[data-wpis]').length === 3, null, { timeout: 30000 }).catch(() => {});
  check('odpowiedź z telefonu: komunikat o wysyłce, trzeci wpis po prawej z dokładną treścią (znaczniki zostały tekstem)', /Wysłano na /.test(await toast()) && 3 === await wpisy().count() && 'sklep' === await wpisy().nth(2).getAttribute('data-wpis') && TRESC === (await wpisy().nth(2).locator('.wpis-tresc').innerText()) && 0 === await app.locator('[data-wpis] b').count() && '' === await app.locator('[data-watek-tresc]').inputValue(), await toast());
  check('wątek bez przewijania w poziomie (390 px)', await noHScroll());
  await shot('3-watek');
  await app.click('[data-watek-wstecz]');
  await karta.waitFor({ state: 'visible', timeout: 20000 });
  // Lista pokazuje się od razu ze starą treścią i odświeża w tle — czekamy na świeżą odpowiedź serwera.
  await app.waitForFunction((sel) => { const b = document.querySelector(sel); return b && !/nowe/.test(b.textContent); }, `[data-pakowanie="${id}"] [data-napisz]`, { timeout: 20000 }).catch(() => {});
  check('„Wróć” wraca do pakowania; odpowiedź przeczytana — przycisk bez „nowe”', await app.locator('[data-ekran="pakowanie"]').isVisible() && !/nowe/.test(await karta.locator('[data-napisz]').innerText()), await karta.locator('[data-napisz]').innerText());
  await app.click('[data-zakladka="wiadomosci"]');
  const watek = app.locator(`[data-watek="${id}"]`);
  await watek.waitFor({ state: 'visible', timeout: 20000 });
  check('lista wątków: zamówienie ze skrótem ostatniej wiadomości, bez „nowej odpowiedzi”, licznik na zakładce znika', (await watek.innerText()).includes(`#${numer}`) && (await watek.innerText()).includes('Test z telefonu') && !/now[ae] odpowied/.test(await watek.innerText()) && await app.locator('[data-znaczek]').isHidden(), await watek.innerText());
  await shot('4-wiadomosci');

  console.log('-- odmowy --');
  const obcy = await wk.newContext({ ...devices['iPhone 13'] });
  await obcy.addCookies(bramka());
  const bez = await obcy.request.get(`${API}pakowanie`);
  const miniaturaBez = await obcy.request.get(adresMiniatury);
  const miniaturaZ = await tel.request.get(adresMiniatury);
  check('bez połączonego telefonu: API 401, miniatura 403; z telefonem miniatura 200 (obraz)', 401 === bez.status() && 403 === miniaturaBez.status() && 200 === miniaturaZ.status() && /^image\//.test(miniaturaZ.headers()['content-type'] || ''), `${bez.status()} ${miniaturaBez.status()} ${miniaturaZ.status()}`);
  const bezNaglowka = await tel.request.post(`${API}wiadomosci/${id}`, { data: { tresc: 'bez nagłówka' } });
  const obce = await tel.request.get(`${API}wiadomosci/999999999`, { headers: { 'X-FZ-App': '1' } });
  check('wiadomość bez nagłówka aplikacji = 403; wątek nieistniejącego zamówienia = 404', 403 === bezNaglowka.status() && 404 === obce.status(), `${bezNaglowka.status()} ${obce.status()}`);
  check('odpowiedzi API bez pamięci podręcznej', /no-store/.test((await tel.request.get(`${API}pakowanie`)).headers()['cache-control'] || ''));

  console.log('-- zdjęcia na ekranie (Edge z profilem iPhone\'a, ten sam telefon) --');
  const { defaultBrowserType, ...iphone } = devices['iPhone 13'];
  const tel2 = await edge.newContext(iphone);
  await tel2.addCookies(await tel.cookies());
  const app2 = await tel2.newPage();
  await app2.goto(APP);
  await app2.locator('[data-ekran="wplaty"]').waitFor({ state: 'visible', timeout: 20000 });
  await app2.click('[data-zakladka="pakowanie"]');
  const karta2 = app2.locator(`[data-pakowanie="${id}"]`);
  await karta2.waitFor({ state: 'visible', timeout: 20000 });
  const wszystkie = (sel) => [...document.querySelectorAll(sel)].every((i) => i.complete && i.naturalWidth > 0);
  await app2.waitForFunction(wszystkie, `[data-pakowanie="${id}"] .zdjecie img`, { timeout: 30000 }).catch(() => {});
  const szerokosci = await karta2.locator('.zdjecie img').evaluateAll((imgs) => imgs.map((i) => i.naturalWidth));
  check('obie miniatury wyświetlone (obraz zdekodowany, kwadrat w siatce)', 2 === szerokosci.length && szerokosci.every((s) => s > 0) && await karta2.locator('.zdjecie img').first().evaluate((i) => Math.abs(i.getBoundingClientRect().width - i.getBoundingClientRect().height) < 2 && i.getBoundingClientRect().width > 80), JSON.stringify(szerokosci));
  await app2.screenshot({ path: path.join(shotDir, 'aplikacja-zlecenia-5-pakowanie-edge.png'), fullPage: true });
  await karta2.locator('[data-zdjecie-otworz]').first().click();
  await app2.waitForFunction(() => { const i = document.querySelector('[data-zdjecie-img]'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 30000 }).catch(() => {});
  const duze = await app2.locator('[data-zdjecie-img]').evaluate((i) => ({ w: i.naturalWidth, ekran: i.getBoundingClientRect().width, okno: window.innerWidth }));
  check('powiększenie: większy podgląd zdekodowany i mieści się na ekranie telefonu', duze.w > Math.max(...szerokosci) && duze.ekran > 200 && duze.ekran <= duze.okno, JSON.stringify(duze));
  await app2.screenshot({ path: path.join(shotDir, 'aplikacja-zlecenia-6-zdjecie-edge.png') });
  await tel2.close();

  console.log('-- zrealizowane z telefonu --');
  await app.click('[data-zakladka="pakowanie"]');
  await karta.waitFor({ state: 'visible', timeout: 20000 });
  await karta.locator('[data-zrealizuj]').click();
  await app.click('[data-arkusz-nie]');
  check('„Anuluj” w pytaniu zostawia zamówienie w pakowaniu', await karta.isVisible() && await app.locator('[data-arkusz]').isHidden());
  await karta.locator('[data-zrealizuj]').click();
  check('pytanie mówi, co się stanie: zniknie z pakowania, klient dostanie wiadomość', /zrealizowane\?/.test(await app.locator('[data-arkusz-tytul]').innerText()) && /klient dostanie wiadomość/.test(await app.locator('[data-arkusz-opis]').innerText()), await app.locator('[data-arkusz-opis]').innerText());
  await app.click('[data-arkusz-tak]');
  await karta.waitFor({ state: 'detached', timeout: 20000 }).catch(() => {});
  check('po potwierdzeniu: komunikat o statusie i wiadomości do klienta, karta znika z pakowania', /Zrealizowane\. Wiadomość do klienta: Wysłano na /.test(await toast()) && 0 === await app.locator(`[data-pakowanie="${id}"]`).count(), await toast());
  const obceZrealizuj = await tel.request.post(`${API}pakowanie/999999999`, { headers: { 'X-FZ-App': '1' }, data: {} });
  check('status nieistniejącego zamówienia = 409 (odmowa)', 409 === obceZrealizuj.status(), String(obceZrealizuj.status()));
  await shot('7-po-zrealizowaniu');

  console.log('-- koniec --');
  await app.click('[data-zakladka="urzadzenie"]');
  await app.click('[data-odlacz]');
  await app.click('[data-arkusz-tak]');
  await app.locator('[data-ekran="paruj"]').waitFor({ state: 'visible', timeout: 20000 });
  check('po odłączeniu telefonu miniatura znów 403', 403 === (await tel.request.get(adresMiniatury)).status());
  check('bez błędów JS i konsoli w aplikacji', 0 === errors.length, errors.slice(0, 3).join(' | '));
  await edge.close();
  await wk.close();
  console.log(fails ? `\n${fails} FAIL` : '\nWSZYSTKO OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
