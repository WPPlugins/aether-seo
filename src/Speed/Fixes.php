<?php
/**
 * The speed fixes Aether SEO can apply, and the PageSpeed audits each one
 * answers (old Lighthouse audit IDs and the newer "insight" IDs). SpeedFixes
 * applies the ones switched on.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Speed;

use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Fixes {

	/** @return array fix => [ label, description, audits[] ] */
	public static function catalog() {
		return (array) apply_filters(
			'aether_seo_speed_fixes',
			array(
				'lcp_image'     => array(
					__( 'Load the main image first', 'aether-seo' ),
					__( 'Preloads the featured image of posts and pages, marks it high priority and never lazy-loads it, so the largest element paints sooner.', 'aether-seo' ),
					array( 'prioritize-lcp-image', 'lcp-lazy-loaded', 'lcp-discovery-insight', 'largest-contentful-paint-element' ),
				),
				'defer_js'      => array(
					__( 'Defer scripts', 'aether-seo' ),
					__( 'Adds defer to theme and plugin scripts so they stop blocking the first paint. jQuery and any script you list stay as they are.', 'aether-seo' ),
					array( 'render-blocking-resources', 'render-blocking-insight', 'bootup-time', 'mainthread-work-breakdown' ),
				),
				'preconnect'    => array(
					__( 'Preconnect to third-party hosts', 'aether-seo' ),
					__( 'Opens connections early to the outside hosts your pages load from (fonts, analytics, CDNs), taken from your latest speed test.', 'aether-seo' ),
					array( 'uses-rel-preconnect', 'network-dependency-tree-insight', 'critical-request-chains' ),
				),
				'font_display'  => array(
					__( 'Show text while fonts load', 'aether-seo' ),
					__( 'Adds display=swap to Google Fonts, so text shows in a fallback font instead of staying invisible.', 'aether-seo' ),
					array( 'font-display', 'font-display-insight' ),
				),
				'no_emoji'      => array(
					__( 'Remove the emoji script', 'aether-seo' ),
					__( 'Drops WordPress\'s emoji detection script and styles. Browsers show emoji on their own.', 'aether-seo' ),
					array( 'unused-javascript' ),
				),
				'no_migrate'    => array(
					__( 'Remove jQuery Migrate', 'aether-seo' ),
					__( 'Stops loading jQuery Migrate on the front end. Only for themes and plugins that do not need old jQuery APIs.', 'aether-seo' ),
					array( 'legacy-javascript', 'legacy-javascript-insight', 'unused-javascript' ),
				),
			)
		);
	}

	/** @return array audit ID => first fix that answers it */
	public static function by_audit() {
		$out = array();
		foreach ( self::catalog() as $fix => $info ) {
			foreach ( $info[2] as $audit ) {
				if ( ! isset( $out[ $audit ] ) ) {
					$out[ $audit ] = $fix;
				}
			}
		}
		return $out;
	}

	/**
	 * Is a fix switched on?
	 *
	 * @param string $fix Fix.
	 * @return bool
	 */
	public static function on( $fix ) {
		$set = (array) Options::get( 'speed.fixes', array() );
		return ! empty( $set[ $fix ] );
	}
}
