<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Question_Types
 * Constants, labels, and meta validation for all question types.
 */
class SOC_Question_Types {

    const MULTIPLE_CHOICE = 'multiple_choice';
    const TRUE_FALSE      = 'true_false';
    const MULTI_SELECT    = 'multi_select';
    const SHORT_ANSWER    = 'short_answer';
    const LONG_ANSWER     = 'long_answer';
    const SLIDER          = 'slider';
    const POLL            = 'poll';

    public static function all() {
        return array(
            self::MULTIPLE_CHOICE => 'Multiple Choice',
            self::TRUE_FALSE      => 'True / False',
            self::MULTI_SELECT    => 'Multi-Select (choose all that apply)',
            self::SHORT_ANSWER    => 'Short Answer',
            self::LONG_ANSWER     => 'Long Answer',
            self::SLIDER          => 'Slider (numeric guess)',
            self::POLL            => 'Poll (no correct answer)',
        );
    }

    public static function is_valid( $type ) {
        return array_key_exists( $type, self::all() );
    }

    /** Types that use A/B/C/D option fields */
    public static function uses_options( $type ) {
        return in_array( $type, array(
            self::MULTIPLE_CHOICE,
            self::TRUE_FALSE,
            self::MULTI_SELECT,
            self::POLL,
        ), true );
    }

    /** Types that require manual host review before advancing */
    public static function needs_review( $type ) {
        return in_array( $type, array(
            self::SHORT_ANSWER,
            self::LONG_ANSWER,
        ), true );
    }

    /** Types that have no correct answer */
    public static function is_poll( $type ) {
        return $type === self::POLL;
    }

    /** Types that use free-text answer_text column */
    public static function uses_text_answer( $type ) {
        return in_array( $type, array(
            self::SHORT_ANSWER,
            self::LONG_ANSWER,
            self::SLIDER,
        ), true );
    }

    /**
     * Sanitise and build question_meta for a given type.
     * Returns JSON string or null.
     */
    public static function build_meta( $type, array $data ) {
        switch ( $type ) {
            case self::SLIDER:
                return wp_json_encode( array(
                    'min'       => (float) ( $data['slider_min']       ?? 0 ),
                    'max'       => (float) ( $data['slider_max']       ?? 100 ),
                    'step'      => (float) ( $data['slider_step']      ?? 1 ),
                    'correct'   => (float) ( $data['slider_correct']   ?? 50 ),
                    'tolerance' => (float) ( $data['slider_tolerance'] ?? 5 ),
                ) );

            case self::MULTI_SELECT:
                $correct = array();
                foreach ( array( 'a', 'b', 'c', 'd' ) as $l ) {
                    if ( ! empty( $data[ 'correct_' . $l ] ) ) {
                        $correct[] = $l;
                    }
                }
                return wp_json_encode( array(
                    'correct_options' => $correct,
                    'scoring'         => sanitize_text_field( $data['multi_scoring'] ?? 'all_or_nothing' ),
                ) );

            case self::SHORT_ANSWER:
            case self::LONG_ANSWER:
                return wp_json_encode( array(
                    'correct_text' => sanitize_text_field( $data['correct_text'] ?? '' ),
                    'case_sensitive' => ! empty( $data['case_sensitive'] ),
                ) );

            case self::POLL:
                return wp_json_encode( array(
                    'chart_type' => in_array( $data['poll_chart'] ?? 'bar', array( 'bar', 'pie' ), true )
                        ? $data['poll_chart'] : 'bar',
                ) );

            case self::TRUE_FALSE:
                // correct_option 'a' = True, 'b' = False — stored in main column
                return null;

            default:
                return null;
        }
    }

    /**
     * Calculate points for a submitted answer.
     *
     * @param object $question  Full question row including question_meta.
     * @param string $choice    The choice letter (a/b/c/d) or null for text types.
     * @param string $text      The answer text for text/slider types.
     * @param array  $choices   Array of chosen letters for multi_select.
     * @return array { is_correct, points_awarded, is_partial }
     */
    public static function score( $question, $choice = null, $text = null, $choices = array() ) {
        $points   = (int) $question->points;
        $type     = $question->question_type ?? self::MULTIPLE_CHOICE;
        $meta     = $question->question_meta ? json_decode( $question->question_meta, true ) : array();

        switch ( $type ) {

            case self::MULTIPLE_CHOICE:
            case self::TRUE_FALSE:
                $correct = ( $choice === $question->correct_option ) ? 1 : 0;
                return array( 'is_correct' => $correct, 'points_awarded' => $correct ? $points : 0, 'is_partial' => false );

            case self::MULTI_SELECT:
                $correct_opts = $meta['correct_options'] ?? array();
                $scoring      = $meta['scoring'] ?? 'all_or_nothing';
                $chosen       = is_array( $choices ) ? $choices : array();

                $correct_chosen = array_intersect( $chosen, $correct_opts );
                $wrong_chosen   = array_diff( $chosen, $correct_opts );
                $all_correct    = ( count( $correct_chosen ) === count( $correct_opts ) && count( $wrong_chosen ) === 0 );

                if ( $scoring === 'all_or_nothing' ) {
                    return array( 'is_correct' => $all_correct ? 1 : 0, 'points_awarded' => $all_correct ? $points : 0, 'is_partial' => false );
                }
                if ( $scoring === 'per_option' ) {
                    $per   = $correct_opts ? round( $points / count( $correct_opts ) ) : 0;
                    $total = max( 0, ( count( $correct_chosen ) * $per ) - ( count( $wrong_chosen ) * $per ) );
                    return array( 'is_correct' => $all_correct ? 1 : 0, 'points_awarded' => $total, 'is_partial' => ( $total > 0 && ! $all_correct ) );
                }
                // partial
                $ratio = count( $correct_opts ) > 0 ? count( $correct_chosen ) / count( $correct_opts ) : 0;
                $deduction = count( $wrong_chosen ) * ( $points / max( 1, count( $correct_opts ) ) );
                $earned = max( 0, round( $points * $ratio - $deduction ) );
                return array( 'is_correct' => $all_correct ? 1 : 0, 'points_awarded' => $earned, 'is_partial' => ( $earned > 0 && ! $all_correct ) );

            case self::SHORT_ANSWER:
            case self::LONG_ANSWER:
                // Auto-match
                $correct_text   = $meta['correct_text'] ?? '';
                $case_sensitive = $meta['case_sensitive'] ?? false;
                if ( $correct_text ) {
                    $a = $case_sensitive ? trim( $text ) : strtolower( trim( $text ) );
                    $b = $case_sensitive ? trim( $correct_text ) : strtolower( trim( $correct_text ) );
                    $matched = ( $a === $b );
                    return array( 'is_correct' => $matched ? 1 : 0, 'points_awarded' => $matched ? $points : 0, 'is_partial' => false, 'needs_review' => true );
                }
                // No correct text set — always needs manual review
                return array( 'is_correct' => 0, 'points_awarded' => 0, 'is_partial' => false, 'needs_review' => true );

            case self::SLIDER:
                $correct   = (float) ( $meta['correct']   ?? 0 );
                $tolerance = (float) ( $meta['tolerance'] ?? 0 );
                $submitted = (float) $text;
                $diff      = abs( $submitted - $correct );
                if ( $diff === 0.0 ) {
                    return array( 'is_correct' => 1, 'points_awarded' => $points, 'is_partial' => false );
                }
                if ( $tolerance > 0 && $diff <= $tolerance ) {
                    return array( 'is_correct' => 0, 'points_awarded' => (int) round( $points / 2 ), 'is_partial' => true );
                }
                return array( 'is_correct' => 0, 'points_awarded' => 0, 'is_partial' => false );

            case self::POLL:
                // No scoring
                return array( 'is_correct' => 0, 'points_awarded' => 0, 'is_partial' => false );

            default:
                return array( 'is_correct' => 0, 'points_awarded' => 0, 'is_partial' => false );
        }
    }

}
