// Stawia prawdziwego Kwitka (kod z jego repo, osobny schemat w lokalnej bazie testowej, atrapa fakturowni) i puszcza na
// nim proba.php. Wymaga Node 24, `php` z rozszerzeniem mbstring i lokalnego PostgreSQL-a jak `npm test` w Kwitku.
//   KWITEK_REPO=D:/CLAUDE/GitHub/lukruk33/kwitek node tests/kwitek-proba/kwitek.mjs "php -d extension=mbstring"
// Dla stagingu (E2E dokumenty.e2e.js) zamiast proby zostaje włączony i zapisuje klucze próbnych firm do pliku;
// skasowanie pliku = koniec i sprzątanie. Staging widzi go tunelem: plink -R 127.0.0.1:18218:127.0.0.1:18218
//   node tests/kwitek-proba/kwitek.mjs serwuj 18218 <plik-z-kluczami.json>
import { spawn } from "node:child_process";
import { randomBytes } from "node:crypto";
import { existsSync, writeFileSync } from "node:fs";
import { createServer } from "node:http";
import { createRequire } from "node:module";
import { join } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const repo = process.env.KWITEK_REPO ?? "D:/CLAUDE/GitHub/lukruk33/kwitek";
const modul = (plik) => import(pathToFileURL(join(repo, plik)).href);
const { pino } = createRequire(join(repo, "package.json"))("pino");
const [{ utworzAplikacje }, { utworzFirme, utworzIntegracje }, { zapiszPolaczenie }, { bazaTestowa }, { atrapaFakturowni }, { szyfrZKlucza }] = await Promise.all(
  ["src/aplikacja.ts", "src/firmy.ts", "src/ksiegowosc/polaczenia.ts", "src/test-baza.ts", "src/test-fakturownia.ts", "src/wspolne/szyfr.ts"].map(modul),
);

const SKOK_ZEGARA_MS = 180_000; // Zegar usługi skacze o 3 minuty na żądanie — „ponów po 2 minutach” bez czekania.

function php(srodowisko) {
  const [program, ...argumenty] = (process.argv[2] ?? "php").split(" ");
  const proces = spawn(program, [...argumenty, fileURLToPath(new URL("proba.php", import.meta.url))], { env: { ...process.env, ...srodowisko }, stdio: "inherit" });
  return new Promise((gotowe, odrzuc) => proces.on("error", odrzuc).on("close", gotowe));
}

const SERWUJ = process.argv[2] === "serwuj";

async function czekajNaSkasowanie(plik, klucze) {
  writeFileSync(plik, JSON.stringify(klucze));
  while (existsSync(plik)) await new Promise((dalej) => setTimeout(dalej, 1000));
  return 0;
}

const { pula, sprzataj } = await bazaTestowa();
const atrapa = await atrapaFakturowni();
const szyfr = szyfrZKlucza(randomBytes(32).toString("base64"));
const serwer = createServer();
await new Promise((gotowe) => serwer.listen(SERWUJ ? Number(process.argv[3]) : 0, "127.0.0.1", gotowe));
let kod = 1;
try {
  const adres = `http://127.0.0.1:${serwer.address().port}`;
  let zadan = 0;
  const teraz = () => new Date(Date.now() + (SERWUJ ? 0 : (zadan += 1) * SKOK_ZEGARA_MS));
  serwer.on("request", utworzAplikacje({ pula, log: pino({ level: "silent" }), teraz, szyfr, adresProgramu: () => atrapa.adres, adresPubliczny: adres }));
  const zwolniona = { adres: "ul. Próbna 1, 39-300 Mielec", zwolnionaZVat: true };
  const bez = await utworzFirme(pula, { ...zwolniona, nazwa: "Próbna zwolniona", nip: "6462405906" });
  const ksiegowa = await utworzFirme(pula, { ...zwolniona, nazwa: "Próbna z księgowością", nip: "5252248481" });
  await zapiszPolaczenie(pula, szyfr, ksiegowa.id, { konto: atrapa.konto, token: atrapa.token });
  const klucze = {
    KWITEK_ADRES: adres,
    KWITEK_KLUCZ: (await utworzIntegracje(pula, bez.id, "Próba FotoZleceń")).klucz,
    KWITEK_KLUCZ_KSIEGOWY: (await utworzIntegracje(pula, ksiegowa.id, "Próba FotoZleceń")).klucz,
  };
  if (SERWUJ) {
    kod = await czekajNaSkasowanie(process.argv[4], klucze);
    console.log(`Koniec. W programie księgowym (atrapa): ${atrapa.faktury.length} faktur.`);
  } else {
    atrapa.awaria = { status: 500 };
    kod = await php(klucze);
    console.log(`W programie księgowym (atrapa): ${atrapa.faktury.length} faktury — mają być 2.`);
    if (atrapa.faktury.length !== 2) kod = 1;
  }
} finally {
  serwer.closeAllConnections();
  await new Promise((gotowe) => serwer.close(gotowe));
  await atrapa.zamknij();
  await sprzataj();
}
process.exit(kod === 0 ? 0 : 1);
