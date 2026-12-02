<?php
/**
 * WPML and Polylang: each translation is listed in the sitemaps with its
 * hreflang alternates, and the head gets og:locale:alternate for the other
 * languages. Both plugins print hreflang links in the head themselves, and
 * read wpml-config.xml (at the plugin root) to translate Aether's fields.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Compat;

defined( 'ABSPATH' ) || exit;

class Multilingual {

	public static function register() {
		add_filter( 'aether_seo_sitemap_urls', array( __CLASS__, 'sitemap' ), 10, 2 );
		add_filter( 'aether_seo_head', array( __CLASS__, 'head' ), 10, 2 );
	}

	/** @return string polylang|wpml|'' */
	public static function plugin() {
		if ( function_exists( 'pll_get_post_translations' ) ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && has_filter( 'wpml_element_trid' ) ) {
			return 'wpml';
		}
		return '';
	}

	/**
	 * Translations of a post, the post itself included.
	 *
	 * @param int $post_id Post.
	 * @return array hreflang (e.g. en-US) => [ id, url, locale ]
	 */
	public static function translations( $post_id ) {
		$out  = array();
		$type = get_post_type( $post_id );
		switch ( self::plugin() ) {
			case 'polylang':
				foreach ( (array) pll_get_post_translations( $post_id ) as $slug => $id ) {
					if ( 'publish' !== get_post_status( $id ) ) {
						continue;
					}
					$locale = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id, 'locale' ) : (string) $slug;
					$out[ self::hreflang( $locale ) ] = array(
						'id'     => (int) $id,
						'url'    => get_permalink( $id ),
						'locale' => $locale,
					);
				}
				break;
			case 'wpml':
				// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public filters.
				$trid  = apply_filters( 'wpml_element_trid', null, $post_id, 'post_' . $type );
				$elems = $trid ? (array) apply_filters( 'wpml_get_element_translations', null, $trid, 'post_' . $type ) : array();
				foreach ( $elems as $lang => $el ) {
					$id = isset( $el->element_id ) ? (int) $el->element_id : 0;
					if ( ! $id || 'publish' !== get_post_status( $id ) ) {
						continue;
					}
					$details = apply_filters( 'wpml_post_language_details', null, $id );
					$locale  = is_array( $details ) && ! empty( $details['locale'] ) ? (string) $details['locale'] : (string) $lang;
					$out[ self::hreflang( $locale ) ] = array(
						'id'     => $id,
						'url'    => (string) apply_filters( 'wpml_permalink', get_permalink( $id ), $lang, true ),
						'locale' => $locale,
					);
				}
				// phpcs:enable
				break;
		}
		return $out;
	}

	/**
	 * @param string $locale WordPress locale (en_US) or language code (en).
	 * @return string hreflang value (en-US).
	 */
	public static function hreflang( $locale ) {
		return str_replace( '_', '-', (string) $locale );
	}

	/**
	 * @param array[] $urls Sitemap URLs.
	 * @return array[]
	 */
	public static function sitemap( $urls ) {
		if ( '' === self::plugin() ) {
			return $urls;
		}
		foreach ( $urls as &$url ) {
			if ( empty( $url['id'] ) ) {
				continue;
			}
			$alts = self::translations( (int) $url['id'] );
			if ( count( $alts ) > 1 ) {
				$url['alternates'] = wp_list_pluck( $alts, 'url' );
			}
		}
		unset( $url );
		return $urls;
	}

	/**
	 * @param string[] $lines Head lines.
	 * @param array    $ctx   Resolved values.
	 * @return string[]
	 */
	public static function head( $lines, $ctx ) {
		if ( '' === self::plugin() || empty( $ctx['post'] ) ) {
			return $lines;
		}
		$own = get_locale();
		foreach ( self::translations( $ctx['post']->ID ) as $alt ) {
			if ( (int) $alt['id'] !== (int) $ctx['post']->ID && false !== strpos( $alt['locale'], '_' ) && $alt['locale'] !== $own ) {
				$lines[] = '<meta property="og:locale:alternate" content="' . esc_attr( $alt['locale'] ) . '" />';
			}
		}
		return $lines;
	}
}
