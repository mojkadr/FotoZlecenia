// Zamówienie z kilku sesji (FotoZlecenia 2.20.0 + FotoWybór 0.3.0) w prawdziwym kokpicie na stagingu `foto.`.
// Dane: zamówienie z dwóch sesji złożone testem FotoPanelu (`e2e-kasa.ps1 -Test rodzic0300`); id obu części wypisuje
// `wp eval-file ~/rodzic-0300.php stan` (linie „część: id=…”), pierwsza część = niższe id.
//   lista: obie części z tym samym numerem, znacznik „część 1 z 2” / „część 2 z 2” z kwotą całej wpłaty (45,00 zł);
//   link w znaczniku → lista zawężona do numeru, dalej obie części;
//   „Potwierdź wpłatę” przy DRUGIEJ części: pytanie mówi o 2 sesjach i całej kwocie → opłacone obie części;
//   dokument sprzedaży (gdy dokumenty są włączone): przy drugiej części tylko odsyłacz do pierwszej;
//   folder druku: zaznaczona sama druga część → sprawdzenie pokazuje obie, pierwsza z uwagą „Dołożona sama”.
//   Test NIE klika „Buduj” (paczka na NAS-ie wymagałaby osobnego sprzątania) — budowanie woła tę samą funkcję co
//   sprawdzenie, a nazwy plików części pilnują testy jednostkowe z kontrolą negatywną.
// Kontrola negatywna: jako ID_2 podaj zamówienie z jednej sesji — sprawdzenia numeru i znacznika MAJĄ paść.
//   tests\staging\e2e-zlecenia.ps1 czesci <ciasteczka> <zrzuty> <ID_1> <ID_2> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const PAGE = 'https://foto.margol.xce.pl/wp-admin/admin.php?page=fotozlecenia-orders';
const [cookieFile, shotDir, id1, id2, engine = 'edge'] = process.argv.slice(2);
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const zl = (t) => String(t).replace(/ /g, ' ').replace(/\s+/g, ' ').trim();

(async () => {
  fs.mkdirSync(shotDir, { recursive: true });
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  const errors = [];
  const dialogs = [];
  // Firefox: rdzeń WP zgłasza „uncaught exception: Object”, gdy nawigacja przerwie jego `users/me` (wzór z
  // druk-odbitki.e2e.js). Odsiew po jednym takim błędzie na przerwane żądanie, parowanie na końcu; każdy inny
  // błąd i nadwyżka „Object” bez pary oblewa test.
  let przerwaneUsersMe = 0;
  const bledyObject = [];
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) przerwaneUsersMe++; });
  page.on('pageerror', (e) => {
    if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '')) { bledyObject.push(`${page.url()} Object`); return; }
    errors.push(e.message);
  });
  page.on('dialog', (d) => { dialogs.push(d.message()); d.accept(); });
  const row = (id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
  const znacznik = async (id) => ({ czesc: await row(id).locator('[data-fz-czesc]').getAttribute('data-fz-czesc').catch(() => null), tekst: zl(await row(id).locator('[data-fz-czesc]').innerText().catch(() => '')) });

  console.log(`-- części jednego zamówienia na liście (${engine}) --`);
  await page.goto(PAGE);
  check('obie części są na liście', 1 === await row(id1).count() && 1 === await row(id2).count(), `${await row(id1).count()} / ${await row(id2).count()}`);
  const numer = await row(id1).getAttribute('data-fz-numer').catch(() => null);
  check('obie części mają ten sam numer zamówienia', !!numer && numer === await row(id2).getAttribute('data-fz-numer').catch(() => null), String(numer));
  const [z1, z2] = [await znacznik(id1), await znacznik(id2)];
  check('znacznik: „część 1 z 2” i „część 2 z 2”', '1/2' === z1.czesc && '2/2' === z2.czesc && z1.tekst.startsWith('część 1 z 2') && z2.tekst.startsWith('część 2 z 2'), `${z1.tekst} | ${z2.tekst}`);
  check('przy każdej części kwota całej wpłaty (45,00 zł)', /wpłata razem 45,00 zł/.test(z1.tekst) && /wpłata razem 45,00 zł/.test(z2.tekst), `${z1.tekst} | ${z2.tekst}`);
  await page.screenshot({ path: path.join(shotDir, `czesci-lista-${engine}.png`) });

  await Promise.all([page.waitForNavigation(), row(id2).locator('[data-fz-czesc] a').click()]);
  const poNumerze = await page.locator('tr[data-fz-galeria-wiersz]').evaluateAll((rows) => rows.map((r) => r.getAttribute('data-fz-galeria-wiersz')));
  check('link w znaczniku → lista z obiema częściami tego numeru', new URL(page.url()).searchParams.get('search') === numer && poNumerze.includes(String(id1)) && poNumerze.includes(String(id2)), `${page.url()} | ${poNumerze.join()}`);

  console.log('-- jedna wpłata za obie części --');
  check('przed wpłatą obie części czekają', 1 === await row(id1).locator('[data-fz-stan-galerii="pending"]').count() && 1 === await row(id2).locator('[data-fz-stan-galerii="pending"]').count());
  await Promise.all([page.waitForNavigation(), row(id2).locator('[data-fz-potwierdz]').click()]);
  check('pytanie przy części: 2 sesje i cała kwota', dialogs.some((d) => d.includes(`#${numer}`) && /z 2 sesji na 45,00 zł/.test(zl(d))), dialogs.join(' | '));
  const komunikat = zl(await page.locator('[data-fz-komunikat]').innerText().catch(() => ''));
  check('komunikat: opłacone są wszystkie części', /potwierdzona/.test(komunikat) && /opłacone są wszystkie części/.test(komunikat), komunikat);
  await page.goto(`${PAGE}&search=${encodeURIComponent(numer || '')}`);
  check('po wpłacie przy drugiej części opłacone są obie', 1 === await row(id1).locator('[data-fz-stan-galerii="paid"]').count() && 1 === await row(id2).locator('[data-fz-stan-galerii="paid"]').count());

  // Dokumenty w użyciu = przy pierwszej części jest panel dokumentu (bez podłączonego Kwitka i bez dokumentów nie ma go wcale).
  const odsylacz = await row(id2).locator('[data-fz-dok-czesc]').count();
  const dokWUzyciu = (await page.locator(`[data-fz-dok="galeria:${id1}"]`).count()) > 0;
  if (dokWUzyciu) {
    check('dokumenty w użyciu: przy drugiej części tylko odsyłacz do pierwszej', 1 === odsylacz && 0 === await row(id2).locator('[data-fz-dok-znacznik]').count() && 0 === await row(id1).locator('[data-fz-dok-czesc]').count() && 0 === await page.locator(`[data-fz-dok="galeria:${id2}"]`).count());
  } else {
    check('dokumenty wyłączone: przy drugiej części nie ma odsyłacza do dokumentu', 0 === odsylacz && 0 === await page.locator('[data-fz-dok-czesc-opis]').count(), `odsyłaczy: ${odsylacz}`);
  }
  await page.screenshot({ path: path.join(shotDir, `czesci-oplacone-${engine}.png`) });

  console.log('-- folder druku: zaznaczona jedna część, sprawdzenie pokazuje całą wpłatę (bez „Buduj”) --');
  await row(id2).locator('input.pjo-pack-cb').check();
  await page.click('#pjo-pack-build');
  await page.waitForFunction(() => ['sprawdzone', 'blad'].includes(document.getElementById('pjo-druk-sprawdzenie')?.getAttribute('data-fz-druk-stan')), null, { timeout: 180000 }).catch(() => {});
  const box = page.locator('#pjo-druk-sprawdzenie');
  const wDruku = await box.locator('[data-fz-druk-wiersz]').evaluateAll((w) => w.map((e) => ({ numer: e.getAttribute('data-fz-druk-wiersz'), gotowe: e.getAttribute('data-gotowe'), tekst: e.textContent })));
  const czescDruku = (n) => wDruku.find((w) => w.numer.startsWith(`#${numer} · część ${n} z 2`));
  check('sprawdzenie druku: w tabeli paczki obie części', 2 === wDruku.length && !!czescDruku(1) && !!czescDruku(2), `${await box.getAttribute('data-fz-druk-stan')} | ${wDruku.map((w) => w.numer).join(' | ')}`);
  check('część niezaznaczona dołożona sama (uwaga tylko przy niej)', /Dołożona sama/.test(czescDruku(1)?.tekst || '') && !/Dołożona sama/.test(czescDruku(2)?.tekst || 'Dołożona sama'), wDruku.map((w) => w.tekst).join(' | ').slice(0, 300));
  check('obie części mają plik gotowy do druku', wDruku.length > 0 && wDruku.every((w) => Number(w.gotowe) >= 1), wDruku.map((w) => w.gotowe).join());
  await box.screenshot({ path: path.join(shotDir, `czesci-druk-${engine}.png`) }).catch(() => {});
  await box.locator('[data-fz-druk="anuluj"]').click().catch(() => {});
  const bezPary = bledyObject.slice(przerwaneUsersMe);
  if (bledyObject.length) console.log(`     „uncaught exception: Object” rdzenia: ${bledyObject.length}, przerwane users/me: ${przerwaneUsersMe}`);
  check('0 błędów JS', 0 === errors.length && 0 === bezPary.length, errors.concat(bezPary).join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
