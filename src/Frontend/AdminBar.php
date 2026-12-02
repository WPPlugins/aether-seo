<?php
/**
 * Admin bar menu for editors: the page's SEO and GEO scores, and one-click
 * checks (Google Rich Results test, schema validator, PageSpeed, the
 * Markdown copy, llms.txt and the sitemap).
 *
 * @package AetherSEO
 */

namespace AetherSEO\Frontend;

use AetherSEO\Analysis\Scores;
use AetherSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

class AdminBar {

	public static function register() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'menu' ), 90 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'style' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'style' ) );
	}

	public static function style() {
		if ( is_admin_bar_showing() && current_user_can( 'edit_posts' ) ) {
			wp_add_inline_style( 'admin-bar', '#wpadminbar .aether-ab-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin:0 6px 1px 0;background:#a7aaad}#wpadminbar .aether-ab-dot.is-good{background:#00a32a}#wpadminbar .aether-ab-dot.is-ok{background:#dba617}#wpadminbar .aether-ab-dot.is-bad{background:#d63638}' );
		}
	}

	/**
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function menu( $bar ) {
		if ( ! current_user_can( 'edit_posts' ) || ! apply_filters( 'aether_seo_admin_bar', true ) ) {
			return;
		}
		$post = ! is_admin() && is_singular() ? get_queried_object() : null;
		$post = $post instanceof \WP_Post && current_user_can( 'edit_post', $post->ID ) ? $post : null;
		$seo  = $post ? get_post_meta( $post->ID, '_aether_seo_score', true ) : '';
		$dot  = $post ? '<span class="aether-ab-dot is-' . esc_attr( Scores::band( $seo ) ) . '"></span>' : '';
		$bar->add_node(
			array(
				'id'    => 'aether-seo',
				'title' => $dot . esc_html__( 'SEO', 'aether-seo' ),
				'href'  => current_user_can( 'aether_seo_settings' ) ? admin_url( 'admin.php?page=aether-seo' ) : false,
			)
		);
		$add = function ( $id, $title, $href, $external = false ) use ( $bar ) {
			$bar->add_node(
				array(
					'parent' => 'aether-seo',
					'id'     => 'aether-seo-' . $id,
					'title'  => esc_html( $title ),
					'href'   => $href,
					'meta'   => $external ? array( 'target' => '_blank', 'rel' => 'noopener' ) : array(),
				)
			);
		};
		$url = '';
		if ( ! is_admin() ) {
			$url = $post ? get_permalink( $post ) : home_url( add_query_arg( array() ) );
		}
		if ( $post ) {
			$geo  = get_post_meta( $post->ID, '_aether_geo_score', true );
			$read = get_post_meta( $post->ID, '_aether_read_score', true );
			/* translators: 1: SEO score, 2: GEO score, 3: readability score. */
			$add( 'scores', sprintf( __( 'SEO %1$s · GEO %2$s · Readability %3$s', 'aether-seo' ), '' === $seo ? '–' : (int) $seo, '' === $geo ? '–' : (int) $geo, '' === $read ? '–' : (int) $read ), get_edit_post_link( $post->ID ) . '#aether-seo' );
		}
		if ( '' !== $url ) {
			$add( 'rich', __( 'Google Rich Results test', 'aether-seo' ), 'https://search.google.com/test/rich-results?url=' . rawurlencode( $url ), true );
			$add( 'schema', __( 'Schema validator', 'aether-seo' ), 'https://validator.schema.org/#url=' . rawurlencode( $url ), true );
			if ( Modules::on( 'speed' ) && current_user_can( 'aether_seo_reports' ) ) {
				$add( 'speed', __( 'Test speed', 'aether-seo' ), admin_url( 'admin.php?page=aether-seo-speed&url=' . rawurlencode( $url ) ) );
			}
			if ( $post && Modules::on( 'markdown' ) ) {
				$add( 'md', __( 'Markdown copy for AI agents', 'aether-seo' ), \AetherSEO\Markdown\Markdown::url( $post ), true );
			}
		}
		if ( Modules::on( 'llms' ) ) {
			$add( 'llms', 'llms.txt', \AetherSEO\Llms\Llms::url(), true );
		}
		if ( Modules::outputs( 'sitemaps' ) ) {
			$add( 'sitemap', __( 'XML sitemap', 'aether-seo' ), \AetherSEO\Sitemaps\Sitemaps::index_url(), true );
		}
		if ( current_user_can( 'aether_seo_settings' ) ) {
			$add( 'settings', __( 'Settings', 'aether-seo' ), admin_url( 'admin.php?page=aether-seo-settings' ) );
		}
	}
}
