<?php
/**
 * Plugin Name: a11yQuiz
 * Plugin URI:  https://shiftoutstrategy.com
 * Description: Accessible self-paced quizzes and tests with saved progress, pass marks and results. Includes SOC Hub for the shared question library.
 * Version:     1.0.1
 * Author:      Shift Out Consulting
 * Text Domain: a11yquiz
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'A11YQUIZ_VERSION', '1.0.1' );
define( 'A11YQUIZ_DIR',     plugin_dir_path( __FILE__ ) );
define( 'A11YQUIZ_URL',     plugin_dir_url( __FILE__ ) );

// SOC Hub ships inside this plugin. If a newer copy is already active, that one loads instead.
require_once A11YQUIZ_DIR . 'soc-hub/bootstrap.php';

spl_autoload_register( function ( $class ) {
    $prefix = 'A11yQuiz_';
    if ( strpos( $class, $prefix ) !== 0 ) return;
    $file = A11YQUIZ_DIR . 'includes/class-' .
            strtolower( str_replace( array( $prefix, '_' ), array( '', '-' ), $class ) ) . '.php';
    if ( file_exists( $file ) ) require $file;
} );

register_activation_hook( __FILE__, function () {
    SOC_Hub::activate_module( 'library' );
    A11yQuiz_Installer::activate();
} );
register_deactivation_hook( __FILE__, array( 'A11yQuiz_Installer', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'SOC_Hub' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p>a11yQuiz could not load SOC Hub. Reinstall the plugin.</p></div>';
        } );
        return;
    }

    SOC_Hub::register_product( 'a11yquiz', array( 'name' => 'a11yQuiz', 'version' => A11YQUIZ_VERSION, 'file' => plugin_basename( __FILE__ ) ) );
    SOC_Hub::use_module( 'library' );
    A11yQuiz_Installer::maybe_install();

    // Tidy up when the library removes things this plugin points at.
    add_action( 'soc_question_deleted', function ( $question_id ) {
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'a11yquiz_responses', array( 'question_id' => absint( $question_id ) ) );
    } );

    // A deleted quiz takes its settings, attempts and responses with it.
    add_action( 'soc_quiz_deleted', function ( $quiz_id ) {
        global $wpdb;
        $quiz_id = absint( $quiz_id );
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}a11yquiz_attempts WHERE quiz_id = %d", $quiz_id ) );
        if ( $ids ) {
            $in = implode( ',', array_map( 'absint', $ids ) );
            $wpdb->query( "DELETE FROM {$wpdb->prefix}a11yquiz_responses WHERE attempt_id IN ($in)" );
        }
        $wpdb->delete( $wpdb->prefix . 'a11yquiz_attempts', array( 'quiz_id' => $quiz_id ) );
        $wpdb->delete( $wpdb->prefix . 'a11yquiz_settings', array( 'quiz_id' => $quiz_id ) );
    } );

    A11yQuiz_REST_API::init();
    A11yQuiz_Admin::init();
    A11yQuiz_Frontend::init();
}, 10 );
