<?php
/**
 * Plugin Name:       MCC Popup
 * Description:       Show a popup made from an image (with a click-through link) or any shortcode. Built to work alongside Bricks, Elementor and Advanced Custom Fields (ACF).
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mcc-popup
 *
 * @package MCC_Popup
 */

defined( 'ABSPATH' ) || exit;

define( 'MCC_POPUP_VERSION', '1.0.0' );
define( 'MCC_POPUP_FILE', __FILE__ );
define( 'MCC_POPUP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCC_POPUP_URL', plugin_dir_url( __FILE__ ) );
define( 'MCC_POPUP_CPT', 'mcc_popup' );
define( 'MCC_POPUP_META', '_mcc_popup' );

require_once MCC_POPUP_DIR . 'includes/class-mcc-popup-settings.php';
require_once MCC_POPUP_DIR . 'includes/class-mcc-popup-acf.php';
require_once MCC_POPUP_DIR . 'includes/class-mcc-popup-compat.php';
require_once MCC_POPUP_DIR . 'includes/class-mcc-popup-cpt.php';
require_once MCC_POPUP_DIR . 'includes/class-mcc-popup-admin.php';
require_once MCC_POPUP_DIR . 'includes/class-mcc-popup-frontend.php';

/**
 * Boot the plugin once every other plugin (ACF, Elementor, Bricks helpers…) has loaded.
 */
function mcc_popup_boot() {
	load_plugin_textdomain( 'mcc-popup', false, dirname( plugin_basename( MCC_POPUP_FILE ) ) . '/languages' );

	MCC_Popup_CPT::init();
	MCC_Popup_Frontend::init();

	if ( is_admin() ) {
		MCC_Popup_Admin::init();
	}
}
add_action( 'plugins_loaded', 'mcc_popup_boot' );

/**
 * "Manage popups" shortcut on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function mcc_popup_action_links( $links ) {
	$url = admin_url( 'edit.php?post_type=' . MCC_POPUP_CPT );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Manage popups', 'mcc-popup' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mcc_popup_action_links' );
