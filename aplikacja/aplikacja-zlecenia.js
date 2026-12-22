// FotoZlecenia — aplikacja na telefon (2.14.0): zakładki „Pakowanie” (zdjęcia odbitek i dodatków do włożenia do paczki,
// bez wersji cyfrowej) i „Wiadomości” (wątki zamówień, odpowiedzi klientów, odpowiedź z telefonu). Korzysta z zapytań,
// komunikatów i przełączania ekranów z aplikacja.js (window.FZApp). Treść tylko przez textContent.
(() => {
  const { $, zapytaj, toast, pokazBlad, otworz, znaczek, arkusz, ODSWIEZ } = window.FZApp;
  const el = (tag, klasa, tekst) => {
    const e = document.createElement(tag);
    if (klasa) e.className = klasa;
    if (tekst !== undefined) e.textContent = tekst;
    return e;
  };
  let watekId = 0;
  let powrot = 'wiadomosci';

  /* ---- zdjęcie w powiększeniu ---- */
  function powieksz(f) {
    const img = $('[data-zdjecie-img]');
    img.src = f.podglad || f.miniatura;
    img.alt = f.plik;
    $('[data-zdjecie-opis]').textContent = `${f.plik} × ${f.sztuki}`;
    $('[data-zdjecie]').hidden = false;
  }
  $('[data-zdjecie-zamknij]').onclick = () => {
    $('[data-zdjecie]').hidden = true;
    $('[data-zdjecie-img]').removeAttribute('src');
  };

  /* ---- pakowanie ---- */
  function zdjecie(f) {
    const li = el('li', 'zdjecie');
    if (f.miniatura) {
      const przycisk = el('button', 'zdjecie-przycisk');
      przycisk.type = 'button';
      przycisk.dataset.zdjecieOtworz = '';
      const img = el('img');
      img.src = f.miniatura;
      img.alt = f.plik;
      img.loading = 'lazy';
      img.decoding = 'async';
      przycisk.append(img);
      przycisk.onclick = () => powieksz(f);
      li.append(przycisk);
    } else {
      li.append(el('div', 'zdjecie-brak', 'brak zdjęcia w galerii'));
    }
    li.append(el('span', 'ile', `× ${f.sztuki}`), el('span', 'plik', f.plik || '—'));
    return li;
  }

  function kartaPakowania(z) {
    const li = el('li', 'karta');
    li.dataset.pakowanie = z.id;
    const gora = el('div', 'karta-gora');
    gora.append(el('span', 'nr', `#${z.numer}`), el('span', 'znacznik', z.status));
    li.append(gora, el('div', 'kto', z.klient || 'Pakiet / bez nazwy dziecka'), el('div', 'szary', `${z.sesja}${z.kiedy ? ` · wpłata ${z.kiedy}` : ''} · ${z.sztuk} szt.`));
    if (z.odbior) li.append(odbiorKarty(z.odbior));
    z.linie.forEach((l) => {
      const linia = el('p', 'linia', `${l.nazwa} × ${l.sztuki}${l.dziecko ? ` · ${l.dziecko}` : ''}`);
      linia.dataset.linia = '';
      li.append(linia);
      if (l.zdjecia.length) {
        const ul = el('ul', 'zdjecia');
        ul.append(...l.zdjecia.map(zdjecie));
        li.append(ul);
      }
    });
    const napisz = el('button', 'przycisk-drugi', z.nowe > 0 ? `✉ Wiadomości (nowe: ${z.nowe})` : '✉ Wiadomości do klienta');
    napisz.type = 'button';
    napisz.dataset.napisz = z.id;
    napisz.onclick = () => otworzWatek(z.id, 'pakowanie');
    const gotowe = el('button', 'przycisk-glowny', 'Spakowane — zrealizowane');
    gotowe.type = 'button';
    gotowe.dataset.zrealizuj = z.id;
    gotowe.onclick = () => zrealizuj(z, li, gotowe);
    li.append(gotowe, napisz);
    return li;
  }

  /* 2.26.0: oddział i odbiór z ustawień sesji (FotoWybór) — zdjęcie oddziału pomaga trafić z paczką. */
  function odbiorKarty(o) {
    const wiersz = el('div', 'odbior');
    wiersz.dataset.odbior = '';
    if (o.zdjecie) {
      const img = document.createElement('img');
      img.src = o.zdjecie;
      img.alt = '';
      img.loading = 'lazy';
      wiersz.append(img);
    }
    const opis = [o.oddzial, o.sposob, o.kiedy, o.miejsce].filter(Boolean).join(' · ');
    wiersz.append(el('span', 'szary', opis || 'Oddział bez ustawionego odbioru'));
    return wiersz;
  }

  function opisRealizacji(z) {
    if (!z.pisz) return 'Zamówienie zniknie z pakowania. Klient nie ma adresu e-mail, więc wiadomości nie dostanie.';
    if (z.odbior && z.odbior.wiadomosc) return `Zamówienie zniknie z pakowania, a klient dostanie wiadomość o odbiorze: ${[z.odbior.sposob, z.odbior.kiedy].filter(Boolean).join(', ')}.`;
    return 'Zamówienie zniknie z pakowania, a klient dostanie wiadomość, że jest zrealizowane — bez dnia i miejsca odbioru, bo sesja nie ma ich ustawionych.';
  }

  async function zrealizuj(z, li, przycisk) {
    const opis = opisRealizacji(z);
    if (!(await arkusz(`Zamówienie #${z.numer} zrealizowane?`, opis, 'Tak, zrealizowane'))) return;
    przycisk.disabled = true;
    try {
      const d = await zapytaj(`pakowanie/${z.id}`, { method: 'POST', body: {} });
      toast(d.komunikat, !d.ok);
      li.classList.add('znika');
      setTimeout(() => { pakowanie().catch(pokazBlad); }, 320);
    } catch (e) {
      przycisk.disabled = false;
      pokazBlad(e);
    }
  }

  async function pakowanie() {
    const d = await zapytaj('pakowanie');
    $('[data-pak]').replaceChildren(...d.zamowienia.map(kartaPakowania));
    $('[data-pak-pusto]').hidden = d.zamowienia.length > 0;
    $('[data-pak-suma]').textContent = d.zamowienia.length ? `Do spakowania: ${d.zamowienia.length} zam. · ${d.sztuk} szt.` : '';
  }

  /* ---- wiadomości: lista wątków ---- */
  function kartaWatku(w) {
    const li = el('li', 'karta watek-karta');
    li.dataset.watek = w.id;
    li.tabIndex = 0;
    li.setAttribute('role', 'button');
    const gora = el('div', 'karta-gora');
    gora.append(el('span', 'nr', `#${w.numer}`), el('span', 'szary', w.kiedy));
    li.append(gora, el('div', 'kto', w.klient || '—'), el('div', 'szary', `${w.od_klienta ? '↩ ' : ''}${w.skrot}`));
    if (w.nowe > 0) li.append(el('span', 'znacznik nowa', w.nowe === 1 ? 'nowa odpowiedź' : `nowe odpowiedzi: ${w.nowe}`));
    li.onclick = () => otworzWatek(w.id, 'wiadomosci');
    li.onkeydown = (e) => { if (e.key === 'Enter') otworzWatek(w.id, 'wiadomosci'); };
    return li;
  }

  async function wiadomosci() {
    const d = await zapytaj('wiadomosci');
    $('[data-watki]').replaceChildren(...d.watki.map(kartaWatku));
    $('[data-watki-pusto]').hidden = d.watki.length > 0;
    znaczek(d.nowe);
  }

  /* ---- wiadomości: wątek jednego zamówienia ---- */
  function wpis(w) {
    const li = el('li', w.od_klienta ? 'wpis klient' : 'wpis');
    if (w.niewyslana) li.classList.add('niewyslana');
    li.dataset.wpis = w.od_klienta ? 'klient' : 'sklep';
    li.append(el('div', 'wpis-meta', `${w.od_klienta ? '↩ ' : ''}${w.kto} · ${w.kiedy}${w.niewyslana ? ' · nie wysłano' : ''}`), el('div', 'wpis-tresc', w.tresc));
    return li;
  }

  async function watek() {
    const d = await zapytaj(`wiadomosci/${watekId}`);
    $('[data-tytul]').textContent = `Zamówienie #${d.numer}`;
    $('[data-watek-kto]').textContent = d.klient || '—';
    $('[data-watek-sesja]').textContent = d.sesja;
    $('[data-watek-wpisy]').replaceChildren(...d.wpisy.map(wpis));
    $('[data-watek-pusto]').hidden = d.wpisy.length > 0;
    $('[data-watek-form]').hidden = !d.pisz;
    $('[data-watek-bez-adresu]').hidden = d.pisz;
    const ostatni = $('[data-watek-wpisy]').lastElementChild;
    if (ostatni) ostatni.scrollIntoView({ block: 'nearest' });
  }

  function otworzWatek(id, skad) {
    watekId = id;
    powrot = skad;
    $('[data-watek-wpisy]').replaceChildren();
    $('[data-watek-tresc]').value = '';
    otworz('watek');
  }

  $('[data-watek-wstecz]').onclick = () => otworz(powrot);
  $('[data-watek-form]').addEventListener('submit', async (e) => {
    e.preventDefault();
    const pole = $('[data-watek-tresc]');
    const przycisk = $('[data-watek-wyslij]');
    if (!pole.value.trim()) return;
    przycisk.disabled = true;
    try {
      const d = await zapytaj(`wiadomosci/${watekId}`, { method: 'POST', body: { tresc: pole.value } });
      toast(d.komunikat, !d.ok);
      if (d.ok) pole.value = '';
      await watek();
    } catch (err) {
      pokazBlad(err);
    } finally {
      przycisk.disabled = false;
    }
  });

  Object.assign(ODSWIEZ, { pakowanie, wiadomosci, watek });
})();
