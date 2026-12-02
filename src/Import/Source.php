<?php
/**
 * An SEO plugin to import from.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

defined( 'ABSPATH' ) || exit;

abstract class Source {

	/** @return string Display name. */
	abstract public function name();

	/** @return string Plugin file, for the deactivate link. */
	abstract public function plugin_file();

	/** @return bool The plugin is active. */
	abstract public function active();

	/** @return string[] Post meta keys this source uses. */
	abstract protected function post_keys();

	/**
	 * @param int $post_id Post.
	 * @return array Aether meta key => value.
	 */
	abstract public function post_values( $post_id );

	/** @return bool It has global settings to import. */
	abstract public function has_settings();

	/** @return int Settings changed. */
	abstract public function import_settings();

	/** @return int Terms with data. */
	abstract public function count_terms();

	/**
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return array term_id => Aether meta key => value.
	 */
	abstract public function term_values( $offset, $limit );

	/** @return int Redirect rules. */
	abstract public function count_redirects();

	/**
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return array[] source, target, code, type.
	 */
	abstract public function redirects( $offset, $limit );

	/** @return int Posts with data. */
	public function count_posts() {
		global $wpdb;
		$keys = $this->post_keys();
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders -- placeholders built above.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) );
	}

	/**
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return int[] Post IDs with data.
	 */
	public function post_ids( $offset, $limit ) {
		global $wpdb;
		$keys = $this->post_keys();
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders -- placeholders built above.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> '' ORDER BY post_id ASC LIMIT %d, %d", array_merge( $keys, array( (int) $offset, (int) $limit ) ) ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Merge imported settings into Aether's.
	 *
	 * @param array $values Partial settings.
	 * @return int Top-level keys changed.
	 */
	protected function save_settings( array $values ) {
		$values = array_filter(
			$values,
			function ( $v ) {
				return array() !== $v && null !== $v;
			}
		);
		if ( $values ) {
			\AetherSEO\Core\Options::update( $values );
		}
		return count( $values );
	}

	/**
	 * Drop empty strings from a nested settings array.
	 *
	 * @param array $arr Settings.
	 * @return array
	 */
	protected static function compact( array $arr ) {
		foreach ( $arr as $k => $v ) {
			if ( is_array( $v ) ) {
				$arr[ $k ] = self::compact( $v );
				if ( array() === $arr[ $k ] ) {
					unset( $arr[ $k ] );
				}
			} elseif ( null === $v || '' === $v ) {
				unset( $arr[ $k ] );
			}
		}
		return $arr;
	}
}
