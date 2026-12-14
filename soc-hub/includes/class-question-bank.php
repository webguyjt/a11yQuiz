<?php
defined( 'ABSPATH' ) || exit;

class SOC_Question_Bank {

    const TYPES = array(
        'multiple_choice' => 'Multiple Choice',
        'true_false'      => 'True / False',
        'multi_select'    => 'Multi-Select',
        'short_answer'    => 'Short Answer',
        'long_answer'     => 'Long Answer',
        'slider'          => 'Slider',
        'poll'            => 'Poll',
    );

    // Types that have a definite correct answer scored automatically
    const AUTO_SCORED = array( 'multiple_choice', 'true_false', 'multi_select', 'slider' );

    // Types requiring host review (or no scoring at all)
    const MANUAL_SCORED = array( 'short_answer', 'long_answer' );

    // Types with no scoring
    const UNSCORED = array( 'poll' );

    // -------------------------------------------------------------------------
    // Read
    // -------------------------------------------------------------------------

    public static function get_all( $filters = array() ) {
        global $wpdb;
        $where  = array( '1=1' );
        $params = array();

        if ( ! empty( $filters['tag'] ) ) {
            $where[]  = "FIND_IN_SET(%s, REPLACE(q.tags, ', ', ',')) > 0";
            $params[] = $filters['tag'];
        }
        if ( ! empty( $filters['difficulty'] ) ) {
            $where[]  = 'q.difficulty = %s';
            $params[] = $filters['difficulty'];
        }
        if ( ! empty( $filters['category_id'] ) ) {
            $where[]  = 'q.category_id = %d';
            $params[] = (int) $filters['category_id'];
        }
        if ( ! empty( $filters['question_type'] ) ) {
            $where[]  = 'q.question_type = %s';
            $params[] = $filters['question_type'];
        }

        $cat_table  = $wpdb->prefix . 'soc_categories';
        $cat_exists = $wpdb->get_var( "SHOW TABLES LIKE '$cat_table'" ) === $cat_table;

        $sql = $cat_exists
            ? "SELECT q.*, c.name as category_name
               FROM {$wpdb->prefix}soc_question_bank q
               LEFT JOIN {$wpdb->prefix}soc_categories c ON c.id = q.category_id
               WHERE " . implode( ' AND ', $where ) . " ORDER BY q.created_at DESC"
            : "SELECT q.*, NULL as category_name
               FROM {$wpdb->prefix}soc_question_bank q
               WHERE " . implode( ' AND ', $where ) . " ORDER BY q.created_at DESC";

        return $params
            ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) )
            : $wpdb->get_results( $sql );
    }

    public static function get( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}soc_question_bank WHERE id = %d", $id
        ) );
    }

    public static function get_all_tags() {
        global $wpdb;
        $rows = $wpdb->get_col(
            "SELECT tags FROM {$wpdb->prefix}soc_question_bank WHERE tags != ''"
        );
        $tags = array();
        foreach ( $rows as $s ) {
            foreach ( explode( ',', $s ) as $t ) {
                $t = strtolower( trim( $t ) );
                if ( $t ) $tags[ $t ] = true;
            }
        }
        ksort( $tags );
        return array_keys( $tags );
    }

    // -------------------------------------------------------------------------
    // Write
    // -------------------------------------------------------------------------

    public static function save( array $data, $id = 0 ) {
        global $wpdb;

        $type = self::sanitize_type( $data['question_type'] ?? 'multiple_choice' );

        $category_id = ( isset( $data['category_id'] ) && (int) $data['category_id'] > 0 )
            ? absint( $data['category_id'] ) : null;

        // Build meta based on type
        $meta = self::build_meta( $type, $data );

        $clean = array(
            'question_text'   => wp_kses_post( $data['question_text'] ?? '' ),
            'question_type'   => $type,
            'question_meta'   => $meta ? wp_json_encode( $meta ) : null,
            'option_a'        => sanitize_text_field( $data['option_a'] ?? '' ),
            'option_b'        => sanitize_text_field( $data['option_b'] ?? '' ),
            'option_c'        => sanitize_text_field( $data['option_c'] ?? '' ),
            'option_d'        => sanitize_text_field( $data['option_d'] ?? '' ),
            'correct_option'  => strtolower( sanitize_text_field( $data['correct_option'] ?? 'a' ) ),
            'points'          => absint( $data['points'] ?? 10 ) ?: 10,
            'has_explanation' => empty( $data['has_explanation'] ) ? 0 : 1,
            'explanation'     => wp_kses_post( $data['explanation'] ?? '' ),
            'timer_seconds'   => absint( $data['timer_seconds'] ?? 30 ) ?: 30,
            'difficulty'      => self::sanitize_difficulty( $data['difficulty'] ?? '' ),
            'category_id'     => $category_id,
            'tags'            => self::sanitize_tags( $data['tags'] ?? '' ),
        );

        if ( $id > 0 ) {
            $wpdb->update( $wpdb->prefix . 'soc_question_bank', $clean, array( 'id' => $id ) );
            return $id;
        }
        $wpdb->insert( $wpdb->prefix . 'soc_question_bank', $clean );
        return $wpdb->insert_id;
    }

    /**
     * Build the question_meta JSON object for a given type.
     */
    private static function build_meta( $type, array $data ) {
        switch ( $type ) {
            case 'multi_select':
                // correct_options: array of letters e.g. ['a','c']
                $raw = $data['correct_options'] ?? array();
                if ( is_string( $raw ) ) {
                    $raw = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
                }
                $valid = array_values( array_filter( $raw, function( $l ) {
                    return in_array( strtolower($l), array('a','b','c','d'), true );
                }));
                return array( 'correct_options' => array_map( 'strtolower', $valid ) );

            case 'slider':
                return array(
                    'min'       => (float) ( $data['slider_min']       ?? 0 ),
                    'max'       => (float) ( $data['slider_max']       ?? 100 ),
                    'step'      => (float) ( $data['slider_step']      ?? 1 ),
                    'correct'   => (float) ( $data['slider_correct']   ?? 50 ),
                    'tolerance' => (float) ( $data['slider_tolerance'] ?? 5 ),
                );

            case 'short_answer':
            case 'long_answer':
                return array(
                    'correct_text' => sanitize_text_field( $data['correct_text'] ?? '' ),
                    'alt_answers'  => array_filter( array_map( 'sanitize_text_field',
                        is_array( $data['alt_answers'] ?? null )
                            ? $data['alt_answers']
                            : explode( "\n", $data['alt_answers'] ?? '' )
                    )),
                );

            case 'true_false':
                // correct_option stored as 'a' = true, 'b' = false
                // option_a/b are auto-set
                return null;

            case 'poll':
                // No correct answer — just uses option_a-d as poll choices
                return null;

            default:
                return null;
        }
    }

    public static function delete( $id ) {
        global $wpdb;
        $id = absint( $id );
        $wpdb->delete( $wpdb->prefix . 'soc_quiz_questions', array( 'question_id' => $id ) );
        // Let products clean up anything they keep about this question.
        do_action( 'soc_question_deleted', $id );
        return $wpdb->delete( $wpdb->prefix . 'soc_question_bank', array( 'id' => $id ) );
    }

    // -------------------------------------------------------------------------
    // Scoring
    // -------------------------------------------------------------------------

    /**
     * Score an answer submission.
     * Returns array( 'is_correct' => bool, 'points_awarded' => int, 'needs_review' => bool )
     */
    public static function score_answer( $question, $choice, $answer_text ) {
        $type   = $question->question_type ?? 'multiple_choice';
        $points = (int) $question->points;
        $meta   = $question->question_meta ? json_decode( $question->question_meta, true ) : array();

        switch ( $type ) {

            case 'multiple_choice':
            case 'true_false':
            case 'poll':
                $correct = ( $choice === $question->correct_option );
                return array(
                    'is_correct'    => $correct && $type !== 'poll',
                    'points_awarded'=> ( $correct && $type !== 'poll' ) ? $points : 0,
                    'needs_review'  => false,
                );

            case 'multi_select':
                $correct_set = $meta['correct_options'] ?? array();
                $chosen      = is_array( $choice ) ? $choice : ( $choice ? explode( ',', $choice ) : array() );
                $chosen      = array_map( 'strtolower', $chosen );

                $has_wrong   = count( array_diff( $chosen, $correct_set ) ) > 0;
                $correct_hit = array_intersect( $chosen, $correct_set );
                $all_correct = ( count( $correct_hit ) === count( $correct_set ) && ! $has_wrong );
                $some_correct= ( count( $correct_hit ) > 0 && ! $has_wrong );

                if ( $all_correct ) {
                    return array( 'is_correct' => true,  'points_awarded' => $points,        'needs_review' => false );
                } elseif ( $some_correct ) {
                    return array( 'is_correct' => false, 'points_awarded' => (int)($points/2), 'needs_review' => false );
                } else {
                    return array( 'is_correct' => false, 'points_awarded' => 0,               'needs_review' => false );
                }

            case 'slider':
                $correct   = (float) ( $meta['correct']   ?? 0 );
                $tolerance = (float) ( $meta['tolerance'] ?? 0 );
                $value     = (float) $answer_text;
                $diff      = abs( $value - $correct );

                if ( $diff === 0.0 ) {
                    return array( 'is_correct' => true,  'points_awarded' => $points,        'needs_review' => false );
                } elseif ( $tolerance > 0 && $diff <= $tolerance ) {
                    return array( 'is_correct' => false, 'points_awarded' => (int)($points/2), 'needs_review' => false );
                } else {
                    return array( 'is_correct' => false, 'points_awarded' => 0,               'needs_review' => false );
                }

            case 'short_answer':
            case 'long_answer':
                $correct_text = strtolower( trim( $meta['correct_text'] ?? '' ) );
                $alt_answers  = array_map( 'strtolower', array_map( 'trim', $meta['alt_answers'] ?? array() ) );
                $submitted    = strtolower( trim( $answer_text ) );
                $all_answers  = array_filter( array_merge( array( $correct_text ), $alt_answers ) );

                $auto_match = $correct_text && in_array( $submitted, $all_answers, true );
                if ( $auto_match ) {
                    return array( 'is_correct' => true, 'points_awarded' => $points, 'needs_review' => false );
                }
                // Not auto-matched — flag for host review, award 0 for now
                return array( 'is_correct' => false, 'points_awarded' => 0, 'needs_review' => true );

            default:
                return array( 'is_correct' => false, 'points_awarded' => 0, 'needs_review' => false );
        }
    }

    // -------------------------------------------------------------------------
    // Import
    // -------------------------------------------------------------------------

    public static function import_rows( array $rows ) {
        $imported = 0;
        $skipped  = 0;
        $errors   = array();

        foreach ( $rows as $i => $row ) {
            $row_num = $i + 2;
            $type    = $row['question_type'] ?? 'multiple_choice';

            if ( empty( $row['question_text'] ) ) {
                $errors[] = "Row $row_num: missing question text.";
                $skipped++;
                continue;
            }

            // Type-specific validation
            if ( in_array( $type, array( 'multiple_choice', 'true_false', 'poll', 'multi_select' ), true ) ) {
                if ( empty( $row['option_a'] ) || empty( $row['option_b'] ) ) {
                    $errors[] = "Row $row_num: options A and B required for $type.";
                    $skipped++;
                    continue;
                }
            }

            $id = self::save( $row );
            if ( $id ) {
                $imported++;
            } else {
                $errors[] = "Row $row_num: database insert failed.";
                $skipped++;
            }
        }

        return array( 'imported' => $imported, 'skipped' => $skipped, 'errors' => $errors );
    }

    // -------------------------------------------------------------------------
    // Poll results
    // -------------------------------------------------------------------------


    // -------------------------------------------------------------------------
    // Manual score review
    // -------------------------------------------------------------------------



    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public static function sanitize_type( $raw ) {
        return array_key_exists( $raw, self::TYPES ) ? $raw : 'multiple_choice';
    }

    public static function sanitize_difficulty( $raw ) {
        $allowed = array( 'very_easy', 'easy', 'medium', 'hard', 'very_hard' );
        $val     = strtolower( sanitize_text_field( $raw ) );
        return in_array( $val, $allowed, true ) ? $val : null;
    }

    public static function sanitize_tags( $raw ) {
        $tags = array_unique( array_filter( array_map( 'trim', explode( ',', strtolower( $raw ) ) ) ) );
        sort( $tags );
        return implode( ', ', $tags );
    }

    public static function difficulty_label( $slug ) {
        $map = array( 'very_easy'=>'Very Easy','easy'=>'Easy','medium'=>'Medium','hard'=>'Hard','very_hard'=>'Very Hard' );
        return $map[ $slug ] ?? '';
    }
}
