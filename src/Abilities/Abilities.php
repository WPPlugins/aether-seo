<?php
/**
 * WordPress Abilities API (WordPress 6.9+): Aether SEO's main actions as
 * abilities, so AI agents can use them through the REST API, the WordPress
 * MCP Adapter or the site's own AI features: analyze a post, read and
 * update its SEO fields, find weak pages, read llms.txt and site health,
 * add a redirect, test speed. Each one checks the same capability as the
 * screen it mirrors.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Abilities;

use AetherSEO\Admin\Admin;
use AetherSEO\Admin\Metabox;
use AetherSEO\Analysis\Scores;
use AetherSEO\Analysis\Analyzer;
use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

class Abilities {

	const CATEGORY = 'aether-seo';

	public static function register() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
	}

	public static function category() {
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => __( 'SEO and AI search', 'aether-seo' ),
					'description' => __( 'Search engine and AI search optimization by Aether SEO.', 'aether-seo' ),
				)
			);
		}
	}

	/** @return array ability name => args (without category). */
	public static function definitions() {
		$post_id = array(
			'type'        => 'integer',
			'description' => __( 'Post ID.', 'aether-seo' ),
			'minimum'     => 1,
		);
		$can_post = function ( $input ) {
			$id = is_array( $input ) && isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
			return $id > 0 && current_user_can( 'edit_post', $id );
		};
		return array(
			'aether-seo/analyze-post'    => array(
				'label'               => __( 'Analyze a post', 'aether-seo' ),
				'description'         => __( 'Score a post for SEO, GEO (how quotable it is for AI answers) and readability, with every check and how to fix it.', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'post_id' => $post_id ),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'analyze' ),
				'permission_callback' => $can_post,
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'idempotent' => true ) ),
			),
			'aether-seo/get-post-seo'    => array(
				'label'               => __( 'Get a post\'s SEO fields', 'aether-seo' ),
				'description'         => __( 'The SEO title, meta description, focus keyphrase, noindex, canonical URL and scores of a post, as stored and as printed.', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'post_id' => $post_id ),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'get_post_seo' ),
				'permission_callback' => $can_post,
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'idempotent' => true ) ),
			),
			'aether-seo/update-post-seo' => array(
				'label'               => __( 'Update a post\'s SEO fields', 'aether-seo' ),
				'description'         => __( 'Set the SEO title, meta description, focus keyphrase or related keyphrases of a post. Omitted fields are left as they are; an empty string clears a field.', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'     => $post_id,
						'title'       => array(
							'type'        => 'string',
							/* translators: %s: a template variable, %sitename%. */
							'description' => sprintf( __( 'SEO title (template variables like %s work).', 'aether-seo' ), '%sitename%' ),
						),
						'description' => array( 'type' => 'string', 'description' => __( 'Meta description, 120–160 characters.', 'aether-seo' ) ),
						'focus'       => array( 'type' => 'string', 'description' => __( 'Focus keyphrase.', 'aether-seo' ) ),
						'related'     => array( 'type' => 'string', 'description' => __( 'Up to four related keyphrases, comma separated.', 'aether-seo' ) ),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'update_post_seo' ),
				'permission_callback' => $can_post,
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			),
			'aether-seo/find-weak-pages' => array(
				'label'               => __( 'Find pages to improve', 'aether-seo' ),
				'description'         => __( 'Published pages with the lowest SEO or GEO scores, or with no meta description.', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'by'    => array( 'type' => 'string', 'enum' => array( 'seo', 'geo', 'no_description' ), 'default' => 'seo' ),
						'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'weak_pages' ),
				'permission_callback' => function () {
					return current_user_can( 'aether_seo_reports' );
				},
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'idempotent' => true ) ),
			),
			'aether-seo/site-health'     => array(
				'label'               => __( 'SEO health of the site', 'aether-seo' ),
				'description'         => __( 'Average SEO and GEO scores and counts of pages missing descriptions or keyphrases, scoring low or kept out of search.', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'health' ),
				'permission_callback' => function () {
					return current_user_can( 'aether_seo_reports' );
				},
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'idempotent' => true ) ),
			),
			'aether-seo/get-llms-txt'    => array(
				'label'               => __( 'Read llms.txt', 'aether-seo' ),
				'description'         => __( 'The site\'s llms.txt: the Markdown map of the site Aether SEO publishes for AI assistants.', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'llms' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'idempotent' => true ) ),
			),
			'aether-seo/add-redirect'    => array(
				'label'               => __( 'Add a redirect', 'aether-seo' ),
				'description'         => __( 'Redirect a path of this site to another URL (301 permanent by default; 410 marks a page as gone).', 'aether-seo' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'source' => array( 'type' => 'string', 'description' => __( 'Old path, e.g. /old-page.', 'aether-seo' ) ),
						'target' => array( 'type' => 'string', 'description' => __( 'New path or URL (empty for 410).', 'aether-seo' ) ),
						'code'   => array( 'type' => 'integer', 'enum' => array( 301, 302, 307, 410, 451 ), 'default' => 301 ),
					),
					'required'             => array( 'source' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'add_redirect' ),
				'permission_callback' => function () {
					return current_user_can( 'aether_seo_redirects' );
				},
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ) ),
			),
		);
	}

	public static function abilities() {
		if ( ! function_exists( 'wp_register_ability' ) || ! apply_filters( 'aether_seo_abilities', true ) ) {
			return;
		}
		foreach ( self::definitions() as $name => $args ) {
			$args['category']             = self::CATEGORY;
			$args['meta']['show_in_rest'] = true;
			$args['meta']['public']       = true; // Listed for the MCP Adapter's default server.
			wp_register_ability( $name, $args );
		}
	}

	/**
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function analyze( $input ) {
		$post = get_post( (int) $input['post_id'] );
		if ( ! $post ) {
			return new \WP_Error( 'aether_no_post', __( 'Post not found.', 'aether-seo' ) );
		}
		$result = Analyzer::analyze( Scores::input( $post ) );
		$slim   = function ( $part ) {
			return array(
				'score'  => $part['score'],
				'checks' => array_map(
					function ( $c ) {
						return array(
							'status' => $c['status'],
							'found'  => $c['label'],
							'fix'    => $c['tip'],
						);
					},
					$part['checks']
				),
			);
		};
		return array(
			'seo'         => $slim( $result['seo'] ),
			'geo'         => $slim( $result['geo'] ),
			'readability' => $slim( $result['read'] ),
			'stats'       => $result['stats'],
		);
	}

	/**
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function get_post_seo( $input ) {
		$post = get_post( (int) $input['post_id'] );
		if ( ! $post ) {
			return new \WP_Error( 'aether_no_post', __( 'Post not found.', 'aether-seo' ) );
		}
		$ctx = Context::post( $post );
		return array(
			'url'         => get_permalink( $post ),
			'title'       => (string) get_post_meta( $post->ID, '_aether_title', true ),
			'description' => (string) get_post_meta( $post->ID, '_aether_desc', true ),
			'focus'       => (string) get_post_meta( $post->ID, '_aether_focus', true ),
			'related'     => (string) get_post_meta( $post->ID, '_aether_focus_related', true ),
			'printed'     => array(
				'title'       => $ctx['title'],
				'description' => $ctx['desc'],
				'noindex'     => $ctx['noindex'],
				'canonical'   => '' !== $ctx['canonical_custom'] ? $ctx['canonical_custom'] : get_permalink( $post ),
			),
			'scores'      => array(
				'seo'         => (int) get_post_meta( $post->ID, '_aether_seo_score', true ),
				'geo'         => (int) get_post_meta( $post->ID, '_aether_geo_score', true ),
				'readability' => (int) get_post_meta( $post->ID, '_aether_read_score', true ),
			),
		);
	}

	/**
	 * @param array $input post_id, title, description, focus, related.
	 * @return array|\WP_Error
	 */
	public static function update_post_seo( $input ) {
		$post = get_post( (int) $input['post_id'] );
		if ( ! $post ) {
			return new \WP_Error( 'aether_no_post', __( 'Post not found.', 'aether-seo' ) );
		}
		$map = array(
			'title'       => array( '_aether_title', 'text' ),
			'description' => array( '_aether_desc', 'textarea' ),
			'focus'       => array( '_aether_focus', 'text' ),
			'related'     => array( '_aether_focus_related', 'text' ),
		);
		foreach ( $map as $field => $info ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$value = Metabox::clean( $input[ $field ], $info[1] );
			if ( '' === $value ) {
				delete_post_meta( $post->ID, $info[0] );
			} else {
				update_post_meta( $post->ID, $info[0], $value );
			}
		}
		Scores::update( $post );
		\AetherSEO\Core\Cache::bump();
		return self::get_post_seo( $input );
	}

	/**
	 * @param array $input by, limit.
	 * @return array[]
	 */
	public static function weak_pages( $input ) {
		$by    = isset( $input['by'] ) ? (string) $input['by'] : 'seo';
		$limit = isset( $input['limit'] ) ? max( 1, min( 100, (int) $input['limit'] ) ) : 20;
		$args  = array(
			'post_type'      => Metabox::post_types(),
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'no_found_rows'  => true,
		);
		if ( 'no_description' === $by ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small, on request.
				array(
					'key'     => '_aether_desc',
					'compare' => 'NOT EXISTS',
				),
			);
		} else {
			$args['meta_key'] = 'geo' === $by ? '_aether_geo_score' : '_aether_seo_score'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, on request.
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'ASC';
		}
		$out = array();
		foreach ( get_posts( $args ) as $post ) {
			$out[] = array(
				'post_id' => $post->ID,
				'title'   => get_the_title( $post ),
				'url'     => get_permalink( $post ),
				'seo'     => (int) get_post_meta( $post->ID, '_aether_seo_score', true ),
				'geo'     => (int) get_post_meta( $post->ID, '_aether_geo_score', true ),
			);
		}
		return $out;
	}

	/** @return array Dashboard counts. */
	public static function health() {
		return Admin::health();
	}

	/** @return array|\WP_Error llms.txt */
	public static function llms() {
		if ( ! Modules::on( 'llms' ) ) {
			return new \WP_Error( 'aether_llms_off', __( 'The llms.txt module is switched off.', 'aether-seo' ) );
		}
		return array(
			'url'      => \AetherSEO\Llms\Llms::url(),
			'markdown' => \AetherSEO\Llms\Llms::build(),
		);
	}

	/**
	 * @param array $input source, target, code.
	 * @return array|\WP_Error
	 */
	public static function add_redirect( $input ) {
		$id = \AetherSEO\Redirects\Redirects::add( (string) $input['source'], isset( $input['target'] ) ? (string) $input['target'] : '', isset( $input['code'] ) ? (int) $input['code'] : 301, 'ability' );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array(
			'id'     => (int) $id,
			'source' => \AetherSEO\Redirects\Redirects::normalize( (string) $input['source'] ),
		);
	}
}
