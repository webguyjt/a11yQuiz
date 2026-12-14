<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Library_Admin
 *
 * The Question Pool, Quizzes, Content Pages and Categories screens.
 * A product calls add_pages() from its own admin_menu callback, so the screens
 * sit inside that product's menu, in the order the product chooses.
 * Page slugs are "<prefix>-questions" etc., so two products never collide.
 */
class SOC_Library_Admin {

    const PAGES = array(
        'questions'  => array( 'Question Pool',  'page_questions' ),
        'quizzes'    => array( 'Quizzes',        'page_quizzes' ),
        'content'    => array( 'Content Pages',  'page_content' ),
        'categories' => array( 'Categories',     'page_categories' ),
    );

    public static function init() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
    }

    /**
     * Register one library screen under a product's menu.
     *
     * @param string $parent_slug The product's top-level menu slug.
     * @param string $prefix      The product's slug prefix, e.g. "a11ytrivia".
     * @param string $page        One of questions, quizzes, content, categories.
     */
    public static function add_page( $parent_slug, $prefix, $page ) {
        if ( ! isset( self::PAGES[ $page ] ) ) return;
        list( $title, $method ) = self::PAGES[ $page ];
        add_submenu_page( $parent_slug, $title, $title, 'manage_options', $prefix . '-' . $page, array( __CLASS__, $method ) );
    }

    public static function enqueue_assets( $hook ) {
        if ( ! preg_match( '/_page_[a-z0-9_-]+?-(questions|categories|quizzes|content)$/', $hook, $m ) ) return;
        $page = $m[1];

        wp_enqueue_style(  'soc-hub-admin', SOC_HUB_URL . 'assets/css/admin.css', array(), SOC_HUB_VERSION );
        wp_enqueue_script( 'soc-hub-admin', SOC_HUB_URL . 'assets/js/library-admin.js', array(), SOC_HUB_VERSION, true );

        if ( $page === 'content' ) {
            wp_enqueue_editor();
            wp_enqueue_media();
        }

        wp_localize_script( 'soc-hub-admin', 'SOCHub', array(
            'api'          => rest_url( 'soc/v1' ),
            'nonce'        => wp_create_nonce( 'wp_rest' ),
            'current_page' => $page,
            'ajaxurl'      => admin_url( 'admin-ajax.php' ),
        ) );
    }

    private static function page_header( $title ) {
        echo '<div class="wrap trivia-wrap">';
        echo '<h1>' . esc_html( $title ) . '</h1>';
        echo '<div id="trivia-notice" class="trivia-host-notice" role="status" aria-live="polite"></div>';
    }

    private static function page_footer() {
        echo '</div>';
    }

    public static function page_questions() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.' );
        self::page_header( 'Question Pool' );
        ?>
        <div class="trivia-host-cols">

            <!-- Left: Question list + import -->
            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header">
                        <h2>Question bank</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <div class="trivia-bank-toolbar" style="flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem;">
                            <select id="trivia-q-tag-filter" aria-label="Filter by tag">
                                <option value="">All tags</option>
                            </select>
                            <select id="trivia-q-diff-filter" aria-label="Filter by difficulty">
                                <option value="">All difficulties</option>
                                <option value="very_easy">Very Easy</option>
                                <option value="easy">Easy</option>
                                <option value="medium">Medium</option>
                                <option value="hard">Hard</option>
                                <option value="very_hard">Very Hard</option>
                            </select>
                            <select id="trivia-q-cat-filter" aria-label="Filter by category">
                                <option value="">All categories</option>
                            </select>
                        </div>
                        <div id="trivia-q-list" class="trivia-roster-wrap">
                            <p class="trivia-host-empty">Loading…</p>
                        </div>
                    </div>
                </div>

                <!-- Import panel -->
                <div class="trivia-host-panel" style="margin-top:1.5rem;">
                    <div class="trivia-host-panel__header">
                        <h2>Import questions</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <p class="description">Upload a <strong>.csv</strong> or <strong>.xlsx</strong> file. First row must be a header row.</p>
                        <p class="description" style="margin-bottom:.75rem;">Expected columns: <code>question, option_a, option_b, option_c, option_d, correct, points, timer, difficulty, category, tags, explanation</code><br>
                        Only <em>question</em>, <em>option_a</em>, <em>option_b</em>, and <em>correct</em> are required.</p>
                        <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;margin-bottom:.75rem;">
                            <input type="file" id="trivia-import-file" accept=".csv,.xlsx" style="flex:1;">
                            <button type="button" id="trivia-import-preview-btn" class="button">Preview</button>
                        </div>
                        <div id="trivia-import-preview" style="display:none;">
                            <div class="trivia-roster-wrap" style="max-height:280px;">
                                <table class="widefat striped" id="trivia-import-table">
                                    <thead><tr><th>#</th><th>Question</th><th>A</th><th>B</th><th>Correct</th><th>Pts</th><th>Difficulty</th><th>Category</th><th>Status</th></tr></thead>
                                    <tbody id="trivia-import-tbody"></tbody>
                                </table>
                            </div>
                            <div style="margin-top:.75rem;display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;">
                                <button type="button" id="trivia-import-commit-btn" class="button button-primary">Import valid rows</button>
                                <span id="trivia-import-summary" class="description"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Question form -->
            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header">
                        <h2 id="trivia-q-form-title">Add question</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <?php self::render_question_form(); ?>
                    </div>
                </div>
            </div>

        </div>
        <?php
        self::page_footer();
    }

    public static function page_categories() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.' );
        self::page_header( 'Categories' );
        ?>
        <div class="trivia-host-cols">

            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header"><h2>Categories</h2></div>
                    <div class="trivia-host-panel__body">
                        <div id="trivia-cat-list"><p class="trivia-host-empty">Loading…</p></div>
                    </div>
                </div>
            </div>

            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header">
                        <h2 id="trivia-cat-form-title">New category</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <form id="trivia-cat-form" novalidate>
                            <input type="hidden" id="trivia-cat-id" value="">
                            <div class="trivia-host-field">
                                <label for="trivia-cat-name">Name <span aria-hidden="true">*</span></label>
                                <input type="text" id="trivia-cat-name" class="large-text" required>
                            </div>
                            <div class="trivia-host-field">
                                <label for="trivia-cat-desc">Description</label>
                                <textarea id="trivia-cat-desc" rows="2" class="large-text"></textarea>
                            </div>
                            <div class="trivia-form-actions">
                                <button type="submit" id="trivia-cat-save-btn" class="button button-primary">Save category</button>
                                <button type="button" id="trivia-cat-cancel-btn" class="button" style="display:none">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        </div>
        <?php
        self::page_footer();
    }

    public static function page_quizzes() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.' );
        self::page_header( 'Quizzes' );
        ?>
        <div class="trivia-host-cols">

            <!-- Left: Quiz list + question assignment -->
            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header"><h2>Quizzes</h2></div>
                    <div class="trivia-host-panel__body">
                        <div id="trivia-quiz-list"><p class="trivia-host-empty">Loading…</p></div>
                    </div>
                </div>

                <!-- Selected quiz questions -->
                <div class="trivia-host-panel" id="trivia-quiz-questions-panel" style="margin-top:1.5rem;display:none;">
                    <div class="trivia-host-panel__header">
                        <h2>Questions in: <span id="trivia-quiz-name">—</span></h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <p class="description">Use the arrows to reorder. Questions are shown in this order during the game.</p>
                        <div id="trivia-quiz-q-list"><p class="trivia-host-empty">No questions assigned yet.</p></div>
                    </div>
                </div>
            </div>

            <!-- Right: Quiz form + add questions -->
            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header">
                        <h2 id="trivia-quiz-form-title">Create quiz</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <form id="trivia-quiz-form" novalidate>
                            <input type="hidden" id="trivia-quiz-id" value="">
                            <div class="trivia-host-field">
                                <label for="trivia-quiz-title">Quiz title <span aria-hidden="true">*</span></label>
                                <input type="text" id="trivia-quiz-title" class="regular-text" required>
                            </div>
                            <div class="trivia-host-field">
                                <label for="trivia-quiz-desc">Description</label>
                                <textarea id="trivia-quiz-desc" rows="2" class="large-text"></textarea>
                            </div>
                            <div class="trivia-form-actions">
                                <button type="submit" id="trivia-quiz-save-btn" class="button button-primary">Save quiz</button>
                                <button type="button" id="trivia-quiz-cancel-btn" class="button" style="display:none">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Add questions to selected quiz -->
                <div class="trivia-host-panel" id="trivia-add-q-panel" style="margin-top:1.5rem;display:none;">
                    <div class="trivia-host-panel__header">
                        <h2>Add questions to quiz</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <div class="trivia-bank-toolbar">
                            <label for="trivia-add-q-filter" class="screen-reader-text">Filter by tag</label>
                            <select id="trivia-add-q-filter"><option value="">All tags</option></select>
                            <input type="search" id="trivia-add-q-search" placeholder="Search…" style="flex:1;">
                        </div>
                        <div id="trivia-add-q-list" class="trivia-roster-wrap" style="max-height:320px;">
                            <p class="trivia-host-empty">Loading…</p>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <?php
        self::page_footer();
    }

    public static function page_content() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Access denied.' );
        self::page_header( 'Content Pages' );
        ?>
        <div class="trivia-host-cols">

            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header"><h2>Content pages</h2></div>
                    <div class="trivia-host-panel__body">
                        <div id="trivia-content-list"><p class="trivia-host-empty">Loading…</p></div>
                    </div>
                </div>
            </div>

            <div>
                <div class="trivia-host-panel">
                    <div class="trivia-host-panel__header">
                        <h2 id="trivia-content-form-title">New content page</h2>
                    </div>
                    <div class="trivia-host-panel__body">
                        <form id="trivia-content-form" novalidate>
                            <input type="hidden" id="trivia-content-id" value="">
                            <div class="trivia-host-field">
                                <label for="trivia-content-title">Title <span aria-hidden="true">*</span></label>
                                <input type="text" id="trivia-content-title" class="large-text" required>
                            </div>
                            <div class="trivia-host-field">
                                <label for="trivia-content-body">Content</label>
                                <?php
                                // WP visual editor
                                wp_editor( '', 'trivia-content-body', array(
                                    'textarea_name' => 'soc_content_body',
                                    'textarea_rows' => 10,
                                    'media_buttons' => true,
                                    'teeny'         => false,
                                ) );
                                ?>
                            </div>
                            <div class="trivia-form-actions">
                                <button type="submit" id="trivia-content-save-btn" class="button button-primary">Save page</button>
                                <button type="button" id="trivia-content-cancel-btn" class="button" style="display:none">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        </div>
        <?php
        self::page_footer();
    }

    private static function render_question_form() {
        ?>
        <form id="trivia-q-form" novalidate>
            <input type="hidden" id="trivia-q-id" value="">
            <div class="trivia-q-grid">

                <div class="trivia-host-field trivia-host-field--full">
                    <label for="trivia-q-type">Question type</label>
                    <select id="trivia-q-type" class="regular-text">
                        <option value="multiple_choice">Multiple Choice</option>
                        <option value="true_false">True / False</option>
                        <option value="multi_select">Multi-Select (choose all that apply)</option>
                        <option value="short_answer">Short Answer</option>
                        <option value="long_answer">Long Answer</option>
                        <option value="slider">Slider (numeric guess)</option>
                        <option value="poll">Poll (no correct answer)</option>
                    </select>
                </div>

                <div class="trivia-host-field trivia-host-field--full">
                    <label for="trivia-q-text">Question <span aria-hidden="true">*</span></label>
                    <textarea id="trivia-q-text" rows="3" class="large-text" required aria-required="true"></textarea>
                    <span id="trivia-q-text-error" class="trivia-host-error" role="alert"></span>
                </div>

                <div class="trivia-host-field trivia-host-field--full">
                    <p style="font-weight:600;font-size:.875rem;margin:0 0 .5rem;">
                        Options <span class="description">(A &amp; B required; C &amp; D optional)</span>
                    </p>
                    <div class="trivia-options-grid">
                        <?php foreach ( array( 'a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D' ) as $k => $l ) : ?>
                        <div class="trivia-host-field">
                            <label for="trivia-q-<?php echo esc_attr( $k ); ?>"
                                   id="trivia-q-<?php echo esc_attr( $k ); ?>-label">
                                Option <?php echo esc_html( $l ); ?>
                                <?php if ( in_array( $k, array( 'a', 'b' ), true ) ) echo '<span aria-hidden="true">*</span>'; ?>
                            </label>
                            <input type="text" id="trivia-q-<?php echo esc_attr( $k ); ?>"
                                   class="regular-text"
                                   <?php if ( in_array( $k, array( 'a', 'b' ), true ) ) echo 'required aria-required="true"'; ?>>
                            <span id="trivia-q-<?php echo esc_attr( $k ); ?>-error" class="trivia-host-error" role="alert"></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Correct answer — hidden for text/slider/poll types -->
                <div class="trivia-host-field" id="trivia-q-correct-wrap">
                    <label for="trivia-q-correct">Correct answer</label>
                    <select id="trivia-q-correct" class="regular-text">
                        <option value="a">A</option><option value="b">B</option>
                        <option value="c">C</option><option value="d">D</option>
                    </select>
                </div>

                <!-- Multi-select: checkboxes for correct options -->
                <div class="trivia-host-field trivia-host-field--full" id="trivia-q-multiselect-wrap" style="display:none;">
                    <label>Correct options <span class="description">(check all that apply)</span></label>
                    <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:.35rem;">
                        <?php foreach ( array('a','b','c','d') as $l ) : ?>
                        <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
                            <input type="checkbox" id="trivia-q-correct-<?php echo $l; ?>" value="<?php echo $l; ?>">
                            <span>Option <?php echo strtoupper($l); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="trivia-host-field" style="margin-top:.75rem;">
                        <label for="trivia-q-multi-scoring">Partial scoring</label>
                        <select id="trivia-q-multi-scoring" class="regular-text">
                            <option value="all_or_nothing">All or nothing — full points only if all correct</option>
                            <option value="per_option">Per option — points per correct, minus per wrong</option>
                            <option value="partial">Partial — proportional points minus deductions</option>
                        </select>
                    </div>
                </div>

                <!-- Short/Long answer: correct text for auto-match -->
                <div class="trivia-host-field trivia-host-field--full" id="trivia-q-text-answer-wrap" style="display:none;">
                    <label for="trivia-q-correct-text">Correct answer text <span class="description">(optional — used for auto-matching)</span></label>
                    <input type="text" id="trivia-q-correct-text" class="large-text" placeholder="Leave blank for manual review only">
                    <label style="display:flex;align-items:center;gap:.5rem;margin-top:.4rem;cursor:pointer;">
                        <input type="checkbox" id="trivia-q-case-sensitive">
                        <span>Case-sensitive matching</span>
                    </label>
                </div>

                <!-- Slider fields -->
                <div class="trivia-host-field trivia-host-field--full" id="trivia-q-slider-wrap" style="display:none;">
                    <div style="display:grid;grid-template-columns:repeat(5,1fr);gap:.75rem;">
                        <div class="trivia-host-field">
                            <label for="trivia-q-slider-min">Min</label>
                            <input type="number" id="trivia-q-slider-min" value="0" class="small-text">
                        </div>
                        <div class="trivia-host-field">
                            <label for="trivia-q-slider-max">Max</label>
                            <input type="number" id="trivia-q-slider-max" value="100" class="small-text">
                        </div>
                        <div class="trivia-host-field">
                            <label for="trivia-q-slider-step">Step</label>
                            <input type="number" id="trivia-q-slider-step" value="1" min="0.01" class="small-text">
                        </div>
                        <div class="trivia-host-field">
                            <label for="trivia-q-slider-correct">Correct value</label>
                            <input type="number" id="trivia-q-slider-correct" value="50" class="small-text">
                        </div>
                        <div class="trivia-host-field">
                            <label for="trivia-q-slider-tolerance">Tolerance <span class="description">(±)</span></label>
                            <input type="number" id="trivia-q-slider-tolerance" value="5" min="0" class="small-text">
                        </div>
                    </div>
                    <p class="description">Exact match = full points. Within tolerance = half points. Outside = zero.</p>
                </div>

                <!-- Poll chart type -->
                <div class="trivia-host-field" id="trivia-q-poll-wrap" style="display:none;">
                    <label for="trivia-q-poll-chart">Results chart type</label>
                    <select id="trivia-q-poll-chart" class="regular-text">
                        <option value="bar">Bar chart</option>
                        <option value="pie">Pie chart</option>
                    </select>
                    <p class="description">Percentage text is always shown regardless of chart selection.</p>
                </div>

                <div class="trivia-host-field">
                    <label for="trivia-q-points">Points</label>
                    <input type="number" id="trivia-q-points" value="10" min="1" max="9999" class="small-text">
                </div>

                <div class="trivia-host-field">
                    <label for="trivia-q-timer">Timer (seconds)</label>
                    <input type="number" id="trivia-q-timer" value="30" min="5" max="300" class="small-text">
                </div>

                <div class="trivia-host-field">
                    <label for="trivia-q-difficulty">Difficulty <span class="description">(optional)</span></label>
                    <select id="trivia-q-difficulty" class="regular-text">
                        <option value="">— not set —</option>
                        <option value="very_easy">Very Easy</option>
                        <option value="easy">Easy</option>
                        <option value="medium">Medium</option>
                        <option value="hard">Hard</option>
                        <option value="very_hard">Very Hard</option>
                    </select>
                </div>

                <div class="trivia-host-field">
                    <label for="trivia-q-category">Topic / Category <span class="description">(optional)</span></label>
                    <select id="trivia-q-category" class="regular-text">
                        <option value="">— none —</option>
                    </select>
                </div>

                <div class="trivia-host-field">
                    <label for="trivia-q-tags">Tags <span class="description">(comma-separated)</span></label>
                    <input type="text" id="trivia-q-tags" class="regular-text" placeholder="history, easy, tiebreaker">
                </div>

                <!-- Explanation toggle -->
                <div class="trivia-host-field trivia-host-field--full">
                    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
                        <input type="checkbox" id="trivia-q-has-explanation" value="1">
                        <span>Include an explanation screen after this question's answer is revealed</span>
                    </label>
                </div>

                <div class="trivia-host-field trivia-host-field--full" id="trivia-q-explanation-wrap" style="display:none;">
                    <label for="trivia-q-explanation">Explanation</label>
                    <textarea id="trivia-q-explanation" rows="3" class="large-text"></textarea>
                </div>

            </div>

            <div class="trivia-form-actions">
                <button type="submit" id="trivia-q-save-btn" class="button button-primary">Save question</button>
                <button type="button" id="trivia-q-cancel-btn" class="button" style="display:none">Cancel edit</button>
            </div>
        </form>
        <?php
    }
}
