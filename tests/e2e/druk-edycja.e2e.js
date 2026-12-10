// 2.16.0 w prawdziwym kokpicie — staging `foto.`, dane: tests/staging/druk-edycja-staging.php prepare (wypisuje BRAK_ID, RAW_ID, SKLEP_ID).
//   klucz jednorazowy — to samo żądanie „Dodaj” wysłane drugi raz oddaje pierwsze zamówienie, nie tworzy drugiego;
//   ✏️ odbitki       — okno z danymi zamówienia, zmiana formatu i ilości, dodanie i usunięcie zdjęcia; pozycja bez zmian
//                      zachowuje id; to samo żądanie zapisu drugi raz oddaje wynik pierwszego, a zapis z okna
//                      otwartego przed zmianą jest odrzucany;
//   ✏️ RAW           — rodzaj zablokowany, plik już wybrany nie dubluje się, uwaga o 🔓 i folderze klienta zostaje na ekranie;
//   uprawnienia      — zamówienie ze sklepu nie daje się wczytać ani zapisać tą drogą, żądanie bez nonce odpada;
//   paczka druku     — „Zbuduj NOWY folder druku” najpierw pokazuje sprawdzenie (stary spis bez skanu, gdy niczego nie
//                      brakuje; skan, gdy brakuje), „Anuluj” niczego nie buduje, „Buduj” buduje, a plik z błędem zostaje
//                      na ekranie po nazwie; numer paczki z folderu zdjęcia, nie „X”.
// Stan w bazie i na NAS-ie czyta potem `druk-edycja-staging.php stan`. Zrzuty tylko okna i panelu sprawdzenia
// (na liście stagingu są dane klientów z kopii produkcji).
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/druk-edycja.e2e.js <ciasteczka> <zrzuty> <BRAK_ID> <RAW_ID> <SKLEP_ID> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, shots, brakId, rawId, sklepId, engine = 'edge'] = process.argv.slice(2);
const HOST = 'foto.margol.xce.pl';
const LISTA = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-orders`;
const AJAX = `https://${HOST}/wp-admin/admin-ajax.php`;
const ADRES = 'fz216-zwykle@example.invalid';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const pole = (body, nazwa) => { const m = new RegExp(`name="${nazwa}"\\r\\n\\r\\n([^\\r]*)`).exec(body || ''); return m ? m[1] : ''; };
const rowne = (a, b) => JSON.stringify(a) === JSON.stringify(b);

(async () => {
  if (![brakId, rawId, sklepId].every((id) => /^\d+$/.test(String(id)))) throw new Error('podaj BRAK_ID, RAW_ID i SKLEP_ID z `prepare`');
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.dismiss());
  const wyslane = []; // Akcje AJAX wysłane przez stronę — „Anuluj” nie może wysłać budowania.
  page.on('request', (r) => { if (r.url().includes('admin-ajax.php')) wyslane.push(pole(r.postData(), 'action')); });

  const otworzListe = async () => {
    for (let proba = 0; ; proba++) {
      // Po udanym zapisie okno samo odświeża listę — przeglądarka przerywa wtedy nawigację testu; czekamy i ponawiamy.
      try { await page.goto(LISTA); break; } catch (e) {
        if (proba >= 3 || !/NS_BINDING_ABORTED|ERR_ABORTED|interrupted by another navigation/.test(e.message)) throw e;
        await page.waitForLoadState('load').catch(() => {});
      }
    }
    if (new URL(page.url()).hostname !== HOST || !(await page.locator('#pjo-add-manual').count())) throw new Error(`to nie lista stagingu: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
  };
  const czekajNaListe = () => page.waitForFunction(() => document.getElementById('pjo-m-list').getAttribute('data-fz-stan') === 'gotowa', null, { timeout: 60000 });
  const wejdz = async (folder) => { await page.locator('#pjo-m-list .pjo-m-dir', { hasText: folder }).first().click(); await czekajNaListe(); };
  const doZosi = async () => { await wejdz('Żłobek'); await wejdz('Młodsza'); await wejdz('Zosia K'); };
  const zadanie = (akcja, timeout = 60000) => page.waitForRequest((r) => r.url().includes('admin-ajax.php') && (r.postData() || '').includes(akcja), { timeout });
  const wynik = async (req) => (await req.response()).json();
  const powtorz = async (req) => (await ctx.request.post(AJAX, { headers: { 'content-type': req.headers()['content-type'] }, data: req.postDataBuffer() })).json();
  const zrzut = (loc, nazwa) => loc.screenshot({ path: path.join(shots, nazwa) });
  const wiersz = (id) => page.locator(`.pjo-orders-table > tbody > tr:has(input.pjo-pack-cb[value="${id}"])`);
  const widoczny = (sel) => page.locator(sel).evaluate((e) => getComputedStyle(e).display !== 'none');
  const wybrane = () => page.locator('#pjo-m-selected .pjo-m-del').count();
  const edytuj = async (id) => {
    const czeka = zadanie('fotozlecenia_manual_dane');
    await wiersz(id).locator('[data-fz-edytuj]').click();
    const dane = await wynik(await czeka);
    await page.waitForSelector(`#pjo-manual-modal[data-fz-edytowane="${id}"]`, { state: 'visible', timeout: 15000 });
    await czekajNaListe();
    return dane;
  };
  const zapisz = async () => {
    const czeka = zadanie('fotozlecenia_manual_zapisz');
    await page.click('#pjo-m-save');
    const req = await czeka;
    const odp = await wynik(req);
    // Przeglądarka potrafi wysłać żądanie drugi raz sama (zerwane połączenie) — strona widzi wtedy odpowiedź powtórki.
    if (odp.success && odp.data.powtorka) console.log('     (serwer dostał to żądanie dwa razy — odpowiedź pierwszego zapisu)');
    return { req, odp };
  };

  console.log(`-- klucz jednorazowy „Dodaj” (${engine}) --`);
  await otworzListe();
  await page.click('#pjo-add-manual');
  await page.waitForSelector('#pjo-manual-modal', { state: 'visible' });
  await czekajNaListe();
  await page.fill('#pjo-m-name', 'E2E Druk-Fz216');
  await page.fill('#pjo-m-email', ADRES);
  await page.fill('#pjo-m-amount', '40');
  await doZosi();
  await page.locator('#pjo-m-list .pjo-m-add').first().click();
  let czeka = zadanie('fotozlecenia_add_manual_order');
  await page.click('#pjo-m-save');
  const dodanie = await czeka;
  const dodane = await wynik(dodanie);
  const idZ = dodane.success ? dodane.data.order_id : 0;
  const nonce = pole(dodanie.postData(), 'nonce');
  check('zamówienie dodane, żądanie niesie klucz (32 znaki szesnastkowe)', dodane.success === true && idZ > 0 && /^[a-f0-9]{32}$/.test(pole(dodanie.postData(), 'klucz')), `${JSON.stringify(dodane)} klucz=„${pole(dodanie.postData(), 'klucz')}”`);
  const drugie = await powtorz(dodanie);
  check('to samo żądanie drugi raz → to samo zamówienie, oznaczone jako powtórka (nie powstaje drugie)', drugie.success === true && drugie.data.order_id === idZ && drugie.data.powtorka === true, JSON.stringify(drugie));

  console.log('-- ✏️ zamówienie z odbitkami --');
  await otworzListe();
  check('✏️ tylko przy zamówieniach spoza sklepu', (await wiersz(idZ).locator('[data-fz-edytuj]').count()) === 1 && (await wiersz(brakId).locator('[data-fz-edytuj]').count()) === 1 && (await wiersz(sklepId).count()) === 1 && (await wiersz(sklepId).locator('[data-fz-edytuj]').count()) === 0 && (await page.locator('.pjo-orders-table > tbody > tr:not(:has(.pjo-manual-badge)) [data-fz-edytuj]').count()) === 0, `przy #${idZ}: ${await wiersz(idZ).locator('[data-fz-edytuj]').count()}, wierszy #${sklepId}: ${await wiersz(sklepId).count()}`);
  check('ikona 🗂 zniknęła z wierszy', (await page.locator('.pjo-build-btn').count()) === 0, `przycisków: ${await page.locator('.pjo-build-btn').count()}`);
  if (!(await wiersz(idZ).locator('[data-fz-edytuj]').count()) || !(await page.locator('#pjo-druk-sprawdzenie').count())) {
    // Starsza wersja wtyczki (kontrola negatywna): bez ✏️ i bez panelu sprawdzenia dalsze kroki nie mają na czym pracować,
    // a kliknięcie „Zbuduj” zbudowałoby paczkę od razu.
    await browser.close();
    console.log(`${fails} porażek (przerwane: ta wersja nie ma ✏️ albo panelu sprawdzenia)`);
    process.exit(1);
  }
  let dane = await edytuj(idZ);
  const formaty = await page.locator('#pjo-m-selected .pjo-m-fmt').first().locator('option').evaluateAll((o) => o.map((x) => x.value));
  check('okno w trybie poprawki: dane zamówienia, jedna pozycja ×1, RAW zablokowany, przycisk „Zapisz zmiany”',
    dane.success === true && (await page.inputValue('#pjo-m-name')) === 'E2E Druk-Fz216' && (await page.inputValue('#pjo-m-email')) === ADRES && (await page.inputValue('#pjo-m-amount')) === '40.00'
    && (await wybrane()) === 1 && (await page.inputValue('#pjo-m-selected .pjo-m-qty')) === '1' && (await page.locator('input[name="pjo-m-rodzaj"][value="raw"]').isDisabled())
    && (await page.textContent('#pjo-m-save')) === 'Zapisz zmiany' && /#\d+ — poprawka/.test(await page.textContent('#pjo-m-tytul')),
    `${JSON.stringify(dane)} tytuł=„${await page.textContent('#pjo-m-tytul')}” kwota=„${await page.inputValue('#pjo-m-amount')}”`);
  await page.fill('#pjo-m-selected .pjo-m-qty', '3');
  await page.locator('#pjo-m-selected .pjo-m-qty').dispatchEvent('change');
  await page.selectOption('#pjo-m-selected .pjo-m-fmt', formaty[1]);
  await page.fill('#pjo-m-phone', '600216216');
  await doZosi();
  await page.locator('#pjo-m-list .pjo-m-add').nth(1).click();
  check('dodane drugie zdjęcie — dwie pozycje w oknie', (await wybrane()) === 2, `pozycji: ${await wybrane()}`);
  await zrzut(page.locator('#pjo-manual-modal > div'), 'okno-poprawka-odbitki.png');
  let zapis = await zapisz();
  check('zapis: 1 pozycja zmieniona (format, ilość), 1 dodana, bez uwagi', zapis.odp.success === true && rowne(zapis.odp.data.zmiany, { dodane: 1, usuniete: 0, zmienione: 1 }) && zapis.odp.data.uwaga === '', JSON.stringify(zapis.odp));
  const powtorka = await powtorz(zapis.req);
  check('to samo żądanie zapisu drugi raz → odpowiedź pierwszego zapisu z dopiskiem „powtórka” (bez błędu i bez drugiego zapisu)', powtorka.success === true && powtorka.data.powtorka === true && rowne(powtorka.data.zmiany, { dodane: 1, usuniete: 0, zmienione: 1 }), JSON.stringify(powtorka));
  const stary = await (await ctx.request.post(AJAX, { form: { action: 'fotozlecenia_manual_zapisz', nonce, order_id: String(idZ), stan: dane.success ? dane.data.stan : '', klucz: 'f'.repeat(32), rodzaj: 'zwykle', client_name: 'E2E Stare-Okno', items: '[]' } })).json();
  check('zapis z okna otwartego przed zmianą (stary stan, inny klucz) → odrzucony, zamówienie zmieniło się', stary.success === false && /zmieniło się/.test(String(stary.data && stary.data.message)), JSON.stringify(stary));
  // Ponowienie po błędzie sieci z poprawionymi danymi: klucz okna ten sam, treść inna — to nie może dostać wyniku pierwszego.
  const cialo = zapis.req.postDataBuffer().toString('utf8');
  const zmienione = cialo.replace('name="client_name"\r\n\r\nE2E Druk-Fz216', 'name="client_name"\r\n\r\nE2E Poprawione-Fz216');
  const poprawione = await (await ctx.request.post(AJAX, { headers: { 'content-type': zapis.req.headers()['content-type'] }, data: Buffer.from(zmienione, 'utf8') })).json();
  check('ten sam klucz okna, ale poprawione dane → nie powtórka: odrzucone, zamówienie zmieniło się (zmiana nie przepada po cichu)', zmienione !== cialo && poprawione.success === false && /zmieniło się/.test(String(poprawione.data && poprawione.data.message)), `podmiana: ${zmienione !== cialo} ${JSON.stringify(poprawione)}`);
  await otworzListe();
  dane = await edytuj(idZ);
  const zmieniona = dane.success ? dane.data.pozycje.find((p) => p.qty === 3) : null;
  check('po zapisie okno czyta z serwera: 2 pozycje, jedna ×3 w nowym formacie, telefon', dane.success === true && dane.data.pozycje.length === 2 && !!zmieniona && zmieniona.format === formaty[1] && dane.data.telefon === '600216216', JSON.stringify(dane));
  const ilosci = await page.locator('#pjo-m-selected .pjo-m-qty').evaluateAll((q) => q.map((x) => x.value));
  await page.locator('#pjo-m-selected .pjo-m-del').nth(ilosci.indexOf('1')).click();
  zapis = await zapisz();
  check('usunięcie zdjęcia: 1 pozycja usunięta, reszta bez zmian', zapis.odp.success === true && rowne(zapis.odp.data.zmiany, { dodane: 0, usuniete: 1, zmienione: 0 }), JSON.stringify(zapis.odp));
  const poUsunieciu = await (await ctx.request.post(AJAX, { form: { action: 'fotozlecenia_manual_dane', nonce, order_id: String(idZ) } })).json();
  check('pozycja bez zmian została tą samą pozycją (to samo id)', poUsunieciu.success === true && poUsunieciu.data.pozycje.length === 1 && !!zmieniona && poUsunieciu.data.pozycje[0].item === zmieniona.item, JSON.stringify(poUsunieciu));

  console.log('-- ✏️ zamówienie plików RAW --');
  await otworzListe();
  dane = await edytuj(rawId);
  check('RAW: rodzaj zablokowany (zwykłe i prywatne niedostępne), dwa pliki, bez pola „wyślij od razu”',
    dane.success === true && (await page.isChecked('input[name="pjo-m-rodzaj"][value="raw"]')) && (await page.locator('input[name="pjo-m-rodzaj"][value="zwykle"]').isDisabled()) && (await page.locator('input[name="pjo-m-rodzaj"][value="prywatne"]').isDisabled())
    && (await wybrane()) === 2 && !(await widoczny('#pjo-m-wyslij-box')), `${JSON.stringify(dane)} plików: ${await wybrane()}`);
  await page.locator('#pjo-m-selected .pjo-m-del').last().click();
  await wejdz('Sesja A');
  await page.locator('#pjo-m-list .pjo-m-add[data-file="TEST_0001.CR3"]').click();
  check('RAW: plik, który już jest w zamówieniu, nie dubluje się w oknie', (await wybrane()) === 1, `plików: ${await wybrane()}`);
  await page.locator('#pjo-m-list .pjo-m-add[data-file="TEST_0003.CR3"]').click();
  zapis = await zapisz();
  const uwaga = String(zapis.odp.success ? zapis.odp.data.uwaga : '');
  check('RAW z nadanym dostępem: 1 plik dodany, 1 usunięty; uwaga o 🔓 i o plikach w folderze klienta', zapis.odp.success === true && rowne(zapis.odp.data.zmiany, { dodane: 1, usuniete: 1, zmienione: 0 }) && uwaga.includes('🔓') && uwaga.includes('e2e-fz216-nie-istnieje'), JSON.stringify(zapis.odp));
  await page.waitForTimeout(2500);
  check('uwaga zostaje na ekranie (okno nie odświeża listy samo)', (await page.locator('#pjo-manual-modal').isVisible()) && (await page.locator('[data-fz-uwaga]').count()) === 1, `okno widoczne: ${await page.locator('#pjo-manual-modal').isVisible()}`);
  await zrzut(page.locator('#pjo-manual-modal > div'), 'okno-poprawka-raw.png');

  console.log('-- uprawnienia --');
  const obce = String(sklepId);
  const obceDane = await (await ctx.request.post(AJAX, { form: { action: 'fotozlecenia_manual_dane', nonce, order_id: obce } })).json();
  const obcyZapis = await (await ctx.request.post(AJAX, { form: { action: 'fotozlecenia_manual_zapisz', nonce, order_id: obce, stan: 'x', rodzaj: 'zwykle', client_name: 'Zmiana E2E', items: '[]' } })).json();
  check('zamówienie ze sklepu: nie daje się wczytać ani zapisać poprawką', obceDane.success === false && /spoza sklepu/.test(obceDane.data.message) && obcyZapis.success === false && /spoza sklepu/.test(obcyZapis.data.message), `${JSON.stringify(obceDane)} ${JSON.stringify(obcyZapis)}`);
  const bezNonce = await ctx.request.post(AJAX, { form: { action: 'fotozlecenia_manual_dane', order_id: String(idZ) } });
  check('żądanie bez nonce: odmowa', bezNonce.status() === 403 || (await bezNonce.text()).trim() === '-1', `HTTP ${bezNonce.status()}`);

  console.log('-- paczka druku: sprawdzenie, Anuluj, Buduj --');
  await otworzListe();
  const box = page.locator('#pjo-druk-sprawdzenie');
  const stanBox = () => box.getAttribute('data-fz-druk-stan');
  const sprawdz = async () => {
    const req = zadanie('fotozlecenia_build_check', 180000);
    await page.click('#pjo-pack-build');
    const odp = await wynik(await req);
    await page.waitForFunction(() => ['sprawdzone', 'blad'].includes(document.getElementById('pjo-druk-sprawdzenie').getAttribute('data-fz-druk-stan')), null, { timeout: 15000 });
    return odp;
  };
  await wiersz(idZ).locator('input.pjo-pack-cb').check();
  let spr = await sprawdz();
  const d1 = spr.success ? spr.data : { razem: {}, spis: {}, prefiks: '', cel: '' };
  check('sprawdzenie zamiast budowania: 1 plik gotowy, braków 0, cel w folderze testowym', spr.success === true && d1.razem.gotowe === 1 && d1.razem.brak === 0 && d1.cel === '/MójKadr/_Testy/TEST druk' && (await stanBox()) === 'sprawdzone', JSON.stringify(spr));
  check('niczego nie brakuje → spis sprzed 2 godzin użyty bez skanu magazynu', spr.success === true && d1.spis.wiek >= 3600, `wiek spisu: ${d1.spis && d1.spis.wiek} s`);
  check('numer paczki z folderu zdjęcia (rok + „Ż”), nie „X”', /^\d{2}Ż$/.test(String(d1.prefiks)), `prefiks: „${d1.prefiks}”`);
  await box.locator('[data-fz-druk="anuluj"]').click();
  await page.waitForTimeout(1500);
  check('„Anuluj”: panel mówi „nic nie zostało zbudowane”, żadne budowanie nie poszło na serwer', (await stanBox()) === 'anulowane' && !wyslane.includes('fotozlecenia_build_bulk') && !wyslane.includes('fotozlecenia_build_append'), `stan=${await stanBox()} akcje=${JSON.stringify(wyslane.filter((a) => /build/.test(a)))}`);
  await wiersz(brakId).locator('input.pjo-pack-cb').check();
  spr = await sprawdz();
  const d2 = spr.success ? spr.data : { razem: {}, spis: {}, wiersze: [] };
  const wBrak = (d2.wiersze || []).find((w) => w.numer === `#${brakId}`) || { brak: [], gotowe: -1 };
  check('brakujący plik po nazwie przy swoim zamówieniu', spr.success === true && d2.wiersze.length === 2 && rowne(wBrak.brak, ['999_Nie Ma']) && wBrak.gotowe === 1 && d2.razem.gotowe === 2 && d2.razem.brak === 1, JSON.stringify(spr));
  check('brakuje pliku, a spis jest stary → magazyn przeskanowany od nowa', spr.success === true && d2.spis.wiek !== null && d2.spis.wiek < 600, `wiek spisu: ${d2.spis && d2.spis.wiek} s`);
  check('panel: wiersz zamówienia z brakiem i przyciski „Buduj” / „Anuluj”', (await box.locator(`[data-fz-druk-wiersz="#${brakId}"]`).getAttribute('data-brak')) === '1' && (await box.locator(`[data-fz-druk-wiersz="#${brakId}"]`).textContent()).includes('999_Nie Ma') && (await box.locator('[data-fz-druk="buduj"]').count()) === 1 && (await box.locator('[data-fz-druk="anuluj"]').count()) === 1);
  await zrzut(box, 'druk-sprawdzenie.png');
  czeka = zadanie('fotozlecenia_build_bulk', 180000);
  await box.locator('[data-fz-druk="buduj"]').click();
  const bud = await wynik(await czeka);
  const b = bud.success ? bud.data : { bledy_lista: [] };
  check('„Buduj”: paczka z numerem z folderu zdjęcia, 2 pliki skopiowane, 1 błąd z nazwą pliku', bud.success === true && /^\d{2}Ż\d+$/.test(String(b.batch_number)) && b.copied === 2 && b.errors === 1 && b.bledy_lista.length === 1 && b.bledy_lista[0].includes('999_Nie Ma') && b.bledy_lista[0].includes(`#${brakId}`), JSON.stringify(bud));
  await page.waitForTimeout(3000);
  check('wynik z błędem zostaje na ekranie (bez przeładowania po 1,6 s), z nazwą pliku', (await stanBox()) === 'zbudowane' && (await box.locator('[data-fz-druk-bledy]').textContent()).includes('999_Nie Ma') && (await box.locator('[data-fz-druk="lista"]').count()) === 1, `stan=${await stanBox()}`);
  await zrzut(box, 'druk-zbudowane.png');
  await Promise.all([page.waitForNavigation(), box.locator('[data-fz-druk="lista"]').click()]);
  check('po odświeżeniu oba zamówienia mają numer paczki', (await wiersz(idZ).locator('.pjo-batch-badge').textContent()).includes(String(b.batch_number)) && (await wiersz(brakId).locator('.pjo-batch-badge').textContent()).includes(String(b.batch_number)), `paczka: ${b.batch_number}`);

  console.log('-- ✏️ zamówienie, które jest już w paczce --');
  dane = await edytuj(idZ);
  await page.fill('#pjo-m-selected .pjo-m-qty', '2');
  await page.locator('#pjo-m-selected .pjo-m-qty').dispatchEvent('change');
  zapis = await zapisz();
  check('zmiana ilości w zamówieniu z paczki: zapis mówi, że folder paczki się nie zmienił', zapis.odp.success === true && zapis.odp.data.zmiany.zmienione === 1 && String(zapis.odp.data.uwaga).includes(String(b.batch_number)), JSON.stringify(zapis.odp));

  await browser.close();
  console.log(`\nzamówienia: zwykłe #${idZ}, BRAK #${brakId}, RAW #${rawId}; paczka ${b.batch_number}`);
  console.log(`${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message); process.exit(1); });
