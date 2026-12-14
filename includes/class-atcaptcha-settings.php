<?php
/**
 * Read / save / sanitize settings.
 *
 * @package AT_Captcha_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings helper.
 */
class ATCAPTCHA_Settings {

	/**
	 * Locations that can be enabled. key => label.
	 *
	 * @return array
	 */
	public static function locations() {
		return array(
			'comment'      => __( 'Post comments (shown right above the "Post Comment" button)', 'at-captcha-guard' ),
			'cf7'          => __( 'Contact Form 7 – auto insert into EVERY form (right above the submit button)', 'at-captcha-guard' ),
			'login'        => __( 'Login page (wp-login.php)', 'at-captcha-guard' ),
			'register'     => __( 'Registration page', 'at-captcha-guard' ),
			'lostpassword' => __( 'Lost password page', 'at-captcha-guard' ),
		);
	}

	/**
	 * Default values. No translated strings here: this runs before translations are loaded.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version'           => 'v2',
			'v2_site_key'       => '',
			'v2_secret_key'     => '',
			'v2_theme'          => 'light',
			'v2_size'           => 'normal',
			'v3_site_key'       => '',
			'v3_secret_key'     => '',
			'v3_threshold'      => 0.5,
			'v3_hide_badge'     => 0,
			'loc_comment'       => 1,
			'loc_cf7'           => 1,
			'loc_login'         => 0,
			'loc_register'      => 0,
			'loc_lostpassword'  => 0,
			'cf7_exclude'       => '',
			'skip_logged_in'    => 1,
			'language'          => '',
			'use_recaptcha_net' => 0,
			'msg_missing'       => '',
			'msg_failed'        => '',
		);
	}

	/**
	 * Default (translatable) error messages.
	 *
	 * @param string $type 'missing' or 'failed'.
	 * @return string
	 */
	public static function default_message( $type ) {
		if ( 'missing' === $type ) {
			return __( 'Please confirm you are not a robot.', 'at-captcha-guard' );
		}
		return __( 'Captcha verification failed, please try again.', 'at-captcha-guard' );
	}

	/**
	 * Error message: custom text from settings, or the translated default.
	 *
	 * @param string $type 'missing' or 'failed'.
	 * @return string
	 */
	public static function message( $type ) {
		$custom = (string) self::get( 'msg_' . $type );
		return '' !== $custom ? $custom : self::default_message( $type );
	}

	/**
	 * Get all settings or a single value.
	 *
	 * @param string|null $key Setting key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$opts = wp_parse_args( (array) get_option( ATCAPTCHA_OPTION, array() ), self::defaults() );
		if ( null === $key ) {
			return $opts;
		}
		return isset( $opts[ $key ] ) ? $opts[ $key ] : null;
	}

	/**
	 * Active captcha version.
	 *
	 * @return string v2|v3
	 */
	public static function version() {
		return 'v3' === self::get( 'version' ) ? 'v3' : 'v2';
	}

	/**
	 * Site key of the active version.
	 *
	 * @return string
	 */
	public static function site_key() {
		return trim( (string) self::get( self::version() . '_site_key' ) );
	}

	/**
	 * Secret key of the active version.
	 *
	 * @return string
	 */
	public static function secret_key() {
		return trim( (string) self::get( self::version() . '_secret_key' ) );
	}

	/**
	 * The plugin only works once both keys of the selected version are set.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		if ( defined( 'ATCAPTCHA_DISABLE' ) && ATCAPTCHA_DISABLE ) {
			return false;
		}
		return '' !== self::site_key() && '' !== self::secret_key();
	}

	/**
	 * Is a location enabled?
	 *
	 * @param string $loc Location key.
	 * @return bool
	 */
	public static function location_enabled( $loc ) {
		return ! empty( self::get( 'loc_' . $loc ) );
	}

	/**
	 * CF7 form IDs excluded from auto insert.
	 *
	 * @return int[]
	 */
	public static function cf7_excluded_ids() {
		$raw = (string) self::get( 'cf7_exclude' );
		return array_values( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ) ) );
	}

	/**
	 * Activation.
	 *
	 * Only local database work: no remote requests, no output, no translations.
	 * Stores the defaults (or the settings of the previous "ATD reCAPTCHA" plugin, if found).
	 */
	public static function activate() {
		if ( false !== get_option( ATCAPTCHA_OPTION ) ) {
			return;
		}
		$settings = self::defaults();
		$legacy   = get_option( 'atdrc_settings' );
		if ( is_array( $legacy ) ) {
			// Old builds stored Vietnamese default messages; drop them so translations apply.
			unset( $legacy['msg_missing'], $legacy['msg_failed'] );
			$settings = wp_parse_args( $legacy, $settings );
		}
		add_option( ATCAPTCHA_OPTION, self::sanitize( $settings ) );
	}

	/**
	 * Sanitize callback (idempotent).
	 *
	 * @param mixed $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		$out['version'] = ( isset( $in['version'] ) && in_array( $in['version'], array( 'v2', 'v3' ), true ) ) ? $in['version'] : $d['version'];

		foreach ( array( 'v2_site_key', 'v2_secret_key', 'v3_site_key', 'v3_secret_key' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $in[ $k ] ) : '';
		}

		$out['v2_theme'] = ( isset( $in['v2_theme'] ) && 'dark' === $in['v2_theme'] ) ? 'dark' : 'light';
		$out['v2_size']  = ( isset( $in['v2_size'] ) && 'compact' === $in['v2_size'] ) ? 'compact' : 'normal';

		$t                   = isset( $in['v3_threshold'] ) ? (float) str_replace( ',', '.', (string) $in['v3_threshold'] ) : $d['v3_threshold'];
		$out['v3_threshold'] = max( 0, min( 1, round( $t, 2 ) ) );

		$bools = array( 'v3_hide_badge', 'skip_logged_in', 'use_recaptcha_net' );
		foreach ( array_keys( $d ) as $k ) {
			if ( 0 === strpos( $k, 'loc_' ) ) {
				$bools[] = $k;
			}
		}
		foreach ( $bools as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}

		$ids                = isset( $in['cf7_exclude'] ) ? preg_split( '/[\s,]+/', (string) $in['cf7_exclude'], -1, PREG_SPLIT_NO_EMPTY ) : array();
		$out['cf7_exclude'] = implode( ',', array_filter( array_map( 'absint', $ids ) ) );

		$out['language'] = isset( $in['language'] ) ? substr( preg_replace( '/[^A-Za-z\-]/', '', (string) $in['language'] ), 0, 10 ) : '';

		foreach ( array( 'msg_missing', 'msg_failed' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		}

		return $out;
	}
}
