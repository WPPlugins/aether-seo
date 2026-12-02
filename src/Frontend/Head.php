<?php
/**
 * <head> output: document title, meta description, canonical, robots
 * (through core's wp_robots), Open Graph, X (Twitter) cards and site
 * verification tags.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Frontend;

use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Head {

	public static function register() {
		add_action( 'wp', array( __CLASS__, 'setup' ) );
	}

	/** Hook the output once the query is known. */
	public static function setup() {
		remove_action( 'wp_head', array( __CLASS__, 'verification' ), 1 );
		remove_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
		remove_filter( 'wp_title', array( __CLASS__, 'title' ), 20 );
		remove_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		remove_action( 'wp_head', array( __CLASS__, 'meta' ), 1 );
		if ( is_admin() || is_feed() || is_robots() || ! Modules::on( 'head' ) ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'verification' ), 1 );
		if ( ! Modules::outputs( 'head' ) ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
		add_filter( 'wp_title', array( __CLASS__, 'title' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( __CLASS__, 'meta' ), 1 );
	}

	/**
	 * @param string $title Title from WordPress or the theme.
	 * @return string
	 */
	public static function title( $title = '' ) {
		$ours = Context::current()['title'];
		return '' !== $ours ? esc_html( $ours ) : $title;
	}

	/**
	 * Robots directives for the current page.
	 *
	 * @param array $robots Directives from core.
	 * @return array
	 */
	public static function robots( $robots ) {
		$ctx = Context::current();
		if ( ! empty( $robots['noindex'] ) && ! get_option( 'blog_public' ) ) {
			return $robots; // "Discourage search engines" wins.
		}
		if ( $ctx['noindex'] ) {
			unset( $robots['index'], $robots['max-snippet'], $robots['max-video-preview'], $robots['max-image-preview'] );
			$robots['noindex'] = true;
		} else {
			$robots['index']             = true;
			$robots['max-snippet']       = '-1';
			$robots['max-image-preview'] = 'large';
			$robots['max-video-preview'] = '-1';
		}
		if ( $ctx['nofollow'] ) {
			unset( $robots['follow'] );
			$robots['nofollow'] = true;
		} else {
			$robots['follow'] = true;
		}
		return $robots;
	}

	/** Description, canonical and social tags. */
	public static function meta() {
		$ctx   = Context::current();
		$lines = array();
		if ( '' !== $ctx['desc'] ) {
			$lines[] = self::tag( 'name', 'description', $ctx['desc'] );
		}
		if ( ! $ctx['noindex'] && '' !== $ctx['canonical'] ) {
			$lines[] = '<link rel="canonical" href="' . esc_url( $ctx['canonical'] ) . '" />';
		}
		$social = Options::get( 'social' );
		$url    = $ctx['canonical'];
		$title  = '' !== $ctx['og_title'] ? $ctx['og_title'] : $ctx['title'];
		$desc   = '' !== $ctx['og_desc'] ? $ctx['og_desc'] : $ctx['desc'];
		$image  = $ctx['image'];
		if ( ! empty( $social['og'] ) ) {
			$lines[] = self::tag( 'property', 'og:locale', get_locale() );
			$lines[] = self::tag( 'property', 'og:type', $ctx['og_type'] );
			$lines[] = self::tag( 'property', 'og:title', $title );
			if ( '' !== $desc ) {
				$lines[] = self::tag( 'property', 'og:description', $desc );
			}
			if ( '' !== $url ) {
				$lines[] = self::tag( 'property', 'og:url', $url );
			}
			$lines[] = self::tag( 'property', 'og:site_name', get_bloginfo( 'name' ) );
			if ( $image ) {
				$lines[] = self::tag( 'property', 'og:image', $image['url'] );
				if ( $image['width'] && $image['height'] ) {
					$lines[] = self::tag( 'property', 'og:image:width', (string) $image['width'] );
					$lines[] = self::tag( 'property', 'og:image:height', (string) $image['height'] );
				}
				if ( '' !== $image['alt'] ) {
					$lines[] = self::tag( 'property', 'og:image:alt', $image['alt'] );
				}
			}
			if ( 'article' === $ctx['og_type'] && $ctx['post'] ) {
				$lines[] = self::tag( 'property', 'article:published_time', get_post_time( 'c', true, $ctx['post'] ) );
				$lines[] = self::tag( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $ctx['post'] ) );
				if ( '' !== (string) $social['facebook_url'] ) {
					$lines[] = self::tag( 'property', 'article:publisher', $social['facebook_url'] );
				}
			}
		}
		if ( ! empty( $social['twitter'] ) ) {
			$lines[] = self::tag( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' );
			$site    = ltrim( preg_replace( '/[^A-Za-z0-9_@]/', '', (string) $social['twitter_site'] ), '@' );
			if ( '' !== $site ) {
				$lines[] = self::tag( 'name', 'twitter:site', '@' . $site );
			}
			// X reads og:* when these are missing, so only custom values are printed (or all, without OG).
			$tw_title = '' !== $ctx['tw_title'] ? $ctx['tw_title'] : ( empty( $social['og'] ) ? $title : '' );
			$tw_desc  = '' !== $ctx['tw_desc'] ? $ctx['tw_desc'] : ( empty( $social['og'] ) ? $desc : '' );
			if ( '' !== $tw_title ) {
				$lines[] = self::tag( 'name', 'twitter:title', $tw_title );
			}
			if ( '' !== $tw_desc ) {
				$lines[] = self::tag( 'name', 'twitter:description', $tw_desc );
			}
			if ( $image && empty( $social['og'] ) ) {
				$lines[] = self::tag( 'name', 'twitter:image', $image['url'] );
			}
		}
		/**
		 * Filter the head lines before they are printed.
		 *
		 * @param string[] $lines HTML lines.
		 * @param array    $ctx   Resolved values.
		 */
		$lines = (array) apply_filters( 'aether_seo_head', $lines, $ctx );
		echo "\n<!-- Aether SEO -->\n";
		echo wp_kses( implode( "\n", $lines ), self::allowed_html() );
		echo "\n<!-- / Aether SEO -->\n";
	}

	/** @return array wp_kses() rules for the head: meta and link tags only. */
	public static function allowed_html() {
		return array(
			'meta' => array(
				'name'     => true,
				'property' => true,
				'content'  => true,
			),
			'link' => array(
				'rel'      => true,
				'href'     => true,
				'hreflang' => true,
				'type'     => true,
			),
		);
	}

	/** Search engine verification codes. */
	public static function verification() {
		$names = array(
			'google'    => 'google-site-verification',
			'bing'      => 'msvalidate.01',
			'yandex'    => 'yandex-verification',
			'pinterest' => 'p:domain_verify',
			'baidu'     => 'baidu-site-verification',
		);
		$codes = (array) Options::get( 'verify', array() );
		foreach ( $names as $key => $name ) {
			$code = isset( $codes[ $key ] ) ? self::verification_code( $codes[ $key ] ) : '';
			if ( '' !== $code ) {
				echo wp_kses( self::tag( 'name', $name, $code ), self::allowed_html() ) . "\n";
			}
		}
	}

	/**
	 * Accept either the bare code or the whole <meta> tag pasted from the console.
	 *
	 * @param string $value Saved value.
	 * @return string
	 */
	public static function verification_code( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/content=["\']([^"\']+)["\']/i', $value, $m ) ) {
			$value = $m[1];
		}
		return preg_replace( '/[^A-Za-z0-9_\-\.=:]/', '', $value );
	}

	/**
	 * @param string $attr    name|property.
	 * @param string $key     Name.
	 * @param string $content Value.
	 * @return string
	 */
	private static function tag( $attr, $key, $content ) {
		$value = 'og:url' === $key || 'og:image' === $key || 'twitter:image' === $key || 'article:publisher' === $key ? esc_url( $content ) : esc_attr( $content );
		return '<meta ' . $attr . '="' . esc_attr( $key ) . '" content="' . $value . '" />';
	}
}
