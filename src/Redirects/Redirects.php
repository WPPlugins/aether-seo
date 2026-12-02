<?php
/**
 * Redirects: stored per site, matched on the path relative to the site's
 * home, before WordPress parses the request. 301/302/307 send the visitor
 * on; 410 (gone) and 451 serve the theme's 404 page with that status.
 * Changing a published post's URL adds a 301 from the old one.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Redirects;

use AetherSEO\Core\Install;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Redirects {

	const CODES = array( 301, 302, 307, 410, 451 );

	/** @var int|null Status for a "gone" match, applied at template_redirect. */
	private static $gone = null;

	public static function register() {
		add_action( 'aether_seo_request', array( __CLASS__, 'handle' ) );
		add_action( 'template_redirect', array( __CLASS__, 'apply_gone' ), 0 );
		add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 10, 3 );
	}

	/**
	 * Normalise a path or URL to the stored form: relative to the site, leading
	 * slash, no trailing slash, no query string, decoded.
	 *
	 * @param string $source Path or URL.
	 * @return string
	 */
	public static function normalize( $source ) {
		$source = trim( (string) $source );
		if ( preg_match( '#^https?://#i', $source ) ) {
			$path = (string) wp_parse_url( $source, PHP_URL_PATH );
			$home = '/' . trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			if ( '/' !== $home && 0 === stripos( $path . '/', $home . '/' ) ) {
				$path = substr( $path, strlen( $home ) );
			}
			$source = $path;
		} else {
			$source = (string) strtok( $source, '?#' );
		}
		$source = rawurldecode( $source );
		return '/' . trim( $source, '/' );
	}

	/**
	 * @param string $source Normalised source.
	 * @return string Lookup hash (case-insensitive).
	 */
	public static function hash( $source ) {
		return md5( function_exists( 'mb_strtolower' ) ? mb_strtolower( $source ) : strtolower( $source ) );
	}

	/**
	 * Redirect the current request when a rule matches.
	 *
	 * @param string $path Request path relative to the site, no slashes at the ends.
	 */
	public static function handle( $path ) {
		self::$gone = null; // Per request: a "gone" match never carries over.
		if ( ! Modules::on( 'redirects' ) ) {
			return;
		}
		$rule = self::find( '/' . $path );
		if ( ! $rule ) {
			return;
		}
		self::hit( (int) $rule->id );
		$code = (int) $rule->code;
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			self::$gone = $code;
			return;
		}
		$target = self::target_url( $rule->target, isset( $rule->matches ) ? $rule->matches : array() );
		if ( '' === $target ) {
			return;
		}
		// Keep the query string (campaign tags) unless the target has its own.
		if ( ! empty( $_SERVER['QUERY_STRING'] ) && false === strpos( $target, '?' ) ) {
			$target .= '?' . wp_sanitize_redirect( wp_unslash( $_SERVER['QUERY_STRING'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_sanitize_redirect() keeps percent-encoding, which sanitize_text_field() strips.
		}
		nocache_headers();
		// Any external target is allowed: the rule was written by an administrator.
		wp_redirect( $target, $code, 'Aether SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the target is an administrator's redirect rule and may be another site.
		if ( apply_filters( 'aether_seo_exit', true ) ) {
			exit;
		}
	}

	/** Serve the 404 template with 410 or 451. */
	public static function apply_gone() {
		if ( null === self::$gone ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( self::$gone );
		nocache_headers();
	}

	/**
	 * Rule for a path: an exact match, else a regex rule (RegexRedirects).
	 *
	 * @param string $source Normalised path.
	 * @return object|null Row (with ->matches for pattern rules).
	 */
	public static function find( $source ) {
		global $wpdb;
		$source = self::normalize( $source );
		$table  = Install::table( 'redirects' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name from $wpdb->prefix; one indexed lookup.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE source_hash = %s AND match_type = 'exact' LIMIT 1", $table, self::hash( $source ) ) );
		if ( $row ) {
			return $row;
		}
		/**
		 * Look up a non-exact rule (RegexRedirects adds regex rules here).
		 *
		 * @param object|null $row    Matching row.
		 * @param string      $source Normalised path.
		 */
		return apply_filters( 'aether_seo_redirect_match', null, $source );
	}

	/**
	 * Absolute target URL ($1… replaced from pattern rules).
	 *
	 * @param string $target  Stored target.
	 * @param array  $matches Regex matches.
	 * @return string
	 */
	public static function target_url( $target, array $matches = array() ) {
		$target = trim( (string) $target );
		foreach ( $matches as $i => $value ) {
			if ( is_int( $i ) && $i > 0 ) {
				$target = str_replace( '$' . $i, rawurlencode( $value ), $target );
			}
		}
		if ( '' === $target ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $target ) ) {
			$target = home_url( '/' . ltrim( $target, '/' ) );
		}
		return $target;
	}

	/**
	 * @param int $id Rule.
	 */
	private static function hit( $id ) {
		global $wpdb;
		$table = Install::table( 'redirects' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- counter update.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d", $table, current_time( 'mysql', true ), $id ) );
	}

	/**
	 * A regex source: valid UTF-8 without control characters. Not
	 * sanitize_text_field(), which strips % octets and < > from patterns.
	 *
	 * @param string $value Raw pattern.
	 * @return string
	 */
	public static function sanitize_regex( $value ) {
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $value ) ) );
	}

	/**
	 * Add or replace a rule. Chains are collapsed: rules pointing at the new
	 * source now point at its target, and a rule from the target is removed
	 * (it would loop).
	 *
	 * @param string $source Path or URL.
	 * @param string $target Path or URL ('' for 410/451).
	 * @param int    $code   Status.
	 * @param string $origin manual|slug|import.
	 * @param string $type   exact|regex.
	 * @return int|\WP_Error Rule ID.
	 */
	public static function add( $source, $target, $code = 301, $origin = 'manual', $type = 'exact' ) {
		global $wpdb;
		$code = (int) $code;
		if ( ! in_array( $code, self::CODES, true ) ) {
			return new \WP_Error( 'aether_code', __( 'Choose 301, 302, 307, 410 or 451.', 'aether-seo' ) );
		}
		$type   = 'regex' === $type ? 'regex' : 'exact';
		$source = 'regex' === $type ? self::sanitize_regex( $source ) : self::normalize( $source );
		$target = in_array( $code, array( 410, 451 ), true ) ? '' : trim( (string) $target );
		if ( '' === $source || ( 'exact' === $type && '/' === $source && 'manual' !== $origin ) ) {
			return new \WP_Error( 'aether_source', __( 'Enter the old path.', 'aether-seo' ) );
		}
		if ( 'regex' === $type && false === @preg_match( '@' . str_replace( '@', '\@', $source ) . '@i', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- testing user input.
			return new \WP_Error( 'aether_regex', __( 'That pattern is not a valid regular expression.', 'aether-seo' ) );
		}
		if ( '' === $target && ! in_array( $code, array( 410, 451 ), true ) ) {
			return new \WP_Error( 'aether_target', __( 'Enter where it should go.', 'aether-seo' ) );
		}
		if ( 'exact' === $type && '' !== $target && self::normalize( $target ) === $source && ! preg_match( '#^https?://#i', $target ) ) {
			return new \WP_Error( 'aether_loop', __( 'A page cannot redirect to itself.', 'aether-seo' ) );
		}
		if ( 'exact' === $type && preg_match( '#^https?://#i', $target ) && self::is_local( $target ) && self::normalize( $target ) === $source ) {
			return new \WP_Error( 'aether_loop', __( 'A page cannot redirect to itself.', 'aether-seo' ) );
		}
		$table = Install::table( 'redirects' );
		$hash  = self::hash( $source );
		$row   = array(
			'source'      => $source,
			'source_hash' => $hash,
			'target'      => $target,
			'code'        => $code,
			'match_type'  => $type,
			'origin'      => sanitize_key( $origin ),
			'created'     => current_time( 'mysql', true ),
		);
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- own table.
		$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source_hash = %s AND match_type = %s LIMIT 1", $table, $hash, $type ) );
		if ( $existing ) {
			unset( $row['created'] );
			$wpdb->update( $table, $row, array( 'id' => $existing ) );
			$id = $existing;
		} else {
			$wpdb->insert( $table, $row );
			$id = (int) $wpdb->insert_id;
		}
		if ( 'exact' === $type && '' !== $target && self::is_local( $target ) ) {
			$to = self::normalize( $target );
			// Rules that led to the old URL now go straight to the new one.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET target = %s WHERE match_type = 'exact' AND id <> %d AND target IN (%s, %s, %s)", $table, $target, $id, $source, $source . '/', home_url( $source ) ) );
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET target = %s WHERE match_type = 'exact' AND id <> %d AND target = %s", $table, $target, $id, trailingslashit( home_url( $source ) ) ) );
			// A rule from the new URL back to somewhere would now loop or shadow the page.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source_hash = %s AND match_type = 'exact' AND id <> %d", $table, self::hash( $to ), $id ) );
		}
		// phpcs:enable
		do_action( 'aether_seo_redirects_changed' );
		return $id;
	}

	/**
	 * @param int $id Rule.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'redirects' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		do_action( 'aether_seo_redirects_changed' );
	}

	/**
	 * Is a URL on this site?
	 *
	 * @param string $url URL or path.
	 * @return bool
	 */
	public static function is_local( $url ) {
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return true;
		}
		return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Old URL → new URL when a published post's slug or parent changes.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $after   After.
	 * @param \WP_Post $before  Before.
	 */
	public static function post_updated( $post_id, $after, $before ) {
		if ( ! Modules::on( 'redirects' ) || ! Options::get( 'redirects.auto_slug' ) ) {
			return;
		}
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || ! is_post_type_viewable( $after->post_type ) ) {
			return;
		}
		if ( $before->post_name === $after->post_name && (int) $before->post_parent === (int) $after->post_parent ) {
			return;
		}
		$old = self::permalink_of( $before );
		$new = get_permalink( $after );
		if ( $old && $new && self::normalize( $old ) !== self::normalize( $new ) ) {
			self::add( $old, self::normalize( $new ), 301, 'slug' );
		}
	}

	/**
	 * Permalink a post had before an update.
	 *
	 * @param \WP_Post $before Post as it was.
	 * @return string
	 */
	private static function permalink_of( $before ) {
		$clone              = clone $before;
		$clone->post_status = 'publish';
		return (string) get_permalink( $clone );
	}

	/**
	 * Rules for the admin list.
	 *
	 * @param array $args search, page, per_page, orderby, order.
	 * @return array [ rows, total ]
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table   = Install::table( 'redirects' );
		$per     = max( 1, (int) ( isset( $args['per_page'] ) ? $args['per_page'] : 20 ) );
		$page    = max( 1, (int) ( isset( $args['page'] ) ? $args['page'] : 1 ) );
		// An empty search is LIKE '%%', which matches every rule.
		$like    = '%' . $wpdb->esc_like( isset( $args['search'] ) ? (string) $args['search'] : '' ) . '%';
		$orderby = isset( $args['orderby'] ) && in_array( $args['orderby'], array( 'source', 'hits', 'last_hit', 'created', 'code' ), true ) ? $args['orderby'] : 'id';
		$offset  = ( $page - 1 ) * $per;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table, admin list.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source LIKE %s OR target LIKE %s", $table, $like, $like ) );
		if ( isset( $args['order'] ) && 'asc' === strtolower( $args['order'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE source LIKE %s OR target LIKE %s ORDER BY %i ASC LIMIT %d, %d", $table, $like, $like, $orderby, $offset, $per ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE source LIKE %s OR target LIKE %s ORDER BY %i DESC LIMIT %d, %d", $table, $like, $like, $orderby, $offset, $per ) );
		}
		// phpcs:enable
		return array( $rows, $total );
	}
}
