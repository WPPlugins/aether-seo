<?php
/**
 * Regex redirect rules, tried after an exact match misses. Patterns are
 * tested against the path with and without its leading slash, so rules
 * imported from Yoast, Rank Math or Redirection (which differ) all match.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Redirects;

use AetherSEO\Core\Install;

defined( 'ABSPATH' ) || exit;

class RegexRedirects {

	const CACHE = 'aether_seo_regex_rules';

	public static function register() {
		add_filter( 'aether_seo_redirect_match', array( __CLASS__, 'match' ), 10, 2 );
		add_action( 'aether_seo_redirects_changed', array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/** @return object[] Regex rules (cached until rules change). */
	public static function rules() {
		$rules = get_transient( self::CACHE );
		if ( is_array( $rules ) ) {
			return $rules;
		}
		global $wpdb;
		$table = Install::table( 'redirects' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; cached.
		$rules = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, code, match_type FROM %i WHERE match_type = 'regex' ORDER BY id ASC LIMIT 2000", $table ) );
		set_transient( self::CACHE, $rules, DAY_IN_SECONDS );
		return $rules;
	}

	/**
	 * @param object|null $row    Found so far.
	 * @param string      $source Normalised path ("/a/b").
	 * @return object|null
	 */
	public static function match( $row, $source ) {
		if ( $row ) {
			return $row;
		}
		foreach ( self::rules() as $rule ) {
			$pattern = '@' . str_replace( '@', '\@', $rule->source ) . '@i';
			foreach ( array( $source, ltrim( $source, '/' ) ) as $subject ) {
				if ( @preg_match( $pattern, $subject, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken stored pattern must not break the site.
					$hit          = clone $rule;
					$hit->matches = $m;
					return $hit;
				}
			}
		}
		return null;
	}
}
