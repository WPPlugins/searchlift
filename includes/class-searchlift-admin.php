<?php
/**
 * Settings > SearchLift: connect, see what is live, disconnect.
 *
 * @package SearchLift
 */

defined( 'ABSPATH' ) || exit;

/**
 * The settings page.
 */
class SearchLift_Admin {

	const PAGE = 'searchlift';

	/**
	 * Hook the page and its actions.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_searchlift_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_searchlift_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'plugins_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SEARCHLIFT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings > SearchLift.
	 */
	public static function menu() {
		add_options_page( 'SearchLift', 'SearchLift', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'searchlift' ) . '</a>' );
		return $links;
	}

	/**
	 * The settings page address.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * On the Plugins screen, until the site is connected, say where to finish setting up.
	 */
	public static function plugins_notice() {
		if ( SearchLift_Auth::connected() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'SearchLift is installed. Connect it to your SearchLift account to start.', 'searchlift' ),
			esc_url( self::page_url() ),
			esc_html__( 'Connect now', 'searchlift' )
		);
	}

	/**
	 * Send the owner to SearchLift with a one-time code.
	 */
	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this site.', 'searchlift' ), 403 );
		}
		check_admin_referer( 'searchlift_connect' );
		$code = SearchLift_Auth::start_connect( get_current_user_id() );
		$url  = add_query_arg(
			array(
				'wp_connect' => rawurlencode( $code ),
				'wp_site'    => rawurlencode( home_url( '/' ) ),
				'wp_rest'    => rawurlencode( get_rest_url() ),
			),
			SEARCHLIFT_APP . '/app/dashboard'
		);
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_app_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Let wp_safe_redirect() go to the SearchLift app.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allow_app_host( $hosts ) {
		$hosts[] = wp_parse_url( SEARCHLIFT_APP, PHP_URL_HOST );
		return $hosts;
	}

	/**
	 * Stop SearchLift signing in to this site.
	 */
	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this site.', 'searchlift' ), 403 );
		}
		check_admin_referer( 'searchlift_disconnect' );
		SearchLift_Auth::forget();
		wp_safe_redirect( self::page_url( array( 'searchlift' => 'disconnected' ) ) );
		exit;
	}

	/**
	 * One row of the "what is live" list.
	 *
	 * @param bool   $on   Whether it is working.
	 * @param string $text What it is.
	 */
	private static function row( $on, $text ) {
		printf(
			'<li><span class="dashicons %1$s" style="color:%2$s" aria-hidden="true"></span> %3$s</li>',
			esc_attr( $on ? 'dashicons-yes-alt' : 'dashicons-warning' ),
			esc_attr( $on ? '#1a7f37' : '#9a6700' ),
			esc_html( $text )
		);
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$connected = SearchLift_Auth::connected();
		// Only a message key is read from the address; nothing is changed by it.
		$message = isset( $_GET['searchlift'] ) ? sanitize_key( wp_unslash( $_GET['searchlift'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap"><h1>' . esc_html__( 'SearchLift', 'searchlift' ) . '</h1>';
		if ( 'disconnected' === $message ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Disconnected. SearchLift can no longer change this site. What it already changed stays in place.', 'searchlift' ) . '</p></div>';
		}

		if ( ! $connected ) {
			echo '<p style="max-width:640px">' . esc_html__( 'SearchLift audits your site, tracks the visitors AI assistants and Google send you, and writes better SEO titles, meta descriptions, schema, robots.txt and llms.txt. Connect this site and those changes go live here without copying anything by hand.', 'searchlift' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="searchlift_connect" />';
			wp_nonce_field( 'searchlift_connect' );
			submit_button( __( 'Connect to SearchLift', 'searchlift' ), 'primary', 'submit', false );
			echo '</form>';
			echo '<p class="description" style="margin-top:12px">' . esc_html__( 'You will sign in to SearchLift (or create a free account) and confirm the connection there. Your WordPress password is never shared.', 'searchlift' ) . '</p>';
			echo '</div>';
			return;
		}

		$user    = get_user_by( 'id', (int) get_option( SearchLift_Auth::USER_OPTION, 0 ) );
		$since   = (int) get_option( SearchLift_Auth::CONNECTED_OPTION, 0 );
		$plugin  = SearchLift_Seo::plugin_label();
		$robots  = SearchLift_Site::physical_file( 'robots.txt' );
		$llms    = SearchLift_Site::physical_file( 'llms.txt' );
		$tracker = '' !== SearchLift_Site::tracker_key();

		echo '<p>';
		if ( $user && $since ) {
			/* translators: 1: administrator's name, 2: date. */
			echo esc_html( sprintf( __( 'Connected by %1$s on %2$s.', 'searchlift' ), $user->display_name, wp_date( get_option( 'date_format' ), $since ) ) );
		} else {
			echo esc_html__( 'Connected.', 'searchlift' );
		}
		echo ' ' . esc_html__( 'SearchLift can only make the changes listed below, and only while that person is still allowed to make them here. It cannot sign in, manage users, plugins or themes, or change other settings.', 'searchlift' ) . '</p>';

		echo '<ul>';
		self::row(
			true,
			'' === $plugin
				? __( 'SEO titles, meta descriptions and schema are applied by SearchLift directly (no SEO plugin is active).', 'searchlift' )
				/* translators: %s: SEO plugin name. */
				: sprintf( __( 'SEO titles and meta descriptions are applied through %s, and schema is added to each page.', 'searchlift' ), $plugin )
		);
		self::row( true, __( 'Articles are published to your blog.', 'searchlift' ) );
		self::row( ! $robots, $robots ? __( 'A robots.txt file in your WordPress folder takes priority. Delete it to let SearchLift manage robots.txt.', 'searchlift' ) : __( 'robots.txt is managed by SearchLift.', 'searchlift' ) );
		self::row( ! $llms, $llms ? __( 'An llms.txt file in your WordPress folder takes priority. Delete it to let SearchLift manage llms.txt.', 'searchlift' ) : __( 'llms.txt is published by SearchLift.', 'searchlift' ) );
		self::row( $tracker, $tracker ? __( 'Visitor tracking is installed.', 'searchlift' ) : __( 'Visitor tracking turns on as soon as SearchLift finishes connecting.', 'searchlift' ) );
		echo '</ul>';

		echo '<p><a class="button button-primary" href="' . esc_url( SEARCHLIFT_APP . '/app/dashboard' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open SearchLift', 'searchlift' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="searchlift_disconnect" />';
		wp_nonce_field( 'searchlift_disconnect' );
		submit_button( __( 'Disconnect', 'searchlift' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}
}
