// Wersja elektroniczna do zamówienia z wydrukiem (FotoZlecenia 2.27.0 + FotoDostęp 0.3.9) na stagingu foto. za bramką:
//   podrobiony nonce nic nie wydaje; rozwinięty wiersz opłaconego zamówienia z odbitkami ma „📲 Wyślij wersję
//   elektroniczną”; pytanie podaje adres testowy, numer i liczbę zdjęć; „Anuluj” nic nie wysyła; „OK” → „Wysłane”
//   z linkiem i stanem „wysłana”; drugie kliknięcie → „już poszła”, ten sam link, bez drugiego maila; po odświeżeniu
//   stan „wysłana” z serwera. Gdy wydanie już jest (drugi przebieg, np. w Firefoksie), od razu sprawdza „już poszła”.
// Dowód poza przeglądarką: bash ~/cyfrowa-e2e.sh stan (wydanie, maile z pliku blokady, pliki na NAS-ie).
// Dane i konto: bash ~/cyfrowa-e2e.sh przygotuj (tests/staging/cyfrowa-e2e.sh) → ~/fp-cookies.json, ~/cyfrowa-dane.json.
//   bash tests/staging/e2e-zlecenia.sh cyfrowa <ciasteczka> <zrzuty> <cyfrowa-dane.json> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const SITE = 'https://foto.margol.xce.pl';
const [cookieFile, shotDir, daneFile, engine = 'edge'] = process.argv.slice(2);
const { id: idLiczba, numer: numerDane } = daneFile ? JSON.parse(fs.readFileSync(daneFile, 'utf8')) : {};
const id = idLiczba ? String(idLiczba) : '';
const numer = numerDane ? String(numerDane) : '';
const PAGE = `${SITE}/wp-admin/admin.php?page=fotozlecenia-orders&search=${encodeURIComponent(numer)}`;
const EMAIL = 'fz-e2e-pakowanie@example.com';
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };
const bramka = () => (process.env.FOTO_STAGING_TOKEN ? [{ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: 'foto.margol.xce.pl', path: '/', secure: true, httpOnly: true, sameSite: 'Lax' }] : []);

(async () => {
  if (!cookieFile || !shotDir || !id || !numer) { console.log('użycie: cyfrowa.e2e.js <ciasteczka> <zrzuty> <cyfrowa-dane.json z id i numerem> [edge|firefox]'); process.exit(2); }
  fs.mkdirSync(shotDir, { recursive: true });
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.addCookies([...JSON.parse(fs.readFileSync(cookieFile, 'utf8')), ...bramka()]);
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/admin-ajax\.php/.test(m.location().url || '')) errors.push(`${m.text()} @ ${m.location().url || ''}`); });
  const dialogs = [];
  let odpowiedz = 'accept';
  page.on('dialog', (d) => { dialogs.push(d.message()); 'accept' === odpowiedz ? d.accept() : d.dismiss(); });
  const box = page.locator(`[data-fz-cyfrowa="${id}"]`);
  const przycisk = box.locator('[data-fz-cyfrowa-wyslij]');
  const komunikat = box.locator('[data-fz-cyfrowa-komunikat]');
  const stan = box.locator('[data-fz-cyfrowa-stan]');
  const rozwin = async () => {
    await page.goto(PAGE);
    await page.locator(`tr[data-fz-galeria-wiersz="${id}"] .pjo-expand-btn`).click();
    await box.waitFor({ state: 'visible', timeout: 15000 });
  };
  const wynik = async () => {
    await page.waitForFunction((g) => { const k = document.querySelector(`[data-fz-cyfrowa="${g}"] [data-fz-cyfrowa-komunikat]`); return k && ['ok', 'info', 'blad'].includes(k.getAttribute('data-fz-cyfrowa-wynik')); }, id, { timeout: 180000 });
    return { typ: await komunikat.getAttribute('data-fz-cyfrowa-wynik'), tekst: (await komunikat.innerText()).trim(), link: (await komunikat.locator('a').count()) ? await komunikat.locator('a').getAttribute('href') : '' };
  };
  await page.goto(PAGE);

  console.log(`-- kontrola negatywna: podrobiony nonce (${engine}) --`);
  const podrobione = await page.evaluate(async (g) => {
    const fd = new FormData(); fd.append('action', 'fotozlecenia_wyslij_cyfrowa'); fd.append('nonce', 'podrobiony'); fd.append('zamowienie', g);
    const r = await fetch('/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd });
    return r.status + ' ' + (await r.text()).slice(0, 40);
  }, id);
  check('podrobiony nonce → odmowa (403 / -1)', /^(403|400)/.test(podrobione), podrobione);

  console.log('-- rozwinięty wiersz --');
  await rozwin();
  const stanPrzed = (await stan.innerText()).trim();
  const juz = /wysłana/.test(stanPrzed);
  check('przycisk „Wyślij wersję elektroniczną” widoczny i włączony, bez odmowy', await przycisk.isVisible() && await przycisk.isEnabled() && /Wyślij wersję elektroniczną/.test(await przycisk.innerText()) && '' === (await komunikat.innerText()).trim(), `${await przycisk.innerText()} | ${await komunikat.innerText()}`);
  console.log(`  (stan przed: ${stanPrzed || 'brak wydania'})`);
  // 2.27.1: przycisk w linii z pozycjami — wcięcie z CSS listy (padding-left `.pjo-line-items-content`), nie z głowy.
  const wciecie = await box.evaluate((b) => {
    const pozycje = b.parentElement.querySelector('.pjo-line-items-content');
    const btn = b.querySelector('[data-fz-cyfrowa-wyslij]');
    return Math.round(btn.getBoundingClientRect().left - pozycje.getBoundingClientRect().left - parseFloat(getComputedStyle(pozycje).paddingLeft));
  });
  check('przycisk w linii z pozycjami zamówienia (to samo wcięcie od lewej)', Math.abs(wciecie) <= 1, `${wciecie} px`);

  odpowiedz = 'dismiss';
  await przycisk.click();
  await page.waitForTimeout(1500);
  check('pytanie: adres testowy, numer zamówienia, 3 zdjęcia, „Bez opłaty”', 1 === dialogs.length && dialogs[0].includes(EMAIL) && dialogs[0].includes(`#${numer}`) && /\(3 zdj\.\)/.test(dialogs[0]) && /Bez opłaty/.test(dialogs[0]), JSON.stringify(dialogs));
  check('„Anuluj” w pytaniu: nic nie poszło (bez komunikatu, przycisk włączony)', null === await komunikat.getAttribute('data-fz-cyfrowa-wynik') && await przycisk.isEnabled());

  odpowiedz = 'accept';
  await przycisk.click();
  const w1 = await wynik();
  await page.screenshot({ path: path.join(shotDir, `cyfrowa-1-${engine}.png`), fullPage: false });
  if (!juz) {
    check('„OK” → „Wysłane”, link do zdjęć, stan „wysłana”', 'ok' === w1.typ && /^✅ Wysłane — klient dostał mail/.test(w1.tekst) && /^https?:\/\//.test(w1.link) && /Wersja elektroniczna: wysłana/.test(await stan.innerText()), JSON.stringify(w1));
    await przycisk.click();
  }
  const w2 = juz ? w1 : await wynik();
  check('kolejne kliknięcie → „już poszła”, drugiego maila nie ma, link podany', 'info' === w2.typ && /już poszła do klienta — drugiego maila nie wysyłam/.test(w2.tekst) && /^https?:\/\//.test(w2.link) && (juz || w2.link === w1.link), JSON.stringify({ w1, w2 }));
  console.log(`  link wydania: ${w2.link ? 'jest' : 'BRAK'}`);

  console.log('-- po odświeżeniu --');
  await rozwin();
  check('stan „wysłana” z serwera, przycisk dalej włączony', /Wersja elektroniczna: wysłana/.test(await stan.innerText()) && await przycisk.isEnabled(), await stan.innerText());
  await page.screenshot({ path: path.join(shotDir, `cyfrowa-2-${engine}.png`), fullPage: false });
  check('0 błędów JS', 0 === errors.length, JSON.stringify(errors));
  await browser.close();
  console.log(`${fails} porażek`);
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
