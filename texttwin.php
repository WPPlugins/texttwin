<?php
/**
 * Plugin Name:       TextTwin: AI-Readable Pages, Markdown and llms.txt
 * Description:       Gives every page a clean text copy that AI tools like ChatGPT and Claude can read. Works alongside your SEO plugin's llms.txt.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.2
 * Author:            Usman
 * Author URI:        https://usmaaan.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       texttwin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'TEXTTWIN_VERSION' ) ) {
	return;
}

define( 'TEXTTWIN_VERSION', '1.4.0' );
define( 'TEXTTWIN_FILE', __FILE__ );
define( 'TEXTTWIN_DIR', __DIR__ );

require_once TEXTTWIN_DIR . '/includes/class-texttwin-settings.php';
require_once TEXTTWIN_DIR . '/includes/class-texttwin-conflicts.php';
require_once TEXTTWIN_DIR . '/includes/class-texttwin-converter.php';
require_once TEXTTWIN_DIR . '/includes/class-texttwin-builder.php';
require_once TEXTTWIN_DIR . '/includes/class-texttwin-server.php';
require_once TEXTTWIN_DIR . '/includes/class-texttwin-visits.php';

add_action( 'init', array( 'TextTwin_Settings', 'register' ) );
add_action( 'init', array( 'TextTwin_Settings', 'upgrade' ), 99 ); // After every content type is registered.
TextTwin_Builder::init_hooks();
TextTwin_Server::init();
add_filter( 'robots_txt', array( 'TextTwin_Conflicts', 'let_in' ), 9999 ); // Does nothing until the owner uses the button on the AI Access tab.

if ( is_admin() ) {
	require_once TEXTTWIN_DIR . '/includes/class-texttwin-admin.php';
	require_once TEXTTWIN_DIR . '/includes/class-texttwin-promo.php';
	require_once TEXTTWIN_DIR . '/includes/class-texttwin-screen.php';
	require_once TEXTTWIN_DIR . '/includes/class-texttwin-access.php';
	require_once TEXTTWIN_DIR . '/includes/class-texttwin-fixes.php';
	TextTwin_Admin::init();
	TextTwin_Access::init();
	TextTwin_Promo::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once TEXTTWIN_DIR . '/includes/class-texttwin-cli.php';
	WP_CLI::add_command( 'texttwin', 'TextTwin_CLI' );
}

register_activation_hook( __FILE__, array( 'TextTwin_Settings', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TextTwin_Builder', 'purge' ) );
