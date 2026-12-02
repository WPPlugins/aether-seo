<?php
/**
 * SEO / GEO score column on post lists, with a noindex marker.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Analysis\Scores;
use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

class Columns {

	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'hooks' ) );
	}

	public static function hooks() {
		if ( ! Modules::on( 'analysis' ) ) {
			return;
		}
		foreach ( Metabox::post_types() as $type ) {
			add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'add' ) );
			add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
			add_filter( 'manage_edit-' . $type . '_sortable_columns', array( __CLASS__, 'sortable' ) );
		}
		add_action( 'pre_get_posts', array( __CLASS__, 'sort' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'style' ) );
	}

	/**
	 * @param string $hook Admin page.
	 */
	public static function style( $hook ) {
		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'aether-seo-admin', AETHER_SEO_URL . 'assets/admin/admin.css', array(), AETHER_SEO_VERSION );
		}
	}

	/**
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function add( $cols ) {
		$cols['aether_seo'] = '<span title="' . esc_attr__( 'SEO score / GEO score', 'aether-seo' ) . '">' . esc_html__( 'SEO · GEO', 'aether-seo' ) . '</span>';
		return $cols;
	}

	/**
	 * @param string $col     Column.
	 * @param int    $post_id Post.
	 */
	public static function cell( $col, $post_id ) {
		if ( 'aether_seo' !== $col ) {
			return;
		}
		$seo = get_post_meta( $post_id, '_aether_seo_score', true );
		$geo = get_post_meta( $post_id, '_aether_geo_score', true );
		echo '<span class="aether-score is-' . esc_attr( Scores::band( $seo ) ) . '">' . esc_html( '' === $seo ? '–' : (string) (int) $seo ) . '</span> · ';
		echo '<span class="aether-score is-' . esc_attr( Scores::band( $geo ) ) . '">' . esc_html( '' === $geo ? '–' : (string) (int) $geo ) . '</span>';
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status && Context::post_noindex( $post ) ) {
			echo '<br><span class="aether-badge">' . esc_html__( 'noindex', 'aether-seo' ) . '</span>';
		}
	}

	/**
	 * @param array $cols Sortable columns.
	 * @return array
	 */
	public static function sortable( $cols ) {
		$cols['aether_seo'] = 'aether_seo';
		return $cols;
	}

	/**
	 * @param \WP_Query $query Query.
	 */
	public static function sort( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'aether_seo' !== $query->get( 'orderby' ) ) {
			return;
		}
		$query->set( 'meta_key', '_aether_seo_score' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list sort.
		$query->set( 'orderby', 'meta_value_num' );
	}
}
