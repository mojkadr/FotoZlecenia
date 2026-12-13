// 2.19.0 w prawdziwym kokpicie — staging `foto.`, dane: tests/staging/druk-odbitki-staging.php prepare (wypisuje
// ODB/JPG/CZEKA/RAW _ID i _NUMER). Scenariusz z listy fotografa: „zaznacz wszystkie” w nagłówku → „Zbuduj NOWY folder
// druku”. W sprawdzeniu tabela ma tylko zamówienie z odbitką; same JPG, pliki RAW i nieopłacone stoją w linii „Poza
// paczką”. „Buduj” kopiuje jeden plik, a po odświeżeniu znacznik numeru wydruku ma tylko zamówienie z odbitką.
// Pliki na NAS-ie i rekord paczki czyta potem `druk-odbitki-staging.php stan`. Zrzut tylko panelu sprawdzenia (na liście
// stagingu są dane klientów z kopii produkcji).
// 2.19.1: STARY (odbitka, numer wydruku E2EFZ2191 z „poprzedniej paczki”) stoi w „Poza paczką — już w paczce” i po
// budowaniu zostaje ze starym numerem (serwer też go pomija, choć był zaznaczony). Druga runda „zaznacz wszystkie” →
// „Zbuduj NOWY”: nic do druku, ODB „już w paczce” z nowym numerem. „Dodaj” do tej samej paczki przyjmuje ODB
// (dokończenie paczki), STARY nie — tylko sprawdzenie, bez budowania.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/druk-odbitki.e2e.js <ciasteczka> <zrzuty> <ODB_ID> <ODB_NUMER> <JPG_ID> <JPG_NUMER> <CZEKA_ID> <CZEKA_NUMER> <RAW_ID> <RAW_NUMER> <STARY_ID> <STARY_NUMER> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, shots, odbId, odbNr, jpgId, jpgNr, czekaId, czekaNr, rawId, rawNr, staryId, staryNr, engine = 'edge'] = process.argv.slice(2);
const STARY_PACZKA = 'E2EFZ2191'; // druk-odbitki-staging.php
const HOST = 'foto.margol.xce.pl';
const LISTA = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-orders`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const rowne = (a, b) => JSON.stringify(a) === JSON.stringify(b);

(async () => {
  if (![odbId, jpgId, czekaId, rawId, staryId].every((id) => /^\d+$/.test(String(id)))) throw new Error('podaj *_ID i *_NUMER z `prepare`');
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.dismiss());
  const bledyJs = [];
  // Firefox: rdzeń WP zgłasza „uncaught exception: Object”, gdy odświeżenie po „Buduj” przerwie jego `users/me`
  // (wzór z fotozlecenia-panel.e2e.js). Odsiew po jednym takim błędzie na przerwane żądanie; parowanie na końcu,
  // bo `pageerror` bywa przed `requestfailed`. Każdy inny błąd i nadwyżka „Object” bez pary oblewa test.
  let przerwaneUsersMe = 0;
  const bledyObject = [];
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) przerwaneUsersMe++; });
  page.on('pageerror', (e) => {
    if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '')) { bledyObject.push(`${page.url()} Object`); return; }
    bledyJs.push(`${e.message} ${(e.stack || '').split('\n')[0]}`);
  });

  const galeria = (id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
  const woo = (id) => page.locator(`.pjo-orders-table > tbody > tr:has(input.pjo-pack-cb[value="${id}"])`);
  const otworzListe = async () => {
    for (let proba = 0; ; proba++) {
      // Po zbudowaniu strona sama się odświeża — przeglądarka przerywa wtedy nawigację testu; czekamy i ponawiamy.
      try { await page.goto(LISTA); break; } catch (e) {
        if (proba >= 3 || !/NS_BINDING_ABORTED|ERR_ABORTED|interrupted by another navigation/.test(e.message)) throw e;
        await page.waitForLoadState('load').catch(() => {});
      }
    }
    if (new URL(page.url()).hostname !== HOST || !(await page.locator('#pjo-select-all').count())) throw new Error(`to nie lista stagingu: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
  };

  console.log(`-- „zaznacz wszystkie” → „Zbuduj NOWY folder druku” (${engine}) --`);
  await otworzListe();
  const wierszeTestu = [await galeria(odbId).count(), await galeria(jpgId).count(), await galeria(czekaId).count(), await woo(rawId).count(), await woo(staryId).count()];
  check('na liście jest wszystkich 5 zamówień testu (ODB, JPG, CZEKA, RAW, STARY)', rowne(wierszeTestu, [1, 1, 1, 1, 1]), JSON.stringify(wierszeTestu));
  const box = page.locator('#pjo-druk-sprawdzenie');
  const poza = async (powod) => box.locator(`[data-fz-druk-poza-powod="${powod}"] [data-fz-druk-poza-numer]`).allInnerTexts();
  // „Już w paczce” z numerem paczki przy zamówieniu: [„#123 (🖨 26X1)”, …].
  const wPaczce = async () => box.locator('[data-fz-druk-poza-powod="już w paczce"]').evaluate((el) => el.textContent).catch(() => '');
  const sprawdz = async (przycisk, opis) => {
    await page.check('#pjo-select-all');
    const zaznaczenie = await page.evaluate(() => [document.querySelectorAll('.pjo-pack-cb').length, document.querySelectorAll('.pjo-pack-cb:checked').length]);
    check(`${opis}: „zaznacz wszystkie” zaznacza każdy wiersz na stronie`, zaznaczenie[0] >= 5 && zaznaczenie[0] === zaznaczenie[1], JSON.stringify(zaznaczenie));
    await page.click(przycisk);
    await page.waitForFunction(() => ['sprawdzone', 'blad'].includes(document.getElementById('pjo-druk-sprawdzenie').getAttribute('data-fz-druk-stan')), null, { timeout: 180000 });
    const stan = await box.getAttribute('data-fz-druk-stan');
    check(`${opis}: sprawdzenie bez błędu`, 'sprawdzone' === stan, (await box.innerText()).slice(0, 200));
    return box.locator('[data-fz-druk-wiersz]').evaluateAll((w) => w.map((e) => e.getAttribute('data-fz-druk-wiersz')));
  };
  const wTabeli = await sprawdz('#pjo-pack-build', 'runda 1');
  check('tabela paczki: tylko zamówienie z odbitką (ODB)', rowne(wTabeli, [`#${odbNr}`]), JSON.stringify(wTabeli));
  const bez = await poza('bez odbitek');
  check('„Poza paczką — bez odbitek”: same JPG i pliki RAW', bez.includes(`#${jpgNr}`) && bez.includes(`#${rawNr}`) && !bez.includes(`#${odbNr}`), JSON.stringify(bez));
  const niezapl = await poza('nieopłacone');
  check('„Poza paczką — nieopłacone”: zamówienie czekające na wpłatę', niezapl.includes(`#${czekaNr}`), JSON.stringify(niezapl));
  const juz1 = await wPaczce();
  check('„Poza paczką — już w paczce” (2.19.1): STARY z numerem poprzedniej paczki', juz1.includes(`#${staryNr} (🖨 ${STARY_PACZKA})`), juz1);
  const buduj = box.locator('[data-fz-druk="buduj"]');
  check('„Buduj” liczy wyłącznie odbitkę: 1 plik', (await buduj.count()) === 1 && /\(1 plik\.\)/.test(await buduj.innerText()), (await buduj.count()) ? await buduj.innerText() : 'brak przycisku');
  if (shots) await box.screenshot({ path: path.join(shots, `druk-odbitki-sprawdzenie-${engine}.png`) });

  console.log('-- „Buduj” --');
  if (await buduj.count()) {
    await buduj.click();
    await page.waitForFunction(() => ['zbudowane', 'blad'].includes(document.getElementById('pjo-druk-sprawdzenie')?.getAttribute('data-fz-druk-stan')), null, { timeout: 300000 }).catch(() => {});
    const numer = await box.locator('[data-fz-druk-numer]').innerText().catch(() => '');
    const skopiowane = await box.locator('[data-fz-druk-skopiowane]').innerText().catch(() => '');
    check('paczka zbudowana: 1 skopiowany plik', '1' === skopiowane.trim(), `numer=${numer} skopiowane=${skopiowane} — ${(await box.innerText().catch(() => '')).slice(0, 200)}`);
    console.log(`     numer wydruku: ${numer}`);
    await page.waitForEvent('load', { timeout: 15000 }).catch(() => {}); // Bez błędów strona odświeża się po 1,6 s.
    await otworzListe();
    const znacznik = async (wiersz) => wiersz.locator('[data-fz-w-paczce], .pjo-batch-badge').allInnerTexts();
    const odbZ = await znacznik(galeria(odbId));
    check('po odświeżeniu: ODB ma numer wydruku', odbZ.length === 1 && odbZ[0].includes(numer.trim()), JSON.stringify(odbZ));
    const bezZ = [await znacznik(galeria(jpgId)), await znacznik(galeria(czekaId)), await znacznik(woo(rawId))];
    check('po odświeżeniu: JPG, CZEKA i RAW bez numeru wydruku', bezZ.every((z) => z.length === 0), JSON.stringify(bezZ));
    const staryZ = await znacznik(woo(staryId));
    check('po odświeżeniu: STARY dalej z numerem poprzedniej paczki (serwer go pominął)', staryZ.length === 1 && staryZ[0].includes(STARY_PACZKA) && !staryZ[0].includes(numer.trim()), JSON.stringify(staryZ));

    console.log('-- runda 2: znowu „zaznacz wszystkie” → „Zbuduj NOWY folder druku” (2.19.1) --');
    const wTabeli2 = await sprawdz('#pjo-pack-build', 'runda 2');
    check('runda 2: tabela pusta, „nie ma czego drukować”, bez „Buduj”', wTabeli2.length === 0 && (await box.locator('[data-fz-druk-pusto]').count()) === 1 && (await box.locator('[data-fz-druk="buduj"]').count()) === 0, JSON.stringify(wTabeli2));
    const juz2 = await wPaczce();
    check('runda 2: ODB „już w paczce” z numerem z rundy 1, STARY ze starym', juz2.includes(`#${odbNr} (🖨 ${numer.trim()})`) && juz2.includes(`#${staryNr} (🖨 ${STARY_PACZKA})`), juz2);
    if (shots) await box.screenshot({ path: path.join(shots, `druk-odbitki-runda2-${engine}.png`) });
    await box.locator('[data-fz-druk="anuluj"]').click();

    console.log('-- „Dodaj” do paczki z rundy 1: dokończenie przyjmuje jej zamówienie (tylko sprawdzenie) --');
    await page.selectOption('#pjo-append-batch', numer.trim()); // Brak paczki na liście = błąd testu, nie ciche „Dodaj” bez celu.
    const wTabeli3 = await sprawdz('#pjo-pack-append', 'dodaj');
    check('„Dodaj” do tej samej paczki: ODB w tabeli (dokończenie), STARY dalej „już w paczce”', rowne(wTabeli3, [`#${odbNr}`]) && (await wPaczce()).includes(`#${staryNr} (🖨 ${STARY_PACZKA})`), `${JSON.stringify(wTabeli3)} ${await wPaczce()}`);
    await box.locator('[data-fz-druk="anuluj"]').click();
  }
  const bezPary = bledyObject.slice(przerwaneUsersMe);
  if (bledyObject.length) console.log(`     „uncaught exception: Object” rdzenia: ${bledyObject.length}, przerwane users/me: ${przerwaneUsersMe}`);
  check('bez błędów JS na liście', bledyJs.length === 0 && bezPary.length === 0, [...bledyJs, ...bezPary.map((b) => `${b} (bez przerwanego users/me)`)].join(' | '));

  await browser.close();
  console.log(fails ? `WYNIK: ${fails} FAIL` : 'WYNIK: wszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD TESTU:', e.message); process.exit(2); });
