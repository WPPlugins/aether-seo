<?php
/**
 * Import from Yoast SEO, Rank Math, All in One SEO, SEOPress or the
 * Redirection plugin, in batches: settings, then post data, then term data,
 * then redirects. The source plugin's data is only read,
 * never changed, so it can be run again or the source reactivated. Existing
 * Aether values are kept unless "overwrite" is on. The data is read straight
 * from the database, so the source plugin may already be inactive.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

use AetherSEO\Core\Install;
use AetherSEO\Core\Options;
use AetherSEO\Redirects\Redirects;

defined( 'ABSPATH' ) || exit;

class Importer {

	const BATCH = 100;
	const STEPS = array( 'settings', 'posts', 'terms', 'redirects' );
	const LOG   = 'aether_seo_import_log';

	/** @var bool An import batch is running (the change history skips its rows). */
	public static $running = false;

	/** Sources: key => class. */
	const SOURCES = array(
		'yoast'       => Yoast::class,
		'rankmath'    => RankMath::class,
		'aioseo'      => Aioseo::class,
		'seopress'    => SeoPress::class,
		'redirection' => Redirection::class,
	);

	/**
	 * @param string $source A key of SOURCES.
	 * @return Source|null
	 */
	public static function source( $source ) {
		if ( ! isset( self::SOURCES[ $source ] ) ) {
			return null;
		}
		$class = self::SOURCES[ $source ];
		return new $class();
	}

	/** @return array source => [ name, active, posts, terms, redirects, plugin ] */
	public static function detect() {
		$out = array();
		foreach ( array_keys( self::SOURCES ) as $key ) {
			$src         = self::source( $key );
			$out[ $key ] = array(
				'name'      => $src->name(),
				'active'    => $src->active(),
				'posts'     => $src->count_posts(),
				'terms'     => $src->count_terms(),
				'redirects' => $src->count_redirects(),
				'settings'  => $src->has_settings(),
				'plugin'    => $src->plugin_file(),
			);
		}
		return $out;
	}

	/**
	 * Run one batch.
	 *
	 * @param string $source    yoast|rankmath.
	 * @param string $step      settings|posts|terms|redirects.
	 * @param int    $offset    Items already done in this step.
	 * @param bool   $overwrite Replace values Aether already has.
	 * @return array step, done, next_offset, total, imported, skipped, next_step.
	 */
	public static function run( $source, $step, $offset, $overwrite ) {
		Install::maybe_upgrade(); // A site of a network may not have run the plugin yet.
		Options::flush();
		$src = self::source( $source );
		if ( ! $src || ! in_array( $step, self::STEPS, true ) ) {
			return array( 'error' => 'bad_request' );
		}
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- long batches on slow hosts.
		self::$running = true;
		$result = array(
			'step'     => $step,
			'imported' => 0,
			'skipped'  => 0,
			'total'    => 0,
			'done'     => true,
		);
		switch ( $step ) {
			case 'settings':
				$result['imported'] = $src->import_settings();
				$result['total']    = 1;
				break;
			case 'posts':
				$result['total'] = $src->count_posts();
				$ids             = $src->post_ids( $offset, self::BATCH );
				foreach ( $ids as $id ) {
					if ( self::write_post( $id, $src->post_values( $id ), $overwrite ) ) {
						++$result['imported'];
					} else {
						++$result['skipped'];
					}
				}
				$result['done'] = $offset + self::BATCH >= $result['total'];
				break;
			case 'terms':
				$result['total'] = $src->count_terms();
				$terms           = $src->term_values( $offset, self::BATCH );
				foreach ( $terms as $term_id => $values ) {
					if ( self::write_term( (int) $term_id, $values, $overwrite ) ) {
						++$result['imported'];
					} else {
						++$result['skipped'];
					}
				}
				$result['done'] = $offset + self::BATCH >= $result['total'];
				break;
			case 'redirects':
				$result['total'] = $src->count_redirects();
				$rules           = $src->redirects( $offset, self::BATCH );
				foreach ( $rules as $rule ) {
					$id = Redirects::add( $rule['source'], $rule['target'], $rule['code'], 'import', $rule['type'] );
					if ( is_wp_error( $id ) ) {
						++$result['skipped'];
					} else {
						++$result['imported'];
					}
				}
				$result['done'] = $offset + self::BATCH >= $result['total'];
				break;
		}
		$result['next_offset'] = $offset + self::BATCH;
		$index                 = array_search( $step, self::STEPS, true );
		$result['next_step']   = $result['done'] && isset( self::STEPS[ $index + 1 ] ) ? self::STEPS[ $index + 1 ] : ( $result['done'] ? '' : $step );
		self::$running = false;
		self::log( $source, $step, $result, 0 === $offset );
		if ( $result['done'] && 'redirects' === $step ) {
			\AetherSEO\Core\Cache::bump();
		}
		return $result;
	}

	/**
	 * Write mapped values to a post.
	 *
	 * @param int   $post_id   Post.
	 * @param array $values    Aether meta key => value.
	 * @param bool  $overwrite Replace existing values.
	 * @return bool Something was written.
	 */
	private static function write_post( $post_id, array $values, $overwrite ) {
		$wrote = false;
		foreach ( $values as $key => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			if ( ! $overwrite && '' !== (string) get_post_meta( $post_id, $key, true ) ) {
				continue;
			}
			update_post_meta( $post_id, $key, $value );
			$wrote = true;
		}
		return $wrote;
	}

	/**
	 * @param int   $term_id   Term.
	 * @param array $values    Aether meta key => value.
	 * @param bool  $overwrite Replace existing values.
	 * @return bool
	 */
	private static function write_term( $term_id, array $values, $overwrite ) {
		if ( ! term_exists( $term_id ) ) {
			return false;
		}
		$wrote = false;
		foreach ( $values as $key => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			if ( ! $overwrite && '' !== (string) get_term_meta( $term_id, $key, true ) ) {
				continue;
			}
			update_term_meta( $term_id, $key, $value );
			$wrote = true;
		}
		return $wrote;
	}

	/**
	 * Keep a running summary per source for the Tools page.
	 *
	 * @param string $source Source.
	 * @param string $step   Step.
	 * @param array  $result Batch result.
	 * @param bool   $first  First batch of the step.
	 */
	private static function log( $source, $step, $result, $first ) {
		$log = (array) get_option( self::LOG, array() );
		if ( 'settings' === $step || ! isset( $log[ $source ] ) ) {
			$log[ $source ] = array(
				'started' => time(),
				'steps'   => array(),
			);
		}
		if ( $first || ! isset( $log[ $source ]['steps'][ $step ] ) ) {
			$log[ $source ]['steps'][ $step ] = array(
				'imported' => 0,
				'skipped'  => 0,
			);
		}
		$log[ $source ]['steps'][ $step ]['imported'] += $result['imported'];
		$log[ $source ]['steps'][ $step ]['skipped']  += $result['skipped'];
		$log[ $source ]['finished']                    = $result['done'] && 'redirects' === $step ? time() : 0;
		update_option( self::LOG, $log, false );
	}

	/**
	 * Convert a title template's variables to Aether's.
	 *
	 * @param string $template Source template.
	 * @param array  $map      Source variable (without %) => Aether variable (without %).
	 * @param string $pattern  Regex for source variables, group 1 = name.
	 * @return string
	 */
	public static function convert_vars( $template, array $map, $pattern ) {
		return trim(
			preg_replace_callback(
				$pattern,
				function ( $m ) use ( $map ) {
					$name = strtolower( $m[1] );
					return isset( $map[ $name ] ) ? '%' . $map[ $name ] . '%' : '';
				},
				(string) $template
			)
		);
	}
}
