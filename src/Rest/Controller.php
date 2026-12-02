<?php
/**
 * REST routes under aether-seo/v1: live analysis for the editor, AI
 * suggestions and the importer's batches.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Rest;

use AetherSEO\Ai\Assistant;
use AetherSEO\Analysis\Analyzer;
use AetherSEO\Analysis\Scores;
use AetherSEO\Core\Options;
use AetherSEO\Core\Text;
use AetherSEO\Core\Vars;
use AetherSEO\Import\Importer;

defined( 'ABSPATH' ) || exit;

class Controller {

	const NS = 'aether-seo/v1';

	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/analyze',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'analyze' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => self::post_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/ai/meta',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ai_meta' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => self::post_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/ai/answer',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ai_answer' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => self::post_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/ai/alt',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ai_alt' ),
				'permission_callback' => function ( $req ) {
					return current_user_can( 'edit_post', (int) $req['attachment_id'] );
				},
				'args'                => array(
					'attachment_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'save'          => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'import' ),
				'permission_callback' => function () {
					return current_user_can( 'aether_seo_settings' );
				},
				'args'                => array(
					'source'    => array(
						'type'     => 'string',
						'enum'     => array_keys( Importer::SOURCES ),
						'required' => true,
					),
					'step'      => array(
						'type'    => 'string',
						'enum'    => array( 'settings', 'posts', 'terms', 'redirects' ),
						'default' => 'posts',
					),
					'offset'    => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'overwrite' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/** @return array Args shared by the editor routes. */
	private static function post_args() {
		$text = array(
			'type'    => 'string',
			'default' => '',
		);
		return array(
			'post_id'    => array(
				'type'     => 'integer',
				'required' => true,
			),
			'title'      => $text,
			'desc'       => $text,
			'focus'      => $text,
			'related'    => $text,
			'slug'       => $text,
			'content'    => $text,
			'post_title' => $text,
			'excerpt'    => $text,
			'og_title'   => $text,
			'og_desc'    => $text,
			'og_image'   => $text,
			'tw_title'   => $text,
			'tw_desc'    => $text,
			'featured'   => array(
				'type'    => 'integer',
				'default' => -1, // -1: use the saved featured image.
			),
		);
	}

	/**
	 * @param \WP_REST_Request $req Request.
	 * @return bool
	 */
	public static function can_edit( $req ) {
		$id = (int) $req['post_id'];
		return $id > 0 && current_user_can( 'edit_post', $id );
	}

	/**
	 * The post as the editor currently has it (unsaved title, content, excerpt).
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_Post|null
	 */
	private static function draft( $req ) {
		$post = get_post( (int) $req['post_id'] );
		if ( ! $post ) {
			return null;
		}
		$draft = clone $post;
		if ( $req->has_param( 'post_title' ) && '' !== $req['post_title'] ) {
			$draft->post_title = (string) $req['post_title'];
		}
		if ( $req->has_param( 'content' ) && '' !== $req['content'] ) {
			$draft->post_content = (string) $req['content'];
		}
		if ( $req->has_param( 'excerpt' ) ) {
			$draft->post_excerpt = (string) $req['excerpt'];
		}
		if ( '' !== $req['slug'] ) {
			$draft->post_name = sanitize_title( $req['slug'] );
		}
		return $draft;
	}

	/**
	 * Live analysis and snippet preview.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function analyze( $req ) {
		$draft = self::draft( $req );
		if ( ! $draft ) {
			return new \WP_Error( 'aether_no_post', __( 'Post not found.', 'aether-seo' ), array( 'status' => 404 ) );
		}
		$set   = Options::pt( $draft->post_type );
		$ctx   = array( 'post' => $draft );
		$title = Vars::replace( '' !== trim( $req['title'] ) ? $req['title'] : $set['title'], $ctx );
		$desc  = Vars::replace( '' !== trim( $req['desc'] ) ? $req['desc'] : $set['desc'], $ctx );
		if ( '' === $desc ) {
			$desc = Text::excerpt( $draft );
		}
		$input = Scores::input(
			$draft,
			array(
				'title'   => $title,
				'desc'    => $desc,
				'focus'   => (string) $req['focus'],
				'related' => (string) $req['related'],
				'slug'    => $draft->post_name,
				// No content override: Scores::input() reads the draft's content through the builder filters.
			)
		);
		$result            = Analyzer::analyze( $input );
		$result['preview'] = array(
			'title'  => $title,
			'desc'   => $desc,
			'url'    => get_permalink( $draft ),
			'social' => self::social_preview( $req, $draft, $title, $desc ),
		);
		return rest_ensure_response( $result );
	}

	/**
	 * What a share on Facebook, LinkedIn or X shows, from the unsaved fields.
	 *
	 * @param \WP_REST_Request $req   Request.
	 * @param \WP_Post         $draft Post as edited.
	 * @param string           $title SEO title.
	 * @param string           $desc  Meta description.
	 * @return array title, desc, tw_title, tw_desc, image, host.
	 */
	private static function social_preview( $req, $draft, $title, $desc ) {
		$ctx   = array( 'post' => $draft );
		$value = function ( $key, $fallback ) use ( $req, $ctx ) {
			$raw = trim( (string) $req[ $key ] );
			return '' !== $raw ? Vars::replace( $raw, $ctx ) : $fallback;
		};
		$og_title = $value( 'og_title', $title );
		$og_desc  = $value( 'og_desc', $desc );
		$image    = null;
		if ( '' !== trim( (string) $req['og_image'] ) ) {
			$image = \AetherSEO\Core\Context::image_from( esc_url_raw( trim( (string) $req['og_image'] ) ) );
		}
		if ( ! $image && (int) $req['featured'] > 0 ) {
			$image = \AetherSEO\Core\Context::image_from( (int) $req['featured'] );
		}
		if ( ! $image && -1 === (int) $req['featured'] ) {
			$image = \AetherSEO\Core\Context::post_image( $draft );
		}
		if ( ! $image ) {
			$image = \AetherSEO\Core\Context::default_image();
		}
		return array(
			'title'    => $og_title,
			'desc'     => $og_desc,
			'tw_title' => $value( 'tw_title', $og_title ),
			'tw_desc'  => $value( 'tw_desc', $og_desc ),
			'image'    => $image ? $image['url'] : '',
			'host'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);
	}

	/**
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ai_meta( $req ) {
		$draft = self::draft( $req );
		if ( ! $draft ) {
			return new \WP_Error( 'aether_no_post', __( 'Post not found.', 'aether-seo' ), array( 'status' => 404 ) );
		}
		$result = Assistant::meta( $draft, (string) $req['focus'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * AI answer preview for the editor's GEO tab.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ai_answer( $req ) {
		$draft = self::draft( $req );
		if ( ! $draft ) {
			return new \WP_Error( 'aether_no_post', __( 'Post not found.', 'aether-seo' ), array( 'status' => 404 ) );
		}
		$result = Assistant::answer_preview( $draft );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ai_alt( $req ) {
		$id  = (int) $req['attachment_id'];
		$alt = Assistant::alt( $id );
		if ( is_wp_error( $alt ) ) {
			return $alt;
		}
		if ( $req['save'] ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return rest_ensure_response( array( 'alt' => $alt ) );
	}

	/**
	 * One importer batch.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public static function import( $req ) {
		return rest_ensure_response( Importer::run( $req['source'], $req['step'], (int) $req['offset'], (bool) $req['overwrite'] ) );
	}
}
