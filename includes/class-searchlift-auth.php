<?php
/**
 * How SearchLift proves who it is to this site.
 *
 * Connecting: the site owner clicks Connect in Settings > SearchLift. The plugin stores a one-time
 * code (hashed) for 15 minutes and sends the owner to the SearchLift app with it. Once the owner
 * confirms there, SearchLift's server posts the code back to /searchlift/v1/handshake and receives
 * the site key in the reply. The key never travels in a URL.
 *
 * Every later request from SearchLift is signed with that key: an HMAC-SHA256 over the time, a
 * random one-time value, the method, the REST route, every query parameter and a hash of the body,
 * sent in X-SearchLift-Time, X-SearchLift-Nonce and X-SearchLift-Signature. Changing any part of a
 * request breaks the signature, a request older than five minutes is refused, and each one-time
 * value is accepted once, so a copied request cannot be sent again.
 *
 * A signed request signs nobody in. It is accepted only by the plugin's own routes under
 * /searchlift/v1/, each of which does one SearchLift job and checks, every time, that the
 * administrator who connected the site still holds the capability that job needs. The rest of the
 * WordPress REST API (users, plugins, settings and so on) treats a SearchLift request like any
 * signed-out visitor.
 *
 * @package SearchLift
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site key, connect codes and request signatures.
 */
class SearchLift_Auth {

	const KEY_OPTION       = 'searchlift_key';
	const USER_OPTION      = 'searchlift_user';
	const CONNECTED_OPTION = 'searchlift_connected_at';
	const CODE_TRANSIENT   = 'searchlift_connect';
	const NONCE_TRANSIENT  = 'searchlift_nonce_';
	const WINDOW           = 300;

	/**
	 * Whether this site holds a SearchLift key.
	 *
	 * @return bool
	 */
	public static function connected() {
		return '' !== (string) get_option( self::KEY_OPTION, '' );
	}

	/**
	 * The administrator who connected the site, or null.
	 *
	 * @return WP_User|null
	 */
	public static function user() {
		$user_id = (int) get_option( self::USER_OPTION, 0 );
		$user    = $user_id ? get_user_by( 'id', $user_id ) : false;
		return $user ? $user : null;
	}

	/**
	 * The signature SearchLift sends for a request.
	 *
	 * @param string $key    Site key.
	 * @param string $time   Unix time the request was signed at.
	 * @param string $nonce  Random one-time value.
	 * @param string $method HTTP method, upper case.
	 * @param string $route  REST route, for example /searchlift/v1/status.
	 * @param string $query  Query parameters, as query_string() writes them.
	 * @param string $body   Raw request body.
	 * @return string
	 */
	public static function sign( $key, $time, $nonce, $method, $route, $query, $body ) {
		return hash_hmac( 'sha256', "v2\n" . $time . "\n" . $nonce . "\n" . $method . "\n" . $route . "\n" . $query . "\n" . hash( 'sha256', $body ), $key );
	}

	/**
	 * Every query parameter of a request in one fixed form: sorted by name, each name and value
	 * percent-encoded (RFC 3986) and joined with "&". The rest_route parameter is left out, since
	 * the route is signed on its own.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string|null Null when a parameter is not a single value.
	 */
	public static function query_string( $request ) {
		$params = $request->get_query_params();
		unset( $params['rest_route'] );
		ksort( $params, SORT_STRING );
		$pairs = array();
		foreach ( $params as $name => $value ) {
			if ( ! is_scalar( $value ) ) {
				return null;
			}
			$pairs[] = rawurlencode( (string) $name ) . '=' . rawurlencode( (string) $value );
		}
		return implode( '&', $pairs );
	}

	/**
	 * Whether a request carries a valid, fresh SearchLift signature that has not been used before.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function check_signature( $request ) {
		$signature = (string) $request->get_header( 'X-SearchLift-Signature' );
		if ( '' === $signature ) {
			return new WP_Error( 'searchlift_unsigned', __( 'This request was not signed by SearchLift.', 'searchlift' ), array( 'status' => 401 ) );
		}
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' === $key ) {
			return new WP_Error( 'searchlift_not_connected', __( 'This site is not connected to SearchLift.', 'searchlift' ), array( 'status' => 401 ) );
		}
		$time = (string) $request->get_header( 'X-SearchLift-Time' );
		if ( '' === $time || ! ctype_digit( $time ) || abs( time() - (int) $time ) > self::WINDOW ) {
			return new WP_Error( 'searchlift_stale_request', __( 'The SearchLift request has expired.', 'searchlift' ), array( 'status' => 401 ) );
		}
		$nonce = (string) $request->get_header( 'X-SearchLift-Nonce' );
		$query = self::query_string( $request );
		if ( strlen( $nonce ) < 16 || strlen( $nonce ) > 64 || ! ctype_alnum( $nonce ) || null === $query ) {
			return new WP_Error( 'searchlift_bad_signature', __( 'The SearchLift signature does not match.', 'searchlift' ), array( 'status' => 401 ) );
		}
		$route  = untrailingslashit( $request->get_route() );
		$expect = self::sign( $key, $time, $nonce, strtoupper( $request->get_method() ), '' === $route ? '/' : $route, $query, (string) $request->get_body() );
		if ( ! hash_equals( $expect, $signature ) ) {
			return new WP_Error( 'searchlift_bad_signature', __( 'The SearchLift signature does not match.', 'searchlift' ), array( 'status' => 401 ) );
		}
		// One use only. Kept a little longer than a request stays fresh on either side of now.
		if ( false !== get_transient( self::NONCE_TRANSIENT . $nonce ) ) {
			return new WP_Error( 'searchlift_replayed', __( 'This SearchLift request was already used.', 'searchlift' ), array( 'status' => 401 ) );
		}
		set_transient( self::NONCE_TRANSIENT . $nonce, 1, 2 * self::WINDOW + MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * A signed request, allowed only while the administrator who connected the site still holds
	 * the capability the job needs. Call it once per request: it uses up the request's one-time value.
	 *
	 * @param WP_REST_Request $request    Request.
	 * @param string          $capability Capability, for example manage_options or edit_post.
	 * @param int|null        $object_id  Post the capability is checked against, if any.
	 * @return true|WP_Error
	 */
	public static function permit( $request, $capability, $object_id = null ) {
		$signed = self::check_signature( $request );
		if ( is_wp_error( $signed ) ) {
			return $signed;
		}
		$user = self::user();
		if ( ! $user ) {
			return new WP_Error( 'searchlift_user_missing', __( 'The administrator who connected SearchLift no longer exists. Connect again from Settings > SearchLift.', 'searchlift' ), array( 'status' => 403 ) );
		}
		$allowed = null === $object_id ? user_can( $user, $capability ) : user_can( $user, $capability, $object_id );
		return $allowed ? true : self::forbidden();
	}

	/**
	 * The refusal when the person who connected the site may not do something.
	 *
	 * @return WP_Error
	 */
	public static function forbidden() {
		return new WP_Error( 'searchlift_forbidden', __( 'The person who connected SearchLift is not allowed to do this on this site any more. An administrator can connect again from Settings > SearchLift.', 'searchlift' ), array( 'status' => 403 ) );
	}

	/**
	 * Start a connection: a one-time code, kept hashed for 15 minutes.
	 *
	 * @param int $user_id The administrator connecting the site.
	 * @return string The code, for the trip to the SearchLift app.
	 */
	public static function start_connect( $user_id ) {
		$code = wp_generate_password( 40, false, false );
		set_transient(
			self::CODE_TRANSIENT,
			array(
				'hash' => hash( 'sha256', $code ),
				'user' => (int) $user_id,
			),
			15 * MINUTE_IN_SECONDS
		);
		return $code;
	}

	/**
	 * SearchLift's server trades the one-time code for the site key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handshake( $request ) {
		$code    = (string) $request->get_param( 'code' );
		$pending = get_transient( self::CODE_TRANSIENT );
		if ( '' === $code || ! is_array( $pending ) || empty( $pending['hash'] ) || ! hash_equals( (string) $pending['hash'], hash( 'sha256', $code ) ) ) {
			return new WP_Error( 'searchlift_bad_code', __( 'This connection link has expired. Click Connect in Settings > SearchLift again.', 'searchlift' ), array( 'status' => 403 ) );
		}
		// One use only: a second try with the same code is refused.
		delete_transient( self::CODE_TRANSIENT );
		$key = bin2hex( random_bytes( 32 ) );
		update_option( self::KEY_OPTION, $key, false );
		update_option( self::USER_OPTION, (int) $pending['user'], false );
		update_option( self::CONNECTED_OPTION, time(), false );
		return rest_ensure_response(
			array(
				'ok'      => true,
				'key'     => $key,
				'version' => SEARCHLIFT_VERSION,
				'site'    => SearchLift_Api::site_facts(),
			)
		);
	}

	/**
	 * Drop the key, so SearchLift can no longer make changes. What it already changed stays.
	 */
	public static function forget() {
		delete_option( self::KEY_OPTION );
		delete_option( self::USER_OPTION );
		delete_option( self::CONNECTED_OPTION );
		delete_option( SearchLift_Site::TRACKER_OPTION );
		delete_transient( self::CODE_TRANSIENT );
	}
}
