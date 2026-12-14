<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Quiz_Manager
 * CRUD for quizzes and their question assignments.
 */
class SOC_Quiz_Manager {

    // ---- Quizzes ------------------------------------------------------------

    public static function get_all() {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT q.*, COUNT(qq.id) as question_count
             FROM {$wpdb->prefix}soc_quizzes q
             LEFT JOIN {$wpdb->prefix}soc_quiz_questions qq ON qq.quiz_id = q.id
             GROUP BY q.id
             ORDER BY q.created_at DESC"
        );
    }

    public static function get( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}soc_quizzes WHERE id = %d", $id
        ) );
    }

    public static function save_quiz( array $data, $id = 0 ) {
        global $wpdb;
        $clean = array(
            'title'      => sanitize_text_field( $data['title'] ?? '' ),
            'description'=> wp_kses_post( $data['description'] ?? '' ),
        );
        if ( $id > 0 ) {
            $wpdb->update( $wpdb->prefix . 'soc_quizzes', $clean, array( 'id' => $id ) );
            return $id;
        }
        $wpdb->insert( $wpdb->prefix . 'soc_quizzes', $clean );
        return $wpdb->insert_id;
    }

    public static function delete_quiz( $id ) {
        global $wpdb;
        $id = absint( $id );
        $wpdb->delete( $wpdb->prefix . 'soc_quiz_questions', array( 'quiz_id' => $id ) );
        $deleted = $wpdb->delete( $wpdb->prefix . 'soc_quizzes', array( 'id' => $id ) );
        do_action( 'soc_quiz_deleted', $id );
        return $deleted;
    }

    // ---- Quiz questions (with independent order) ---------------------------

    public static function get_questions( $quiz_id ) {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT qq.id as assignment_id, qq.position, qb.*
             FROM {$wpdb->prefix}soc_quiz_questions qq
             JOIN {$wpdb->prefix}soc_question_bank qb ON qb.id = qq.question_id
             WHERE qq.quiz_id = %d
             ORDER BY qq.position ASC",
            $quiz_id
        ) );
    }

    /**
     * Add a question to a quiz. Returns false if already assigned.
     */
    public static function add_question( $quiz_id, $question_id ) {
        global $wpdb;
        $quiz_id     = absint( $quiz_id );
        $question_id = absint( $question_id );

        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}soc_quiz_questions
             WHERE quiz_id = %d AND question_id = %d",
            $quiz_id, $question_id
        ) );
        if ( $exists ) return false;

        // Next position
        $max = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT MAX(position) FROM {$wpdb->prefix}soc_quiz_questions WHERE quiz_id = %d",
            $quiz_id
        ) );
        $wpdb->insert( $wpdb->prefix . 'soc_quiz_questions', array(
            'quiz_id'    => $quiz_id,
            'question_id'=> $question_id,
            'position'   => $max + 1,
        ) );
        return $wpdb->insert_id;
    }

    public static function remove_question( $quiz_id, $question_id ) {
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'soc_quiz_questions', array(
            'quiz_id'    => absint( $quiz_id ),
            'question_id'=> absint( $question_id ),
        ) );
        self::repack_positions( $quiz_id );
    }

    /**
     * Move a question up (-1) or down (+1) within a quiz.
     */
    public static function move_question( $quiz_id, $question_id, $direction ) {
        global $wpdb;
        $quiz_id     = absint( $quiz_id );
        $question_id = absint( $question_id );

        $current = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, position FROM {$wpdb->prefix}soc_quiz_questions
             WHERE quiz_id = %d AND question_id = %d",
            $quiz_id, $question_id
        ) );
        if ( ! $current ) return false;

        $new_pos  = $direction === 'up' ? $current->position - 1 : $current->position + 1;
        $neighbor = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, position FROM {$wpdb->prefix}soc_quiz_questions
             WHERE quiz_id = %d AND position = %d",
            $quiz_id, $new_pos
        ) );

        if ( ! $neighbor ) return false; // Already at boundary

        // Swap positions
        $wpdb->update(
            $wpdb->prefix . 'soc_quiz_questions',
            array( 'position' => $new_pos ),
            array( 'id' => $current->id )
        );
        $wpdb->update(
            $wpdb->prefix . 'soc_quiz_questions',
            array( 'position' => $current->position ),
            array( 'id' => $neighbor->id )
        );
        return true;
    }

    private static function repack_positions( $quiz_id ) {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}soc_quiz_questions
             WHERE quiz_id = %d ORDER BY position ASC",
            $quiz_id
        ) );
        $pos = 0;
        foreach ( $rows as $row ) {
            $wpdb->update(
                $wpdb->prefix . 'soc_quiz_questions',
                array( 'position' => $pos++ ),
                array( 'id' => $row->id )
            );
        }
    }
}
