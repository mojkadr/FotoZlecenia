// 2.25.0 — „Anuluj zaznaczone” w prawdziwym kokpicie na stagingu `foto.` z prawdziwym Fluent Cartem (FotoWybór 0.3.2)
// i WooCommerce. Dane: tests/staging/anulowanie-staging.php prepare (przez tests/staging/anulowanie-e2e.sh przygotuj).
// Lista wyszukana po pięciu numerach naraz; podrobiony nonce nic nie anuluje; zaznaczone W, S, A, F, M → pytanie →
// komunikat po odświeżeniu: W (sklep, nieudane) anulowane, S (sklep, w realizacji) — odmowa z nazwą statusu, A (galeria
// w kasie Woo) anulowane w Woo i w galerii, F anulowane w Fluent Carcie razem z drugą częścią F2 (niezaznaczoną),
// M — odmowa Fluent Carta (wpłata w kasie), wiersz czeka dalej. Dowód z bazy: anulowanie-e2e.sh stan.
// Identyfikatory z pliku, który zapisuje `prepare` (~/anulowanie-dane.json, pobrany razem z ciasteczkami) — polecenia
// testu są stałe, bez przepisywania numerów z wyniku poprzedniego kroku.
// Staging stoi za bramką ciasteczka (bez niej każdy adres idzie 302 na produkcję) — uruchamiać przez opakowanie, które
// podaje token bramki w FOTO_STAGING_TOKEN, nie wypisując go:
//   tests\staging\e2e-zlecenia.ps1 anulowanie-staging <ciasteczka> <dane.json> <zrzuty> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const HOST = 'foto.margol.xce.pl';
const PAGE = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-orders`;
const [cookieFile, daneFile, shotDir, engine = 'edge'] = process.argv.slice(2);
const dane = JSON.parse(fs.readFileSync(daneFile, 'utf8'));
const [fFc, fGal, f2Gal, mGal, mFc, aWoo, wWoo, sWoo] = ['f_fc', 'f_gal', 'f2_gal', 'm_gal', 'm_fc', 'a_woo', 'w_woo', 's_woo'].map((k) => String(dane[k] || ''));
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  const errors = [];
  let coreAborts = 0; // Firefox: przerwane `users/me` rdzenia WP przy przeładowaniu (zmierzone na Ustawienia → Ogólne).
  page.on('requestfailed', (r) => { if (/\/wp-json\/wp\/v2\/users\/me\b/.test(r.url())) coreAborts++; });
  page.on('pageerror', (e) => { if ('Object' === e.message && /^uncaught exception: Object/.test(e.stack || '') && coreAborts-- > 0) return; errors.push(e.message); });
  // Błąd zasobu liczy się każdy — poza odpowiedzią na własne, celowo podrobione żądanie (kontrola negatywna niżej).
  page.on('console', (m) => { if (m.type() === 'error' && !/admin-ajax\.php/.test(m.location().url || '')) errors.push(`${m.text()} @ ${m.location().url || ''}`); });
  const wooRow = (id) => page.locator(`tr:has(> td > input.pjo-pack-cb[value="${id}"])`);
  const galRow = (id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
  // Klasa wiersza sklepu to `status-wc-<status>` (CSS i JS listy) — bez dopasowania zostaje cała klasa i asercja pada.
  const wooStan = async (id) => ((await wooRow(id).getAttribute('class').catch(() => '')) || '').replace(/^.*\bstatus-wc-(\S+).*$/, '$1');
  const galStan = (id) => galRow(id).getAttribute('data-fz-stan').catch(() => 'brak');

  console.log(`-- przed (${engine}) --`);
  await page.goto(`${PAGE}&search=${encodeURIComponent([wWoo, sWoo, aWoo, fFc, mFc].join(', '))}`);
  // Poza stagingiem (bramka → produkcja) albo na logowaniu dalsze kroki tylko czekają na wiersze, których nie ma.
  if (new URL(page.url()).hostname !== HOST || !(await page.locator('[data-fz-anuluj]').count())) throw new Error(`to nie lista stagingu: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
  const obecne = { W: await wooRow(wWoo).count(), S: await wooRow(sWoo).count(), A: await wooRow(aWoo).count(), F: await galRow(fGal).count(), F2: await galRow(f2Gal).count(), M: await galRow(mGal).count() };
  check('wyszukiwanie pięciu numerów naraz: wszystkie zamówienia testowe na liście', JSON.stringify(obecne) === '{"W":1,"S":1,"A":1,"F":1,"F2":1,"M":1}', JSON.stringify(obecne));
  check('przed: W nieudane, S w realizacji, A nieudane, F i M czekają', JSON.stringify([await wooStan(wWoo), await wooStan(sWoo), await wooStan(aWoo), await galStan(fGal), await galStan(mGal)]) === '["failed","processing","failed","pending","pending"]', JSON.stringify([await wooStan(wWoo), await wooStan(sWoo), await wooStan(aWoo), await galStan(fGal), await galStan(mGal)]));

  console.log('-- kontrola negatywna: podrobiony nonce --');
  const podrobione = await page.evaluate(async (x) => {
    const fd = new FormData(); fd.append('action', 'fotozlecenia_anuluj_zamowienia'); fd.append('nonce', 'podrobiony'); fd.append('order_ids[]', x);
    const r = await fetch('/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd });
    return r.status + ' ' + (await r.text()).slice(0, 40);
  }, wWoo);
  await page.reload();
  check('podrobiony nonce → odmowa (403 / -1), W dalej nieudane', /^(403|400)/.test(podrobione) && 'failed' === await wooStan(wWoo), `${podrobione} ${await wooStan(wWoo)}`);

  console.log('-- „Anuluj zaznaczone”: W, S, A, F, M --');
  await wooRow(wWoo).locator('.pjo-pack-cb').check();
  await wooRow(sWoo).locator('.pjo-pack-cb').check();
  await wooRow(aWoo).locator('.pjo-pack-cb').check();
  await galRow(fGal).locator('.pjo-pack-cb').check();
  await galRow(mGal).locator('.pjo-pack-cb').check();
  let pytanie = '';
  page.once('dialog', (d) => { pytanie = d.message(); d.accept(); });
  await Promise.all([page.waitForNavigation({ timeout: 90000 }), page.click('[data-fz-anuluj]')]);
  check('pytanie o pięć zamówień, bez maila do klienta', pytanie.startsWith('Anulować zaznaczone zamówienia (5)?') && pytanie.includes('Klient nie dostaje maila'), pytanie.slice(0, 200));
  const wynik = page.locator('[data-fz-anuluj-wynik]');
  const tekst = (await wynik.innerText().catch(() => '')).trim();
  check('komunikat: sklep 1, galeria 3 (F, F2, A), odmowa S z nazwą statusu, odmowa Fluent Carta przy M',
    'bledy' === await wynik.getAttribute('data-fz-anuluj-wynik').catch(() => '')
      && tekst.includes('Anulowane zamówienia sklepu: 1.') && tekst.includes('Anulowane zamówienia z galerii: 3.')
      && tekst.includes(`Nie anulowano #${sWoo}: ma status „W trakcie realizacji”`)
      && tekst.includes(`Nie anulowano zamówienia z galerii #${mFc}: W Fluent Carcie zamówienie #${mFc} ma już wpłatę`), tekst);
  const po = [await wooStan(wWoo), await wooStan(sWoo), await wooStan(aWoo), await galStan(fGal), await galStan(f2Gal), await galStan(mGal)];
  check('wiersze zostają: W, A, F, F2 anulowane; S w realizacji; M czeka', JSON.stringify(po) === '["cancelled","processing","cancelled","cancelled","cancelled","pending"]', JSON.stringify(po));
  await page.screenshot({ path: path.join(shotDir, `anulowanie-staging-${engine}.png`), fullPage: true });

  check('bez błędów JS', 0 === errors.length, errors.join(' | '));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK — dowód z bazy: bash ~/anulowanie-e2e.sh stan');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
