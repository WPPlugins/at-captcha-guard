<?php
/**
 * Plugin Name:       AT Captcha Guard
 * Description:       Spam protection with Google reCAPTCHA v2 / v3 for WordPress comments, Contact Form 7, login, registration and lost password forms. Pick where it appears, or use the [atcaptcha] shortcode.
 * Version:           1.2.1
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            An Tran Digital
 * Author URI:        https://antrandigital.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       at-captcha-guard
 * Domain Path:       /languages
 *
 * @package AT_Captcha_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ATCAPTCHA_VERSION', '1.2.1' );
define( 'ATCAPTCHA_FILE', __FILE__ );
define( 'ATCAPTCHA_DIR', plugin_dir_path( __FILE__ ) );
define( 'ATCAPTCHA_URL', plugin_dir_url( __FILE__ ) );
define( 'ATCAPTCHA_OPTION', 'atcaptcha_settings' );

require_once ATCAPTCHA_DIR . 'includes/class-atcaptcha-settings.php';
require_once ATCAPTCHA_DIR . 'includes/class-atcaptcha-captcha.php';
require_once ATCAPTCHA_DIR . 'includes/class-atcaptcha-integrations.php';
require_once ATCAPTCHA_DIR . 'includes/class-atcaptcha-admin.php';

register_activation_hook( __FILE__, array( 'ATCAPTCHA_Settings', 'activate' ) );

// Translations are loaded automatically by WordPress (translate.wordpress.org).
add_action( 'init', array( 'ATCAPTCHA_Integrations', 'init' ), 5 );
add_action( 'plugins_loaded', array( 'ATCAPTCHA_Admin', 'init' ) );

/**
 * Print the captcha box in a custom form.
 *
 * @param string $action Action name (used by v3 only): letters, digits, _ or /.
 * @return string HTML.
 */
function atcaptcha_field( $action = 'custom' ) {
	return ATCAPTCHA_Captcha::render( $action );
}

/**
 * Verify the captcha while processing a custom form.
 *
 * @param string $action Must match the $action used in atcaptcha_field().
 * @return bool
 */
function atcaptcha_verify( $action = 'custom' ) {
	return true === ATCAPTCHA_Captcha::verify( $action );
}
