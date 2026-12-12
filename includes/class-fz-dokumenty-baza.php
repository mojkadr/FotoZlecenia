<?php
/**
 * Dokumenty sprzedaży (2.18.0) — tabela kolejki `{prefix}fotozlecenia_dokumenty`. Jeden wiersz = jeden dokument
 * jednego zamówienia (unikalne: źródło, zamówienie, rodzaj), więc powtórzone zdarzenie wpłaty nic nie dubluje.
 * Znaczenie stanów: FotoZlecenia_Dokumenty.
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FotoZlecenia_Dokumenty_Baza {

    public static function tabela() {
        global $wpdb;
        return $wpdb->prefix . 'fotozlecenia_dokumenty';
    }

    /** Definicja dla dbDelta (aktywator; DB_VERSION 2.6.0). Czasy w GMT. `tresc` = zamrożony JSON zlecenia, po wystawieniu pusty. */
    public static function sql_tabeli( $charset_collate ) {
        return 'CREATE TABLE ' . self::tabela() . " (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            zrodlo VARCHAR(10) NOT NULL,
            zamowienie BIGINT(20) UNSIGNED NOT NULL,
            rodzaj VARCHAR(15) NOT NULL,
            zewnetrzny_id VARCHAR(100) NOT NULL DEFAULT '',
            numer_zamowienia VARCHAR(40) NOT NULL DEFAULT '',
            email VARCHAR(200) NOT NULL DEFAULT '',
            tresc MEDIUMTEXT NULL,
            stan VARCHAR(15) NOT NULL DEFAULT 'czeka',
            mail VARCHAR(10) NOT NULL DEFAULT '',
            blad TEXT NULL,
            proby INT NOT NULL DEFAULT 0,
            nastepna DATETIME NOT NULL,
            kwitek_id VARCHAR(64) NOT NULL DEFAULT '',
            numer VARCHAR(60) NOT NULL DEFAULT '',
            utworzono DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_dokument (zrodlo,zamowienie,rodzaj),
            KEY idx_kolejka (stan,nastepna)
        ) {$charset_collate};";
    }

    /** Nowy wiersz w kolejce. @return bool false = taki dokument już jest */
    public static function dodaj( $zrodlo, $id, $rodzaj ) {
        global $wpdb;
        $teraz = current_time( 'mysql', true );
        return 1 === (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::tabela() . ' (zrodlo, zamowienie, rodzaj, stan, nastepna, utworzono) VALUES (%s, %d, %s, %s, %s, %s)', $zrodlo, (int) $id, $rodzaj, 'czeka', $teraz, $teraz ) );
    }

    public static function zmien( $id, array $kolumny ) {
        global $wpdb;
        $wpdb->update( self::tabela(), $kolumny, array( 'id' => (int) $id ) );
    }

    /** Zapis tylko wtedy, gdy stan się nie zmienił (zwrot mógł przyjść w trakcie rozmowy z Kwitkiem). @return bool */
    public static function zmien_gdy( $id, $stan, array $kolumny ) {
        global $wpdb;
        return 1 === (int) $wpdb->update( self::tabela(), $kolumny, array( 'id' => (int) $id, 'stan' => (string) $stan ) );
    }

    public static function usun( $id ) {
        global $wpdb;
        $wpdb->delete( self::tabela(), array( 'id' => (int) $id ) );
    }

    /** @return array|null */
    public static function wiersz( $id ) {
        global $wpdb;
        $w = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabela() . ' WHERE id = %d', (int) $id ), ARRAY_A );
        return is_array( $w ) ? $w : null;
    }

    /** @return array<string, array> rodzaj → wiersz */
    public static function zamowienia( $zrodlo, $id ) {
        global $wpdb;
        return array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::tabela() . ' WHERE zrodlo = %s AND zamowienie = %d', $zrodlo, (int) $id ), ARRAY_A ), null, 'rodzaj' );
    }

    /**
     * Dokumenty zamówień z listy — jedno zapytanie na źródło.
     *
     * @param int[] $ids
     * @return array<int, array<string, array>> id zamówienia → rodzaj → wiersz (treść tylko odrzuconej faktury — do poprawienia danych firmy)
     */
    public static function dla_listy( $zrodlo, array $ids ) {
        global $wpdb;
        $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
        $out = array();
        if ( array() === $ids ) {
            return $out;
        }
        $sql = $wpdb->prepare( "SELECT id, zamowienie, rodzaj, stan, mail, blad, proby, nastepna, numer, IF(stan = 'blad' AND rodzaj = 'faktura', tresc, '') AS tresc FROM " . self::tabela() . ' WHERE zrodlo = %s', $zrodlo ) . ' AND zamowienie IN (' . implode( ',', $ids ) . ')'; // Liczby całkowite.
        foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $w ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- źródło przez prepare(), reszta to liczby.
            $out[ (int) $w['zamowienie'] ][ $w['rodzaj'] ] = $w;
        }
        return $out;
    }

    /** Wiersze, na które przyszła pora: do wystawienia, anulowania albo wysłania mailem; najdłużej czekające pierwsze. */
    public static function do_zrobienia( $ile ) {
        global $wpdb;
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::tabela() . " WHERE (stan IN ('czeka', 'do_anulowania') OR (stan = 'wystawiony' AND mail = 'czeka')) AND nastepna <= %s ORDER BY nastepna, id LIMIT %d", current_time( 'mysql', true ), (int) $ile ), ARRAY_A );
    }

    /** Ile dokumentów czeka i ile wymaga uwagi (na ekran ustawień). @return array{czeka: int, blad: int} */
    public static function licznik() {
        global $wpdb;
        $r = (array) $wpdb->get_row( 'SELECT SUM(stan IN (\'czeka\', \'do_anulowania\') OR (stan = \'wystawiony\' AND mail = \'czeka\')) AS czeka, SUM(stan = \'blad\' OR mail = \'blad\') AS blad FROM ' . self::tabela(), ARRAY_A );
        return array( 'czeka' => (int) ( $r['czeka'] ?? 0 ), 'blad' => (int) ( $r['blad'] ?? 0 ) );
    }
}
