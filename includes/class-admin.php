<?php
defined( 'ABSPATH' ) || exit;

/**
 * A11yQuiz_Admin — menu and the two product screens (Quiz Settings, Results).
 * Question Pool, Quizzes and Categories come from SOC Hub.
 */
class A11yQuiz_Admin {

    const PARENT = 'a11yquiz-quizzes';

    public static function init() {
        add_action( 'admin_menu',            array( __CLASS__, 'add_menus' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
    }

    public static function add_menus() {
        // The top-level item opens Quizzes, so its slug matches the first submenu.
        add_menu_page( 'a11yQuiz', 'a11yQuiz', 'manage_options', self::PARENT, array( 'SOC_Library_Admin', 'page_quizzes' ), 'dashicons-welcome-learn-more', 31 );
        SOC_Library_Admin::add_page( self::PARENT, 'a11yquiz', 'quizzes' );
        SOC_Library_Admin::add_page( self::PARENT, 'a11yquiz', 'questions' );
        SOC_Library_Admin::add_page( self::PARENT, 'a11yquiz', 'categories' );
        add_submenu_page( self::PARENT, 'Quiz Settings', 'Quiz Settings', 'manage_options', 'a11yquiz-settings', array( __CLASS__, 'page_settings' ) );
        add_submenu_page( self::PARENT, 'Results',       'Results',       'manage_options', 'a11yquiz-results',  array( __CLASS__, 'page_results' ) );
        add_submenu_page( self::PARENT, 'Setup Guide',   'Setup Guide',   'manage_options', 'a11yquiz-setup-guide', array( 'A11yQuiz_Guide', 'page_setup_guide' ) );
        add_submenu_page( self::PARENT, 'Shortcodes',    'Shortcodes',    'manage_options', 'a11yquiz-shortcodes',  array( 'A11yQuiz_Guide', 'page_shortcodes' ) );
    }

    public static function enqueue_assets( $hook ) {
        $guide = array( 'a11yquiz_page_a11yquiz-setup-guide', 'a11yquiz_page_a11yquiz-shortcodes' );
        if ( in_array( $hook, $guide, true ) ) {
            wp_enqueue_style(  'a11yquiz-guide', A11YQUIZ_URL . 'assets/css/guide.css', array(), A11YQUIZ_VERSION );
            wp_enqueue_script( 'a11yquiz-guide', A11YQUIZ_URL . 'assets/js/guide.js',   array(), A11YQUIZ_VERSION, true );
            return;
        }
        $screens = array(
            'a11yquiz_page_a11yquiz-settings' => 'settings',
            'a11yquiz_page_a11yquiz-results'  => 'results',
        );
        if ( ! isset( $screens[ $hook ] ) ) return;

        wp_enqueue_style(  'a11yquiz-admin', A11YQUIZ_URL . 'assets/css/admin.css', array(), A11YQUIZ_VERSION );
        wp_enqueue_script( 'a11yquiz-admin', A11YQUIZ_URL . 'assets/js/admin.js',   array(), A11YQUIZ_VERSION, true );
        wp_localize_script( 'a11yquiz-admin', 'A11yQuizAdmin', array(
            'api'    => rest_url( 'a11yquiz/v1' ),
            'nonce'  => wp_create_nonce( 'wp_rest' ),
            'screen' => $screens[ $hook ],
            'admin'  => admin_url( 'admin.php' ),
        ) );
    }

    public static function page_settings() {
        echo '<div class="wrap aqa"><h1>Quiz Settings</h1>';
        echo '<p>Choose how each quiz works: who can take it, how many tries they get and when they see answers. Add the quiz to a page with <code>[a11yquiz id="…"]</code>.</p>';
        echo '<div id="aqa-msg" class="aqa-msg" role="status" aria-live="polite"></div>';
        echo '<div id="aqa-root"><p>Loading…</p></div></div>';
    }

    public static function page_results() {
        echo '<div class="wrap aqa"><h1>Results</h1>';
        echo '<div id="aqa-msg" class="aqa-msg" role="status" aria-live="polite"></div>';
        echo '<div id="aqa-root"><p>Loading…</p></div></div>';
    }
}
