<?php
/**
 * The REST routes SearchLift calls, under /searchlift/v1/.
 *
 * Every route except the handshake needs a request signed by SearchLift (see
 * class-searchlift-auth.php), and each checks that the administrator who connected the site still
 * holds the capability its one job needs: editing a page or post for its SEO fields, writing and
 * publishing posts for articles, and managing options for robots.txt, llms.txt, the tracker and
 * disconnecting. SearchLift never uses WordPress's own REST routes, so it cannot reach users,
 * plugins, themes or settings.
 *
 * @package SearchLift
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes.
 */
class SearchLift_Api {

	const NS       = 'searchlift/v1';
	// What SearchLift works on: live, draft, waiting and scheduled content. Never private or trashed.
	const STATUSES = array( 'publish', 'draft', 'pending', 'future' );
	const PER_PAGE = 100;

	/**
	 * Register the routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Signed, and the connecting administrator may still write posts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_read_site( $request ) {
		return SearchLift_Auth::permit( $request, 'edit_posts' );
	}

	/**
	 * Signed, and the connecting administrator still manages this site's settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_manage( $request ) {
		return SearchLift_Auth::permit( $request, 'manage_options' );
	}

	/**
	 * Signed, and the connecting administrator may edit the page or post the route names.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_edit_item( $request ) {
		return SearchLift_Auth::permit( $request, 'edit_post', self::id_of( $request ) );
	}

	/**
	 * The page or post id in the route itself (/seo/12), never one sent as a parameter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return int
	 */
	private static function id_of( $request ) {
		$params = $request->get_url_params();
		return isset( $params['id'] ) ? absint( $params['id'] ) : 0;
	}

	/**
	 * Listing pages needs the right to edit every page; listing posts, every post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_list_items( $request ) {
		return SearchLift_Auth::permit( $request, 'page' === self::post_type( $request ) ? 'edit_others_pages' : 'edit_others_posts' );
	}

	/**
	 * Writing an article needs the right to write posts, and also to publish them when it goes live
	 * at once.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_create_post( $request ) {
		$allowed = SearchLift_Auth::permit( $request, 'edit_posts' );
		if ( true !== $allowed ) {
			return $allowed;
		}
		$params = $request->get_json_params();
		$status = is_array( $params ) && isset( $params['status'] ) ? (string) $params['status'] : 'draft';
		return 'publish' === $status && ! user_can( SearchLift_Auth::user(), 'publish_posts' ) ? SearchLift_Auth::forbidden() : true;
	}

	/**
	 * Publishing a draft needs the right to publish posts and to edit that one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_publish_post( $request ) {
		$allowed = self::can_edit_item( $request );
		if ( true !== $allowed ) {
			return $allowed;
		}
		return user_can( SearchLift_Auth::user(), 'publish_posts' ) ? true : SearchLift_Auth::forbidden();
	}

	/**
	 * Route table.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/handshake',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'SearchLift_Auth', 'handshake' ),
				// Public on purpose: it is guarded by its own one-time code, which only an
				// administrator's click on Connect can create, and all it does is hand out the key.
				'permission_callback' => '__return_true',
				'args'                => array(
					'code' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => array( __CLASS__, 'can_read_site' ),
			)
		);
		register_rest_route(
			self::NS,
			'/items',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'list_items' ),
				'permission_callback' => array( __CLASS__, 'can_list_items' ),
				'args'                => array(
					'type'     => array(
						'type'    => 'string',
						'enum'    => array( 'pages', 'posts' ),
						'default' => 'pages',
					),
					'status'   => array(
						'type'    => 'string',
						'default' => 'publish',
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::PER_PAGE,
						'default' => 10,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/items/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_item' ),
				'permission_callback' => array( __CLASS__, 'can_edit_item' ),
			)
		);
		register_rest_route(
			self::NS,
			'/categories',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'categories' ),
				'permission_callback' => array( __CLASS__, 'can_read_site' ),
			)
		);
		register_rest_route(
			self::NS,
			'/posts',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_post' ),
				'permission_callback' => array( __CLASS__, 'can_create_post' ),
			)
		);
		register_rest_route(
			self::NS,
			'/posts/(?P<id>\d+)/publish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'publish_post' ),
				'permission_callback' => array( __CLASS__, 'can_publish_post' ),
			)
		);
		register_rest_route(
			self::NS,
			'/seo/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_seo' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'set_seo' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/robots',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'set_robots' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/llms',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'set_llms' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/config',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'set_config' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/connection',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'disconnect' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * Name, addresses and the settings page of this site.
	 *
	 * @return array
	 */
	public static function site_facts() {
		return array(
			'name'        => get_bloginfo( 'name' ),
			'description' => get_bloginfo( 'description' ),
			'home'        => home_url( '/' ),
			'rest'        => get_rest_url(),
			'admin'       => admin_url( 'options-general.php?page=searchlift' ),
		);
	}

	/**
	 * What SearchLift can do on this site right now.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		$user = SearchLift_Auth::user();
		return rest_ensure_response(
			array_merge(
				self::site_facts(),
				array(
					'ok'               => true,
					'version'          => SEARCHLIFT_VERSION,
					'wordpress'        => get_bloginfo( 'version' ),
					'seo_plugin'       => SearchLift_Seo::active_plugin(),
					'seo_plugin_label' => SearchLift_Seo::plugin_label(),
					'user'             => $user ? $user->display_name : '',
					'can_edit'         => $user && user_can( $user, 'edit_others_posts' ) && user_can( $user, 'edit_others_pages' ),
					'can_publish'      => $user && user_can( $user, 'publish_posts' ),
					'can_manage'       => $user && user_can( $user, 'manage_options' ),
					'public'           => (bool) get_option( 'blog_public' ),
					'robots_file'      => SearchLift_Site::physical_file( 'robots.txt' ),
					'llms_file'        => SearchLift_Site::physical_file( 'llms.txt' ),
					'tracker'          => '' !== SearchLift_Site::tracker_key(),
				)
			)
		);
	}

	/**
	 * Which post type a listing asks for.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function post_type( $request ) {
		return 'posts' === $request['type'] ? 'post' : 'page';
	}

	/**
	 * One page or post, with the same field names WordPress's own REST API uses.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private static function item_row( $post ) {
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'link'     => get_permalink( $post ),
			'slug'     => $post->post_name,
			'status'   => $post->post_status,
			'date'     => mysql_to_rfc3339( $post->post_date ),
			'modified' => mysql_to_rfc3339( $post->post_modified ),
			'title'    => array( 'rendered' => get_the_title( $post ) ),
			'excerpt'  => array( 'rendered' => post_password_required( $post ) ? '' : get_the_excerpt( $post ) ),
		);
	}

	/**
	 * Pages or posts, newest first, a page at a time. Each row is checked on its own: one the person
	 * who connected SearchLift may not edit is left out. The paging headers still follow the query,
	 * so the pages after a shortened one are not skipped.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_items( $request ) {
		$statuses = array_values( array_intersect( self::STATUSES, array_map( 'trim', explode( ',', (string) $request['status'] ) ) ) );
		$query    = new WP_Query(
			array(
				'post_type'           => self::post_type( $request ),
				'post_status'         => $statuses ? $statuses : array( 'publish' ),
				'posts_per_page'      => max( 1, min( self::PER_PAGE, (int) $request['per_page'] ) ),
				'paged'               => max( 1, (int) $request['page'] ),
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
			)
		);
		$user     = SearchLift_Auth::user();
		$rows     = array();
		foreach ( $query->posts as $post ) {
			if ( $user && user_can( $user, 'edit_post', $post->ID ) ) {
				$rows[] = self::item_row( $post );
			}
		}
		$response = rest_ensure_response( $rows );
		$response->header( 'X-WP-Total', (string) (int) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (string) (int) $query->max_num_pages );
		return $response;
	}

	/**
	 * One page or post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_item( $request ) {
		$post = self::post_of( $request );
		return is_wp_error( $post ) ? $post : rest_ensure_response( self::item_row( $post ) );
	}

	/**
	 * Blog categories, for choosing where an article goes.
	 *
	 * @return WP_REST_Response
	 */
	public static function categories() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'number'     => self::PER_PAGE,
			)
		);
		$rows  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$rows[] = array(
				'id'   => $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
			);
		}
		$response = rest_ensure_response( $rows );
		$response->header( 'X-WP-Total', (string) count( $rows ) );
		$response->header( 'X-WP-TotalPages', '1' );
		return $response;
	}

	/**
	 * Save an article SearchLift wrote, as a draft or published, under the name of the administrator
	 * who connected the site. The article goes through WordPress's standard post HTML filter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_post( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$text   = function ( $name ) use ( $params ) {
			return isset( $params[ $name ] ) && is_string( $params[ $name ] ) ? $params[ $name ] : '';
		};
		$title  = sanitize_text_field( $text( 'title' ) );
		if ( '' === $title ) {
			return new WP_Error( 'searchlift_no_title', __( 'An article needs a title.', 'searchlift' ), array( 'status' => 400 ) );
		}
		$user = SearchLift_Auth::user();
		$post = array(
			'post_type'    => 'post',
			'post_status'  => 'publish' === $text( 'status' ) ? 'publish' : 'draft',
			'post_author'  => $user ? $user->ID : 0,
			'post_title'   => $title,
			'post_content' => wp_kses_post( $text( 'content' ) ),
			'post_excerpt' => sanitize_textarea_field( $text( 'excerpt' ) ),
		);
		if ( '' !== $text( 'slug' ) ) {
			$post['post_name'] = sanitize_title( $text( 'slug' ) );
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return rest_ensure_response( self::item_row( get_post( $id ) ) );
	}

	/**
	 * Publish a draft article.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish_post( $request ) {
		$post = self::post_of( $request );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'post' !== $post->post_type ) {
			return new WP_Error( 'searchlift_not_a_post', __( 'Only blog posts can be published this way.', 'searchlift' ), array( 'status' => 400 ) );
		}
		if ( 'publish' !== $post->post_status ) {
			$done = wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return rest_ensure_response( self::item_row( get_post( $post->ID ) ) );
	}

	/**
	 * The page or post a request names. Only content visitors can be shown (pages, posts and other
	 * public content), and only while it is live, a draft, waiting for review or scheduled: never
	 * private content, and never things like menus, templates or orders that are stored the same way.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Post|WP_Error
	 */
	private static function post_of( $request ) {
		$id   = self::id_of( $request );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! is_post_type_viewable( $post->post_type ) || ! in_array( $post->post_status, self::STATUSES, true ) ) {
			return new WP_Error( 'searchlift_not_found', __( 'No such page or post.', 'searchlift' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	/**
	 * Title, description and schema of one page or post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_seo( $request ) {
		$post = self::post_of( $request );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return rest_ensure_response( SearchLift_Seo::read( $post->ID ) );
	}

	/**
	 * Set title, description and/or schema on one page or post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_seo( $request ) {
		$post = self::post_of( $request );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$params = $request->get_json_params();
		$fields = array();
		foreach ( array( 'title', 'description', 'jsonld' ) as $name ) {
			if ( is_array( $params ) && array_key_exists( $name, $params ) ) {
				$fields[ $name ] = $params[ $name ];
			}
		}
		$done = SearchLift_Seo::write( $post->ID, $fields );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return rest_ensure_response( array_merge( array( 'ok' => true ), SearchLift_Seo::read( $post->ID ) ) );
	}

	/**
	 * Store a site file and report whether visitors will get it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $option  Option the file is kept in.
	 * @param string          $name    File name.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function set_file( $request, $option, $name ) {
		$params = $request->get_json_params();
		$value  = is_array( $params ) && array_key_exists( 'content', $params ) ? $params['content'] : null;
		$done   = SearchLift_Site::store_file( $option, $value );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$shadowed = SearchLift_Site::physical_file( $name );
		return rest_ensure_response(
			array(
				'ok'       => true,
				// A real file of the same name is what visitors get, whatever is stored here.
				'served'   => ! $shadowed,
				'shadowed' => $shadowed,
				'url'      => home_url( '/' . $name ),
			)
		);
	}

	/**
	 * Publish robots.txt.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_robots( $request ) {
		return self::set_file( $request, SearchLift_Site::ROBOTS_OPTION, 'robots.txt' );
	}

	/**
	 * Publish llms.txt.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_llms( $request ) {
		return self::set_file( $request, SearchLift_Site::LLMS_OPTION, 'llms.txt' );
	}

	/**
	 * Settings SearchLift hands the site: the tracking key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_config( $request ) {
		$params = $request->get_json_params();
		if ( is_array( $params ) && array_key_exists( 'tracker_key', $params ) ) {
			$key = is_string( $params['tracker_key'] ) ? $params['tracker_key'] : '';
			if ( '' === $key ) {
				delete_option( SearchLift_Site::TRACKER_OPTION );
			} elseif ( SearchLift_Site::valid_token( $key ) ) {
				update_option( SearchLift_Site::TRACKER_OPTION, $key, false );
			} else {
				return new WP_Error( 'searchlift_bad_tracker', __( 'That tracking key is not valid.', 'searchlift' ), array( 'status' => 400 ) );
			}
		}
		return rest_ensure_response(
			array(
				'ok'      => true,
				'tracker' => '' !== SearchLift_Site::tracker_key(),
			)
		);
	}

	/**
	 * SearchLift disconnected this site from its side.
	 *
	 * @return WP_REST_Response
	 */
	public static function disconnect() {
		SearchLift_Auth::forget();
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
