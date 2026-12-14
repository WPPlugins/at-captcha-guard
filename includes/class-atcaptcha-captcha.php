<?php
/**
 * Render and verify the captcha (Google reCAPTCHA service).
 *
 * @package AT_Captcha_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captcha rendering / verification.
 */
class ATCAPTCHA_Captcha {

	/**
	 * Results already verified in this request (a token can only be used once).
	 *
	 * @var array
	 */
	private static $verified = array();

	/**
	 * Google API host.
	 *
	 * @return string
	 */
	public static function api_host() {
		return ATCAPTCHA_Settings::get( 'use_recaptcha_net' ) ? 'https://www.recaptcha.net' : 'https://www.google.com';
	}

	/**
	 * Language code (hl) for Google. Empty setting = follow the site language.
	 *
	 * @return string
	 */
	public static function language() {
		$lang = (string) ATCAPTCHA_Settings::get( 'language' );
		if ( '' !== $lang ) {
			return $lang;
		}
		$locale  = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$special = array( 'zh_CN', 'zh_TW', 'zh_HK', 'pt_BR', 'pt_PT', 'en_GB', 'fr_CA', 'de_AT', 'de_CH', 'es_419' );
		if ( in_array( $locale, $special, true ) ) {
			return str_replace( '_', '-', $locale );
		}
		return substr( $locale, 0, 2 );
	}

	/**
	 * Sanitize a v3 action name.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	public static function sanitize_action( $action ) {
		$action = preg_replace( '/[^A-Za-z0-9_\/]/', '_', (string) $action );
		return '' === $action ? 'submit' : $action;
	}

	/**
	 * Enqueue the Google script + plugin script (once, only on pages that show a captcha).
	 */
	public static function enqueue() {
		if ( wp_script_is( 'atcaptcha', 'enqueued' ) ) {
			return;
		}
		$version = ATCAPTCHA_Settings::version();
		$s       = ATCAPTCHA_Settings::get();

		$args = ( 'v3' === $version )
			? array( 'render' => ATCAPTCHA_Settings::site_key() )
			: array(
				'onload' => 'atcaptchaV2Onload',
				'render' => 'explicit',
			);
		$lang = self::language();
		if ( '' !== $lang ) {
			$args['hl'] = $lang;
		}
		$api = add_query_arg( array_map( 'rawurlencode', $args ), self::api_host() . '/recaptcha/api.js' );

		// The plugin script runs BEFORE the Google script so the onload callback always exists.
		wp_register_script( 'atcaptcha', ATCAPTCHA_URL . 'assets/js/atcaptcha.js', array(), ATCAPTCHA_VERSION, true );
		wp_localize_script(
			'atcaptcha',
			'atcaptchaConfig',
			array(
				'version'    => $version,
				'siteKey'    => ATCAPTCHA_Settings::site_key(),
				'theme'      => $s['v2_theme'],
				'size'       => $s['v2_size'],
				'refresh'    => 100000, // v3 tokens live 2 minutes -> refresh every 100 seconds.
				'msgMissing' => ATCAPTCHA_Settings::message( 'missing' ),
			)
		);
		// External service script: Google serves and versions it, so no local version string.
		wp_register_script( 'atcaptcha-api', $api, array( 'atcaptcha' ), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_script( 'atcaptcha' );
		wp_enqueue_script( 'atcaptcha-api' );

		wp_register_style( 'atcaptcha', ATCAPTCHA_URL . 'assets/css/atcaptcha.css', array(), ATCAPTCHA_VERSION );
		if ( 'v3' === $version && ! empty( $s['v3_hide_badge'] ) ) {
			wp_add_inline_style( 'atcaptcha', '.grecaptcha-badge{visibility:hidden!important;}' );
		}
		wp_enqueue_style( 'atcaptcha' );
	}

	/**
	 * Captcha HTML.
	 *
	 * @param string $action Action name (v3).
	 * @param string $tag    'div' or 'span' (span is used inside CF7 / <p> tags).
	 * @param string $error  Error message shown inside the captcha box (empty = none).
	 * @return string
	 */
	public static function render( $action = 'custom', $tag = 'div', $error = '' ) {
		if ( ! ATCAPTCHA_Settings::is_ready() ) {
			return '';
		}
		self::enqueue();
		$tag = ( 'span' === $tag ) ? 'span' : 'div';
		// The error box is always present (hidden when empty) so JS can show errors in place without reloading.
		$err = sprintf(
			'<%1$s class="atcaptcha-error" role="alert" aria-live="assertive"%2$s>%3$s</%1$s>',
			$tag,
			'' === $error ? ' hidden' : '',
			esc_html( $error )
		);

		if ( 'v3' === ATCAPTCHA_Settings::version() ) {
			$note = '';
			if ( ATCAPTCHA_Settings::get( 'v3_hide_badge' ) ) {
				// Google requires this notice when the badge is hidden.
				$note = '<small class="atcaptcha-badge-note">' . sprintf(
					/* translators: 1: Google Privacy Policy link, 2: Google Terms of Service link. */
					esc_html__( 'This site is protected by reCAPTCHA and the Google %1$s and %2$s apply.', 'at-captcha-guard' ),
					'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'Privacy Policy', 'at-captcha-guard' ) . '</a>',
					'<a href="https://policies.google.com/terms" target="_blank" rel="noopener">' . esc_html__( 'Terms of Service', 'at-captcha-guard' ) . '</a>'
				) . '</small>';
			}
			return sprintf(
				'<%1$s class="atcaptcha-wrap atcaptcha-v3" data-action="%2$s">%4$s<input type="hidden" name="atcaptcha_token" value="" />%3$s</%1$s>',
				$tag,
				esc_attr( self::sanitize_action( $action ) ),
				$note,
				$err
			);
		}

		return sprintf(
			'<%1$s class="atcaptcha-wrap atcaptcha-v2-wrap">%3$s<%1$s class="atcaptcha-v2"></%1$s><noscript><%1$s class="atcaptcha-noscript">%2$s</%1$s></noscript></%1$s>',
			$tag,
			esc_html__( 'Please enable JavaScript to submit this form.', 'at-captcha-guard' ),
			$err
		);
	}

	/**
	 * Visitor IP sent to Google.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = apply_filters( 'atcaptcha_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Call Google's siteverify API.
	 *
	 * @param string $token Response token.
	 * @return array|WP_Error Decoded JSON.
	 */
	public static function request( $token ) {
		$body = array(
			'secret'   => ATCAPTCHA_Settings::secret_key(),
			'response' => $token,
		);
		$ip   = self::client_ip();
		if ( '' !== $ip ) {
			$body['remoteip'] = $ip;
		}
		$response = wp_remote_post(
			self::api_host() . '/recaptcha/api/siteverify',
			array(
				'timeout' => 10,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'atcaptcha_http', sprintf( 'HTTP %d', $code ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'atcaptcha_json', 'Invalid JSON' );
		}
		return $data;
	}

	/**
	 * Verify the token found in $_POST.
	 *
	 * @param string|null $action Expected action (v3). null = do not check the action.
	 * @return true|WP_Error
	 */
	public static function verify( $action = null ) {
		if ( ! ATCAPTCHA_Settings::is_ready() ) {
			return true;
		}
		$field = ( 'v3' === ATCAPTCHA_Settings::version() ) ? 'atcaptcha_token' : 'g-recaptcha-response';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the captcha token itself is the verification layer; forms are submitted by anonymous visitors.
		$token = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		$token = preg_replace( '/[^A-Za-z0-9_\-]/', '', $token );

		if ( '' === $token ) {
			return new WP_Error( 'atcaptcha_missing', ATCAPTCHA_Settings::message( 'missing' ) );
		}
		if ( isset( self::$verified[ $token ] ) ) {
			return self::$verified[ $token ];
		}

		$data = self::request( $token );
		if ( is_wp_error( $data ) ) {
			$result = apply_filters( 'atcaptcha_fail_open', false, $data )
				? true
				: new WP_Error( 'atcaptcha_unreachable', __( 'Could not connect to the captcha server, please try again later.', 'at-captcha-guard' ) );
		} else {
			$result = self::evaluate( $data, $action );
		}

		self::$verified[ $token ] = $result;
		do_action( 'atcaptcha_verified', $result, is_wp_error( $data ) ? null : $data, $action );
		return $result;
	}

	/**
	 * Evaluate Google's answer.
	 *
	 * @param array       $data   Decoded response.
	 * @param string|null $action Expected action.
	 * @return true|WP_Error
	 */
	private static function evaluate( $data, $action ) {
		$failed = ATCAPTCHA_Settings::message( 'failed' );
		if ( empty( $data['success'] ) ) {
			return new WP_Error( 'atcaptcha_failed', $failed );
		}
		if ( 'v3' === ATCAPTCHA_Settings::version() ) {
			$score = isset( $data['score'] ) ? (float) $data['score'] : 0.0;
			if ( $score < (float) ATCAPTCHA_Settings::get( 'v3_threshold' ) ) {
				return new WP_Error( 'atcaptcha_low_score', $failed );
			}
			if ( null !== $action && isset( $data['action'] ) && self::sanitize_action( $action ) !== $data['action'] ) {
				return new WP_Error( 'atcaptcha_action_mismatch', $failed );
			}
		}
		return true;
	}
}
