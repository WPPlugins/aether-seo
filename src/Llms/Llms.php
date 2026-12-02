<?php
/**
 * /llms.txt (llmstxt.org): a Markdown map of the site for AI assistants,
 * built from this site's published, indexable content. Served dynamically,
 * so every site of a network answers at its own /llms.txt (subdomain,
 * subdirectory or mapped domain), cached per site and rebuilt only after
 * content changes.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Llms;

use AetherSEO\Core\Cache;
use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Core\Router;
use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Llms {

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ), 1 );
	}

	public static function init() {
		if ( ! Modules::on( 'llms' ) ) {
			return;
		}
		Cache::hooks();
		Router::add( '#^llms\.txt$#', array( __CLASS__, 'serve' ) );
	}

	/** @return string URL of this site's llms.txt. */
	public static function url() {
		return Router::url( 'llms.txt' );
	}

	public static function serve() {
		if ( ! get_option( 'blog_public' ) ) {
			return false; // A site hidden from search engines has no llms.txt.
		}
		Router::send( self::build(), 'text/plain', array( 'X-Robots-Tag' => 'noindex' ) );
	}

	/** @return string llms.txt for this site. */
	public static function build() {
		$cached = Cache::get( 'llms' );
		if ( false !== $cached ) {
			return $cached;
		}
		$set     = Options::get( 'llms' );
		$name    = get_bloginfo( 'name' );
		$summary = trim( (string) $set['summary'] );
		if ( '' === $summary ) {
			$summary = (string) get_bloginfo( 'description' );
		}
		$out = '# ' . self::line( '' !== $name ? $name : wp_parse_url( home_url(), PHP_URL_HOST ) ) . "\n\n";
		if ( '' !== $summary ) {
			$out .= '> ' . self::line( $summary ) . "\n\n";
		}
		$intro = trim( str_replace( "\r", '', (string) $set['intro'] ) );
		if ( '' !== $intro ) {
			$out .= wp_strip_all_tags( $intro ) . "\n\n";
		}

		$max     = max( 1, min( 500, (int) $set['max'] ) );
		$listed  = array();
		$key     = self::posts( array_keys( get_post_types( array( 'public' => true ) ) ), $max, true );
		if ( $key ) {
			$out .= '## ' . __( 'Key pages', 'aether-seo' ) . "\n\n" . self::links( $key ) . "\n";
			$listed = wp_list_pluck( $key, 'ID' );
		}
		foreach ( (array) $set['post_types'] as $type ) {
			$obj = get_post_type_object( $type );
			if ( ! $obj || ! $obj->public ) {
				continue;
			}
			$posts = array_filter(
				self::posts( array( $type ), $max, false ),
				function ( $post ) use ( $listed ) {
					return ! in_array( $post->ID, $listed, true );
				}
			);
			if ( $posts ) {
				$out .= '## ' . self::line( $obj->labels->name ) . "\n\n" . self::links( $posts ) . "\n";
			}
		}

		$optional = array();
		if ( Modules::outputs( 'sitemaps' ) ) {
			$optional[] = '- [' . __( 'XML sitemap', 'aether-seo' ) . '](' . \AetherSEO\Sitemaps\Sitemaps::index_url() . '): ' . __( 'every indexable URL', 'aether-seo' );
		}
		/**
		 * Filter the "Optional" section lines (Markdown list items).
		 *
		 * @param string[] $optional Lines.
		 */
		$optional = (array) apply_filters( 'aether_seo_llms_optional', $optional );
		if ( $optional ) {
			$out .= '## Optional' . "\n\n" . implode( "\n", $optional ) . "\n";
		}
		/**
		 * Filter the whole llms.txt.
		 *
		 * @param string $out Markdown.
		 */
		$out = rtrim( (string) apply_filters( 'aether_seo_llms_txt', $out ) ) . "\n";
		Cache::set( 'llms', $out );
		return $out;
	}

	/**
	 * Published, indexable posts.
	 *
	 * @param string[] $types       Post types.
	 * @param int      $max         Limit.
	 * @param bool     $cornerstone Only cornerstone content.
	 * @return \WP_Post[]
	 */
	public static function posts( array $types, $max, $cornerstone ) {
		$args = array(
			'post_type'              => $types,
			'post_status'            => 'publish',
			'posts_per_page'         => $max * 2, // Room for noindexed ones dropped below.
			'has_password'           => false,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'orderby'                => 'page' === reset( $types ) && 1 === count( $types ) ? array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			) : array( 'date' => 'DESC' ),
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cached; rebuilt only after content changes.
				'relation' => 'OR',
				array(
					'key'     => '_aether_noindex',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_aether_noindex',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);
		if ( $cornerstone ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cached.
				array(
					'key'   => '_aether_cornerstone',
					'value' => '1',
				),
			);
		}
		$exclude = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) Options::get( 'sitemaps.exclude_ids', '' ) ) ) );
		$query   = new \WP_Query( $args );
		$out     = array();
		foreach ( $query->posts as $post ) {
			if ( ! in_array( (int) $post->ID, $exclude, true ) && ! Context::post_noindex( $post ) ) {
				$out[] = $post;
			}
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Markdown link list.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @return string
	 */
	private static function links( $posts ) {
		$lines = array();
		foreach ( $posts as $post ) {
			$title = self::line( get_the_title( $post ) );
			$desc  = self::line( Context::description( $post ) );
			/**
			 * URL listed for a post in llms.txt (the Markdown module links each page's .md copy).
			 *
			 * @param string   $url  Permalink.
			 * @param \WP_Post $post Post.
			 */
			$url     = (string) apply_filters( 'aether_seo_llms_link', get_permalink( $post ), $post );
			$lines[] = '- [' . str_replace( array( '[', ']' ), array( '(', ')' ), '' !== $title ? $title : $url ) . '](' . $url . ')' . ( '' !== $desc ? ': ' . $desc : '' );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * @param string $text Text.
	 * @return string One line of plain text.
	 */
	private static function line( $text ) {
		return Text::plain( $text );
	}
}
