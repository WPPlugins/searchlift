<?php
/**
 * Plugin Name:       SearchLift
 * Plugin URI:        https://trysearchlift.com/integrations/wordpress
 * Description:       Connects your site to SearchLift, so the SEO titles, meta descriptions, schema, robots.txt and llms.txt it writes for you go live on your pages and posts, and its visitor tracking is installed for you.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Dude Lemon
 * Author URI:        https://dudelemon.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       searchlift
 *
 * @package SearchLift
 */

defined( 'ABSPATH' ) || exit;

define( 'SEARCHLIFT_VERSION', '1.0.0' );
define( 'SEARCHLIFT_FILE', __FILE__ );
// The SearchLift app: where Connect sends the site owner, and where the tracking script is served from.
define( 'SEARCHLIFT_APP', 'https://searchlift.dudelemon.cloud' );

require_once __DIR__ . '/includes/class-searchlift-auth.php';
require_once __DIR__ . '/includes/class-searchlift-seo.php';
require_once __DIR__ . '/includes/class-searchlift-site.php';
require_once __DIR__ . '/includes/class-searchlift-api.php';

SearchLift_Seo::init();
SearchLift_Site::init();
SearchLift_Api::init();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-searchlift-admin.php';
	SearchLift_Admin::init();
}
