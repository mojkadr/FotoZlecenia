// 2.18.0 w prawdziwym kokpicie (staging `foto.`): FotoZlecenia ↔ prawdziwy Kwitek postawiony lokalnie i podany serwerowi
// tunelem SSH (tests/kwitek-proba/kwitek.mjs serwuj …). Zamówienia z E2E kasy FotoWyboru, trzy na przeglądarkę:
//   A — bez danych firmy (potwierdzenie → faktura z panelu), B — z danymi firmy w kasie (od razu faktura),
//   C — bez danych firmy (potwierdzenie → zwrot całości → anulowane)
// Etapy, między nimi serwer (runbook w README):
//   ustawienia <plik-kluczy>     zakładka „Kwitek”: zły adres, zły klucz, prawdziwy kwitek.work z cudzym kluczem, podłączenie
//   wplaty <A,B,C>               „Potwierdź wpłatę” → dokumenty ⏳ w kolejce     [serwer: cron fotozlecenia_dokumenty_teraz]
//   dokumenty <A,B,C>            numery, PDF, ponowna wysyłka, faktura na firmę do A  [serwer: zwrot C calosc, A czesc; cron]
//   zwroty <A,B,C>               C anulowane, A z ostrzeżeniem, B bez zmian
//   FOTO_STAGING_TOKEN=… NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/dokumenty.e2e.js <ciasteczka> <zrzuty> <etap> <klucze|IDS> [edge|firefox]
const fs = require('fs');
const path = require('path');
const { chromium, firefox } = require('playwright-core');

const [cookieFile, shots, etap, arg, engine = 'edge'] = process.argv.slice(2);
const HOST = 'foto.margol.xce.pl';
const USTAW = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-kwitek`; // 2.23.0: osobna pozycja „Kwitek” w menu
const LISTA = `https://${HOST}/wp-admin/admin.php?page=fotozlecenia-orders&per_page=200`;
const FIRMA = { nazwa: 'Przedszkole Próbne „Żuk”', nip: '646-240-59-06', ulica: 'Długa 2/3', kod: '39-300', miasto: 'Mielec' };
let fails = 0;
const check = (label, ok, detail = '') => { console.log(`  ${ok ? 'OK  ' : 'FAIL'} ${label}${ok ? '' : ` — ${detail}`}`); if (!ok) fails++; };

async function ustawienia(page, zrzut) {
  const k = JSON.parse(fs.readFileSync(arg, 'utf8'));
  const idz = async () => { await page.goto(USTAW); if (!(await page.locator('[data-fz-kwitek-adres]').count())) throw new Error('nie ma zakładki „Kwitek”'); };
  const stan = () => page.locator('[data-fz-kwitek-stan]').getAttribute('data-fz-kwitek-stan');
  const zapisz = async (adres, klucz, faktura = false) => {
    await page.fill('[data-fz-kwitek-adres]', adres);
    await page.fill('[data-fz-kwitek-klucz]', klucz);
    await page.locator('[data-fz-kwitek-faktura]').setChecked(faktura);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('[data-fz-kwitek-adres]').evaluate((e) => e.form.requestSubmit(e.form.querySelector('[type=submit]')))]);
    const w = page.locator('[data-fz-kwitek-wynik]');
    return (await w.count()) ? `${await w.getAttribute('data-fz-kwitek-wynik')}: ${await w.innerText()}` : 'brak komunikatu';
  };
  await idz();
  check('przed podłączeniem: „Niepodłączone”, domyślny adres kwitek.work', 'wylaczone' === (await stan()) && 'https://kwitek.work' === (await page.inputValue('[data-fz-kwitek-adres]')), await stan());
  await zrzut('ustawienia-przed');
  let w = await zapisz('http://example.com', k.KWITEK_KLUCZ);
  check('adres bez https → odmowa, nic nie zapisane', /^blad: .*https/.test(w) && 'wylaczone' === (await stan()), w);
  w = await zapisz('https://kwitek.work', k.KWITEK_KLUCZ.slice(0, -3));
  check('ucięty klucz → odmowa, nic nie zapisane', /^blad: .*klucz/i.test(w) && 'wylaczone' === (await stan()), w);
  w = await zapisz('https://kwitek.work', `kw_${'A'.repeat(43)}`);
  check('prawdziwy kwitek.work odpowiada serwerowi i odrzuca zmyślony klucz', /^blad: /.test(w) && /klucz/i.test(w) && 'blad' === (await stan()), w);
  console.log(`  (komunikat: ${w})`);
  w = await zapisz(k.KWITEK_ADRES, k.KWITEK_KLUCZ_KSIEGOWY, true);
  check('Kwitek z próbną firmą → połączenie działa, widać nazwę firmy', /^ok: /.test(w) && 'dziala' === (await stan()) && /Próbna z księgowością/.test(await page.locator('[data-fz-kwitek-stan]').innerText()), `${w} | ${await page.locator('[data-fz-kwitek-stan]').innerText()}`);
  await idz();
  const html = await page.content();
  check('klucz nie wraca na ekran', !html.includes(k.KWITEK_KLUCZ_KSIEGOWY) && '' === (await page.inputValue('[data-fz-kwitek-klucz]')));
  check('zaznaczona faktura w kasie zostaje', await page.locator('[data-fz-kwitek-faktura]').isChecked());
  await zrzut('ustawienia-po');
}

const wiersz = (page, id) => page.locator(`tr[data-fz-galeria-wiersz="${id}"]`);
const znaczek = (page, id) => wiersz(page, id).locator('[data-fz-dok-stan]');
const panel = (page, id) => page.locator(`[data-fz-dok="galeria:${id}"]`);
/** Tekst z emoji: WordPress podmienia je na obrazki, więc samo innerText ich nie widzi. */
const tekst = (l) => l.evaluate((e) => { const k = e.cloneNode(true); k.querySelectorAll('img').forEach((i) => i.replaceWith(i.alt)); return k.textContent.replace(/\s+/g, ' ').trim(); });
async function lista(page, ids) {
  await page.goto(LISTA);
  for (const id of ids) if (1 !== (await wiersz(page, id).count())) throw new Error(`na liście nie ma zamówienia ${id}`);
}
const stanZnaczka = async (page, id) => ((await znaczek(page, id).count()) ? znaczek(page, id).getAttribute('data-fz-dok-stan') : 'brak');

async function wplaty(page, zrzut, ids) {
  await lista(page, ids);
  check('pod klientem widać kupującego z kasy', (await wiersz(page, ids[1]).locator('[data-fz-kupujacy]').innerText()).includes('Testowa Kasowa-Żółć'));
  check('przed wpłatą nie ma dokumentu, a panel mówi dlaczego', 'brak' === (await stanZnaczka(page, ids[0])) && /po wpłacie/.test(await panel(page, ids[0]).textContent()));
  for (const id of ids) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'load', timeout: 90000 }), wiersz(page, id).locator('[data-fz-potwierdz]').click()]);
  }
  await lista(page, ids);
  const stany = [];
  for (const id of ids) stany.push(await stanZnaczka(page, id));
  check('po potwierdzeniu wpłaty: trzy dokumenty w kolejce (kasa nie czeka na Kwitka)', stany.every((s) => 'czeka' === s), stany.join(','));
  await zrzut('kolejka', wiersz(page, ids[0]));
}

async function dokumenty(page, zrzut, ids) {
  const [A, B, C] = ids;
  await lista(page, ids);
  const numery = {};
  for (const id of ids) numery[id] = `${await stanZnaczka(page, id)} ${await tekst(znaczek(page, id))}`;
  check('A i C: potwierdzenie z numerem PS, B (firma z kasy): faktura', /^wystawiony 🧾 PS/.test(numery[A]) && /^wystawiony 🧾 PS/.test(numery[C]) && /^wystawiony 🧾/.test(numery[B]) && !/PS/.test(numery[B]), JSON.stringify(numery));
  const pdf = async (id) => {
    const r = await page.request.get(await wiersz(page, id).locator('[data-fz-dok-stan] a').getAttribute('href'));
    const b = await r.body();
    return { status: r.status(), typ: r.headers()['content-type'], poczatek: b.subarray(0, 5).toString(), kB: Math.round(b.length / 1024), b };
  };
  for (const id of [A, B]) {
    const p = await pdf(id);
    check(`PDF z numeru na liście (${id === A ? 'potwierdzenie' : 'faktura'})`, 200 === p.status && /application\/pdf/.test(p.typ) && '%PDF-' === p.poczatek, JSON.stringify({ ...p, b: undefined }));
    if (id === A) fs.writeFileSync(path.join(shots, `dokumenty-potwierdzenie-${engine}.pdf`), p.b);
  }
  const bezNonce = await page.request.get((await wiersz(page, A).locator('[data-fz-dok-stan] a').getAttribute('href')).replace(/_wpnonce=[^&]+/, '_wpnonce=zly'));
  check('PDF bez ważnego podpisu linku → odmowa', 403 === bezNonce.status(), String(bezNonce.status()));

  await wiersz(page, A).locator('.pjo-expand-btn').click();
  const pA = panel(page, A);
  check('panel A: wysłane do klienta, PDF, „Wyślij jeszcze raz”, formularz faktury', /wysłane do klienta/.test(await pA.innerText()) && 1 === (await pA.locator('[data-fz-dok-pdf]').count()) && 1 === (await pA.locator('[data-fz-dok-co="mail"]').count()) && 1 === (await pA.locator('[data-fz-dok-faktura]').count()), await pA.innerText());
  await zrzut('panel', page.locator(`#pjo-items-g${A}`));
  const klik = async (co) => {
    const kom = pA.locator('[data-fz-dok-komunikat]');
    await pA.locator(`[data-fz-dok-co="${co}"]`).first().click();
    await page.locator(`[data-fz-dok="galeria:${A}"] [data-fz-dok-komunikat][data-fz-dok-wynik]`).waitFor({ timeout: 60000 });
    const out = { wynik: await kom.getAttribute('data-fz-dok-wynik'), tekst: await tekst(kom) };
    await kom.evaluate((e) => e.removeAttribute('data-fz-dok-wynik'));
    return out;
  };
  let o = await klik('mail');
  check('„Wyślij jeszcze raz” → wysłane', 'ok' === o.wynik && /wysłane do klienta/.test(o.tekst), JSON.stringify(o));
  await pA.locator('[data-fz-dok-faktura] summary').click();
  for (const [p, v] of Object.entries(FIRMA)) await pA.locator(`[data-fz-dok-pole="${p}"]`).fill('nip' === p ? '646-240-59-07' : v);
  o = await klik('faktura');
  check('faktura na NIP z literówką → odmowa z powodem, wpisane dane zostają', 'odmowa' === o.wynik && /NIP/.test(o.tekst) && FIRMA.nazwa === (await pA.locator('[data-fz-dok-pole="nazwa"]').inputValue()), JSON.stringify(o));
  await pA.locator('[data-fz-dok-pole="nip"]').fill(FIRMA.nip);
  o = await klik('faktura');
  const wA = async (rodzaj) => (await pA.locator(`[data-fz-dok-wiersz="${rodzaj}"]`).innerText()).replace(/\s+/g, ' ');
  check('poprawny NIP → faktura wystawiona i wysłana, potwierdzenie „zastąpione fakturą”', 'ok' === o.wynik && /wysłane do klienta/.test(await wA('faktura')) && /zastąpione fakturą/.test(await wA('potwierdzenie')), `${JSON.stringify(o)} | ${await pA.innerText()}`);
  check('znaczek na liście zmienia się na fakturę bez odświeżania', 'wystawiony' === (await stanZnaczka(page, A)) && !/PS/.test(await znaczek(page, A).innerText()), await znaczek(page, A).innerText());
  check('drugiej faktury nie da się zlecić z panelu', 0 === (await pA.locator('[data-fz-dok-faktura]').count()) && 0 === (await pA.locator('[data-fz-dok-co="potwierdzenie"]').count()));
  await zrzut('panel-faktura', page.locator(`#pjo-items-g${A}`));
  await page.locator(`#pjo-items-g${A} [data-fz-wiad-wpis]`).first().waitFor({ timeout: 30000 });
  const historia = (await page.locator(`#pjo-items-g${A} [data-fz-wiad-wpis]`).allInnerTexts()).join(' ‖ ');
  check('w historii wiadomości jest wysłany PDF', /Wysłano PDF: Potwierdzenie sprzedaży PS/.test(historia), historia.slice(0, 300));
}

async function zwroty(page, zrzut, ids) {
  const [A, B, C] = ids;
  await lista(page, ids);
  check('C po zwrocie całości: potwierdzenie anulowane i przekreślone', 'anulowany' === (await stanZnaczka(page, C)) && 1 === (await znaczek(page, C).locator('s').count()), await stanZnaczka(page, C));
  check('A po zwrocie części: faktura zostaje, znaczek ostrzega', 'wystawiony' === (await stanZnaczka(page, A)) && /⚠/.test(await tekst(znaczek(page, A))), `${await stanZnaczka(page, A)} ${await tekst(znaczek(page, A))}`);
  console.log(`  (opis A: ${await znaczek(page, A).getAttribute('title')})`);
  check('B bez zwrotu: bez zmian', 'wystawiony' === (await stanZnaczka(page, B)) && /🧾/.test(await tekst(znaczek(page, B))), await tekst(znaczek(page, B)));
  await zrzut('zwroty', wiersz(page, A));
}

(async () => {
  const browser = 'firefox' === engine ? await firefox.launch() : await chromium.launch({ channel: 'msedge' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
  const cookies = JSON.parse(fs.readFileSync(cookieFile, 'utf8'));
  if (process.env.FOTO_STAGING_TOKEN) cookies.push({ name: 'mk_staging', value: process.env.FOTO_STAGING_TOKEN, domain: HOST, path: '/', secure: true, httpOnly: true, sameSite: 'Lax' });
  await ctx.addCookies(cookies);
  const page = await ctx.newPage();
  page.setDefaultNavigationTimeout(90000);
  page.on('dialog', (d) => d.accept()); // „Potwierdzić wpłatę…?”, „Wystawić fakturę…?”
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  const zrzut = async (nazwa, co = page.locator('form:has([data-fz-kwitek-adres])')) => { if (await co.count()) await co.first().screenshot({ path: path.join(shots, `dokumenty-${nazwa}-${engine}.png`) }); };
  const etapy = { ustawienia, wplaty, dokumenty, zwroty };
  if (!etapy[etap]) throw new Error('etap: ustawienia | wplaty | dokumenty | zwroty');
  const ids = 'ustawienia' === etap ? [] : arg.split(',');
  if ('ustawienia' !== etap && !(3 === ids.length && ids.every((i) => /^[1-9]\d*$/.test(i)))) throw new Error('podaj trzy id zamówień: A,B,C');
  console.log(`-- ${etap} (${engine}) --`);
  await etapy[etap](page, zrzut, ids);
  check('0 błędów JS', 0 === errors.length, JSON.stringify(errors));
  await browser.close();
  console.log(fails ? `\n${fails} FAIL` : '\nwszystko OK');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.error('BŁĄD', e.message.split('\n')[0]); process.exit(2); });
