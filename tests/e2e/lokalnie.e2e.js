// 2.21.0 — skrypty listy w prawdziwej przeglądarce, lokalnie: bez WordPressa, bazy, NAS-a i maili. Stronę składa
// tests/e2e/lokalnie-strona.php z prawdziwych plików wtyczki; odpowiedzi serwera podstawia ten test (page.route).
// Sprawdza to, czego testy PHP nie widzą — zachowanie skryptów:
//   1. znaczek nadawania dostępu po zakończeniu pokazuje napis z serwera (kiedy wyszedł mail), a przy błędzie zwykły napis;
//   2. sprawdzenie paczki druku: pole zatwierdzenia przy czekającym na wpłatę (nie przy anulowanym), „Dodaj zaznaczone
//      mimo braku wpłaty” wysyła zatwierdzone numery do sprawdzenia i do budowania, a następna paczka zaczyna bez nich;
//   3. pasek „Zaznaczone” (2.21.1): wyróżniony przycisk idzie za wyborem folderu — „Zbuduj NOWY” albo „Dodaj do <numer>”;
//   4. okno wiadomości (2.22.0): na komputerze po prawej stronie rozwiniętego wiersza (najwyżej połowa), na wąskim ekranie
//      pod pozycjami; wybrany szablon wskakuje do pola treści, własnego tekstu nie zastępuje bez pytania;
//   5. 2.22.1: lista szersza niż ekran — okno wiadomości zostaje w widocznej części i ✉ nie przesuwa widoku w bok;
//      lista „Szablon:” stoi w linii adresu; „+ Dodaj kolejny szablon” w ustawieniach dokłada puste wiersze do limitu.
//   php tests/e2e/lokalnie-strona.php > <strona.html>
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/lokalnie.e2e.js <strona.html> [edge|firefox]
const fs = require('fs');
const { chromium, firefox } = require('playwright-core');

const [plik, engine = 'edge'] = process.argv.slice(2);
const ADRES = 'http://fotozlecenia.test/';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const pole = (body, nazwa) => [...body.matchAll(new RegExp(`name="${nazwa.replace(/[[\]]/g, '\\$&')}"\\r\\n\\r\\n([^\\r]*)`, 'g'))].map((m) => m[1]);
// Pole wielolinijkowe (treść wiadomości): całość do granicy części formularza; przeglądarka wysyła końce linii jako CRLF.
const poleCale = (body, nazwa) => { const m = body.match(new RegExp(`name="${nazwa}"\\r\\n\\r\\n([\\s\\S]*?)\\r\\n--`)); return m ? m[1].replace(/\r\n/g, '\n') : undefined; };

const NADANY = '✅ dostęp nadany · ✉ wysłano 14.12.2026 01:07';
// Szablony ze strony testowej (atrapa ustawień w lokalnie-strona.php).
const ODBIOR = 'Dzień dobry,\nzdjęcia są gotowe do odbioru.\n\nPozdrawiam';
const WPLATA = 'Dzień dobry,\nprzypominam o wpłacie za zamówienie.';
const ZNAKI = 'Tekst z </script> i <b>znacznikiem</b> & "cudzysłowem"';
const wiersz = (numer, gotowe, dodatki = {}) => ({ numer, gotowe, brak: [], pominiete: [], ostrzezenia: [], poza: '', ...dodatki });
const sprawdzenie = (bez, batch = '') => {
  const zgoda = bez.includes('40');
  const czeka = zgoda
    ? wiersz('#144', 1, { ostrzezenia: ['Nieopłacone — idzie do druku bez wpłaty (zatwierdzone przez Ciebie).'], bez_wplaty: true })
    : wiersz('#144', 0, { ostrzezenia: ['Nieopłacone — nie wejdzie do paczki.'], poza: 'nieopłacone', galeria: 40 });
  const wiersze = [wiersz('#122', 2), czeka, wiersz('#145', 0, { ostrzezenia: ['Nieopłacone — nie wejdzie do paczki.'], poza: 'nieopłacone' })];
  return { cel: '/T/_Testy', batch, prefiks: batch ? '' : '26TZ', wiersze, razem: { gotowe: zgoda ? 3 : 2, brak: 0, pominiete: 0 }, spis: null, galeria_blad: '' };
};

(async () => {
  if (!plik || !fs.existsSync(plik)) throw new Error('podaj plik strony z `php tests/e2e/lokalnie-strona.php`');
  const html = fs.readFileSync(plik, 'utf8');
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const page = await (await browser.newContext()).newPage();
  const bledyJs = [];
  page.on('pageerror', (e) => bledyJs.push(e.message));
  const zadania = [];
  await page.route('http://fotozlecenia.test/**', (route) => {
    const req = route.request();
    if (!req.url().includes('admin-ajax.php')) return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
    const body = req.postData() || '';
    const z = { akcja: pole(body, 'action')[0], bez: pole(body, 'bez_wplaty[]'), galerie: pole(body, 'galeria_ids[]'), ids: pole(body, 'ids')[0], batch: pole(body, 'batch_number')[0], cel: pole(body, 'cel')[0], tresc: poleCale(body, 'tresc') };
    zadania.push(z);
    let data = {};
    if ('fotozlecenia_wydanie_stan' === z.akcja) data = { stany: { 9001: { stan: 'gotowe', opis: 'Dostęp nadany 14.12.2026 01:07. Mail z dostępem wysłany.', tekst: NADANY, mail: 'jest' }, 9002: { stan: 'blad', opis: 'NAS <b>padł</b>' } } };
    if ('fotozlecenia_build_check' === z.akcja) data = sprawdzenie(z.bez, z.batch);
    if ('fotozlecenia_build_bulk' === z.akcja) data = { batch_number: '26TZ1', orders: 2, copied: 3, errors: 1, base_path: '/T/_Testy/26TZ1', bledy_lista: ['#122: próba — błąd podstawiony, żeby lista się nie przeładowała'] };
    if ('fotozlecenia_wiadomosci' === z.akcja) data = { historia: '<p class="fz-wiad-pusto" data-fz-wiad-pusto>Nie było jeszcze wiadomości do klienta.</p>', do: 'woo:9101' === z.cel ? 'klient@example.test' : '' };
    if ('fotozlecenia_wyslij_wiadomosc' === z.akcja) data = { ok: true, komunikat: 'Wysłano.', historia: '<ol class="fz-wiad-lista"><li data-fz-wiad-wpis>wysłana wiadomość</li></ol>' };
    return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data }) });
  });
  // Okna z pytaniem (potwierdzenie wysyłki, zastąpienie własnego tekstu szablonem): test zapisuje pytanie i odpowiada.
  const pytania = [];
  let odpowiedz = 'accept';
  page.on('dialog', (d) => { pytania.push(d.message()); return 'accept' === odpowiedz ? d.accept() : d.dismiss(); });
  await page.goto(ADRES);

  console.log(`-- znaczek nadawania dostępu (${engine}) --`);
  const znaczek = (id) => page.locator(`.fz-wydanie-slot[data-order="${id}"] > .fz-wydanie`);
  await page.waitForFunction(() => !document.querySelector('.fz-wydanie-slot > [data-fz-wydanie="w_toku"]'), null, { timeout: 15000 });
  const nadany = { tekst: await znaczek(9001).textContent(), stan: await znaczek(9001).getAttribute('data-fz-wydanie'), mail: await znaczek(9001).getAttribute('data-fz-mail'), opis: await znaczek(9001).getAttribute('title') };
  check('po nadaniu znaczek ma napis z serwera: dostęp nadany i kiedy wyszedł mail', nadany.tekst === NADANY && nadany.stan === 'gotowe' && nadany.mail === 'jest' && nadany.opis.startsWith('Dostęp nadany 14.12.2026 01:07.'), JSON.stringify(nadany));
  const blad = { tekst: await znaczek(9002).textContent(), mail: await znaczek(9002).getAttribute('data-fz-mail'), html: await znaczek(9002).innerHTML(), opis: await znaczek(9002).getAttribute('title') };
  check('błąd nadawania: zwykły napis stanu, bez znacznika maila, opis jako tekst', blad.tekst === '❌ dostęp nie nadany' && blad.mail === null && blad.opis === 'NAS <b>padł</b>' && !blad.html.includes('<b>'), JSON.stringify(blad));
  check('odpytanie poszło o oba zamówienia ze znaczkiem „nadaję dostęp”', zadania.some((z) => 'fotozlecenia_wydanie_stan' === z.akcja && z.ids === '9001,9002'), JSON.stringify(zadania));

  console.log('-- sprawdzenie paczki druku: druk bez wpłaty --');
  const box = page.locator('#pjo-druk-sprawdzenie');
  const stan = (nazwa) => page.waitForFunction((n) => document.getElementById('pjo-druk-sprawdzenie').getAttribute('data-fz-druk-stan') === n, nazwa, { timeout: 15000 });
  const ostatnie = (akcja) => zadania.filter((z) => z.akcja === akcja).pop();
  // Czytanie elementu, którego przy wadzie może nie być: pusty wynik i czytelne FAIL zamiast przerwania testu na czekaniu.
  const tekst = (lok) => lok.textContent({ timeout: 1000 }).catch(() => '');
  const atrybut = (lok, nazwa) => lok.getAttribute(nazwa, { timeout: 1000 }).catch(() => null);
  await page.click('#pjo-pack-build');
  await stan('sprawdzone');
  const pola = await box.locator('[data-fz-druk-bez-wplaty]').evaluateAll((els) => els.map((e) => e.value));
  check('pierwsze sprawdzenie: zatwierdzeń nie ma, w tabeli samo opłacone', rowne(ostatnie('fotozlecenia_build_check').bez, []) && (await box.locator('[data-fz-druk-wiersz]').count()) === 1, JSON.stringify(ostatnie('fotozlecenia_build_check')));
  check('pole zatwierdzenia tylko przy czekającym na wpłatę (#144), nie przy anulowanym (#145)', rowne(pola, ['40']) && (await box.locator('[data-fz-druk-poza-numer]').allTextContents()).join() === '#144,#145', JSON.stringify(pola));
  check('pole zatwierdzenia nie jest zaznaczone z góry', (await box.locator('[data-fz-druk-bez-wplaty]:checked').count()) === 0);
  const ileSprawdzen = () => zadania.filter((z) => 'fotozlecenia_build_check' === z.akcja).length;
  const przed = ileSprawdzen();
  await box.locator('[data-fz-druk="bez-wplaty"]').click();
  check('„Dodaj zaznaczone” bez zaznaczenia: podpowiedź zamiast żądania, sprawdzenie zostaje na ekranie', (await box.locator('[data-fz-druk-zgoda-uwaga]').textContent()).length > 10 && ileSprawdzen() === przed && (await box.getAttribute('data-fz-druk-stan')) === 'sprawdzone');
  await box.locator('[data-fz-druk-bez-wplaty][value="40"]').check();
  await box.locator('[data-fz-druk="bez-wplaty"]').click();
  await stan('sprawdzone');
  check('po zatwierdzeniu sprawdzenie idzie od nowa z numerem zatwierdzonego zamówienia', rowne(ostatnie('fotozlecenia_build_check').bez, ['40']) && ileSprawdzen() === przed + 1, JSON.stringify(ostatnie('fotozlecenia_build_check')));
  const ostrzezenie = await tekst(box.locator('[data-fz-druk-bez-wplaty-w-paczce]'));
  check('zatwierdzone jest w tabeli paczki, z ostrzeżeniem o ryzyku nad przyciskami', (await box.locator('[data-fz-druk-wiersz="#144"]').count()) === 1 && ostrzezenie.includes('#144') && ostrzezenie.includes('ryzyko') && (await atrybut(box.locator('[data-fz-druk-bez-wplaty-w-paczce]'), 'data-fz-druk-bez-wplaty-w-paczce')) === '1', ostrzezenie);
  const przycisk = await tekst(box.locator('[data-fz-druk="buduj"]'));
  check('przycisk budowania liczy pliki razem z zatwierdzonym (3)', przycisk.includes('(3 plik.)'), przycisk);
  await box.locator('[data-fz-druk="buduj"]').click();
  await stan('zbudowane');
  const budowa = ostatnie('fotozlecenia_build_bulk');
  check('budowanie dostaje zatwierdzone numery razem z zaznaczonymi zamówieniami', budowa && rowne(budowa.bez, ['40']) && rowne(budowa.galerie, ['12', '40', '41']), JSON.stringify(budowa));
  await page.click('#pjo-pack-build');
  await stan('sprawdzone');
  check('następna paczka zaczyna bez zatwierdzeń (zgoda nie przechodzi na kolejne budowanie)', rowne(ostatnie('fotozlecenia_build_check').bez, []) && (await box.locator('[data-fz-druk-bez-wplaty-w-paczce]').count()) === 0, JSON.stringify(ostatnie('fotozlecenia_build_check')));

  console.log('-- pasek „Zaznaczone”: wyróżniony przycisk idzie za wyborem folderu (2.21.1) --');
  await box.locator('[data-fz-druk="anuluj"]').click();
  const pasek = () => page.evaluate(() => {
    const el = (id) => document.getElementById(id);
    const glowny = (id) => el(id).classList.contains('button-primary');
    return { nowy: glowny('pjo-pack-build'), dodaj: glowny('pjo-pack-append'), napis: el('pjo-pack-append').textContent, cel: el('pjo-pack-build').parentNode.getAttribute('data-fz-pasek-cel') };
  });
  const NOWY = { nowy: true, dodaj: false, napis: '+ Dodaj', cel: 'nowy' };
  const ISTNIEJACY = { nowy: false, dodaj: true, napis: '+ Dodaj do 26TZ7', cel: 'istniejacy' };
  check('bez wybranego folderu wyróżniony jest „Zbuduj NOWY folder druku”', rowne(await pasek(), NOWY), JSON.stringify(await pasek()));
  await page.selectOption('#pjo-append-batch', '26TZ7');
  check('po wybraniu folderu wyróżniony jest „Dodaj do 26TZ7”, a „Zbuduj NOWY” już nie', rowne(await pasek(), ISTNIEJACY), JSON.stringify(await pasek()));
  await page.click('#pjo-pack-append');
  await stan('sprawdzone');
  check('„Dodaj” sprawdza dopisanie do wybranego folderu i wyróżnienie zostaje przy nim', ostatnie('fotozlecenia_build_check').batch === '26TZ7' && (await tekst(box.locator('[data-fz-druk-cel]'))).endsWith('/26TZ7') && rowne(await pasek(), ISTNIEJACY), JSON.stringify([ostatnie('fotozlecenia_build_check'), await pasek()]));
  await box.locator('[data-fz-druk="anuluj"]').click();
  await page.selectOption('#pjo-append-batch', '');
  check('po powrocie do „— wybierz folder —” wyróżnienie wraca na „Zbuduj NOWY”', rowne(await pasek(), NOWY), JSON.stringify(await pasek()));
  // Po odświeżeniu przeglądarka sama przywraca wybór z listy — bez zdarzenia zmiany; pasek ustawia się przy pokazaniu strony.
  await page.evaluate(() => { document.getElementById('pjo-append-batch').value = '26TZ7'; window.dispatchEvent(new Event('pageshow')); });
  check('wybór przywrócony przez przeglądarkę (bez zdarzenia zmiany) też przestawia wyróżnienie', rowne(await pasek(), ISTNIEJACY), JSON.stringify(await pasek()));
  const uklad = await page.evaluate(() => {
    const el = (id) => document.getElementById(id);
    const wiersz = el('pjo-pack-bar').querySelector('.fz-pasek').getBoundingClientRect();
    const usun = el('pjo-usun').getBoundingClientRect();
    const anuluj = el('pjo-anuluj').getBoundingClientRect();
    const odstepPaska = parseFloat(getComputedStyle(el('pjo-pack-bar').querySelector('.fz-pasek')).columnGap);
    return { odPrawej: Math.round(wiersz.right - usun.right), wynik: getComputedStyle(el('pjo-pack-result')).display, anulujPrzedUsun: Math.round(usun.left - anuluj.right), odstepPaska, anulujWLinii: Math.round(Math.abs(usun.top - anuluj.top)) };
  });
  check('układ: „Usuń zaznaczone” dosunięte do prawej krawędzi paska, z dala od druku; pusty wynik nie zajmuje miejsca', uklad.odPrawej >= 0 && uklad.odPrawej <= 2 && uklad.wynik === 'none', JSON.stringify(uklad));
  // Sąsiedzi w pasku: między nimi tylko odstęp kolumn paska (CSS), nic więcej — w tej samej linii.
  check('układ 2.25.0: „Anuluj zaznaczone” tuż przed „Usuń zaznaczone”, w tej samej linii', Math.abs(uklad.anulujPrzedUsun - uklad.odstepPaska) <= 1 && uklad.anulujWLinii <= 2, JSON.stringify(uklad));

  console.log('-- okno wiadomości: po prawej stronie rozwiniętego wiersza, szablony (2.22.0) --');
  check('skrypty strony wczytały się bez błędu — treść szablonu ze znacznikami nie rozbija skryptu', bledyJs.length === 0, bledyJs.join(' | '));
  const okno = page.locator('[data-fz-wiad="woo:9101"]');
  const wczytane = (id) => page.waitForFunction((n) => document.querySelector(`[data-fz-wiad="woo:${n}"]`).getAttribute('data-loaded') === '1', id, { timeout: 15000 });
  await page.locator('[data-fz-wiad-otworz="9101"]').click();
  await wczytane(9101);
  const rozklad = () => page.evaluate(() => {
    const r = (s) => document.querySelector(s).getBoundingClientRect();
    const w = r('#pjo-items-9101 > td'), p = r('#pjo-items-9101 .pjo-line-items-content'), o = r('[data-fz-wiad="woo:9101"]');
    return { szer: Math.round(w.width), srodek: Math.round(w.left + w.width / 2), pozycjeDo: Math.round(p.right), pozycjeDol: Math.round(p.bottom - w.top), oknoOd: Math.round(o.left), oknoSzer: Math.round(o.width), oknoGora: Math.round(o.top - w.top) };
  });
  let u = await rozklad();
  check('na komputerze okno wiadomości stoi po prawej: od połowy wiersza, najwyżej połowa szerokości, obok pozycji (nie pod nimi)', u.oknoOd >= u.srodek - 1 && u.oknoSzer <= u.szer / 2 + 1 && u.pozycjeDo <= u.oknoOd + 1 && u.oknoGora < 20, JSON.stringify(u));
  await page.setViewportSize({ width: 900, height: 720 });
  u = await rozklad();
  check('na wąskim ekranie okno wiadomości schodzi pod pozycje i zaczyna się od lewej', u.oknoGora >= u.pozycjeDol && u.oknoOd < u.srodek - 100, JSON.stringify(u));
  await page.setViewportSize({ width: 1280, height: 720 });

  const lista = okno.locator('[data-fz-wiad-szablon]');
  const tresc = okno.locator('[data-fz-wiad-tresc]');
  check('lista szablonów nad polem treści: pusta pozycja i nazwy z ustawień', rowne(await lista.locator('option').allTextContents(), ['— wybierz gotową treść —', 'Zdjęcia do odbioru', 'Przypomnienie o wpłacie', 'Znaki <specjalne>']), JSON.stringify(await lista.locator('option').allTextContents()));
  await lista.selectOption('0');
  check('wybrany szablon wskakuje do pola treści, z podziałem na linie', (await tresc.inputValue()) === ODBIOR, JSON.stringify(await tresc.inputValue()));
  await lista.selectOption('1');
  check('niezmieniony szablon podmienia się na inny bez pytania', (await tresc.inputValue()) === WPLATA && pytania.length === 0, JSON.stringify([await tresc.inputValue(), pytania]));
  await lista.selectOption('2');
  check('szablon ze znakami specjalnymi trafia do pola dosłownie', (await tresc.inputValue()) === ZNAKI, JSON.stringify(await tresc.inputValue()));
  await tresc.fill('Własny tekst fotografa');
  odpowiedz = 'dismiss';
  await lista.selectOption('0');
  check('własny tekst w polu: pytanie przed zastąpieniem; po „Anuluj” tekst zostaje, a lista wraca do poprzedniego wyboru', pytania.length === 1 && (await tresc.inputValue()) === 'Własny tekst fotografa' && (await lista.inputValue()) === '2', JSON.stringify([pytania, await tresc.inputValue(), await lista.inputValue()]));
  odpowiedz = 'accept';
  await lista.selectOption('0');
  check('po potwierdzeniu szablon zastępuje własny tekst', pytania.length === 2 && (await tresc.inputValue()) === ODBIOR, JSON.stringify([pytania, await tresc.inputValue()]));
  await okno.locator('[data-fz-wiad-wyslij]').click();
  await page.waitForFunction(() => document.querySelector('[data-fz-wiad="woo:9101"] [data-fz-wiad-komunikat]').getAttribute('data-fz-wiad-wynik') === 'ok', null, { timeout: 15000 });
  const wyslane = ostatnie('fotozlecenia_wyslij_wiadomosc');
  check('do klienta idzie treść szablonu; po wysłaniu pole i lista szablonów są puste', wyslane.cel === 'woo:9101' && wyslane.tresc === ODBIOR && (await tresc.inputValue()) === '' && (await lista.inputValue()) === '', JSON.stringify([wyslane, await tresc.inputValue(), await lista.inputValue()]));
  const przedNowa = pytania.length;
  await lista.selectOption('1');
  check('następna wiadomość po wysłaniu: szablon wskakuje bez pytania', (await tresc.inputValue()) === WPLATA && pytania.length === przedNowa, JSON.stringify([await tresc.inputValue(), pytania.slice(przedNowa)]));
  await page.locator('[data-fz-wiad-otworz="9102"]').click();
  await wczytane(9102);
  const bezAdresu = await page.evaluate(() => ['[data-fz-wiad-szablon]', '[data-fz-wiad-tresc]', '[data-fz-wiad-wyslij]'].map((s) => document.querySelector('[data-fz-wiad="woo:9102"] ' + s).disabled));
  check('zamówienie bez adresu e-mail: lista szablonów, pole treści i przycisk wysyłki wyłączone', rowne(bezAdresu, [true, true, true]), JSON.stringify(bezAdresu));

  console.log('-- lista szersza niż ekran, lista szablonów w linii adresu, „+ Dodaj kolejny szablon” (2.22.1) --');
  // Adres i lista w jednej linii potrzebują miejsca — daje je układ jednokolumnowy (okno do 760 px). W oknie 420 px po
  // prawej dłuższy adres zajmuje linię sam, a lista schodzi pod niego: to sprawdza tests/e2e/lista-szerokosc.e2e.js.
  await page.setViewportSize({ width: 900, height: 720 });
  const linia = await page.evaluate(() => {
    const r = (s) => document.querySelector('[data-fz-wiad="woo:9101"] ' + s).getBoundingClientRect();
    const d = r('[data-fz-wiad-do]'), l = r('[data-fz-wiad-szablon]'), p = r('[data-fz-wiad-tresc]');
    return { doSrodek: Math.round(d.top + d.height / 2), listaSrodek: Math.round(l.top + l.height / 2), doDo: Math.round(d.right), listaOd: Math.round(l.left), listaDo: Math.round(l.right), poleDo: Math.round(p.right), listaDol: Math.round(l.bottom), poleGora: Math.round(p.top) };
  });
  check('lista „Szablon:” stoi w linii adresu, po prawej (do krawędzi pola treści), tuż nad polem', Math.abs(linia.doSrodek - linia.listaSrodek) <= 8 && linia.doDo <= linia.listaOd && Math.abs(linia.listaDo - linia.poleDo) <= 2 && linia.listaDol <= linia.poleGora && linia.poleGora - linia.listaDol <= 14, JSON.stringify(linia));
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));
  // Lista z produkcji bywa szersza niż okno przeglądarki (dużo kolumn, powiększenie strony) — tu szerokość wymuszona.
  await page.evaluate(() => { document.getElementById('fz-tabela-wiadomosci').style.minWidth = '1800px'; document.activeElement.blur(); window.scrollTo(0, 0); });
  const szeroka = () => page.evaluate(() => {
    const o = document.querySelector('[data-fz-wiad="woo:9101"]').getBoundingClientRect(), w = document.getElementById('fz-lista').getBoundingClientRect(), t = document.getElementById('fz-tabela-wiadomosci').getBoundingClientRect();
    return { ekran: document.documentElement.clientWidth, tabela: Math.round(t.width), oknoOd: Math.round(o.left), oknoDo: Math.round(o.right), srodekWidoku: Math.round(w.left + w.width / 2), wBok: Math.round(window.scrollX) };
  });
  let sz = await szeroka();
  check('lista szersza niż ekran: okno wiadomości zostaje w widocznej części — od połowy widocznej szerokości, nie wychodzi za ekran', sz.tabela > sz.ekran + 300 && sz.oknoDo <= sz.ekran && sz.oknoOd >= sz.srodekWidoku - 1, JSON.stringify(sz));
  await page.locator('[data-fz-wiad-otworz="9101"]').click();
  await page.waitForFunction(() => document.activeElement === document.querySelector('[data-fz-wiad="woo:9101"] [data-fz-wiad-tresc]'), null, { timeout: 15000 });
  sz = await szeroka();
  check('✉ przy liście szerszej niż ekran: kursor w polu treści, widok nie przesunął się w bok', sz.wBok === 0 && sz.oknoDo <= sz.ekran, JSON.stringify(sz));
  // Zmiana rozmiaru okna wymusza ponowny pomiar przy już szerokiej liście (w kokpicie lista jest szeroka od wczytania strony).
  await page.setViewportSize({ width: 1200, height: 720 });
  await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));
  sz = await szeroka();
  check('po zmianie rozmiaru okna przeglądarki okno wiadomości dalej mieści się w widocznej części szerokiej listy', sz.ekran <= 1200 && sz.tabela > sz.ekran + 300 && sz.oknoDo <= sz.ekran && sz.oknoOd >= sz.srodekWidoku - 1, JSON.stringify(sz));
  await page.setViewportSize({ width: 1280, height: 720 });
  // ✉ stoi w kolumnie akcji, po prawej stronie szerokiej listy: żeby go kliknąć, trzeba najpierw przewinąć listę w bok.
  await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));
  await page.evaluate(() => { document.activeElement.blur(); window.scrollTo(500, window.scrollY); });
  const wBoku = () => page.evaluate(() => {
    const o = document.querySelector('[data-fz-wiad="woo:9101"]').getBoundingClientRect(), w = document.getElementById('fz-lista').getBoundingClientRect();
    return { ekran: document.documentElement.clientWidth, wBok: Math.round(window.scrollX), oknoOd: Math.round(o.left), oknoDo: Math.round(o.right), srodekWidoku: Math.round(w.left + window.scrollX + w.width / 2) };
  });
  let bok = await wBoku();
  check('lista przewinięta w bok o 500 px: rozwinięty wiersz zostaje na ekranie — okno wiadomości dalej od połowy widocznej szerokości', bok.wBok === 500 && bok.oknoDo <= bok.ekran && bok.oknoOd >= bok.srodekWidoku - 1, JSON.stringify(bok));
  await page.evaluate(() => document.querySelector('[data-fz-wiad-otworz="9101"]').click()); // Bez przewijania do przycisku przez narzędzie testu.
  await page.waitForFunction(() => document.activeElement === document.querySelector('[data-fz-wiad="woo:9101"] [data-fz-wiad-tresc]'), null, { timeout: 15000 });
  bok = await wBoku();
  check('✉ kliknięty po przewinięciu listy w bok: kursor w polu treści, widok został tam, gdzie był', bok.wBok === 500 && bok.oknoDo <= bok.ekran && bok.oknoOd >= bok.srodekWidoku - 1, JSON.stringify(bok));
  await page.evaluate(() => { document.getElementById('fz-tabela-wiadomosci').style.minWidth = ''; window.scrollTo(0, 0); });

  const form = page.locator('#fz-form-szablony');
  const dodaj = form.locator('[data-fz-szablon-dodaj]');
  const polaForm = () => form.evaluate((f) => [...f.querySelectorAll('[name^="fz_szablony"]')].map((p) => p.name));
  const przedDodaniem = await polaForm();
  await form.locator('#fz_szablon_3').fill('Wpisana nazwa');
  await form.locator('[name="fz_szablony[3][tresc]"]').fill('Wpisana treść');
  await dodaj.click();
  await dodaj.click();
  const poDodaniu = await polaForm();
  const nowe = await form.evaluate((f) => ({ w3: (f.querySelector('[name="fz_szablony[3][tresc]"]') || {}).value, n4: (f.querySelector('#fz_szablon_4') || {}).value, w4: (f.querySelector('[name="fz_szablony[4][tresc]"]') || {}).value, etykieta5: f.querySelector('label[for="fz_szablon_5"]') ? 1 : 0, kursor: document.activeElement.id, wysylka: [...new FormData(f).keys()].filter((k) => /\[tresc\]$/.test(k)).length }));
  check('„+ Dodaj kolejny szablon” dokłada puste wiersze z kolejnymi numerami pól; wpisany tekst zostaje w swoim wierszu, kursor w nazwie nowego',
    przedDodaniem.length === 11 && poDodaniu.length === 15 && new Set(poDodaniu).size === 15 && poDodaniu.slice(-4).join() === 'fz_szablony[4][nazwa],fz_szablony[4][tresc],fz_szablony[5][nazwa],fz_szablony[5][tresc]'
    && nowe.w3 === 'Wpisana treść' && nowe.n4 === '' && nowe.w4 === '' && nowe.etykieta5 === 1 && nowe.kursor === 'fz_szablon_5' && nowe.wysylka === 6, JSON.stringify([przedDodaniem.length, poDodaniu.slice(-6), nowe]));
  let klikniec = 0;
  while (klikniec < 40 && await dodaj.isVisible()) { await dodaj.click(); klikniec++; }
  const wierszy = await form.locator('tr[data-fz-szablon]').count();
  check('limit: przy 30 wierszach przycisk dodawania znika', wierszy === 30 && klikniec === 24, JSON.stringify({ wierszy, klikniec }));

  check('bez błędów JavaScript na stronie', bledyJs.length === 0, bledyJs.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nWSZYSTKO OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD TESTU:', e.message); process.exit(2); });

function rowne(a, b) { return JSON.stringify(a) === JSON.stringify(b); }
