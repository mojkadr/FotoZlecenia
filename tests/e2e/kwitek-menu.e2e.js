// 2.23.0 — Kwitek jako osobna pozycja w menu FotoPanelu, w prawdziwym kokpicie: lokalny WordPress (Playground CLI,
// PHP 8.1, bez Woo, bez danych klienta) z paczkami FotoPanelu, FotoWyboru, FotoDostępu i FotoZleceń.
//   bash tests/e2e/kwitek-menu.sh [paczka-fotozlecen.zip]        → stawia WordPressa i puszcza ten test w Edge i Firefoksie
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/kwitek-menu.e2e.js <adres> <zrzuty> [edge|firefox]
// Sprawdza: „Kwitek” w menu FotoPanelu nad FotoDostępem (2.23.1), raport schowany w menu; ustawienia Kwitka zapisują
// się na nowym ekranie (zły adres → odmowa i powrót na ekran Kwitka); zakładka „Raport księgowy” z podświetlonym
// „Kwitkiem” i samym zestawieniem z wyciągu (2.25.1: bez starego formularza dat); w FotoZleceniach nie ma ani raportu, ani zakładki Kwitka; bez FotoPanelu „Kwitek”
// stoi w menu FotoZleceń. Logowanie: admin / password (domyślne konto Playgroundu).
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [adres, shots, engine = 'edge'] = process.argv.slice(2);
const ADMIN = `${adres.replace(/\/$/, '')}/wp-admin/`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const h1 = (page) => page.locator('.wrap h1').first().innerText().then((t) => t.trim()).catch(() => '');
const teksty = (l) => l.allInnerTexts().then((t) => t.map((x) => x.trim()));

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, acceptDownloads: true });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(`${page.url()} ${e.message}`));
  page.on('console', (m) => m.type() === 'error' && !(m.location().url || '').startsWith('chrome://juggler/') && errors.push(`${m.text()} @ ${m.location().url || ''}`));
  const zrzut = (n) => page.screenshot({ path: path.join(shots, `kwitek-${engine}-${n}.png`), fullPage: true });

  await page.goto(`${adres}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForURL(/\/wp-admin\//, { timeout: 120000 }); // Pierwszy kokpit na świeżym Playgroundzie potrafi iść ponad 30 s.
  // Link „Deaktywuj/Włącz” na liście wtyczek jest schowany do najechania myszą — wchodzimy pod jego adres.
  // FotoWybór i FotoDostęp mają „Requires Plugins: fotopanel”: rdzeń wyłącza się dopiero po nich, włącza przed nimi.
  const wtyczka = async (akcja, plik) => {
    await page.goto(`${ADMIN}plugins.php`);
    const href = await page.locator(`tr[data-plugin="${plik}"] .${akcja} a`).getAttribute('href', { timeout: 5000 });
    await page.goto(new URL(href, ADMIN).href);
  };
  const MODULY = ['fotowybor/fotowybor.php', 'fotodostep/fotodostep.php', 'fotopanel/fotopanel.php'];

  console.log(`-- menu FotoPanelu (${engine}) --`);
  await page.goto(`${ADMIN}admin.php?page=fotopanel`);
  const fp = page.locator('#toplevel_page_fotopanel');
  const pozycje = await teksty(fp.locator('.wp-submenu li a'));
  // 2.23.1: „Kwitek” nad FotoDostępem — moduły Foto obok siebie (prośba Łukasza po 2.23.0).
  const KOLEJNOSC = ['Start', 'Zgody i prawa autorskie', 'Połączenie z NAS', 'Test serwera', 'Kwitek', 'FotoDostęp', 'FotoWybór', 'FotoZlecenia'];
  check('kolejność menu: „Kwitek” nad FotoDostępem, moduły Foto obok siebie', JSON.stringify(pozycje) === JSON.stringify(KOLEJNOSC), JSON.stringify(pozycje));
  check('„Kwitek” prowadzi do ekranu Kwitka', 1 === await fp.locator('.wp-submenu a[href$="page=fotozlecenia-kwitek"]', { hasText: 'Kwitek' }).count());
  check('w menu nie ma osobnego „Raport księgowy”', 0 === await fp.locator('.wp-submenu a[href*="page=fotozlecenia-accounting-report"]').count() && !pozycje.includes('Raport księgowy'), JSON.stringify(pozycje));
  await zrzut('1-menu');

  console.log('-- Kwitek → Ustawienia --');
  await fp.locator('.wp-submenu a', { hasText: 'Kwitek' }).click();
  await page.waitForLoadState('domcontentloaded');
  const zakladki = () => teksty(page.locator('[data-fz-kwitek-zakladki] a'));
  const aktywna = () => page.locator('[data-fz-kwitek-zakladki] a.nav-tab-active').getAttribute('data-fz-zakladka').catch(() => null);
  const biezaca = () => fp.locator('.wp-submenu li.current a').getAttribute('href').catch(() => '');
  check('nagłówek „Kwitek — Ustawienia”', 'Kwitek — Ustawienia' === await h1(page), await h1(page));
  check('zakładki: Ustawienia, Raport księgowy; aktywna Ustawienia', JSON.stringify(await zakladki()) === '["Ustawienia","Raport księgowy"]' && 'fotozlecenia-kwitek' === await aktywna(), `${JSON.stringify(await zakladki())} ${await aktywna()}`);
  check('w menu podświetlony „Kwitek”', (await biezaca() || '').endsWith('page=fotozlecenia-kwitek'), await biezaca());
  check('formularz Kwitka: adres, klucz, faktura w kasie; stan „Niepodłączone”', 3 === await page.locator('[data-fz-kwitek-adres], [data-fz-kwitek-klucz], [data-fz-kwitek-faktura]').count() && 'wylaczone' === await page.locator('[data-fz-kwitek-stan]').getAttribute('data-fz-kwitek-stan'));
  await page.fill('[data-fz-kwitek-adres]', 'http://example.com');
  await page.fill('[data-fz-kwitek-klucz]', `kw_${'A'.repeat(43)}`);
  await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('[data-fz-kwitek-adres]').evaluate((e) => e.form.requestSubmit(e.form.querySelector('[type=submit]')))]);
  const wynik = page.locator('[data-fz-kwitek-wynik]');
  check('zapis wraca na ekran Kwitka', /page=fotozlecenia-kwitek/.test(page.url()) && 'Kwitek — Ustawienia' === await h1(page), page.url());
  check('adres bez https → odmowa z powodem, nic nie zapisane', 'blad' === await wynik.getAttribute('data-fz-kwitek-wynik').catch(() => null) && /https/.test(await wynik.innerText().catch(() => '')) && 'https://kwitek.work' === await page.inputValue('[data-fz-kwitek-adres]'), `${await wynik.innerText().catch(() => 'brak komunikatu')} | ${await page.inputValue('[data-fz-kwitek-adres]')}`);
  await zrzut('2-ustawienia');

  console.log('-- Kwitek → Raport księgowy --');
  await page.locator('[data-fz-kwitek-zakladki] a', { hasText: 'Raport księgowy' }).click();
  await page.waitForLoadState('domcontentloaded');
  check('raport pod starym adresem, nagłówek „Raport księgowy”', /page=fotozlecenia-accounting-report/.test(page.url()) && 'Raport księgowy' === await h1(page), `${page.url()} ${await h1(page)}`);
  check('aktywna zakładka „Raport księgowy”, bez zakładek FotoZleceń', 'fotozlecenia-accounting-report' === await aktywna() && 0 === await page.locator('[data-fz-zakladki]').count(), String(await aktywna()));
  check('w menu podświetlony „Kwitek” (nie „FotoZlecenia”)', (await biezaca() || '').endsWith('page=fotozlecenia-kwitek') && /wp-has-current-submenu/.test(await fp.getAttribute('class')), await biezaca());
  // 2.25.1: stary formularz (zakres dat → zamówienia według daty zakupu) usunięty; na zakładce jest tylko zestawienie
  // z wyciągu MT940 (pobranie pliku sprawdza raport-miesieczny.e2e.js na zmyślonym wyciągu).
  const stary = { formularz: await page.locator('input[name=action][value=fotozlecenia_export_accounting]').count(), daty: await page.locator('#date_from, #date_to').count(), skrypt: await page.locator('script[src*="admin-scripts.js"]').count() };
  check('bez starego formularza raportu (daty, przycisk, skrypt dat)', '{"formularz":0,"daty":0,"skrypt":0}' === JSON.stringify(stary), JSON.stringify(stary));
  const karty = await page.locator('.wrap > .card').count();
  check('jedyna karta: zestawienie z wyciągu MT940', 1 === karty && 1 === await page.locator('.wrap > .card[data-fz-raport-miesieczny] input[name=action][value=fotozlecenia_raport_miesieczny]').count(), `kart: ${karty}`);
  await zrzut('3-raport');

  console.log('-- FotoZlecenia bez raportu i bez Kwitka --');
  await page.goto(`${ADMIN}admin.php?page=fotopanel-fotozlecenia`);
  const fz = await teksty(page.locator('[data-fz-zakladki] a'));
  check('zakładki FotoZleceń bez „Raport księgowy”', fz.length > 0 && !fz.includes('Raport księgowy'), JSON.stringify(fz));
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-settings`);
  const us = await teksty(page.locator('.pjo-settings h2.nav-tab-wrapper a'));
  check('Ustawienia FotoZleceń bez zakładki Kwitka', us.length > 0 && !us.some((t) => /Kwitek/.test(t)), JSON.stringify(us));

  console.log('-- bez FotoPanelu: „Kwitek” w menu FotoZleceń --');
  for (const plik of MODULY) await wtyczka('deactivate', plik);
  check('FotoPanel wyłączony', 1 === await page.locator('tr[data-plugin="fotopanel/fotopanel.php"].inactive').count());
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-kwitek`);
  const wl = page.locator('#toplevel_page_fotozlecenia');
  const wlasne = await teksty(wl.locator('.wp-submenu li a'));
  check('menu FotoZleceń: „Kwitek”, bez „Raport księgowy”', wlasne.includes('Kwitek') && !wlasne.includes('Raport księgowy'), JSON.stringify(wlasne));
  await page.goto(`${ADMIN}admin.php?page=fotozlecenia-accounting-report`);
  const wlBiezaca = await wl.locator('.wp-submenu li.current a').getAttribute('href').catch(() => '');
  check('raport: menu FotoZleceń rozwinięte, podświetlony „Kwitek”', 'Raport księgowy' === await h1(page) && (wlBiezaca || '').endsWith('page=fotozlecenia-kwitek'), `${await h1(page)} ${wlBiezaca}`);
  await zrzut('4-bez-fotopanelu');
  for (const plik of [...MODULY].reverse()) await wtyczka('activate', plik);
  check('FotoPanel z powrotem włączony', 1 === await page.locator('tr[data-plugin="fotopanel/fotopanel.php"].active').count());

  check('bez błędów JS', 0 === errors.length, errors.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
