<?php
/**
 * XML sitemaps: /sitemap_index.xml lists one sitemap per post type, taxonomy
 * and (optionally) authors, each split into pages. Noindexed, password
 * protected and excluded content is left out. WordPress's own wp-sitemap.xml
 * is switched off and redirected here while the module is on.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Sitemaps;

use AetherSEO\Core\Cache;
use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Core\Router;

defined( 'ABSPATH' ) || exit;

class Sitemaps {

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ), 1 );
	}

	public static function init() {
		if ( ! Modules::outputs( 'sitemaps' ) || ! get_option( 'blog_public' ) ) {
			return; // Hidden from search engines: no sitemaps (WordPress does the same with its own).
		}
		Cache::hooks();
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		Router::add( '#^sitemap(_index)?\.xml$#', array( __CLASS__, 'serve_index' ) );
		Router::add( '#^([a-z0-9_-]+?)-sitemap([0-9]*)\.xml$#', array( __CLASS__, 'serve_part' ) );
		Router::add( '#^main-sitemap\.xsl$#', array( __CLASS__, 'serve_xsl' ) );
		Router::add( '#^wp-sitemap[a-z0-9_-]*\.xml$#', array( __CLASS__, 'redirect_core' ) );
	}

	/** @return string URL of the sitemap index. */
	public static function index_url() {
		return Router::url( 'sitemap_index.xml' );
	}

	public static function serve_index() {
		self::send( self::index() );
	}

	/**
	 * @param array $m Matches: 1 name, 2 page.
	 * @return bool|void False when the name is not a sitemap (WordPress shows its 404).
	 */
	public static function serve_part( $m ) {
		$xml = self::part( $m[1], '' === $m[2] ? 1 : (int) $m[2] );
		if ( null === $xml ) {
			return false;
		}
		self::send( $xml );
	}

	public static function serve_xsl() {
		Router::send( self::xsl(), 'text/xsl', array( 'X-Robots-Tag' => 'noindex' ) );
	}

	public static function redirect_core() {
		wp_safe_redirect( self::index_url(), 301, 'Aether SEO' );
		return true;
	}

	/**
	 * @param string $xml XML.
	 */
	private static function send( $xml ) {
		Router::send( $xml, 'application/xml', array( 'X-Robots-Tag' => 'noindex, follow' ) );
	}

	/** @return string The sitemap index XML. */
	public static function index() {
		$cached = Cache::get( 'sitemap_index' );
		if ( false !== $cached ) {
			return $cached;
		}
		$per   = self::per_page();
		$items = array();
		foreach ( self::post_types() as $type ) {
			$count = self::count_posts( $type );
			if ( ! $count && ! ( 'page' === $type && 'posts' === get_option( 'show_on_front' ) ) ) {
				continue;
			}
			$pages = max( 1, (int) ceil( $count / $per ) );
			$last  = self::last_modified( $type );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = array( self::part_url( $type, $i, $pages ), $last );
			}
		}
		foreach ( self::taxonomies() as $tax ) {
			$count = (int) wp_count_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
				)
			);
			$pages = (int) ceil( $count / $per );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = array( self::part_url( $tax, $i, $pages ), '' );
			}
		}
		if ( self::authors_on() && self::authors( 1 ) ) {
			$items[] = array( self::part_url( 'author', 1, 1 ), '' );
		}
		/**
		 * Filter the sitemap index entries.
		 *
		 * @param array[] $items [ url, lastmod (ISO 8601 or '') ].
		 */
		$items = (array) apply_filters( 'aether_seo_sitemap_index', $items );
		$xml   = self::head( 'sitemapindex' );
		foreach ( $items as $item ) {
			$xml .= "\t<sitemap>\n\t\t<loc>" . self::esc( $item[0] ) . "</loc>\n";
			if ( ! empty( $item[1] ) ) {
				$xml .= "\t\t<lastmod>" . self::esc( $item[1] ) . "</lastmod>\n";
			}
			$xml .= "\t</sitemap>\n";
		}
		$xml .= "</sitemapindex>\n";
		Cache::set( 'sitemap_index', $xml );
		return $xml;
	}

	/**
	 * One page of one sitemap.
	 *
	 * @param string $name Post type, taxonomy or "author".
	 * @param int    $page Page (1-based).
	 * @return string|null Null when there is no such sitemap.
	 */
	public static function part( $name, $page ) {
		$page = max( 1, (int) $page );
		$key  = 'sitemap_' . $name . '_' . $page;
		$xml  = Cache::get( $key );
		if ( false !== $xml ) {
			return $xml;
		}
		if ( in_array( $name, self::post_types(), true ) ) {
			$urls = self::post_urls( $name, $page );
		} elseif ( in_array( $name, self::taxonomies(), true ) ) {
			$urls = self::term_urls( $name, $page );
		} elseif ( 'author' === $name && self::authors_on() ) {
			$urls = self::authors( $page );
		} else {
			return null;
		}
		if ( ! $urls && $page > 1 ) {
			return null;
		}
		/**
		 * Filter the URLs of one sitemap page.
		 *
		 * @param array[] $urls loc, lastmod, images (list of URLs), id (posts), alternates (hreflang => URL).
		 * @param string  $name Post type, taxonomy or "author".
		 * @param int     $page Page.
		 */
		$urls   = (array) apply_filters( 'aether_seo_sitemap_urls', $urls, $name, $page );
		$images = (bool) Options::get( 'sitemaps.images' );
		$alts   = false;
		foreach ( $urls as $url ) {
			$alts = $alts || ! empty( $url['alternates'] );
		}
		$xml = self::head( 'urlset', $images, $alts );
		foreach ( $urls as $url ) {
			$xml .= "\t<url>\n\t\t<loc>" . self::esc( $url['loc'] ) . "</loc>\n";
			if ( ! empty( $url['lastmod'] ) ) {
				$xml .= "\t\t<lastmod>" . self::esc( $url['lastmod'] ) . "</lastmod>\n";
			}
			if ( ! empty( $url['alternates'] ) ) {
				foreach ( (array) $url['alternates'] as $lang => $href ) {
					$xml .= "\t\t<xhtml:link rel=\"alternate\" hreflang=\"" . self::esc( $lang ) . '" href="' . self::esc( $href ) . "\" />\n";
				}
			}
			if ( $images && ! empty( $url['images'] ) ) {
				foreach ( $url['images'] as $image ) {
					$xml .= "\t\t<image:image>\n\t\t\t<image:loc>" . self::esc( $image ) . "</image:loc>\n\t\t</image:image>\n";
				}
			}
			$xml .= "\t</url>\n";
		}
		$xml .= "</urlset>\n";
		Cache::set( $key, $xml );
		return $xml;
	}

	/** @return string[] Post types in the sitemaps. */
	public static function post_types() {
		$exclude = (array) Options::get( 'sitemaps.exclude_pt', array() );
		$out     = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			$set = Options::pt( $type );
			if ( in_array( $type, $exclude, true ) || ! empty( $set['noindex'] ) || ! is_post_type_viewable( $type ) ) {
				continue;
			}
			$out[] = $type;
		}
		return (array) apply_filters( 'aether_seo_sitemap_post_types', $out );
	}

	/** @return string[] Taxonomies in the sitemaps. */
	public static function taxonomies() {
		$exclude = (array) Options::get( 'sitemaps.exclude_tax', array() );
		$out     = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $tax ) {
			$set = Options::tax( $tax );
			if ( in_array( $tax, $exclude, true ) || ! empty( $set['noindex'] ) || ! is_taxonomy_viewable( $tax ) ) {
				continue;
			}
			$out[] = $tax;
		}
		return (array) apply_filters( 'aether_seo_sitemap_taxonomies', $out );
	}

	/** @return int URLs per sitemap page. */
	public static function per_page() {
		return min( 50000, max( 10, (int) Options::get( 'sitemaps.per_page', 1000 ) ) );
	}

	/**
	 * Values for the sitemap query placeholders: tables, post type, status,
	 * then the excluded IDs (0 when there are none, so NOT IN is never empty).
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	private static function args( $type ) {
		global $wpdb;
		return array_merge( array( $wpdb->posts, $wpdb->postmeta, $type, 'attachment' === $type ? 'inherit' : 'publish' ), self::excluded_or_zero() );
	}

	/** @return int[] Excluded IDs, or array( 0 ). */
	private static function excluded_or_zero() {
		$ids = self::excluded_ids();
		return $ids ? $ids : array( 0 );
	}

	/** @return int[] Post IDs excluded in the settings. */
	private static function excluded_ids() {
		$ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) Options::get( 'sitemaps.exclude_ids', '' ) ) ) );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * @param string $type Post type.
	 * @return int
	 */
	public static function count_posts( $type ) {
		global $wpdb;
		$ids = self::excluded_or_zero();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached by the caller.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_aether_noindex' WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = '' AND ( m.meta_value IS NULL OR m.meta_value <> '1' ) AND p.ID NOT IN ( " . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ' )', self::args( $type ) ) );
	}

	/**
	 * @param string $type Post type.
	 * @return string ISO 8601 or ''.
	 */
	private static function last_modified( $type ) {
		global $wpdb;
		$ids = self::excluded_or_zero();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached by the caller.
		$gmt = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(p.post_modified_gmt) FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_aether_noindex' WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = '' AND ( m.meta_value IS NULL OR m.meta_value <> '1' ) AND p.ID NOT IN ( " . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ' )', self::args( $type ) ) );
		return $gmt && '0000-00-00 00:00:00' !== $gmt ? gmdate( 'c', strtotime( $gmt . ' UTC' ) ) : '';
	}

	/**
	 * @param string $type Post type.
	 * @param int    $page Page.
	 * @return array[]
	 */
	private static function post_urls( $type, $page ) {
		global $wpdb;
		$per    = self::per_page();
		$offset = ( $page - 1 ) * $per;
		$ids  = self::excluded_or_zero();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached by the caller.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_modified_gmt FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_aether_noindex' WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = '' AND ( m.meta_value IS NULL OR m.meta_value <> '1' ) AND p.ID NOT IN ( " . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ' ) ORDER BY p.ID ASC LIMIT %d, %d', array_merge( self::args( $type ), array( $offset, $per ) ) ) );
		$urls = array();
		if ( 'page' === $type && 1 === $page && 'posts' === get_option( 'show_on_front' ) ) {
			$urls[] = array(
				'loc'     => home_url( '/' ),
				'lastmod' => self::last_modified( 'post' ),
				'images'  => array(),
			);
		}
		if ( ! $rows ) {
			return $urls;
		}
		$ids = wp_list_pluck( $rows, 'ID' );
		_prime_post_caches( array_map( 'intval', $ids ), true, true );
		$images = (bool) Options::get( 'sitemaps.images' );
		foreach ( $rows as $row ) {
			$post = get_post( (int) $row->ID );
			if ( ! $post || Context::post_noindex( $post ) ) {
				continue;
			}
			$canonical = \AetherSEO\Core\Text::shortcodes( get_post_meta( $post->ID, '_aether_canonical', true ) );
			$link      = get_permalink( $post );
			if ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $link ) ) {
				continue; // Canonical points elsewhere: that URL is the one to list.
			}
			$url = array(
				'loc'     => $link,
				'lastmod' => gmdate( 'c', strtotime( $row->post_modified_gmt . ' UTC' ) ),
				'images'  => array(),
				'id'      => $post->ID,
			);
			if ( $images ) {
				$thumb = (int) get_post_thumbnail_id( $post );
				if ( $thumb ) {
					$src = wp_get_attachment_image_url( $thumb, 'full' );
					if ( $src ) {
						$url['images'][] = $src;
					}
				}
			}
			$urls[] = $url;
		}
		return $urls;
	}

	/**
	 * @param string $tax  Taxonomy.
	 * @param int    $page Page.
	 * @return array[]
	 */
	private static function term_urls( $tax, $page ) {
		$per   = self::per_page();
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => true,
				'number'     => $per,
				'offset'     => ( $page - 1 ) * $per,
				'orderby'    => 'term_id',
			)
		);
		$urls  = array();
		if ( is_wp_error( $terms ) ) {
			return $urls;
		}
		foreach ( $terms as $term ) {
			if ( Context::term_noindex( $term ) ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$urls[] = array(
					'loc'     => $link,
					'lastmod' => '',
					'images'  => array(),
				);
			}
		}
		return $urls;
	}

	/** @return bool Author sitemap on. */
	private static function authors_on() {
		return (bool) Options::get( 'sitemaps.authors' ) && empty( Options::get( 'special.author.noindex' ) );
	}

	/**
	 * @param int $page Page.
	 * @return array[]
	 */
	private static function authors( $page ) {
		$per   = self::per_page();
		$users = get_users(
			array(
				'has_published_posts' => array( 'post' ),
				'number'              => $per,
				'offset'              => ( $page - 1 ) * $per,
				'fields'              => array( 'ID' ),
				'blog_id'             => get_current_blog_id(),
			)
		);
		$urls  = array();
		foreach ( $users as $user ) {
			$urls[] = array(
				'loc'     => get_author_posts_url( (int) $user->ID ),
				'lastmod' => '',
				'images'  => array(),
			);
		}
		return $urls;
	}

	/**
	 * @param string $name  Sitemap name.
	 * @param int    $page  Page.
	 * @param int    $pages Pages in that sitemap.
	 * @return string
	 */
	private static function part_url( $name, $page, $pages ) {
		return Router::url( $name . '-sitemap' . ( $pages > 1 ? $page : '' ) . '.xml' );
	}

	/**
	 * @param string $root   Root element.
	 * @param bool   $images Add the image namespace.
	 * @param bool   $alts   Add the xhtml namespace (hreflang alternates).
	 * @param string $extra  More namespace attributes.
	 * @return string
	 */
	public static function head( $root, $images = false, $alts = false, $extra = '' ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<?xml-stylesheet type="text/xsl" href="' . self::esc( Router::url( 'main-sitemap.xsl' ) ) . '"?>' . "\n";
		$xml .= '<' . $root . ' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ( $images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '' ) . ( $alts ? ' xmlns:xhtml="http://www.w3.org/1999/xhtml"' : '' ) . $extra . ">\n";
		return $xml;
	}

	/**
	 * @param string $value Text.
	 * @return string XML-escaped.
	 */
	public static function esc( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Stylesheet that shows sitemaps as a table in a browser. The browser
	 * renders it outside WordPress (nothing can be enqueued), so it is styled
	 * with style attributes.
	 *
	 * @return string
	 */
	private static function xsl() {
		$title = esc_html__( 'XML Sitemap', 'aether-seo' );
		$note  = esc_html__( 'This sitemap is for search engines and AI crawlers. It lists the URLs Aether SEO wants indexed.', 'aether-seo' );
		$p     = ' style="color:#646970;margin:0 0 16px"';
		$table = ' style="width:100%;border-collapse:collapse"';
		$th    = ' style="text-align:left;padding:8px;border-bottom:1px solid #efefef;font-weight:600"';
		$td    = ' style="text-align:left;padding:8px;border-bottom:1px solid #efefef;word-break:break-all"';
		return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html><head><title>' . $title . '</title></head>
<body style="font:14px/1.5 system-ui,sans-serif;color:#1d2327;background:#fbfbfb;margin:0;padding:32px 16px"><main style="max-width:960px;margin:0 auto;background:#fff;border:1px solid #efefef;border-radius:8px;padding:24px"><h1 style="font-size:20px;margin:0 0 4px">' . $title . '</h1><p' . $p . '>' . $note . '</p>
<xsl:choose>
<xsl:when test="s:sitemapindex"><table' . $table . '><tr><th' . $th . '>Sitemap</th><th' . $th . '>Last modified</th></tr>
<xsl:for-each select="s:sitemapindex/s:sitemap"><tr><td' . $td . '><a href="{s:loc}" style="color:#2271b1"><xsl:value-of select="s:loc"/></a></td><td' . $td . '><xsl:value-of select="substring(s:lastmod,0,11)"/></td></tr></xsl:for-each></table></xsl:when>
<xsl:otherwise><p' . $p . '><xsl:value-of select="count(s:urlset/s:url)"/> URLs</p><table' . $table . '><tr><th' . $th . '>URL</th><th' . $th . '>Images</th><th' . $th . '>Last modified</th></tr>
<xsl:for-each select="s:urlset/s:url"><tr><td' . $td . '><a href="{s:loc}" style="color:#2271b1"><xsl:value-of select="s:loc"/></a></td><td' . $td . '><xsl:value-of select="count(image:image)"/></td><td' . $td . '><xsl:value-of select="substring(s:lastmod,0,11)"/></td></tr></xsl:for-each></table></xsl:otherwise>
</xsl:choose></main></body></html>
</xsl:template>
</xsl:stylesheet>
';
	}
}
