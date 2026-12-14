<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Library_REST — soc/v1
 * Question pool, categories, quizzes and content pages.
 */
class SOC_Library_REST {

    const NS = 'soc/v1';

    public static function init() {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
        // XLSX upload goes through admin-ajax (REST doesn't handle multipart well)
        add_action( 'wp_ajax_soc_parse_import', array( __CLASS__, 'ajax_parse_import' ) );
    }

    public static function ajax_parse_import() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Admin access required.' ) );
        }
        if ( ! check_ajax_referer( 'wp_rest', '_wpnonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Security check failed.' ) );
        }
        if ( empty( $_FILES['file'] ) ) {
            wp_send_json_error( array( 'message' => 'No file uploaded.' ) );
        }

        $file      = $_FILES['file'];
        $ext       = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        $tmp_path  = $file['tmp_name'];

        $result = SOC_Import_Parser::parse( $tmp_path, $ext );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        // Validate rows and annotate
        $annotated = array();
        foreach ( $result as $i => $row ) {
            $errors = array();
            if ( empty( $row['question_text'] ) )  $errors[] = 'missing question';
            if ( empty( $row['option_a'] ) )        $errors[] = 'missing option A';
            if ( empty( $row['option_b'] ) )        $errors[] = 'missing option B';
            $correct = strtolower( trim( $row['correct_option'] ?? '' ) );
            if ( ! in_array( $correct, array('a','b','c','d'), true ) ) $errors[] = 'correct must be a/b/c/d';
            $row['_errors'] = $errors;
            $annotated[]    = $row;
        }

        wp_send_json_success( array( 'rows' => $annotated ) );
    }

    public static function register_routes() {
        $ns = self::NS;

        register_rest_route( $ns, '/host/question-types', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'q_types' ), 'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/questions',                array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'q_list' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/question-tags',            array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'q_tags' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/question',                 array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'q_save' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/question/(?P<id>\d+)',     array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'q_delete' ), 'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/questions/import',         array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'q_import' ), 'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/categories',              array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'cat_list' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/category',                array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'cat_save' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/category/(?P<id>\d+)',    array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'cat_delete' ), 'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quizzes',                                              array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'quiz_list' ),         'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quiz',                                                 array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'quiz_save' ),         'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quiz/(?P<id>\d+)',                                     array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'quiz_delete' ),       'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quiz/(?P<id>\d+)/questions',                           array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'quiz_q_list' ),       'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quiz/(?P<id>\d+)/questions',                           array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'quiz_q_add' ),        'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quiz/(?P<id>\d+)/questions/(?P<qid>\d+)',              array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'quiz_q_remove' ),     'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/quiz/(?P<id>\d+)/questions/(?P<qid>\d+)/move',         array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'quiz_q_move' ),       'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/content',              array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'content_list' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/content',              array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'content_save' ),   'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
        register_rest_route( $ns, '/host/content/(?P<id>\d+)',  array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'content_delete' ), 'permission_callback' => array( __CLASS__, 'host_permission' ) ) );
    }

    public static function q_types( WP_REST_Request $req ) {
        return rest_ensure_response( array( 'types' => SOC_Question_Bank::TYPES ) );
    }

    public static function q_list( WP_REST_Request $req ) {
        $filters = array(
            'tag'         => sanitize_text_field( $req->get_param( 'tag' ) ?? '' ),
            'difficulty'  => sanitize_text_field( $req->get_param( 'difficulty' ) ?? '' ),
            'category_id' => absint( $req->get_param( 'category_id' ) ?? 0 ),
        );
        return rest_ensure_response( array( 'questions' => SOC_Question_Bank::get_all( $filters ) ) );
    }

    public static function q_tags( WP_REST_Request $req ) {
        return rest_ensure_response( array( 'tags' => SOC_Question_Bank::get_all_tags() ) );
    }

    public static function q_save( WP_REST_Request $req ) {
        $id    = absint( $req->get_param( 'id' ) );
        $saved = SOC_Question_Bank::save( $req->get_params(), $id );
        return rest_ensure_response( array( 'status' => $id ? 'updated' : 'created', 'id' => $saved ) );
    }

    public static function q_delete( WP_REST_Request $req ) {
        SOC_Question_Bank::delete( absint( $req->get_param( 'id' ) ) );
        return rest_ensure_response( array( 'status' => 'deleted' ) );
    }

    public static function q_import( WP_REST_Request $req ) {
        $rows = $req->get_param( 'rows' );
        if ( ! is_array( $rows ) || empty( $rows ) ) {
            return new WP_Error( 'no_rows', 'No rows provided for import.', array( 'status' => 400 ) );
        }
        $result = SOC_Question_Bank::import_rows( $rows );
        return rest_ensure_response( $result );
    }

    public static function cat_list( WP_REST_Request $req ) {
        return rest_ensure_response( array( 'categories' => SOC_Category_Manager::get_all() ) );
    }

    public static function cat_save( WP_REST_Request $req ) {
        $id    = absint( $req->get_param( 'id' ) );
        $saved = SOC_Category_Manager::save( $req->get_params(), $id );
        if ( is_wp_error( $saved ) ) {
            return new WP_Error( $saved->get_error_code(), $saved->get_error_message(), array( 'status' => 400 ) );
        }
        return rest_ensure_response( array( 'status' => $id ? 'updated' : 'created', 'id' => $saved ) );
    }

    public static function cat_delete( WP_REST_Request $req ) {
        SOC_Category_Manager::delete( absint( $req->get_param( 'id' ) ) );
        return rest_ensure_response( array( 'status' => 'deleted' ) );
    }

    public static function quiz_list( WP_REST_Request $req ) {
        return rest_ensure_response( array( 'quizzes' => SOC_Quiz_Manager::get_all() ) );
    }

    public static function quiz_save( WP_REST_Request $req ) {
        $id    = absint( $req->get_param( 'id' ) );
        $saved = SOC_Quiz_Manager::save_quiz( $req->get_params(), $id );
        return rest_ensure_response( array( 'status' => $id ? 'updated' : 'created', 'id' => $saved ) );
    }

    public static function quiz_delete( WP_REST_Request $req ) {
        SOC_Quiz_Manager::delete_quiz( absint( $req->get_param( 'id' ) ) );
        return rest_ensure_response( array( 'status' => 'deleted' ) );
    }

    public static function quiz_q_list( WP_REST_Request $req ) {
        $questions = SOC_Quiz_Manager::get_questions( absint( $req->get_param( 'id' ) ) );
        return rest_ensure_response( array( 'questions' => $questions ) );
    }

    public static function quiz_q_add( WP_REST_Request $req ) {
        $result = SOC_Quiz_Manager::add_question(
            absint( $req->get_param( 'id' ) ),
            absint( $req->get_param( 'question_id' ) )
        );
        if ( $result === false ) {
            return new WP_Error( 'duplicate', 'Question already in quiz.', array( 'status' => 409 ) );
        }
        return rest_ensure_response( array( 'status' => 'added', 'id' => $result ) );
    }

    public static function quiz_q_remove( WP_REST_Request $req ) {
        SOC_Quiz_Manager::remove_question(
            absint( $req->get_param( 'id' ) ),
            absint( $req->get_param( 'qid' ) )
        );
        return rest_ensure_response( array( 'status' => 'removed' ) );
    }

    public static function quiz_q_move( WP_REST_Request $req ) {
        $direction = sanitize_text_field( $req->get_param( 'direction' ) );
        if ( ! in_array( $direction, array( 'up', 'down' ), true ) ) {
            return new WP_Error( 'invalid_direction', 'direction must be up or down.', array( 'status' => 400 ) );
        }
        SOC_Quiz_Manager::move_question(
            absint( $req->get_param( 'id' ) ),
            absint( $req->get_param( 'qid' ) ),
            $direction
        );
        return rest_ensure_response( array( 'status' => 'moved' ) );
    }

    public static function content_list( WP_REST_Request $req ) {
        return rest_ensure_response( array( 'pages' => SOC_Content_Manager::get_all() ) );
    }

    public static function content_save( WP_REST_Request $req ) {
        $id    = absint( $req->get_param( 'id' ) );
        $saved = SOC_Content_Manager::save( $req->get_params(), $id );
        if ( is_wp_error( $saved ) ) {
            return new WP_Error( $saved->get_error_code(), $saved->get_error_message(), array( 'status' => 400 ) );
        }
        return rest_ensure_response( array( 'status' => $id ? 'updated' : 'created', 'id' => $saved ) );
    }

    public static function content_delete( WP_REST_Request $req ) {
        SOC_Content_Manager::delete( absint( $req->get_param( 'id' ) ) );
        return rest_ensure_response( array( 'status' => 'deleted' ) );
    }

    public static function host_permission( WP_REST_Request $req ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error( 'forbidden', 'Admin access required.', array( 'status' => 403 ) );
        }
        // Accept nonce from header (standard) OR query param (fallback for hosts
        // that strip custom headers via WAF/security plugins)
        $nonce = $req->get_header( 'X-WP-Nonce' );
        if ( ! $nonce ) {
            $nonce = $req->get_param( '_wpnonce' );
        }
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error( 'invalid_nonce', 'Security check failed.', array( 'status' => 403 ) );
        }
        return true;
    }

}
