<?php
/**
 * Zakładka „Szablony wiadomości” w ustawieniach FotoZleceń (2.22.0): lista gotowych treści wiadomości do klienta —
 * nazwa i treść każdego szablonu, pole „usuń” i pusty wiersz na nowy szablon. Przycisk „+ Dodaj kolejny szablon”
 * (2.22.1) dokłada następne puste wiersze bez zapisywania; bez skryptu kolejny pusty wiersz pojawia się po zapisie.
 * Zapis idzie przez FotoZlecenia_Settings::handle_save (uprawnienie
 * `fotozlecenia_manage_settings` i nonce już sprawdzone). Czysta logika: includes/class-fz-szablony.php.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Szablony_Panel {

    /** @return bool zawsze true — niepoprawne wiersze (bez treści) po prostu odpadają. */
    public static function zapisz() {
        $surowe = wp_unslash( $_POST['fz_szablony'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- oczysc() czyści jak treść wiadomości.
        update_option( FotoZlecenia_Szablony::OPCJA, FotoZlecenia_Szablony::oczysc( $surowe ), false );
        return true;
    }

    public static function formularz() {
        self::pola( FotoZlecenia_Szablony::lista() );
    }

    /**
     * Wiersze formularza: zapisane szablony i — póki jest miejsce — jeden pusty na nowy.
     *
     * @param list<array{nazwa: string, tresc: string}> $szablony
     */
    public static function pola( array $szablony ) {
        echo '<p class="description">' . esc_html__( 'Gotowe treści powtarzalnych wiadomości do klientów. Na liście zamówień, w oknie „Wiadomości z klientem”, wybierasz szablon z listy — treść wskakuje do pola i możesz ją poprawić przed wysłaniem.', 'fotozlecenia' ) . '</p>';
        echo '<table class="form-table" data-fz-szablony="' . count( $szablony ) . '" data-fz-szablony-max="' . (int) FotoZlecenia_Szablony::MAX_ILE . '">';
        foreach ( array_values( $szablony ) as $i => $szablon ) {
            self::wiersz( $i, $szablon, false );
        }
        $miejsce = count( $szablony ) < FotoZlecenia_Szablony::MAX_ILE;
        if ( $miejsce ) {
            self::wiersz( count( $szablony ), array( 'nazwa' => '', 'tresc' => '' ), true );
        } else {
            echo '<tr><th></th><td><p class="description">' . esc_html( sprintf( 'To już %d szablonów — więcej się nie zmieści. Usuń któryś, żeby dodać nowy.', FotoZlecenia_Szablony::MAX_ILE ) ) . '</p></td></tr>';
        }
        echo '</table>';
        if ( $miejsce ) {
            echo '<p><button type="button" class="button" data-fz-szablon-dodaj>' . esc_html__( '+ Dodaj kolejny szablon', 'fotozlecenia' ) . '</button> <span class="description">' . esc_html__( 'Wpisz treści i zapisz zmiany. Wiersz bez treści się nie zapisze.', 'fotozlecenia' ) . '</span></p>';
            self::skrypt();
        }
    }

    /** 2.22.1: „+ Dodaj kolejny szablon” — następny pusty wiersz bez zapisywania, z numerem pól o jeden wyższym; do limitu. */
    private static function skrypt() {
        ?>
        <script>
        (function () {
            var tabela = document.querySelector('[data-fz-szablony]'), dodaj = document.querySelector('[data-fz-szablon-dodaj]');
            var max = parseInt(tabela.getAttribute('data-fz-szablony-max'), 10);
            function wiersze() { return tabela.querySelectorAll('tr[data-fz-szablon]'); }
            function limit() { dodaj.style.display = wiersze().length >= max ? 'none' : ''; } // Styl, nie atrybut hidden: przyciski panelu WordPressa mają własne display.
            dodaj.addEventListener('click', function () {
                var lista = wiersze(), n = lista.length, wzor = lista[n - 1], nowy = wzor.cloneNode(true); // Ostatni wiersz jest zawsze pustym „nowym”.
                nowy.querySelectorAll('input, textarea').forEach(function (pole) {
                    pole.value = '';
                    pole.name = pole.name.replace(/\[\d+\]/, '[' + n + ']');
                    if (pole.id) pole.id = 'fz_szablon_' + n;
                });
                nowy.querySelector('label').setAttribute('for', 'fz_szablon_' + n);
                wzor.parentNode.appendChild(nowy);
                limit();
                nowy.querySelector('input').focus();
            });
            limit();
        })();
        </script>
        <?php
    }

    private static function wiersz( $i, array $szablon, $nowy ) {
        $pole = 'fz_szablony[' . (int) $i . ']';
        $id   = 'fz_szablon_' . (int) $i;
        echo '<tr data-fz-szablon="' . ( $nowy ? 'nowy' : (int) $i ) . '"><th><label for="' . esc_attr( $id ) . '">' . esc_html( $nowy ? __( 'Nowy szablon', 'fotozlecenia' ) : sprintf( 'Szablon %d', $i + 1 ) ) . '</label></th><td>';
        echo '<input type="text" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $pole . '[nazwa]' ) . '" value="' . esc_attr( $szablon['nazwa'] ) . '" maxlength="' . (int) FotoZlecenia_Szablony::MAX_NAZWA . '" placeholder="' . esc_attr__( 'Nazwa na liście wyboru, np. „Zdjęcia do odbioru”', 'fotozlecenia' ) . '">';
        echo '<br><textarea class="large-text" rows="5" name="' . esc_attr( $pole . '[tresc]' ) . '" maxlength="' . (int) FotoZlecenia_Wiadomosci::MAX . '" placeholder="' . esc_attr__( 'Treść wiadomości', 'fotozlecenia' ) . '">' . esc_textarea( $szablon['tresc'] ) . '</textarea>';
        if ( ! $nowy ) {
            echo '<br><label><input type="checkbox" name="' . esc_attr( $pole . '[usun]' ) . '" value="1"> ' . esc_html__( 'usuń ten szablon', 'fotozlecenia' ) . '</label>';
        }
        echo '</td></tr>';
    }
}
