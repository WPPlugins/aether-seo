<?php
/**
 * Admin notices: another SEO plugin is active, a physical robots.txt hides
 * ours, or the site is hidden from search engines.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Core\Compat;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Robots\Robots;

defined( 'ABSPATH' ) || exit;

class Notices {

	public static function register() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			return;
		}
		$screen = get_current_screen();
		$ours   = $screen && false !== strpos( (string) $screen->id, 'aether-seo' );
		$other  = Compat::other_seo();
		if ( $other && ! Options::get( 'force_output' ) && ( $ours || 'plugins' === $screen->base ) ) {
			$tools = admin_url( 'admin.php?page=aether-seo-tools' );
			echo '<div class="notice notice-warning"><p>';
			/* translators: %s: other SEO plugin. */
			echo esc_html( sprintf( __( 'Aether SEO: %s is active, so Aether is not printing titles, meta, schema or sitemaps (two plugins would print everything twice). Redirects, llms.txt and robots.txt still work.', 'aether-seo' ), $other[0] ) ) . ' ';
			echo '<a href="' . esc_url( $tools ) . '">' . esc_html__( 'Import its data, then deactivate it', 'aether-seo' ) . '</a>';
			echo '</p></div>';
		}
		if ( ! $ours ) {
			return;
		}
		if ( Modules::on( 'robots' ) && Robots::physical_file() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'A robots.txt file exists in the WordPress folder, so the server sends that file and Aether SEO\'s robots.txt rules are not used. Delete or rename the file to use the rules set here.', 'aether-seo' ) . '</p></div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'This site asks search engines not to index it (Settings → Reading). Sitemaps and llms.txt are switched off until that box is unticked.', 'aether-seo' ) . ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Reading settings', 'aether-seo' ) . '</a></p></div>';
		}
	}
}
