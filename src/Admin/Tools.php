<?php
/**
 * Tools: import from Yoast SEO / Rank Math, and export or import Aether's
 * own settings (for moving a setup between sites).
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Core\Options;
use AetherSEO\Import\Importer;

defined( 'ABSPATH' ) || exit;

class Tools {

	public static function register() {
		add_action( 'admin_post_aether_seo_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_aether_seo_import_settings', array( __CLASS__, 'import_settings' ) );
	}

	/**
	 * Importer form.
	 *
	 * @param array $found   Importer::detect() for the site (or the main site).
	 * @param array $args    intro (text above the form), counts (false: every source can be picked, no counts or deactivate buttons), attr (the form's data attribute).
	 */
	public static function importer( array $found, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'intro'  => __( 'Copies titles, descriptions, focus keyphrases, canonicals, robots settings, social fields, cornerstone flags, primary categories, title templates and redirects. The other plugin\'s data is only read, never changed.', 'aether-seo' ),
				'counts' => true,
				'attr'   => 'data-aether-import',
			)
		);
		echo '<form class="aether-section" ' . esc_attr( $args['attr'] ) . ' style="padding-bottom:16px"><h2>' . esc_html__( 'Import from another SEO plugin', 'aether-seo' ) . '</h2>';
		echo '<p class="description">' . esc_html( $args['intro'] ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Back up the database first.', 'aether-seo' ) . '</strong> ' . esc_html__( 'The import writes to many posts at once.', 'aether-seo' ) . '</p>';
		$any = false;
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Source', 'aether-seo' ) . '</th><td>';
		foreach ( $found as $key => $info ) {
			$has = ! $args['counts'] || $info['posts'] || $info['terms'] || $info['redirects'] || $info['settings'];
			$any = $any || $has;
			/* translators: 1: posts, 2: terms, 3: redirects. */
			$counts = ! $args['counts'] ? '' : sprintf( __( '%1$d posts, %2$d terms, %3$d redirects', 'aether-seo' ), $info['posts'], $info['terms'], $info['redirects'] );
			echo '<label style="display:block;margin-bottom:6px"><input type="radio" name="source" value="' . esc_attr( $key ) . '" ' . disabled( ! $has, true, false ) . ' /> <strong>' . esc_html( $info['name'] ) . '</strong> ';
			echo $info['active'] ? '<span class="aether-badge">' . esc_html__( 'active', 'aether-seo' ) . '</span> ' : '';
			echo '<span class="description">' . esc_html( $has ? $counts : __( 'no data found', 'aether-seo' ) ) . '</span></label>';
		}
		echo '</td></tr><tr><th>' . esc_html__( 'What to import', 'aether-seo' ) . '</th><td>';
		$steps = array(
			'settings'  => __( 'Settings (title templates, separator, schema, social, verification codes)', 'aether-seo' ),
			'posts'     => __( 'Post and page data', 'aether-seo' ),
			'terms'     => __( 'Category, tag and term data', 'aether-seo' ),
			'redirects' => __( 'Redirects', 'aether-seo' ),
		);
		foreach ( $steps as $step => $label ) {
			echo '<label style="display:block;margin-bottom:4px"><input type="checkbox" name="steps" value="' . esc_attr( $step ) . '" checked /> ' . esc_html( $label ) . '</label>';
		}
		echo '</td></tr><tr><th>' . esc_html__( 'Existing values', 'aether-seo' ) . '</th><td><label><input type="checkbox" name="overwrite" value="1" /> ' . esc_html__( 'Overwrite values already set in Aether SEO', 'aether-seo' ) . '</label></td></tr></table>';
		echo '<p><button type="submit" class="button button-primary" data-aether-import-run ' . disabled( ! $any, true, false ) . '>' . esc_html__( 'Start import', 'aether-seo' ) . '</button></p>';
		echo '<div class="aether-progress"><span></span></div><div class="aether-log" hidden></div>';
		echo '<div data-aether-import-done hidden><p><strong>' . esc_html__( 'Done.', 'aether-seo' ) . '</strong> ' . esc_html__( 'Check a few pages, then deactivate the other SEO plugin so Aether SEO can print the meta.', 'aether-seo' ) . '</p>';
		if ( $args['counts'] ) {
			foreach ( $found as $info ) {
				if ( $info['active'] && current_user_can( 'deactivate_plugin', $info['plugin'] ) ) {
					$url = wp_nonce_url( admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $info['plugin'] ) ), 'deactivate-plugin_' . $info['plugin'] );
					/* translators: %s: plugin name. */
					echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Deactivate %s', 'aether-seo' ), $info['name'] ) ) . '</a></p>';
				}
			}
		}
		echo '</div></form>';
	}

	public static function render() {
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( 'Aether SEO tools', 'aether-seo' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['imported'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings imported.', 'aether-seo' ) . '</p></div>';
		} elseif ( isset( $_GET['import_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That file is not an Aether SEO settings export.', 'aether-seo' ) . '</p></div>';
		}
		self::importer( Importer::detect() );

		$log = (array) get_option( Importer::LOG, array() );
		if ( $log ) {
			echo '<div class="aether-section"><h2>' . esc_html__( 'Last imports', 'aether-seo' ) . '</h2><table class="form-table" role="presentation">';
			foreach ( $log as $source => $entry ) {
				$parts = array();
				foreach ( (array) $entry['steps'] as $step => $n ) {
					/* translators: 1: step, 2: imported, 3: skipped. */
					$parts[] = sprintf( __( '%1$s: %2$d imported, %3$d skipped', 'aether-seo' ), $step, $n['imported'], $n['skipped'] );
				}
				echo '<tr><th>' . esc_html( ucfirst( $source ) ) . ' · ' . esc_html( wp_date( 'm-d-Y', (int) $entry['started'] ) ) . '</th><td>' . esc_html( implode( ' · ', $parts ) ) . '</td></tr>';
			}
			echo '</table></div>';
		}

		/**
		 * More tools (CSV of post SEO data, link index, history…).
		 */
		do_action( 'aether_seo_tools_sections' );

		echo '<div class="aether-section" style="padding-bottom:16px"><h2>' . esc_html__( 'Export settings', 'aether-seo' ) . '</h2><p class="description">' . esc_html__( 'A JSON file with every Aether SEO setting except the API keys. Import it on another site to copy the setup.', 'aether-seo' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_export' );
		echo '<input type="hidden" name="action" value="aether_seo_export" /><button class="button">' . esc_html__( 'Download settings', 'aether-seo' ) . '</button></form>';
		echo '<h2>' . esc_html__( 'Import settings', 'aether-seo' ) . '</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_import_settings' );
		echo '<input type="hidden" name="action" value="aether_seo_import_settings" /><input type="file" name="file" accept=".json,application/json" required /> <button class="button">' . esc_html__( 'Import', 'aether-seo' ) . '</button>';
		echo '<p class="description">' . esc_html__( 'Replaces this site\'s settings (the AI key is kept).', 'aether-seo' ) . '</p></form></div>';
		echo '</div>';
	}

	public static function export() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_export' );
		$settings = Options::raw();
		unset( $settings['ai']['key'], $settings['speed']['key'] );
		$payload = array(
			'plugin'   => 'aether-seo',
			'version'  => AETHER_SEO_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => $settings,
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="aether-seo-' . sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . gmdate( 'm-d-Y' ) . '.json"' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT );
		exit;
	}

	public static function import_settings() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_import_settings' );
		$back = admin_url( 'admin.php?page=aether-seo-tools' );
		if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- uploaded temp path.
			wp_safe_redirect( add_query_arg( 'import_error', 1, $back ) );
			exit;
		}
		$data = json_decode( (string) file_get_contents( $_FILES['file']['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.ValidatedSanitizedInput -- uploaded temp file.
		if ( ! is_array( $data ) || 'aether-seo' !== ( isset( $data['plugin'] ) ? $data['plugin'] : '' ) || empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			wp_safe_redirect( add_query_arg( 'import_error', 1, $back ) );
			exit;
		}
		self::apply_import( Settings::clean( $data['settings'] ) );
		wp_safe_redirect( add_query_arg( 'imported', 1, $back ) );
		exit;
	}

	/**
	 * Replace the settings with an export's (API keys kept). Every tab goes
	 * through the same sanitizing as the settings screen.
	 *
	 * @param array $in Exported settings.
	 */
	public static function apply_import( array $in ) {
		Options::editing( true );
		$current  = Options::raw();
		$clean    = array();
		$in['ai'] = isset( $in['ai'] ) && is_array( $in['ai'] ) ? array_merge( $in['ai'], array( 'key' => '' ) ) : array();
		if ( isset( $in['speed'] ) && is_array( $in['speed'] ) ) {
			$in['speed']['key'] = '';
		}
		foreach ( array_keys( Settings::tabs() ) as $tab ) {
			$posted = $in;
			if ( 'general' === $tab && isset( $in['modules'] ) ) {
				$posted['modules'] = array_filter( (array) $in['modules'] );
			}
			$clean = Options::merge( $clean, Settings::sanitize( $tab, self::as_posted( $tab, $posted ), $current ) );
		}
		Options::editing( false );
		Options::replace_all( Options::merge( Options::raw(), $clean ) );
	}

	/**
	 * Lists are saved as arrays of keys but posted as key => 1 checkboxes.
	 *
	 * @param string $tab Tab.
	 * @param array  $in  Exported settings.
	 * @return array Posted shape.
	 */
	private static function as_posted( $tab, array $in ) {
		$checks = function ( $list ) {
			return array_fill_keys( array_map( 'strval', (array) $list ), 1 );
		};
		if ( 'sitemaps' === $tab && isset( $in['sitemaps'] ) ) {
			$in['sitemaps']['exclude_pt']  = $checks( isset( $in['sitemaps']['exclude_pt'] ) ? $in['sitemaps']['exclude_pt'] : array() );
			$in['sitemaps']['exclude_tax'] = $checks( isset( $in['sitemaps']['exclude_tax'] ) ? $in['sitemaps']['exclude_tax'] : array() );
		}
		if ( 'llms' === $tab && isset( $in['llms'] ) ) {
			$in['llms']['post_types'] = $checks( isset( $in['llms']['post_types'] ) ? $in['llms']['post_types'] : array() );
		}
		if ( isset( $in['roles'] ) && is_array( $in['roles'] ) ) {
			$in['roles'] = array_map( $checks, $in['roles'] );
		}
		// The markers a tab's form posts for its module fields: the export has every field, so all of them.
		foreach ( array( 'roles', 'indexnow', 'markdown' ) as $field ) {
			$in[ $field . '_shown' ] = 1;
		}
		/**
		 * Filter an exported settings array shaped as one tab's posted form
		 * (fields added by other code: lists as key => 1, their _shown markers).
		 *
		 * @param array  $in  Posted shape.
		 * @param string $tab Tab.
		 */
		return (array) apply_filters( 'aether_seo_import_as_posted', $in, $tab );
	}
}
