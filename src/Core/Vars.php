<?php
/**
 * Template variables such as %title% %sep% %sitename% in titles and descriptions.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Vars {

	/** @return array variable => description, for the settings help. */
	public static function help() {
		return array(
			'%title%'            => __( 'Post, page or term title', 'aether-seo' ),
			'%sitename%'         => __( 'Site title', 'aether-seo' ),
			'%tagline%'          => __( 'Site tagline', 'aether-seo' ),
			'%sep%'              => __( 'Separator', 'aether-seo' ),
			'%excerpt%'          => __( 'Excerpt, or the start of the content', 'aether-seo' ),
			'%category%'         => __( 'Primary category', 'aether-seo' ),
			'%term%'             => __( 'Term name on archives', 'aether-seo' ),
			'%term_description%' => __( 'Term description', 'aether-seo' ),
			'%author%'           => __( 'Author name', 'aether-seo' ),
			'%author_bio%'       => __( 'Author biography', 'aether-seo' ),
			'%date%'             => __( 'Publish date, or the archive date', 'aether-seo' ),
			'%modified%'         => __( 'Last modified date', 'aether-seo' ),
			'%search%'           => __( 'Search phrase', 'aether-seo' ),
			'%page%'             => __( '"Page 2 of 5" on paginated views', 'aether-seo' ),
			'%pt_plural%'        => __( 'Post type name (plural)', 'aether-seo' ),
			'%pt_singular%'      => __( 'Post type name (singular)', 'aether-seo' ),
			'%focus_keyword%'    => __( 'Focus keyphrase', 'aether-seo' ),
			'%currentyear%'      => __( 'Current year', 'aether-seo' ),
			'%parent_title%'     => __( 'Parent page title', 'aether-seo' ),
		);
	}

	/**
	 * Replace the variables in a template.
	 *
	 * @param string $template Template.
	 * @param array  $ctx      Keys: post, term, user, search, date, post_type, paged, max_pages.
	 * @return string
	 */
	public static function replace( $template, array $ctx = array() ) {
		// Shortcodes first (any plugin's, the theme's or ours), then the %variables%.
		$template = Text::shortcodes( (string) $template );
		if ( false === strpos( $template, '%' ) ) {
			return self::clean( $template );
		}
		$post = isset( $ctx['post'] ) && $ctx['post'] instanceof \WP_Post ? $ctx['post'] : null;
		$term = isset( $ctx['term'] ) && $ctx['term'] instanceof \WP_Term ? $ctx['term'] : null;
		$user = isset( $ctx['user'] ) && $ctx['user'] instanceof \WP_User ? $ctx['user'] : null;
		if ( ! $user && $post ) {
			$user = get_userdata( (int) $post->post_author );
		}
		$values = array(
			'%sitename%'    => get_bloginfo( 'name' ),
			'%tagline%'     => get_bloginfo( 'description' ),
			'%sep%'         => self::separator(),
			'%currentyear%' => wp_date( 'Y' ),
			'%search%'      => isset( $ctx['search'] ) ? (string) $ctx['search'] : '',
			'%page%'        => self::page( $ctx ),
		);
		// Only compute what the template asks for: excerpts and terms cost queries.
		if ( preg_match_all( '/%[a-z_]+%/', $template, $found ) ) {
			foreach ( array_unique( $found[0] ) as $var ) {
				if ( isset( $values[ $var ] ) ) {
					continue;
				}
				$values[ $var ] = self::value( $var, $post, $term, $user, $ctx );
			}
		}
		/**
		 * Filter the variable values before they are replaced.
		 *
		 * @param array  $values   variable => value.
		 * @param string $template Template.
		 * @param array  $ctx      Context.
		 */
		$values = (array) apply_filters( 'aether_seo_vars', $values, $template, $ctx );
		return self::clean( strtr( $template, array_map( 'strval', $values ) ) );
	}

	/**
	 * @param string        $var  Variable.
	 * @param \WP_Post|null $post Post.
	 * @param \WP_Term|null $term Term.
	 * @param \WP_User|null $user Author.
	 * @param array         $ctx  Context.
	 * @return string
	 */
	private static function value( $var, $post, $term, $user, $ctx ) {
		switch ( $var ) {
			case '%title%':
				if ( $post ) {
					return get_the_title( $post );
				}
				return $term ? $term->name : '';
			case '%term%':
				return $term ? $term->name : '';
			case '%term_description%':
				return $term ? Text::plain( term_description( $term ) ) : '';
			case '%excerpt%':
				return $post ? Text::excerpt( $post ) : '';
			case '%category%':
				return $post ? self::primary_category( $post ) : '';
			case '%author%':
				return $user ? $user->display_name : '';
			case '%author_bio%':
				return $user ? Text::plain( $user->description ) : '';
			case '%date%':
				if ( ! empty( $ctx['date'] ) ) {
					return (string) $ctx['date'];
				}
				return $post ? get_the_date( '', $post ) : '';
			case '%modified%':
				return $post ? get_the_modified_date( '', $post ) : '';
			case '%pt_plural%':
			case '%pt_singular%':
				$type = isset( $ctx['post_type'] ) ? $ctx['post_type'] : ( $post ? $post->post_type : '' );
				$obj  = $type ? get_post_type_object( $type ) : null;
				if ( ! $obj ) {
					return '';
				}
				return '%pt_plural%' === $var ? $obj->labels->name : $obj->labels->singular_name;
			case '%focus_keyword%':
				return $post ? (string) get_post_meta( $post->ID, '_aether_focus', true ) : '';
			case '%parent_title%':
				return $post && $post->post_parent ? get_the_title( $post->post_parent ) : '';
		}
		return ''; // Unknown variables are removed.
	}

	/**
	 * Primary category: the one set in the editor, else the first.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function primary_category( $post ) {
		$primary = (int) get_post_meta( $post->ID, '_aether_primary_category', true );
		if ( $primary ) {
			$term = get_term( $primary, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				return $term->name;
			}
		}
		$cats = get_the_category( $post->ID );
		return $cats ? $cats[0]->name : '';
	}

	/** @return string The separator character. */
	public static function separator() {
		$sep = (string) Options::get( 'separator', '-' );
		return '' === $sep ? '-' : $sep;
	}

	/**
	 * "Page 2 of 5" on paginated views, empty on page 1.
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	private static function page( $ctx ) {
		$paged = isset( $ctx['paged'] ) ? (int) $ctx['paged'] : 0;
		if ( $paged < 2 ) {
			return '';
		}
		$max = isset( $ctx['max_pages'] ) ? (int) $ctx['max_pages'] : 0;
		/* translators: 1: current page, 2: total pages. */
		return $max > 1 ? sprintf( __( 'Page %1$d of %2$d', 'aether-seo' ), $paged, $max ) : sprintf( __( 'Page %d', 'aether-seo' ), $paged );
	}

	/**
	 * Tidy a replaced template: no doubled or dangling separators, single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $text ) ) );
		$sep  = preg_quote( self::separator(), '/' );
		$text = preg_replace( '/(' . $sep . ')(\s*' . $sep . ')+/u', '$1', $text );
		$text = preg_replace( '/^(\s*' . $sep . '\s*)+|(\s*' . $sep . '\s*)+$/u', '', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}
}
