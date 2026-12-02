<?php
/**
 * Staging guard: on a staging, development or local copy of a site, search
 * engines and AI crawlers are kept out (noindex on every page, Disallow: /
 * in robots.txt, no sitemaps, llms.txt or IndexNow) so a copy never
 * competes with the live site. "Automatic" trusts WordPress's environment
 * type and hosts that only staging copies use; it can be forced on or off.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Staging {

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ), 0 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** @return string Why this looks like a staging copy, or '' (live site). */
	public static function reason() {
		$mode = (string) Options::get( 'staging', 'auto' );
		if ( 'off' === $mode ) {
			return '';
		}
		if ( 'on' === $mode ) {
			return __( 'Staging mode is switched on in the settings.', 'aether-seo' );
		}
		$env = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		if ( in_array( $env, array( 'staging', 'development', 'local' ), true ) ) {
			/* translators: %s: environment type. */
			return sprintf( __( 'WordPress reports this as a %s environment (WP_ENVIRONMENT_TYPE).', 'aether-seo' ), $env );
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		/**
		 * Host endings used only by staging and local copies.
		 *
		 * @param string[] $suffixes Suffixes.
		 */
		$suffixes = (array) apply_filters( 'aether_seo_staging_hosts', array( '.kinsta.cloud', '.flywheelstaging.com', '.wpstagecoach.com', '.instawp.xyz', '.instawp.co', '.tastewp.com', '.wpsandbox.pro', '.local', '.localhost', '.test', '.invalid' ) );
		foreach ( $suffixes as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				/* translators: %s: host name. */
				return sprintf( __( 'The address %s belongs to a staging or local host.', 'aether-seo' ), $host );
			}
		}
		if ( preg_match( '/^(dev|test)-[^.]+\.pantheonsite\.io$/', $host ) || 'localhost' === $host ) {
			/* translators: %s: host name. */
			return sprintf( __( 'The address %s belongs to a staging or local host.', 'aether-seo' ), $host );
		}
		return '';
	}

	/** @return bool Keep crawlers out. */
	public static function active() {
		return '' !== self::reason() && (bool) apply_filters( 'aether_seo_staging', true );
	}

	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 999 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 999 );
		add_filter( 'aether_seo_module', array( __CLASS__, 'modules' ), 10, 2 );
		add_filter( 'aether_seo_indexnow_reachable', '__return_false' );
		add_action( 'send_headers', array( __CLASS__, 'header' ) );
	}

	/**
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		return array(
			'noindex'  => true,
			'nofollow' => true,
		);
	}

	/** @return string robots.txt that keeps every crawler out. */
	public static function robots_txt() {
		return "# Staging copy (Aether SEO): crawlers are kept out.\nUser-agent: *\nDisallow: /\n";
	}

	/**
	 * Files that invite crawlers stay off.
	 *
	 * @param bool   $on   Module on.
	 * @param string $slug Module.
	 * @return bool
	 */
	public static function modules( $on, $slug ) {
		return in_array( $slug, array( 'sitemaps', 'llms', 'indexnow', 'markdown' ), true ) ? false : $on;
	}

	public static function header() {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
	}

	public static function notice() {
		$screen = get_current_screen();
		if ( ! self::active() || ! current_user_can( 'aether_seo_settings' ) || ! $screen || ( 'plugins' !== $screen->base && false === strpos( (string) $screen->id, 'aether-seo' ) ) ) {
			return; // Only on our screens and Plugins.
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Aether SEO: staging copy detected.', 'aether-seo' ) . '</strong> ' . esc_html( self::reason() ) . ' ' . esc_html__( 'Search engines and AI crawlers are kept out of this copy.', 'aether-seo' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=aether-seo-settings' ) ) . '">' . esc_html__( 'Change', 'aether-seo' ) . '</a></p></div>';
	}
}
