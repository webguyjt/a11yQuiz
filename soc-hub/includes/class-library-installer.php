<?php
defined( 'ABSPATH' ) || exit;

class SOC_Library_Installer {

    private static function schema() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $p       = $wpdb->prefix;

        return array(
            'soc_question_bank' => array(
                'sql' =>
                    "CREATE TABLE {$p}soc_question_bank (
                        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        question_text   TEXT            NOT NULL,
                        option_a        VARCHAR(500)    NOT NULL,
                        option_b        VARCHAR(500)    NOT NULL,
                        option_c        VARCHAR(500)    NOT NULL DEFAULT '',
                        option_d        VARCHAR(500)    NOT NULL DEFAULT '',
                        correct_option  CHAR(1)         NOT NULL,
                        points          SMALLINT        NOT NULL DEFAULT 10,
                        has_explanation TINYINT(1)      NOT NULL DEFAULT 0,
                        explanation     TEXT,
                        timer_seconds   SMALLINT        NOT NULL DEFAULT 30,
                        difficulty      VARCHAR(20)     DEFAULT NULL,
                        category_id     BIGINT UNSIGNED DEFAULT NULL,
                        question_type   VARCHAR(20)     NOT NULL DEFAULT 'multiple_choice',
                        question_meta   TEXT,
                        tags            VARCHAR(500)    NOT NULL DEFAULT '',
                        created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        KEY tags (tags(100))
                    ) $charset",
                'columns' => array(
                    'id'              => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                    'question_text'   => 'TEXT NOT NULL',
                    'option_a'        => 'VARCHAR(500) NOT NULL',
                    'option_b'        => 'VARCHAR(500) NOT NULL',
                    'option_c'        => "VARCHAR(500) NOT NULL DEFAULT ''",
                    'option_d'        => "VARCHAR(500) NOT NULL DEFAULT ''",
                    'correct_option'  => 'CHAR(1) NOT NULL',
                    'points'          => 'SMALLINT NOT NULL DEFAULT 10',
                    'has_explanation' => 'TINYINT(1) NOT NULL DEFAULT 0',
                    'explanation'     => 'TEXT',
                    'timer_seconds'   => 'SMALLINT NOT NULL DEFAULT 30',
                    'difficulty'      => 'VARCHAR(20) DEFAULT NULL',
                    'category_id'     => 'BIGINT UNSIGNED DEFAULT NULL',
                    'question_type'   => "VARCHAR(20) NOT NULL DEFAULT 'multiple_choice'",
                    'question_meta'   => 'TEXT',
                    'question_type'   => "VARCHAR(20) NOT NULL DEFAULT 'multiple_choice'",
                    'question_meta'   => 'TEXT',
                    'tags'            => "VARCHAR(500) NOT NULL DEFAULT ''",
                    'created_at'      => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
                    'updated_at'      => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
                ),
                // column that must exist before each new one is added (for ordering)
                'after' => array(
                    'question_type'   => 'tags',
                    'question_meta'   => 'question_type',
                    'difficulty'      => 'timer_seconds',
                    'category_id'     => 'difficulty',
                    'question_type'   => 'category_id',
                    'question_meta'   => 'question_type',
                    'has_explanation' => 'points',
                    'explanation'     => 'has_explanation',
                    'timer_seconds'   => 'explanation',
                    'tags'            => 'timer_seconds',
                ),
            ),
            'soc_categories' => array(
                'sql' =>
                    "CREATE TABLE {$p}soc_categories (
                        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        name        VARCHAR(255)    NOT NULL,
                        slug        VARCHAR(191)    NOT NULL DEFAULT '',
                        description TEXT,
                        created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        UNIQUE KEY slug (slug)
                    ) $charset",
                'columns' => array(
                    'id'         => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                    'name'       => 'VARCHAR(255) NOT NULL',
                    'slug'       => "VARCHAR(191) NOT NULL DEFAULT ''",
                    'description'=> 'TEXT',
                    'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
                ),
                'after' => array(),
            ),
            'soc_quizzes' => array(
                'sql' =>
                    "CREATE TABLE {$p}soc_quizzes (
                        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        title       VARCHAR(255)    NOT NULL,
                        description TEXT,
                        created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id)
                    ) $charset",
                'columns' => array(
                    'id'         => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                    'title'      => 'VARCHAR(255) NOT NULL',
                    'description'=> 'TEXT',
                    'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
                ),
                'after' => array(),
            ),
            'soc_quiz_questions' => array(
                'sql' =>
                    "CREATE TABLE {$p}soc_quiz_questions (
                        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        quiz_id     BIGINT UNSIGNED NOT NULL,
                        question_id BIGINT UNSIGNED NOT NULL,
                        position    SMALLINT        NOT NULL DEFAULT 0,
                        PRIMARY KEY (id),
                        UNIQUE KEY quiz_question (quiz_id, question_id),
                        KEY quiz_position (quiz_id, position)
                    ) $charset",
                'columns' => array(
                    'id'         => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                    'quiz_id'    => 'BIGINT UNSIGNED NOT NULL',
                    'question_id'=> 'BIGINT UNSIGNED NOT NULL',
                    'position'   => 'SMALLINT NOT NULL DEFAULT 0',
                ),
                'after' => array(),
            ),
            'soc_content_pages' => array(
                'sql' =>
                    "CREATE TABLE {$p}soc_content_pages (
                        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        title      VARCHAR(255)    NOT NULL,
                        body       LONGTEXT        NOT NULL,
                        created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id)
                    ) $charset",
                'columns' => array(
                    'id'        => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                    'title'     => 'VARCHAR(255) NOT NULL',
                    'body'      => 'LONGTEXT NOT NULL',
                    'created_at'=> 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
                    'updated_at'=> 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
                ),
                'after' => array(),
            ),
        );
    }

    /**
     * Create missing tables and add missing columns. Cheap to call: it only
     * does real work when the stored version differs from the code version.
     */
    public static function maybe_install( $force = false ) {
        if ( ! $force && get_option( 'soc_library_db_version' ) === SOC_HUB_VERSION ) return;
        self::create_tables();
        // Only remember the install as done if every table is really there,
        // so a failed CREATE is retried on the next request.
        if ( self::all_tables_exist() ) update_option( 'soc_library_db_version', SOC_HUB_VERSION );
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
        foreach ( self::schema() as $table_key => $def ) {
            $full   = $wpdb->prefix . $table_key;
            $exists = $wpdb->get_var( "SHOW TABLES LIKE '$full'" ) === $full;
            if ( ! $exists ) {
                $wpdb->query( $def['sql'] );
            } else {
                self::upgrade_table( $full, $def['columns'], $def['after'] );
            }
        }
    }

    private static function upgrade_table( $full_table, array $expected_columns, array $after_map ) {
        global $wpdb;
        $actual = $wpdb->get_col( "SHOW COLUMNS FROM $full_table" );
        foreach ( $expected_columns as $col => $definition ) {
            if ( in_array( $col, $actual, true ) ) continue;
            $after = isset( $after_map[ $col ] ) ? ' AFTER `' . $after_map[ $col ] . '`' : '';
            $wpdb->query( "ALTER TABLE $full_table ADD COLUMN `$col` $definition$after" );
            $actual[] = $col;
        }
    }
}
