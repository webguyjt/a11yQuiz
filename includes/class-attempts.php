<?php
defined( 'ABSPATH' ) || exit;

/**
 * A11yQuiz_Attempts
 *
 * Starting, resuming, saving, scoring and submitting a quiz attempt.
 * Scoring itself is done by SOC_Question_Bank::score_answer so a question is
 * marked the same way here as in a live a11yTrivia game.
 */
class A11yQuiz_Attempts {

    // ------------------------------------------------------------------ lookups

    public static function by_token( $token ) {
        global $wpdb;
        $token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
        if ( strlen( $token ) < 20 ) return null;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}a11yquiz_attempts WHERE token = %s", $token
        ) );
    }

    public static function by_id( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}a11yquiz_attempts WHERE id = %d", absint( $id )
        ) );
    }

    /** Questions of a quiz, keyed by id, in whatever order the SQL gives. */
    private static function load_questions( array $ids ) {
        global $wpdb;
        $ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
        if ( ! $ids ) return array();
        $in   = implode( ',', $ids );
        $rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}soc_question_bank WHERE id IN ($in)" );
        $out  = array();
        foreach ( $rows as $r ) $out[ (int) $r->id ] = $r;
        return $out;
    }

    private static function identity_sql( $quiz_id, $user_id, $email ) {
        global $wpdb;
        $t = $wpdb->prefix . 'a11yquiz_attempts';
        if ( $user_id ) {
            return $wpdb->prepare( "FROM $t WHERE quiz_id = %d AND user_id = %d", $quiz_id, $user_id );
        }
        return $wpdb->prepare( "FROM $t WHERE quiz_id = %d AND user_id = 0 AND taker_email = %s", $quiz_id, strtolower( $email ) );
    }

    public static function submitted_count( $quiz_id, $user_id, $email ) {
        global $wpdb;
        return (int) $wpdb->get_var( "SELECT COUNT(*) " . self::identity_sql( $quiz_id, $user_id, $email ) . " AND status = 'submitted'" );
    }

    public static function attempts_left( $settings, $submitted ) {
        if ( (int) $settings['attempts_allowed'] === 0 ) return null; // unlimited
        return max( 0, (int) $settings['attempts_allowed'] - (int) $submitted );
    }

    // ------------------------------------------------------------------ start / resume

    /**
     * @return array|WP_Error  array( attempt, resumed )
     */
    public static function start( $quiz, array $settings, $user_id, $name, $email ) {
        global $wpdb;
        $quiz_id = (int) $quiz->id;

        if ( $settings['access'] === 'login' && ! $user_id ) {
            return new WP_Error( 'login_required', 'You need to log in to take this quiz.', array( 'status' => 401 ) );
        }
        if ( ! $user_id ) {
            $name  = trim( sanitize_text_field( $name ) );
            $email = strtolower( trim( sanitize_email( $email ) ) );
            if ( $name === '' )          return new WP_Error( 'name_required',  'Enter your name.', array( 'status' => 400 ) );
            if ( ! is_email( $email ) )  return new WP_Error( 'email_required', 'Enter a valid email address.', array( 'status' => 400 ) );
        } else {
            $u     = get_userdata( $user_id );
            $name  = $u ? $u->display_name : '';
            $email = $u ? strtolower( $u->user_email ) : '';
        }

        $questions = SOC_Quiz_Manager::get_questions( $quiz_id );
        if ( ! $questions ) {
            return new WP_Error( 'empty_quiz', 'This quiz has no questions yet.', array( 'status' => 409 ) );
        }

        // Resume an unfinished attempt rather than burning another one.
        $existing = $wpdb->get_row( self::identity_sql_select( $quiz_id, $user_id, $email ) );
        if ( $existing ) return array( 'attempt' => $existing, 'resumed' => true );

        $left = self::attempts_left( $settings, self::submitted_count( $quiz_id, $user_id, $email ) );
        if ( $left !== null && $left <= 0 ) {
            return new WP_Error( 'no_attempts', 'You have used all your attempts for this quiz.', array( 'status' => 403 ) );
        }

        $order = array_map( function ( $q ) { return (int) $q->id; }, $questions );
        if ( $settings['shuffle_questions'] ) shuffle( $order );

        $wpdb->insert( $wpdb->prefix . 'a11yquiz_attempts', array(
            'quiz_id'        => $quiz_id,
            'user_id'        => $user_id,
            'taker_name'     => $name,
            'taker_email'    => $email,
            'token'          => wp_generate_password( 32, false ),
            'status'         => 'in_progress',
            'question_order' => wp_json_encode( $order ),
            'started_at'     => current_time( 'mysql' ),
        ) );
        return array( 'attempt' => self::by_id( $wpdb->insert_id ), 'resumed' => false );
    }

    private static function identity_sql_select( $quiz_id, $user_id, $email ) {
        return "SELECT * " . self::identity_sql( $quiz_id, $user_id, $email ) . " AND status = 'in_progress' ORDER BY id DESC LIMIT 1";
    }

    // ------------------------------------------------------------------ what the taker sees

    public static function question_ids( $attempt ) {
        $ids = json_decode( (string) $attempt->question_order, true );
        return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
    }

    /** Questions for the taker. Never includes correct answers or explanations. */
    public static function public_questions( $attempt ) {
        global $wpdb;
        $ids  = self::question_ids( $attempt );
        $qs   = self::load_questions( $ids );
        $resp = self::responses_for( $attempt->id );
        $out  = array();
        foreach ( $ids as $id ) {
            if ( ! isset( $qs[ $id ] ) ) continue;
            $q    = $qs[ $id ];
            $type = $q->question_type ?: 'multiple_choice';
            $meta = $q->question_meta ? json_decode( $q->question_meta, true ) : array();
            if ( ! is_array( $meta ) ) $meta = array();

            $item = array(
                'id'     => (int) $q->id,
                'type'   => $type,
                'text'   => $q->question_text,
                'points' => (int) $q->points,
                'answer' => isset( $resp[ $id ] ) ? json_decode( (string) $resp[ $id ]->answer, true ) : null,
                'locked' => false,
            );
            if ( SOC_Question_Types::uses_options( $type ) ) {
                $item['options'] = self::options_of( $q, $type );
            }
            if ( $type === 'slider' ) {
                $item['slider'] = array(
                    'min'  => isset( $meta['min'] )  ? (float) $meta['min']  : 0,
                    'max'  => isset( $meta['max'] )  ? (float) $meta['max']  : 100,
                    'step' => isset( $meta['step'] ) && (float) $meta['step'] > 0 ? (float) $meta['step'] : 1,
                );
            }
            $out[] = $item;
        }
        return $out;
    }

    private static function options_of( $q, $type ) {
        $opts = array();
        foreach ( array( 'a', 'b', 'c', 'd' ) as $l ) {
            $t = (string) $q->{ 'option_' . $l };
            if ( $type === 'true_false' && $t === '' ) $t = ( $l === 'a' ) ? 'True' : ( $l === 'b' ? 'False' : '' );
            if ( $t !== '' ) $opts[ $l ] = $t;
        }
        return $opts;
    }

    public static function responses_for( $attempt_id ) {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}a11yquiz_responses WHERE attempt_id = %d", $attempt_id
        ) );
        $out = array();
        foreach ( $rows as $r ) $out[ (int) $r->question_id ] = $r;
        return $out;
    }

    // ------------------------------------------------------------------ saving an answer

    /**
     * @return array|WP_Error  array( feedback => array|null )
     */
    public static function save_answer( $attempt, array $settings, $question_id, array $in, $index = null ) {
        global $wpdb;
        if ( $attempt->status !== 'in_progress' ) {
            return new WP_Error( 'finished', 'This attempt is already submitted.', array( 'status' => 409 ) );
        }
        $question_id = absint( $question_id );
        if ( ! in_array( $question_id, self::question_ids( $attempt ), true ) ) {
            return new WP_Error( 'bad_question', 'That question is not part of this attempt.', array( 'status' => 400 ) );
        }
        $qs = self::load_questions( array( $question_id ) );
        if ( ! isset( $qs[ $question_id ] ) ) {
            return new WP_Error( 'gone', 'That question is no longer available.', array( 'status' => 410 ) );
        }
        $q    = $qs[ $question_id ];
        $type = $q->question_type ?: 'multiple_choice';

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}a11yquiz_responses WHERE attempt_id = %d AND question_id = %d",
            $attempt->id, $question_id
        ) );
        if ( $existing && $settings['feedback'] === 'immediate' ) {
            return new WP_Error( 'locked', 'This answer is locked because feedback was already shown.', array( 'status' => 409 ) );
        }

        $norm = self::normalise_answer( $q, $type, $in );
        if ( is_wp_error( $norm ) ) return $norm;

        $scored = SOC_Question_Bank::score_answer( $q, $norm['choice'], $norm['text'] );
        $row = array(
            'attempt_id'     => (int) $attempt->id,
            'question_id'    => $question_id,
            'answer'         => wp_json_encode( $norm['stored'] ),
            'is_correct'     => ! empty( $scored['is_correct'] ) ? 1 : 0,
            'points_awarded' => (int) $scored['points_awarded'],
            'needs_review'   => ! empty( $scored['needs_review'] ) ? 1 : 0,
            'overridden'     => 0,
            'answered_at'    => current_time( 'mysql' ),
        );
        $wpdb->replace( $wpdb->prefix . 'a11yquiz_responses', $row );

        if ( $index !== null ) {
            $wpdb->update( $wpdb->prefix . 'a11yquiz_attempts', array( 'current_index' => max( 0, (int) $index ) ), array( 'id' => $attempt->id ) );
        }

        $feedback = null;
        if ( $settings['feedback'] === 'immediate' ) {
            $resp = self::responses_for( $attempt->id );
            $feedback = self::question_feedback( $q, $resp[ $question_id ] );
        }
        return array( 'feedback' => $feedback );
    }

    /**
     * Turn what the browser sent into ($choice, $text, $stored) and reject nonsense.
     */
    private static function normalise_answer( $q, $type, array $in ) {
        $bad = function ( $m ) { return new WP_Error( 'bad_answer', $m, array( 'status' => 400 ) ); };

        if ( in_array( $type, array( 'multiple_choice', 'true_false', 'poll' ), true ) ) {
            $c = strtolower( sanitize_text_field( $in['choice'] ?? '' ) );
            if ( ! in_array( $c, array_keys( self::options_of( $q, $type ) ), true ) ) return $bad( 'Choose one of the options.' );
            return array( 'choice' => $c, 'text' => '', 'stored' => array( 'choice' => $c ) );
        }
        if ( $type === 'multi_select' ) {
            $valid = array_keys( self::options_of( $q, $type ) );
            $cs    = is_array( $in['choices'] ?? null ) ? $in['choices'] : array();
            $cs    = array_values( array_unique( array_map( function ( $x ) { return strtolower( sanitize_text_field( $x ) ); }, $cs ) ) );
            $cs    = array_values( array_intersect( $cs, $valid ) );
            sort( $cs );
            return array( 'choice' => $cs, 'text' => '', 'stored' => array( 'choices' => $cs ) );
        }
        if ( $type === 'slider' ) {
            if ( ! isset( $in['value'] ) || ! is_numeric( $in['value'] ) ) return $bad( 'Pick a value on the slider.' );
            $v = (float) $in['value'];
            return array( 'choice' => null, 'text' => (string) $v, 'stored' => array( 'value' => $v ) );
        }
        if ( in_array( $type, array( 'short_answer', 'long_answer' ), true ) ) {
            $t = trim( wp_strip_all_tags( (string) ( $in['text'] ?? '' ) ) );
            $t = function_exists( 'mb_substr' ) ? mb_substr( $t, 0, 5000 ) : substr( $t, 0, 5000 );
            return array( 'choice' => null, 'text' => $t, 'stored' => array( 'text' => $t ) );
        }
        return $bad( 'Unsupported question type.' );
    }

    // ------------------------------------------------------------------ submit & totals

    public static function submit( $attempt, array $settings ) {
        global $wpdb;
        if ( $attempt->status === 'submitted' ) return self::by_id( $attempt->id );
        $wpdb->update( $wpdb->prefix . 'a11yquiz_attempts', array(
            'status'       => 'submitted',
            'submitted_at' => current_time( 'mysql' ),
        ), array( 'id' => $attempt->id ) );
        return self::recalculate( $attempt->id, $settings );
    }

    /** Recompute score, percent, pass and the "needs review" flag from the responses. */
    public static function recalculate( $attempt_id, array $settings = null ) {
        global $wpdb;
        $attempt = self::by_id( $attempt_id );
        if ( ! $attempt ) return null;
        if ( $settings === null ) $settings = A11yQuiz_Settings::get( $attempt->quiz_id );

        $ids  = self::question_ids( $attempt );
        $qs   = self::load_questions( $ids );
        $resp = self::responses_for( $attempt_id );

        $max = 0; $score = 0; $review = 0;
        foreach ( $ids as $id ) {
            if ( ! isset( $qs[ $id ] ) ) continue;
            $type = $qs[ $id ]->question_type ?: 'multiple_choice';
            if ( $type === 'poll' ) continue; // polls have no right answer, so they carry no points
            $max += (int) $qs[ $id ]->points;
            if ( isset( $resp[ $id ] ) ) {
                $score += (int) $resp[ $id ]->points_awarded;
                if ( $resp[ $id ]->needs_review && ! $resp[ $id ]->overridden ) $review = 1;
            }
        }
        $percent = $max > 0 ? (int) round( $score / $max * 100 ) : 0;
        $wpdb->update( $wpdb->prefix . 'a11yquiz_attempts', array(
            'score'        => $score,
            'max_score'    => $max,
            'percent'      => min( 100, $percent ),
            'passed'       => $percent >= (int) $settings['pass_mark'] ? 1 : 0,
            'needs_review' => $review,
        ), array( 'id' => $attempt_id ) );
        return self::by_id( $attempt_id );
    }

    // ------------------------------------------------------------------ feedback & results

    private static function describe_answer( $q, $type, $stored ) {
        if ( ! is_array( $stored ) ) return '';
        $opts = SOC_Question_Types::uses_options( $type ) ? self::options_of( $q, $type ) : array();
        if ( isset( $stored['choice'] ) )  return isset( $opts[ $stored['choice'] ] ) ? strtoupper( $stored['choice'] ) . '. ' . $opts[ $stored['choice'] ] : '';
        if ( isset( $stored['choices'] ) ) {
            $bits = array();
            foreach ( $stored['choices'] as $c ) if ( isset( $opts[ $c ] ) ) $bits[] = strtoupper( $c ) . '. ' . $opts[ $c ];
            return implode( '; ', $bits );
        }
        if ( isset( $stored['value'] ) ) return (string) $stored['value'];
        if ( isset( $stored['text'] ) )  return (string) $stored['text'];
        return '';
    }

    private static function describe_correct( $q, $type ) {
        $meta = $q->question_meta ? json_decode( $q->question_meta, true ) : array();
        if ( ! is_array( $meta ) ) $meta = array();
        $opts = SOC_Question_Types::uses_options( $type ) ? self::options_of( $q, $type ) : array();
        switch ( $type ) {
            case 'multiple_choice':
            case 'true_false':
                $c = $q->correct_option;
                return isset( $opts[ $c ] ) ? strtoupper( $c ) . '. ' . $opts[ $c ] : '';
            case 'multi_select':
                $bits = array();
                foreach ( (array) ( $meta['correct_options'] ?? array() ) as $c ) if ( isset( $opts[ $c ] ) ) $bits[] = strtoupper( $c ) . '. ' . $opts[ $c ];
                return implode( '; ', $bits );
            case 'slider':
                $s = (string) ( $meta['correct'] ?? '' );
                $tol = isset( $meta['tolerance'] ) && (float) $meta['tolerance'] > 0 ? ' (half points within ' . (float) $meta['tolerance'] . ')' : '';
                return $s . $tol;
            case 'short_answer':
            case 'long_answer':
                $bits = array_filter( array_merge( array( $meta['correct_text'] ?? '' ), (array) ( $meta['alt_answers'] ?? array() ) ) );
                return implode( ' / ', $bits );
        }
        return '';
    }

    public static function question_feedback( $q, $resp ) {
        $type = $q->question_type ?: 'multiple_choice';
        $poll = $type === 'poll';
        return array(
            'question_id' => (int) $q->id,
            'is_correct'  => $poll ? null : (bool) $resp->is_correct,
            'partial'     => ! $poll && ! $resp->is_correct && (int) $resp->points_awarded > 0,
            'pending'     => (bool) $resp->needs_review && ! $resp->overridden,
            'points'      => (int) $resp->points_awarded,
            'max_points'  => $poll ? 0 : (int) $q->points,
            'your_answer' => self::describe_answer( $q, $type, json_decode( (string) $resp->answer, true ) ),
            'correct'     => $poll ? '' : self::describe_correct( $q, $type ),
            'explanation' => ! empty( $q->has_explanation ) ? $q->explanation : '',
        );
    }

    /**
     * Results for the taker. Per-question detail is included only when the quiz
     * is set to show feedback.
     */
    public static function results( $attempt, array $settings ) {
        $out = array(
            'status'       => $attempt->status,
            'score'        => (int) $attempt->score,
            'max_score'    => (int) $attempt->max_score,
            'percent'      => (int) $attempt->percent,
            'passed'       => (bool) $attempt->passed,
            'pass_mark'    => (int) $settings['pass_mark'],
            'needs_review' => (bool) $attempt->needs_review,
            'questions'    => null,
        );
        if ( $settings['feedback'] === 'never' ) return $out;

        $ids  = self::question_ids( $attempt );
        $qs   = self::load_questions( $ids );
        $resp = self::responses_for( $attempt->id );
        $list = array();
        foreach ( $ids as $id ) {
            if ( ! isset( $qs[ $id ] ) ) continue;
            $q = $qs[ $id ];
            if ( isset( $resp[ $id ] ) ) {
                $fb = self::question_feedback( $q, $resp[ $id ] );
            } else {
                $type = $q->question_type ?: 'multiple_choice';
                $fb = array(
                    'question_id' => (int) $q->id, 'is_correct' => false, 'partial' => false, 'pending' => false,
                    'points' => 0, 'max_points' => $type === 'poll' ? 0 : (int) $q->points,
                    'your_answer' => '', 'correct' => $type === 'poll' ? '' : self::describe_correct( $q, $type ),
                    'explanation' => ! empty( $q->has_explanation ) ? $q->explanation : '',
                );
            }
            $fb['text'] = $q->question_text;
            $list[] = $fb;
        }
        $out['questions'] = $list;
        return $out;
    }
}
