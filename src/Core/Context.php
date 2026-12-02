<?php
/**
 * Resolves the SEO values (title, description, canonical, robots, image) of
 * the current request or of a given post or term. Head, schema, sitemaps,
 * llms.txt and the editor preview all read from here, so they always agree.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Context {

	/** @var array|null */
	private static $current = null;

	/** Forget the resolved request (tests, or after switch_to_blog). */
	public static function reset() {
		self::$current = null;
	}

	/**
	 * Values for the current request.
	 *
	 * @return array type, title, desc, canonical, noindex, nofollow, image, og_type, post, term, user, page_type.
	 */
	public static function current() {
		if ( null !== self::$current ) {
			return self::$current;
		}
		$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$ctx   = array(
			'paged'     => $paged,
			'max_pages' => isset( $GLOBALS['wp_query']->max_num_pages ) ? (int) $GLOBALS['wp_query']->max_num_pages : 0,
		);
		$out   = array(
			'type'      => 'other',
			'title'     => '',
			'desc'      => '',
			'canonical' => '',
			'noindex'   => false,
			'nofollow'  => false,
			'image'     => null,
			'og_type'   => 'website',
			'og_title'  => '',
			'og_desc'   => '',
			'tw_title'  => '',
			'tw_desc'   => '',
			'post'      => null,
			'term'      => null,
			'user'      => null,
			'page_type' => 'WebPage',
		);

		if ( is_front_page() && is_home() ) {
			$home              = Options::get( 'special.home' );
			$out['type']       = 'home';
			$out['title']      = Vars::replace( $home['title'], $ctx );
			$out['desc']       = Vars::replace( isset( $home['desc'] ) ? $home['desc'] : '', $ctx );
			$out['canonical']  = $paged > 1 ? get_pagenum_link( $paged ) : home_url( '/' );
			$out['page_type']  = 'CollectionPage';
		} elseif ( is_singular() ) {
			$post             = get_queried_object();
			$values           = self::post( $post, $ctx );
			$out              = array_merge( $out, $values );
			$out['type']      = is_front_page() ? 'front' : 'singular';
			$out['post']      = $post;
			$out['canonical'] = '' !== $values['canonical_custom'] ? $values['canonical_custom'] : (string) wp_get_canonical_url( $post );
			if ( is_front_page() ) {
				// A static front page uses the home settings when it has no title of its own.
				$home = Options::get( 'special.home' );
				if ( '' === (string) get_post_meta( $post->ID, '_aether_title', true ) ) {
					$out['title'] = Vars::replace( $home['title'], $ctx + array( 'post' => $post ) );
				}
				if ( '' === (string) get_post_meta( $post->ID, '_aether_desc', true ) && ! empty( $home['desc'] ) ) {
					$out['desc'] = Vars::replace( $home['desc'], $ctx + array( 'post' => $post ) );
				}
				$out['og_type'] = 'website';
			}
		} elseif ( is_home() ) {
			// Posts page.
			$page             = get_queried_object();
			$out['type']      = 'blog';
			$out['page_type'] = 'CollectionPage';
			if ( $page instanceof \WP_Post ) {
				$values           = self::post( $page, $ctx );
				$out              = array_merge( $out, $values );
				$out['og_type']   = 'website';
				$out['post']      = $page;
				$out['canonical'] = $paged > 1 ? get_pagenum_link( $paged ) : get_permalink( $page );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term              = get_queried_object();
			$out               = array_merge( $out, self::term( $term, $ctx ) );
			$out['type']       = 'term';
			$out['term']       = $term;
			$out['page_type']  = 'CollectionPage';
			if ( $paged > 1 && empty( $out['canonical_custom'] ) ) {
				$out['canonical'] = get_pagenum_link( $paged );
			}
		} elseif ( is_author() ) {
			$user              = get_queried_object();
			$set               = Options::get( 'special.author' );
			$out['type']       = 'author';
			$out['user']       = $user;
			$out['title']      = Vars::replace( $set['title'], $ctx + array( 'user' => $user ) );
			$out['desc']       = Vars::replace( isset( $set['desc'] ) ? $set['desc'] : '', $ctx + array( 'user' => $user ) );
			$out['noindex']    = ! empty( $set['noindex'] ) || ! count_user_posts( $user->ID, 'post', true );
			$out['canonical']  = $paged > 1 ? get_pagenum_link( $paged ) : get_author_posts_url( $user->ID );
			$out['og_type']    = 'profile';
			$out['page_type']  = 'ProfilePage';
		} elseif ( is_post_type_archive() ) {
			$type              = get_query_var( 'post_type' );
			$type              = is_array( $type ) ? reset( $type ) : $type;
			$set               = Options::pt( $type );
			$out['type']       = 'pt_archive';
			$out['title']      = Vars::replace( isset( $set['archive_title'] ) ? $set['archive_title'] : '%pt_plural% %page% %sep% %sitename%', $ctx + array( 'post_type' => $type ) );
			$out['desc']       = Vars::replace( isset( $set['archive_desc'] ) ? $set['archive_desc'] : '', $ctx + array( 'post_type' => $type ) );
			$out['noindex']    = ! empty( $set['noindex'] );
			$link              = get_post_type_archive_link( $type );
			$out['canonical']  = $paged > 1 ? get_pagenum_link( $paged ) : ( $link ? $link : '' );
			$out['page_type']  = 'CollectionPage';
		} elseif ( is_date() ) {
			$set               = Options::get( 'special.date' );
			$out['type']       = 'date';
			$out['title']      = Vars::replace( $set['title'], $ctx + array( 'date' => self::archive_date() ) );
			$out['noindex']    = ! empty( $set['noindex'] );
			$out['page_type']  = 'CollectionPage';
		} elseif ( is_search() ) {
			$out['type']       = 'search';
			$out['title']      = Vars::replace( Options::get( 'special.search.title' ), $ctx + array( 'search' => get_search_query( false ) ) );
			$out['noindex']    = true;
			$out['page_type']  = 'SearchResultsPage';
		} elseif ( is_404() ) {
			$out['type']    = '404';
			$out['title']   = Vars::replace( Options::get( 'special.404.title' ), $ctx );
			$out['noindex'] = true;
		}

		if ( null === $out['image'] ) {
			$out['image'] = self::default_image();
		}
		/**
		 * Filter the resolved SEO values for the current request.
		 *
		 * @param array $out Values.
		 */
		self::$current = (array) apply_filters( 'aether_seo_context', $out );
		return self::$current;
	}

	/**
	 * Values for one post.
	 *
	 * @param \WP_Post $post Post.
	 * @param array    $ctx  Extra template context (paged).
	 * @return array
	 */
	public static function post( $post, array $ctx = array() ) {
		$set   = Options::pt( $post->post_type );
		$ctx   = $ctx + array( 'post' => $post );
		$title = (string) get_post_meta( $post->ID, '_aether_title', true );
		$title = Vars::replace( '' !== $title ? $title : $set['title'], $ctx );
		$desc  = self::description( $post, $ctx );
		$og_title = (string) get_post_meta( $post->ID, '_aether_og_title', true );
		$og_desc  = (string) get_post_meta( $post->ID, '_aether_og_desc', true );
		$tw_title = (string) get_post_meta( $post->ID, '_aether_tw_title', true );
		$tw_desc  = (string) get_post_meta( $post->ID, '_aether_tw_desc', true );
		return array(
			'title'            => $title,
			'desc'             => $desc,
			'canonical_custom' => esc_url_raw( Text::shortcodes( get_post_meta( $post->ID, '_aether_canonical', true ) ) ),
			'noindex'          => self::post_noindex( $post ),
			'nofollow'         => '1' === (string) get_post_meta( $post->ID, '_aether_nofollow', true ),
			'image'            => self::post_image( $post ),
			'og_type'          => 'article',
			'og_title'         => '' !== $og_title ? Vars::replace( $og_title, $ctx ) : '',
			'og_desc'          => '' !== $og_desc ? Vars::replace( $og_desc, $ctx ) : '',
			'tw_title'         => '' !== $tw_title ? Vars::replace( $tw_title, $ctx ) : '',
			'tw_desc'          => '' !== $tw_desc ? Vars::replace( $tw_desc, $ctx ) : '',
			'page_type'        => self::page_type( $post ),
		);
	}

	/**
	 * Meta description of a post: its own, the post type template, else the excerpt.
	 *
	 * @param \WP_Post $post Post.
	 * @param array    $ctx  Extra template context.
	 * @return string
	 */
	public static function description( $post, array $ctx = array() ) {
		$ctx  = $ctx + array( 'post' => $post );
		$own  = (string) get_post_meta( $post->ID, '_aether_desc', true );
		$set  = Options::pt( $post->post_type );
		$desc = Vars::replace( '' !== $own ? $own : $set['desc'], $ctx );
		return '' !== $desc ? $desc : Text::excerpt( $post );
	}

	/**
	 * Is this post kept out of search engines (and sitemaps and llms.txt)?
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function post_noindex( $post ) {
		if ( 'publish' !== $post->post_status && 'inherit' !== $post->post_status ) {
			return true;
		}
		$meta = (string) get_post_meta( $post->ID, '_aether_noindex', true );
		if ( '1' === $meta ) {
			return true;
		}
		if ( 'index' === $meta ) {
			return false;
		}
		$set = Options::pt( $post->post_type );
		return ! empty( $set['noindex'] );
	}

	/**
	 * Values for one term.
	 *
	 * @param \WP_Term $term Term.
	 * @param array    $ctx  Extra template context.
	 * @return array
	 */
	public static function term( $term, array $ctx = array() ) {
		$set    = Options::tax( $term->taxonomy );
		$ctx    = $ctx + array( 'term' => $term );
		$title  = (string) get_term_meta( $term->term_id, '_aether_title', true );
		$desc   = (string) get_term_meta( $term->term_id, '_aether_desc', true );
		$custom = esc_url_raw( Text::shortcodes( get_term_meta( $term->term_id, '_aether_canonical', true ) ) );
		$link   = get_term_link( $term );
		$image  = Text::shortcodes( get_term_meta( $term->term_id, '_aether_og_image', true ) );
		return array(
			'title'            => Vars::replace( '' !== $title ? $title : $set['title'], $ctx ),
			'desc'             => Vars::replace( '' !== $desc ? $desc : $set['desc'], $ctx ),
			'canonical_custom' => $custom,
			'canonical'        => '' !== $custom ? $custom : ( is_wp_error( $link ) ? '' : $link ),
			'noindex'          => self::term_noindex( $term ),
			'nofollow'         => false,
			'image'            => '' !== $image ? self::image_from( $image ) : null,
			'og_type'          => 'website',
		);
	}

	/**
	 * @param \WP_Term $term Term.
	 * @return bool
	 */
	public static function term_noindex( $term ) {
		$meta = (string) get_term_meta( $term->term_id, '_aether_noindex', true );
		if ( '1' === $meta ) {
			return true;
		}
		if ( 'index' === $meta ) {
			return false;
		}
		$set = Options::tax( $term->taxonomy );
		return ! empty( $set['noindex'] );
	}

	/**
	 * Social image for a post: its own, the featured image, else the site default.
	 *
	 * @param \WP_Post $post Post.
	 * @return array|null url, width, height, alt, id.
	 */
	public static function post_image( $post ) {
		$custom = Text::shortcodes( get_post_meta( $post->ID, '_aether_og_image', true ) );
		if ( '' !== $custom ) {
			$image = self::image_from( $custom );
			if ( $image ) {
				return $image;
			}
		}
		if ( 'attachment' === $post->post_type && wp_attachment_is_image( $post ) ) {
			return self::image_from( $post->ID );
		}
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb ) {
			return self::image_from( $thumb );
		}
		return null;
	}

	/** @return array|null The site's default social image. */
	public static function default_image() {
		$id    = (int) Options::get( 'social.default_image' );
		$image = $id ? self::image_from( $id ) : null;
		$url   = trim( (string) Options::get( 'social.image_url', '' ) );
		return $image ? $image : ( '' !== $url ? self::image_from( $url ) : null );
	}

	/**
	 * Image details from an attachment ID or a URL.
	 *
	 * @param int|string $image Attachment ID or URL.
	 * @return array|null
	 */
	public static function image_from( $image ) {
		$id = is_numeric( $image ) ? (int) $image : attachment_url_to_postid( (string) $image );
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				return array(
					'id'     => $id,
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				);
			}
		}
		if ( ! is_numeric( $image ) && wp_http_validate_url( (string) $image ) ) {
			return array(
				'id'     => 0,
				'url'    => (string) $image,
				'width'  => 0,
				'height' => 0,
				'alt'    => '',
			);
		}
		return null;
	}

	/**
	 * Schema.org page type for a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function page_type( $post ) {
		$type = (string) get_post_meta( $post->ID, '_aether_page_type', true );
		$ok   = array( 'WebPage', 'AboutPage', 'ContactPage', 'FAQPage', 'QAPage', 'CollectionPage', 'ItemPage', 'CheckoutPage', 'ProfilePage', 'MedicalWebPage' );
		return in_array( $type, $ok, true ) ? $type : 'WebPage';
	}

	/** @return string Human date of the current date archive. */
	private static function archive_date() {
		if ( is_day() ) {
			return get_the_date();
		}
		if ( is_month() ) {
			return get_the_date( 'F Y' );
		}
		return get_the_date( 'Y' );
	}
}
