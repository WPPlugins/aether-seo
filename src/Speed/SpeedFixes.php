<?php
/**
 * Applies the speed fixes switched on in Settings → Speed. Each one is a
 * small, reversible front-end change tied to the PageSpeed audits it answers
 * (see AetherSEO\Speed\Fixes). Deferring uses WordPress's script loading
 * strategy API, which keeps a script blocking when a script that depends on it
 * has to run in order.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Speed;

defined( 'ABSPATH' ) || exit;

class SpeedFixes {

	const ORIGINS = 'aether_seo_speed_origins';

	/** Scripts never deferred (other code expects them in place). */
	const KEEP = array( 'jquery', 'jquery-core', 'jquery-migrate', 'wp-polyfill', 'regenerator-runtime' );

	public static function register() {
		add_action( 'aether_seo_settings_speed', array( __CLASS__, 'settings' ), 10, 2 );
		add_action( 'aether_seo_speed_tested', array( __CLASS__, 'remember_origins' ), 10, 2 );
		if ( ! is_admin() ) {
			add_action( 'init', array( __CLASS__, 'front' ), 0 ); // Settings are read from init on (their defaults are translated).
		}
	}

	/** Hook the fixes that are switched on. */
	public static function front() {
		if ( Fixes::on( 'lcp_image' ) ) {
			add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'lcp_attributes' ), 20, 2 );
			add_action( 'wp_head', array( __CLASS__, 'lcp_preload' ), 2 );
		}
		if ( Fixes::on( 'defer_js' ) ) {
			add_action( 'wp_print_scripts', array( __CLASS__, 'defer' ), 1 );
		}
		if ( Fixes::on( 'preconnect' ) ) {
			add_filter( 'wp_resource_hints', array( __CLASS__, 'preconnect' ), 10, 2 );
		}
		if ( Fixes::on( 'font_display' ) ) {
			add_filter( 'style_loader_src', array( __CLASS__, 'font_display' ), 10 );
		}
		if ( Fixes::on( 'no_emoji' ) ) {
			add_action( 'init', array( __CLASS__, 'no_emoji' ), 20 );
		}
		if ( Fixes::on( 'no_migrate' ) ) {
			if ( isset( $GLOBALS['wp_scripts'] ) && $GLOBALS['wp_scripts'] instanceof \WP_Scripts ) {
				self::no_migrate( $GLOBALS['wp_scripts'] ); // Scripts were set up before init.
			} else {
				add_action( 'wp_default_scripts', array( __CLASS__, 'no_migrate' ) );
			}
		}
	}

	/**
	 * @param array $s       Speed settings.
	 * @param bool  $shared Values for more than one site.
	 */
	public static function settings( $s, $shared ) {
		\AetherSEO\Admin\Settings::row(
			__( 'Never defer', 'aether-seo' ),
			\AetherSEO\Admin\Settings::textarea( 's[speed][defer_exclude]', isset( $s['defer_exclude'] ) ? $s['defer_exclude'] : '', 3 )
			. '<p class="description">' . esc_html__( 'Script handles to leave alone, one per line, if deferring breaks something (a slider, a form, a tracking script that must run first).', 'aether-seo' ) . '</p>'
		);
		$origins = (array) get_option( self::ORIGINS, array() );
		if ( $origins ) {
			\AetherSEO\Admin\Settings::row( __( 'Preconnect hosts', 'aether-seo' ), '<code>' . implode( '</code> <code>', array_map( 'esc_html', $origins ) ) . '</code><p class="description">' . esc_html__( 'From your latest speed test of the home page.', 'aether-seo' ) . '</p>' );
		}
	}

	/**
	 * Keep the third-party hosts of the latest home page test.
	 *
	 * @param array  $result Test result.
	 * @param string $url    Tested URL.
	 */
	public static function remember_origins( $result, $url ) {
		if ( untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) && isset( $result['origins'] ) ) {
			update_option( self::ORIGINS, array_slice( array_map( 'esc_url_raw', (array) $result['origins'] ), 0, 6 ), true );
		}
	}

	/** @return int Featured image of the page being viewed, or 0. */
	private static function lcp_image_id() {
		if ( ! is_singular() ) {
			return 0;
		}
		return (int) get_post_thumbnail_id( get_queried_object_id() );
	}

	/**
	 * The featured image loads eagerly with high priority.
	 *
	 * @param array    $attr       Attributes.
	 * @param \WP_Post $attachment Image.
	 * @return array
	 */
	public static function lcp_attributes( $attr, $attachment ) {
		if ( $attachment && (int) $attachment->ID === self::lcp_image_id() ) {
			unset( $attr['loading'] );
			$attr['fetchpriority'] = 'high';
			$attr['decoding']      = 'async';
		}
		return $attr;
	}

	/** Preload the featured image so the browser finds it before the HTML that shows it. */
	public static function lcp_preload() {
		$id = self::lcp_image_id();
		if ( ! $id ) {
			return;
		}
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( ! $src ) {
			return;
		}
		$srcset = wp_get_attachment_image_srcset( $id, 'full' );
		$sizes  = wp_get_attachment_image_sizes( $id, 'full' );
		echo '<link rel="preload" as="image" href="' . esc_url( $src[0] ) . '"'
			. ( $srcset ? ' imagesrcset="' . esc_attr( $srcset ) . '"' : '' )
			. ( $sizes ? ' imagesizes="' . esc_attr( $sizes ) . '"' : '' )
			. ' fetchpriority="high" />' . "\n";
	}

	/** Defer every queued front-end script that can be deferred. */
	public static function defer() {
		$scripts = wp_scripts();
		$keep    = array_merge( self::KEEP, array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) \AetherSEO\Core\Options::get( 'speed.defer_exclude', '' ) ) ) ) );
		$handles = array();
		$walk    = function ( $handle ) use ( &$walk, &$handles, $scripts ) {
			if ( isset( $handles[ $handle ] ) || ! isset( $scripts->registered[ $handle ] ) ) {
				return;
			}
			$handles[ $handle ] = true;
			foreach ( (array) $scripts->registered[ $handle ]->deps as $dep ) {
				$walk( $dep );
			}
		};
		foreach ( (array) $scripts->queue as $handle ) {
			$walk( $handle );
		}
		foreach ( array_keys( $handles ) as $handle ) {
			if ( in_array( $handle, $keep, true ) || '' !== (string) $scripts->get_data( $handle, 'strategy' ) || ! $scripts->registered[ $handle ]->src ) {
				continue;
			}
			$scripts->add_data( $handle, 'strategy', 'defer' );
		}
	}

	/**
	 * @param array  $urls Hints.
	 * @param string $type Hint type.
	 * @return array
	 */
	public static function preconnect( $urls, $type ) {
		if ( 'preconnect' !== $type ) {
			return $urls;
		}
		foreach ( (array) get_option( self::ORIGINS, array() ) as $origin ) {
			$urls[] = array(
				'href'        => $origin,
				'crossorigin' => 'anonymous',
			);
		}
		return $urls;
	}

	/**
	 * @param string $src Stylesheet URL.
	 * @return string
	 */
	public static function font_display( $src ) {
		if ( false !== strpos( (string) $src, 'fonts.googleapis.com' ) && false === strpos( (string) $src, 'display=' ) ) {
			$src = add_query_arg( 'display', 'swap', $src );
		}
		return $src;
	}

	public static function no_emoji() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * @param \WP_Scripts $scripts Scripts.
	 */
	public static function no_migrate( $scripts ) {
		if ( is_admin() || empty( $scripts->registered['jquery'] ) ) {
			return;
		}
		$scripts->registered['jquery']->deps = array_values( array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) ) );
	}
}
