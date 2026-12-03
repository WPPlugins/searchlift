<?php
/**
 * Deleting the plugin removes everything it stored. Titles and descriptions it copied into an SEO
 * plugin's own fields belong to that plugin now, and stay.
 *
 * @package SearchLift
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'searchlift_key', 'searchlift_user', 'searchlift_connected_at', 'searchlift_tracker', 'searchlift_llms', 'searchlift_robots' ) as $searchlift_option ) {
	delete_option( $searchlift_option );
}
delete_transient( 'searchlift_connect' );
foreach ( array( '_searchlift_title', '_searchlift_description', '_searchlift_jsonld' ) as $searchlift_meta ) {
	delete_post_meta_by_key( $searchlift_meta );
}
