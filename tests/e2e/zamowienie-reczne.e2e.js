// Zamówienie spoza sklepu (2.15.0) w prawdziwym kokpicie — staging `foto.`, dane: tests/staging/zamowienie-reczne-staging.php
// prepare (foldery testowe NAS-a). Trzy rodzaje z okna „Dodaj zamówienie spoza sklepu”:
//   prywatne — bez pola kwoty, zdjęcie z magazynu, znaczek „prywatne” na liście;
//   zwykłe   — z kwotą (kontrast dla raportu księgowego w `stan`);
//   RAW      — przeglądarka pokazuje same pliki RAW (JPG z tego samego folderu nie), „Dodaj wszystkie” bez dubli,
//              e-mail wymagany, po dodaniu drugi krok nadaje dostęp przez FotoDostęp (folder + link + mail do pliku stagingu).
// Stan w bazie, na NAS-ie i w dzienniku maili czyta potem `zamowienie-reczne-staging.php stan`.
// Zrzuty obejmują tylko okno i wiersze testowe (na liście stagingu są dane klientów z kopii produkcji).
// Na początku wyścig: odpowiedź na starsze zapytanie przeglądarki plików nie może nadpisać nowszej listy.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/zamowienie-reczne.e2e.js <ciasteczka> <zrzuty> [edge|firefox] [wyscig]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, shots, engine = 'edge', sekcja = ''] = process.argv.slice(2); // sekcja „wyscig” = tylko pierwsza część (nie tworzy zamówień)
const HOST = 'foto.margol.xce.pl';
const LISTA = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-orders`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.dismiss());

  const otworzListe = async () => {
    for (let proba = 0; ; proba++) {
      // Po dodaniu zamówienia okno samo odświeża listę — Firefox przerywa wtedy nawigację testu; czekamy i ponawiamy.
      try { await page.goto(LISTA); break; } catch (e) {
        if (proba >= 2 || !/NS_BINDING_ABORTED|interrupted by another navigation/.test(e.message)) throw e;
        await page.waitForLoadState('load');
      }
    }
    // Bez ciasteczka bramki staging przekierowuje na produkcję — tam test nie ma czego szukać.
    if (new URL(page.url()).hostname !== HOST || !(await page.locator('#pjo-add-manual').count())) throw new Error(`to nie lista stagingu: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
  };
  const otworzOkno = async (rodzaj) => {
    await otworzListe();
    await page.click('#pjo-add-manual');
    await page.waitForSelector('#pjo-manual-modal', { state: 'visible' });
    await page.check(`input[name="pjo-m-rodzaj"][value="${rodzaj}"]`);
    await czekajNaListe();
  };
  // Stan listy z atrybutu, nie z tekstu: WordPress podmienia emoji klepsydry na obrazek, więc „nie ma ⏳ w tekście” jest prawdą od razu.
  const czekajNaListe = () => page.waitForFunction(() => document.getElementById('pjo-m-list').getAttribute('data-fz-stan') === 'gotowa', null, { timeout: 60000 });
  const wejdz = async (folder) => { await page.locator('#pjo-m-list .pjo-m-dir', { hasText: folder }).first().click(); await czekajNaListe(); };
  const odpowiedz = (akcja, timeout = 60000) => page.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes(akcja), { timeout }).then((r) => r.json());
  const zrzut = (loc, nazwa) => loc.screenshot({ path: path.join(shots, nazwa) });
  const wiersz = (id) => page.locator(`.pjo-orders-table > tbody > tr:has(input.pjo-pack-cb[value="${id}"])`);
  const widoczny = (sel) => page.locator(sel).evaluate((e) => getComputedStyle(e).display !== 'none');

  console.log(`-- wyścig odpowiedzi przeglądarki plików (${engine}) --`);
  // Pierwsze zapytanie o listę (magazyn, rodzaj „zwykłe”) przytrzymane, aż przyjdzie odpowiedź na drugie (folder RAW).
  await otworzListe();
  let wstrzymane = null;
  const przytrzymaj = async (route) => {
    if (!wstrzymane && (route.request().postData() || '').includes('fotozlecenia_manual_browse')) { wstrzymane = route; return; }
    await route.continue();
  };
  await page.route('**/admin-ajax.php', przytrzymaj);
  await page.click('#pjo-add-manual');
  for (let i = 0; i < 50 && !wstrzymane; i++) await page.waitForTimeout(100);
  await page.check('input[name="pjo-m-rodzaj"][value="raw"]');
  await page.locator('#pjo-m-list .pjo-m-dir', { hasText: 'Sesja A' }).waitFor({ timeout: 60000 });
  const spozniona = page.waitForResponse((r) => wstrzymane && r.request() === wstrzymane.request(), { timeout: 60000 });
  await wstrzymane.continue();
  await (await spozniona).finished();
  await page.waitForTimeout(500);
  const foldery = await page.locator('#pjo-m-list .pjo-m-dir').allTextContents();
  check('spóźniona odpowiedź (magazyn) nie nadpisuje listy folderu RAW', foldery.length === 1 && foldery[0].includes('Sesja A'), JSON.stringify(foldery));
  await page.unroute('**/admin-ajax.php', przytrzymaj);
  if (sekcja === 'wyscig') {
    await browser.close();
    console.log(`${fails} porażek`);
    process.exit(fails > 0 ? 1 : 0);
  }

  console.log('-- okno i zamówienie prywatne --');
  await otworzOkno('zwykle');
  check('trzy rodzaje, RAW dostępny (FotoDostęp zna plik wskazany, folder RAW ustawiony)', (await page.locator('input[name="pjo-m-rodzaj"]').count()) === 3 && !(await page.locator('input[name="pjo-m-rodzaj"][value="raw"]').isDisabled()), await page.locator('[data-fz-raw-powod]').allTextContents().then((t) => t.join(' ')));
  check('zwykłe: pole kwoty widoczne, pole wysyłki linku ukryte', (await widoczny('#pjo-m-amount-box')) && !(await widoczny('#pjo-m-wyslij-box')));
  await page.check('input[name="pjo-m-rodzaj"][value="prywatne"]');
  await czekajNaListe();
  check('prywatne: pole kwoty znika', !(await widoczny('#pjo-m-amount-box')));
  await page.fill('#pjo-m-name', 'E2E Prywatne-Fz215');
  await page.fill('#pjo-m-email', 'fz215-prywatne@example.invalid');
  await page.fill('#pjo-m-phone', '600100200');
  await wejdz('Żłobek'); await wejdz('Młodsza'); await wejdz('Zosia K');
  const zdjecia = await page.locator('#pjo-m-list .pjo-m-add').count();
  check('magazyn: zdjęcia w folderze testowym do wyboru', zdjecia >= 1, `przycisków „Dodaj”: ${zdjecia}`);
  await page.locator('#pjo-m-list .pjo-m-add').first().click();
  await page.fill('#pjo-m-selected .pjo-m-qty', '2');
  await page.locator('#pjo-m-selected .pjo-m-qty').dispatchEvent('change');
  await zrzut(page.locator('#pjo-manual-modal > div'), 'okno-prywatne.png');
  let czeka = odpowiedz('fotozlecenia_add_manual_order');
  await page.click('#pjo-m-save');
  const prywatne = await czeka;
  check('prywatne: zamówienie dodane', prywatne.success === true && prywatne.data.order_id > 0 && prywatne.data.rodzaj === 'prywatne', JSON.stringify(prywatne));
  await otworzListe();
  const idP = prywatne.success ? prywatne.data.order_id : 0;
  check('prywatne: wiersz na liście ze znaczkami „spoza sklepu” i „prywatne”, z polem paczki druku', (await wiersz(idP).locator('.pjo-manual-badge').count()) === 2 && (await wiersz(idP).locator('[data-fz-rodzaj="prywatne"]').count()) === 1 && (await wiersz(idP).locator('input.pjo-pack-cb').count()) === 1, `znaczków: ${await wiersz(idP).locator('.pjo-manual-badge').count()}`);
  if (idP) await zrzut(wiersz(idP), 'wiersz-prywatne.png');

  console.log('-- zamówienie zwykłe --');
  await otworzOkno('zwykle');
  await page.fill('#pjo-m-name', 'E2E Zwykle-Fz215');
  await page.fill('#pjo-m-email', 'fz215-zwykle@example.invalid');
  await page.fill('#pjo-m-amount', '50');
  await wejdz('Żłobek'); await wejdz('Młodsza'); await wejdz('Zosia K');
  await page.locator('#pjo-m-list .pjo-m-add').first().click();
  czeka = odpowiedz('fotozlecenia_add_manual_order');
  await page.click('#pjo-m-save');
  const zwykle = await czeka;
  check('zwykłe: zamówienie dodane', zwykle.success === true && zwykle.data.rodzaj === 'zwykle', JSON.stringify(zwykle));
  await otworzListe();
  const idZ = zwykle.success ? zwykle.data.order_id : 0;
  check('zwykłe: tylko znaczek „spoza sklepu” (bez rodzaju)', (await wiersz(idZ).locator('.pjo-manual-badge').count()) === 1 && (await wiersz(idZ).locator('[data-fz-rodzaj]').count()) === 0);

  console.log('-- zamówienie plików RAW --');
  await otworzOkno('raw');
  check('RAW: pole wysyłki linku widoczne i zaznaczone, e-mail wymagany, kwota zostaje', (await widoczny('#pjo-m-wyslij-box')) && (await page.isChecked('#pjo-m-wyslij')) && (await page.textContent('#pjo-m-email-label')) === 'Email *' && (await widoczny('#pjo-m-amount-box')));
  check('RAW: start w folderze RAW-ów (folder „Sesja A”)', (await page.locator('#pjo-m-list .pjo-m-dir', { hasText: 'Sesja A' }).count()) === 1, await page.textContent('#pjo-m-list'));
  await wejdz('Sesja A');
  const pliki = await page.locator('#pjo-m-list .pjo-m-add').evaluateAll((b) => b.map((x) => x.getAttribute('data-file')));
  check('RAW: w folderze same pliki RAW (4), JPG z tego folderu niewidoczny', JSON.stringify(pliki) === '["TEST_0001.CR3","TEST_0002.CR3","TEST_0003.CR3","TEST_0004.NEF"]', JSON.stringify(pliki));
  await page.click('#pjo-m-add-all');
  await page.click('#pjo-m-add-all');
  check('RAW: „Dodaj wszystkie” dwa razy = 4 pliki (bez dubli)', (await page.locator('#pjo-m-selected .pjo-m-del').count()) === 4, `wybranych: ${await page.locator('#pjo-m-selected .pjo-m-del').count()}`);
  await page.locator('#pjo-m-selected .pjo-m-del').last().click();
  check('RAW: usunięcie pliku z wyboru → 3', (await page.locator('#pjo-m-selected .pjo-m-del').count()) === 3);
  await page.fill('#pjo-m-name', 'E2E Raw-Fz215');
  await page.fill('#pjo-m-amount', '120');
  await page.click('#pjo-m-save');
  check('RAW bez e-maila: okno odmawia (nic nie idzie na serwer)', (await page.textContent('#pjo-m-result')).includes('Podaj adres e-mail'), await page.textContent('#pjo-m-result'));
  await page.fill('#pjo-m-email', 'zly adres@example');
  czeka = odpowiedz('fotozlecenia_add_manual_order');
  await page.click('#pjo-m-save');
  const zly = await czeka;
  check('RAW ze złym e-mailem: serwer odmawia', zly.success === false, JSON.stringify(zly));
  await page.fill('#pjo-m-email', 'fz215-raw@example.invalid');
  await zrzut(page.locator('#pjo-manual-modal > div'), 'okno-raw.png');
  czeka = odpowiedz('fotozlecenia_add_manual_order');
  const czekaDostep = odpowiedz('fotozlecenia_regrant_access', 240000);
  await page.click('#pjo-m-save');
  const raw = await czeka;
  check('RAW: zamówienie dodane (3 pliki)', raw.success === true && raw.data.rodzaj === 'raw' && raw.data.items === 3, JSON.stringify(raw));
  const dostep = raw.success ? await czekaDostep : { success: false, data: { message: 'zamówienie nie powstało' } };
  check('RAW: drugi krok nadał dostęp (odpowiedź po stanie zamówienia)', dostep.success === true, JSON.stringify(dostep));
  console.log(`     komunikat wydania: ${dostep.data && dostep.data.message ? String(dostep.data.message).replace(/https?:\/\/\S+/g, '(link)') : ''}`);
  await otworzListe();
  const idR = raw.success ? raw.data.order_id : 0;
  check('RAW: wiersz ze znaczkiem „RAW” i przyciskiem 🔓', (await wiersz(idR).locator('[data-fz-rodzaj="raw"]').count()) === 1 && (await wiersz(idR).locator('.pjo-regrant-btn').count()) === 1);
  if (idR) await zrzut(wiersz(idR), 'wiersz-raw.png');

  await browser.close();
  console.log(`\nzamówienia: prywatne #${idP}, zwykłe #${idZ}, RAW #${idR}`);
  console.log(`${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message); process.exit(1); });
