<?php
/**
 * Zamówienia z galerii FotoWyboru na wspólnej liście „Zamówienia” (2.4.0): pobranie dla filtrów listy (ten sam zakres
 * dat co zamówienia sklepu, kontrakt `API_ZLECENIA` 2), wiersz zamówienia z galerii (Fluent Cart, pakiet z góry),
 * oznaczenie wiersza sklepu, gdy zamówienie z galerii płacono w kasie WooCommerce, pozycje z miniaturami FotoPanelu,
 * stan z „Potwierdź wpłatę” i propozycje wpłat z wgranego wyciągu. Logika listy — includes/class-fz-lista.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Lista_Galerie {

    const LIMIT     = 500; // Górna granica kontraktu na jedno wywołanie.
    const KASY      = array( 'fc' => 'Fluent Cart', 'pak' => 'Pakiet opłacony z góry', 'woo' => 'WooCommerce' );
    const KLASA     = array( 'paid' => 'status-wc-processing', 'pending' => 'status-wc-on-hold', 'cancelled' => 'status-wc-cancelled' );
    const DATA_WZOR = '/^\d{4}-\d{2}-\d{2}$/';

    /**
     * Zamówienia z galerii dla filtrów listy. Bez FotoWyboru (sklep bez FotoPanelu) — puste, bez komunikatu.
     *
     * @return array{osobne: list<array>, w_woo: array<string, array>, wszystkie: list<array>, blad: string}
     */
    public static function dla_listy( array $f ) {
        $pusto = array( 'osobne' => array(), 'w_woo' => array(), 'wszystkie' => array(), 'zastapione' => array(), 'blad' => '' );
        $lista = FotoZlecenia_Galerie::zamowienia( array( 'limit' => self::LIMIT, 'od' => self::gmt( $f['date_from'], '00:00:00' ), 'do' => self::gmt( $f['date_to'], '23:59:59' ) ) );
        if ( is_wp_error( $lista ) ) {
            return array( 'blad' => 'fotozlecenia_bez_fotowyboru' === $lista->get_error_code() ? '' : $lista->get_error_message() ) + $pusto;
        }
        $statusy    = FotoZlecenia_Realizacja::statusy( array_column( $lista, 'id' ) ); // 2.13.0: jedno zapytanie na listę.
        $zastapione = FotoZlecenia_Zastapione::wykryj( $lista ); // 2.24.0: czeka na wpłatę, a klient zapłacił już za inne.
        foreach ( $lista as $i => $z ) {
            $lista[ $i ]['realizacja'] = $statusy[ (int) $z['id'] ] ?? FotoZlecenia_Realizacja::domyslny( $z ); // 2.13.1: same JPG po wydaniu = Zrealizowane.
            $lista[ $i ]['zastapione'] = $zastapione[ (int) $z['id'] ] ?? null;
        }
        $r = FotoZlecenia_Lista::rozdziel( $lista, $f );
        return array( 'wszystkie' => $lista, 'zastapione' => FotoZlecenia_Zastapione::do_komunikatu( $lista, $zastapione ), 'blad' => count( $lista ) >= self::LIMIT ? 'Pokazano ' . self::LIMIT . ' najnowszych zamówień z galerii — zawęź daty, żeby zobaczyć starsze.' : '' ) + $r;
    }

    /** Data z filtra (czas lokalny strony) → GMT jak w bazie FotoWyboru; zła data = bez granicy. */
    private static function gmt( $data, $godzina ) {
        return 1 === preg_match( self::DATA_WZOR, (string) $data ) ? get_gmt_from_date( $data . ' ' . $godzina, 'Y-m-d H:i:s' ) : '';
    }

    /* ---------------------------------------------------------------- wyciąg z banku */

    /** Formularz wyciągu nad listą (POST na ten sam adres z filtrami). Plik nie jest zapisywany. */
    public static function render_wyciag_form() {
        echo '<form method="post" enctype="multipart/form-data" style="margin:8px 0;padding:6px 12px;background:#fff;border:1px solid #c3c4c7;display:flex;gap:8px;align-items:center;flex-wrap:wrap" data-fz-wyciag-form>';
        wp_nonce_field( 'fotozlecenia_galerie_wyciag' );
        echo '<label for="fz_wyciag"><strong>Wyciąg z banku (PDF lub CSV):</strong></label> <input type="file" id="fz_wyciag" name="wyciag" accept=".pdf,.csv,.txt" data-fz-wyciag> <button class="button" data-fz-wyciag-sprawdz>Sprawdź wpłaty</button> <span class="description">Pokaże datę wpłaty przy zamówieniach z galerii, które na nią czekają. Potwierdzasz każde osobno.</span></form>';
    }

    /**
     * Propozycje wpłat z wgranego wyciągu: numer zamówienia → data wpłaty (zamówienia z galerii czekające na wpłatę).
     *
     * @return array<string, string>
     */
    public static function propozycje( array $wszystkie ) {
        if ( empty( $_FILES['wyciag'] ) || ! check_admin_referer( 'fotozlecenia_galerie_wyciag' ) ) {
            return array();
        }
        $transakcje = FotoZlecenia_Bank_Statement::parse_upload( $_FILES['wyciag'] );
        if ( is_wp_error( $transakcje ) || null === $transakcje ) {
            echo '<div class="notice notice-error"><p>' . esc_html( is_wp_error( $transakcje ) ? $transakcje->get_error_message() : 'Wybierz plik wyciągu.' ) . '</p></div>';
            return array();
        }
        $propozycje = FotoZlecenia_Galerie::propozycje( $transakcje, $wszystkie );
        echo '<div class="notice notice-info" data-fz-wyciag-wynik="' . count( $propozycje ) . '"><p>Wyciąg: ' . count( $transakcje ) . ' operacji, dopasowane wpłaty za zamówienia z galerii: ' . count( $propozycje ) . '.</p></div>';
        return $propozycje;
    }

    /** Komunikat po „Potwierdź wpłatę” (przekierowanie z admin-post). */
    public static function render_komunikat() {
        $wynik = FotoZlecenia_Galerie_Page::odbierz();
        if ( null !== $wynik ) {
            echo '<div class="notice notice-' . ( 'error' === $wynik['typ'] ? 'error' : 'success' ) . '" data-fz-komunikat="' . esc_attr( $wynik['typ'] ) . '"><p>' . esc_html( $wynik['tekst'] ) . '</p></div>';
        }
    }

    /* ---------------------------------------------------------------- wiersze */

    /** Wiersz zamówienia z galerii (Fluent Cart, pakiet z góry) w kolumnach listy sklepu + rozwijane pozycje. */
    public static function render_wiersz( array $z, $is_worker, $propozycja, $paczka ) {
        $id     = 'g' . (int) $z['id'];
        $klasa  = 'paid' === $z['status'] ? FotoZlecenia_Realizacja::klasa( $z['realizacja'] ?? '' ) : '';
        echo '<tr class="' . esc_attr( '' === $klasa ? ( self::KLASA[ $z['status'] ] ?? '' ) : $klasa ) . '" data-fz-galeria-wiersz="' . (int) $z['id'] . '" data-fz-numer="' . esc_attr( $z['numer'] ) . '" data-fz-stan="' . esc_attr( $z['status'] ) . '">';
        if ( ! $is_worker ) {
            echo '<td><input type="checkbox" class="pjo-pack-cb" value="" data-galeria="' . (int) $z['id'] . '" title="' . esc_attr__( 'Zaznacz do folderu druku (nieopłacone wejdzie dopiero po zatwierdzeniu w sprawdzeniu paczki)', 'fotozlecenia' ) . '"></td>';
        }
        echo '<td><button class="pjo-expand-btn" data-order="' . esc_attr( $id ) . '" title="' . esc_attr__( 'Pokaż zdjęcia zamówienia', 'fotozlecenia' ) . '">+</button></td>';
        echo '<td>' . esc_html( get_date_from_gmt( $z['utworzone'], 'Y-m-d' ) ) . '</td><td>#' . esc_html( $z['numer'] ) . self::kasa_ref_html( $z ) . self::czesc_html( $z, 0 === FotoZlecenia_Czesci::ktora( $z ) ? '' : admin_url( 'admin.php?page=' . FotoZlecenia_Orders_Dashboard::PAGE_SLUG . '&search=' . rawurlencode( (string) $z['numer'] ) ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kasa_ref_html() i czesc_html() składają z esc_*.
        echo '<td>' . esc_html( $z['klient'] ) . ' ' . self::znacznik( $z ) . ( $is_worker ? '' : self::kupujacy_html( $z ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- znacznik() i kupujacy_html() składają z esc_*.
        if ( ! $is_worker ) {
            echo '<td>' . self::kontakt_html( $z ) . '</td><td><strong>' . esc_html( number_format_i18n( $z['kwota'] / 100, 2 ) ) . ' zł</strong></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kontakt_html() składa z esc_*.
            echo '<td>' . self::stan_html( $z, $propozycja ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stan_html() składa z esc_*.
            echo '<td>' . esc_html( self::KASY[ $z['kasa'] ] ?? $z['kasa'] ) . '</td>';
        }
        $dokumenty = ! $is_worker && 'pak' !== $z['kasa']; // 2.18.0: pakiet opłacony z góry nie ma wpłaty w sklepie.
        $u_innej   = $dokumenty && FotoZlecenia_Czesci::pierwsza( $z ) !== (int) $z['id']; // 2.20.0: dokument jest jeden na wpłatę — przy pierwszej części.
        $odsylacz  = $u_innej && FotoZlecenia_Czesci::odsylacz_dokumentu( $z, FotoZlecenia_Kwitek::wlaczone() ); // Bez dokumentów w użyciu nie ma do czego odsyłać.
        $dokumenty = $dokumenty && ! $u_innej;
        echo '<td>' . ( $dokumenty ? FotoZlecenia_Dokumenty_Panel::znacznik( 'galeria', $z['id'] ) : ( $odsylacz ? '<small data-fz-dok-czesc>' . esc_html__( 'dokument przy części 1', 'fotozlecenia' ) . '</small>' : '' ) ) . '</td><td>' . ( $is_worker ? '' : FotoZlecenia_Wiadomosci_Panel::przycisk( $id, FotoZlecenia_Wiadomosci::nowe_odpowiedzi()[ (int) $z['id'] ]['ile'] ?? 0 ) . ' ' ) . ( '' === $paczka ? '' : '<span class="pjo-batch-badge" data-fz-w-paczce>🖨 ' . esc_html( $paczka ) . '</span>' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- znacznik() i przycisk() składają z esc_*.
        $panel      = $dokumenty ? FotoZlecenia_Dokumenty_Panel::panel( 'galeria', $z['id'], 'paid' === $z['status'] ) : '';
        $panel      = $odsylacz ? '<p class="fz-wiad-do" data-fz-dok-czesc-opis>' . esc_html__( 'Dokument sprzedaży jest jeden na całą wpłatę — wystawisz go i znajdziesz przy części 1 tego zamówienia.', 'fotozlecenia' ) . '</p>' : $panel;
        $wiadomosci = $is_worker ? '' : FotoZlecenia_Wiadomosci_Panel::panel( 'galeria', (int) $z['id'] ); // 2.7.0
        $cyfrowa    = $is_worker ? '' : FotoZlecenia_Cyfrowa_Panel::panel( $z ); // 2.27.0: wersja elektroniczna do wydruku
        echo '<tr id="pjo-items-' . esc_attr( $id ) . '" class="pjo-line-items-row" style="display:none;"><td colspan="' . ( $is_worker ? 6 : 11 ) . '">' . FotoZlecenia_Wiadomosci_Panel::obok( '<div class="pjo-line-items-content" data-loaded="1">' . self::linie_html( $z ) . '</div>' . $cyfrowa . $panel, $wiadomosci ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- linie_html(), panel() i obok() składają z esc_*. 2.22.0: wiadomości po prawej.
    }

    /** Oznaczenie „z galerii: sesja” przy kliencie (także na wierszu sklepu z kasy WooCommerce). */
    public static function znacznik( array $z ) {
        return '<span class="pjo-galeria-badge" data-fz-galeria="' . (int) $z['id'] . '" title="' . esc_attr( $z['sesja'] ) . '">🖼 ' . esc_html__( 'z galerii', 'fotozlecenia' ) . '</span><br><small style="color:#646970">' . esc_html( $z['sesja'] ) . '</small>';
    }

    /**
     * Zamówienie z kilku sesji (2.20.0, API zleceń 10): która to część, kwota całej wpłaty i link do listy z samymi
     * częściami tego zamówienia (lista po numerze). Sesja części stoi w kolumnie „Klient”. Jedna sesja → nic.
     *
     * @param string $url lista zamówień wyszukana po numerze
     */
    public static function czesc_html( array $z, $url ) {
        $opis = FotoZlecenia_Czesci::opis( $z );
        if ( '' === $opis ) {
            return '';
        }
        $kwota = number_format_i18n( FotoZlecenia_Czesci::kwota_wplaty( $z ) / 100, 2 );
        return '<br><small data-fz-czesc="' . esc_attr( FotoZlecenia_Czesci::ktora( $z ) . '/' . count( FotoZlecenia_Czesci::lista( $z ) ) ) . '"><a href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Pokaż wszystkie części tego zamówienia', 'fotozlecenia' ) . '">' . esc_html( $opis ) . '</a> · ' . esc_html( sprintf( 'wpłata razem %s zł', $kwota ) ) . '</small>';
    }

    /** Imię i nazwisko kupującego z kasy (2.18.0, API zleceń 9) — w kolumnie „Klient” są dzieci z zamówienia. */
    public static function kupujacy_html( array $z ) {
        $kto = trim( (string) ( $z['kupujacy'] ?? '' ) );
        return '' === $kto ? '' : '<br><small data-fz-kupujacy>' . esc_html( __( 'kupujący:', 'fotozlecenia' ) . ' ' . $kto ) . '</small>';
    }

    /**
     * Numer zamówienia w kasie pod naszym numerem (2.13.0, API zleceń 7): Fluent Cart pokazuje zamówienie pod własnym
     * kodem (np. LRZ96COHYDYY) — z linkiem do zamówienia w panelu kasy. Starszy FotoWybór albo pakiet z góry → nic.
     */
    public static function kasa_ref_html( array $z ) {
        $ref = (string) ( $z['kasa_ref'] ?? '' );
        if ( '' === $ref ) {
            return '';
        }
        $url  = (string) ( $z['kasa_url'] ?? '' );
        $nazw = esc_html( ( self::KASY[ $z['kasa'] ] ?? $z['kasa'] ) . ' ' . $ref );
        return '<br><small data-fz-kasa-ref="' . esc_attr( $ref ) . '">' . ( '' === $url ? $nazw : '<a href="' . esc_url( $url ) . '">' . $nazw . '</a>' ) . '</small>';
    }

    /** Stan zamówienia z galerii; czekające na wpłatę — propozycja z wyciągu i „Potwierdź wpłatę”; opłacone — status realizacji. */
    public static function stan_html( array $z, $propozycja ) {
        if ( 'paid' === $z['status'] ) {
            return '<span style="color:#13612e" data-fz-stan-galerii="paid">Opłacone' . ( $z['oplacone'] ? ' ' . esc_html( get_date_from_gmt( $z['oplacone'], 'd.m' ) ) : '' ) . '</span>' . self::realizacja_html( $z );
        }
        if ( 'pending' !== $z['status'] ) {
            return esc_html__( 'Anulowane', 'fotozlecenia' );
        }
        $html  = '<span style="color:#b32d2e" data-fz-stan-galerii="pending">Czeka na wpłatę</span>' . FotoZlecenia_Zastapione_Panel::znaczek( $z ); // 2.24.0
        $html .= '' === $propozycja ? '' : '<br><strong data-fz-propozycja="' . esc_attr( $propozycja ) . '">Wpłata z wyciągu: ' . esc_html( mysql2date( 'd.m.Y', $propozycja ) ) . '</strong>';
        $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:4px"><input type="hidden" name="action" value="fotozlecenia_galerie_potwierdz"><input type="hidden" name="zamowienie" value="' . (int) $z['id'] . '">';
        $html .= wp_nonce_field( 'fotozlecenia_galerie_potwierdz_' . (int) $z['id'], '_wpnonce', true, false );
        $html .= '<button class="button button-small" data-fz-potwierdz onclick="return confirm(' . esc_attr( wp_json_encode( trim( 'Potwierdzić wpłatę za zamówienie #' . $z['numer'] . '? ' . FotoZlecenia_Czesci::przed_wplata( $z ) ) ) ) . ')">Potwierdź wpłatę</button></form>';
        return $html;
    }

    /**
     * Status realizacji opłaconego zamówienia (2.13.0): lista + „Powiadom klienta” (wiadomość z historii zamówienia,
     * zaznaczone domyślnie) + Zapisz. Formularz idzie do admin-post (nonce per zamówienie).
     */
    private static function realizacja_html( array $z ) {
        $status = FotoZlecenia_Realizacja::obowiazujacy( $z['realizacja'] ?? null );
        $html   = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:4px" data-fz-realizacja-form><input type="hidden" name="action" value="fotozlecenia_galerie_status"><input type="hidden" name="zamowienie" value="' . (int) $z['id'] . '">';
        $html  .= wp_nonce_field( 'fotozlecenia_galerie_status_' . (int) $z['id'], '_wpnonce', true, false );
        $html  .= '<select name="status" data-fz-realizacja="' . esc_attr( $status ) . '" style="max-width:150px">';
        foreach ( FotoZlecenia_Realizacja::STATUSY as $k => $nazwa ) {
            $html .= '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $nazwa ) . '</option>';
        }
        $html .= '</select><br><label style="font-size:12px"><input type="checkbox" name="powiadom" value="1" checked data-fz-realizacja-powiadom> ' . esc_html__( 'powiadom klienta', 'fotozlecenia' ) . '</label> ';
        $o     = FotoZlecenia_Realizacja::odbior( $z['odbior'] ?? null ); // 2.26.0: co klient dostanie po „Zrealizowane”.
        $html .= null === $o ? '' : '<br><span class="description" style="font-size:12px" data-fz-odbior>' . esc_html( ( $o['wiadomosc'] ? 'Odbiór: ' : 'Oddział bez odbioru: ' ) . implode( ' · ', array_filter( array( $o['oddzial'], $o['sposob'], $o['kiedy'] ) ) ) ) . '</span><br>';
        return $html . '<button class="button button-small" data-fz-realizacja-zapisz>' . esc_html__( 'Zapisz', 'fotozlecenia' ) . '</button></form>';
    }

    /** Kontakt w kolumnie listy: e-mail (API zleceń 5) i pod nim telefon (API 6) z kasy, jak przy zamówieniach sklepu; bez obu „—”. */
    public static function kontakt_html( array $z ) {
        $email   = (string) ( $z['email'] ?? '' );
        $telefon = trim( (string) ( $z['telefon'] ?? '' ) ); // API 6 — kasa Fluent Cart wymaga telefonu od 30.11.2026.
        $czesci  = array();
        if ( '' !== $email ) {
            $czesci[] = '<a href="mailto:' . esc_attr( $email ) . '" data-fz-email>' . esc_html( $email ) . '</a>';
        }
        if ( '' !== $telefon ) {
            $czesci[] = '<a href="tel:' . esc_attr( (string) preg_replace( '/[^\d+]/', '', $telefon ) ) . '" data-fz-telefon>' . esc_html( $telefon ) . '</a>';
        }
        return array() === $czesci ? '—' : implode( '<br>', $czesci );
    }

    /**
     * Pozycje zamówienia z galerii do pakowania (2.10.0): wiersz na każde zdjęcie — plik × sztuki — kwota, pod spodem
     * rodzaj pozycji z formatem i ceną oraz dziecko (jak w starym sklepie); dodatki i pakiet osobno, z kwotą.
     * Miniatury FotoPanelu od razu w stronie — bez dodatkowego zapytania.
     */
    public static function linie_html( array $z ) {
        if ( array() === $z['linie'] ) {
            return '<em>' . esc_html__( 'Pakiet opłacony z góry — bez pozycji do druku.', 'fotozlecenia' ) . '</em>';
        }
        $html = '';
        foreach ( $z['linie'] as $l ) {
            $html .= array() === $l['zdjecia'] ? self::pozycja_html( $l ) : self::zdjecia_html( $l );
        }
        return $html;
    }

    /** Każde zdjęcie linii w osobnym wierszu. Kwota zdjęcia tylko z API 5 (null = kwota linii nie wynika z cen). */
    private static function zdjecia_html( array $l ) {
        $opis = self::rodzaj( $l ) . ( '' === $l['dziecko'] ? '' : ' · ' . basename( $l['dziecko'] ) );
        $html = '';
        foreach ( $l['zdjecia'] as $zd ) {
            $nazwa = '' === (string) $zd['plik'] ? __( 'zdjęcie usunięte z galerii', 'fotozlecenia' ) : basename( (string) $zd['plik'] );
            $kwota = isset( $zd['kwota'] ) ? ' — ' . self::zl( $zd['kwota'] ) : '';
            $html .= '<div class="pjo-line-item" data-fz-zdjecie><div class="pjo-thumbs">' . self::miniatura_html( $zd, $nazwa ) . '</div><div style="flex:1;"><strong>' . esc_html( $nazwa ) . '</strong> × ' . (int) $zd['sztuki'] . esc_html( $kwota ) . '<br><small data-fz-rodzaj>' . esc_html( $opis ) . '</small></div></div>';
        }
        return $html;
    }

    /** Linia bez zdjęć: dodatek (pudełko) albo sam pakiet — nazwa × sztuki — kwota. */
    private static function pozycja_html( array $l ) {
        $kwota = isset( $l['kwota'] ) ? ' — ' . self::zl( $l['kwota'] ) : '';
        $opis  = ( 'pakiet' === $l['rodzaj'] ? __( 'Pakiet', 'fotozlecenia' ) : __( 'Dodatek bez zdjęcia', 'fotozlecenia' ) ) . ( '' === $l['dziecko'] ? '' : ' · ' . basename( $l['dziecko'] ) );
        return '<div class="pjo-line-item" data-fz-pozycja><div style="flex:1;"><strong>' . esc_html( $l['nazwa'] ) . '</strong> × ' . (int) $l['sztuki'] . esc_html( $kwota ) . '<br><small data-fz-rodzaj>' . esc_html( $opis ) . '</small></div></div>';
    }

    /** „Wersja elektroniczna: JPG (35,00 zł)”, „Odbitka 15×23 (25,00 zł, kolejna 10,00 zł)”; ceny tylko z API 5. */
    private static function rodzaj( array $l ) {
        $nazwa = FotoZlecenia_Galerie::nazwa_pozycji( $l );
        $tekst = 'cyfrowa' === $l['rodzaj'] ? __( 'Wersja elektroniczna', 'fotozlecenia' ) . ': ' . $nazwa : $nazwa;
        if ( ! isset( $l['cena_pierwsza'], $l['cena_kolejna'] ) || 0 === (int) $l['cena_pierwsza'] + (int) $l['cena_kolejna'] ) {
            return $tekst;
        }
        return $tekst . ' (' . self::zl( $l['cena_pierwsza'] ) . ( (int) $l['cena_pierwsza'] === (int) $l['cena_kolejna'] ? '' : ', ' . __( 'kolejna', 'fotozlecenia' ) . ' ' . self::zl( $l['cena_kolejna'] ) ) . ')';
    }

    private static function zl( $grosze ) {
        return number_format_i18n( (int) $grosze / 100, 2 ) . ' zł';
    }

    /** Miniatura FotoPanelu z powiększeniem; zdjęcia spoza galerii — znak zapytania. */
    private static function miniatura_html( array $zd, $nazwa ) {
        if ( '' === (string) ( $zd['miniatura'] ?? '' ) ) {
            return '<span class="pjo-thumb-brak" title="' . esc_attr__( 'Zdjęcia nie ma już w galerii', 'fotozlecenia' ) . '">?</span>';
        }
        return '<img src="' . esc_url( $zd['miniatura'] ) . '" width="60" height="60" loading="lazy" style="object-fit:cover;" class="pjo-thumb" data-large="' . esc_url( $zd['miniatura'] ) . '" data-name="' . esc_attr( $nazwa . ' × ' . (int) $zd['sztuki'] ) . '" title="' . esc_attr( $nazwa ) . '" data-fz-miniatura>';
    }

    /* ---------------------------------------------------------------- paczka druku */

    /** Zamówienia z galerii zaznaczone na liście (`galeria_ids[]`). @return int[] */
    public static function ids_z_posta() {
        return array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['galeria_ids'] ?? array() ) ) ) ) );
    }

    /** Zamówienia z galerii zatwierdzone do druku bez wpłaty (`bez_wplaty[]`, 2.21.0). @return int[] */
    public static function bez_wplaty_z_posta() {
        return array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['bez_wplaty'] ?? array() ) ) ) ) );
    }

    /**
     * Paczka z zamówień z galerii: do numeru z budowania zamówień sklepu albo nowa. Wynik w kształcie odpowiedzi
     * budowania listy (`batch_number`, `orders`, `copied`, `errors`, `base_path`).
     *
     * @param int[]       $ids
     * @param string|null $batch
     * @param int[]       $bez_wplaty zatwierdzone do druku bez wpłaty (2.21.0)
     * @return array|WP_Error
     */
    public static function zbuduj( array $ids, $batch, array $bez_wplaty = array() ) {
        $d = FotoZlecenia_Galerie_Druk::zbuduj( $ids, $batch, $bez_wplaty );
        if ( is_wp_error( $d ) ) {
            return $d;
        }
        $bledy = array_values( array_filter( $d['wyniki'], function ( $w ) { return 'blad' === $w['stan']; } ) );
        // 2.16.0: `bledy_lista` — które pliki nie weszły do paczki (wcześniej sama liczba).
        $lista = array_map( function ( $w ) { return '#' . $w['numer'] . ': ' . $w['opis'] . ' — ' . $w['info']; }, $bledy );
        return array( 'batch_number' => $d['numer'], 'orders' => count( array_unique( array_column( $d['wyniki'], 'numer' ) ) ), 'copied' => (int) $d['skopiowane'], 'errors' => count( $bledy ), 'base_path' => $d['folder'], 'bledy_lista' => $lista );
    }
}
