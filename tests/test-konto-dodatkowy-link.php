<?php
/**
 * „Konto klienta” (2.14.1) — dodatkowy link do zdjęć (kopia poza NAS-em, np. folder na MEGA z FotoDostępu 0.3.5):
 * panel pokazuje go przy zamówieniu wtedy, kiedy widzi go klient — fotograf nie odpisuje „ma Pani link na koncie”
 * na ślepo. Dane fikcyjne.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/includes/class-fz-konto.php';

$kd_teraz = (int) strtotime( '2026-12-05 08:00:00 UTC' );
$kd_mega  = 'https://mega.nz/folder/AbCd#Klucz_1';
$kd_row   = array(
	'old_order_id' => 15412, 'user_id' => 12, 'email' => 'anna@example.com', 'order_status' => 'wc-completed', 'order_date' => '2026-06-30 10:00:00',
	'gallery_url' => 'https://nas.example/share.cgi?ssid=a1', 'gallery_code' => 'KOD1', 'expires_at' => $kd_teraz + 86400, 'extra_url' => $kd_mega,
	'items' => array( array( 'name' => '06_26WMR', 'electronic' => true, 'url' => 'https://nas.example/share.cgi?ssid=a1', 'password' => 'KOD1', 'manual_link' => '' ) ),
);

/* --- stary sklep */
t_assert( 'stary sklep: działający dostęp z dodatkowym linkiem → panel pokazuje ten link', FotoZlecenia_Konto::stary_sklep( $kd_row, $kd_teraz, true )['dodatkowy'], $kd_mega );
t_assert( 'stary sklep bez dodatkowego linku (także wiersz sprzed FotoDostępu 0.3.5) → pusto', array( FotoZlecenia_Konto::stary_sklep( array( 'extra_url' => '' ) + $kd_row, $kd_teraz, true )['dodatkowy'], FotoZlecenia_Konto::stary_sklep( array_diff_key( $kd_row, array( 'extra_url' => 1 ) ), $kd_teraz, true )['dodatkowy'], FotoZlecenia_Konto::stary_sklep( array( 'extra_url' => null ) + $kd_row, $kd_teraz, true )['dodatkowy'] ), array( '', '', '' ) );
t_assert( 'error: dostęp po terminie albo zamówienie anulowane → klient linku nie widzi, więc panel go nie pokazuje', array( FotoZlecenia_Konto::stary_sklep( array( 'expires_at' => $kd_teraz - 1 ) + $kd_row, $kd_teraz, true )['dodatkowy'], FotoZlecenia_Konto::stary_sklep( array( 'order_status' => 'wc-cancelled' ) + $kd_row, $kd_teraz, true )['dodatkowy'] ), array( '', '' ) );
t_assert( 'zakup bez konta: link jest (klient dostał go mailem), choć „Moich zdjęć” nie ma', array( FotoZlecenia_Konto::stary_sklep( array( 'user_id' => 0 ) + $kd_row, $kd_teraz, false )['dodatkowy'], FotoZlecenia_Konto::stary_sklep( array( 'user_id' => 0 ) + $kd_row, $kd_teraz, false )['widoczne'] ), array( $kd_mega, false ) );

/* --- nowy sklep */
$kd_zam = array( 'numer' => '103', 'status' => 'paid', 'utworzone' => '2026-12-02 07:53:00', 'linie' => array( array( 'rodzaj' => 'cyfrowa', 'nazwa' => 'JPG', 'zdjecia' => array( array( 'plik' => 'Motylki/Antoni G/01.jpg' ) ) ) ) );
$kd_wyd = array( 'key' => 'active', 'label' => 'wydana', 'link' => 'https://nas.example/share.cgi?ssid=b2', 'expires' => '02.12.2027' );
t_assert( 'nowy sklep: wydana wersja cyfrowa z dodatkowym linkiem → panel pokazuje go przy linku NAS-a', FotoZlecenia_Konto::nowy_sklep( $kd_zam, $kd_wyd, true, true, $kd_mega )['cyfrowa'], array( 'stan' => 'wydana', 'url' => 'https://nas.example/share.cgi?ssid=b2', 'dodatkowy' => $kd_mega ) );
t_assert( 'nowy sklep bez dodatkowego linku (wywołanie sprzed 2.14.1) → pusto', FotoZlecenia_Konto::nowy_sklep( $kd_zam, $kd_wyd, true, true )['cyfrowa']['dodatkowy'], '' );
t_assert( 'error: wydanie cofnięte albo po terminie (bez działającego linku) → dodatkowego linku też nie ma', array( FotoZlecenia_Konto::nowy_sklep( $kd_zam, array( 'key' => 'revoked', 'label' => 'cofnięta', 'link' => '' ) + $kd_wyd, true, true, $kd_mega )['cyfrowa']['dodatkowy'], FotoZlecenia_Konto::nowy_sklep( $kd_zam, array( 'key' => 'expired', 'label' => 'po terminie', 'link' => '' ) + $kd_wyd, true, true, $kd_mega )['cyfrowa']['dodatkowy'] ), array( '', '' ) );
t_assert( 'error: zamówienie bez wersji cyfrowej nie ma czego linkować', FotoZlecenia_Konto::nowy_sklep( array( 'linie' => array( array( 'rodzaj' => 'odbitka', 'nazwa' => 'Odbitka', 'zdjecia' => array() ) ) ) + $kd_zam, $kd_wyd, true, true, $kd_mega )['cyfrowa'], null );
