<?php
/**
 * Dokumenty sprzedaży (2.18.0) — mail do klienta z PDF-em. Wygląd i „Odpowiedz do” jak w „Wiadomości do zamówienia”,
 * a wpis trafia do historii wiadomości, więc odpowiedź klienta na ten mail też wróci do zamówienia.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Dokumenty_Mail {

    /** @return bool false = Kwitek nie odpowiada, nie ma sensu próbować teraz następnych */
    public static function wyslij( array $w ) {
        if ( ! FotoZlecenia_Dokumenty_Kolejka::zajmij( $w ) ) {
            return true;
        }
        $pdf = FotoZlecenia_Kwitek::pdf( $w['rodzaj'], $w['kwitek_id'] );
        if ( is_wp_error( $pdf ) ) {
            self::nie_wyszlo( $w, 'Nie udało się pobrać PDF-a: ' . $pdf->get_error_message() );
            return ! FotoZlecenia_Dokumenty_Kolejka::polaczenie_stoi( $pdf );
        }
        if ( ! self::z_zalacznikiem( $w, $pdf ) ) {
            self::nie_wyszlo( $w, 'Poczta nie przyjęła maila z dokumentem.' );
            return true;
        }
        FotoZlecenia_Dokumenty_Baza::zmien_gdy( $w['id'], 'wystawiony', array( 'mail' => 'wyslany', 'blad' => '', 'proby' => 0 ) );
        self::do_historii( $w );
        return true;
    }

    private static function nie_wyszlo( array $w, $powod ) {
        $zmiany = FotoZlecenia_Dokumenty::pozniej( $w, $powod, time() );
        $koniec = $zmiany['proby'] >= FotoZlecenia_Dokumenty::PROB_MAILA ? array( 'mail' => 'blad' ) : array();
        FotoZlecenia_Dokumenty_Baza::zmien_gdy( $w['id'], 'wystawiony', $zmiany + $koniec );
    }

    private static function z_zalacznikiem( array $w, $pdf ) {
        $sklep = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $mail  = FotoZlecenia_Wiadomosci::mail_galerii( $sklep, home_url( '/' ), $w['numer_zamowienia'], '', FotoZlecenia_Dokumenty::tresc_maila( $w ) );
        $temat = sprintf( '%s %s do zamówienia #%s — %s', FotoZlecenia_Dokumenty::nazwa( $w['rodzaj'] ), $w['numer'], $w['numer_zamowienia'], $sklep );
        // Plik, nie załącznik z pamięci: wtyczki pocztowe wysyłające przez API czytają załączniki z dysku.
        $folder = get_temp_dir() . 'fz-' . wp_generate_password( 24, false );
        $plik   = $folder . '/' . FotoZlecenia_Dokumenty::plik( $w );
        if ( ! wp_mkdir_p( $folder ) || false === file_put_contents( $plik, $pdf ) ) {
            return false;
        }
        $ok = wp_mail( $w['email'], $temat, $mail['html'], FotoZlecenia_Wiadomosci::naglowki( get_option( FotoZlecenia_Odpowiedzi::OPCJA, array() ) ), array( $plik ) );
        unlink( $plik );
        rmdir( $folder );
        return $ok;
    }

    private static function do_historii( array $w ) {
        $tresc = FotoZlecenia_Dokumenty::nazwa( $w['rodzaj'] ) . ' ' . $w['numer'];
        if ( 'woo' === $w['zrodlo'] ) {
            wc_get_order( (int) $w['zamowienie'] )->add_order_note( esc_html( '[PJO] ' . $tresc . ' — wysłano na ' . $w['email'] . '.' ) );
            return;
        }
        FotoZlecenia_Wiadomosci::zapisz( (int) $w['zamowienie'], $w['numer_zamowienia'], $w['email'], 'Wysłano PDF: ' . $tresc . '.', 0, true );
    }
}
