<?php
/**
 * SOC Hub bootstrap.
 *
 * Every Shift Out Consulting plugin that needs SOC Hub carries its own copy in
 * a "soc-hub" folder and includes this file. Each copy registers itself here.
 * On plugins_loaded the newest registered copy is the one that loads, so
 * installing several products never loads the Hub twice.
 *
 * Keep this file backward compatible: the first copy to load defines these
 * functions for everyone.
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'soc_hub_register_copy' ) ) {

    function soc_hub_register_copy( $dir, $version ) {
        global $soc_hub_copies;
        if ( ! is_array( $soc_hub_copies ) ) $soc_hub_copies = array();
        $soc_hub_copies[ $version ] = untrailingslashit( $dir );
        if ( ! has_action( 'plugins_loaded', 'soc_hub_boot' ) ) {
            add_action( 'plugins_loaded', 'soc_hub_boot', 1 );
        }
    }

    /**
     * Load the newest registered copy. Safe to call more than once, and safe to
     * call early (for example from an activation hook).
     */
    function soc_hub_boot() {
        global $soc_hub_copies;
        if ( defined( 'SOC_HUB_VERSION' ) || empty( $soc_hub_copies ) ) return;

        uksort( $soc_hub_copies, 'version_compare' );
        $version = array_key_last( $soc_hub_copies );
        $dir     = $soc_hub_copies[ $version ];

        define( 'SOC_HUB_VERSION', $version );
        define( 'SOC_HUB_DIR',     $dir . '/' );
        define( 'SOC_HUB_URL',     plugin_dir_url( $dir . '/soc-hub.php' ) );

        require_once SOC_HUB_DIR . 'includes/class-hub.php';
        SOC_Hub::init();
        do_action( 'soc_hub_loaded' );
    }
}

soc_hub_register_copy( __DIR__, '1.2.0' );
