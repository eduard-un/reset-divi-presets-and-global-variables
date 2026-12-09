<?php
/**
 * Plugin Name:       Reset Divi Presets
 * Description:       Adds an admin bar menu to reset Divi 5 presets, global variables, variable modes and groups (and Divi 4 presets), with confirmation, progress and customizable keyboard shortcuts.
 * Version:           2.0.0
 * Requires PHP:      7.1
 * Author:            Eduard Ungureanu
 * Author URI:        https://github.com/eduard-un/reset-divi-presets-and-global-variables
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       reset-divi-presets
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'RDP_VERSION', '2.0.0' );
define( 'RDP_FILE', __FILE__ );
define( 'RDP_DIR', plugin_dir_path( __FILE__ ) );
define( 'RDP_URL', plugin_dir_url( __FILE__ ) );

require_once RDP_DIR . 'includes/class-rdp-store.php';
require_once RDP_DIR . 'includes/class-rdp-resetter.php';
require_once RDP_DIR . 'includes/class-rdp-actions.php';
require_once RDP_DIR . 'includes/class-rdp-rest.php';
require_once RDP_DIR . 'includes/class-rdp-shortcuts.php';
require_once RDP_DIR . 'includes/class-rdp-admin-bar.php';
require_once RDP_DIR . 'includes/class-rdp-settings-page.php';

add_action( 'rest_api_init', [ 'RDP_Rest', 'register' ] );

/**
 * Block activation if the Divi theme is not active.
 */
register_activation_hook( __FILE__, 'rdp_activation_check' );
function rdp_activation_check() {
	if ( 'Divi' !== get_template() ) {
		deactivate_plugins( plugin_basename( __FILE__ ) );
		wp_die(
			esc_html__( 'Reset Divi Presets requires the Divi theme to be active. The plugin has not been activated.', 'reset-divi-presets' ),
			esc_html__( 'Plugin Activation Error', 'reset-divi-presets' ),
			[ 'back_link' => true ]
		);
	}
}

add_action( 'init', static function () {
	load_plugin_textdomain( 'reset-divi-presets', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

RDP_Admin_Bar::init();
RDP_Settings_Page::init();
