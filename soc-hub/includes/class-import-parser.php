<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Import_Parser
 *
 * Pure-PHP CSV and XLSX parser. No Composer, no external dependencies.
 *
 * Expected column order (case-insensitive header row):
 *   question | option_a | option_b | option_c | option_d |
 *   correct  | points   | timer    | difficulty | category | tags |
 *   explanation
 *
 * Columns C, D, difficulty, category, tags, explanation are optional.
 * Returns array of row arrays ready for SOC_Question_Bank::import_rows().
 */
class SOC_Import_Parser {

    // Canonical header map: accepted aliases → internal key
    private static $header_map = array(
        'question'       => 'question_text',
        'question_text'  => 'question_text',
        'option_a'       => 'option_a',
        'a'              => 'option_a',
        'option a'       => 'option_a',
        'option_b'       => 'option_b',
        'b'              => 'option_b',
        'option b'       => 'option_b',
        'option_c'       => 'option_c',
        'c'              => 'option_c',
        'option c'       => 'option_c',
        'option_d'       => 'option_d',
        'd'              => 'option_d',
        'option d'       => 'option_d',
        'correct'        => 'correct_option',
        'correct_option' => 'correct_option',
        'answer'         => 'correct_option',
        'points'         => 'points',
        'score'          => 'points',
        'timer'          => 'timer_seconds',
        'timer_seconds'  => 'timer_seconds',
        'time'           => 'timer_seconds',
        'difficulty'     => 'difficulty',
        'level'          => 'difficulty',
        'category'       => 'category',
        'topic'          => 'category',
        'category_id'    => 'category_id',
        'tags'           => 'tags',
        'tag'            => 'tags',
        'explanation'    => 'explanation',
        'explain'        => 'explanation',
    );

    // -------------------------------------------------------------------------
    // Public entry point
    // -------------------------------------------------------------------------

    /**
     * Parse an uploaded file.
     * @param string $file_path  Temp path of uploaded file.
     * @param string $extension  'csv' or 'xlsx'.
     * @return array|WP_Error    Array of row arrays, or WP_Error on failure.
     */
    public static function parse( $file_path, $extension ) {
        $ext = strtolower( $extension );
        if ( $ext === 'csv' ) {
            return self::parse_csv( $file_path );
        }
        if ( $ext === 'xlsx' ) {
            return self::parse_xlsx( $file_path );
        }
        return new WP_Error( 'unsupported', 'Only .csv and .xlsx files are supported.' );
    }

    // -------------------------------------------------------------------------
    // CSV
    // -------------------------------------------------------------------------

    private static function parse_csv( $path ) {
        $handle = fopen( $path, 'r' );
        if ( ! $handle ) {
            return new WP_Error( 'unreadable', 'Could not read the CSV file.' );
        }

        $headers = null;
        $rows    = array();

        while ( ( $row = fgetcsv( $handle, 0, ',' ) ) !== false ) {
            // Skip completely empty rows
            if ( ! array_filter( $row ) ) continue;

            if ( $headers === null ) {
                $headers = self::normalise_headers( $row );
                continue;
            }

            $mapped = self::map_row( $headers, $row );
            if ( $mapped ) $rows[] = $mapped;
        }

        fclose( $handle );

        if ( $headers === null ) {
            return new WP_Error( 'empty', 'The CSV file appears to be empty.' );
        }

        return $rows;
    }

    // -------------------------------------------------------------------------
    // XLSX (ZIP + XML, no external libs)
    // -------------------------------------------------------------------------

    private static function parse_xlsx( $path ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return new WP_Error( 'no_zip', 'ZipArchive PHP extension is required to read XLSX files. Use CSV instead.' );
        }

        $zip = new ZipArchive();
        if ( $zip->open( $path ) !== true ) {
            return new WP_Error( 'bad_xlsx', 'Could not open the XLSX file. Make sure it is a valid Excel file.' );
        }

        // Read shared strings
        $shared_strings = array();
        $ss_xml = $zip->getFromName( 'xl/sharedStrings.xml' );
        if ( $ss_xml ) {
            $shared_strings = self::parse_shared_strings( $ss_xml );
        }

        // Read first sheet
        $sheet_xml = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
        $zip->close();

        if ( ! $sheet_xml ) {
            return new WP_Error( 'no_sheet', 'Could not find sheet1 in the XLSX file.' );
        }

        $raw_rows = self::parse_sheet( $sheet_xml, $shared_strings );

        if ( empty( $raw_rows ) ) {
            return new WP_Error( 'empty', 'The spreadsheet appears to be empty.' );
        }

        $headers = self::normalise_headers( array_shift( $raw_rows ) );
        $rows    = array();
        foreach ( $raw_rows as $row ) {
            $mapped = self::map_row( $headers, $row );
            if ( $mapped ) $rows[] = $mapped;
        }

        return $rows;
    }

    private static function parse_shared_strings( $xml ) {
        $strings = array();
        $doc     = new SimpleXMLElement( $xml );
        $doc->registerXPathNamespace( 'ss', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main' );

        foreach ( $doc->xpath( '//ss:si' ) as $si ) {
            // Concatenate all <t> elements within this <si>
            $text = '';
            foreach ( $si->xpath( './/ss:t' ) as $t ) {
                $text .= (string) $t;
            }
            $strings[] = $text;
        }
        return $strings;
    }

    private static function parse_sheet( $xml, array $shared_strings ) {
        $rows = array();
        $doc  = new SimpleXMLElement( $xml );
        $doc->registerXPathNamespace( 'ss', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main' );

        foreach ( $doc->xpath( '//ss:row' ) as $row_el ) {
            $row     = array();
            $max_col = 0;

            // Build sparse array keyed by 0-based column index
            $cells = array();
            foreach ( $row_el->xpath( 'ss:c' ) as $cell ) {
                $ref   = (string) $cell['r']; // e.g. "B3"
                $col   = self::col_index( $ref );
                $type  = (string) $cell['t'];
                $v_el  = $cell->xpath( 'ss:v' );
                $value = $v_el ? (string) $v_el[0] : '';

                if ( $type === 's' ) {
                    // Shared string
                    $value = isset( $shared_strings[ (int) $value ] ) ? $shared_strings[ (int) $value ] : '';
                } elseif ( $type === 'inlineStr' ) {
                    $t_el  = $cell->xpath( './/ss:t' );
                    $value = $t_el ? (string) $t_el[0] : '';
                }

                $cells[ $col ] = $value;
                if ( $col > $max_col ) $max_col = $col;
            }

            // Fill gaps with empty strings
            for ( $i = 0; $i <= $max_col; $i++ ) {
                $row[] = isset( $cells[ $i ] ) ? $cells[ $i ] : '';
            }

            if ( array_filter( $row ) ) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Convert a cell reference like "C4" to a 0-based column index (2).
     */
    private static function col_index( $ref ) {
        // Strip digits
        $col_str = preg_replace( '/[0-9]/', '', $ref );
        $col_str = strtoupper( $col_str );
        $index   = 0;
        $len     = strlen( $col_str );
        for ( $i = 0; $i < $len; $i++ ) {
            $index = $index * 26 + ( ord( $col_str[ $i ] ) - ord( 'A' ) + 1 );
        }
        return $index - 1;
    }

    // -------------------------------------------------------------------------
    // Header normalisation and row mapping
    // -------------------------------------------------------------------------

    private static function normalise_headers( array $raw ) {
        $headers = array();
        foreach ( $raw as $h ) {
            $key       = strtolower( trim( str_replace( array( ' ', '-' ), '_', $h ) ) );
            $mapped    = self::$header_map[ $key ] ?? $key;
            $headers[] = $mapped;
        }
        return $headers;
    }

    private static function map_row( array $headers, array $values ) {
        // Pad values to header length
        while ( count( $values ) < count( $headers ) ) {
            $values[] = '';
        }

        $row = array_combine( $headers, array_slice( $values, 0, count( $headers ) ) );
        if ( ! $row ) return null;

        // Resolve category name → category_id if needed
        if ( ! empty( $row['category'] ) && empty( $row['category_id'] ) ) {
            $row['category_id'] = self::resolve_category( $row['category'] );
        }
        unset( $row['category'] );

        // Defaults
        if ( empty( $row['points'] ) )        $row['points']        = 10;
        if ( empty( $row['timer_seconds'] ) )  $row['timer_seconds'] = 30;
        if ( empty( $row['correct_option'] ) ) $row['correct_option']= 'a';

        return $row;
    }

    private static function resolve_category( $name ) {
        global $wpdb;
        $name = sanitize_text_field( trim( $name ) );
        if ( ! $name ) return null;

        // Try to find existing
        $id = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}soc_categories WHERE name = %s LIMIT 1",
            $name
        ) );
        if ( $id ) return (int) $id;

        // Auto-create
        $wpdb->insert( $wpdb->prefix . 'soc_categories', array(
            'name' => $name,
            'slug' => sanitize_title( $name ),
        ) );
        return $wpdb->insert_id ?: null;
    }
}
