<?php
defined( 'ABSPATH' ) || exit;

/**
 * [a11yquiz id="12"] — puts one quiz on a page.
 */
class A11yQuiz_Frontend {

    public static function init() {
        add_shortcode( 'a11yquiz', array( __CLASS__, 'shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
    }

    public static function maybe_enqueue() {
        global $post;
        if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'a11yquiz' ) ) {
            self::enqueue();
        }
    }

    public static function enqueue() {
        wp_enqueue_style(  'a11yquiz', A11YQUIZ_URL . 'assets/css/quiz.css', array(), A11YQUIZ_VERSION );
        wp_enqueue_script( 'a11yquiz', A11YQUIZ_URL . 'assets/js/quiz.js',   array(), A11YQUIZ_VERSION, true );
    }

    public static function shortcode( $atts ) {
        $atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'a11yquiz' );
        $quiz_id = absint( $atts['id'] );
        if ( ! $quiz_id ) {
            return current_user_can( 'manage_options' )
                ? '<p>a11yQuiz: add the quiz number, like [a11yquiz id="12"].</p>'
                : '';
        }
        self::enqueue();

        $page_url = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );

        return '<div id="a11yquiz-app" class="aq"' .
               ' data-quiz-id="' . $quiz_id . '"' .
               ' data-api="' . esc_url( rest_url( 'a11yquiz/v1' ) ) . '"' .
               ' data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"' .
               ' data-login-url="' . esc_url( wp_login_url( $page_url ) ) . '">' .
               '<noscript><p>JavaScript is required to take this quiz. Please turn it on in your browser settings.</p></noscript>' .
               '</div>';
    }
}
