<?php
/**
 * Hook the captcha into: comments, Contact Form 7, login, registration, lost password, shortcode.
 *
 * @package AT_Captcha_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrations.
 */
class ATCAPTCHA_Integrations {

	const TAG               = 'atcaptcha';
	const LEGACY_TAG        = 'atd_recaptcha';
	const CF7_FIELD         = 'atcaptcha';
	const COMMENT_QUERY     = 'atcaptcha_ce';
	const COMMENT_TRANSIENT = 'atcaptcha_ce_';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'shortcode' ) );
		// Keep forms built with the previous "ATD reCAPTCHA" plugin working.
		if ( ! shortcode_exists( self::LEGACY_TAG ) ) {
			add_shortcode( self::LEGACY_TAG, array( __CLASS__, 'shortcode' ) );
		}

		if ( ! ATCAPTCHA_Settings::is_ready() ) {
			return;
		}

		// Comments.
		if ( ATCAPTCHA_Settings::location_enabled( 'comment' ) ) {
			add_filter( 'comment_form_submit_field', array( __CLASS__, 'comment_field' ), 99, 2 );
			add_filter( 'preprocess_comment', array( __CLASS__, 'comment_verify' ), 1 );
			// Back to the post on error: show the error in the form + refill what was typed.
			add_action( 'template_redirect', array( __CLASS__, 'comment_nocache' ) );
			add_filter( 'wp_get_current_commenter', array( __CLASS__, 'comment_prefill_commenter' ) );
			add_filter( 'comment_form_field_comment', array( __CLASS__, 'comment_prefill_text' ), 99 );
			add_filter( 'comment_id_fields', array( __CLASS__, 'comment_prefill_parent' ), 99 );
		}

		// Contact Form 7: the [atcaptcha] form-tag always works; auto insert when ticked.
		add_action( 'wpcf7_init', array( __CLASS__, 'cf7_register_tag' ) );
		add_filter( 'wpcf7_validate', array( __CLASS__, 'cf7_validate' ), 20, 2 );
		if ( ATCAPTCHA_Settings::location_enabled( 'cf7' ) ) {
			add_filter( 'wpcf7_form_elements', array( __CLASS__, 'cf7_auto_insert' ), 20 );
		}

		// Login.
		if ( ATCAPTCHA_Settings::location_enabled( 'login' ) ) {
			add_action( 'login_form', array( __CLASS__, 'echo_login_field' ) );
			add_filter( 'authenticate', array( __CLASS__, 'login_verify' ), 30, 3 );
		}

		// Registration.
		if ( ATCAPTCHA_Settings::location_enabled( 'register' ) ) {
			add_action( 'register_form', array( __CLASS__, 'echo_register_field' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'register_verify' ), 10, 3 );
		}

		// Lost password.
		if ( ATCAPTCHA_Settings::location_enabled( 'lostpassword' ) ) {
			add_action( 'lostpassword_form', array( __CLASS__, 'echo_lostpassword_field' ) );
			add_action( 'lostpassword_post', array( __CLASS__, 'lostpassword_verify' ), 10, 1 );
		}

		if ( ATCAPTCHA_Settings::location_enabled( 'login' ) || ATCAPTCHA_Settings::location_enabled( 'register' ) || ATCAPTCHA_Settings::location_enabled( 'lostpassword' ) ) {
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_style' ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Shortcode [atcaptcha action="form_name"]                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Shortcode output.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'action' => 'custom' ), $atts, self::TAG );
		return ATCAPTCHA_Captcha::render( $atts['action'] );
	}

	/* ------------------------------------------------------------------ */
	/* Comments                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Skip the captcha for logged-in users?
	 *
	 * @return bool
	 */
	private static function skip_comment_for_user() {
		return ATCAPTCHA_Settings::get( 'skip_logged_in' ) && is_user_logged_in();
	}

	/**
	 * Insert the captcha right BEFORE the submit block => it appears above the button.
	 *
	 * @param string $submit_field Submit field HTML.
	 * @param array  $args         Comment form args.
	 * @return string
	 */
	public static function comment_field( $submit_field, $args ) {
		if ( self::skip_comment_for_user() ) {
			return $submit_field;
		}
		$error = '';
		if ( self::comment_bounced_here() ) {
			$d     = self::comment_bounced();
			$error = (string) $d['msg'];
		}
		return ATCAPTCHA_Captcha::render( 'comment', 'div', $error ) . $submit_field;
	}

	/**
	 * Verify on comment submit.
	 *
	 * @param array $commentdata Comment data.
	 * @return array
	 */
	public static function comment_verify( $commentdata ) {
		// Only front-end submissions (wp-comments-post.php); skip admin replies, pingbacks, REST...
		if ( ! did_action( 'pre_comment_on_post' ) || is_admin() ) {
			return $commentdata;
		}
		$type = isset( $commentdata['comment_type'] ) ? $commentdata['comment_type'] : '';
		if ( in_array( $type, array( 'pingback', 'trackback' ), true ) || self::skip_comment_for_user() ) {
			return $commentdata;
		}
		$result = ATCAPTCHA_Captcha::verify( 'comment' );
		if ( is_wp_error( $result ) ) {
			self::comment_bounce( $commentdata, $result );
		}
		return $commentdata;
	}

	/**
	 * Verification failed: instead of WordPress' error page, go back to the post,
	 * show the message on the captcha box and refill what the visitor typed.
	 * (The common "not ticked" case is already blocked by JS in the form, without reloading.)
	 *
	 * @param array    $commentdata Comment data.
	 * @param WP_Error $error       Error.
	 */
	private static function comment_bounce( $commentdata, WP_Error $error ) {
		$commentdata = wp_unslash( $commentdata );
		$post_id     = isset( $commentdata['comment_post_ID'] ) ? (int) $commentdata['comment_post_ID'] : 0;
		$link        = $post_id ? get_permalink( $post_id ) : '';

		if ( ! $link ) {
			wp_die(
				'<p><strong>' . esc_html__( 'Error', 'at-captcha-guard' ) . '</strong>: ' . esc_html( $error->get_error_message() ) . '</p>',
				esc_html__( 'Captcha verification', 'at-captcha-guard' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		$key = strtolower( wp_generate_password( 16, false ) );
		set_transient(
			self::COMMENT_TRANSIENT . $key,
			array(
				'msg'     => $error->get_error_message(),
				'author'  => isset( $commentdata['comment_author'] ) ? (string) $commentdata['comment_author'] : '',
				'email'   => isset( $commentdata['comment_author_email'] ) ? (string) $commentdata['comment_author_email'] : '',
				'url'     => isset( $commentdata['comment_author_url'] ) ? (string) $commentdata['comment_author_url'] : '',
				'content' => isset( $commentdata['comment_content'] ) ? (string) $commentdata['comment_content'] : '',
				'parent'  => isset( $commentdata['comment_parent'] ) ? (int) $commentdata['comment_parent'] : 0,
				'post'    => $post_id,
			),
			10 * MINUTE_IN_SECONDS
		);

		wp_safe_redirect( add_query_arg( self::COMMENT_QUERY, $key, $link ) . '#respond' );
		exit;
	}

	/**
	 * Bounced comment data (read once, then deleted).
	 *
	 * @return array
	 */
	private static function comment_bounced() {
		static $data = null;
		if ( null !== $data ) {
			return $data;
		}
		$data = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads a random lookup key to redisplay the visitor's own text.
		$key = isset( $_GET[ self::COMMENT_QUERY ] ) ? sanitize_key( wp_unslash( $_GET[ self::COMMENT_QUERY ] ) ) : '';
		if ( '' === $key ) {
			return $data;
		}
		$saved = get_transient( self::COMMENT_TRANSIENT . $key );
		if ( is_array( $saved ) ) {
			delete_transient( self::COMMENT_TRANSIENT . $key );
			$data = $saved;
		}
		return $data;
	}

	/**
	 * Does the bounced data belong to the current post?
	 *
	 * @return bool
	 */
	private static function comment_bounced_here() {
		$d = self::comment_bounced();
		if ( empty( $d ) ) {
			return false;
		}
		$post = (int) $d['post'];
		return ! $post || (int) get_the_ID() === $post || (int) get_queried_object_id() === $post;
	}

	/**
	 * The page showing the error must not be cached.
	 */
	public static function comment_nocache() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only.
		if ( isset( $_GET[ self::COMMENT_QUERY ] ) ) {
			nocache_headers();
		}
	}

	/**
	 * Refill name / email / website.
	 *
	 * @param array $commenter Commenter.
	 * @return array
	 */
	public static function comment_prefill_commenter( $commenter ) {
		if ( self::comment_bounced_here() ) {
			$d                                 = self::comment_bounced();
			$commenter['comment_author']       = $d['author'];
			$commenter['comment_author_email'] = $d['email'];
			$commenter['comment_author_url']   = $d['url'];
		}
		return $commenter;
	}

	/**
	 * Refill the comment text.
	 *
	 * @param string $field Comment field HTML.
	 * @return string
	 */
	public static function comment_prefill_text( $field ) {
		if ( ! self::comment_bounced_here() ) {
			return $field;
		}
		$d       = self::comment_bounced();
		$content = esc_textarea( $d['content'] );
		$new     = preg_replace_callback(
			'#(<textarea\b[^>]*\bname=["\']comment["\'][^>]*>)\s*(</textarea>)#i',
			function ( $m ) use ( $content ) {
				return $m[1] . $content . $m[2];
			},
			$field,
			1
		);
		return null === $new ? $field : $new;
	}

	/**
	 * Keep the parent comment when replying.
	 *
	 * @param string $html Hidden ID fields HTML.
	 * @return string
	 */
	public static function comment_prefill_parent( $html ) {
		if ( ! self::comment_bounced_here() ) {
			return $html;
		}
		$d = self::comment_bounced();
		if ( empty( $d['parent'] ) ) {
			return $html;
		}
		$parent = (int) $d['parent'];
		$new    = preg_replace( '#(<input\b[^>]*\bname=["\']comment_parent["\'][^>]*\bvalue=["\'])\d*(["\'])#i', '${1}' . $parent . '${2}', $html, 1 );
		return null === $new ? $html : $new;
	}

	/* ------------------------------------------------------------------ */
	/* Contact Form 7                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Register the [atcaptcha] form-tag (plus the legacy [atd_recaptcha] tag).
	 */
	public static function cf7_register_tag() {
		if ( ! function_exists( 'wpcf7_add_form_tag' ) ) {
			return;
		}
		$tags = array( self::TAG );
		if ( ! class_exists( 'ATDRC_Integrations' ) ) {
			$tags[] = self::LEGACY_TAG;
		}
		wpcf7_add_form_tag( $tags, array( __CLASS__, 'cf7_tag_html' ), array( 'display-block' => true ) );
	}

	/**
	 * Form-tag HTML.
	 *
	 * @param object $tag CF7 tag.
	 * @return string
	 */
	public static function cf7_tag_html( $tag ) {
		return self::cf7_field_html();
	}

	/**
	 * Captcha wrapped the CF7 way so the error shows right under it.
	 *
	 * @return string
	 */
	private static function cf7_field_html() {
		$inner = ATCAPTCHA_Captcha::render( 'cf7', 'span' );
		if ( '' === $inner ) {
			return '';
		}
		return '<span class="wpcf7-form-control-wrap atcaptcha-cf7" data-name="' . esc_attr( self::CF7_FIELD ) . '">' . $inner . '</span>';
	}

	/**
	 * Current CF7 form ID.
	 *
	 * @return int
	 */
	private static function cf7_current_id() {
		if ( class_exists( 'WPCF7_ContactForm' ) ) {
			$form = WPCF7_ContactForm::get_current();
			if ( $form ) {
				return (int) $form->id();
			}
		}
		return 0;
	}

	/**
	 * Auto insert into this form?
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	private static function cf7_auto_for( $form_id ) {
		if ( ! ATCAPTCHA_Settings::location_enabled( 'cf7' ) ) {
			return false;
		}
		return ! in_array( (int) $form_id, ATCAPTCHA_Settings::cf7_excluded_ids(), true );
	}

	/**
	 * Auto insert the captcha above the submit button if the form has no tag yet.
	 *
	 * @param string $html Form HTML.
	 * @return string
	 */
	public static function cf7_auto_insert( $html ) {
		if ( false !== strpos( $html, 'atcaptcha-wrap' ) || ! self::cf7_auto_for( self::cf7_current_id() ) ) {
			return $html;
		}
		$field = self::cf7_field_html();
		if ( '' === $field ) {
			return $html;
		}
		$pattern = '/(?:<p>\s*)?(?:<input\b[^>]*\btype=["\']submit["\'][^>]*>|<button\b[^>]*\btype=["\']submit["\'][^>]*>)/i';
		$count   = 0;
		$new     = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $field ) {
				return $field . $m[0];
			},
			$html,
			1,
			$count
		);
		return ( $count && null !== $new ) ? $new : $html . $field;
	}

	/**
	 * CF7 validation.
	 *
	 * @param object $result Validation result.
	 * @param array  $tags   Form tags.
	 * @return object
	 */
	public static function cf7_validate( $result, $tags ) {
		$has_tag = false;
		foreach ( (array) $tags as $t ) {
			if ( is_object( $t ) && isset( $t->basetype ) && in_array( $t->basetype, array( self::TAG, self::LEGACY_TAG ), true ) ) {
				$has_tag = true;
				break;
			}
		}
		if ( ! $has_tag && ! self::cf7_auto_for( self::cf7_current_id() ) ) {
			return $result;
		}
		$check = ATCAPTCHA_Captcha::verify( 'cf7' );
		if ( is_wp_error( $check ) && is_object( $result ) && method_exists( $result, 'invalidate' ) ) {
			$result->invalidate(
				array(
					'type'     => self::TAG,
					'basetype' => self::TAG,
					'name'     => self::CF7_FIELD,
				),
				$check->get_error_message()
			);
		}
		return $result;
	}

	/* ------------------------------------------------------------------ */
	/* Login / Registration / Lost password (wp-login.php only)           */
	/* ------------------------------------------------------------------ */

	/**
	 * Is this a POST to wp-login.php?
	 *
	 * @return bool
	 */
	private static function is_login_post() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		return 'POST' === $method && isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
	}

	/**
	 * Error text for login screens.
	 *
	 * @param WP_Error $e Error.
	 * @return string
	 */
	private static function error_text( WP_Error $e ) {
		return '<strong>' . esc_html__( 'Error', 'at-captcha-guard' ) . '</strong>: ' . esc_html( $e->get_error_message() );
	}

	/**
	 * Print captcha on the login form.
	 */
	public static function echo_login_field() {
		echo ATCAPTCHA_Captcha::render( 'login' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in render().
	}

	/**
	 * Print captcha on the registration form.
	 */
	public static function echo_register_field() {
		echo ATCAPTCHA_Captcha::render( 'register' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in render().
	}

	/**
	 * Print captcha on the lost password form.
	 */
	public static function echo_lostpassword_field() {
		echo ATCAPTCHA_Captcha::render( 'lostpassword' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped in render().
	}

	/**
	 * Verify on login.
	 *
	 * @param WP_User|WP_Error|null $user     User.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public static function login_verify( $user, $username, $password ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core login form has no nonce; presence check only.
		if ( ! self::is_login_post() || ! isset( $_POST['log'] ) ) {
			return $user;
		}
		$check = ATCAPTCHA_Captcha::verify( 'login' );
		if ( is_wp_error( $check ) ) {
			return new WP_Error( 'atcaptcha_error', self::error_text( $check ) );
		}
		return $user;
	}

	/**
	 * Verify on registration.
	 *
	 * @param WP_Error $errors Errors.
	 * @param string   $login  Login.
	 * @param string   $email  Email.
	 * @return WP_Error
	 */
	public static function register_verify( $errors, $login, $email ) {
		if ( ! self::is_login_post() ) {
			return $errors;
		}
		$check = ATCAPTCHA_Captcha::verify( 'register' );
		if ( is_wp_error( $check ) ) {
			$errors->add( 'atcaptcha_error', self::error_text( $check ) );
		}
		return $errors;
	}

	/**
	 * Verify on lost password.
	 *
	 * @param WP_Error $errors Errors.
	 */
	public static function lostpassword_verify( $errors ) {
		if ( ! self::is_login_post() || ! ( $errors instanceof WP_Error ) ) {
			return;
		}
		$check = ATCAPTCHA_Captcha::verify( 'lostpassword' );
		if ( is_wp_error( $check ) ) {
			$errors->add( 'atcaptcha_error', self::error_text( $check ) );
		}
	}

	/**
	 * The v2 box is 304px wide and the default login box is 320px.
	 * Only the box that actually contains our captcha is widened; the rest of the
	 * login screen is left untouched.
	 */
	public static function login_style() {
		if ( 'v2' === ATCAPTCHA_Settings::version() && 'normal' === ATCAPTCHA_Settings::get( 'v2_size' ) ) {
			wp_add_inline_style( 'login', '#login:has(.atcaptcha-v2-wrap){width:350px;}#login .atcaptcha-wrap{margin-bottom:16px;}' );
		}
	}
}
