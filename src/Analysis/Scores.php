<?php
/**
 * Stored scores: each save recomputes a post's SEO and GEO scores, which the
 * list columns, the dashboard and the content audit read back.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Analysis;

use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Scores {

	public static function register() {
		add_action( 'save_post', array( __CLASS__, 'save' ), 20, 2 );
	}

	/**
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! Modules::on( 'analysis' ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		if ( ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
			return;
		}
		self::update( $post );
	}

	/**
	 * Recompute and store a post's scores.
	 *
	 * @param \WP_Post $post Post.
	 * @return array Analysis.
	 */
	public static function update( $post ) {
		$result = Analyzer::analyze( self::input( $post ) );
		update_post_meta( $post->ID, '_aether_seo_score', $result['seo']['score'] );
		update_post_meta( $post->ID, '_aether_geo_score', $result['geo']['score'] );
		update_post_meta( $post->ID, '_aether_read_score', $result['read']['score'] );
		return $result;
	}

	/**
	 * Analyzer input for a saved post (the editor sends its unsaved values instead).
	 *
	 * @param \WP_Post $post      Post.
	 * @param array    $overrides title, desc, focus, slug, content from the editor.
	 * @return array
	 */
	public static function input( $post, array $overrides = array() ) {
		$values = Context::post( $post );
		$author = get_userdata( (int) $post->post_author );
		/**
		 * Filter the HTML the analysis reads (page builders that keep content outside post_content).
		 *
		 * @param string   $content HTML.
		 * @param \WP_Post $post    Post.
		 */
		$content = (string) apply_filters( 'aether_seo_analysis_content', $post->post_content, $post );
		$in      = array(
			'title'      => $values['title'],
			'desc'       => $values['desc'],
			'focus'      => (string) get_post_meta( $post->ID, '_aether_focus', true ),
			'related'    => (string) get_post_meta( $post->ID, '_aether_focus_related', true ),
			'slug'       => $post->post_name,
			'content'    => $content,
			'post_id'    => $post->ID,
			'modified'   => $post->post_modified_gmt,
			'author_bio' => $author && '' !== trim( $author->description ),
			'entity'     => self::entity_ready(),
		);
		return array_merge( $in, array_intersect_key( $overrides, array_flip( array( 'title', 'desc', 'focus', 'related', 'slug', 'content' ) ) ) );
	}

	/** @return bool The publisher entity is filled in. */
	public static function entity_ready() {
		$set = Options::get( 'schema' );
		if ( 'person' === $set['entity'] ) {
			return (bool) $set['person_user'];
		}
		return '' !== trim( (string) $set['name'] ) || (int) $set['logo'] || '' !== trim( (string) $set['logo_url'] ) || (int) get_theme_mod( 'custom_logo' );
	}

	/**
	 * Score band for display.
	 *
	 * @param int|string $score Score or ''.
	 * @return string good|ok|bad|none
	 */
	public static function band( $score ) {
		if ( '' === $score || null === $score ) {
			return 'none';
		}
		$score = (int) $score;
		return $score >= 75 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
	}
}
