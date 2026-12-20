<?php
/**
 * Zestawienie transakcji z wyciągu (2.24.0, układ księgowej od 2.25.0) — karta na ekranie Kwitek → „Raport księgowy”
 * i pobranie pliku.
 *
 * Fotograf wgrywa wyciąg MT940 z jednego albo kilku miesięcy (jeden plik albo kilka), wybiera, jak ująć zwroty
 * (osobno albo pomniejszają przychód — wybór się zapamiętuje, ustala go z księgową), i dostaje XLSX w układzie
 * zestawienia księgowej: arkusz na każdy miesiąc gotowy do druku i arkusz kontrolny. Pliki wyciągu nie są nigdzie
 * zapisywane: czytane z katalogu tymczasowego PHP i zapominane.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Raport_Miesieczny_Strona {

    const AKCJA       = 'fotozlecenia_raport_miesieczny';
    const OPCJA       = 'fotozlecenia_raport_zwroty'; // 'osobno' | 'pomniejsz'
    const BLAD        = 'fotozlecenia_raport_miesieczny_blad_'; // + id użytkownika: komunikat po powrocie na ekran raportu
    const MAKS_PLIKOW = 12;
    const DNI_WSTECZ  = 92; // Zamówienie z października opłacone w grudniu też znajdzie swoją wpłatę.
    const ROZSZERZENIA = array( 'sta', 'mt940', '940', 'txt' );

    /* ---------------------------------------------------------------- czysta logika */

    /** Pole pliku z $_FILES (wiele plików albo jeden) → lista wgranych plików; puste pola pominięte. @return list<array> */
    public static function pliki( $pole ) {
        if ( ! is_array( $pole ) || ! isset( $pole['name'] ) ) {
            return array();
        }
        if ( ! is_array( $pole['name'] ) ) {
            $pole = array_map( static fn ( $v ): array => array( $v ), $pole );
        }
        $pliki = array();
        foreach ( array_keys( $pole['name'] ) as $i ) {
            if ( UPLOAD_ERR_NO_FILE === (int) $pole['error'][ $i ] ) {
                continue;
            }
            $pliki[] = array( 'name' => (string) $pole['name'][ $i ], 'tmp_name' => (string) $pole['tmp_name'][ $i ], 'error' => (int) $pole['error'][ $i ], 'size' => (int) $pole['size'][ $i ] );
        }
        return $pliki;
    }

    /** Komunikat, gdy plik nie nadaje się do czytania; null = w porządku (treść sprawdza czytnik MT940). */
    public static function sprawdz_plik( array $plik ) {
        if ( UPLOAD_ERR_OK !== $plik['error'] ) {
            return 'Plik nie wgrał się do końca — spróbuj jeszcze raz.';
        }
        if ( ! in_array( strtolower( pathinfo( $plik['name'], PATHINFO_EXTENSION ) ), self::ROZSZERZENIA, true ) ) {
            return 'To nie jest plik MT940. Pobierz z banku wyciąg w formacie MT940 (plik .sta).';
        }
        return $plik['size'] > FotoZlecenia_Wyciag_Mt940::MAKS_ROZMIAR ? 'Plik jest za duży (limit 5 MB).' : null;
    }

    /** Zakres dat zakupu zamówień do dopasowania. @return array{od: string, do: string} */
    public static function zakres( array $operacje ) {
        $daty = array_column( $operacje, 'data' );
        return array( 'od' => gmdate( 'Y-m-d', strtotime( min( $daty ) . ' -' . self::DNI_WSTECZ . ' days UTC' ) ), 'do' => max( $daty ) );
    }

    public static function tryb_zwrotow( $wartosc ) {
        return 'pomniejsz' === $wartosc ? 'pomniejsz' : 'osobno';
    }

    /* ---------------------------------------------------------------- WordPress */

    public static function boot() {
        add_action( 'admin_post_' . self::AKCJA, array( __CLASS__, 'obsluz' ) );
    }

    private static function moze() {
        return current_user_can( 'fotozlecenia_export_accounting' ) || current_user_can( 'manage_woocommerce' );
    }

    public static function obsluz() {
        if ( ! self::moze() ) {
            wp_die( esc_html__( 'Nie masz uprawnień do wykonania tej akcji.', 'fotozlecenia' ) );
        }
        check_admin_referer( self::AKCJA );
        $tryb = self::tryb_zwrotow( sanitize_key( wp_unslash( $_POST['zwroty'] ?? '' ) ) );
        update_option( self::OPCJA, $tryb, false );
        $operacje = self::operacje( $_FILES['wyciagi'] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- pliki sprawdza sprawdz_plik() i czytnik MT940.
        if ( is_string( $operacje ) ) {
            // Powrót na ekran raportu z komunikatem nad kartą — formularz od razu pod ręką do poprawki.
            set_transient( self::BLAD . get_current_user_id(), $operacje, 120 );
            wp_safe_redirect( admin_url( 'admin.php?page=' . FotoZlecenia_Kwitek_Strona::RAPORT ) );
            exit;
        }
        $zakres     = self::zakres( $operacje );
        $zamowienia = FotoZlecenia_Raport_Zrodla::do_wplat( $zakres['od'], $zakres['do'] );
        $miesiace   = FotoZlecenia_Raport_Miesieczny::zestaw( $operacje, $zamowienia, 'pomniejsz' === $tryb );
        $format     = 'csv' === sanitize_key( wp_unslash( $_POST['format'] ?? '' ) ) ? 'csv' : 'xlsx';
        FotoZlecenia_Raport_Miesieczny_Eksport::pobierz( $miesiace, FotoZlecenia_Accounting_Report_Page::get_instance()->get_company_info(), $format );
    }

    /** Operacje ze wszystkich wgranych plików, bez powtórek; napis = komunikat błędu dla fotografa. @return list<array>|string */
    private static function operacje( $pole ) {
        $pliki = self::pliki( $pole );
        if ( array() === $pliki ) {
            return 'Wybierz plik wyciągu MT940 (.sta).';
        }
        if ( count( $pliki ) > self::MAKS_PLIKOW ) {
            return sprintf( 'Najwyżej %d plików naraz.', self::MAKS_PLIKOW );
        }
        $listy = array();
        foreach ( $pliki as $p ) {
            $blad  = self::sprawdz_plik( $p ) ?? ( is_uploaded_file( $p['tmp_name'] ) ? null : 'Nieprawidłowy plik.' );
            $wynik = null === $blad ? FotoZlecenia_Wyciag_Mt940::czytaj( (string) file_get_contents( $p['tmp_name'] ) ) : null;
            if ( null !== $blad || is_wp_error( $wynik ) ) {
                return $p['name'] . ': ' . ( $blad ?? $wynik->get_error_message() );
            }
            $listy[] = $wynik['operacje'];
        }
        return FotoZlecenia_Wyciag_Mt940::scal( $listy );
    }

    /** Karta pod formularzem raportu księgowego. */
    public static function karta() {
        if ( ! self::moze() ) {
            return;
        }
        $tryb = self::tryb_zwrotow( (string) get_option( self::OPCJA, 'osobno' ) );
        $blad = get_transient( self::BLAD . get_current_user_id() );
        delete_transient( self::BLAD . get_current_user_id() );
        ?>
        <div class="card" data-fz-raport-miesieczny>
            <h2>Zestawienie transakcji z wyciągu</h2>
            <?php if ( is_string( $blad ) && '' !== $blad ) : ?>
                <div class="notice notice-error inline" data-fz-raport-miesieczny-blad><p><?php echo esc_html( $blad ); ?></p></div>
            <?php endif; ?>
            <p>Wgraj wyciąg z banku w formacie <strong>MT940</strong> (plik <code>.sta</code>) z jednego albo kilku miesięcy. Dostaniesz zestawienie w układzie, którego oczekuje księgowa: osobny arkusz na każdy miesiąc, gotowy do druku — z sumą strony, przeniesieniem i miejscem na podpis. Zamówienie trafi do miesiąca, w którym bank zaksięgował wpłatę — np. zamówienie z 30.11 opłacone 1.12 będzie w grudniu.</p>
            <p>Przelewy własne, wewnętrzne i wydatki spoza sklepu (np. faktura księgowej) są pominięte. Zwrot dostaje w uwagach opis „zwrot” z kwotą i datą, a zwrot nadpłaty (klient zapłacił dwa razy) nie zmniejsza przychodu. Ostatni arkusz, „Kontrola”, jest tylko dla Ciebie: zamówienia do potwierdzenia w sklepie i wpływy, których nie udało się przypisać.</p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                <input type="hidden" name="action" value="<?php echo esc_attr( self::AKCJA ); ?>">
                <?php wp_nonce_field( self::AKCJA ); ?>
                <table class="form-table"><tbody>
                    <tr>
                        <th scope="row"><label for="fz-wyciagi">Wyciąg MT940</label></th>
                        <td>
                            <input type="file" id="fz-wyciagi" name="wyciagi[]" multiple required accept=".sta,.mt940,.940,.txt">
                            <p class="description">Jeden plik za kilka miesięcy albo kilka plików naraz (powtórzone operacje liczą się raz). Saldo w pliku musi się zgadzać — urwany plik zostanie odrzucony. Plik nie jest zapisywany na serwerze.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Zwroty dla klientów</th>
                        <td>
                            <label><input type="radio" name="zwroty" value="osobno" <?php checked( $tryb, 'osobno' ); ?>> osobno — nie pomniejszają przychodu</label><br>
                            <label><input type="radio" name="zwroty" value="pomniejsz" <?php checked( $tryb, 'pomniejsz' ); ?>> pomniejszają przychód miesiąca, w którym wyszły z konta</label>
                            <p class="description">Ustal z księgową, jak ująć zwroty — wybór się zapamiętuje.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fz-raport-miesieczny-format">Format</label></th>
                        <td><select id="fz-raport-miesieczny-format" name="format"><option value="xlsx">Excel (.xlsx) — arkusz na każdy miesiąc, gotowy do druku</option><option value="csv">CSV (.csv) — miesiące jeden pod drugim</option></select></td>
                    </tr>
                </tbody></table>
                <p class="submit"><button type="submit" class="button button-primary">Pobierz zestawienie</button></p>
            </form>
        </div>
        <?php
    }
}
