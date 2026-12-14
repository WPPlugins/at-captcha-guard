<?php
/**
 * Uninstall: remove plugin settings.
 *
 * @package AT_Captcha_Guard
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'atcaptcha_settings' );
