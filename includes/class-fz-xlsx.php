<?php
/**
 * SimpleXLSXGen z ustawieniami wydruku (2.25.0): A4 poziomo, ręczne podziały stron i wiersz nagłówków powtarzany na
 * każdej stronie. Biblioteka tych elementów nie zna — dopisujemy je do XML arkusza (pageMargins, pageSetup, rowBreaks:
 * przed legacyDrawing, na końcu arkusza — kolejność ze schematu OOXML) i skoroszytu (definedNames po sheets).
 * Bez „dopasuj do strony”: przy skalowaniu Excel pomija ręczne podziały stron.
 *
 * Ładowana dopiero przy pobieraniu raportu (biblioteka ma ponad tysiąc linii — nie na każdym żądaniu).
 *
 * @package FotoZlecenia
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/simplexlsxgen.php';

class FotoZlecenia_Xlsx extends \Shuchkin\SimpleXLSXGen {

    /** @var array<int, array{podzialy: list<int>, tytuly: int}> */
    private $wydruk = array();

    /**
     * Wydruk ostatnio dodanego arkusza: poziomo, podziały stron po wierszach `$podzialy`, wiersz `$tytuly` (nagłówki
     * tabeli) na każdej stronie; 0 = bez powtarzania.
     */
    public function wydruk( array $podzialy, $tytuly ) {
        $this->wydruk[ $this->curSheet ] = array( 'podzialy' => array_values( array_map( 'intval', $podzialy ) ), 'tytuly' => (int) $tytuly );
        return $this;
    }

    protected function _sheetToXML( $idx, $template ) {
        $xml = parent::_sheetToXML( $idx, $template );
        return isset( $this->wydruk[ $idx ] ) ? self::z_wydrukiem( $xml, $this->wydruk[ $idx ]['podzialy'] ) : $xml;
    }

    protected function _write( $fh ) {
        $tytuly = array();
        foreach ( $this->wydruk as $idx => $w ) {
            if ( $w['tytuly'] > 0 ) {
                $tytuly[ $idx ] = array( $this->sheets[ $idx ]['name'], $w['tytuly'] );
            }
        }
        $this->template['xl/workbook.xml'] = self::z_tytulami( $this->template['xl/workbook.xml'], $tytuly );
        return parent::_write( $fh );
    }

    /**
     * XML arkusza z widokiem, marginesami, A4 poziomo i ręcznymi podziałami stron (po podanych wierszach).
     *
     * Widok (`sheetViews`) jest konieczny: bez niego Excel czyta wysokości wierszy ×0,8 (zmierzone, Excel 365: ht="30" →
     * 24 pt) — dwie linie tekstu ucinają się od góry, a strony wychodzą inne niż policzone.
     */
    public static function z_wydrukiem( $xml, array $podzialy ) {
        if ( false === strpos( $xml, '<sheetViews' ) ) {
            $xml = (string) preg_replace( '~<dimension [^>]*/>~', '$0<sheetViews><sheetView workbookViewId="0"/></sheetViews>', $xml, 1 );
        }
        $dodatek = '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape"/>';
        if ( array() !== $podzialy ) {
            $dodatek .= '<rowBreaks count="' . count( $podzialy ) . '" manualBreakCount="' . count( $podzialy ) . '">';
            foreach ( $podzialy as $wiersz ) {
                $dodatek .= '<brk id="' . (int) $wiersz . '" max="16383" man="1"/>';
            }
            $dodatek .= '</rowBreaks>';
        }
        $miejsce = strpos( $xml, '<legacyDrawing' );
        return substr_replace( $xml, $dodatek, false === $miejsce ? (int) strrpos( $xml, '</worksheet>' ) : $miejsce, 0 );
    }

    /**
     * XML skoroszytu z nazwami „_xlnm.Print_Titles” (wiersz powtarzany na każdej drukowanej stronie). Poprzednie nazwy
     * znikają — plik zapisany dwa razy nie dostaje ich podwójnie.
     *
     * @param array<int, array{0: string, 1: int}> $tytuly indeks arkusza → [nazwa arkusza, wiersz]
     */
    public static function z_tytulami( $xml, array $tytuly ) {
        $xml = (string) preg_replace( '~<definedNames>.*?</definedNames>~s', '', $xml );
        if ( array() === $tytuly ) {
            return $xml;
        }
        $nazwy = '';
        foreach ( $tytuly as $idx => $t ) {
            $arkusz = "'" . str_replace( "'", "''", $t[0] ) . "'";
            $nazwy .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . (int) $idx . '">' . htmlspecialchars( $arkusz . '!$' . (int) $t[1] . ':$' . (int) $t[1], ENT_XML1, 'UTF-8' ) . '</definedName>';
        }
        return str_replace( '</sheets>', '</sheets><definedNames>' . $nazwy . '</definedNames>', $xml );
    }
}
