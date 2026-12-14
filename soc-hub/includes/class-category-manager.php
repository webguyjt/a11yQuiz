<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Category_Manager
 * CRUD for question topics/categories.
 */
class SOC_Category_Manager {

    public static function get_all() {
        global $wpdb;
        $table = $wpdb->prefix . 'soc_categories';
        // Guard: table may not exist on installs that haven't run the upgrade yet
        if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
            return array();
        }
        return $wpdb->get_results(
            "SELECT c.*, COUNT(q.id) as question_count
             FROM {$wpdb->prefix}soc_categories c
             LEFT JOIN {$wpdb->prefix}soc_question_bank q ON q.category_id = c.id
             GROUP BY c.id
             ORDER BY c.name ASC"
        );
    }

    public static function get( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}soc_categories WHERE id = %d", $id
        ) );
    }

    public static function save( array $data, $id = 0 ) {
        global $wpdb;
        $name = sanitize_text_field( $data['name'] ?? '' );
        if ( ! $name ) return new WP_Error( 'missing_name', 'Category name is required.' );

        $slug = sanitize_title( $data['slug'] ?? $name );

        // Ensure unique slug
        $base  = $slug;
        $count = 1;
        while ( true ) {
            $exists = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}soc_categories WHERE slug = %s AND id != %d",
                $slug, $id
            ) );
            if ( ! $exists ) break;
            $slug = $base . '-' . ( ++$count );
        }

        $clean = array(
            'name'        => $name,
            'slug'        => $slug,
            'description' => wp_kses_post( $data['description'] ?? '' ),
        );

        if ( $id > 0 ) {
            $wpdb->update( $wpdb->prefix . 'soc_categories', $clean, array( 'id' => $id ) );
            return $id;
        }
        $wpdb->insert( $wpdb->prefix . 'soc_categories', $clean );
        return $wpdb->insert_id;
    }

    public static function delete( $id ) {
        global $wpdb;
        $id = absint( $id );
        // Null out category_id on questions using this category
        $wpdb->update(
            $wpdb->prefix . 'soc_question_bank',
            array( 'category_id' => null ),
            array( 'category_id' => $id )
        );
        return $wpdb->delete( $wpdb->prefix . 'soc_categories', array( 'id' => $id ) );
    }
}
