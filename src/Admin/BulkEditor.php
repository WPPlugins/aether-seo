<?php
/**
 * Bulk editor: SEO titles, meta descriptions and focus keyphrases of many
 * posts on one screen, filtered by post type, status, search or what is
 * missing. Only the rows that changed are saved, then rescored.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Analysis\Scores;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class BulkEditor {

	const PER_PAGE = 20;

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 12 );
		add_action( 'admin_post_aether_seo_bulk', array( __CLASS__, 'save' ) );
	}

	public static function menu() {
		add_submenu_page( 'aether-seo', __( 'Bulk editor', 'aether-seo' ), __( 'Bulk editor', 'aether-seo' ), 'aether_seo_bulk', 'aether-seo-bulk', array( __CLASS__, 'render' ) );
	}

	/**
	 * @param array $args type, status, s, missing, paged.
	 * @return \WP_Query
	 */
	public static function query( array $args ) {
		$types = Metabox::post_types();
		$q     = array(
			'post_type'      => in_array( $args['type'], $types, true ) ? $args['type'] : $types,
			'post_status'    => in_array( $args['status'], array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ? $args['status'] : array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => max( 1, (int) $args['paged'] ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( '' !== $args['s'] ) {
			$q['s'] = $args['s'];
		}
		$missing = array(
			'desc'  => '_aether_desc',
			'title' => '_aether_title',
			'focus' => '_aether_focus',
		);
		if ( isset( $missing[ $args['missing'] ] ) ) {
			$q['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen.
				array(
					'key'     => $missing[ $args['missing'] ],
					'compare' => 'NOT EXISTS',
				),
			);
		}
		return new \WP_Query( $q );
	}

	/** @return array Filters from the request. */
	private static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
		return array(
			'type'    => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '',
			'status'  => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			's'       => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'missing' => isset( $_GET['missing'] ) ? sanitize_key( wp_unslash( $_GET['missing'] ) ) : '',
			'paged'   => isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1,
		);
		// phpcs:enable
	}

	public static function render() {
		$f     = self::filters();
		$query = self::query( $f );
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( 'Bulk editor', 'aether-seo' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['saved'] ) ) {
			/* translators: %d: posts saved. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d post saved.', '%d posts saved.', absint( $_GET['saved'] ), 'aether-seo' ), absint( $_GET['saved'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		}
		echo '<form method="get" class="aether-bulk__filters"><input type="hidden" name="page" value="aether-seo-bulk" />';
		echo '<select name="type"><option value="">' . esc_html__( 'All content types', 'aether-seo' ) . '</option>';
		foreach ( Metabox::post_types() as $type ) {
			$obj = get_post_type_object( $type );
			echo '<option value="' . esc_attr( $type ) . '" ' . selected( $f['type'], $type, false ) . '>' . esc_html( $obj ? $obj->labels->name : $type ) . '</option>';
		}
		echo '</select> <select name="status"><option value="">' . esc_html__( 'Any status', 'aether-seo' ) . '</option>';
		foreach ( array( 'publish', 'draft', 'pending', 'future', 'private' ) as $status ) {
			$obj = get_post_status_object( $status );
			echo '<option value="' . esc_attr( $status ) . '" ' . selected( $f['status'], $status, false ) . '>' . esc_html( $obj ? $obj->label : $status ) . '</option>';
		}
		echo '</select> <select name="missing"><option value="">' . esc_html__( 'Everything', 'aether-seo' ) . '</option>';
		foreach ( array( 'desc' => __( 'No meta description', 'aether-seo' ), 'title' => __( 'No SEO title', 'aether-seo' ), 'focus' => __( 'No focus keyphrase', 'aether-seo' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $f['missing'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $f['s'] ) . '" placeholder="' . esc_attr__( 'Search', 'aether-seo' ) . '" /> <button class="button">' . esc_html__( 'Filter', 'aether-seo' ) . '</button></form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_bulk' );
		echo '<input type="hidden" name="action" value="aether_seo_bulk" /><input type="hidden" name="back" value="' . esc_attr( add_query_arg( array_filter( $f ) + array( 'page' => 'aether-seo-bulk' ), admin_url( 'admin.php' ) ) ) . '" />';
		echo '<table class="widefat striped aether-bulk"><thead><tr><th>' . esc_html__( 'Post', 'aether-seo' ) . '</th><th>' . esc_html__( 'SEO title', 'aether-seo' ) . '</th><th>' . esc_html__( 'Meta description', 'aether-seo' ) . '</th><th>' . esc_html__( 'Focus keyphrase', 'aether-seo' ) . '</th><th>' . esc_html__( 'SEO · GEO', 'aether-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $query->posts ) {
			echo '<tr><td colspan="5">' . esc_html__( 'Nothing matches.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$set   = Options::pt( $post->post_type );
			$title = (string) get_post_meta( $post->ID, '_aether_title', true );
			$desc  = (string) get_post_meta( $post->ID, '_aether_desc', true );
			$focus = (string) get_post_meta( $post->ID, '_aether_focus', true );
			$seo   = get_post_meta( $post->ID, '_aether_seo_score', true );
			$geo   = get_post_meta( $post->ID, '_aether_geo_score', true );
			$n     = 'rows[' . $post->ID . ']';
			echo '<tr><td><strong><a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'aether-seo' ) ) . '</a></strong><br><span class="description">' . esc_html( get_post_status_object( $post->post_status )->label ) . '</span>';
			echo '<input type="hidden" name="' . esc_attr( $n . '[sig]' ) . '" value="' . esc_attr( md5( $title . '|' . $desc . '|' . $focus ) ) . '" /></td>';
			echo '<td><input type="text" class="widefat" name="' . esc_attr( $n . '[title]' ) . '" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr( $set['title'] ) . '" /></td>';
			echo '<td><textarea class="widefat" rows="2" name="' . esc_attr( $n . '[desc]' ) . '" placeholder="' . esc_attr( $set['desc'] ) . '">' . esc_textarea( $desc ) . '</textarea></td>';
			echo '<td><input type="text" class="widefat" name="' . esc_attr( $n . '[focus]' ) . '" value="' . esc_attr( $focus ) . '" /></td>';
			echo '<td><span class="aether-score is-' . esc_attr( Scores::band( $seo ) ) . '">' . esc_html( '' === $seo ? '–' : (string) (int) $seo ) . '</span> · <span class="aether-score is-' . esc_attr( Scores::band( $geo ) ) . '">' . esc_html( '' === $geo ? '–' : (string) (int) $geo ) . '</span></td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save changes', 'aether-seo' ) . '</button></p></form>';
		$pages = (int) $query->max_num_pages;
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => max( 1, $f['paged'] ),
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}

	public static function save() {
		if ( ! current_user_can( 'aether_seo_bulk' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_bulk' );
		$rows  = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field.
		$saved = self::apply( $rows );
		$back  = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : admin_url( 'admin.php?page=aether-seo-bulk' );
		wp_safe_redirect( add_query_arg( 'saved', $saved, $back ) );
		exit;
	}

	/**
	 * Save the rows that changed.
	 *
	 * @param array $rows post ID => sig, title, desc, focus.
	 * @return int Posts saved.
	 */
	public static function apply( array $rows ) {
		$saved = 0;
		$keys  = array(
			'title' => array( '_aether_title', 'text' ),
			'desc'  => array( '_aether_desc', 'textarea' ),
			'focus' => array( '_aether_focus', 'text' ),
		);
		foreach ( $rows as $id => $row ) {
			$id = absint( $id );
			if ( ! $id || ! is_array( $row ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$values = array();
			foreach ( $keys as $field => $info ) {
				$values[ $field ] = Metabox::clean( isset( $row[ $field ] ) ? $row[ $field ] : '', $info[1] );
			}
			$now = md5( (string) get_post_meta( $id, '_aether_title', true ) . '|' . (string) get_post_meta( $id, '_aether_desc', true ) . '|' . (string) get_post_meta( $id, '_aether_focus', true ) );
			$new = md5( $values['title'] . '|' . $values['desc'] . '|' . $values['focus'] );
			if ( $new === $now || ( isset( $row['sig'] ) && $new === $row['sig'] ) ) {
				continue; // Unchanged.
			}
			foreach ( $keys as $field => $info ) {
				if ( '' === $values[ $field ] ) {
					delete_post_meta( $id, $info[0] );
				} else {
					update_post_meta( $id, $info[0], $values[ $field ] );
				}
			}
			Scores::update( get_post( $id ) );
			++$saved;
		}
		if ( $saved ) {
			\AetherSEO\Core\Cache::bump();
			delete_transient( 'aether_seo_health' );
		}
		return $saved;
	}
}
