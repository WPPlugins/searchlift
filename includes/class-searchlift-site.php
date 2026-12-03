<?php
/**
 * Site-wide files and the tracking script: llms.txt, robots.txt and SearchLift's visitor tracking.
 *
 * @package SearchLift
 */

defined( 'ABSPATH' ) || exit;

/**
 * llms.txt, robots.txt and the tracker.
 */
class SearchLift_Site {

	const LLMS_OPTION    = 'searchlift_llms';
	const ROBOTS_OPTION  = 'searchlift_robots';
	const TRACKER_OPTION = 'searchlift_tracker';
	const MAX_FILE       = 512000;

	/**
	 * Hook the output.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_llms' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots' ), 999, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tracker' ) );
	}

	/**
	 * Whether a real file of that name sits in the site's root folder. The web server sends a real
	 * file itself, so WordPress never sees the request and cannot change what it says. The root is
	 * where the home address points, which is not WordPress's own folder when WordPress is
	 * installed in a subfolder.
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function physical_file( $name ) {
		return file_exists( self::root_path() . $name );
	}

	/**
	 * The folder the home address is served from. Usually WordPress's own folder; when WordPress
	 * lives in a subfolder (siteurl example.com/wp, home example.com), the folder above it.
	 * Worked out from the two addresses rather than from the running script, so it is the same in
	 * the dashboard, on the site and in REST requests.
	 *
	 * @return string With a trailing slash.
	 */
	private static function root_path() {
		$root    = trailingslashit( wp_normalize_path( ABSPATH ) );
		$home    = untrailingslashit( set_url_scheme( (string) get_option( 'home' ), 'http' ) );
		$siteurl = untrailingslashit( set_url_scheme( (string) get_option( 'siteurl' ), 'http' ) );
		if ( '' === $home || 0 === strcasecmp( $home, $siteurl ) || 0 !== stripos( $siteurl, $home . '/' ) ) {
			return $root;
		}
		$sub = trailingslashit( substr( $siteurl, strlen( $home ) ) );
		if ( strlen( $sub ) > 1 && strlen( $root ) >= strlen( $sub ) && 0 === strcasecmp( substr( $root, -strlen( $sub ) ), $sub ) ) {
			return substr( $root, 0, strlen( $root ) - strlen( $sub ) + 1 );
		}
		return $root;
	}

	/**
	 * Serve /llms.txt when SearchLift has published one.
	 */
	public static function serve_llms() {
		$content = (string) get_option( self::LLMS_OPTION, '' );
		if ( '' === $content || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home = $home ? trailingslashit( $home ) : '/';
		if ( $home . 'llms.txt' !== $path ) {
			return;
		}
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
		}
		// A plain-text file sent as text/plain: HTML escaping would corrupt it.
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Replace the robots.txt WordPress generates with the one SearchLift published.
	 *
	 * @param string $output Robots.txt so far.
	 * @param bool   $public Whether the site lets search engines in (Settings > Reading).
	 * @return string
	 */
	public static function filter_robots( $output, $public ) {
		// A site set to discourage search engines keeps WordPress's own "keep out" file.
		if ( ! $public ) {
			return $output;
		}
		$ours = (string) get_option( self::ROBOTS_OPTION, '' );
		return '' === $ours ? $output : $ours;
	}

	/**
	 * Store llms.txt or robots.txt. '' removes it.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  File content.
	 * @return true|WP_Error
	 */
	public static function store_file( $option, $value ) {
		if ( null !== $value && ! is_string( $value ) ) {
			return new WP_Error( 'searchlift_bad_file', __( 'The file content must be text.', 'searchlift' ), array( 'status' => 400 ) );
		}
		$text = null === $value ? '' : str_replace( "\r\n", "\n", $value );
		if ( strlen( $text ) > self::MAX_FILE ) {
			return new WP_Error( 'searchlift_file_too_large', __( 'The file is too large.', 'searchlift' ), array( 'status' => 400 ) );
		}
		if ( '' !== $text && '' === wp_check_invalid_utf8( $text ) ) {
			return new WP_Error( 'searchlift_bad_file', __( 'The file content is not valid UTF-8.', 'searchlift' ), array( 'status' => 400 ) );
		}
		// Kept exactly as sent: both files are served as text/plain with nosniff, so nothing in them
		// is ever read as HTML, and llms.txt is Markdown, where "<" and ">" are ordinary text.
		if ( '' === trim( $text ) ) {
			delete_option( $option );
		} else {
			update_option( $option, $text, false );
		}
		return true;
	}

	/**
	 * The tracking key SearchLift gave this site, or ''.
	 *
	 * @return string
	 */
	public static function tracker_key() {
		$key = (string) get_option( self::TRACKER_OPTION, '' );
		return self::valid_token( $key ) ? $key : '';
	}

	/**
	 * A tracking key: 8 to 80 letters, digits, "_" or "-".
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function valid_token( $key ) {
		$length = strlen( $key );
		if ( $length < 8 || $length > 80 ) {
			return false;
		}
		$allowed = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-';
		return strspn( $key, $allowed ) === $length;
	}

	/**
	 * Load SearchLift's tracking script on every page visitors see.
	 */
	public static function enqueue_tracker() {
		$key = self::tracker_key();
		if ( '' === $key ) {
			return;
		}
		wp_enqueue_script(
			'searchlift-tracker',
			SEARCHLIFT_APP . '/api/sl/v1/a.js?k=' . rawurlencode( $key ),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the service versions its own script.
			array(
				'strategy'  => 'async',
				'in_footer' => false,
			)
		);
	}
}
