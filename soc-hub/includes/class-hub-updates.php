<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Hub_Updates
 *
 * Finds new versions of SOC plugins on GitHub and hands them to WordPress's own
 * updater, so they show up on the normal Plugins and Updates screens.
 *
 * - Looks at each plugin's latest GitHub release (cached, 12 hours).
 * - Only checks plugins that are installed on this site.
 * - Only accepts a zip hosted in that plugin's own repository releases.
 * - Refuses to install a zip that doesn't match its published SHA-256 checksum.
 * - Can be switched off from the SOC Hub screen.
 */
class SOC_Hub_Updates {

    const OPTION = 'soc_hub_update_checks';
    const TTL    = 43200; // 12 hours
    const RETRY  = 3600;  // after a failed check

    public static function init() {
        add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
        add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );
        add_action( 'admin_post_soc_hub_check_now',   array( __CLASS__, 'handle_check_now' ) );
        add_action( 'admin_post_soc_hub_save_updates', array( __CLASS__, 'handle_save' ) );
    }

    public static function enabled() {
        return get_option( self::OPTION, '1' ) === '1';
    }

    // ------------------------------------------------------------------ lookup

    /**
     * Latest usable release for a catalog plugin, or null.
     * Returns array( version, zip, sha, url, checked ).
     */
    public static function latest( $slug, $force = false ) {
        if ( ! self::enabled() || ! isset( SOC_Hub_Admin::CATALOG[ $slug ] ) ) return null;
        $key    = 'soc_hub_rel_' . $slug;
        $cached = get_site_transient( $key );
        if ( ! $force && is_array( $cached ) ) {
            return empty( $cached['error'] ) ? $cached : null;
        }

        $entry = SOC_Hub_Admin::CATALOG[ $slug ];
        $res   = wp_remote_get( 'https://api.github.com/repos/' . $entry['repo'] . '/releases/latest', array(
            'timeout' => 8,
            'headers' => array(
                'Accept'     => 'application/vnd.github+json',
                'User-Agent' => 'SOC-Hub/' . ( defined( 'SOC_HUB_VERSION' ) ? SOC_HUB_VERSION : '1' ),
            ),
        ) );
        if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
            set_site_transient( $key, array( 'error' => 1, 'checked' => time() ), self::RETRY );
            return null;
        }
        $data = json_decode( wp_remote_retrieve_body( $res ), true );
        if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
            set_site_transient( $key, array( 'error' => 1, 'checked' => time() ), self::RETRY );
            return null;
        }

        $zip = ''; $sha = '';
        foreach ( (array) ( $data['assets'] ?? array() ) as $a ) {
            if ( ( $a['name'] ?? '' ) === $entry['asset'] )              $zip = (string) ( $a['browser_download_url'] ?? '' );
            if ( ( $a['name'] ?? '' ) === $entry['asset'] . '.sha256' )  $sha = (string) ( $a['browser_download_url'] ?? '' );
        }
        if ( ! self::allowed_url( $slug, $zip ) || ! self::allowed_url( $slug, $sha ) ) {
            // A release without both files isn't installable yet.
            set_site_transient( $key, array( 'error' => 1, 'checked' => time() ), self::RETRY );
            return null;
        }

        $out = array(
            'version' => ltrim( (string) $data['tag_name'], 'vV' ),
            'zip'     => $zip,
            'sha'     => $sha,
            'url'     => (string) ( $data['html_url'] ?? '' ),
            'checked' => time(),
        );
        set_site_transient( $key, $out, self::TTL );
        return $out;
    }

    public static function allowed_url( $slug, $url ) {
        if ( ! isset( SOC_Hub_Admin::CATALOG[ $slug ] ) || $url === '' ) return false;
        return strpos( $url, 'https://github.com/' . SOC_Hub_Admin::CATALOG[ $slug ]['repo'] . '/releases/download/' ) === 0;
    }

    /** When the plugin has a newer release: array( version, url, file ), else null. */
    public static function update_for( $slug ) {
        $products = SOC_Hub::products();
        if ( empty( $products[ $slug ]['file'] ) || empty( $products[ $slug ]['version'] ) ) return null;
        $rel = self::latest( $slug );
        if ( ! $rel || ! version_compare( $rel['version'], $products[ $slug ]['version'], '>' ) ) return null;
        return array( 'version' => $rel['version'], 'url' => $rel['url'], 'file' => $products[ $slug ]['file'] );
    }

    public static function last_checked() {
        $latest = 0;
        foreach ( array_keys( SOC_Hub_Admin::CATALOG ) as $slug ) {
            $c = get_site_transient( 'soc_hub_rel_' . $slug );
            if ( is_array( $c ) && ! empty( $c['checked'] ) ) $latest = max( $latest, (int) $c['checked'] );
        }
        return $latest;
    }

    // ------------------------------------------------------------------ WordPress updater

    public static function inject( $transient ) {
        if ( ! is_object( $transient ) || ! self::enabled() ) return $transient;
        foreach ( SOC_Hub::products() as $slug => $p ) {
            if ( empty( $p['file'] ) || empty( $p['version'] ) || ! isset( SOC_Hub_Admin::CATALOG[ $slug ] ) ) continue;
            $rel = self::latest( $slug );
            if ( ! $rel ) continue;
            $item = (object) array(
                'id'          => 'soc-hub/' . $slug,
                'slug'        => $slug,
                'plugin'      => $p['file'],
                'new_version' => $rel['version'],
                'url'         => $rel['url'],
                'package'     => $rel['zip'],
            );
            if ( version_compare( $rel['version'], $p['version'], '>' ) ) {
                if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) $transient->response = array();
                $transient->response[ $p['file'] ] = $item;
            } else {
                if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) $transient->no_update = array();
                $transient->no_update[ $p['file'] ] = $item;
            }
        }
        return $transient;
    }

    /** Download the zip ourselves and check it against the published checksum. */
    public static function verify_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
        foreach ( array_keys( SOC_Hub_Admin::CATALOG ) as $slug ) {
            $rel = self::latest( $slug );
            if ( ! $rel || $package !== $rel['zip'] ) continue;

            $res  = wp_remote_get( $rel['sha'], array( 'timeout' => 10 ) );
            $body = is_wp_error( $res ) ? '' : wp_remote_retrieve_body( $res );
            if ( ! preg_match( '/\b([a-f0-9]{64})\b/i', $body, $m ) ) {
                return new WP_Error( 'soc_hub_no_checksum', 'The update was not installed because its checksum could not be read.' );
            }
            $file = download_url( $package );
            if ( is_wp_error( $file ) ) return $file;
            if ( ! hash_equals( strtolower( $m[1] ), hash_file( 'sha256', $file ) ) ) {
                @unlink( $file );
                return new WP_Error( 'soc_hub_bad_checksum', 'The update was not installed because the download did not match its checksum.' );
            }
            return $file;
        }
        return $reply;
    }

    // ------------------------------------------------------------------ Hub screen actions

    private static function back( $msg ) {
        wp_safe_redirect( add_query_arg( 'soc_hub_msg', $msg, admin_url( 'admin.php?page=' . SOC_Hub_Admin::SLUG ) ) );
        exit;
    }

    public static function handle_check_now() {
        if ( ! current_user_can( 'update_plugins' ) ) wp_die( 'You do not have permission to do this.', 403 );
        check_admin_referer( 'soc_hub_check_now' );
        if ( ! self::enabled() ) self::back( 'off' );
        foreach ( array_keys( SOC_Hub_Admin::CATALOG ) as $slug ) {
            delete_site_transient( 'soc_hub_rel_' . $slug );
            self::latest( $slug, true );
        }
        delete_site_transient( 'update_plugins' );
        self::back( 'checked' );
    }

    public static function handle_save() {
        if ( ! current_user_can( 'update_plugins' ) ) wp_die( 'You do not have permission to do this.', 403 );
        check_admin_referer( 'soc_hub_save_updates' );
        update_option( self::OPTION, empty( $_POST['enabled'] ) ? '0' : '1' );
        self::back( empty( $_POST['enabled'] ) ? 'saved_off' : 'saved_on' );
    }
}
