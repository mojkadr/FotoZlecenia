// Stronicowanie wspólnej listy w prawdziwym kokpicie (staging `foto.`, dane z tests/staging/stronicowanie-staging.php prepare).
// 2.15.0: strony liczą WSZYSTKIE wiersze razem — zamówienia sklepu, z galerii i z archiwum (do 2.14.2 strony liczyły
// same zamówienia sklepu, a reszta dochodziła ponad limit: przy sklepie bez zamówień „/strona” nic nie zmieniało i nie
// było kolejnych stron). Sprawdza:
//   - bez dat: „/strona” 10 i 20 daje 10 i 20 wierszy, pod listą są numery stron, strona 2 ma inne wiersze niż 1;
//   - zakres dat z 25 zamówieniami sklepu (sprzed 3–27 dni) i 3 z galerii (7,5 / 12,5 / 35 dni), 10 na stronę: każda strona
//     poza ostatnią ma równo 10 wierszy, żaden wiersz się nie powtarza i żaden nie ginie (razem = licznik), daty maleją
//     przez wszystkie strony, wiersze testowe stoją w kolejności dat (G1 po pięciu zamówieniach sklepu, G2 po dziesięciu,
//     G3 na końcu).
// Na stagingu są też inne zamówienia z galerii i archiwum — test ich nie zakłada i nie wyklucza.
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/stronicowanie.e2e.js <ciasteczka> <OD> <DO> <G1> <G2> <G3> [edge|firefox]
const fs = require('fs');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, od, doDnia, g1, g2, g3, engine = 'edge'] = process.argv.slice(2);
const HOST = 'foto.margol.xce.pl';
const baza = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-orders`;
const url = (p, n = 10) => `${baza}&date_from=${od}&date_to=${doDnia}&search=&per_page=${n}&paged=${p}`;
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  const strona = async (adres) => {
    await page.goto(adres);
    if (new URL(page.url()).hostname !== HOST || !(await page.locator('.pjo-dashboard .title-count').count())) throw new Error(`to nie lista stagingu: ${new URL(page.url()).hostname}${new URL(page.url()).pathname}`);
    return page.evaluate(() => {
      const rows = Array.from(document.querySelectorAll('.pjo-orders-table > tbody > tr:not(.pjo-line-items-row):not(.pjo-build-row)'));
      return {
        licznik: Number(document.querySelector('.pjo-dashboard .title-count').textContent.replace(/\D/g, '')),
        wiersze: rows.map((r) => (r.getAttribute('data-fz-galeria-wiersz') ? 'G' + r.getAttribute('data-fz-galeria-wiersz') : r.getAttribute('data-fz-archiwum-wiersz') ? 'A' + r.getAttribute('data-fz-archiwum-wiersz') : 'W' + (r.querySelector('input.pjo-pack-cb') || {}).value)),
        daty: rows.map((r) => (r.children[2] ? r.children[2].textContent.trim() : '')),
        linki: Array.from(document.querySelectorAll('.tablenav-pages a')).map((a) => new URL(a.href).searchParams.get('paged')),
      };
    });
  };

  console.log(`-- bez dat: „/strona” i numery stron (${engine}) --`);
  const d10 = await strona(`${baza}&per_page=10`);
  const d20 = await strona(`${baza}&per_page=20`);
  check('bez dat lista pokazuje wszystkie zamówienia (licznik ≥ 28 testowych)', d10.licznik >= 28 && d10.licznik === d20.licznik, `licznik ${d10.licznik} / ${d20.licznik}`);
  check('„/strona” 10 → 10 wierszy, 20 → 20 wierszy', d10.wiersze.length === 10 && d20.wiersze.length === 20, `${d10.wiersze.length} / ${d20.wiersze.length}`);
  check('pod listą są numery stron (jest link do strony 2 i do ostatniej)', d10.linki.includes('2') && d10.linki.includes(String(Math.ceil(d10.licznik / 10))), JSON.stringify(d10.linki));
  const d10s2 = await strona(`${baza}&per_page=10&paged=2`);
  check('strona 2 = wiersze 11–20 ze strony po 20 (ciąg dalszy, nie powtórka)', JSON.stringify(d10s2.wiersze) === JSON.stringify(d20.wiersze.slice(10)) && JSON.stringify(d10.wiersze) === JSON.stringify(d20.wiersze.slice(0, 10)), JSON.stringify([d10.wiersze, d10s2.wiersze, d20.wiersze]));

  console.log('-- zakres dat, 10 na stronę --');
  const pierwsza = await strona(url(1));
  const ile = Math.ceil(pierwsza.licznik / 10);
  const strony = [pierwsza];
  for (let p = 2; p <= ile; p++) strony.push(await strona(url(p)));
  const wszystkie = strony.flatMap((s) => s.wiersze);
  const daty = strony.flatMap((s) => s.daty);
  const dlugosci = strony.map((s) => s.wiersze.length);
  check(`filtr dat: wszystkie wiersze między ${od} a ${doDnia}`, daty.every((d) => d >= od && d <= doDnia), JSON.stringify(daty.filter((d) => d < od || d > doDnia)));
  check('licznik ten sam na każdej stronie i ≥ 28', strony.every((s) => s.licznik === pierwsza.licznik) && pierwsza.licznik >= 28, JSON.stringify(strony.map((s) => s.licznik)));
  check('każda strona poza ostatnią ma równo 10 wierszy, ostatnia resztę', dlugosci.slice(0, -1).every((n) => n === 10) && dlugosci[dlugosci.length - 1] === pierwsza.licznik - 10 * (ile - 1), JSON.stringify(dlugosci));
  check('żaden wiersz się nie powtarza i żaden nie ginie (razem = licznik)', new Set(wszystkie).size === wszystkie.length && wszystkie.length === pierwsza.licznik, `wierszy ${wszystkie.length}, różnych ${new Set(wszystkie).size}, licznik ${pierwsza.licznik}`);
  check('daty malejąco przez wszystkie strony (sklep, galerie i archiwum razem)', daty.every((d, i) => i === 0 || daty[i - 1] >= d), JSON.stringify(daty));
  const sklep = wszystkie.filter((w) => w.startsWith('W'));
  check('25 zamówień sklepu z zakresu, każde raz', sklep.length === 25 && new Set(sklep).size === 25, `sklep: ${sklep.length}`);
  const testowe = wszystkie.filter((w) => w.startsWith('W') || ['G' + g1, 'G' + g2, 'G' + g3].includes(w));
  check('wiersze testowe w kolejności dat: 5 ze sklepu, G1, 5 ze sklepu, G2, 15 ze sklepu, G3', testowe.indexOf('G' + g1) === 5 && testowe.indexOf('G' + g2) === 11 && testowe.indexOf('G' + g3) === 27 && testowe.length === 28, JSON.stringify([testowe.indexOf('G' + g1), testowe.indexOf('G' + g2), testowe.indexOf('G' + g3), testowe.length]));
  check('ostatnia strona nie ma linku „dalej” poza zakres', !strony[ile - 1].linki.includes(String(ile + 1)), JSON.stringify(strony[ile - 1].linki));
  await browser.close();
  console.log(`\nstron: ${ile}, wierszy w zakresie: ${pierwsza.licznik}`);
  console.log(`${fails} porażek`);
  process.exit(fails > 0 ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message); process.exit(1); });
