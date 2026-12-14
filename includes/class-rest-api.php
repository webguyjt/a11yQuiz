<?php
defined( 'ABSPATH' ) || exit;

/**
 * A11yQuiz_REST_API  (a11yquiz/v1)
 *
 * Taker endpoints (public; an attempt token or a logged-in user proves who you are):
 *   GET  /quiz/{id}
 *   POST /attempt/start
 *   GET  /attempt/{token}
 *   POST /attempt/{token}/answer
 *   POST /attempt/{token}/submit
 *
 * Admin endpoints (manage_options + nonce):
 *   GET  /admin/quizzes
 *   POST /admin/settings/{quiz_id}
 *   GET  /admin/attempts
 *   GET  /admin/attempt/{id}
 *   POST /admin/response/{id}/override
 *   DELETE /admin/attempt/{id}
 *   GET  /admin/export
 */
class A11yQuiz_REST_API {

    const NS = 'a11yquiz/v1';

    public static function init() {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
    }

    public static function register_routes() {
        $ns  = self::NS;
        $pub = '__return_true';
        $adm = array( __CLASS__, 'admin_permission' );

        register_rest_route( $ns, '/quiz/(?P<id>\d+)',                          array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'quiz_info' ),      'permission_callback' => $pub ) );
        register_rest_route( $ns, '/attempt/start',                             array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'attempt_start' ),  'permission_callback' => $pub ) );
        register_rest_route( $ns, '/attempt/(?P<token>[A-Za-z0-9]{20,64})',     array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'attempt_get' ),    'permission_callback' => $pub ) );
        register_rest_route( $ns, '/attempt/(?P<token>[A-Za-z0-9]{20,64})/answer', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'attempt_answer' ), 'permission_callback' => $pub ) );
        register_rest_route( $ns, '/attempt/(?P<token>[A-Za-z0-9]{20,64})/submit', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'attempt_submit' ), 'permission_callback' => $pub ) );

        register_rest_route( $ns, '/admin/quizzes',                             array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'admin_quizzes' ),  'permission_callback' => $adm ) );
        register_rest_route( $ns, '/admin/settings/(?P<id>\d+)',                array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'admin_settings' ), 'permission_callback' => $adm ) );
        register_rest_route( $ns, '/admin/attempts',                            array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'admin_attempts' ), 'permission_callback' => $adm ) );
        register_rest_route( $ns, '/admin/attempt/(?P<id>\d+)',                 array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'admin_attempt' ),  'permission_callback' => $adm ) );
        register_rest_route( $ns, '/admin/attempt/(?P<id>\d+)',                 array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'admin_attempt_delete' ), 'permission_callback' => $adm ) );
        register_rest_route( $ns, '/admin/response/(?P<id>\d+)/override',       array( 'methods' => 'POST',   'callback' => array( __CLASS__, 'admin_override' ), 'permission_callback' => $adm ) );
        register_rest_route( $ns, '/admin/export',                              array( 'methods' => 'GET',    'callback' => array( __CLASS__, 'admin_export' ),   'permission_callback' => $adm ) );
    }

    // =========================================================================
    // Taker endpoints
    // =========================================================================

    private static function public_settings( array $s ) {
        return array(
            'access'            => $s['access'],
            'attempts_allowed'  => (int) $s['attempts_allowed'],
            'pass_mark'         => (int) $s['pass_mark'],
            'feedback'          => $s['feedback'],
            'mode'              => $s['mode'],
        );
    }

    private static function quiz_summary( $quiz ) {
        return array( 'id' => (int) $quiz->id, 'title' => $quiz->title, 'description' => $quiz->description );
    }

    public static function quiz_info( WP_REST_Request $req ) {
        $quiz = SOC_Quiz_Manager::get( absint( $req['id'] ) );
        if ( ! $quiz ) return new WP_Error( 'not_found', 'Quiz not found.', array( 'status' => 404 ) );

        $settings = A11yQuiz_Settings::get( $quiz->id );
        $user_id  = get_current_user_id();
        $count    = count( SOC_Quiz_Manager::get_questions( $quiz->id ) );

        $left = null; $in_progress = false;
        if ( $user_id ) {
            $u    = get_userdata( $user_id );
            $left = A11yQuiz_Attempts::attempts_left( $settings, A11yQuiz_Attempts::submitted_count( $quiz->id, $user_id, $u->user_email ) );
            global $wpdb;
            $in_progress = (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}a11yquiz_attempts WHERE quiz_id = %d AND user_id = %d AND status = 'in_progress' LIMIT 1",
                $quiz->id, $user_id
            ) );
        }
        return rest_ensure_response( array(
            'quiz'           => self::quiz_summary( $quiz ),
            'settings'       => self::public_settings( $settings ),
            'question_count' => $count,
            'logged_in'      => (bool) $user_id,
            'user_name'      => $user_id ? wp_get_current_user()->display_name : '',
            'attempts_left'  => $left,
            'in_progress'    => $in_progress,
        ) );
    }

    private static function attempt_payload( $attempt ) {
        $quiz     = SOC_Quiz_Manager::get( $attempt->quiz_id );
        $settings = A11yQuiz_Settings::get( $attempt->quiz_id );
        $out = array(
            'token'         => $attempt->token,
            'status'        => $attempt->status,
            'quiz'          => $quiz ? self::quiz_summary( $quiz ) : null,
            'settings'      => self::public_settings( $settings ),
            'current_index' => (int) $attempt->current_index,
            'taker_name'    => $attempt->taker_name,
        );
        if ( $attempt->status === 'in_progress' ) {
            $out['questions'] = A11yQuiz_Attempts::public_questions( $attempt );
        } else {
            $out['results'] = A11yQuiz_Attempts::results( $attempt, $settings );
            $email = $attempt->taker_email;
            $out['attempts_left'] = A11yQuiz_Attempts::attempts_left(
                $settings, A11yQuiz_Attempts::submitted_count( $attempt->quiz_id, (int) $attempt->user_id, $email )
            );
        }
        return $out;
    }

    /** The attempt for a token, if this caller is allowed to touch it. */
    private static function owned_attempt( $token ) {
        $attempt = A11yQuiz_Attempts::by_token( $token );
        if ( ! $attempt ) return new WP_Error( 'not_found', 'Attempt not found.', array( 'status' => 404 ) );
        if ( (int) $attempt->user_id > 0 && (int) $attempt->user_id !== get_current_user_id() ) {
            return new WP_Error( 'forbidden', 'This attempt belongs to another account.', array( 'status' => 403 ) );
        }
        return $attempt;
    }

    public static function attempt_start( WP_REST_Request $req ) {
        $quiz = SOC_Quiz_Manager::get( absint( $req->get_param( 'quiz_id' ) ) );
        if ( ! $quiz ) return new WP_Error( 'not_found', 'Quiz not found.', array( 'status' => 404 ) );

        $settings = A11yQuiz_Settings::get( $quiz->id );
        $res = A11yQuiz_Attempts::start(
            $quiz, $settings, get_current_user_id(),
            (string) $req->get_param( 'name' ), (string) $req->get_param( 'email' )
        );
        if ( is_wp_error( $res ) ) return $res;

        $payload = self::attempt_payload( $res['attempt'] );
        $payload['resumed'] = $res['resumed'];
        return rest_ensure_response( $payload );
    }

    public static function attempt_get( WP_REST_Request $req ) {
        $attempt = self::owned_attempt( $req['token'] );
        if ( is_wp_error( $attempt ) ) return $attempt;
        return rest_ensure_response( self::attempt_payload( $attempt ) );
    }

    public static function attempt_answer( WP_REST_Request $req ) {
        $attempt = self::owned_attempt( $req['token'] );
        if ( is_wp_error( $attempt ) ) return $attempt;

        $body  = $req->get_json_params();
        if ( ! is_array( $body ) ) $body = $req->get_params();
        $index = isset( $body['index'] ) ? (int) $body['index'] : null;

        $res = A11yQuiz_Attempts::save_answer(
            $attempt, A11yQuiz_Settings::get( $attempt->quiz_id ),
            $body['question_id'] ?? 0, $body, $index
        );
        if ( is_wp_error( $res ) ) return $res;
        return rest_ensure_response( array( 'saved' => true, 'feedback' => $res['feedback'] ) );
    }

    public static function attempt_submit( WP_REST_Request $req ) {
        $attempt = self::owned_attempt( $req['token'] );
        if ( is_wp_error( $attempt ) ) return $attempt;
        $settings = A11yQuiz_Settings::get( $attempt->quiz_id );
        $attempt  = A11yQuiz_Attempts::submit( $attempt, $settings );
        return rest_ensure_response( self::attempt_payload( $attempt ) );
    }

    // =========================================================================
    // Admin endpoints
    // =========================================================================

    public static function admin_permission( WP_REST_Request $req ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error( 'forbidden', 'Admin access required.', array( 'status' => 403 ) );
        }
        $nonce = $req->get_header( 'X-WP-Nonce' );
        if ( ! $nonce ) $nonce = $req->get_param( '_wpnonce' );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error( 'invalid_nonce', 'Security check failed.', array( 'status' => 403 ) );
        }
        return true;
    }

    public static function admin_quizzes() {
        global $wpdb;
        $counts = $wpdb->get_results(
            "SELECT quiz_id, COUNT(*) AS n FROM {$wpdb->prefix}a11yquiz_attempts GROUP BY quiz_id", OBJECT_K
        );
        $out = array();
        foreach ( SOC_Quiz_Manager::get_all() as $q ) {
            $out[] = array(
                'id'             => (int) $q->id,
                'title'          => $q->title,
                'question_count' => (int) $q->question_count,
                'attempts'       => isset( $counts[ $q->id ] ) ? (int) $counts[ $q->id ]->n : 0,
                'settings'       => A11yQuiz_Settings::get( $q->id ),
            );
        }
        return rest_ensure_response( array( 'quizzes' => $out ) );
    }

    public static function admin_settings( WP_REST_Request $req ) {
        $id = absint( $req['id'] );
        if ( ! SOC_Quiz_Manager::get( $id ) ) return new WP_Error( 'not_found', 'Quiz not found.', array( 'status' => 404 ) );
        $body = $req->get_json_params();
        return rest_ensure_response( array( 'settings' => A11yQuiz_Settings::save( $id, is_array( $body ) ? $body : array() ) ) );
    }

    public static function admin_attempts( WP_REST_Request $req ) {
        global $wpdb;
        $a = $wpdb->prefix . 'a11yquiz_attempts';
        $q = $wpdb->prefix . 'soc_quizzes';

        $where = array( '1=1' ); $args = array();
        if ( $req->get_param( 'quiz_id' ) ) { $where[] = 'a.quiz_id = %d'; $args[] = absint( $req->get_param( 'quiz_id' ) ); }
        $status = $req->get_param( 'status' );
        if ( in_array( $status, array( 'in_progress', 'submitted' ), true ) ) { $where[] = 'a.status = %s'; $args[] = $status; }
        if ( $req->get_param( 'review' ) ) { $where[] = 'a.needs_review = 1'; }

        $per  = 25;
        $page = max( 1, absint( $req->get_param( 'page' ) ) );
        $off  = ( $page - 1 ) * $per;
        $w    = implode( ' AND ', $where );

        $total_sql = "SELECT COUNT(*) FROM $a a WHERE $w";
        $total = (int) $wpdb->get_var( $args ? $wpdb->prepare( $total_sql, $args ) : $total_sql );

        $sql  = "SELECT a.*, q.title AS quiz_title FROM $a a LEFT JOIN $q q ON q.id = a.quiz_id WHERE $w ORDER BY a.id DESC LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $per, $off ) ) ) );

        $out = array();
        foreach ( $rows as $r ) $out[] = self::attempt_row( $r );
        return rest_ensure_response( array( 'attempts' => $out, 'total' => $total, 'page' => $page, 'per_page' => $per ) );
    }

    private static function attempt_row( $r ) {
        return array(
            'id'           => (int) $r->id,
            'quiz_id'      => (int) $r->quiz_id,
            'quiz_title'   => isset( $r->quiz_title ) ? $r->quiz_title : '',
            'name'         => $r->taker_name,
            'email'        => $r->taker_email,
            'user_id'      => (int) $r->user_id,
            'status'       => $r->status,
            'score'        => (int) $r->score,
            'max_score'    => (int) $r->max_score,
            'percent'      => (int) $r->percent,
            'passed'       => (bool) $r->passed,
            'needs_review' => (bool) $r->needs_review,
            'started_at'   => $r->started_at,
            'submitted_at' => $r->submitted_at,
        );
    }

    public static function admin_attempt( WP_REST_Request $req ) {
        global $wpdb;
        $attempt = A11yQuiz_Attempts::by_id( $req['id'] );
        if ( ! $attempt ) return new WP_Error( 'not_found', 'Attempt not found.', array( 'status' => 404 ) );

        $quiz = SOC_Quiz_Manager::get( $attempt->quiz_id );
        $ids  = A11yQuiz_Attempts::question_ids( $attempt );
        $resp = A11yQuiz_Attempts::responses_for( $attempt->id );
        $in   = implode( ',', array_map( 'absint', $ids ) ?: array( 0 ) );
        $rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}soc_question_bank WHERE id IN ($in)" );
        $qs   = array(); foreach ( $rows as $r ) $qs[ (int) $r->id ] = $r;

        $list = array();
        foreach ( $ids as $id ) {
            if ( ! isset( $qs[ $id ] ) ) continue;
            $item = array( 'question_id' => $id, 'text' => wp_strip_all_tags( $qs[ $id ]->question_text ), 'answered' => isset( $resp[ $id ] ) );
            if ( isset( $resp[ $id ] ) ) {
                $item = array_merge( $item, A11yQuiz_Attempts::question_feedback( $qs[ $id ], $resp[ $id ] ) );
                $item['response_id'] = (int) $resp[ $id ]->id;
                $item['overridden']  = (bool) $resp[ $id ]->overridden;
                $item['explanation'] = '';
            } else {
                $item['max_points'] = (int) $qs[ $id ]->points;
            }
            $list[] = $item;
        }
        $row = self::attempt_row( $attempt );
        $row['quiz_title'] = $quiz ? $quiz->title : '';
        return rest_ensure_response( array( 'attempt' => $row, 'responses' => $list ) );
    }

    public static function admin_attempt_delete( WP_REST_Request $req ) {
        global $wpdb;
        $id = absint( $req['id'] );
        $wpdb->delete( $wpdb->prefix . 'a11yquiz_responses', array( 'attempt_id' => $id ) );
        $wpdb->delete( $wpdb->prefix . 'a11yquiz_attempts',  array( 'id' => $id ) );
        return rest_ensure_response( array( 'deleted' => true ) );
    }

    public static function admin_override( WP_REST_Request $req ) {
        global $wpdb;
        $t   = $wpdb->prefix . 'a11yquiz_responses';
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", absint( $req['id'] ) ) );
        if ( ! $row ) return new WP_Error( 'not_found', 'Response not found.', array( 'status' => 404 ) );

        $q = $wpdb->get_row( $wpdb->prepare( "SELECT points FROM {$wpdb->prefix}soc_question_bank WHERE id = %d", $row->question_id ) );
        $max    = $q ? (int) $q->points : 0;
        $points = max( 0, min( $max, absint( $req->get_param( 'points' ) ) ) );

        $wpdb->update( $t, array(
            'points_awarded' => $points,
            'is_correct'     => ( $max > 0 && $points >= $max ) ? 1 : 0,
            'needs_review'   => 0,
            'overridden'     => 1,
        ), array( 'id' => $row->id ) );

        $attempt = A11yQuiz_Attempts::recalculate( $row->attempt_id );
        return rest_ensure_response( array( 'attempt' => self::attempt_row( $attempt ) ) );
    }

    public static function admin_export( WP_REST_Request $req ) {
        global $wpdb;
        $a = $wpdb->prefix . 'a11yquiz_attempts';
        $q = $wpdb->prefix . 'soc_quizzes';
        $sql  = "SELECT a.*, q.title AS quiz_title FROM $a a LEFT JOIN $q q ON q.id = a.quiz_id WHERE a.status = 'submitted'";
        $quiz = absint( $req->get_param( 'quiz_id' ) );
        $rows = $wpdb->get_results( $quiz ? $wpdb->prepare( $sql . ' AND a.quiz_id = %d ORDER BY a.id', $quiz ) : $sql . ' ORDER BY a.id' );

        // Cells that start with = + - @ can run as formulas in a spreadsheet; neutralise them.
        $cell = function ( $v ) {
            $v = (string) $v;
            if ( $v !== '' && strpos( '=+-@', $v[0] ) !== false ) $v = "'" . $v;
            return '"' . str_replace( '"', '""', $v ) . '"';
        };
        $lines = array( implode( ',', array( 'Quiz', 'Name', 'Email', 'Score', 'Out of', 'Percent', 'Result', 'Needs review', 'Started', 'Submitted' ) ) );
        foreach ( $rows as $r ) {
            $lines[] = implode( ',', array_map( $cell, array(
                $r->quiz_title, $r->taker_name, $r->taker_email, $r->score, $r->max_score, $r->percent . '%',
                $r->passed ? 'Passed' : 'Not passed', $r->needs_review ? 'Yes' : 'No', $r->started_at, $r->submitted_at,
            ) ) );
        }
        return rest_ensure_response( array( 'filename' => 'a11yquiz-results.csv', 'csv' => implode( "\r\n", $lines ) . "\r\n" ) );
    }
}
