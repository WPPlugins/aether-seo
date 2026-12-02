<?php
/**
 * Redirects screen: add, search, delete.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Redirects\Redirects;

defined( 'ABSPATH' ) || exit;

class RedirectsPage {

	public static function register() {
		add_action( 'admin_post_aether_seo_redirect_add', array( __CLASS__, 'add' ) );
		add_action( 'admin_post_aether_seo_redirect_delete', array( __CLASS__, 'delete' ) );
	}

	/** @return string Screen URL. */
	private static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=aether-seo-redirects' ) );
	}

	public static function add() {
		if ( ! current_user_can( 'aether_seo_redirects' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_redirect_add' );
		$source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$target = isset( $_POST['target'] ) ? esc_url_raw( wp_unslash( $_POST['target'] ) ) : '';
		if ( isset( $_POST['target'] ) && '' === $target && '' !== trim( (string) wp_unslash( $_POST['target'] ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared only.
			$target = '/' . ltrim( sanitize_text_field( wp_unslash( $_POST['target'] ) ), '/' ); // A relative path.
		}
		$code = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301;
		$type = isset( $_POST['match_type'] ) && 'regex' === $_POST['match_type'] ? 'regex' : 'exact';
		if ( 'regex' === $type ) {
			$source = isset( $_POST['source'] ) ? Redirects::sanitize_regex( wp_unslash( $_POST['source'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_regex(): sanitize_text_field() would strip regex characters.
		}
		$id = Redirects::add( $source, $target, $code, 'manual', $type );
		wp_safe_redirect( self::url( is_wp_error( $id ) ? array( 'error' => rawurlencode( $id->get_error_message() ) ) : array( 'added' => 1 ) ) );
		exit;
	}

	public static function delete() {
		if ( ! current_user_can( 'aether_seo_redirects' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_redirect_delete' );
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		foreach ( $ids as $id ) {
			Redirects::delete( $id );
		}
		wp_safe_redirect( self::url( array( 'deleted' => count( $ids ) ) ) );
		exit;
	}

	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display and filtering only.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$error  = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
		$added  = isset( $_GET['added'] );
		$gone   = isset( $_GET['deleted'] ) ? absint( $_GET['deleted'] ) : 0;
		// phpcs:enable
		list( $rows, $total ) = Redirects::query(
			array(
				'search'   => $search,
				'page'     => $paged,
				'per_page' => 50,
			)
		);
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( 'Redirects', 'aether-seo' ) . '</h1>';
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		} elseif ( $added ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Redirect saved.', 'aether-seo' ) . '</p></div>';
		} elseif ( $gone ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Redirects deleted.', 'aether-seo' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aether-section" style="padding-bottom:16px"><h2>' . esc_html__( 'Add a redirect', 'aether-seo' ) . '</h2>';
		wp_nonce_field( 'aether_seo_redirect_add' );
		echo '<input type="hidden" name="action" value="aether_seo_redirect_add" /><table class="form-table" role="presentation">';
		echo '<tr><th><label for="aether-r-source">' . esc_html__( 'Old URL or path', 'aether-seo' ) . '</label></th><td><input id="aether-r-source" name="source" class="regular-text" required placeholder="/old-page" /></td></tr>';
		echo '<tr><th><label for="aether-r-target">' . esc_html__( 'Redirect to', 'aether-seo' ) . '</label></th><td><input id="aether-r-target" name="target" class="regular-text" placeholder="/new-page" /><p class="description">' . esc_html__( 'A path on this site or a full URL. Leave empty for 410 / 451.', 'aether-seo' ) . '</p></td></tr>';
		echo '<tr><th><label for="aether-r-code">' . esc_html__( 'Type', 'aether-seo' ) . '</label></th><td><select id="aether-r-code" name="code">';
		$codes = array(
			301 => __( '301 Moved permanently', 'aether-seo' ),
			302 => __( '302 Found (temporary)', 'aether-seo' ),
			307 => __( '307 Temporary redirect', 'aether-seo' ),
			410 => __( '410 Gone (deleted on purpose)', 'aether-seo' ),
			451 => __( '451 Unavailable for legal reasons', 'aether-seo' ),
		);
		foreach ( $codes as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Match', 'aether-seo' ) . '</th><td><label><input type="radio" name="match_type" value="exact" checked /> ' . esc_html__( 'Exact path', 'aether-seo' ) . '</label> &nbsp; ';
		echo '<label><input type="radio" name="match_type" value="regex" /> ' . esc_html__( 'Regular expression ($1 in the target is the first group)', 'aether-seo' ) . '</label>';
		echo '</td></tr></table>';
		submit_button( __( 'Add redirect', 'aether-seo' ), 'primary', 'submit', false );
		echo '</form>';

		echo '<form method="get"><input type="hidden" name="page" value="aether-seo-redirects" /><p class="search-box"><input type="search" name="s" value="' . esc_attr( $search ) . '" /> <button class="button">' . esc_html__( 'Search', 'aether-seo' ) . '</button></p></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_redirect_delete' );
		echo '<input type="hidden" name="action" value="aether_seo_redirect_delete" />';
		/* translators: %d: number of redirects. */
		echo '<p>' . esc_html( sprintf( _n( '%d redirect', '%d redirects', $total, 'aether-seo' ), $total ) ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" data-aether-check-all=".aether-r-id" aria-label="' . esc_attr__( 'Select all', 'aether-seo' ) . '" /></td><th>' . esc_html__( 'From', 'aether-seo' ) . '</th><th>' . esc_html__( 'To', 'aether-seo' ) . '</th><th>' . esc_html__( 'Type', 'aether-seo' ) . '</th><th>' . esc_html__( 'Hits', 'aether-seo' ) . '</th><th>' . esc_html__( 'Last hit', 'aether-seo' ) . '</th><th>' . esc_html__( 'Added by', 'aether-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No redirects yet.', 'aether-seo' ) . '</td></tr>';
		}
		$origins = array(
			'manual' => __( 'You', 'aether-seo' ),
			'slug'   => __( 'URL change', 'aether-seo' ),
			'import' => __( 'Import', 'aether-seo' ),
			'404'    => __( '404 monitor', 'aether-seo' ),
		);
		foreach ( $rows as $row ) {
			$from = 'regex' === $row->match_type ? '<code>' . esc_html( $row->source ) . '</code>' :'<a href="' . esc_url( home_url( $row->source ) ) . '" target="_blank" rel="noopener">' . esc_html( $row->source ) . '</a>';
			$last = $row->last_hit ? wp_date( 'm-d-Y', strtotime( $row->last_hit . ' UTC' ) ) : '–';
			echo '<tr><th class="check-column"><input type="checkbox" class="aether-r-id" name="ids[]" value="' . esc_attr( $row->id ) . '" /></th><td>' . wp_kses( $from, Admin::allowed_html() ) . '</td><td>' . esc_html( '' === $row->target ? '—' : $row->target ) . '</td><td>' . esc_html( $row->code ) . '</td><td>' . esc_html( number_format_i18n( $row->hits ) ) . '</td><td>' . esc_html( $last ) . '</td><td>' . esc_html( isset( $origins[ $row->origin ] ) ? $origins[ $row->origin ] : $row->origin ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $rows ) {
			echo '<p><button class="button" data-aether-confirm="' . esc_attr__( 'Delete the selected redirects?', 'aether-seo' ) . '">' . esc_html__( 'Delete selected', 'aether-seo' ) . '</button></p>';
		}
		echo '</form>';
		$pages = (int) ceil( $total / 50 );
		if ( $pages > 1 ) {
			echo '<p>' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'current' => $paged,
						'total'   => $pages,
					)
				)
			) . '</p>';
		}
		echo '</div>';
	}
}
