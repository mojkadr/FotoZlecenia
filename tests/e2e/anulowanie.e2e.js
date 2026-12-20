// 2.25.0 — „Anuluj zaznaczone” na liście zamówień w prawdziwym kokpicie: lokalny WordPress (Playground CLI, PHP 8.1, bez
// Woo) z paczkami FotoPanelu, FotoWyboru 0.3.2 i FotoZleceń oraz atrapą kasy „fc” (tests/e2e/atrapa-kasy — Fluent Carta
// lokalnie nie ma; prawdziwy FC: tests/staging/anulowanie-staging.php). Dane zmyślone, zakłada je atrapa:
// X i X2 — dwie części zamówienia 901 (czeka), Y — 902 (czeka, kasa odmówi), Z — 903 (opłacone później, ten sam e-mail).
//   bash tests/e2e/kwitek-menu.sh                       → stawia WordPressa i puszcza też ten test
//   NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/anulowanie.e2e.js <adres> <zrzuty> [edge|firefox]
// Sprawdza: komunikat o zastąpionych (anuluj albo usuń) z linkiem, który szuka starego i nowego naraz; podrobiony nonce
// nic nie anuluje; „Usuń zaznaczone” po zmianie skryptu dalej pyta (odmowa = nic); „Anuluj zaznaczone” → X i X2
// anulowane (druga część razem z pierwszą), Y — odmowa kasy z powodem, Z — opłacone, kasa nie pytana; wiersze zostają
// na liście jako „Anulowane”; dowód z bazy (krok `stan` atrapy). Atrapa w chwili anulowania pyta też filtr WooCommerce,
// czy wysłać klientowi mail o anulowaniu — w żądaniu „Anuluj zaznaczone” odpowiedź ma być „nie”.
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [adres, shots, engine = 'edge'] = process.argv.slice(2);
const ADMIN = `${adres.replace(/\/$/, '')}/wp-admin/`;
const LISTA = `${ADMIN}admin.php?page=fotozlecenia-orders`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(`${page.url()} ${e.message}`));
  // Błąd zasobu liczy się każdy — poza odpowiedzią na własne, celowo podrobione żądanie (kontrola negatywna niżej).
  page.on('console', (m) => m.type() === 'error' && !(m.location().url || '').startsWith('chrome://juggler/') && !/admin-ajax\.php/.test(m.location().url || '') && errors.push(`${m.text()} @ ${m.location().url || ''}`));
  const zrzut = (n) => page.screenshot({ path: path.join(shots, `anulowanie-${engine}-${n}.png`), fullPage: true });
  const seria = (krok) => page.evaluate(async (u) => (await fetch(u, { credentials: 'same-origin' })).json(), `${ADMIN}admin-post.php?action=fz_e2e_anulowanie&krok=${krok}`);
  const wiersz = (id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
  const stanWiersza = (id) => wiersz(id).getAttribute('data-fz-stan').catch(() => 'brak');

  await page.goto(`${adres}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForURL(/\/wp-admin\//, { timeout: 120000 });
  const ids = await seria('przygotuj');
  check('atrapa założyła serię X, X2, Y, Z', ['X', 'X2', 'Y', 'Z'].every((k) => ids[k] > 0), JSON.stringify(ids));

  console.log(`-- komunikat o zastąpionych (${engine}) --`);
  await page.goto(LISTA);
  const komunikat = page.locator('[data-fz-zastapione-komunikat]');
  check('komunikat: dwa stare zamówienia (901 raz, choć ma dwie części, i 902)', '2' === await komunikat.getAttribute('data-fz-zastapione-komunikat').catch(() => ''), await komunikat.getAttribute('data-fz-zastapione-komunikat').catch(() => 'brak'));
  check('komunikat podpowiada „Anuluj zaznaczone” albo usunięcie', (await komunikat.innerText().catch(() => '')).includes('Stare anuluj (zaznacz na liście → „Anuluj zaznaczone”) albo usuń'), (await komunikat.innerText().catch(() => '')).slice(0, 300));
  const link = komunikat.locator('[data-fz-zastapione-poz="901"] a');
  check('link przy #901 szuka starego i nowego naraz („901, 903”)', decodeURIComponent((await link.getAttribute('href').catch(() => '')) || '').includes('search=901, 903'), await link.getAttribute('href').catch(() => ''));
  await Promise.all([page.waitForNavigation(), link.click()]);
  check('po kliknięciu na liście obie części 901 i 903 obok siebie, bez 902', 1 === await wiersz(ids.X).count() && 1 === await wiersz(ids.X2).count() && 1 === await wiersz(ids.Z).count() && 0 === await wiersz(ids.Y).count(), page.url());
  await zrzut('1-zastapione');

  console.log('-- kontrola negatywna: podrobiony nonce --');
  const podrobione = await page.evaluate(async (x) => {
    const fd = new FormData(); fd.append('action', 'fotozlecenia_anuluj_zamowienia'); fd.append('nonce', 'podrobiony'); fd.append('galeria_ids[]', x);
    const r = await fetch('/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd });
    return r.status + ' ' + (await r.text()).slice(0, 40);
  }, String(ids.X));
  const poPodrobionym = await seria('stan');
  check('podrobiony nonce → odmowa (403 / -1), nic nie anulowane, kasa nie pytana', /^(403|400)/.test(podrobione) && 'pending' === poPodrobionym.statusy.X && 0 === poPodrobionym.wolane.length, `${podrobione} ${JSON.stringify(poPodrobionym)}`);

  console.log('-- „Usuń zaznaczone” po zmianie skryptu: pyta, odmowa = nic --');
  await page.goto(`${LISTA}&search=${encodeURIComponent('901, 902, 903')}`);
  for (const id of [ids.X, ids.Y, ids.Z]) await wiersz(id).locator('.pjo-pack-cb').check();
  let pytanie = '';
  page.once('dialog', (d) => { pytanie = d.message(); d.dismiss(); });
  await page.click('[data-fz-usun]');
  await page.waitForTimeout(500);
  const poUsun = await seria('stan');
  check('„Usuń” pyta o trzy zamówienia i podpowiada anulowanie', pytanie.startsWith('Usunąć zaznaczone zamówienia (3)?') && pytanie.includes('anuluj zamiast usuwać'), pytanie.slice(0, 200));
  check('odmowa w oknie „Usuń” → wszystko zostaje', JSON.stringify(poUsun.statusy) === '{"X":"pending","X2":"pending","Y":"pending","Z":"paid"}', JSON.stringify(poUsun));

  console.log('-- „Anuluj zaznaczone”: X (część 901), Y, Z --');
  pytanie = '';
  page.once('dialog', (d) => { pytanie = d.message(); d.accept(); });
  await Promise.all([page.waitForNavigation({ timeout: 60000 }), page.click('[data-fz-anuluj]')]);
  check('pytanie: trzy zamówienia, tylko nieopłacone, zostaje w kasie, bez maila do klienta', pytanie.startsWith('Anulować zaznaczone zamówienia (3)?') && pytanie.includes('tylko nieopłacone') && pytanie.includes('zostaje w kasie i na liście') && pytanie.includes('Klient nie dostaje maila'), pytanie.slice(0, 300));
  const wynik = page.locator('[data-fz-anuluj-wynik]');
  const tekst = (await wynik.innerText().catch(() => '')).trim();
  check('komunikat po odświeżeniu: 2 anulowane (obie części 901), odmowa kasy przy 902, opłacone 903', 'bledy' === await wynik.getAttribute('data-fz-anuluj-wynik').catch(() => '') && tekst.includes('Anulowane zamówienia z galerii: 2.') && tekst.includes('Nie anulowano zamówienia z galerii #902: Atrapa kasy: odmowa.') && tekst.includes('Nie anulowano zamówienia z galerii #903: Zamówienie jest opłacone'), tekst);
  check('wiersze zostają: X i X2 anulowane, Y czeka, Z opłacone', JSON.stringify([await stanWiersza(ids.X), await stanWiersza(ids.X2), await stanWiersza(ids.Y), await stanWiersza(ids.Z)]) === '["cancelled","cancelled","pending","paid"]', JSON.stringify([await stanWiersza(ids.X), await stanWiersza(ids.X2), await stanWiersza(ids.Y), await stanWiersza(ids.Z)]));
  check('X na liście: „Anulowane”', (await wiersz(ids.X).innerText().catch(() => '')).includes('Anulowane'));
  await zrzut('2-po-anulowaniu');
  const stan = await seria('stan');
  // Kolejność wywołań kasy idzie za kolejnością zaznaczenia na liście — liczy się, o co kasa była pytana.
  check('baza: X i X2 anulowane, Y czeka, Z opłacone; kasa pytana o 901 raz i o 902, o opłacone 903 wcale', JSON.stringify(stan.statusy) === '{"X":"cancelled","X2":"cancelled","Y":"pending","Z":"paid"}' && JSON.stringify([...stan.wolane].sort((a, b) => a - b)) === '[901,902]', JSON.stringify(stan));
  check('przy każdym anulowaniu w kasie mail WooCommerce do klienta o anulowaniu wyłączony', JSON.stringify(stan.mail_klienta) === '[false,false]', JSON.stringify(stan.mail_klienta));
  await page.goto(LISTA);
  check('komunikat po odświeżeniu znika, a o zastąpionych zostaje tylko 902', 0 === await wynik.count() && '1' === await komunikat.getAttribute('data-fz-zastapione-komunikat').catch(() => ''), await komunikat.getAttribute('data-fz-zastapione-komunikat').catch(() => 'brak'));

  const sprzatane = await seria('sprzataj');
  check('seria posprzątana', 0 === Object.keys(sprzatane.statusy).length, JSON.stringify(sprzatane));
  check('bez błędów JS', 0 === errors.length, errors.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
