<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Content_Manager
 * CRUD for standalone content pages with RTE body.
 */
class SOC_Content_Manager {

    public static function get_all() {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}soc_content_pages ORDER BY created_at DESC"
        );
    }

    public static function get( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}soc_content_pages WHERE id = %d", $id
        ) );
    }

    public static function save( array $data, $id = 0 ) {
        global $wpdb;
        $clean = array(
            'title' => sanitize_text_field( $data['title'] ?? '' ),
            'body'  => wp_kses_post( $data['body'] ?? '' ),
        );
        if ( ! $clean['title'] ) return new WP_Error( 'missing_title', 'Title is required.' );

        if ( $id > 0 ) {
            $wpdb->update( $wpdb->prefix . 'soc_content_pages', $clean, array( 'id' => $id ) );
            return $id;
        }
        $wpdb->insert( $wpdb->prefix . 'soc_content_pages', $clean );
        return $wpdb->insert_id;
    }

    public static function delete( $id ) {
        global $wpdb;
        return $wpdb->delete( $wpdb->prefix . 'soc_content_pages', array( 'id' => absint( $id ) ) );
    }
}
