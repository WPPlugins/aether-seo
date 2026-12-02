<?php
/**
 * Breadcrumb trail for the current page: used by the BreadcrumbList schema
 * and printed by [aether_breadcrumbs] or aether_seo_breadcrumbs().
 *
 * @package AetherSEO
 */

namespace AetherSEO\Frontend;

use AetherSEO\Core\Context;

defined( 'ABSPATH' ) || exit;

class Breadcrumbs {

	public static function register() {
		add_shortcode( 'aether_breadcrumbs', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Trail items, home first.
	 *
	 * @return array[] name, url.
	 */
	public static function trail() {
		$ctx   = Context::current();
		$items = array(
			array(
				'name' => __( 'Home', 'aether-seo' ),
				'url'  => home_url( '/' ),
			),
		);
		switch ( $ctx['type'] ) {
			case 'singular':
				$post = $ctx['post'];
				if ( 'post' === $post->post_type ) {
					$blog = (int) get_option( 'page_for_posts' );
					if ( $blog && 'page' === get_option( 'show_on_front' ) ) {
						$items[] = self::item( get_the_title( $blog ), get_permalink( $blog ) );
					}
					$cat = self::primary_term( $post );
					if ( $cat ) {
						foreach ( array_reverse( get_ancestors( $cat->term_id, 'category', 'taxonomy' ) ) as $id ) {
							$parent  = get_term( $id, 'category' );
							$items[] = self::item( $parent->name, get_term_link( $parent ) );
						}
						$items[] = self::item( $cat->name, get_term_link( $cat ) );
					}
				} else {
					$obj = get_post_type_object( $post->post_type );
					if ( $obj && $obj->has_archive ) {
						$items[] = self::item( $obj->labels->name, get_post_type_archive_link( $post->post_type ) );
					}
					foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
						$items[] = self::item( get_the_title( $id ), get_permalink( $id ) );
					}
				}
				$items[] = self::item( get_the_title( $post ), get_permalink( $post ) );
				break;
			case 'blog':
				if ( $ctx['post'] ) {
					$items[] = self::item( get_the_title( $ctx['post'] ), get_permalink( $ctx['post'] ) );
				}
				break;
			case 'term':
				$term = $ctx['term'];
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
					$parent  = get_term( $id, $term->taxonomy );
					$items[] = self::item( $parent->name, get_term_link( $parent ) );
				}
				$items[] = self::item( $term->name, get_term_link( $term ) );
				break;
			case 'author':
				$items[] = self::item( $ctx['user']->display_name, get_author_posts_url( $ctx['user']->ID ) );
				break;
			case 'pt_archive':
				$items[] = self::item( post_type_archive_title( '', false ), $ctx['canonical'] );
				break;
			case 'search':
				/* translators: %s: search phrase. */
				$items[] = self::item( sprintf( __( 'Search results for "%s"', 'aether-seo' ), get_search_query( false ) ), '' );
				break;
			case '404':
				$items[] = self::item( __( 'Page not found', 'aether-seo' ), '' );
				break;
			case 'date':
				$items[] = self::item( wp_strip_all_tags( get_the_archive_title() ), '' );
				break;
		}
		/**
		 * Filter the breadcrumb trail.
		 *
		 * @param array[] $items name, url.
		 * @param array   $ctx   Resolved values.
		 */
		return (array) apply_filters( 'aether_seo_breadcrumbs', $items, $ctx );
	}

	/**
	 * Primary category of a post (set in the editor), else the first.
	 *
	 * @param \WP_Post $post Post.
	 * @return \WP_Term|null
	 */
	public static function primary_term( $post ) {
		$id = (int) get_post_meta( $post->ID, '_aether_primary_category', true );
		if ( $id ) {
			$term = get_term( $id, 'category' );
			if ( $term instanceof \WP_Term ) {
				return $term;
			}
		}
		$cats = get_the_category( $post->ID );
		return $cats ? $cats[0] : null;
	}

	/**
	 * @param array $atts Shortcode attributes: separator.
	 * @return string HTML.
	 */
	public static function shortcode( $atts = array() ) {
		$atts  = shortcode_atts( array( 'separator' => '›' ), $atts, 'aether_breadcrumbs' );
		$items = self::trail();
		$last  = count( $items ) - 1;
		$parts = array();
		foreach ( $items as $i => $item ) {
			$name    = esc_html( $item['name'] );
			$parts[] = $i < $last && '' !== $item['url'] ? '<a href="' . esc_url( $item['url'] ) . '">' . $name . '</a>' : '<span aria-current="page">' . $name . '</span>';
		}
		$sep = ' <span class="aether-breadcrumbs__sep" aria-hidden="true">' . esc_html( $atts['separator'] ) . '</span> ';
		return '<nav class="aether-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'aether-seo' ) . '">' . implode( $sep, $parts ) . '</nav>';
	}

	/**
	 * @param string           $name Name.
	 * @param string|\WP_Error $url  URL.
	 * @return array
	 */
	private static function item( $name, $url ) {
		return array(
			'name' => wp_strip_all_tags( (string) $name ),
			'url'  => is_wp_error( $url ) ? '' : (string) $url,
		);
	}
}

