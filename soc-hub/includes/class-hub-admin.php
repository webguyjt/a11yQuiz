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
            'repo'        => 'webguyjt/a11yQuiz',
            'asset'       => 'a11yquiz.zip',
        ),
        'a11ytrivia' => array(
            'name'        => 'a11yTrivia',
            'description' => 'Accessible, real-time trivia hosted live, with a host dashboard, presenter view and audience screen.',
            'admin_page'  => 'a11ytrivia-dashboard',
            'url'         => 'https://github.com/webguyjt/a11yTrivia/releases',
            'repo'        => 'webguyjt/a11yTrivia',
            'asset'       => 'a11ytrivia.zip',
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
        $msgs = array(
            'checked'   => 'Checked for updates.',
            'saved_on'  => 'Update checks are on.',
            'saved_off' => 'Update checks are off.',
            'off'       => 'Update checks are off. Turn them on to check.',
        );
        $msg = isset( $_GET['soc_hub_msg'] ) ? sanitize_key( wp_unslash( $_GET['soc_hub_msg'] ) ) : '';
        $on_checks = SOC_Hub_Updates::enabled();
        $last      = SOC_Hub_Updates::last_checked();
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
                    $upd = $on && current_user_can( 'update_plugins' ) ? SOC_Hub_Updates::update_for( $slug ) : null;
                    ?>
                    <tr>
                        <th scope="row"><?php echo esc_html( $p['name'] ); ?></th>
                        <td><?php echo esc_html( $p['description'] ); ?></td>
                        <td>
                            <?php echo $on ? 'Installed and active' : 'Not installed'; ?>
                            <?php if ( $on && $upd ) : ?><br><strong>Update available: <?php echo esc_html( $upd['version'] ); ?></strong><?php endif; ?>
                        </td>
                        <td><?php echo $v !== '' ? esc_html( $v ) : '&mdash;'; ?></td>
                        <td>
                            <?php if ( $on ) : ?>
                                <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $p['admin_page'] ) ); ?>">Open<span class="screen-reader-text"> <?php echo esc_html( $p['name'] ); ?></span></a>
                                <?php if ( $upd ) : ?>
                                    <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $upd['file'] ) ), 'upgrade-plugin_' . $upd['file'] ) ); ?>">Update<span class="screen-reader-text"> <?php echo esc_html( $p['name'] ); ?> to <?php echo esc_html( $upd['version'] ); ?></span></a>
                                <?php endif; ?>
                            <?php else : ?>
                                <a class="button" href="<?php echo esc_url( $p['url'] ); ?>">Get <?php echo esc_html( $p['name'] ); ?><span class="screen-reader-text"> (opens its download page on GitHub)</span></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h2>Updates</h2>
            <div role="status" aria-live="polite" class="soc-hub__msg"><?php echo isset( $msgs[ $msg ] ) ? esc_html( $msgs[ $msg ] ) : ''; ?></div>
            <?php if ( current_user_can( 'update_plugins' ) ) : ?>
                <p>New versions are found on GitHub and installed through the normal WordPress Plugins and Updates screens. Each check sends GitHub this site's IP address and nothing else. Downloads are checked against a published checksum before they are installed.</p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="soc-hub__form">
                    <input type="hidden" name="action" value="soc_hub_save_updates">
                    <?php wp_nonce_field( 'soc_hub_save_updates' ); ?>
                    <label><input type="checkbox" name="enabled" value="1" <?php checked( $on_checks ); ?>> Check GitHub for updates to SOC plugins</label>
                    <button type="submit" class="button">Save</button>
                </form>
                <?php if ( $on_checks ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="soc-hub__form">
                        <input type="hidden" name="action" value="soc_hub_check_now">
                        <?php wp_nonce_field( 'soc_hub_check_now' ); ?>
                        <button type="submit" class="button">Check for updates now</button>
                        <span><?php echo $last ? 'Last checked ' . esc_html( human_time_diff( $last ) ) . ' ago.' : 'Not checked yet.'; ?></span>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <h2>About this Hub</h2>
            <p>Hub version <?php echo esc_html( SOC_HUB_VERSION ); ?>. Shared parts in use: <?php echo $modules ? esc_html( implode( ', ', $modules ) ) : 'none yet'; ?>. If several SOC plugins are active, only the newest copy of the Hub loads.</p>
        </div>
        <?php
    }
}
