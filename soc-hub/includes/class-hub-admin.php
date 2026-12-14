<?php
defined( 'ABSPATH' ) || exit;

/**
 * SOC_Hub_Admin — the top-level "SOC Hub" screen that lists every SOC plugin.
 *
 * CATALOG is the list of plugins that belong here. A plugin shows as Installed
 * when it has registered itself with SOC_Hub::register_product().
 */
class SOC_Hub_Admin {

    const SLUG = 'soc-hub';

    const CATALOG = array(
        'a11yquiz' => array(
            'name'        => 'a11yQuiz',
            'description' => 'Self-paced quizzes and tests with saved progress, pass marks, attempts and results.',
            'admin_page'  => 'a11yquiz-quizzes',
            'url'         => 'https://github.com/webguyjt/a11yQuiz/releases',
        ),
        'a11ytrivia' => array(
            'name'        => 'a11yTrivia',
            'description' => 'Accessible, real-time trivia hosted live, with a host dashboard, presenter view and audience screen.',
            'admin_page'  => 'a11ytrivia-dashboard',
            'url'         => 'https://github.com/webguyjt/a11yTrivia/releases',
        ),
    );

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
    }

    public static function add_menu() {
        add_menu_page( 'SOC Hub', 'SOC Hub', 'manage_options', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-screenoptions', 29 );
    }

    public static function enqueue( $hook ) {
        if ( $hook !== 'toplevel_page_' . self::SLUG ) return;
        wp_enqueue_style( 'soc-hub-page', SOC_HUB_URL . 'assets/css/hub.css', array(), SOC_HUB_VERSION );
    }

    public static function page() {
        $installed = SOC_Hub::products();
        $modules   = SOC_Hub::modules_in_use();
        ?>
        <div class="wrap soc-hub">
            <h1>SOC Hub</h1>
            <p class="soc-hub__lead">Your Shift Out Consulting plugins in one place. The question library they share is built into the Hub.</p>

            <table class="widefat striped soc-hub__table">
                <caption class="screen-reader-text">Shift Out Consulting plugins</caption>
                <thead>
                    <tr>
                        <th scope="col">Plugin</th>
                        <th scope="col">What it does</th>
                        <th scope="col">Status</th>
                        <th scope="col">Version</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( self::CATALOG as $slug => $p ) :
                    $on = isset( $installed[ $slug ] );
                    $v  = $on && ! empty( $installed[ $slug ]['version'] ) ? $installed[ $slug ]['version'] : '';
                    ?>
                    <tr>
                        <th scope="row"><?php echo esc_html( $p['name'] ); ?></th>
                        <td><?php echo esc_html( $p['description'] ); ?></td>
                        <td><?php echo $on ? 'Installed and active' : 'Not installed'; ?></td>
                        <td><?php echo $v !== '' ? esc_html( $v ) : '&mdash;'; ?></td>
                        <td>
                            <?php if ( $on ) : ?>
                                <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $p['admin_page'] ) ); ?>">Open<span class="screen-reader-text"> <?php echo esc_html( $p['name'] ); ?></span></a>
                            <?php else : ?>
                                <a class="button" href="<?php echo esc_url( $p['url'] ); ?>">Get <?php echo esc_html( $p['name'] ); ?><span class="screen-reader-text"> (opens its download page on GitHub)</span></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2>About this Hub</h2>
            <p>Hub version <?php echo esc_html( SOC_HUB_VERSION ); ?>. Shared parts in use: <?php echo $modules ? esc_html( implode( ', ', $modules ) ) : 'none yet'; ?>. If several SOC plugins are active, only the newest copy of the Hub loads.</p>
        </div>
        <?php
    }
}
