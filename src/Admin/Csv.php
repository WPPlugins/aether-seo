<?php
/**
 * CSV export and import of post SEO data: download every post's title,
 * description, keyphrases, robots and canonical, edit them in a spreadsheet,
 * and upload the file again. Rows match by ID (or URL). Only the columns in
 * the file change; an empty cell clears that field.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

defined( 'ABSPATH' ) || exit;

class Csv {

	/** CSV column => post meta key (the editable columns). */
	const COLUMNS = array(
		'seo_title'          => '_aether_title',
		'meta_description'   => '_aether_desc',
		'focus_keyphrase'    => '_aether_focus',
		'related_keyphrases' => '_aether_focus_related',
		'noindex'            => '_aether_noindex',
		'canonical'          => '_aether_canonical',
		'og_title'           => '_aether_og_title',
		'og_description'     => '_aether_og_desc',
		'og_image'           => '_aether_og_image',
	);

	/** Field type for Metabox::clean(). */
	const TYPES = array(
		'_aether_title'         => 'text',
		'_aether_desc'          => 'textarea',
		'_aether_focus'         => 'text',
		'_aether_focus_related' => 'text',
		'_aether_noindex'       => 'robots',
		'_aether_canonical'     => 'url',
		'_aether_og_title'      => 'text',
		'_aether_og_desc'       => 'textarea',
		'_aether_og_image'      => 'url',
	);

	public static function register() {
		add_action( 'admin_post_aether_seo_csv_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_aether_seo_csv_import', array( __CLASS__, 'import' ) );
		add_action( 'aether_seo_tools_sections', array( __CLASS__, 'section' ) );
	}

	public static function section() {
		echo '<div class="aether-section" style="padding-bottom:16px"><h2>' . esc_html__( 'SEO data as CSV', 'aether-seo' ) . '</h2>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['csv_updated'] ) ) {
			$n = absint( $_GET['csv_updated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$s = isset( $_GET['csv_skipped'] ) ? absint( $_GET['csv_skipped'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			/* translators: 1: posts updated, 2: rows skipped. */
			echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( '%1$d posts updated, %2$d rows skipped.', 'aether-seo' ), $n, $s ) ) . '</p></div>';
		} elseif ( isset( $_GET['csv_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That file has no id or url column.', 'aether-seo' ) . '</p></div>';
		}
		echo '<p class="description">' . esc_html__( 'Edit titles, descriptions, keyphrases, noindex and canonicals of every post in a spreadsheet. Rows are matched by id, or by url when there is no id. Only the columns in the file are changed, and an empty cell clears that field.', 'aether-seo' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-bottom:12px">';
		wp_nonce_field( 'aether_seo_csv_export' );
		echo '<input type="hidden" name="action" value="aether_seo_csv_export" /><button class="button">' . esc_html__( 'Download CSV', 'aether-seo' ) . '</button></form>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_csv_import' );
		echo '<input type="hidden" name="action" value="aether_seo_csv_import" /><input type="file" name="file" accept=".csv,text/csv" required /> <button class="button">' . esc_html__( 'Upload CSV', 'aether-seo' ) . '</button></form></div>';
	}

	/**
	 * Protect spreadsheet users from cells that start a formula.
	 *
	 * @param string $value Cell.
	 * @return string
	 */
	public static function cell( $value ) {
		$value = (string) $value;
		return '' !== $value && false !== strpos( '=+-@', $value[0] ) ? "'" . $value : $value;
	}

	/**
	 * Rows for the export.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return array[]
	 */
	public static function rows( $offset, $limit ) {
		$ids  = get_posts(
			array(
				'post_type'      => Metabox::post_types(),
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$rows = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			$row  = array(
				'id'         => $id,
				'type'       => $post->post_type,
				'status'     => $post->post_status,
				'url'        => get_permalink( $post ),
				'post_title' => $post->post_title,
			);
			foreach ( self::COLUMNS as $col => $key ) {
				$row[ $col ] = (string) get_post_meta( $id, $key, true );
			}
			$row['seo_score'] = (string) get_post_meta( $id, '_aether_seo_score', true );
			$row['geo_score'] = (string) get_post_meta( $id, '_aether_geo_score', true );
			$rows[]           = $row;
		}
		return $rows;
	}

	public static function export() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_csv_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="aether-seo-posts-' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'm-d-Y' ) . '.csv"' );
		echo self::csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/** @return string The whole export. */
	public static function csv() {
		$out = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream for fputcsv(), nothing touches the disk.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory stream; the BOM makes Excel read UTF-8.
		$header = array_merge( array( 'id', 'type', 'status', 'url', 'post_title' ), array_keys( self::COLUMNS ), array( 'seo_score', 'geo_score' ) );
		fputcsv( $out, $header, ',', '"', '\\' );
		for ( $offset = 0; ; $offset += 500 ) {
			$rows = self::rows( $offset, 500 );
			foreach ( $rows as $row ) {
				fputcsv( $out, array_map( array( __CLASS__, 'cell' ), array_values( $row ) ), ',', '"', '\\' );
			}
			if ( count( $rows ) < 500 ) {
				break;
			}
		}
		rewind( $out );
		$csv = (string) stream_get_contents( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory stream.
		return $csv;
	}

	public static function import() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_csv_import' );
		$back = admin_url( 'admin.php?page=aether-seo-tools' );
		if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- uploaded temp path.
			wp_safe_redirect( add_query_arg( 'csv_error', 1, $back ) );
			exit;
		}
		$result = self::apply( (string) file_get_contents( $_FILES['file']['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.ValidatedSanitizedInput -- uploaded temp file.
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( 'csv_error', 1, $back ) );
			exit;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'csv_updated' => $result['updated'],
					'csv_skipped' => $result['skipped'],
				),
				$back
			)
		);
		exit;
	}

	/**
	 * Apply a CSV.
	 *
	 * @param string $csv File contents.
	 * @return array|\WP_Error updated, skipped.
	 */
	public static function apply( $csv ) {
		$csv  = preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
		$in   = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream for fgetcsv(), nothing touches the disk.
		fwrite( $in, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory stream.
		rewind( $in );
		$head = fgetcsv( $in, 0, ',', '"', '\\' );
		$head = is_array( $head ) ? array_map(
			function ( $h ) {
				return sanitize_key( str_replace( ' ', '_', trim( (string) $h ) ) );
			},
			$head
		) : array();
		if ( ! in_array( 'id', $head, true ) && ! in_array( 'url', $head, true ) ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory stream.
			return new \WP_Error( 'aether_csv_head', 'No id or url column.' );
		}
		$updated = 0;
		$skipped = 0;
		while ( false !== ( $line = fgetcsv( $in, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- reads rows until the end of the file.
			if ( array( null ) === $line ) {
				continue;
			}
			$row = array();
			foreach ( $head as $i => $col ) {
				$row[ $col ] = isset( $line[ $i ] ) ? (string) $line[ $i ] : '';
			}
			$id = ! empty( $row['id'] ) ? absint( $row['id'] ) : ( ! empty( $row['url'] ) ? url_to_postid( $row['url'] ) : 0 );
			if ( ! $id || ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				++$skipped;
				continue;
			}
			$changed = false;
			foreach ( self::COLUMNS as $col => $key ) {
				if ( ! array_key_exists( $col, $row ) ) {
					continue;
				}
				$raw = preg_replace( "/^'(?=[=+\-@])/", '', $row[ $col ] ); // Undo the export's formula guard.
				if ( '_aether_noindex' === $key ) {
					$raw = in_array( strtolower( $raw ), array( '1', 'yes', 'noindex', 'true' ), true ) ? '1' : ( in_array( strtolower( $raw ), array( 'index', '0', 'no' ), true ) ? 'index' : '' );
				}
				$value = Metabox::clean( $raw, self::TYPES[ $key ] );
				if ( (string) get_post_meta( $id, $key, true ) === (string) $value ) {
					continue;
				}
				if ( '' === $value ) {
					delete_post_meta( $id, $key );
				} else {
					update_post_meta( $id, $key, $value );
				}
				$changed = true;
			}
			if ( $changed ) {
				++$updated;
				\AetherSEO\Analysis\Scores::update( get_post( $id ) );
			}
		}
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory stream.
		\AetherSEO\Core\Cache::bump();
		return compact( 'updated', 'skipped' );
	}
}
