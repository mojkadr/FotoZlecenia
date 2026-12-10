<?php
/**
 * Zamówienie spoza sklepu — zapis w WooCommerce: nowe zamówienie, poprawka istniejącego (2.16.0) i klucz
 * jednorazowy, dzięki któremu powtórzone żądanie „Dodaj” nie tworzy drugiego zamówienia (2.16.0).
 *
 * Sprawdzenie danych: FotoZlecenia_Zamowienie_Reczne (czysta logika). Żądania: …_Panel (dodawanie), …_Edycja.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Zamowienie_Reczne_Zapis {

    const KLUCZ       = 'fz_klucz_dodania_'; // + klucz z okna → wiersz opcji „<id zamówienia>|<czas>”
    const KLUCZ_CZEKA = 20;                  // ile razy po 0,5 s powtórka czeka na wynik pierwszego żądania
    const META_POPRAWKI = '_fz_poprawka';    // przy zamówieniu: klucz i odpowiedź ostatniego zapisu poprawki

    /**
     * @param array $dane wynik FotoZlecenia_Zamowienie_Reczne::sprawdz()
     * @return WC_Order|WP_Error
     */
    public static function utworz( array $dane ) {
        // Status od razu „W trakcie realizacji”, pozycje dopiero potem: automat wydania cyfrowego widzi puste
        // zamówienie i nic nie wysyła — pliki RAW idą do klienta dopiero po świadomym „Nadaj dostęp”.
        $order = wc_create_order( array( 'status' => 'processing', 'created_via' => 'pjo-manual' ) );
        if ( is_wp_error( $order ) ) {
            return $order;
        }
        self::dane_klienta( $order, $dane );
        foreach ( $dane['pozycje'] as $p ) {
            $order->add_item( self::pozycja( $p ) );
        }
        $order->set_total( $dane['kwota'] );
        $order->update_meta_data( '_pjo_manual_order', 'yes' );
        $order->update_meta_data( FotoZlecenia_Zamowienie_Reczne::META, $dane['rodzaj'] );
        $order->save();
        /* translators: 1: rodzaj zamówienia, 2: login użytkownika */
        $order->add_order_note( sprintf( __( '[PJO] Zamówienie spoza sklepu (%1$s) dodane ręcznie przez %2$s.', 'fotozlecenia' ), $dane['rodzaj'], wp_get_current_user()->user_login ) );
        FotoZlecenia_Plugin::get_instance()->sync_order_meta( $order->get_id() ); // Uwagi i heurystyka FV jak dla zamówień ze sklepu.
        return $order;
    }

    private static function dane_klienta( WC_Order $order, array $dane ) {
        list( $imie, $nazwisko ) = FotoZlecenia_Zamowienie_Reczne::imie_nazwisko( $dane['klient'] );
        $order->set_billing_first_name( $imie );
        $order->set_billing_last_name( $nazwisko );
        $order->set_billing_email( $dane['email'] );
        $order->set_billing_phone( $dane['telefon'] );
        $order->set_customer_note( $dane['uwagi'] );
    }

    /** Pozycja zamówienia. Etykiety metadanych celowo bez __() — to odpowiedniki pól produktu w sklepie (dane, nie UI). */
    public static function pozycja( array $p ) {
        $item = new WC_Order_Item_Product();
        $item->set_name( $p['nazwa'] );
        if ( isset( $p['sciezka'] ) ) {
            // RAW: pole „Wersja elektroniczna” czyni pozycję cyfrową (druk ją pomija, wydaje FotoDostęp),
            // a ukryta ścieżka wskazuje plik — RAW i JPG z sesji mają tę samą nazwę bez rozszerzenia.
            $item->set_quantity( 1 );
            $item->add_meta_data( 'Wersja elektroniczna', 'plik RAW (' . $p['plik'] . ')' );
            $item->add_meta_data( constant( FotoZlecenia_Zamowienie_Reczne_Panel::STALA_PLIKU ), $p['sciezka'] );
            return $item;
        }
        // Odbitka: Folder Builder dopasuje plik źródłowy po nazwie i policzy ilość jak przy zamówieniach WWW.
        $item->set_quantity( $p['ile'] );
        $item->add_meta_data( 'Wydruk odbitki', $p['format'] );
        if ( $p['ile'] > 1 ) {
            $item->add_meta_data( 'Ilość dodatkowych odbitek ' . $p['format'], (string) ( $p['ile'] - 1 ) );
        }
        return $item;
    }

    /* ---------------------------------------------------------------- poprawka zamówienia (2.16.0) */

    /**
     * Pozycje zamówienia do edycji: odbitki (mają format) i pliki RAW (mają ścieżkę). Inna linia zamówienia
     * (np. produkt dodany w WooCommerce) nie jest tu pokazywana i zapis jej nie rusza.
     *
     * @return array<int, array> id pozycji → nazwa + format i ilość (odbitka) albo ścieżka (plik RAW)
     */
    public static function pozycje( WC_Order $order ) {
        $meta_pliku = defined( FotoZlecenia_Zamowienie_Reczne_Panel::STALA_PLIKU ) ? (string) constant( FotoZlecenia_Zamowienie_Reczne_Panel::STALA_PLIKU ) : '';
        $out        = array();
        foreach ( $order->get_items() as $id => $item ) {
            $sciezka = '' === $meta_pliku ? '' : (string) $item->get_meta( $meta_pliku );
            $format  = (string) $item->get_meta( 'Wydruk odbitki' );
            if ( '' !== $sciezka ) {
                $out[ (int) $id ] = array( 'nazwa' => $item->get_name(), 'sciezka' => $sciezka );
            } elseif ( '' !== $format ) {
                $out[ (int) $id ] = array( 'nazwa' => $item->get_name(), 'format' => $format, 'ile' => (int) $item->get_quantity() );
            }
        }
        return $out;
    }

    /**
     * Zapis poprawionego zamówienia. Pozycja bez zmian zostaje nietknięta (to samo id); usunięta znika, a zmieniona
     * (format, ilość) wraca jako nowa.
     *
     * @param array $dane       wynik sprawdz() — `pozycje` to pozycje nowe
     * @param array $zachowane  id pozycji → pozycja po zmianie (FotoZlecenia_Zamowienie_Reczne::zachowane())
     * @param array $istniejace id pozycji → pozycja przed zmianą (pozycje())
     * @return array{dodane: int, usuniete: int, zmienione: int} ile pozycji doszło, zniknęło, zmieniło format albo ilość
     */
    public static function zmien( WC_Order $order, array $dane, array $zachowane, array $istniejace ) {
        $ile = array( 'dodane' => count( $dane['pozycje'] ), 'usuniete' => 0, 'zmienione' => 0 );
        self::dane_klienta( $order, $dane );
        foreach ( $istniejace as $id => $stara ) {
            $nowa = $zachowane[ $id ] ?? null;
            if ( null !== $nowa && self::bez_zmian( $stara, $nowa ) ) {
                continue;
            }
            $order->remove_item( $id );
            $ile[ null === $nowa ? 'usuniete' : 'zmienione' ]++;
            if ( null !== $nowa ) {
                $order->add_item( self::pozycja( $nowa ) );
            }
        }
        foreach ( $dane['pozycje'] as $p ) {
            $order->add_item( self::pozycja( $p ) );
        }
        $order->set_total( $dane['kwota'] );
        $order->update_meta_data( FotoZlecenia_Zamowienie_Reczne::META, $dane['rodzaj'] );
        $order->save();
        /* translators: %s: login użytkownika */
        $order->add_order_note( sprintf( __( '[PJO] Zamówienie spoza sklepu zmienione ręcznie przez %s.', 'fotozlecenia' ), wp_get_current_user()->user_login ) );
        FotoZlecenia_Plugin::get_instance()->sync_order_meta( $order->get_id() );
        return $ile;
    }

    /**
     * Odcisk tego, co pokazuje okno edycji. Zapis przyjmuje zmiany tylko dla stanu, który okno wczytało — żądanie
     * powtórzone po udanym zapisie (albo z drugiej karty) dostaje błąd zamiast zdublować albo zgubić pozycje.
     */
    public static function stan( WC_Order $order ) {
        return md5( (string) wp_json_encode( array(
            self::pozycje( $order ), $order->get_billing_first_name(), $order->get_billing_last_name(), $order->get_billing_email(),
            $order->get_billing_phone(), (string) $order->get_total(), $order->get_customer_note(), (string) $order->get_meta( FotoZlecenia_Zamowienie_Reczne::META ),
        ) ) );
    }

    /**
     * Czego sam zapis nie załatwia: pliki RAW są już u klienta (ponowne 🔓 dokłada brakujące pliki do jego folderu,
     * niczego z niego nie zabiera), folder paczki druku jest już zbudowany. '' = nic do zrobienia.
     *
     * @param array{dodane: int, usuniete: int, zmienione: int} $ile wynik zmien()
     */
    public static function uwaga_po_edycji( $rodzaj, array $ile, $dostep_nadany, $folder_klienta, $paczka ) {
        if ( 0 === array_sum( $ile ) ) {
            return '';
        }
        if ( FotoZlecenia_Zamowienie_Reczne::RAW !== $rodzaj ) {
            return '' === (string) $paczka ? '' : 'Zamówienie jest już w paczce druku ' . $paczka . ' — jej folder się nie zmienił.';
        }
        $out = array();
        if ( $dostep_nadany && $ile['dodane'] > 0 ) {
            $out[] = 'Dostęp był już nadany: nowe pliki trafią do klienta dopiero po kliknięciu 🔓 (dostanie maila z linkiem jeszcze raz).';
        }
        if ( $dostep_nadany && $ile['usuniete'] > 0 ) {
            $out[] = 'Usunięte pliki zostały w folderze klienta na NAS-ie' . ( '' === (string) $folder_klienta ? '' : ' (' . $folder_klienta . ')' ) . ' — usuń je tam ręcznie.';
        }
        return implode( ' ', $out );
    }

    /**
     * Żądanie zapisu z kluczem, który ten zapis już nosił (przeglądarka ponawia żądanie po zerwanym połączeniu):
     * odpowiedź pierwszego zapisu z dopiskiem `powtorka`. null = to nie powtórka.
     *
     * @param mixed $zapis wartość META_POPRAWKI
     */
    public static function wynik_powtorki( $klucz, $zapis ) {
        if ( '' === $klucz || ! is_array( $zapis ) || $klucz !== ( $zapis['klucz'] ?? '' ) || ! is_array( $zapis['odp'] ?? null ) ) {
            return null;
        }
        return array( 'powtorka' => true ) + $zapis['odp'];
    }

    /** Po udanym zapisie poprawki: klucz i odpowiedź zostają przy zamówieniu (do następnego zapisu). */
    public static function zapamietaj_poprawke( WC_Order $order, $klucz, array $odp ) {
        if ( '' !== $klucz ) {
            $order->update_meta_data( self::META_POPRAWKI, array( 'klucz' => $klucz, 'odp' => $odp ) );
            $order->save_meta_data();
        }
    }

    /** Plik RAW się nie zmienia; odbitka jest bez zmian, gdy ma ten sam format i ilość. */
    public static function bez_zmian( array $stara, array $nowa ) {
        return isset( $stara['sciezka'] )
            || ( ( $stara['format'] ?? '' ) === ( $nowa['format'] ?? '' ) && (int) ( $stara['ile'] ?? 0 ) === (int) ( $nowa['ile'] ?? 0 ) );
    }

    /* ---------------------------------------------------------------- klucz jednorazowy „Dodaj” (2.16.0) */

    /** Klucz z okna: 16–64 znaki szesnastkowe; cokolwiek innego = brak klucza (żądanie idzie bez ochrony, jak do 2.15.1). */
    public static function klucz( $raw ) {
        return is_string( $raw ) && 1 === preg_match( '/^[a-f0-9]{16,64}$/', $raw ) ? $raw : '';
    }

    /**
     * Klucz żądania: klucz okna spleciony z wysłanymi danymi. To samo żądanie drugi raz ma ten sam klucz; to samo okno
     * z poprawionymi danymi (ponowienie po błędzie sieci) ma inny — jest nową operacją, nie powtórką pierwszej.
     */
    public static function klucz_zadania( $raw, array $dane ) {
        $klucz = self::klucz( $raw );
        return '' === $klucz ? '' : md5( $klucz . '|' . serialize( $dane ) );
    }

    /** Id zamówienia z zapisanej wartości „<id>|<czas>”; 0 = pierwsze żądanie jeszcze pracuje albo wartość jest inna. */
    public static function id_z_wartosci( $wartosc ) {
        return is_string( $wartosc ) && 1 === preg_match( '/^([1-9]\d*)\|\d+$/', $wartosc, $m ) ? (int) $m[1] : 0;
    }

    /**
     * Zajmuje klucz dla tego żądania. Unikalny indeks nazw opcji rozstrzyga wyścig: z dwóch równoległych żądań
     * z tym samym kluczem wiersz wstawia jedno. Przy okazji sprząta klucze starsze niż doba.
     */
    public static function zajmij( $klucz ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_value, '|', -1 ) AS UNSIGNED ) < %d",
            $wpdb->esc_like( self::KLUCZ ) . '%',
            time() - DAY_IN_SECONDS
        ) );
        return 1 === (int) $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::KLUCZ . $klucz,
            '0|' . time()
        ) );
    }

    /** Po utworzeniu zamówienia: klucz pamięta jego id. `$order_id` 0 = zwolnij klucz (zamówienie nie powstało). */
    public static function zapamietaj( $klucz, $order_id ) {
        global $wpdb;
        if ( '' === $klucz ) {
            return;
        }
        if ( $order_id > 0 ) {
            $wpdb->update( $wpdb->options, array( 'option_value' => (int) $order_id . '|' . time() ), array( 'option_name' => self::KLUCZ . $klucz ) );
            return;
        }
        $wpdb->delete( $wpdb->options, array( 'option_name' => self::KLUCZ . $klucz ) );
    }

    /** Powtórzone żądanie: id zamówienia utworzonego przez pierwsze (czeka na nie do 10 s); 0 = nie doczekało się. */
    public static function wynik( $klucz ) {
        global $wpdb;
        for ( $i = 0; $i < self::KLUCZ_CZEKA; $i++ ) {
            // Prosto z bazy: pamięć podręczna opcji WordPressa nie zna wiersza wstawionego przez inne żądanie.
            $id = self::id_z_wartosci( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::KLUCZ . $klucz ) ) );
            if ( $id > 0 ) {
                return $id;
            }
            usleep( 500000 );
        }
        return 0;
    }
}
