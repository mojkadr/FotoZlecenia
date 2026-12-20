// 2.24.0 — raport miesięczny według daty wpłaty w prawdziwym kokpicie: lokalny WordPress (Playground CLI, PHP 8.1, bez
// Woo, bez danych klienta) z paczkami FotoPanelu, FotoWyboru, FotoDostępu i FotoZleceń. Wyciąg MT940 zmyślony, składany
// tutaj (polskie litery w CP852 jak z ING).
//   bash tests/e2e/kwitek-menu.sh [paczka-fotozlecen.zip]        → stawia WordPressa i puszcza też ten test
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/raport-miesieczny.e2e.js <adres> <zrzuty> [edge|firefox]
// Sprawdza: karta pod zestawieniem na ekranie Kwitek → „Raport księgowy”, domyślnie „zwroty osobno”; dwa pliki naraz
// (jeden powtarza drugi) → CSV z miesiącami w układzie księgowej i arkuszem kontrolnym, operacje bez powtórek, polskie
// litery z CP852; wybór „pomniejszają przychód” zapamiętany; XLSX (2.25.0: arkusz na miesiąc + kontrolny) z nazwą
// jak plik księgowej; urwany wyciąg (saldo) i PDF — powrót na ekran raportu z komunikatem nad kartą (jednorazowym).
// Logowanie: admin / password (domyślne konto Playgroundu).
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [adres, shots, engine = 'edge'] = process.argv.slice(2);
const ADMIN = `${adres.replace(/\/$/, '')}/wp-admin/`;
const RAPORT = `${ADMIN}admin.php?page=fotozlecenia-accounting-report`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

// Zmyślony wyciąg w układzie ING: listopad (30.11) i grudzień; „ó” = bajt 0xA2 (CP852).
const LISTOPAD = [':20:TEST1', ':25:/PL00000000000000000000000000', ':28C:1', ':60F:C261129PLN100,00',
  ':61:2611301130C120,00S20000000001', ':86:020', ':86:020~00TEST~20Zam\xA2wienie nr 15~32Anna Testowa',
  ':62F:C261130PLN220,00', '-'];
const GRUDZIEN = (zamkniecie) => [':20:TEST2', ':25:/PL00000000000000000000000000', ':28C:2', ':60F:C261130PLN220,00',
  ':61:2612011201C30,00S20000000002', ':86:020~20ZAMOWIENIE NR 16~32Kasia Testowa',
  ':61:2612051205D40,00S20000000003', ':86:020~20Zwrot nr 16~32Kasia Testowa',
  `:62F:C261205PLN${zamkniecie}`, '-'];
const zapisz = (nazwa, linie) => { const p = path.join(shots, nazwa); fs.writeFileSync(p, Buffer.from(linie.join('\r\n') + '\r\n', 'latin1')); return p; };

(async () => {
  const pelny = zapisz('wyciag-lis-gru.sta', [...LISTOPAD, ...GRUDZIEN('210,00')]);
  const grudzien = zapisz('wyciag-gru.sta', GRUDZIEN('210,00'));
  const urwany = zapisz('wyciag-urwany.sta', GRUDZIEN('211,00'));
  const pdf = zapisz('wyciag.pdf', ['%PDF-1.4']);

  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, acceptDownloads: true });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(`${page.url()} ${e.message}`));
  page.on('console', (m) => m.type() === 'error' && !(m.location().url || '').startsWith('chrome://juggler/') && errors.push(`${m.text()} @ ${m.location().url || ''}`));
  const zrzut = (n) => page.screenshot({ path: path.join(shots, `raport-miesieczny-${engine}-${n}.png`), fullPage: true });

  await page.goto(`${adres}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForURL(/\/wp-admin\//, { timeout: 120000 });

  const karta = page.locator('[data-fz-raport-miesieczny]');
  const blad = karta.locator('[data-fz-raport-miesieczny-blad]');
  // Wysyła formularz karty; zwraca pobrany plik (Buffer + nazwa) albo komunikat odmowy nad kartą.
  const wyslij = async (pliki, zwroty, format) => {
    await page.goto(RAPORT);
    await karta.locator('#fz-wyciagi').setInputFiles(pliki);
    await karta.locator(`input[name=zwroty][value=${zwroty}]`).check();
    await karta.locator('#fz-raport-miesieczny-format').selectOption(format);
    const pobranie = page.waitForEvent('download', { timeout: 30000 }).catch(() => null);
    await karta.locator('button[type=submit]').click();
    const dl = await Promise.race([pobranie, blad.waitFor({ timeout: 30000 }).then(() => null).catch(() => null)]);
    if (dl) return { nazwa: dl.suggestedFilename(), tresc: fs.readFileSync(await dl.path()) };
    return { odmowa: (await blad.innerText().catch(() => '')).trim() };
  };

  console.log(`-- karta na ekranie raportu (${engine}) --`);
  await page.goto(RAPORT);
  check('karta „Zestawienie transakcji z wyciągu” pod zestawieniem', 'Zestawienie transakcji z wyciągu' === (await karta.locator('h2').innerText().catch(() => '')).trim());
  check('pole plików przyjmuje kilka plików MT940', null !== await karta.locator('#fz-wyciagi[multiple][accept*=".sta"]').getAttribute('name').catch(() => null));
  check('domyślnie „zwroty osobno”', await karta.locator('input[name=zwroty][value=osobno]').isChecked());
  await zrzut('1-karta');

  console.log('-- dwa pliki naraz → CSV, zwroty pomniejszają przychód --');
  const csv = await wyslij([pelny, grudzien], 'pomniejsz', 'csv');
  const tekst = csv.tresc ? csv.tresc.toString('utf8') : '';
  check('pobrany CSV z nazwą jak plik księgowej, z zakresem miesięcy', 'Zestawienie-transakcji-2026.11-2026.12.csv' === csv.nazwa, JSON.stringify(csv.nazwa || csv.odmowa));
  check('CSV z BOM (polskie litery w Excelu)', tekst.startsWith('\uFEFF'), tekst.slice(0, 20));
  check('części: listopad, grudzień (kolumny księgowej), kontrola', /"Miesiąc: 2026\.11"\r?\n"Data zakupu";"Nr zam\.";Status;Klient;"Przychód netto \[zł\]";"Sposób płatności";"Data płatności";Uwagi[\s\S]*"Miesiąc: 2026\.12"[\s\S]*"Kontrola \(nie drukuj\)"/.test(tekst), tekst.slice(0, 300));
  check('żaden wiersz nie zaczyna się od „=” (Excel wziąłby go za formułę)', !/^[﻿"]*[=+@-]/m.test(tekst), (tekst.match(/^[﻿"]*[=+@-].*$/m) || [''])[0]);
  // fputcsv bierze w cudzysłów każde pole ze spacją.
  const wiersz = (poczatek) => tekst.split('\n').find((l) => l.replace(/^"/, '').startsWith(poczatek)) || '';
  check('kontrola: listopad 30.11, wpływ bez zamówienia 1 (sklep bez zamówień)', /^2026\.11;"30\.11\.2026 – 30\.11\.2026";0;0,00;0,00;0,00;0;1;0\r?$/.test(wiersz('2026.11;')), wiersz('2026.11;'));
  check('kontrola: grudzień — drugi plik powtarza operacje, liczą się raz (1 wpływ)', /^2026\.12;"01\.12\.2026 – 05\.12\.2026";0;0,00;0,00;0,00;0;1;0\r?$/.test(wiersz('2026.12;')), wiersz('2026.12;'));
  check('tytuł z CP852 po polsku („Zamówienie nr 15”)', tekst.includes('Zamówienie nr 15'), '');
  check('opis zwrotów: pomniejszają przychód', tekst.includes('Zwroty pomniejszają przychód miesiąca, w którym wyszły z konta.'), '');

  console.log('-- wybór zwrotów zapamiętany, XLSX --');
  await page.goto(RAPORT);
  check('po raporcie zaznaczone „pomniejszają przychód”', await karta.locator('input[name=zwroty][value=pomniejsz]').isChecked());
  const xlsx = await wyslij([pelny], 'osobno', 'xlsx');
  check('XLSX: nazwa i plik ZIP (PK)', 'Zestawienie-transakcji-2026.11-2026.12.xlsx' === xlsx.nazwa && xlsx.tresc && 'PK' === xlsx.tresc.slice(0, 2).toString('latin1') && xlsx.tresc.length > 2000, `${xlsx.nazwa || xlsx.odmowa} ${xlsx.tresc ? xlsx.tresc.length : 0}`);
  // Nazwy plików w ZIP-ie nie są kompresowane: 2 miesiące + kontrolny = 3 arkusze.
  const zip = xlsx.tresc ? xlsx.tresc.toString('latin1') : '';
  check('XLSX: trzy arkusze (listopad, grudzień, kontrola)', zip.includes('xl/worksheets/sheet3.xml') && !zip.includes('xl/worksheets/sheet4.xml'), '');
  await page.goto(RAPORT);
  check('po raporcie XLSX z „osobno” — zaznaczone „osobno”', await karta.locator('input[name=zwroty][value=osobno]').isChecked());

  console.log('-- odmowy --');
  const zly = await wyslij([urwany], 'osobno', 'csv');
  check('urwany wyciąg (saldo) — odmowa z nazwą pliku, bez pobrania', !zly.nazwa && /wyciag-urwany\.sta: Saldo się nie zgadza/.test(zly.odmowa || ''), (zly.odmowa || zly.nazwa || '').slice(0, 200));
  await zrzut('2-odmowa-saldo');
  const zpdf = await wyslij([pdf], 'osobno', 'csv');
  check('PDF — odmowa: pobierz z banku MT940', !zpdf.nazwa && (zpdf.odmowa || '').includes('To nie jest plik MT940. Pobierz z banku wyciąg w formacie MT940 (plik .sta).'), (zpdf.odmowa || zpdf.nazwa || '').slice(0, 200));
  check('po odmowie z powrotem na ekranie raportu, formularz gotowy do poprawki', page.url().includes('page=fotozlecenia-accounting-report') && await karta.locator('#fz-wyciagi').isVisible(), page.url());
  await page.goto(RAPORT);
  check('komunikat odmowy jednorazowy — po odświeżeniu go nie ma', 0 === await blad.count());

  check('bez błędów JS', 0 === errors.length, errors.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
