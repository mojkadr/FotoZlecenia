// 2.17.0 w prawdziwym kokpicie — staging `foto.`, dane: tests/staging/sciezki-duble-staging.php prepare (wypisuje IDS=…).
//   foldery   — FotoPanel → Połączenie z NAS ma pola „Folder plików RAW” i „Folder druku” FotoZleceń; zmiana folderu
//               druku tam obowiązuje w FotoZleceniach; w Ustawieniach FotoZleceń pól ścieżek nie ma (jest podgląd
//               z odsyłaczem), a zapis zakładki ich nie rusza. Test przywraca folder druku sprzed próby.
//   duble     — znaczek „⧉ dubel” tylko przy identycznych zamówieniach tego samego klienta; wpłata przy wyłączonym
//               automacie niczego nie usuwa (dubel trafia na pasek zaległych); po włączeniu automatu wpłata przenosi
//               nieopłacone duble do kosza, a inna ilość, inny klient i zamówienie z paczki druku zostają;
//               „Przenieś do kosza” na pasku sprząta zaległe; drugi komplet (założony po wpłacie) zostaje.
// Stan w bazie czyta potem `sciezki-duble-staging.php stan`. Zrzuty tylko formularza folderów, podglądu i paska.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/sciezki-duble.e2e.js <ciasteczka> <zrzuty> <IDS> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, shots, idsArg, engine = 'edge'] = process.argv.slice(2);
const HOST = 'foto.margol.xce.pl';
const ADMIN = `https://${HOST}/wp-admin/admin.php`;
const NAS = `${ADMIN}?page=fotopanel-nas`;
const USTAW = `${ADMIN}?page=fotozlecenia-settings`;
const LISTA = `${ADMIN}?page=fotozlecenia-orders&per_page=200`;
const AJAX = `https://${HOST}/wp-admin/admin-ajax.php`;
const TEST_DRUK = '/MójKadr/_Testy/TEST druk';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const ids = Object.fromEntries(String(idsArg || '').split(',').map((p) => p.split('=')));
  const potrzebne = ['P', 'A', 'B', 'C', 'D', 'E', 'W1', 'W2', 'N1', 'N2'];
  if (!potrzebne.every((k) => /^\d+$/.test(String(ids[k])))) throw new Error('podaj IDS z `prepare` (P=…,A=…,…)');
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.dismiss());
  page.setDefaultNavigationTimeout(90000); // Ekran połączenia z NAS-em i lista zamówień na stagingu bywają wolne.

  const idz = async (adres, znak) => {
    await page.goto(adres);
    if (new URL(page.url()).hostname !== HOST || !(await page.locator(znak).count())) throw new Error(`to nie ekran stagingu: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
  };
  const ile = (sel) => page.locator(sel).count();
  const zapiszForm = (przycisk) => Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator(przycisk).click()]);
  const zrzut = async (sel, nazwa) => { if (await ile(sel)) await page.locator(sel).first().screenshot({ path: path.join(shots, `${nazwa}-${engine}.png`) }); };
  const pole = (klucz) => page.locator(`tr[data-qnap-folder="${klucz}"] input.regular-text`);
  const wiersz = (id) => page.locator(`.pjo-orders-table > tbody > tr:has(input.pjo-pack-cb[value="${id}"])`);
  const pasek = async () => ((await ile('[data-fz-duble-pasek]')) ? page.locator('[data-fz-duble-pasek]').innerText() : '');
  const zmienStatus = async (id, status) => {
    const odp = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('fotozlecenia_update_order_field'), { timeout: 60000 });
    await wiersz(id).locator('select.pjo-inline-edit[data-field="status"]').selectOption(status);
    return (await odp).json();
  };
  const oplac = (id) => zmienStatus(id, 'wc-processing');

  console.log('-- foldery: FotoPanel → Połączenie z NAS --');
  await idz(NAS, '#wpadminbar');
  const sa = (await pole('fz_raw').count()) === 1 && (await pole('fz_druk').count()) === 1;
  check('FotoPanel pokazuje pola „Folder plików RAW” i „Folder druku” FotoZleceń', sa, `fz_raw=${await pole('fz_raw').count()} fz_druk=${await pole('fz_druk').count()}`);
  let drukPrzed = null;
  if (sa) {
    const etykiety = await page.locator('tr[data-qnap-folder="fz_raw"] th, tr[data-qnap-folder="fz_druk"] th').allInnerTexts();
    check('etykiety pól', etykiety.join('|') === 'Folder plików RAW|Folder druku', etykiety.join('|'));
    check('opis „Folderu z sesjami” mówi, że FotoZlecenia szukają tam zdjęć', (await page.locator('tr[data-qnap-folder="sessions"] .description').innerText()).includes('FotoZlecenia szukają tu zdjęć'));
    const zapis = await page.locator('tr[data-qnap-folder="fz_druk"] [data-fp-check], tr[data-qnap-folder="fz_raw"] [data-fp-check]').evaluateAll((els) => els.map((e) => e.getAttribute('data-write')).join(''));
    check('„Sprawdź” przy folderze druku próbuje zapisu, przy folderze RAW tylko odczytu', zapis === '01', zapis);
    drukPrzed = await pole('fz_druk').inputValue();
    check('folder druku przeniesiony z ustawień FotoZleceń (nie jest pusty)', drukPrzed.startsWith('/'), drukPrzed);
    try {
      await pole('fz_druk').fill(TEST_DRUK);
      await page.locator('tr[data-qnap-folder="fz_druk"] [data-fp-check]').click();
      const wynik = page.locator('tr[data-qnap-folder="fz_druk"] [data-fp-check-result]');
      await page.waitForFunction((el) => el && el.textContent.trim().length > 5 && !el.textContent.includes('Sprawdzam'), await wynik.elementHandle(), { timeout: 60000 });
      check('„Sprawdź”: konto może zapisywać w folderze druku', (await wynik.innerText()).includes('konto może w nim zapisywać'), await wynik.innerText());
      await zapiszForm('[data-qnap-folders-save]');
      check('„Zapisz foldery”: komunikat i nowa wartość w polu', (await ile('[data-qnap-folders-saved]')) === 1 && (await pole('fz_druk').inputValue()) === TEST_DRUK, await pole('fz_druk').inputValue());
      await zrzut('form[data-qnap-folders]', 'foldery-fotopanel');

      console.log('-- foldery: FotoZlecenia → Ustawienia → NAS i ścieżki --');
      await idz(`${USTAW}&tab=qnap`, '#qnap_print_formats');
      check('pól ścieżek w FotoZleceniach nie ma', (await ile('#qnap_share_path, #qnap_source_path, #qnap_raw_path, #qnap_print_build_path, #pjo-qnap-browse')) === 0);
      check('podgląd pokazuje folder druku ustawiony w FotoPanelu', (await ile('[data-fz-folder="druk"]')) === 1 && (await page.locator('[data-fz-folder="druk"]').innerText()) === TEST_DRUK);
      check('odsyłacz prowadzi do FotoPanel → Połączenie z NAS', String(await page.locator('[data-fz-foldery-fotopanel] a').getAttribute('href')).includes('page=fotopanel-nas'));
      await zrzut('[data-fz-foldery-fotopanel]', 'foldery-fotozlecenia');
      await zapiszForm('#submit');
      // Czy zapis nie ruszył też opcji własnej FotoZleceń, pokazuje `stan` (wiersz „opcja własna”).
      check('„Zapisz zmiany” w FotoZleceniach nie rusza folderów', (await page.locator('[data-fz-folder="druk"]').innerText()) === TEST_DRUK && (await ile('.notice-success, .updated')) > 0, `${await page.locator('[data-fz-folder="druk"]').innerText()} | komunikatów: ${await ile('.notice-success, .updated')}`);
    } finally {
      await idz(NAS, '#wpadminbar');
      await pole('fz_druk').fill(drukPrzed);
      await zapiszForm('[data-qnap-folders-save]');
      check('folder druku przywrócony po próbie', (await pole('fz_druk').inputValue()) === drukPrzed, await pole('fz_druk').inputValue());
    }
  } else {
    await idz(`${USTAW}&tab=qnap`, '#qnap_print_formats');
    check('pól ścieżek w FotoZleceniach nie ma', (await ile('#qnap_share_path, #qnap_source_path, #qnap_raw_path, #qnap_print_build_path, #pjo-qnap-browse')) === 0);
  }

  console.log('-- duble: znaczki na liście --');
  await idz(LISTA, '#pjo-add-manual');
  check('zamówienia testu są na liście', (await Promise.all(potrzebne.map((k) => wiersz(ids[k]).count()))).every((n) => n === 1));
  const blizniaki = async (id) => ((await wiersz(id).locator('.fz-dubel').count()) ? String(await wiersz(id).locator('.fz-dubel').getAttribute('data-fz-dubel')).split(',').sort() : null);
  const oczekiwane = [ids.P, ids.B, ids.E].sort();
  check('znaczek „⧉ dubel” przy A wskazuje identyczne zamówienia tego klienta (P, B, E)', JSON.stringify(await blizniaki(ids.A)) === JSON.stringify(oczekiwane), JSON.stringify(await blizniaki(ids.A)));
  check('inna ilość (C) i inny klient (D) bez znaczka dubla', (await blizniaki(ids.C)) === null && (await blizniaki(ids.D)) === null);
  check('dawny znaczek nazywa się „ten sam klient”', (await wiersz(ids.C).locator('.pjo-dup-badge:not(.fz-dubel)').innerText().catch(() => '')).includes('ten sam klient'));
  check('drugi komplet (N2, założony po wpłacie za N1) ma znaczek, ale nie jest zbędnym dublem', (await wiersz(ids.N2).locator('.fz-dubel').count()) === 1 && (await wiersz(ids.N2).locator('.fz-dubel-zbedny').count()) === 0);
  const przedWplata = await pasek();
  check('pasek zaległych nie wymienia zamówień testu przed wpłatą', !potrzebne.some((k) => przedWplata.includes(`#${ids[k]} (`)), przedWplata);

  console.log('-- duble: wpłata przy wyłączonym automacie --');
  let odp = await oplac(ids.W1);
  check('zmiana statusu W1 na „w trakcie realizacji” przyjęta', odp.success === true, JSON.stringify(odp).slice(0, 160));
  await idz(LISTA, '#pjo-add-manual');
  check('automat wyłączony: nieopłacony dubel (W2) zostaje na liście, wyszarzony', (await wiersz(ids.W2).count()) === 1 && (await wiersz(ids.W2).locator('.fz-dubel-zbedny').count()) === 1);
  check('pasek zaległych: W2 jest dublem opłaconego W1', (await pasek()).includes(`#${ids.W2} (opłacone: #${ids.W1})`), await pasek());
  check('pasek nie proponuje drugiego kompletu (N2)', !(await pasek()).includes(`#${ids.N2} `));

  console.log('-- duble: włączenie automatu (Ustawienia → Firma) --');
  await idz(USTAW, '#company_name');
  check('przełącznik automatu jest i jest wyłączony', (await ile('[data-fz-duble-auto]')) === 1 && !(await page.locator('[data-fz-duble-auto]').isChecked().catch(() => true)));
  if (await ile('[data-fz-duble-auto]')) {
    await page.locator('[data-fz-duble-auto]').check();
    await zapiszForm('#submit');
    check('po zapisie przełącznik zostaje włączony', await page.locator('[data-fz-duble-auto]').isChecked());
  }

  console.log('-- duble: wpłata przy włączonym automacie --');
  await idz(LISTA, '#pjo-add-manual');
  odp = await oplac(ids.P);
  check('zmiana statusu P na „w trakcie realizacji” przyjęta', odp.success === true, JSON.stringify(odp).slice(0, 160));
  await idz(LISTA, '#pjo-add-manual');
  check('nieopłacone duble (A, B) zniknęły z listy', (await wiersz(ids.A).count()) === 0 && (await wiersz(ids.B).count()) === 0, `A=${await wiersz(ids.A).count()} B=${await wiersz(ids.B).count()}`);
  check('opłacone P, inna ilość (C), inny klient (D) i zamówienie z paczki druku (E) zostają', (await Promise.all([ids.P, ids.C, ids.D, ids.E].map((id) => wiersz(id).count()))).join('') === '1111');
  check('pasek: dubel z paczki druku (E) zostaje do ręcznej decyzji', (await ile('[data-fz-duble-pominiete]')) === 1 && (await page.locator('[data-fz-duble-pominiete]').innerText()).includes(`#${ids.E} (opłacone: #${ids.P})`), await pasek());
  await zrzut('[data-fz-duble-pasek]', 'pasek-dubli');

  console.log('-- duble: status opłaconego zamówienia przestawiony tam i z powrotem --');
  const wstecz = await zmienStatus(ids.N1, 'wc-on-hold');
  await idz(LISTA, '#pjo-add-manual');
  odp = await oplac(ids.N1);
  check('N1 (opłacone godzinę temu): „wstrzymane” i znowu „w trakcie realizacji”', wstecz.success === true && odp.success === true);
  await idz(LISTA, '#pjo-add-manual');
  check('drugi komplet (N2), założony po wpłacie za N1, zostaje na liście', (await wiersz(ids.N2).count()) === 1 && (await wiersz(ids.N2).locator('.fz-dubel-zbedny').count()) === 0);

  console.log('-- duble: „Przenieś do kosza” na pasku --');
  const bezNonce = await (await ctx.request.post(AJAX, { form: { action: 'fotozlecenia_duble_do_kosza' } })).text();
  check('żądanie bez nonce odpada', !bezNonce.includes('"success":true'), bezNonce.slice(0, 80));
  if (await ile('[data-fz-duble-kosz]')) {
    const kosz = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('fotozlecenia_duble_do_kosza'), { timeout: 60000 });
    await page.locator('[data-fz-duble-kosz]').click();
    const wynik = await (await kosz).json();
    check('przycisk: do kosza przeniesiono 1 zamówienie (W2), bez błędów', wynik.success === true && wynik.data.tekst === 'Do kosza przeniesiono: 1.' && wynik.data.bledy === 0, JSON.stringify(wynik).slice(0, 200));
    await page.waitForLoadState('load').catch(() => {});
  } else {
    check('przycisk „Przenieś do kosza” jest na pasku', false, await pasek());
  }
  await idz(LISTA, '#pjo-add-manual');
  check('zaległy dubel (W2) zniknął, a W1, E i drugi komplet (N1, N2) zostają', (await wiersz(ids.W2).count()) === 0 && (await Promise.all([ids.W1, ids.E, ids.N1, ids.N2].map((id) => wiersz(id).count()))).join('') === '1111');
  check('na pasku nie ma już nic do przeniesienia', (await ile('[data-fz-duble-kosz]')) === 0);

  await browser.close();
  console.log(`\n${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message); process.exit(1); });
