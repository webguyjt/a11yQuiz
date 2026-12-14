<?php
defined( 'ABSPATH' ) || exit;

/**
 * A11yQuiz_Guide — Setup Guide and Shortcodes reference pages. Static content.
 */
class A11yQuiz_Guide {

    public static function page_setup_guide() {
        $admin = admin_url( 'admin.php' );
        $steps = array(
            array( 'Create categories (optional)',
                'Open <a href="' . esc_url( $admin . '?page=a11yquiz-categories' ) . '">Categories</a> and add the topics you use. They make the Question Pool easier to filter.' ),
            array( 'Add questions to the Question Pool',
                'Open <a href="' . esc_url( $admin . '?page=a11yquiz-questions' ) . '">Question Pool</a> and add questions. Types are multiple choice, true/false, multi-select, short answer, long answer, slider and poll. Set the correct answer and points. An explanation is optional and is shown when the quiz is set to show answers.' ),
            array( 'Build the quiz',
                'In <a href="' . esc_url( $admin . '?page=a11yquiz-quizzes' ) . '">Quizzes</a>, create a quiz and add its questions. Note the quiz number shown in the list.' ),
            array( 'Choose its settings',
                'Open <a href="' . esc_url( $admin . '?page=a11yquiz-settings' ) . '">Quiz Settings</a> and pick who can take it (anyone with a name and email, or logged-in users only), how many attempts, the pass mark, when answers are shown, and whether it runs one question at a time or all on one page.' ),
            array( 'Put it on a page',
                'Create a normal WordPress page and add <code>[a11yquiz id="12"]</code>, replacing 12 with your quiz number. See <a href="' . esc_url( $admin . '?page=a11yquiz-shortcodes' ) . '">Shortcodes</a>.' ),
            array( 'Try it yourself',
                'Open the page and take the quiz. Check the result shows up in <a href="' . esc_url( $admin . '?page=a11yquiz-results' ) . '">Results</a>. You can delete your test attempt there.' ),
            array( 'Mark written answers',
                'Short and long answers that do not match exactly are held for a person to mark. In Results, open the attempt and set the points for each one. The score updates straight away.' ),
        );
        ?>
        <div class="wrap a11yquiz-guide">
            <h1>Setup Guide</h1>
            <p class="a11yquiz-guide__lead">Seven steps from an empty plugin to a quiz people can take. Step 1 is optional.</p>
            <ol class="a11yquiz-guide__steps">
                <?php foreach ( $steps as $i => $step ) : ?>
                    <li class="a11yquiz-guide__step" id="step-<?php echo (int) ( $i + 1 ); ?>">
                        <h2 class="a11yquiz-guide__step-title"><?php echo esc_html( $step[0] ); ?></h2>
                        <p><?php echo wp_kses( $step[1], array( 'a' => array( 'href' => array() ), 'code' => array(), 'strong' => array() ) ); ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
        <?php
    }

    public static function page_shortcodes() {
        $rows = array(
            array( 'Quiz', '[a11yquiz id="12"]', 'Puts one quiz on a page. Replace 12 with the quiz number from the Quizzes list. Each quiz uses its own settings.' ),
        );
        ?>
        <div class="wrap a11yquiz-guide">
            <h1>Shortcodes</h1>
            <p class="a11yquiz-guide__lead">Paste the shortcode into any page or post. Use the copy button to avoid typos.</p>
            <p id="a11yquiz-copy-status" class="screen-reader-text" role="status" aria-live="polite"></p>
            <table class="widefat striped a11yquiz-guide__table">
                <caption class="screen-reader-text">Available shortcodes</caption>
                <thead><tr><th scope="col">Used for</th><th scope="col">Shortcode</th><th scope="col">What it does</th><th scope="col">Copy</th></tr></thead>
                <tbody>
                <?php foreach ( $rows as $r ) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html( $r[0] ); ?></th>
                        <td><code><?php echo esc_html( $r[1] ); ?></code></td>
                        <td><?php echo esc_html( $r[2] ); ?></td>
                        <td><button type="button" class="button a11yquiz-copy" data-copy="<?php echo esc_attr( $r[1] ); ?>" aria-label="<?php echo esc_attr( 'Copy ' . $r[0] . ' shortcode' ); ?>">Copy</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
