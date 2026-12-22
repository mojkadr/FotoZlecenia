# FotoZlecenia (dawniej PhotoJob Organizer)

**Wersja:** 2.0.0 — listopad 2026. Historia zmian: `CHANGELOG.md`.

**Przejście z PhotoJob Organizer:** wgraj `releases/fotozlecenia-<wersja>.zip` (Wtyczki → Dodaj → Wyślij) i włącz.
Aktywacja sama wyłącza PhotoJoba i kopiuje jego dane (ustawienia, licznik numerów wydruków, hasło NAS-a, tabele,
pracowników) — stan na ekranie FotoZlecenia → Przegląd. Stare dane zostają, folder `photojob-organizer` można potem
usunąć. Włączony obok stary PhotoJob = FotoZlecenia czekają z komunikatem.

**Jedna lista zamówień (2.4.0):** z FotoPanelem i FotoWyborem zamówienia z galerii są na liście „Zamówienia” razem
z zamówieniami sklepu (osobnej zakładki „Zamówienia z galerii” już nie ma; jej stary adres pokazuje wspólną listę).
Zamówienie z galerii opłacane w kasie WooCommerce to jeden wiersz sklepu z oznaczeniem „🖼 z galerii”; z Fluent Carta
i pakietu z góry — wiersz wpleciony po dacie (stronicowanie zostaje po zamówieniach sklepu). Wyciąg z banku podpowiada
wpłaty, „Potwierdź wpłatę” per zamówienie, zaznaczone → folder druku (sklep i galerie pod jednym numerem, pliki galerii
kopiowane połączeniem FotoPanelu z NAS-em). Kontrakt: README FotoPanelu, „Kontrakt FotoWybór → FotoZlecenia” (API 2).
Od 2.19.0 do folderu druku idą tylko zamówienia z odbitkami: same JPG, pliki RAW i nieopłacone z galerii zostają poza
paczką (bez numeru wydruku), więc „zaznacz wszystkie” → „Zbuduj NOWY folder druku” jest bezpieczne. Od 2.19.1 pomija
też zamówienia z numerem wydruku innej paczki (bez podwójnego druku); „Dodaj” do tej samej paczki je przyjmuje.

**Zamówienie z kilku sesji (2.20.0, FotoWybór 0.3.0, kontrakt zleceń 10):** rodzic płaci raz za zdjęcia z kilku sesji,
a na liście stoi po jednym zamówieniu na sesję, z tym samym numerem z kasy — „część 1 z 2” przy numerze, z kwotą całej
wpłaty. „Potwierdź wpłatę” na jednej części opłaca wszystkie. Folder druku bierze zawsze całe zamówienie (zaznaczona
część dociąga resztę), a pliki części mają w nazwie `900-1`, `900-2`. Dokument sprzedaży jest jeden na wpłatę, przy
pierwszej części. Logika: `includes/class-fz-czesci.php`.

**Wersja elektroniczna do zamówienia z wydrukiem (2.27.0, FotoDostęp 0.3.9):** w rozwiniętym wierszu opłaconego
zamówienia z galerii z odbitkami stoi „📲 Wyślij wersję elektroniczną”. Klient, który nie odbierze odbitek na czas,
dostaje mailem link do tych zdjęć (rok ważności, bez opłaty). Drugie kliknięcie nie wysyła drugiego maila, tylko pokazuje
link. Logika: `includes/class-fz-cyfrowa.php`, przycisk i AJAX: `admin/class-fz-cyfrowa-panel.php`.

**Poprawki okna wiadomości i szablonów (2.22.1):** rozwinięty wiersz zajmuje tylko widoczną szerokość listy (lista
bywa szersza niż ekran) i zostaje na ekranie po przewinięciu listy w bok, więc otwarcie okna wiadomości nie przesuwa widoku. Lista „Szablon:” stoi w linii adresu;
bez szablonów jest tam odnośnik do ustawień. W zakładce „Szablony wiadomości” przycisk „+ Dodaj kolejny szablon”.
Lista zamówień mieści się w oknie przeglądarki także przy powiększeniu 125% (przyciski akcji się zawijają, lista statusu
ma do 150 px, długi e-mail się łamie), a okno wiadomości obok pozycji ma najwyżej 420 px na treść
i zaczyna się w linii kolumny „Kwota”.

**Wiadomości po prawej i szablony (2.22.0):** na ekranie od 1101 px rozwinięty wiersz zamówienia ma dwie części —
po lewej pozycje i dokument sprzedaży, po prawej okno „Wiadomości z klientem” (najwyżej połowa szerokości). Powtarzalne
treści zapisuje się w Ustawienia → „Szablony wiadomości”; w oknie wiadomości wybiera się je z listy „Szablon:”.
Pliki: `includes/class-fz-szablony.php`, `admin/class-fz-szablony-panel.php`, `admin/class-fz-wiadomosci-panel.php`.

**Pasek „Zaznaczone” (2.21.1):** wyróżniony przycisk druku idzie za wyborem — bez folderu na liście „Zbuduj NOWY folder
druku”, po wybraniu istniejącego „+ Dodaj do <numer>”. „Usuń zaznaczone” stoi osobno po prawej. Plik:
`admin/class-fz-pasek-zaznaczonych.php`.

**Ślad nadania dostępu i druk bez wpłaty (2.21.0):** znaczek „✅ dostęp nadany” przy zamówieniu zostaje po przeładowaniu
listy i mówi, kiedy do klienta wyszedł mail z linkiem (albo ostrzega, że nie wyszedł) — `includes/class-fz-wydanie.php`.
W sprawdzeniu paczki druku zamówienie z galerii czekające na wpłatę można dodać do paczki na własne ryzyko: pole przy
numerze i „Dodaj zaznaczone mimo braku wpłaty”. Bez zatwierdzenia nieopłacone zostaje poza paczką, jak od 2.19.0.

**Usuń zaznaczone (2.5.0):** zaznaczone zamówienia (np. testowe) usuwa przycisk w pasku zaznaczonych. Sklep i spoza
sklepu → kosz WooCommerce (do przywrócenia), zamówienia z galerii usuwa FotoWybór: najpierw w kasie (Woo do kosza, Fluent Cart
na stałe — prawdziwego opłaconego FC nie usunie, testowe tak; pakiet z góry wraca do wolnych), potem swoje dane. Odmowa =
zamówienie zostaje, powód w komunikacie nad listą.

**Miniatury z NAS-a (2.4.0):** rozwinięte zamówienie pokazuje miniaturę każdej pozycji — z galerii gotową miniaturę
FotoPanelu, a pozycja sklepu albo spoza sklepu bez obrazka produktu miniaturę z pliku w magazynie na NAS-ie (po nazwie,
jak paczka druku; pobranie raz, potem z chronionego cache). Produkt nie musi mieć zdjęcia w Mediach.

**Moduł FotoPanelu (2.2.0):** przy włączonym FotoPanelu FotoZlecenia są pozycją w jego menu (jak FotoWybór i FotoDostęp),
ekrany przełączają zakładki, a licencję i aktualizacje daje klucz FotoPanelu (moduł `fotozlecenia` na serwerze
aktualizacji). Bez FotoPanelu, i dla pracownika recepcji, który menu FotoPanelu nie widzi — własne menu jak dotąd.

**Ustawienia (2.3.0):** Firma, NAS i ścieżki, Etykiety, Sklepy zewnętrzne. Przy FotoPanelu połączenie z NAS-em (host, konto,
hasło) daje FotoPanel → Połączenie z NAS, a tu zostają ścieżki (foldery klientów, magazyn zdjęć, budowanie druku), formaty
odbitek i numeracja wydruków. Lista zamówień pokazuje metodę płatności z zamówienia (kolumna „Płatność”).

**Dokumenty sprzedaży (2.18.0):** Ustawienia → „Kwitek (dokumenty)” → klucz sklepu z panelu Kwitka. Opłacone zamówienie
z galerii samo dostaje potwierdzenie sprzedaży (albo fakturę, gdy klient podał w kasie NIP), klient — mail z PDF-em.
Numer i stan są na liście zamówień, reszta przycisków w rozwiniętym wierszu. Fakturownię podpina się w Kwitku. Kod:
`FotoZlecenia_Kwitek` (ustawienia i HTTP), `FotoZlecenia_Dokumenty` (treść i reguły), `…_Dane` (zamówienie), `…_Baza`,
`…_Kolejka` (haki, cron, ponawianie), `…_Mail`, `…_Panel`.

Wtyczka WordPress do organizacji zamówień fotograficznych, kompletacji zdjęć w struktury per zamówienie i generowania raportów księgowych. Zaprojektowana dla studia fotograficznego sprzedającego odbitki przez WooCommerce.

## Roadmapa modułów

| Faza | Status | Zawartość |
|------|--------|-----------|
| **A** | ✅ v1.1.0 | Fundament: tabele DB, role (admin/pracownik), Settings page (7 zakładek) |
| **B** | ⏳ | Dashboard zamówień (14 kolumn, filtry sezon/rok/status, inline edit) |
| **C** | ⏳ | Folder Builder QNAP (auto-kopiowanie z magazynu sesji wg konwencji `{Sezon}/{NrZam}/{Typ}/{Rozmiar}/`) |
| **D** | ⏳ | Reception Module + Etykiety na koperty (PDF arkusze Avery A4) |
| **E** | ✅ v1.0+ | Eksport XLSX księgowy |
| **F** | ⏳ | Print Export (ZIP+CSV dla nphoto; opcjonalnie browser bot) |

## Role

- **Administrator / Shop Manager** — pełen dostęp (finanse, raporty, ustawienia, zarządzanie zamówieniami)
- **Pracownik Foto** (`pjo_worker`) — TYLKO przyjęcie odbitek (sprawdzanie zawartości paczek) i drukowanie etykiet. **Bez dostępu do kwot, maili i adresów klientów** (poza modułem etykiet, gdzie adres jest potrzebny).

## Opis

PhotoJob Organizer to narzędzie stworzone specjalnie dla fotografów prowadzących sklep internetowy na WooCommerce. Wtyczka automatycznie generuje zestawienia transakcji w formacie Excel lub CSV, gotowe do przekazania księgowej.

## Funkcje

### Raport księgowy — zestawienie transakcji z wyciągu

FotoPanel → Kwitek → zakładka „Raport księgowy”. Wgrywasz wyciąg z banku w formacie MT940 (plik `.sta`, jeden albo
kilka miesięcy) i dostajesz zestawienie w układzie, którego oczekuje księgowa:
- arkusz na każdy miesiąc (według daty wpłaty z wyciągu), gotowy do druku na A4 poziomo — suma strony, przeniesienie,
  razem, miejsce na podpis;
- kolumny: Data zakupu | Nr zam. | Status | Klient | Przychód netto [zł] | Sposób płatności | Data płatności | Uwagi;
- źródła: sklep WooCommerce, zamówienia z galerii FotoWyboru, opłacone zamówienia starego sklepu z archiwum;
- zwroty opisane w uwagach same; przelewy własne, wewnętrzne i wydatki spoza sklepu pominięte;
- arkusz „Kontrola (nie drukuj)”: zamówienia do potwierdzenia w sklepie i wpływy, których nie udało się przypisać.

Format XLSX albo CSV (miesiące jeden pod drugim). Pliku wyciągu wtyczka nie zapisuje. Stary formularz „zakres dat →
zamówienia według daty zakupu” usunięty w 2.25.1 — szczegóły w CHANGELOG.

## Wymagania

- WordPress 5.8 lub nowszy
- PHP 7.4 lub nowszy
- WooCommerce 5.0 lub nowszy

## Instalacja

1. Pobierz pliki wtyczki
2. Przenieś folder `PhotoJob-Organizer` do katalogu `/wp-content/plugins/`
3. Aktywuj wtyczkę w panelu administracyjnym WordPress w menu "Wtyczki"
4. Raport księgowy: FotoPanel → Kwitek → zakładka „Raport księgowy”

## Struktura plików

```
PhotoJob-Organizer/
├── photojob-organizer.php          # Główny plik wtyczki
├── includes/
│   └── class-accounting-table-generator.php  # Zamówienia sklepu do zestawienia i aplikacji
├── admin/
│   ├── class-admin-menu.php                  # Menu administracyjne
│   ├── class-accounting-report-page.php      # Strona raportu
│   └── css/
│       └── admin-styles.css                  # Style administracyjne
├── dcs/
│   └── zestawienie-ksiegowosc/              # Przykładowe zestawienia
└── README.md                                 # Ten plik
```

## Testy

    php -d extension_dir=<php>\ext -d extension=mbstring tests/run.php            # logika bez WordPressa
    php tests/negative-controls.php "<to samo polecenie php>"                       # każda odtworzona wada MUSI wywrócić test

Staging `foto.margol.xce.pl` (pliki z `tests/staging/` do katalogu domowego, `wp` z katalogu strony):

    wp eval-file ~/perf-dane.php produkty | zamowienia <od> <ile> | meta | stan | sprzataj   # 1500 zamówień serii `_pjo_perf`
    wp eval-file ~/perf-pomiar.php        # czasy, liczba zapytań i md5 wyniku każdego ekranu (md5 przed = po zmianie)
    wp eval-file ~/perf-legacy.php kopiuj | porownaj | sprzataj   # gałąź SQL dla klasycznych tabel = gałąź HPOS
    bash ~/perf-http.sh                   # pełne żądania stron (ciasteczka z tmp-admin.sh FotoPanelu)
    NODE_PATH=D:\CLAUDE\node-tools\node_modules node tests/e2e/zamowienia.e2e.js <ciasteczka> <zrzuty> [edge|firefox] [liczba-w-miesiącu]
    bash ~/migracja-e2e.sh                # PhotoJob → FotoZlecenia (z migracja-staging.php i ~/fz.zip): zasiew, aktywacja, strażniki
    NODE_PATH=… node tests/e2e/fotozlecenia-panel.e2e.js <ciasteczka> <zrzuty> [edge|firefox]   # nazwa, menu, brak ostrzeżenia HPOS
    wp eval-file ~/galerie-staging.php prepare | stan | cleanup   # zamówienie z galerii (Woo, przelew) do ręcznego testu A1
    # Aplikacja 2.14.0 (pakowanie ze zdjęciami, wiadomości): tmp-admin.sh create → pakowanie-staging.php prepare (wypisuje G_ID, PLIKI)
    #   → aplikacja-zlecenia-staging.php oplac <G_ID> (wypisuje numer) → node tests/e2e/aplikacja-zlecenia.e2e.js <ciasteczka> <zrzuty>
    #   <G_ID> <numer> <PLIKI> (WebKit iPhone 13; wyświetlenie zdjęć w Edge z profilem iPhone'a — WebKit na Windows nie dekoduje AVIF)
    #   → aplikacja-zlecenia-staging.php stan <G_ID> | cleanup <G_ID> → pakowanie-staging.php cleanup → tmp-admin.sh delete
    wp eval-file ~/lista-staging.php prepare | stan | cleanup     # wspólna lista: A (galeria, kasa Woo), B (galeria, FC), C (spoza sklepu)
    NODE_PATH=… node tests/e2e/lista.e2e.js <ciasteczka> <zrzuty> <A_WOO> <A_GAL> <B_GAL> <C_WOO> [edge|firefox]  # po każdym przebiegu nowe prepare
    wp eval-file ~/stronicowanie-staging.php prepare | cleanup    # 25 zamówień sklepu + 3 z galerii na granicach stron
    NODE_PATH=… node tests/e2e/stronicowanie.e2e.js <ciasteczka> <OD> <DO> <G1> <G2> <G3> [edge|firefox]
    # 2.15.0 — zamówienie spoza sklepu (prywatne, RAW) i strony listy; staging stoi za bramką, więc E2E idą przez
    # tests\staging\e2e-zlecenia.ps1 (pobiera token bramki do zmiennej środowiskowej, pliku nie zostawia):
    bash ~/zamowienie-reczne-e2e.sh wgraj | stan | sprzataj      # paczki FotoZleceń i FotoDostępu, konto testowe, dane obu testów
    tests\staging\e2e-zlecenia.ps1 stronicowanie <ciasteczka> <OD> <DO> <G1> <G2> <G3> [edge|firefox]
    tests\staging\e2e-zlecenia.ps1 zamowienie-reczne <ciasteczka> <zrzuty> [edge|firefox] [wyscig]
    #   pracuje na /MójKadr/_Testy: magazyn „TEST sesja”, RAW-y „TEST raw/Sesja A” (4 pliki RAW + 1 JPG — pliki-atrapy),
    #   wydania „TEST wydanie”; `stan` czyta bazę, NAS i dziennik maili stagingu, `sprzataj` przywraca ustawienia
    # 2.15.1 — nadawanie dostępu w tle: ten sam test sprawdza odpowiedź od razu (`w_tle`), wyjście ze strony zaraz po niej,
    #   znaczek „nadaję dostęp” przy zamówieniu, 🔓 dwa razy pod rząd (jedno wydanie) i zmianę znaczka bez odświeżania.
    #   `wgraj` bez paczki w katalogu domowym zostawia wtyczkę ze stagingu — przebieg na starej wersji to kontrola
    #   negatywna (5 sprawdzeń pada). Wdrożenie: tools/sesje-wdrozenie-fz2151.sh <domena> kopia | wgraj | stan | sprzataj
    # 2.16.0 — sprawdzenie plików przed budowaniem paczki, ✏️ poprawianie zamówień spoza sklepu, klucz jednorazowy:
    bash ~/druk-edycja-e2e.sh wgraj | dane | stan | sprzataj     # z tmp-admin.sh (FotoPanel) i druk-edycja-staging.php
    tests\staging\e2e-zlecenia.ps1 druk-edycja <ciasteczka> <zrzuty> <BRAK_ID> <RAW_ID> <SKLEP_ID> [edge|firefox]
    #   `wgraj` i `dane` wypisują trzy id (zamówienie z brakującym plikiem, RAW z nadanym dostępem, zamówienie bez
    #   znacznika „spoza sklepu”); przed drugą przeglądarką `dane` od nowa. Test buduje paczkę w „/MójKadr/_Testy/TEST druk”
    #   (ustawienia stagingu przestawia `wgraj`, przywraca `sprzataj` razem z folderami paczek testu). Spis magazynu jest
    #   postarzany o 2 godziny: bez braków ma zostać użyty bez skanu, przy braku — przeskanowany od nowa.
    #   Kontrola negatywna: `wgraj` bez paczki na 2.15.1 → test kończy się po 4 porażkach (brak klucza, drugie zamówienie
    #   z powtórzonego żądania, brak ✏️, ikona 🗂 w wierszach). Wdrożenie: tools/sesje-wdrozenie-fz2160.sh, etapy jak wyżej
    # 2.17.0 — foldery na NAS-ie w FotoPanelu, duble zamówień sprzątane po wpłacie:
    bash ~/sciezki-duble-e2e.sh wgraj | dane | stan | sprzataj   # z tmp-admin.sh (FotoPanel) i sciezki-duble-staging.php
    tests\staging\e2e-zlecenia.ps1 sciezki-duble <ciasteczka> <zrzuty> <IDS> [edge|firefox]
    #   `wgraj` i `dane` wypisują IDS=P=…,A=…,… (dziesięć zamówień testu: duble, inna ilość, inny klient, zamówienie
    #   w paczce druku, para dla wyłączonego automatu, drugi komplet); przed drugą przeglądarką `dane` od nowa. Test
    #   zmienia „Folder druku” w FotoPanelu na „/MójKadr/_Testy/TEST druk”, klika „Sprawdź” (próba zapisu) i przywraca
    #   poprzednią wartość; włącza automat dubli (`sprzataj` przywraca). `wgraj` wypisuje foldery przed aktualizacją i po.
    #   Kontrola negatywna: `wgraj` bez paczki na 2.16.0 → 12 sprawdzeń pada (brak pól w FotoPanelu, brak znaczków
    #   i paska, duble zostają po wpłacie). Wdrożenie: tools/sesje-wdrozenie-fz2170.sh <domena> kopia | wgraj | stan |
    #   duble-wlacz | sprzataj
    # 2.18.0 — dokumenty z Kwitka. Na prawdziwym Kwitku postawionym lokalnie (osobny schemat bazy, atrapa fakturowni):
    node tests/kwitek-proba/kwitek.mjs "php -d extension=mbstring"                     # sama kolejka, bez WordPressa
    node tests/kwitek-proba/kwitek.mjs serwuj 18218 <klucze.json>                      # …i dla stagingu, tunelem:
    plink -N -R 127.0.0.1:18218:127.0.0.1:18218 …                                      # skasowanie pliku kluczy = koniec
    wp eval-file ~/dokumenty-staging.php prepare <email A> <email B> <email C>         # wypisuje IDS=A,B,C
    tests\staging\e2e-zlecenia.ps1 dokumenty <ciasteczka> <zrzuty> ustawienia <klucze.json> [edge|firefox]
    tests\staging\e2e-zlecenia.ps1 dokumenty <ciasteczka> <zrzuty> wplaty <A,B,C>      # potem: wp cron event run fotozlecenia_dokumenty_teraz
    tests\staging\e2e-zlecenia.ps1 dokumenty <ciasteczka> <zrzuty> dokumenty <A,B,C>   # potem: … zwrot <email C> calosc, zwrot <email A> czesc, cron
    tests\staging\e2e-zlecenia.ps1 dokumenty <ciasteczka> <zrzuty> zwroty <A,B,C>      # na końcu: dokumenty-staging.php cleanup
    #   Zamówienia testu zakłada E2E kasy z repo FotoPanelu (`e2e-kasa.ps1 -Test kupujacy`; B z fakturą, A i C bez).
    #   Przed `dokumenty` wyłącznie próbna firma — nigdy klucz prawdziwej: numeracja potwierdzeń jest ciągła.
    # 2.19.0–2.19.1 — do druku tylko zamówienia z odbitkami, bez podwójnego druku (z tmp-admin.sh FotoPanelu i druk-odbitki-staging.php):
    wp eval-file ~/druk-odbitki-staging.php prepare | stan | cleanup   # wypisuje ODB/JPG/CZEKA/RAW/STARY _ID i _NUMER
    tests\staging\e2e-zlecenia.ps1 druk-odbitki <ciasteczka> <zrzuty> <ODB_ID> <ODB_NUMER> <JPG_ID> <JPG_NUMER> <CZEKA_ID> <CZEKA_NUMER> <RAW_ID> <RAW_NUMER> <STARY_ID> <STARY_NUMER> [edge|firefox]
    #   „Zaznacz wszystkie” → „Zbuduj NOWY folder druku” → „Buduj”. Test buduje paczkę w „/MójKadr/_Testy/TEST druk”.
    #   Potem druga runda „zaznacz wszystkie” (nic do druku) i „Dodaj” do tej samej paczki (tylko sprawdzenie).
    #   Kontrola negatywna: ten sam przebieg na 2.18.1 → 4 sprawdzenia padają (JPG i RAW w tabeli paczki i z numerem wydruku);
    #   na 2.19.0 padają sprawdzenia STARY i drugiej rundy (zamówienie z paczki budowane drugi raz).
    # 2.20.0 — zamówienie z kilku sesji (części). Zamówienie zakłada E2E FotoPanelu (`e2e-kasa.ps1 -Test rodzic0300`),
    #   id części wypisuje `wp eval-file ~/rodzic-0300.php stan` (linie „część: id=…”, pierwsza część = niższe id):
    tests\staging\e2e-zlecenia.ps1 czesci <ciasteczka> <zrzuty> <ID_1> <ID_2> [edge|firefox]
    #   Lista: znacznik „część n z 2” z kwotą wpłaty, link do obu części; „Potwierdź wpłatę” przy drugiej części opłaca obie.
    #   Druk: zaznaczona sama druga część → sprawdzenie pokazuje obie, pierwsza z uwagą „Dołożona sama” (test nie klika „Buduj”).
    #   Kontrola negatywna: jako ID_2 zamówienie z jednej sesji → padają sprawdzenia numeru i znacznika części.
    #   Wdrożenie (trzy paczki razem): tools/sesje-wdrozenie-fz2200.sh <domena> kopia | wgraj | stan | sprzataj
    # 2.21.0 — ślad nadania dostępu i druk bez wpłaty. Skrypty listy w prawdziwej przeglądarce, lokalnie: bez WordPressa,
    #   bazy, NAS-a i maili (strona z prawdziwych plików wtyczki, odpowiedzi serwera podstawia test):
    php tests/e2e/lokalnie-strona.php > <strona.html>
    node tests/e2e/lokalnie.e2e.js <strona.html> [edge|firefox]
    #   Znaczek po nadaniu ma napis z serwera (kiedy wyszedł mail); pole zatwierdzenia tylko przy czekającym na wpłatę;
    #   „Dodaj zaznaczone mimo braku wpłaty” wysyła numery do sprawdzenia i do budowania; następna paczka zaczyna bez zgody.
    #   Kontrola negatywna (na kopii repo): bez linii `stan.bez.forEach(…)` padają 4 sprawdzenia, z `bez: stan.bez`
    #   w `start()` (zgoda przechodzi na następną paczkę) — 1.
    #   Wdrożenie: tools/sesje-wdrozenie-fz2210.sh <domena> kopia | wgraj | stan | sprzataj
    # 2.21.1 — pasek „Zaznaczone”: ten sam test lokalny sprawdza, że wyróżniony przycisk idzie za wyborem folderu
    #   („Zbuduj NOWY” ↔ „Dodaj do <numer>”), także gdy wybór przywróciła przeglądarka po odświeżeniu.
    #   Kontrola negatywna (na kopii repo): bez linii `build.classList.toggle(…)` w skrypcie paska padają 3 sprawdzenia.
    #   Wdrożenie: tools/sesje-wdrozenie-fz2211.sh <domena> kopia | wgraj | stan | sprzataj
    # 2.22.0 — okno wiadomości po prawej i szablony: ten sam test lokalny mierzy układ rozwiniętego wiersza (1280 px:
    #   okno od połowy, najwyżej połowa szerokości; 900 px: pod pozycjami) i wybór szablonu (treść wskakuje do pola,
    #   pytanie przed zastąpieniem własnego tekstu, czyszczenie po wysłaniu, zamówienie bez adresu).
    #   Kontrola negatywna (na kopii repo): bez linii `.fz-rozwin { display:grid; … }` pada sprawdzenie układu,
    #   bez `ta.value = tresc;` — 6 sprawdzeń szablonów.
    #   Wdrożenie: tools/sesje-wdrozenie-fz2220.sh <domena> kopia | wgraj | proba (tylko staging) | stan | sprzataj
    # 2.22.1 — ten sam test lokalny: lista szersza niż ekran (okno wiadomości zostaje w widocznej części, ✉ nie przesuwa
    #   widoku — także po zmianie rozmiaru okna i po przewinięciu listy w bok o 500 px), lista „Szablon:” w linii adresu,
    #   „+ Dodaj kolejny szablon” (kolejne numery pól, limit 30). Strona testowa zawiera też formularz zakładki szablonów.
    #   Kontrola negatywna (na kopii repo): bez linii `.fz-rozwin { max-width:var(--fz-widok, none); … }` pada 5 sprawdzeń,
    #   bez samego `position:sticky; left:var(--fz-lewa, 0px);` — 2, pomiar na całej tabeli zamiast na jej rodzicu — 3,
    #   bez podmiany numeru w nazwie pola — 1.
    #   Szerokość listy (osobna strona i test):  php tests/e2e/lista-strona.php > lista.html
    #     node tests/e2e/lista-szerokosc.e2e.js lista.html [edge|firefox]
    #   Strona ma prawdziwy nagłówek, style i wiersze listy (sklep, spoza sklepu, galeria, archiwum) w układzie kokpitu;
    #   test: okna 1920, 1522 (ekran 1920 px przy 125%) i 1280 px bez poziomego przewijania przy zwiniętych i rozwiniętych
    #   wierszach, ✉ nie przesuwa widoku, okno wiadomości do 470 px i w linii kolumny „Kwota” (także w chwili rozwinięcia,
    #   bez przeskoku), długi adres spycha listę „Szablon:” pod siebie.
    #   Kontrola negatywna (na kopii repo): trzy poprawki listy cofnięte naraz — pada 11 sprawdzeń (lista 1353 px
    #   przy 1320 px miejsca w oknie 1522 px), każda z osobna — 4–5, okno wiadomości bez `max-width:420px` — 5,
    #   wyrównanie do „Kwoty” zepsute na 6 sposobów (bez znacznika kolumny, bez zmiennej w stylu, bez skryptu, liczone
    #   raz przy wczytaniu, od krawędzi ekranu, wcięcie komórki) — 5–7.
    #   Wdrożenie: tools/sesje-wdrozenie-fz2221.sh <domena> kopia | wgraj | stan | sprzataj
    # 2.23.0 — „Kwitek” jako osobna pozycja w menu (ustawienia + raport księgowy). Prawdziwy kokpit na lokalnym
    #   WordPressie (Playground CLI, PHP 8.1, bez Woo i bez danych klienta), Edge i Firefox:
    bash tests/e2e/kwitek-menu.sh                                     # paczka z VERSION (python build-zip.py)
    bash tests/e2e/kwitek-menu.sh releases/fotozlecenia-2.22.1.zip    # kontrola negatywna: stara paczka MUSI paść (2.23.0 też: Kwitek na końcu)
    # 2.24.0 — raport miesięczny według wpłat: ten sam kokpit puszcza najpierw tests/e2e/raport-miesieczny.e2e.js
    #   (zmyślony wyciąg MT940 w CP852: dwa pliki naraz → CSV bez powtórek, wybór zwrotów zapamiętany, XLSX, odmowa
    #   urwanego wyciągu i PDF-a komunikatem nad kartą). Kontrola negatywna: paczka 2.23.1 pada na raporcie (bez karty).
    #   Etap `stan` w kokpicie — z tools/sesje-wdrozenie-fz2240.sh.
    #   Zamówienie zastąpione nowym: test listy (lista-strona.php → lista-szerokosc.e2e.js) ma wiersz ze znaczkiem;
    #   kontrola negatywna (na kopii repo): bez `FotoZlecenia_Zastapione_Panel::znaczek( $z )` w stan_html() pada 1 sprawdzenie.
    #   Po ślepym review (Codex): 9 kontroli z opisem „2.24.0 review” — CSV bez znaku ucieczki, limit zwrotu, faktura
    #   „FV nr …” to nie zwrot, krotność w jednym pliku, zamówienia czekające na wpłatę, galerie miesiącami.
    #   Wdrożenie: tools/sesje-wdrozenie-fz2240.sh <domena> kopia | wgraj | stan | sprzataj
    # 2.25.0 — zestawienie w układzie księgowej (raport-miesieczny.e2e.js: arkusz na miesiąc + kontrolny) i „Anuluj
    #   zaznaczone”: ten sam kokpit puszcza tests/e2e/anulowanie.e2e.js z FotoWyborem 0.3.2 i atrapą kasy „fc”
    #   (tests/e2e/atrapa-kasy — wtyczka montowana tylko w tym WordPressie, do paczki nie trafia; zmyślone zamówienia
    #   901 w dwóch częściach, 902 — kasa odmawia, 903 — opłacone później tym samym e-mailem). Sprawdza: komunikat
    #   o zastąpionych z linkiem „901, 903”, podrobiony nonce nic nie anuluje, „Usuń” pyta i odmowa = nic, „Anuluj” →
    #   obie części 901 anulowane, 902 z powodem odmowy kasy, 903 opłacone bez pytania kasy; stan z bazy; w chwili
    #   anulowania w kasie filtr WooCommerce mówi „nie wysyłaj klientowi maila o anulowaniu” (kontrola: paczka bez
    #   add_filter( self::MAIL_KLIENTA … ) pada na tym jednym sprawdzeniu, w obu przeglądarkach).
    #   lokalnie.e2e.js: „Anuluj” tuż przed „Usuń” (odstęp = odstęp kolumn paska); kontrola: margin-left:auto na „Usuń” pada.
    #   Prawdziwy Fluent Cart i WooCommerce na foto. (po wdrożeniu tools/sesje-wdrozenie-fz2250.sh):
    bash ~/anulowanie-e2e.sh przygotuj | dane | stan | sprzataj      # tests/staging/anulowanie-e2e.sh + anulowanie-staging.php
    tests\staging\e2e-zlecenia.ps1 anulowanie-staging <ciasteczka> <anulowanie-dane.json> <zrzuty> [edge|firefox]   # przez bramkę stagingu
    # 2.25.1 — bez starego formularza raportu: kwitek-menu.e2e.js sprawdza, że zakładka „Raport księgowy” ma tylko kartę
    #   zestawienia z wyciągu (bez pól dat, bez akcji fotozlecenia_export_accounting, bez admin-scripts.js).
    bash tests/e2e/kwitek-menu.sh releases/fotozlecenia-2.25.0.zip    # kontrola negatywna: paczka ze starym formularzem MUSI paść
    # 2.27.0 — wersja elektroniczna do zamówienia z wydrukiem (z FotoDostępem 0.3.9). Zamówienie: odbitki dwóch zdjęć + JPG trzeciego.
    bash ~/cyfrowa-e2e.sh przygotuj    # tests/staging/cyfrowa-e2e.sh: konto, zamówienie opłacone bez ogłaszania wpłaty, maile do pliku
    bash tests/staging/e2e-zlecenia.sh cyfrowa <ciasteczka> <zrzuty> <cyfrowa-dane.json> [edge|firefox]   # z Git Basha
    bash ~/cyfrowa-e2e.sh stan         # wydanie done, 3 zdjęcia, 1 mail z linkiem, 3 z 3 plików na NAS-ie
    bash ~/cyfrowa-e2e.sh sprzataj     # link i pliki wydania, dane testu, blokada maili, konto
    #   Drugi przebieg (Firefox) zastaje wydanie i sprawdza od razu „już poszła” — maili dalej 1.
    #   Wdrożenie: tools/sesje-wdrozenie-fz2270.sh <domena> kopia | wgraj | stan | sprzataj

Wdrożenie 2.15.0 z FotoDostępem 0.3.6 na `sesje.mojkadr.eu` (próba: `foto.margol.xce.pl`), etapami:

    bash ~/sesje-wdrozenie-fz215.sh <domena> kopia | wgraj | uklad | stan | sprzataj     # tools/sesje-wdrozenie-fz215.sh
    wp eval-file ~/usuwanie-staging.php prepare | stan | cleanup  # W sklep, A galeria Woo, F FC testowe, L FC opłacone, P pakiet
    NODE_PATH=… node tests/e2e/usuwanie.e2e.js <ciasteczka> <zrzuty> <W_WOO> <A_WOO> <A_GAL> <F_GAL> <L_GAL> <P_GAL> [edge|firefox]

Strona z prawdziwymi danymi (np. `sesje.mojkadr.eu`) — tylko odczyt, blokada zapisu od startu WordPressa:

    wp --require=~/perf-tylko-odczyt.php eval-file ~/perf-produkcja.php <katalog z nowymi plikami>   # obecna vs nowa, md5
    wp --exec='define("SAVEQUERIES", true);' eval-file ~/perf-zapytania.php                         # skąd zapytania

## Rozszerzanie funkcjonalności

### Filtr: Statusy zamówień

Możesz zmienić domyślne statusy zamówień uwzględniane w raporcie:

```php
add_filter( 'photojob_order_statuses', function( $statuses ) {
    return array( 'completed', 'processing', 'on-hold' );
} );
```

### Filtr: Informacje o firmie

Możesz dostosować informacje o firmie wyświetlane w raporcie:

```php
add_filter( 'photojob_company_info', function( $company_info ) {
    $company_info['name'] = 'Moja Firma Fotograficzna';
    $company_info['nip'] = '123-456-78-90';
    return $company_info;
} );
```

## FAQ

**Q: Czy raport zawiera zamówienia anulowane?**
A: Nie, domyślnie raport zawiera tylko zamówienia zrealizowane i w trakcie realizacji.

**Q: Czy mogę zmienić format daty w raporcie?**
A: Tak, możesz to zrobić modyfikując funkcję w pliku `class-accounting-table-generator.php`.

**Q: Czy mogę dodać dodatkowe kolumny do raportu?**
A: Tak, możesz rozszerzyć metodę `extract_order_data()` w klasie `PhotoJob_Accounting_Table_Generator`.

**Q: Czy wtyczka działa bez WooCommerce?**
A: Nie, wtyczka wymaga aktywnego WooCommerce.

## Wsparcie

W przypadku problemów lub pytań:
- Sprawdź sekcję FAQ powyżej
- Zgłoś problem w zakładce Issues na GitHub

## Changelog

### 1.0.5 (2026-01-14)
- 🐛 **POPRAWKA KRYTYCZNA**: Naprawiono format pliku Excel XLSX
- Dodano bibliotekę SimpleXLSXGen do generowania prawdziwych plików Excel
- Plik Excel (.xlsx) teraz otwiera się poprawnie w Microsoft Excel
- Poprzednio: generowany był plik CSV z rozszerzeniem .xlsx
- Teraz: generowany jest prawdziwy plik XLSX z formatowaniem

### 1.0.3 (2026-01-14)
- 🐛 **POPRAWKA KRYTYCZNA**: Naprawiono pobieranie raportu Excel
- Zmieniono mechanizm obsługi eksportu na WordPress admin_post_ hook
- Formularz wysyła teraz dane do admin-post.php zamiast do tej samej strony
- Raport Excel (.xlsx) teraz na pewno pobiera się poprawnie po kliknięciu "Pobierz raport"
- ⚠️ UWAGA: Plik miał nieprawidłowy format - użyj wersji 1.0.5

### 1.0.2 (2026-01-14)
- 🐛 **POPRAWKA KRYTYCZNA**: Naprawiono błąd instalacji wtyczki
- Poprawiono strukturę archiwum ZIP (pliki teraz w folderze photojob-organizer/)
- Zmieniono sposób inicjalizacji modułów admin (używa hooka plugins_loaded)
- ⚠️ UWAGA: Pobieranie raportu nadal nie działa - użyj wersji 1.0.3

### 1.0.1 (2026-01-13)
- 🐛 **POPRAWKA**: Naprawiono problem z pobieraniem raportu Excel
- Raport Excel (.xlsx) teraz pobiera się poprawnie po kliknięciu "Pobierz raport"
- Poprawiono inicjalizację obsługi żądań eksportu w admin_init
- ⚠️ UWAGA: Ta wersja ma nieprawidłową strukturę ZIP - użyj wersji 1.0.2

### 1.0.0 (2026-01-12)
- Pierwsze wydanie
- Funkcja generowania raportu księgowego
- Eksport do formatu Excel (XLSX)
- Eksport do formatu CSV
- Interfejs administracyjny
- Walidacja dat
- Szybkie przyciski wyboru zakresu dat
- Podsumowanie transakcji

## Autor

PhotoJob Organizer

## Licencja

GPL v2 lub nowsza

## Podziękowania

Dziękujemy społeczności WordPress i WooCommerce za wspaniałe narzędzia!
