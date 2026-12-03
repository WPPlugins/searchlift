<?php
/**
 * SEO titles, meta descriptions and schema that SearchLift sets on a page or post.
 *
 * SearchLift's values live in the plugin's own post meta, so they are the same whichever SEO plugin
 * the site runs. They go live two ways:
 *  - copied into the active SEO plugin's own fields (Yoast SEO, Rank Math, SEOPress, Jetpack), so
 *    the owner sees them in that plugin's box on the edit screen;
 *  - and passed through that plugin's output filters (and WordPress's own title when no SEO plugin
 *    is active), so the page shows them even where a plugin caches its own copy.
 * Schema is printed in the page head as JSON-LD.
 *
 * @package SearchLift
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-page SEO values and their output.
 */
class SearchLift_Seo {

	const TITLE       = '_searchlift_title';
	const DESCRIPTION = '_searchlift_description';
	const JSONLD      = '_searchlift_jsonld';

	const MAX_TITLE       = 300;
	const MAX_DESCRIPTION = 1000;
	const MAX_JSONLD      = 102400;

	/**
	 * The fields each SEO plugin stores its own title and description in.
	 * All in One SEO keeps them in its own table, so it is served through its filters only.
	 *
	 * @var array
	 */
	private static $plugins = array(
		'yoast'    => array(
			'label'       => 'Yoast SEO',
			'title'       => '_yoast_wpseo_title',
			'description' => '_yoast_wpseo_metadesc',
		),
		'rankmath' => array(
			'label'       => 'Rank Math',
			'title'       => 'rank_math_title',
			'description' => 'rank_math_description',
		),
		'seopress' => array(
			'label'       => 'SEOPress',
			'title'       => '_seopress_titles_title',
			'description' => '_seopress_titles_desc',
		),
		'aioseo'   => array(
			'label'       => 'All in One SEO',
			'title'       => '',
			'description' => '',
		),
		'jetpack'  => array(
			'label'       => 'Jetpack SEO',
			'title'       => 'jetpack_seo_html_title',
			'description' => 'advanced_seo_description',
		),
	);

	/**
	 * Hook the output.
	 */
	public static function init() {
		// The page title, whatever produces it: WordPress itself, or an SEO plugin through it.
		add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_document_title' ), 999 );
		// Each SEO plugin's own output.
		add_filter( 'wpseo_title', array( __CLASS__, 'filter_title' ), 999 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'filter_description' ), 999 );
		add_filter( 'rank_math/frontend/title', array( __CLASS__, 'filter_title' ), 999 );
		add_filter( 'rank_math/frontend/description', array( __CLASS__, 'filter_description' ), 999 );
		add_filter( 'seopress_titles_title', array( __CLASS__, 'filter_title' ), 999 );
		add_filter( 'seopress_titles_desc', array( __CLASS__, 'filter_description' ), 999 );
		add_filter( 'aioseo_title', array( __CLASS__, 'filter_title' ), 999 );
		add_filter( 'aioseo_description', array( __CLASS__, 'filter_description' ), 999 );
		add_action( 'wp_head', array( __CLASS__, 'print_head' ), 2 );
	}

	/**
	 * The SEO plugin running on this site, or '' when there is none.
	 *
	 * @return string
	 */
	public static function active_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		if ( function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}
		if ( class_exists( 'Jetpack' ) && method_exists( 'Jetpack', 'is_module_active' ) && Jetpack::is_module_active( 'seo-tools' ) ) {
			return 'jetpack';
		}
		return '';
	}

	/**
	 * The active SEO plugin's name, or '' when there is none.
	 *
	 * @return string
	 */
	public static function plugin_label() {
		$plugin = self::active_plugin();
		return '' === $plugin ? '' : self::$plugins[ $plugin ]['label'];
	}

	/**
	 * The page or post this front-end request shows, or 0.
	 *
	 * @return int
	 */
	private static function current_id() {
		if ( is_singular() ) {
			return (int) get_queried_object_id();
		}
		// The page chosen as the posts page is listed in SearchLift like any other page.
		if ( is_home() && ! is_front_page() ) {
			return (int) get_option( 'page_for_posts' );
		}
		return 0;
	}

	/**
	 * One of SearchLift's values for the current page, or ''.
	 *
	 * @param string $key Meta key.
	 * @return string
	 */
	private static function current( $key ) {
		$id = self::current_id();
		return $id ? (string) get_post_meta( $id, $key, true ) : '';
	}

	/**
	 * Title shown in the browser tab and to search engines.
	 *
	 * @param string $title Title so far.
	 * @return string
	 */
	public static function filter_document_title( $title ) {
		$ours = self::current( self::TITLE );
		return '' === $ours ? $title : $ours;
	}

	/**
	 * Title an SEO plugin prints.
	 *
	 * @param mixed $title Title so far.
	 * @return mixed
	 */
	public static function filter_title( $title ) {
		$ours = self::current( self::TITLE );
		return '' === $ours ? $title : $ours;
	}

	/**
	 * Meta description an SEO plugin prints.
	 *
	 * @param mixed $description Description so far.
	 * @return mixed
	 */
	public static function filter_description( $description ) {
		$ours = self::current( self::DESCRIPTION );
		return '' === $ours ? $description : $ours;
	}

	/**
	 * The meta description when no SEO plugin prints one, and the schema.
	 */
	public static function print_head() {
		$id = self::current_id();
		if ( ! $id ) {
			return;
		}
		$description = (string) get_post_meta( $id, self::DESCRIPTION, true );
		if ( '' !== $description && '' === self::active_plugin() ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		$jsonld = (string) get_post_meta( $id, self::JSONLD, true );
		if ( '' !== $jsonld ) {
			$data = json_decode( $jsonld );
			if ( null !== $data ) {
				// JSON_HEX_TAG and JSON_HEX_AMP keep "<", ">" and "&" out of the script element, so no
				// value can close it.
				wp_print_inline_script_tag(
					wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					array(
						'type'  => 'application/ld+json',
						'class' => 'searchlift-schema',
					)
				);
			}
		}
	}

	/**
	 * What SearchLift has set on a page or post, with the SEO plugin's own values where SearchLift
	 * has set none.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function read( $post_id ) {
		$plugin = self::active_plugin();
		$fields = '' === $plugin ? null : self::$plugins[ $plugin ];
		$title  = (string) get_post_meta( $post_id, self::TITLE, true );
		$desc   = (string) get_post_meta( $post_id, self::DESCRIPTION, true );
		if ( '' === $title && $fields && '' !== $fields['title'] ) {
			$title = (string) get_post_meta( $post_id, $fields['title'], true );
		}
		if ( '' === $desc && $fields && '' !== $fields['description'] ) {
			$desc = (string) get_post_meta( $post_id, $fields['description'], true );
		}
		$jsonld = (string) get_post_meta( $post_id, self::JSONLD, true );
		return array(
			'id'          => (int) $post_id,
			'title'       => '' === $title ? null : $title,
			'description' => '' === $desc ? null : $desc,
			'jsonld'      => '' === $jsonld ? null : $jsonld,
			'seo_plugin'  => '' === $plugin ? null : $plugin,
		);
	}

	/**
	 * Set SearchLift's values on a page or post. Only the fields present are changed; an empty or
	 * null value removes it.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $fields  title, description and/or jsonld.
	 * @return true|WP_Error
	 */
	public static function write( $post_id, $fields ) {
		$plugin = self::active_plugin();
		$native = '' === $plugin ? null : self::$plugins[ $plugin ];
		$jsonld = null;
		if ( array_key_exists( 'jsonld', $fields ) ) {
			$jsonld = self::clean_jsonld( $fields['jsonld'] );
			if ( is_wp_error( $jsonld ) ) {
				return $jsonld;
			}
		}
		if ( array_key_exists( 'title', $fields ) ) {
			self::put( $post_id, self::TITLE, self::clean_line( $fields['title'], self::MAX_TITLE ), $native ? $native['title'] : '' );
		}
		if ( array_key_exists( 'description', $fields ) ) {
			self::put( $post_id, self::DESCRIPTION, self::clean_line( $fields['description'], self::MAX_DESCRIPTION ), $native ? $native['description'] : '' );
		}
		if ( null !== $jsonld ) {
			self::put( $post_id, self::JSONLD, $jsonld, '' );
		}
		clean_post_cache( $post_id );
		return true;
	}

	/**
	 * Store one value, and copy it into the SEO plugin's own field.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $key        SearchLift's meta key.
	 * @param string $value      New value; '' removes it.
	 * @param string $native_key The SEO plugin's meta key, or ''.
	 */
	private static function put( $post_id, $key, $value, $native_key ) {
		$before = (string) get_post_meta( $post_id, $key, true );
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		if ( '' === $native_key ) {
			return;
		}
		if ( '' !== $value ) {
			update_post_meta( $post_id, $native_key, wp_slash( $value ) );
			return;
		}
		// Removing: clear the plugin's field only while it still holds what SearchLift put there, so
		// a value the owner typed in later is left alone.
		if ( '' !== $before && (string) get_post_meta( $post_id, $native_key, true ) === $before ) {
			delete_post_meta( $post_id, $native_key );
		}
	}

	/**
	 * One line of plain text, trimmed to a length.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Most characters kept.
	 * @return string
	 */
	private static function clean_line( $value, $max ) {
		if ( null === $value || is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$line = sanitize_text_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $line, 0, $max ) : substr( $line, 0, $max );
	}

	/**
	 * Schema as a JSON string, or '' to remove it.
	 *
	 * @param mixed $value JSON text, or already-decoded JSON.
	 * @return string|WP_Error
	 */
	private static function clean_jsonld( $value ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$value = wp_json_encode( $value );
		}
		$text = trim( (string) $value );
		if ( strlen( $text ) > self::MAX_JSONLD ) {
			return new WP_Error( 'searchlift_schema_too_large', __( 'The schema is too large.', 'searchlift' ), array( 'status' => 400 ) );
		}
		$data = json_decode( $text );
		if ( null === $data || ( ! is_array( $data ) && ! is_object( $data ) ) ) {
			return new WP_Error( 'searchlift_schema_invalid', __( 'The schema is not valid JSON.', 'searchlift' ), array( 'status' => 400 ) );
		}
		return (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
