<?php
defined( 'ABSPATH' ) || exit;

class A11yQuiz_Installer {

    private static function schema() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $p       = $wpdb->prefix;

        return array(

            'a11yquiz_settings' => "CREATE TABLE {$p}a11yquiz_settings (
                quiz_id           BIGINT UNSIGNED NOT NULL,
                access            VARCHAR(10)     NOT NULL DEFAULT 'open',
                attempts_allowed  SMALLINT        NOT NULL DEFAULT 0,
                pass_mark         TINYINT UNSIGNED NOT NULL DEFAULT 70,
                feedback          VARCHAR(10)     NOT NULL DEFAULT 'after',
                mode              VARCHAR(10)     NOT NULL DEFAULT 'single',
                shuffle_questions TINYINT(1)      NOT NULL DEFAULT 0,
                PRIMARY KEY (quiz_id)
            ) $charset",

            'a11yquiz_attempts' => "CREATE TABLE {$p}a11yquiz_attempts (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                quiz_id        BIGINT UNSIGNED NOT NULL,
                user_id        BIGINT UNSIGNED NOT NULL DEFAULT 0,
                taker_name     VARCHAR(100)    NOT NULL DEFAULT '',
                taker_email    VARCHAR(200)    NOT NULL DEFAULT '',
                token          VARCHAR(40)     NOT NULL,
                status         VARCHAR(12)     NOT NULL DEFAULT 'in_progress',
                question_order TEXT,
                current_index  SMALLINT        NOT NULL DEFAULT 0,
                score          INT             NOT NULL DEFAULT 0,
                max_score      INT             NOT NULL DEFAULT 0,
                percent        TINYINT UNSIGNED NOT NULL DEFAULT 0,
                passed         TINYINT(1)      NOT NULL DEFAULT 0,
                needs_review   TINYINT(1)      NOT NULL DEFAULT 0,
                started_at     DATETIME        NOT NULL,
                submitted_at   DATETIME        DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY token (token),
                KEY quiz_id (quiz_id),
                KEY user_id (user_id),
                KEY taker_email (taker_email(100))
            ) $charset",

            'a11yquiz_responses' => "CREATE TABLE {$p}a11yquiz_responses (
                id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                attempt_id     BIGINT UNSIGNED NOT NULL,
                question_id    BIGINT UNSIGNED NOT NULL,
                answer         TEXT,
                is_correct     TINYINT(1)      NOT NULL DEFAULT 0,
                points_awarded SMALLINT        NOT NULL DEFAULT 0,
                needs_review   TINYINT(1)      NOT NULL DEFAULT 0,
                overridden     TINYINT(1)      NOT NULL DEFAULT 0,
                answered_at    DATETIME        NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY attempt_question (attempt_id, question_id)
            ) $charset",
        );
    }

    public static function activate() {
        self::maybe_install( true );
    }

    public static function deactivate() {}

    public static function maybe_install( $force = false ) {
        if ( ! $force && get_option( 'a11yquiz_db_version' ) === A11YQUIZ_VERSION ) return;
        self::create_tables();
        // Only remember the install as done if every table is really there,
        // so a failed CREATE is retried on the next request.
        if ( self::all_tables_exist() ) update_option( 'a11yquiz_db_version', A11YQUIZ_VERSION );
    }

    private static function all_tables_exist() {
        global $wpdb;
        foreach ( array_keys( self::schema() ) as $table_key ) {
            $full = $wpdb->prefix . $table_key;
            if ( $wpdb->get_var( "SHOW TABLES LIKE '$full'" ) !== $full ) return false;
        }
        return true;
    }

    public static function create_tables() {
        global $wpdb;
        foreach ( self::schema() as $table_key => $sql ) {
            $full   = $wpdb->prefix . $table_key;
            $exists = $wpdb->get_var( "SHOW TABLES LIKE '$full'" ) === $full;
            if ( ! $exists ) {
                $wpdb->query( $sql );
            } else {
                self::add_missing_columns( $full, $sql );
            }
        }
    }

    /**
     * Read the column definitions out of the CREATE statement and add any that
     * an older install does not have yet.
     */
    private static function add_missing_columns( $full_table, $sql ) {
        global $wpdb;
        $actual = $wpdb->get_col( "SHOW COLUMNS FROM $full_table" );
        $prev   = null;
        foreach ( preg_split( '/\r?\n/', $sql ) as $line ) {
            $line = trim( rtrim( trim( $line ), ',' ) );
            if ( $line === '' || stripos( $line, 'CREATE TABLE' ) === 0 || $line[0] === ')' ) continue;
            if ( preg_match( '/^(PRIMARY KEY|UNIQUE KEY|KEY)\b/i', $line ) ) continue;
            if ( ! preg_match( '/^(\w+)\s+(.+)$/', $line, $m ) ) continue;
            list( , $col, $def ) = $m;
            if ( ! in_array( $col, $actual, true ) ) {
                $after = $prev ? " AFTER `$prev`" : '';
                $wpdb->query( "ALTER TABLE $full_table ADD COLUMN `$col` $def$after" );
                $actual[] = $col;
            }
            $prev = $col;
        }
    }
}
