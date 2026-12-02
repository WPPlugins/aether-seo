<?php
/**
 * Virtual files (sitemaps, llms.txt) and redirects, matched against the
 * request path before WordPress parses the request. No rewrite rules are
 * involved, so nothing needs flushing and every site of a network (subdomain,
 * subdirectory or mapped domain) answers at its own path straight away.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Router {

	/** Query variable that asks for a virtual file when pretty permalinks are off. */
	const QUERY = 'aether_seo_file';

	/** @var array pattern => callable */
	private static $routes = array();

	/**
	 * Public URL of a virtual file. Without pretty permalinks the web server may
	 * not pass unknown paths to WordPress, so the file is asked for by query string.
	 *
	 * @param string $file Path relative to the site, e.g. "llms.txt".
	 * @return string
	 */
	public static function url( $file ) {
		$file = ltrim( (string) $file, '/' );
		return get_option( 'permalink_structure' ) ? home_url( '/' . $file ) : add_query_arg( self::QUERY, rawurlencode( $file ), home_url( '/' ) );
	}

	public static function register() {
		add_filter( 'do_parse_request', array( __CLASS__, 'route' ), 1 );
	}

	/**
	 * Add a virtual file. The callback gets the regex matches and prints the
	 * response; return false from it to let WordPress handle the request.
	 *
	 * @param string   $pattern  Regex for the path relative to the site (no leading slash).
	 * @param callable $callback Handler.
	 */
	public static function add( $pattern, $callback ) {
		self::$routes[ $pattern ] = $callback;
	}

	/**
	 * The request path relative to this site's home, without slashes at either end.
	 *
	 * @return string|null Null when the request is not for this site's front end.
	 */
	public static function path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public file request.
		if ( isset( $_GET[ self::QUERY ] ) && is_string( $_GET[ self::QUERY ] ) ) {
			return trim( sanitize_text_field( wp_unslash( $_GET[ self::QUERY ] ) ), '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home = '/' . trim( $home, '/' );
		$path = '/' . ltrim( rawurldecode( $path ), '/' );
		if ( '/' !== $home ) {
			if ( 0 !== stripos( $path . '/', $home . '/' ) ) {
				return null;
			}
			$path = substr( $path, strlen( $home ) );
		}
		return trim( $path, '/' );
	}

	/**
	 * @param bool $parse Whether WordPress should parse the request.
	 * @return bool
	 */
	public static function route( $parse ) {
		if ( ! $parse || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $parse;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return $parse;
		}
		$path = self::path();
		if ( null === $path ) {
			return $parse;
		}
		foreach ( self::$routes as $pattern => $callback ) {
			if ( preg_match( $pattern, $path, $m ) ) {
				if ( false !== call_user_func( $callback, $m ) ) {
					self::finish();
				}
			}
		}
		/**
		 * Fires before WordPress parses a front-end GET request (redirects hook in here).
		 *
		 * @param string $path Request path relative to the site, no slashes at the ends.
		 */
		do_action( 'aether_seo_request', $path );
		return $parse;
	}

	/**
	 * Send a text response and stop.
	 *
	 * @param string $body         Body.
	 * @param string $content_type MIME type.
	 * @param array  $headers      Extra headers.
	 */
	public static function send( $body, $content_type, array $headers = array() ) {
		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: ' . $content_type . '; charset=UTF-8' );
			foreach ( $headers as $name => $value ) {
				header( $name . ': ' . $value );
			}
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'HEAD' !== $method ) {
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML / plain text built and escaped by the caller.
		}
	}

	/** Stop after a virtual file (filterable so tests can capture output). */
	private static function finish() {
		if ( apply_filters( 'aether_seo_exit', true ) ) {
			exit;
		}
	}
}
