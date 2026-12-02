<?php
/**
 * Plugin Name:       Aether SEO
 * Plugin URI:        https://www.aetherseoplugin.com/
 * Description:       SEO and Generative Engine Optimization in one lightweight plugin: titles, meta, schema, sitemaps, llms.txt, redirects, AI crawler controls and content scores for Google and AI search.
 * Version:           0.2.13
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            8blocks
 * Author URI:        https://8blocks.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aether-seo
 *
 * @package AetherSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'AETHER_SEO_VERSION', '0.2.13' );
define( 'AETHER_SEO_FILE', __FILE__ );
define( 'AETHER_SEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'AETHER_SEO_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Aether SEO needs PHP 7.4 or newer.', 'aether-seo' ) . '</p></div>';
		}
	);
	return;
}

require AETHER_SEO_PATH . 'src/bootstrap.php';

register_activation_hook( __FILE__, array( '\AetherSEO\Core\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\AetherSEO\Core\Install', 'deactivate' ) );
