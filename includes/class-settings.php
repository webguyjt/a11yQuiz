<?php
defined( 'ABSPATH' ) || exit;

/**
 * Per-quiz settings. The quiz itself (title, questions) lives in SOC Hub;
 * how it is taken lives here.
 */
class A11yQuiz_Settings {

    public static function defaults() {
        return array(
            'access'            => 'open',   // open | login
            'attempts_allowed'  => 0,        // 0 = unlimited
            'pass_mark'         => 70,       // percent
            'feedback'          => 'after',  // immediate | after | never
            'mode'              => 'single', // single | page
            'shuffle_questions' => 0,
        );
    }

    public static function get( $quiz_id ) {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}a11yquiz_settings WHERE quiz_id = %d", absint( $quiz_id )
        ), ARRAY_A );
        $out = self::defaults();
        if ( $row ) {
            foreach ( $out as $k => $_ ) {
                if ( isset( $row[ $k ] ) ) $out[ $k ] = is_numeric( $out[ $k ] ) ? (int) $row[ $k ] : $row[ $k ];
            }
        }
        return $out;
    }

    public static function sanitize( array $in ) {
        $d = self::defaults();
        return array(
            'access'            => in_array( $in['access'] ?? '', array( 'open', 'login' ), true ) ? $in['access'] : $d['access'],
            'attempts_allowed'  => max( 0, min( 99, absint( $in['attempts_allowed'] ?? $d['attempts_allowed'] ) ) ),
            'pass_mark'         => max( 0, min( 100, absint( $in['pass_mark'] ?? $d['pass_mark'] ) ) ),
            'feedback'          => in_array( $in['feedback'] ?? '', array( 'immediate', 'after', 'never' ), true ) ? $in['feedback'] : $d['feedback'],
            'mode'              => in_array( $in['mode'] ?? '', array( 'single', 'page' ), true ) ? $in['mode'] : $d['mode'],
            'shuffle_questions' => empty( $in['shuffle_questions'] ) ? 0 : 1,
        );
    }

    public static function save( $quiz_id, array $in ) {
        global $wpdb;
        $clean            = self::sanitize( $in );
        $clean['quiz_id'] = absint( $quiz_id );
        $wpdb->replace( $wpdb->prefix . 'a11yquiz_settings', $clean );
        return self::get( $quiz_id );
    }
}
