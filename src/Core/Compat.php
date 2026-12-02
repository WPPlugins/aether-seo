<?php
/**
 * Other SEO plugins. While one is active, the head, schema and sitemap
 * output stays off so the site never prints two sets of tags.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Compat {

	/** @return array constant => [ name, plugin file ] */
	public static function known() {
		return array(
			'WPSEO_VERSION'              => array( 'Yoast SEO', 'wordpress-seo/wp-seo.php' ),
			'RANK_MATH_VERSION'          => array( 'Rank Math', 'seo-by-rank-math/rank-math.php' ),
			'AIOSEO_VERSION'             => array( 'All in One SEO', 'all-in-one-seo-pack/all_in_one_seo_pack.php' ),
			'SEOPRESS_VERSION'           => array( 'SEOPress', 'wp-seopress/seopress.php' ),
			'THE_SEO_FRAMEWORK_VERSION'  => array( 'The SEO Framework', 'autodescription/autodescription.php' ),
			'SLIM_SEO_VER'               => array( 'Slim SEO', 'slim-seo/slim-seo.php' ),
		);
	}

	/**
	 * The active SEO plugin, if any.
	 *
	 * @return array|null [ name, plugin file ]
	 */
	public static function other_seo() {
		foreach ( self::known() as $constant => $info ) {
			if ( defined( $constant ) ) {
				return $info;
			}
		}
		return null;
	}
}
