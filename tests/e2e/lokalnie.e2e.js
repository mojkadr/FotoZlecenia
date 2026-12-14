// 2.21.0 — skrypty listy w prawdziwej przeglądarce, lokalnie: bez WordPressa, bazy, NAS-a i maili. Stronę składa
// tests/e2e/lokalnie-strona.php z prawdziwych plików wtyczki; odpowiedzi serwera podstawia ten test (page.route).
// Sprawdza to, czego testy PHP nie widzą — zachowanie skryptów:
//   1. znaczek nadawania dostępu po zakończeniu pokazuje napis z serwera (kiedy wyszedł mail), a przy błędzie zwykły napis;
//   2. sprawdzenie paczki druku: pole zatwierdzenia przy czekającym na wpłatę (nie przy anulowanym), „Dodaj zaznaczone
//      mimo braku wpłaty” wysyła zatwierdzone numery do sprawdzenia i do budowania, a następna paczka zaczyna bez nich.
//   php tests/e2e/lokalnie-strona.php > <strona.html>
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/lokalnie.e2e.js <strona.html> [edge|firefox]
const fs = require('fs');
const { chromium, firefox } = require('playwright-core');

const [plik, engine = 'edge'] = process.argv.slice(2);
const ADRES = 'http://fotozlecenia.test/';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const pole = (body, nazwa) => [...body.matchAll(new RegExp(`name="${nazwa.replace(/[[\]]/g, '\\$&')}"\\r\\n\\r\\n([^\\r]*)`, 'g'))].map((m) => m[1]);

const NADANY = '✅ dostęp nadany · ✉ wysłano 14.12.2026 01:07';
const wiersz = (numer, gotowe, dodatki = {}) => ({ numer, gotowe, brak: [], pominiete: [], ostrzezenia: [], poza: '', ...dodatki });
const sprawdzenie = (bez) => {
  const zgoda = bez.includes('40');
  const czeka = zgoda
    ? wiersz('#144', 1, { ostrzezenia: ['Nieopłacone — idzie do druku bez wpłaty (zatwierdzone przez Ciebie).'], bez_wplaty: true })
    : wiersz('#144', 0, { ostrzezenia: ['Nieopłacone — nie wejdzie do paczki.'], poza: 'nieopłacone', galeria: 40 });
  const wiersze = [wiersz('#122', 2), czeka, wiersz('#145', 0, { ostrzezenia: ['Nieopłacone — nie wejdzie do paczki.'], poza: 'nieopłacone' })];
  return { cel: '/T/_Testy', batch: '', prefiks: '26TZ', wiersze, razem: { gotowe: zgoda ? 3 : 2, brak: 0, pominiete: 0 }, spis: null, galeria_blad: '' };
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
    const z = { akcja: pole(body, 'action')[0], bez: pole(body, 'bez_wplaty[]'), galerie: pole(body, 'galeria_ids[]'), ids: pole(body, 'ids')[0] };
    zadania.push(z);
    let data = {};
    if ('fotozlecenia_wydanie_stan' === z.akcja) data = { stany: { 9001: { stan: 'gotowe', opis: 'Dostęp nadany 14.12.2026 01:07. Mail z dostępem wysłany.', tekst: NADANY, mail: 'jest' }, 9002: { stan: 'blad', opis: 'NAS <b>padł</b>' } } };
    if ('fotozlecenia_build_check' === z.akcja) data = sprawdzenie(z.bez);
    if ('fotozlecenia_build_bulk' === z.akcja) data = { batch_number: '26TZ1', orders: 2, copied: 3, errors: 1, base_path: '/T/_Testy/26TZ1', bledy_lista: ['#122: próba — błąd podstawiony, żeby lista się nie przeładowała'] };
    return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data }) });
  });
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

  check('bez błędów JavaScript na stronie', bledyJs.length === 0, bledyJs.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nWSZYSTKO OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD TESTU:', e.message); process.exit(2); });

function rowne(a, b) { return JSON.stringify(a) === JSON.stringify(b); }
