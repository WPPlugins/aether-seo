<?php
/**
 * JSON-LD: one connected @graph per page (WebSite, Organization or Person,
 * WebPage, primary image, BreadcrumbList, Article and its author). Nodes
 * reference each other by @id, which is what search and AI engines use to
 * tie the page to the entity that publishes it.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Frontend;

use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Schema {

	/** Article types the editor can pick. */
	const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'ScholarlyArticle', 'none' );

	public static function register() {
		add_action( 'wp', array( __CLASS__, 'setup' ) );
	}

	public static function setup() {
		remove_action( 'wp_head', array( __CLASS__, 'print_graph' ), 2 );
		if ( is_admin() || is_feed() || ! Modules::outputs( 'schema' ) ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'print_graph' ), 2 );
	}

	public static function print_graph() {
		$graph = self::graph();
		if ( ! $graph ) {
			return;
		}
		echo '<script type="application/ld+json" class="aether-seo-schema">';
		// < > & are hex-escaped, so nothing in the graph can close the script tag.
		echo wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		);
		echo "</script>\n";
	}

	/** @return array Graph nodes for the current page. */
	public static function graph() {
		$ctx    = Context::current();
		$home   = home_url( '/' );
		$entity = self::entity();
		$graph  = array();
		if ( $entity ) {
			$graph[] = $entity;
		}
		$website = array(
			'@type'       => 'WebSite',
			'@id'         => $home . '#website',
			'url'         => $home,
			'name'        => get_bloginfo( 'name' ),
			'inLanguage'  => get_bloginfo( 'language' ),
		);
		if ( '' !== get_bloginfo( 'description' ) ) {
			$website['description'] = get_bloginfo( 'description' );
		}
		if ( $entity ) {
			$website['publisher'] = array( '@id' => $entity['@id'] );
		}
		$website['potentialAction'] = array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => add_query_arg( 's', '{search_term_string}', $home ),
			),
			'query-input' => 'required name=search_term_string',
		);
		$graph[] = $website;

		if ( in_array( $ctx['type'], array( '404', 'other' ), true ) || ( '' === $ctx['canonical'] && 'search' !== $ctx['type'] ) ) {
			return self::filter( $graph, $ctx );
		}

		$url     = 'search' === $ctx['type'] ? get_search_link() : $ctx['canonical'];
		$webpage = array(
			'@type'      => $ctx['page_type'],
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => $ctx['title'],
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( '' !== $ctx['desc'] ) {
			$webpage['description'] = $ctx['desc'];
		}
		if ( in_array( $ctx['type'], array( 'home', 'front' ), true ) && $entity ) {
			$webpage['about'] = array( '@id' => $entity['@id'] );
		}
		if ( $ctx['image'] && $ctx['post'] ) {
			$image   = self::image_node( $ctx['image'], $url . '#primaryimage' );
			$graph[] = $image;
			$webpage['primaryImageOfPage'] = array( '@id' => $image['@id'] );
		}
		if ( $ctx['post'] ) {
			$webpage['datePublished'] = get_post_time( 'c', true, $ctx['post'] );
			$webpage['dateModified']  = get_post_modified_time( 'c', true, $ctx['post'] );
		}
		$trail = Breadcrumbs::trail();
		if ( count( $trail ) > 1 ) {
			$list = array();
			foreach ( array_values( $trail ) as $i => $item ) {
				$el = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $item['name'],
				);
				if ( '' !== $item['url'] && $i < count( $trail ) - 1 ) {
					$el['item'] = $item['url'];
				}
				$list[] = $el;
			}
			$graph[]               = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $list,
			);
			$webpage['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}
		if ( 'author' === $ctx['type'] && $ctx['user'] ) {
			$person = self::person( $ctx['user']->ID );
			if ( $person ) {
				$webpage['mainEntity'] = array( '@id' => $person['@id'] );
				$graph[]               = $person;
			}
		}
		$graph[] = $webpage;

		if ( 'singular' === $ctx['type'] && $ctx['post'] ) {
			$article = self::article( $ctx['post'], $url, $entity, isset( $image ) ? $image : null );
			if ( $article ) {
				$graph[] = $article;
				$author  = self::person( (int) $ctx['post']->post_author );
				if ( $author && ( ! $entity || $entity['@id'] !== $author['@id'] ) ) {
					$graph[] = $author;
				}
			}
		}
		return self::filter( $graph, $ctx );
	}

	/**
	 * Article node for a post, unless the type is "none".
	 *
	 * @param \WP_Post   $post   Post.
	 * @param string     $url    Canonical URL.
	 * @param array|null $entity Publisher node.
	 * @param array|null $image  Primary image node.
	 * @return array|null
	 */
	public static function article( $post, $url, $entity, $image ) {
		$type = self::article_type( $post );
		if ( 'none' === $type ) {
			return null;
		}
		$node = array(
			'@type'            => $type,
			'@id'              => $url . '#article',
			'isPartOf'         => array( '@id' => $url . '#webpage' ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'headline'         => Text::trim_to( get_the_title( $post ), 110 ),
			'datePublished'    => get_post_time( 'c', true, $post ),
			'dateModified'     => get_post_modified_time( 'c', true, $post ),
			'wordCount'        => count( Text::words( Text::content( $post ) ) ),
			'inLanguage'       => get_bloginfo( 'language' ),
		);
		$person = self::person( (int) $post->post_author );
		if ( $person ) {
			$node['author'] = array(
				'@id'  => $person['@id'],
				'name' => $person['name'],
			);
		}
		if ( $entity ) {
			$node['publisher'] = array( '@id' => $entity['@id'] );
		}
		if ( $image ) {
			$node['image'] = array( '@id' => $image['@id'] );
		}
		$cats = get_the_category( $post->ID );
		if ( $cats ) {
			$node['articleSection'] = wp_list_pluck( $cats, 'name' );
		}
		$tags = get_the_tags( $post->ID );
		if ( $tags && ! is_wp_error( $tags ) ) {
			$node['keywords'] = wp_list_pluck( $tags, 'name' );
		}
		return $node;
	}

	/**
	 * Article type: the post's own, the post type's default, else none for pages.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function article_type( $post ) {
		$own = (string) get_post_meta( $post->ID, '_aether_article_type', true );
		if ( in_array( $own, self::ARTICLE_TYPES, true ) ) {
			return $own;
		}
		$set = Options::pt( $post->post_type );
		if ( 'article' !== $set['schema'] ) {
			return 'none';
		}
		$default = (string) Options::get( 'schema.article', 'Article' );
		return in_array( $default, self::ARTICLE_TYPES, true ) ? $default : 'Article';
	}

	/** @return array|null Organization or Person node for the site. */
	public static function entity() {
		$set  = Options::get( 'schema' );
		$home = home_url( '/' );
		if ( 'person' === $set['entity'] ) {
			return $set['person_user'] ? self::person( (int) $set['person_user'], true ) : null;
		}
		$node = array(
			'@type' => 'Organization',
			'@id'   => $home . '#organization',
			'name'  => '' !== trim( $set['name'] ) ? $set['name'] : get_bloginfo( 'name' ),
			'url'   => $home,
		);
		$logo = (int) $set['logo'] && wp_attachment_is_image( (int) $set['logo'] ) ? (int) $set['logo'] : trim( (string) $set['logo_url'] );
		if ( ! $logo ) {
			$logo = (int) get_theme_mod( 'custom_logo' );
		}
		if ( $logo ) {
			$image = Context::image_from( $logo );
			if ( $image ) {
				$node['logo']  = self::image_node( $image, $home . '#logo' );
				$node['image'] = array( '@id' => $home . '#logo' );
			}
		}
		$same = self::same_as( $set['same_as'] );
		if ( $same ) {
			$node['sameAs'] = $same;
		}
		return $node;
	}

	/**
	 * Person node for a user.
	 *
	 * @param int  $user_id  User.
	 * @param bool $as_site  The site's own entity (gets the site's sameAs).
	 * @return array|null
	 */
	public static function person( $user_id, $as_site = false ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}
		$node = array(
			'@type' => 'Person',
			'@id'   => home_url( '/' ) . '#/schema/person/' . (int) $user->ID, // Stable and public (author archives show the ID too); never derived from the auth salts.
			'name'  => $user->display_name,
		);
		if ( count_user_posts( $user->ID, 'post', true ) ) {
			$node['url'] = get_author_posts_url( $user->ID );
		}
		if ( '' !== trim( $user->description ) ) {
			$node['description'] = Text::plain( $user->description );
		}
		$avatar = get_avatar_url( $user->ID, array( 'size' => 256 ) );
		if ( $avatar ) {
			$node['image'] = array(
				'@type' => 'ImageObject',
				'url'   => $avatar,
			);
		}
		$same = array();
		if ( '' !== $user->user_url ) {
			$same[] = $user->user_url;
		}
		if ( $as_site ) {
			$same = array_merge( $same, self::same_as( Options::get( 'schema.same_as', '' ) ) );
		}
		if ( $same ) {
			$node['sameAs'] = array_values( array_unique( $same ) );
		}
		return $node;
	}

	/**
	 * @param array  $image Image from Context::image_from().
	 * @param string $id    Node @id.
	 * @return array
	 */
	private static function image_node( $image, $id ) {
		$node = array(
			'@type'      => 'ImageObject',
			'@id'        => $id,
			'url'        => $image['url'],
			'contentUrl' => $image['url'],
		);
		if ( $image['width'] ) {
			$node['width']  = $image['width'];
			$node['height'] = $image['height'];
		}
		if ( '' !== $image['alt'] ) {
			$node['caption'] = $image['alt'];
		}
		return $node;
	}

	/**
	 * Profile URLs, one per line.
	 *
	 * @param string $text Lines.
	 * @return string[]
	 */
	private static function same_as( $text ) {
		$out = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $text ) as $line ) {
			$line = esc_url_raw( trim( $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * @param array $graph Nodes.
	 * @param array $ctx   Resolved values.
	 * @return array
	 */
	private static function filter( $graph, $ctx ) {
		/**
		 * Filter the JSON-LD graph. Add nodes (FAQPage, Product, LocalBusiness…) or change them.
		 *
		 * @param array $graph Nodes.
		 * @param array $ctx   Resolved values for the page.
		 */
		return array_values( array_filter( (array) apply_filters( 'aether_seo_schema_graph', $graph, $ctx ) ) );
	}
}
