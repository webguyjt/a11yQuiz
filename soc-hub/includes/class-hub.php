<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Hub
 *
 * Loads once per site, however many SOC plugins are active. Products ask for
 * the modules they need with SOC_Hub::use_module(); a module's tables, REST
 * routes and admin scripts only exist when some active product asked for it.
 *
 * Modules today: "library" (question pool, quizzes, content pages, categories).
 */
class SOC_Hub {

    private static $modules  = array();
    private static $products = array();

    public static function init() {
        spl_autoload_register( array( __CLASS__, 'autoload' ) );
        SOC_Hub_Admin::init();
        SOC_Hub_Updates::init();
    }

    /**
     * Every SOC plugin calls this once from plugins_loaded to show up on the Hub page.
     * Args: name, version, admin_page (a menu slug, optional).
     */
    public static function register_product( $slug, array $args ) {
        self::$products[ sanitize_key( $slug ) ] = $args;
    }

    public static function products() {
        return self::$products;
    }

    public static function modules_in_use() {
        return array_keys( self::$modules );
    }

    public static function autoload( $class ) {
        if ( strpos( $class, 'SOC_' ) !== 0 ) return;
        $file = SOC_HUB_DIR . 'includes/class-' . strtolower( str_replace( array( 'SOC_', '_' ), array( '', '-' ), $class ) ) . '.php';
        if ( file_exists( $file ) ) require $file;
    }

    public static function use_module( $name ) {
        if ( isset( self::$modules[ $name ] ) ) return;
        self::$modules[ $name ] = true;

        if ( $name === 'library' ) {
            SOC_Library_Installer::maybe_install();
            SOC_Library_REST::init();
            SOC_Library_Admin::init();
        }
    }

    public static function module_in_use( $name ) {
        return isset( self::$modules[ $name ] );
    }

    /**
     * Call from an activation hook: loads the Hub now and creates the tables a
     * module needs, because plugins_loaded has already run by then.
     */
    public static function activate_module( $name ) {
        soc_hub_boot();
        if ( $name === 'library' ) SOC_Library_Installer::maybe_install( true );
    }
}
