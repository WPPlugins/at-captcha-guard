<?php
/**
 * Settings page: Settings → AT Captcha Guard.
 *
 * @package AT_Captcha_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class ATCAPTCHA_Admin {

	const PAGE  = 'at-captcha-guard';
	const GROUP = 'atcaptcha_group';

	const AUTHOR_URL = 'https://antrandigital.com/';
	const PAYPAL_URL = 'https://antrandigital.com/paypal';
	const BMC_URL    = 'https://buymeacoffee.com/antrandigital';

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'wp_ajax_atcaptcha_test_keys', array( __CLASS__, 'ajax_test' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ATCAPTCHA_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Settings page URL.
	 *
	 * @return string
	 */
	private static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Add the menu item.
	 */
	public static function menu() {
		add_options_page(
			__( 'AT Captcha Guard', 'at-captcha-guard' ),
			__( 'AT Captcha Guard', 'at-captcha-guard' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			ATCAPTCHA_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'ATCAPTCHA_Settings', 'sanitize' ),
				'default'           => ATCAPTCHA_Settings::defaults(),
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'at-captcha-guard' ) . '</a>' );
		return $links;
	}

	/**
	 * "Donate" link in the plugin row meta.
	 *
	 * @param array  $links Links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( ATCAPTCHA_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( self::page_url() . '#atcaptcha-donate' ) . '">' . esc_html__( 'Donate', 'at-captcha-guard' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Admin assets (settings page only).
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'atcaptcha-admin', ATCAPTCHA_URL . 'assets/css/admin.css', array(), ATCAPTCHA_VERSION );
		wp_enqueue_script( 'atcaptcha-admin', ATCAPTCHA_URL . 'assets/js/admin.js', array( 'jquery' ), ATCAPTCHA_VERSION, true );
		wp_localize_script(
			'atcaptcha-admin',
			'atcaptchaAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'atcaptcha_test' ),
				'savedVersion' => ATCAPTCHA_Settings::version(),
				'ready'        => ATCAPTCHA_Settings::is_ready(),
				'i18n'         => array(
					'checking'   => __( 'Checking…', 'at-captcha-guard' ),
					'saveFirst'  => __( 'You changed the version or have not saved the keys yet. Click "Save Changes" first, then test.', 'at-captcha-guard' ),
					'tickFirst'  => __( 'Please tick the "I\'m not a robot" box first.', 'at-captcha-guard' ),
					'noScript'   => __( 'The Google script could not be loaded. Check the Site key or the network connection.', 'at-captcha-guard' ),
					'requestErr' => __( 'Error while sending the test request.', 'at-captcha-guard' ),
					'keysOk'     => __( 'Keys are working.', 'at-captcha-guard' ),
					'keysBad'    => __( 'Google rejected the token.', 'at-captcha-guard' ),
					'hostname'   => __( 'Domain:', 'at-captcha-guard' ),
					'score'      => __( 'v3 score:', 'at-captcha-guard' ),
					'threshold'  => __( 'threshold', 'at-captcha-guard' ),
					'action'     => __( 'action', 'at-captcha-guard' ),
					'errors'     => __( 'Errors:', 'at-captcha-guard' ),
				),
			)
		);
		if ( ATCAPTCHA_Settings::is_ready() ) {
			ATCAPTCHA_Captcha::enqueue(); // For preview & key test.
		}
	}

	/**
	 * Show notices only on the screens where they matter
	 * (Plugins list, this plugin's settings page and Contact Form 7 screens),
	 * never across the whole dashboard.
	 *
	 * @return bool
	 */
	private static function is_notice_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( in_array( $screen->id, array( 'plugins', 'plugins-network', 'settings_page_' . self::PAGE ), true ) ) {
			return true;
		}
		return false !== strpos( (string) $screen->id, 'wpcf7' );
	}

	/**
	 * Admin notices.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_notice_screen() ) {
			return;
		}

		if ( defined( 'ATCAPTCHA_DISABLE' ) && ATCAPTCHA_DISABLE ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'AT Captcha Guard', 'at-captcha-guard' ) . '</strong>: ' . esc_html__( 'is disabled by the ATCAPTCHA_DISABLE constant in wp-config.php.', 'at-captcha-guard' ) . '</p></div>';
			return;
		}

		if ( ! ATCAPTCHA_Settings::is_ready() ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s</strong>: %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'AT Captcha Guard', 'at-captcha-guard' ),
				esc_html(
					sprintf(
						/* translators: %s: captcha version, v2 or v3. */
						__( 'is not active yet because the Site key / Secret key for reCAPTCHA %s are missing.', 'at-captcha-guard' ),
						ATCAPTCHA_Settings::version()
					)
				),
				esc_url( self::page_url() ),
				esc_html__( 'Enter keys now', 'at-captcha-guard' )
			);
			return;
		}

		// Warn about Contact Form 7's own reCAPTCHA integration.
		if ( class_exists( 'WPCF7_RECAPTCHA' ) && method_exists( 'WPCF7_RECAPTCHA', 'get_instance' ) ) {
			$cf7 = WPCF7_RECAPTCHA::get_instance();
			if ( $cf7 && method_exists( $cf7, 'is_active' ) && $cf7->is_active() ) {
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'AT Captcha Guard', 'at-captcha-guard' ) . '</strong>: ' . esc_html__( 'Contact Form 7 has its own reCAPTCHA integration enabled (Contact → Integration). Remove the keys there to avoid loading two reCAPTCHA scripts, which breaks form submission.', 'at-captcha-guard' ) . '</p></div>';
			}
		}
	}

	/**
	 * AJAX: test keys.
	 */
	public static function ajax_test() {
		check_ajax_referer( 'atcaptcha_test', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'at-captcha-guard' ) ), 403 );
		}
		if ( ! ATCAPTCHA_Settings::is_ready() ) {
			wp_send_json_error( array( 'message' => __( 'Keys are missing.', 'at-captcha-guard' ) ) );
		}
		$token = isset( $_POST['token'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'No token received from Google.', 'at-captcha-guard' ) ) );
		}
		$data = ATCAPTCHA_Captcha::request( $token );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: error message. */
						__( 'The server could not connect to Google: %s', 'at-captcha-guard' ),
						$data->get_error_message()
					),
				)
			);
		}

		$codes  = array(
			'missing-input-secret'   => __( 'Secret key is missing.', 'at-captcha-guard' ),
			'invalid-input-secret'   => __( 'Secret key is invalid.', 'at-captcha-guard' ),
			'missing-input-response' => __( 'Token is missing.', 'at-captcha-guard' ),
			'invalid-input-response' => __( 'Invalid token – usually the Site key and Secret key are not from the same pair.', 'at-captcha-guard' ),
			'timeout-or-duplicate'   => __( 'The token expired or was already used, please try again.', 'at-captcha-guard' ),
			'bad-request'            => __( 'Bad request.', 'at-captcha-guard' ),
		);
		$errors = array();
		foreach ( (array) ( isset( $data['error-codes'] ) ? $data['error-codes'] : array() ) as $c ) {
			$errors[] = isset( $codes[ $c ] ) ? $codes[ $c ] : sanitize_text_field( $c );
		}

		$info = array(
			'success'  => ! empty( $data['success'] ),
			'hostname' => isset( $data['hostname'] ) ? sanitize_text_field( $data['hostname'] ) : '',
			'errors'   => $errors,
		);
		if ( 'v3' === ATCAPTCHA_Settings::version() ) {
			$info['score']     = isset( $data['score'] ) ? (float) $data['score'] : null;
			$info['action']    = isset( $data['action'] ) ? sanitize_text_field( $data['action'] ) : '';
			$info['threshold'] = (float) ATCAPTCHA_Settings::get( 'v3_threshold' );
		}
		wp_send_json_success( $info );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Field name attribute.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return ATCAPTCHA_OPTION . '[' . $key . ']';
	}

	/**
	 * Render the settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = ATCAPTCHA_Settings::get();
		$cf7_on = defined( 'WPCF7_VERSION' );
		?>
		<div class="wrap atcaptcha-admin">
			<h1><?php esc_html_e( 'AT Captcha Guard', 'at-captcha-guard' ); ?></h1>
			<p class="atcaptcha-byline">
				<?php
				printf(
					/* translators: %s: author website link. */
					esc_html__( 'by %s', 'at-captcha-guard' ),
					'<a href="' . esc_url( self::AUTHOR_URL ) . '" target="_blank" rel="noopener">An Tran Digital</a>'
				);
				?>
				&nbsp;·&nbsp; <a href="#atcaptcha-donate"><?php esc_html_e( 'Support this plugin', 'at-captcha-guard' ); ?> &hearts;</a>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<div class="atcaptcha-card">
					<h2><?php esc_html_e( '1. reCAPTCHA version', 'at-captcha-guard' ); ?></h2>
					<p>
						<label><input type="radio" name="<?php echo esc_attr( self::name( 'version' ) ); ?>" value="v2" <?php checked( $s['version'], 'v2' ); ?>> <strong>v2</strong> – <?php esc_html_e( 'the "I\'m not a robot" checkbox', 'at-captcha-guard' ); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr( self::name( 'version' ) ); ?>" value="v3" <?php checked( $s['version'], 'v3' ); ?>> <strong>v3</strong> – <?php esc_html_e( 'invisible, scores each visitor (0.0 → 1.0)', 'at-captcha-guard' ); ?></label>
					</p>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to the Google reCAPTCHA admin console. */
							esc_html__( 'Create keys at %s. v2 and v3 keys are DIFFERENT – create a separate pair for each version and add the correct domain.', 'at-captcha-guard' ),
							'<a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener">Google reCAPTCHA Admin</a>'
						);
						?>
					</p>
				</div>

				<div class="atcaptcha-card atcaptcha-sec-v2">
					<h2><?php esc_html_e( '2. reCAPTCHA v2 settings', 'at-captcha-guard' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="atcaptcha-v2-site"><?php esc_html_e( 'Site key', 'at-captcha-guard' ); ?></label></th>
							<td><input id="atcaptcha-v2-site" class="regular-text code" type="text" autocomplete="off" name="<?php echo esc_attr( self::name( 'v2_site_key' ) ); ?>" value="<?php echo esc_attr( $s['v2_site_key'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="atcaptcha-v2-secret"><?php esc_html_e( 'Secret key', 'at-captcha-guard' ); ?></label></th>
							<td><input id="atcaptcha-v2-secret" class="regular-text code" type="text" autocomplete="off" name="<?php echo esc_attr( self::name( 'v2_secret_key' ) ); ?>" value="<?php echo esc_attr( $s['v2_secret_key'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Theme', 'at-captcha-guard' ); ?></th>
							<td>
								<select name="<?php echo esc_attr( self::name( 'v2_theme' ) ); ?>">
									<option value="light" <?php selected( $s['v2_theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'at-captcha-guard' ); ?></option>
									<option value="dark" <?php selected( $s['v2_theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'at-captcha-guard' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Size', 'at-captcha-guard' ); ?></th>
							<td>
								<select name="<?php echo esc_attr( self::name( 'v2_size' ) ); ?>">
									<option value="normal" <?php selected( $s['v2_size'], 'normal' ); ?>><?php esc_html_e( 'Normal (304×78)', 'at-captcha-guard' ); ?></option>
									<option value="compact" <?php selected( $s['v2_size'], 'compact' ); ?>><?php esc_html_e( 'Compact (164×144) – good for narrow columns/mobile', 'at-captcha-guard' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
				</div>

				<div class="atcaptcha-card atcaptcha-sec-v3">
					<h2><?php esc_html_e( '2. reCAPTCHA v3 settings', 'at-captcha-guard' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="atcaptcha-v3-site"><?php esc_html_e( 'Site key', 'at-captcha-guard' ); ?></label></th>
							<td><input id="atcaptcha-v3-site" class="regular-text code" type="text" autocomplete="off" name="<?php echo esc_attr( self::name( 'v3_site_key' ) ); ?>" value="<?php echo esc_attr( $s['v3_site_key'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="atcaptcha-v3-secret"><?php esc_html_e( 'Secret key', 'at-captcha-guard' ); ?></label></th>
							<td><input id="atcaptcha-v3-secret" class="regular-text code" type="text" autocomplete="off" name="<?php echo esc_attr( self::name( 'v3_secret_key' ) ); ?>" value="<?php echo esc_attr( $s['v3_secret_key'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="atcaptcha-v3-th"><?php esc_html_e( 'Minimum score', 'at-captcha-guard' ); ?></label></th>
							<td>
								<input id="atcaptcha-v3-th" type="number" min="0" max="1" step="0.1" class="small-text" name="<?php echo esc_attr( self::name( 'v3_threshold' ) ); ?>" value="<?php echo esc_attr( $s['v3_threshold'] ); ?>">
								<p class="description"><?php esc_html_e( 'Scores below this are blocked. 0.5 is Google\'s recommendation; raise to 0.7 if spam still gets through, lower to 0.3 if real people get blocked.', 'at-captcha-guard' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Corner badge', 'at-captcha-guard' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( self::name( 'v3_hide_badge' ) ); ?>" value="1" <?php checked( ! empty( $s['v3_hide_badge'] ) ); ?>> <?php esc_html_e( 'Hide the reCAPTCHA badge', 'at-captcha-guard' ); ?></label>
								<p class="description"><?php esc_html_e( 'When hidden, the plugin shows the "This site is protected by reCAPTCHA…" notice under the form, as Google requires.', 'at-captcha-guard' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="atcaptcha-card">
					<h2><?php esc_html_e( '3. Where to show it', 'at-captcha-guard' ); ?></h2>
					<div class="atcaptcha-locs">
						<?php foreach ( ATCAPTCHA_Settings::locations() as $loc => $label ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::name( 'loc_' . $loc ) ); ?>" value="1" <?php checked( ! empty( $s[ 'loc_' . $loc ] ) ); ?>>
								<?php echo esc_html( $label ); ?>
								<?php if ( 'cf7' === $loc && ! $cf7_on ) : ?>
									<em class="atcaptcha-muted">(<?php esc_html_e( 'Contact Form 7 is not installed', 'at-captcha-guard' ); ?>)</em>
								<?php endif; ?>
							</label>
						<?php endforeach; ?>
					</div>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="atcaptcha-cf7-ex"><?php esc_html_e( 'Skip CF7 forms with ID', 'at-captcha-guard' ); ?></label></th>
							<td>
								<input id="atcaptcha-cf7-ex" type="text" class="regular-text" placeholder="12, 45" name="<?php echo esc_attr( self::name( 'cf7_exclude' ) ); ?>" value="<?php echo esc_attr( $s['cf7_exclude'] ); ?>">
								<p class="description"><?php esc_html_e( 'Only applies to auto insert. Separate with commas.', 'at-captcha-guard' ); ?></p>
							</td>
						</tr>
					</table>
					<p class="description">
						<?php esc_html_e( 'Don\'t want it in every CF7 form? Untick Contact Form 7 and put the tag', 'at-captcha-guard' ); ?>
						<code>[atcaptcha]</code>
						<?php esc_html_e( 'where you want it in the forms to protect (usually right above [submit]).', 'at-captcha-guard' ); ?>
					</p>
				</div>

				<div class="atcaptcha-card">
					<h2><?php esc_html_e( '4. Other options', 'at-captcha-guard' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Logged-in users', 'at-captcha-guard' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'skip_logged_in' ) ); ?>" value="1" <?php checked( ! empty( $s['skip_logged_in'] ) ); ?>> <?php esc_html_e( 'Do not show the captcha on comments for logged-in users', 'at-captcha-guard' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="atcaptcha-lang"><?php esc_html_e( 'Language', 'at-captcha-guard' ); ?></label></th>
							<td>
								<input id="atcaptcha-lang" type="text" class="small-text" placeholder="vi" name="<?php echo esc_attr( self::name( 'language' ) ); ?>" value="<?php echo esc_attr( $s['language'] ); ?>">
								<p class="description"><?php esc_html_e( 'Google language code (vi, en, ja…). Leave empty to follow the site language.', 'at-captcha-guard' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Script domain', 'at-captcha-guard' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( self::name( 'use_recaptcha_net' ) ); ?>" value="1" <?php checked( ! empty( $s['use_recaptcha_net'] ) ); ?>> <?php esc_html_e( 'Use recaptcha.net instead of google.com (when google.com is blocked)', 'at-captcha-guard' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="atcaptcha-msg1"><?php esc_html_e( 'Message when not ticked', 'at-captcha-guard' ); ?></label></th>
							<td>
								<input id="atcaptcha-msg1" type="text" class="large-text" placeholder="<?php echo esc_attr( ATCAPTCHA_Settings::default_message( 'missing' ) ); ?>" name="<?php echo esc_attr( self::name( 'msg_missing' ) ); ?>" value="<?php echo esc_attr( $s['msg_missing'] ); ?>">
								<p class="description"><?php esc_html_e( 'Leave empty to use the default (translated) text.', 'at-captcha-guard' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="atcaptcha-msg2"><?php esc_html_e( 'Message when verification fails', 'at-captcha-guard' ); ?></label></th>
							<td><input id="atcaptcha-msg2" type="text" class="large-text" placeholder="<?php echo esc_attr( ATCAPTCHA_Settings::default_message( 'failed' ) ); ?>" name="<?php echo esc_attr( self::name( 'msg_failed' ) ); ?>" value="<?php echo esc_attr( $s['msg_failed'] ); ?>"></td>
						</tr>
					</table>
				</div>

				<?php submit_button(); ?>
			</form>

			<div class="atcaptcha-card">
				<h2><?php esc_html_e( 'Test keys', 'at-captcha-guard' ); ?></h2>
				<?php if ( ATCAPTCHA_Settings::is_ready() ) : ?>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: captcha version, v2 or v3. */
								__( 'In use: reCAPTCHA %s (from the saved settings).', 'at-captcha-guard' ),
								ATCAPTCHA_Settings::version()
							)
						);
						?>
					</p>
					<div id="atcaptcha-preview"><?php echo ATCAPTCHA_Captcha::render( 'atcaptcha_test' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in render(). ?></div>
					<p><button type="button" class="button button-secondary" id="atcaptcha-test-btn"><?php esc_html_e( 'Test keys', 'at-captcha-guard' ); ?></button></p>
					<div id="atcaptcha-test-result"></div>
				<?php else : ?>
					<p><?php esc_html_e( 'Enter the Site key + Secret key and click "Save Changes" to test them.', 'at-captcha-guard' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="atcaptcha-card">
				<h2><?php esc_html_e( 'Shortcodes & how-to', 'at-captcha-guard' ); ?></h2>
				<p><strong>Contact Form 7</strong> – <?php esc_html_e( 'put this in the form content, right above the submit button:', 'at-captcha-guard' ); ?></p>
				<pre>[email* your-email]
[textarea your-message]
[atcaptcha]
[submit "Send"]</pre>
				<p><strong><?php esc_html_e( 'Hand-written HTML forms / page builders', 'at-captcha-guard' ); ?></strong> – <?php esc_html_e( 'WordPress shortcode:', 'at-captcha-guard' ); ?> <code>[atcaptcha action="contact"]</code></p>
				<p><strong><?php esc_html_e( 'In PHP code', 'at-captcha-guard' ); ?></strong>:</p>
				<pre>&lt;?php echo atcaptcha_field( 'contact' ); ?&gt;   // <?php esc_html_e( 'inside the form', 'at-captcha-guard' ); ?>

if ( ! atcaptcha_verify( 'contact' ) ) {      // <?php esc_html_e( 'when processing the form', 'at-captcha-guard' ); ?>

    wp_die( 'Captcha verification failed' );
}</pre>
				<p><strong><?php esc_html_e( 'Locked out of the login page?', 'at-captcha-guard' ); ?></strong> <?php esc_html_e( 'Add this line to wp-config.php to temporarily disable the plugin:', 'at-captcha-guard' ); ?> <code>define( 'ATCAPTCHA_DISABLE', true );</code></p>
			</div>

			<?php self::donate_box(); ?>
		</div>
		<?php
	}

	/**
	 * Donate box: PayPal, Buy Me a Coffee, MoMo QR.
	 */
	private static function donate_box() {
		?>
		<div class="atcaptcha-card atcaptcha-donate" id="atcaptcha-donate">
			<h2><?php esc_html_e( 'Support the developer', 'at-captcha-guard' ); ?> &hearts;</h2>
			<p><?php esc_html_e( 'AT Captcha Guard is free. If it saves you time and stops your spam, a small donation helps keep it maintained. Thank you!', 'at-captcha-guard' ); ?></p>
			<div class="atcaptcha-donate-grid">
				<div class="atcaptcha-donate-links">
					<p>
						<a class="button button-primary atcaptcha-btn-paypal" href="<?php echo esc_url( self::PAYPAL_URL ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-money-alt" aria-hidden="true"></span>
							<?php esc_html_e( 'Donate with PayPal', 'at-captcha-guard' ); ?>
						</a>
					</p>
					<p>
						<a class="button atcaptcha-btn-bmc" href="<?php echo esc_url( self::BMC_URL ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-coffee" aria-hidden="true"></span>
							<?php esc_html_e( 'Buy Me a Coffee', 'at-captcha-guard' ); ?>
						</a>
					</p>
					<p class="description">
						<?php
						printf(
							/* translators: %s: author website link. */
							esc_html__( 'More from the author: %s', 'at-captcha-guard' ),
							'<a href="' . esc_url( self::AUTHOR_URL ) . '" target="_blank" rel="noopener">antrandigital.com</a>'
						);
						?>
					</p>
				</div>
				<figure class="atcaptcha-momo">
					<img src="<?php echo esc_url( ATCAPTCHA_URL . 'assets/images/momo-qr.jpg' ); ?>" width="220" height="253" alt="<?php esc_attr_e( 'MoMo / VietQR / Napas 247 QR code', 'at-captcha-guard' ); ?>" loading="lazy">
					<figcaption><?php esc_html_e( 'MoMo / VietQR (Vietnam): scan with your banking or MoMo app.', 'at-captcha-guard' ); ?></figcaption>
				</figure>
			</div>
		</div>
		<?php
	}
}
