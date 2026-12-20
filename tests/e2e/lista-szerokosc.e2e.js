// 2.22.1 — lista zamówień mieści się w oknie przeglądarki: strona nie przewija się w bok ani przy zwiniętych, ani przy
// rozwiniętych wierszach, ani po kliknięciu ✉ (zgłoszenie: przy powiększeniu 125% lista była szersza niż okno i ✉
// przesuwał widok w prawo). Stronę składa tests/e2e/lista-strona.php z prawdziwego nagłówka, stylów i wierszy listy.
// Sprawdza:
//   1. okna 1920, 1522 (ekran 1920 px przy powiększeniu 125%) i 1280 px: brak poziomego przewijania strony przy
//      zwiniętych i rozwiniętych wierszach; okno wiadomości zaczyna się w linii kolumny „Kwota”, najwyżej 470 px
//      szerokości (prośba właściciela: okno w jednej linii z początkiem kolumny kwoty);
//   2. kliknięcie ✉ przy 1522 px: kursor w polu treści, widok nie przesunął się w bok, pole całe na ekranie; długi
//      adres klienta zajmuje linię sam, lista „Szablon:” schodzi pod niego i nic nie wystaje poza okno wiadomości;
//   3. lista ściśnięta do minimum: przyciski akcji się zawijają, długi e-mail się łamie, lista statusu ma najwyżej 150 px.
//   php tests/e2e/lista-strona.php > <strona.html>
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/lista-szerokosc.e2e.js <strona.html> [edge|firefox]
const fs = require('fs');
const { chromium, firefox } = require('playwright-core');

const [plik, engine = 'edge'] = process.argv.slice(2);
const ADRES = 'http://fotozlecenia.test/';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  if (!plik || !fs.existsSync(plik)) throw new Error('podaj plik strony z `php tests/e2e/lista-strona.php`');
  const html = fs.readFileSync(plik, 'utf8');
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const page = await (await browser.newContext()).newPage();
  const bledyJs = [];
  page.on('pageerror', (e) => bledyJs.push(e.message));
  await page.route('http://fotozlecenia.test/**', (route) => {
    if (!route.request().url().includes('admin-ajax.php')) return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
    const data = { historia: '<p class="fz-wiad-pusto" data-fz-wiad-pusto>Nie było jeszcze wiadomości do klienta.</p>', do: 'aleksandra.nowakowska@poczta-testowa.example' };
    return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data }) });
  });
  await page.goto(ADRES);
  // Trzy klatki: po rozwinięciu wiersza skrypt listy liczy położenie okna wiadomości w następnej klatce.
  const klatki = () => page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(r)))));
  // Rozwijanie wiersza jak w skrypcie listy: wiersz pozycji dostaje `display:table-row` (zwinięcie: `none`).
  const rozwin = (jak) => page.evaluate((d) => document.querySelectorAll('.pjo-line-items-row').forEach((r) => { r.style.display = d; }), jak);
  const pomiar = () => page.evaluate(() => {
    const d = document.documentElement, t = document.querySelector('.pjo-orders-table'), o = document.querySelector('#pjo-items-9201 [data-fz-wiad]'), w = document.querySelector('#pjo-items-9201 > td');
    const r = o.getBoundingClientRect(), rw = w.getBoundingClientRect(), k = document.querySelector('thead [data-fz-kol-kwota]');
    return { przelew: d.scrollWidth - d.clientWidth, blok: document.getElementById('fz-lista').clientWidth, tabela: t.offsetWidth, oknoSzer: Math.round(r.width), oknoOd: Math.round(r.left), kwotaOd: k ? Math.round(k.getBoundingClientRect().left) : -1, wierszOd: Math.round(rw.left) };
  });

  console.log('-- lista mieści się w oknie przeglądarki --');
  const wierszy = await page.locator('.pjo-orders-table > tbody > tr:not(.pjo-line-items-row)').count();
  check('strona ma wiersze każdego rodzaju: sklep, spoza sklepu, galeria (opłacone i czekające), archiwum', wierszy === 5 && await page.locator('.pjo-akcje').count() === 2 && await page.locator('[data-fz-galeria-wiersz]').count() === 2 && await page.locator('[data-fz-archiwum-wiersz]').count() === 1, String(wierszy));
  // 2.24.0: czekające na wpłatę, choć klient zapłacił już za nowe — znaczek w kolumnie stanu (najdłuższy tekst w niej).
  const znaczek = await page.locator('[data-fz-galeria-wiersz="32"] [data-fz-zastapione="346,347"]').innerText().catch(() => '');
  check('czekające na wpłatę ze znaczkiem „Prawdopodobnie zastąpione przez #346, #347”', znaczek.includes('Prawdopodobnie zastąpione przez #346, #347 (opłacone 14.12)'), znaczek);
  for (const szer of [1920, 1522, 1280]) {
    await page.setViewportSize({ width: szer, height: 900 });
    await klatki();
    const zw = await pomiar();
    check(`okno ${szer} px, wiersze zwinięte: strona nie przewija się w bok, lista nie szersza niż jej miejsce`, zw.przelew === 0 && zw.tabela <= zw.blok, JSON.stringify(zw));
    // Chwila rozwinięcia: pomiar w tym samym zadaniu co rozwinięcie, zanim cokolwiek zdąży się przeliczyć w następnej klatce.
    const wChwili = await page.evaluate(() => {
      document.querySelectorAll('.pjo-line-items-row').forEach((r) => { r.style.display = 'table-row'; });
      const k = document.querySelector('thead [data-fz-kol-kwota]');
      return { oknoOd: Math.round(document.querySelector('#pjo-items-9201 [data-fz-wiad]').getBoundingClientRect().left), kwotaOd: k ? Math.round(k.getBoundingClientRect().left) : -1 };
    });
    check(`okno ${szer} px: okno wiadomości od razu przy rozwinięciu stoi w linii „Kwoty” (nie przeskakuje w następnej klatce)`, wChwili.kwotaOd > 0 && Math.abs(wChwili.oknoOd - wChwili.kwotaOd) <= 1, JSON.stringify(wChwili));
    await klatki();
    const rozw = await pomiar();
    check(`okno ${szer} px, wiersze rozwinięte: strona dalej nie przewija się w bok`, rozw.przelew === 0 && rozw.tabela <= rozw.blok, JSON.stringify(rozw));
    check(`okno ${szer} px: okno wiadomości zaczyna się w linii kolumny „Kwota” (±1 px), najwyżej 470 px szerokości`, rozw.kwotaOd > rozw.wierszOd + 200 && Math.abs(rozw.oknoOd - rozw.kwotaOd) <= 1 && rozw.oknoSzer <= 470 && rozw.oknoSzer >= 300, JSON.stringify(rozw));
    await rozwin('none');
  }

  console.log('-- ✉ przy powiększeniu 125% (okno 1522 px) --');
  await page.setViewportSize({ width: 1522, height: 900 });
  await klatki();
  await page.evaluate(() => { document.getElementById('pjo-items-9201').style.display = 'table-row'; document.querySelector('[data-fz-wiad-otworz="9201"]').click(); }); // Bez przewijania do przycisku przez narzędzie testu.
  await page.waitForFunction(() => document.querySelector('#pjo-items-9201 [data-fz-wiad]').getAttribute('data-loaded') === '1', null, { timeout: 15000 });
  await klatki(); // Kursor trafia do pola tuż po wczytaniu historii — czekamy na wczytanie, a kursor sprawdza asercja.
  const po = await page.evaluate(() => {
    const d = document.documentElement, pole = document.querySelector('#pjo-items-9201 [data-fz-wiad-tresc]'), p = pole.getBoundingClientRect();
    const okno = document.querySelector('#pjo-items-9201 [data-fz-wiad]').getBoundingClientRect(), k = document.querySelector('thead [data-fz-kol-kwota]');
    return { kursor: document.activeElement === pole, wBok: Math.round(window.scrollX), przelew: d.scrollWidth - d.clientWidth, ekran: d.clientWidth, poleOd: Math.round(p.left), poleDo: Math.round(p.right), poleSzer: Math.round(p.width), oknoOd: Math.round(okno.left), kwotaOd: k ? Math.round(k.getBoundingClientRect().left) : -1 };
  });
  check('po ✉ okno wiadomości stoi w linii kolumny „Kwota” (±1 px)', po.kwotaOd > 0 && Math.abs(po.oknoOd - po.kwotaOd) <= 1, JSON.stringify(po));
  check('po ✉ kursor stoi w polu treści, a widok nie przesunął się w bok', po.kursor && po.wBok === 0 && po.przelew === 0, JSON.stringify(po));
  check('pole treści całe na ekranie i węższe niż dotąd (najwyżej 430 px)', po.poleOd >= 0 && po.poleDo <= po.ekran && po.poleSzer <= 430 && po.poleSzer >= 250, JSON.stringify(po));
  const linia = await page.evaluate(() => {
    const r = (s) => document.querySelector('#pjo-items-9201 ' + s).getBoundingClientRect();
    const d = r('[data-fz-wiad-do]'), a = r('.fz-wiad-szablony'), l = r('[data-fz-wiad-szablon]'), p = r('[data-fz-wiad-tresc]');
    return { doOd: Math.round(d.left), doDo: Math.round(d.right), doDol: Math.round(d.bottom), szablonOd: Math.round(a.left), listaGora: Math.round(l.top), listaDo: Math.round(l.right), listaDol: Math.round(l.bottom), poleOd: Math.round(p.left), poleDo: Math.round(p.right), poleGora: Math.round(p.top) };
  });
  check('długi adres w wąskim oknie: „Szablon:” schodzi pod adres (od lewej krawędzi), nic nie wystaje poza pole treści, lista dalej nad polem', linia.listaGora >= linia.doDol - 2 && Math.abs(linia.szablonOd - linia.doOd) <= 1 && linia.doDo <= linia.poleDo + 1 && linia.listaDo <= linia.poleDo + 1 && linia.listaDol <= linia.poleGora, JSON.stringify(linia));
  await rozwin('none');

  console.log('-- lista ściśnięta do minimum: co wolno zawinąć, to się zawija --');
  const min = await page.evaluate(() => {
    const t = document.querySelector('.pjo-orders-table');
    t.style.width = 'min-content';
    const kol = [...t.querySelectorAll('thead th')].map((th) => th.offsetWidth);
    const akcje = document.querySelector('.pjo-akcje'), guziki = [...akcje.querySelectorAll('.button')].map((g) => g.offsetTop);
    const wynik = { tabela: t.offsetWidth, email: kol[5], akcje: kol[10], rzedyGuzikow: new Set(guziki).size, listaStatusu: document.querySelector('select.pjo-inline-edit').offsetWidth, zakazZawijania: getComputedStyle(akcje).whiteSpace };
    t.style.width = '';
    return wynik;
  });
  check('przyciski akcji zawijają się do kilku rzędów — kolumna „Akcje” nie wymusza szerokości wszystkich przycisków naraz', min.akcje <= 120 && min.rzedyGuzikow >= 2 && 'nowrap' !== min.zakazZawijania, JSON.stringify(min));
  check('długi adres e-mail łamie się — kolumna „Email / Tel” nie wymusza szerokości całego adresu', min.email <= 150, JSON.stringify(min));
  check('lista statusu zamówienia sklepu ma najwyżej 150 px, także przy długiej nazwie statusu', min.listaStatusu <= 150 && min.listaStatusu >= 60, JSON.stringify(min));
  check('najmniejsza szerokość listy mieści się w oknie 1280 px (1078 px miejsca na listę)', min.tabela <= 1078, JSON.stringify(min));

  check('bez błędów JavaScript na stronie', bledyJs.length === 0, bledyJs.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nWSZYSTKO OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD TESTU:', e.message); process.exit(2); });
