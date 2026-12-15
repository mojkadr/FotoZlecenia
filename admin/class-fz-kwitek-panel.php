<?php
/**
 * Ustawienia Kwitka (2.18.0): adres, klucz sklepu (zapisany szyfrowany, nigdy nie wraca do formularza), faktura
 * na firmę w kasie i stan. Każdy zapis od razu sprawdza połączenie. Od 2.23.0 na ekranie Kwitek → Ustawienia; zapis
 * idzie przez FotoZlecenia_Kwitek_Strona::zapisz (uprawnienie `fotozlecenia_manage_settings` i nonce już sprawdzone).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Kwitek_Panel {

    const WYNIK = 'fotozlecenia_kwitek_wynik_'; // + id użytkownika: komunikat po przekierowaniu.

    /** @return bool false = nic nie zapisano (zły adres albo klucz). */
    public static function zapisz() {
        $adres = FotoZlecenia_Kwitek::adres( wp_unslash( $_POST['fz_kwitek_adres'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- adres() waliduje.
        $klucz = FotoZlecenia_Kwitek::klucz( wp_unslash( $_POST['fz_kwitek_klucz'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- klucz() waliduje.
        if ( '' === $adres || null === $klucz ) {
            self::komunikat( array( 'ok' => false, 'komunikat' => '' === $adres ? 'Adres Kwitka musi zaczynać się od https:// — nic nie zapisano.' : 'To nie wygląda na klucz Kwitka (zaczyna się od „kw_”; sprawdź, czy skopiował się cały) — nic nie zapisano.' ) );
            return false;
        }
        if ( ! FotoZlecenia_Kwitek::zapisz( $adres, $klucz, ! empty( $_POST['fz_kwitek_usun'] ), ! empty( $_POST['fz_kwitek_faktura'] ) ) ) {
            self::komunikat( array( 'ok' => false, 'komunikat' => 'Nowy adres Kwitka wymaga wklejenia klucza jeszcze raz — nic nie zapisano.' ) );
            return false;
        }
        FotoZlecenia_Dokumenty_Kolejka::zaplanuj();
        if ( FotoZlecenia_Kwitek::wlaczone() ) {
            self::komunikat( FotoZlecenia_Kwitek::sprawdz() );
        }
        return true;
    }

    private static function komunikat( array $wynik ) {
        set_transient( self::WYNIK . get_current_user_id(), $wynik, 300 );
    }

    /** Stan jednym zdaniem. @param array{czeka: int, blad: int} $licznik */
    public static function stan_tekst( $wlaczone, array $u, array $licznik ) {
        if ( ! $wlaczone ) {
            return 'Niepodłączone — wklej klucz sklepu z Kwitka. Do tego czasu dokumenty się nie wystawiają.';
        }
        $tekst = '' === $u['firma'] ? 'Klucz zapisany, ale połączenie nie działa — zapisz ustawienia jeszcze raz, pokaże się powód.' : 'Podłączone: ' . $u['firma'] . '.';
        $tekst .= '' === $u['od'] ? '' : ' Dokumenty wystawiają się do zamówień opłaconych od ' . get_date_from_gmt( $u['od'], 'd.m.Y H:i' ) . '.';
        $tekst .= 0 === $licznik['czeka'] ? '' : ' W kolejce: ' . $licznik['czeka'] . '.';
        return $tekst . ( 0 === $licznik['blad'] ? '' : ' Do poprawy: ' . $licznik['blad'] . ' (znaczek ⚠️ na liście zamówień).' );
    }

    public static function formularz() {
        $u        = FotoZlecenia_Kwitek::ustawienia();
        $wlaczone = FotoZlecenia_Kwitek::wlaczone();
        $wynik    = get_transient( self::WYNIK . get_current_user_id() );
        $dziala   = $wlaczone && '' !== $u['firma'];
        delete_transient( self::WYNIK . get_current_user_id() );
        if ( is_array( $wynik ) ) {
            echo '<div class="notice notice-' . ( $wynik['ok'] ? 'success' : 'error' ) . ' inline" data-fz-kwitek-wynik="' . ( $wynik['ok'] ? 'ok' : 'blad' ) . '"><p>' . esc_html( $wynik['komunikat'] ) . '</p></div>';
        }
        ?>
        <p class="description">Kwitek wystawia dokumenty sprzedaży. Po opłaceniu zamówienia w sklepie sesji klient dostaje mailem potwierdzenie sprzedaży w PDF-ie, a firma z NIP-em — fakturę. Program księgowy (Fakturownia, inFakt) podłącza się w panelu Kwitka, nie tutaj.</p>
        <table class="form-table">
            <tr><th><label for="fz_kwitek_adres">Adres Kwitka</label></th>
                <td><input type="url" class="regular-text" id="fz_kwitek_adres" name="fz_kwitek_adres" value="<?php echo esc_attr( $u['adres'] ); ?>" required data-fz-kwitek-adres></td></tr>
            <tr><th><label for="fz_kwitek_klucz">Klucz sklepu</label></th>
                <td><input type="password" class="regular-text" id="fz_kwitek_klucz" name="fz_kwitek_klucz" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $wlaczone ? 'zapisany — wklej nowy, żeby zmienić' : 'kw_…' ); ?>" data-fz-kwitek-klucz>
                <?php if ( $wlaczone ) : ?>
                    <label><input type="checkbox" name="fz_kwitek_usun" value="1" data-fz-kwitek-usun> usuń zapisany klucz (wyłącza dokumenty)</label>
                <?php endif; ?>
                <p class="description">Zastępuje login i hasło. W <a href="<?php echo esc_url( $u['adres'] . '/panel' ); ?>" target="_blank" rel="noopener">panelu Kwitka</a>: Sklepy → nowy klucz. Kwitek pokazuje go tylko raz. Po zapisaniu od razu sprawdza się połączenie.</p></td></tr>
            <tr><th>Faktura w kasie</th>
                <td><label><input type="checkbox" name="fz_kwitek_faktura" value="1" <?php checked( $u['faktura_w_kasie'] ); ?> data-fz-kwitek-faktura> pokaż w kasie „Chcę fakturę na firmę (z NIP-em)”</label>
                <p class="description">Zaznacz dopiero po podłączeniu programu księgowego w Kwitku. Bez niego faktury będą czekać w kolejce. Fakturę do opłaconego zamówienia możesz też wystawić z listy zamówień.</p></td></tr>
            <tr><th>Stan</th>
                <td><span<?php echo $wlaczone && ! $dziala ? ' style="color:#b32d2e"' : ''; ?> data-fz-kwitek-stan="<?php echo esc_attr( $dziala ? 'dziala' : ( $wlaczone ? 'blad' : 'wylaczone' ) ); ?>"><?php echo esc_html( self::stan_tekst( $wlaczone, $u, FotoZlecenia_Dokumenty_Baza::licznik() ) ); ?></span></td></tr>
        </table>
        <?php
    }
}
