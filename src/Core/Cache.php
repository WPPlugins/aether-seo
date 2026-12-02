<?php
/**
 * Cache for generated files (sitemaps, llms.txt). Every key carries a
 * content version that any publish, update, delete or settings save bumps,
 * so nothing is regenerated until it is next requested. Transients are per
 * site, and so is the object cache group on a network.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Cache {

	const VERSION = 'aether_seo_content_v';

	/** @var bool Hooks added. */
	private static $hooked = false;

	public static function hooks() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;
		add_action( 'transition_post_status', array( __CLASS__, 'post_changed' ), 10, 3 );
		add_action( 'save_post', array( __CLASS__, 'post_saved' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'bump' ) );
		add_action( 'created_term', array( __CLASS__, 'bump' ) );
		add_action( 'edited_term', array( __CLASS__, 'bump' ) );
		add_action( 'delete_term', array( __CLASS__, 'bump' ) );
		add_action( 'update_option_' . Options::OPTION, array( __CLASS__, 'bump' ) );
		add_action( 'update_option_blogname', array( __CLASS__, 'bump' ) );
		add_action( 'update_option_blogdescription', array( __CLASS__, 'bump' ) );
	}

	/**
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function post_changed( $new, $old, $post ) {
		if ( ( 'publish' === $new || 'publish' === $old ) && is_post_type_viewable( $post->post_type ) ) {
			self::bump();
		}
	}

	/**
	 * Edits to published posts (status unchanged).
	 *
	 * @param int      $id   Post ID.
	 * @param \WP_Post $post Post.
	 */
	public static function post_saved( $id, $post ) {
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || 'publish' !== $post->post_status ) {
			return;
		}
		self::bump();
	}

	/** Invalidate every generated file of this site. */
	public static function bump() {
		update_option( self::VERSION, (int) get_option( self::VERSION, 0 ) + 1, true );
	}

	/**
	 * @param string $key Key.
	 * @return string|false
	 */
	public static function get( $key ) {
		return get_transient( self::key( $key ) );
	}

	/**
	 * @param string $key   Key.
	 * @param string $value Value.
	 */
	public static function set( $key, $value ) {
		set_transient( self::key( $key ), $value, DAY_IN_SECONDS );
	}

	/**
	 * @param string $key Key.
	 * @return string Transient name (under 172 characters).
	 */
	private static function key( $key ) {
		/**
		 * Filter what a cache key is made of (add a version that should invalidate it).
		 *
		 * @param string $parts Key, content version and plugin version.
		 */
		return 'aether_' . md5( (string) apply_filters( 'aether_seo_cache_key', $key . '|' . (int) get_option( self::VERSION, 0 ) . '|' . AETHER_SEO_VERSION ) );
	}
}
