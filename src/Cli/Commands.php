<?php
/**
 * WP-CLI: wp aether-seo <command>. Everything agencies script across many
 * sites: imports, scoring, the link index, sitemaps, redirects, IndexNow,
 * speed tests, AI traffic, settings export/import and Markdown copies.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Cli;

use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Aether SEO from the command line.
 */
class Commands {

	public static function register() {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'aether-seo', __CLASS__ );
		}
	}

	/**
	 * Import from another SEO plugin.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : yoast, rankmath, aioseo, seopress or redirection.
	 *
	 * [--steps=<steps>]
	 * : Comma-separated: settings, posts, terms, redirects.
	 * ---
	 * default: settings,posts,terms,redirects
	 * ---
	 *
	 * [--overwrite]
	 * : Replace values Aether SEO already has.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aether-seo import yoast
	 *     wp aether-seo import rankmath --steps=posts --overwrite
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function import( $args, $assoc ) {
		$source = $args[0];
		if ( ! \AetherSEO\Import\Importer::source( $source ) ) {
			\WP_CLI::error( 'Unknown source. Use one of: ' . implode( ', ', array_keys( \AetherSEO\Import\Importer::SOURCES ) ) );
		}
		$steps = array_intersect( array_map( 'trim', explode( ',', (string) \WP_CLI\Utils\get_flag_value( $assoc, 'steps', 'settings,posts,terms,redirects' ) ) ), \AetherSEO\Import\Importer::STEPS );
		$over  = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'overwrite', false );
		foreach ( $steps as $step ) {
			$offset   = 0;
			$imported = 0;
			$skipped  = 0;
			do {
				$r         = \AetherSEO\Import\Importer::run( $source, $step, $offset, $over );
				$imported += $r['imported'];
				$skipped  += $r['skipped'];
				$offset    = $r['next_offset'];
			} while ( empty( $r['done'] ) );
			\WP_CLI::log( sprintf( '%s: %d imported, %d skipped', $step, $imported, $skipped ) );
		}
		\WP_CLI::success( 'Import finished.' );
	}

	/**
	 * Score posts for SEO, GEO and readability.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Rescore every published post, not only unscored ones.
	 *
	 * [--post_type=<type>]
	 * : One post type.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function score( $args, $assoc ) {
		$query = array(
			'post_type'      => isset( $assoc['post_type'] ) ? $assoc['post_type'] : \AetherSEO\Admin\Metabox::post_types(),
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);
		if ( empty( $assoc['all'] ) ) {
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- CLI.
				array(
					'key'     => '_aether_seo_score',
					'compare' => 'NOT EXISTS',
				),
			);
		}
		$ids      = get_posts( $query );
		$progress = \WP_CLI\Utils\make_progress_bar( 'Scoring', count( $ids ) );
		foreach ( $ids as $id ) {
			\AetherSEO\Analysis\Scores::update( get_post( $id ) );
			$progress->tick();
		}
		$progress->finish();
		delete_transient( 'aether_seo_health' );
		\WP_CLI::success( sprintf( '%d posts scored.', count( $ids ) ) );
	}

	/**
	 * Show the site's SEO health.
	 *
	 * [--format=<format>]
	 * : table, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function health( $args, $assoc ) {
		delete_transient( 'aether_seo_health' );
		$h    = \AetherSEO\Admin\Admin::health();
		$rows = array();
		foreach ( $h as $k => $v ) {
			$rows[] = array(
				'metric' => $k,
				'value'  => $v,
			);
		}
		\WP_CLI\Utils\format_items( isset( $assoc['format'] ) ? $assoc['format'] : 'table', $rows, array( 'metric', 'value' ) );
	}

	/**
	 * Build the link index and list orphaned content.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : index or orphans.
	 *
	 * @param array $args Positional.
	 */
	public function links( $args ) {
		if ( 'index' === $args[0] ) {
			$total = 0;
			do {
				$n      = \AetherSEO\Links\Links::backlog( 200 );
				$total += $n;
			} while ( $n > 0 );
			\WP_CLI::success( sprintf( '%d posts indexed.', $total ) );
			return;
		}
		$rows = array();
		foreach ( \AetherSEO\Links\Links::orphans( 1000 ) as $id ) {
			$rows[] = array(
				'ID'    => $id,
				'title' => get_the_title( $id ),
				'url'   => get_permalink( $id ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'ID', 'title', 'url' ) );
	}

	/**
	 * Rebuild sitemaps, llms.txt and the other generated files on next request.
	 *
	 * @subcommand flush
	 */
	public function flush() {
		\AetherSEO\Core\Cache::bump();
		\WP_CLI::success( 'Generated files will be rebuilt on their next request.' );
	}

	/**
	 * List, add or delete redirects.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, add or delete.
	 *
	 * [<source>]
	 * : Old path (add), or redirect ID (delete).
	 *
	 * [<target>]
	 * : New path or URL (add).
	 *
	 * [--code=<code>]
	 * : 301, 302, 307, 410 or 451.
	 * ---
	 * default: 301
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp aether-seo redirect add /old-page /new-page
	 *     wp aether-seo redirect add /gone --code=410
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function redirect( $args, $assoc ) {
		global $wpdb;
		$table = \AetherSEO\Core\Install::table( 'redirects' );
		switch ( $args[0] ) {
			case 'add':
				$id = \AetherSEO\Redirects\Redirects::add( isset( $args[1] ) ? $args[1] : '', isset( $args[2] ) ? $args[2] : '', (int) $assoc['code'], 'cli' );
				is_wp_error( $id ) ? \WP_CLI::error( $id->get_error_message() ) : \WP_CLI::success( 'Redirect ' . $id . ' added.' );
				break;
			case 'delete':
				\AetherSEO\Redirects\Redirects::delete( isset( $args[1] ) ? (int) $args[1] : 0 );
				\WP_CLI::success( 'Deleted.' );
				break;
			default:
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, target, code, match_type, hits FROM %i ORDER BY id ASC', $table ), ARRAY_A );
				\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'source', 'target', 'code', 'match_type', 'hits' ) );
		}
	}

	/**
	 * Send URLs to IndexNow now.
	 *
	 * ## OPTIONS
	 *
	 * <url>...
	 * : URLs of this site.
	 *
	 * @param array $args Positional.
	 */
	public function indexnow( $args ) {
		$code = \AetherSEO\Indexing\IndexNow::send( $args, true );
		is_wp_error( $code ) ? \WP_CLI::error( $code->get_error_message() ) : \WP_CLI::success( 'IndexNow answered ' . $code . '.' );
	}

	/**
	 * Test a page with Google PageSpeed Insights.
	 *
	 * ## OPTIONS
	 *
	 * [<url>]
	 * : Page of this site (default: home page).
	 *
	 * [--strategy=<strategy>]
	 * : mobile or desktop.
	 * ---
	 * default: mobile
	 * ---
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function speed( $args, $assoc ) {
		$res = \AetherSEO\Speed\PageSpeed::run( isset( $args[0] ) ? $args[0] : home_url( '/' ), $assoc['strategy'] );
		if ( is_wp_error( $res ) ) {
			\WP_CLI::error( $res->get_error_message() );
		}
		\WP_CLI::log( sprintf( 'Performance score: %d', $res['score'] ) );
		foreach ( $res['metrics'] as $name => $m ) {
			\WP_CLI::log( sprintf( '  %s: %s', $name, $m['value'] ) );
		}
		foreach ( array_slice( $res['opportunities'], 0, 5 ) as $op ) {
			\WP_CLI::log( '- ' . $op['title'] );
		}
	}

	/**
	 * AI crawler fetches and visitors from AI answers.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : 7, 30 or 90.
	 * ---
	 * default: 30
	 * ---
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Options.
	 */
	public function traffic( $args, $assoc ) {
		$days = (int) $assoc['days'];
		\WP_CLI::log( 'AI crawlers:' );
		\WP_CLI\Utils\format_items( 'table', \AetherSEO\Traffic\AiTraffic::totals( 'bots', 'key', $days ), array( 'k', 'hits', 'pages', 'last' ) );
		\WP_CLI::log( 'Visitors from AI answers:' );
		\WP_CLI\Utils\format_items( 'table', \AetherSEO\Traffic\AiTraffic::totals( 'refs', 'key', $days ), array( 'k', 'hits', 'pages', 'last' ) );
	}

	/**
	 * Export or import settings as JSON.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : export or import.
	 *
	 * [<file>]
	 * : File to import (export prints to stdout).
	 *
	 * @param array $args Positional.
	 */
	public function settings( $args ) {
		if ( 'export' === $args[0] ) {
			$s = Options::raw();
			unset( $s['ai']['key'], $s['speed']['key'] );
			\WP_CLI::line( wp_json_encode( array( 'plugin' => 'aether-seo', 'settings' => $s ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		$file = isset( $args[1] ) ? $args[1] : '';
		if ( ! is_readable( $file ) ) {
			\WP_CLI::error( 'Give a readable JSON file.' );
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file given on the command line.
		if ( ! is_array( $data ) || empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			\WP_CLI::error( 'Not an Aether SEO settings export.' );
		}
		\AetherSEO\Admin\Tools::apply_import( $data['settings'] );
		\WP_CLI::success( 'Settings imported.' );
	}

	/**
	 * Print a page's Markdown copy.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : Post ID.
	 *
	 * @param array $args Positional.
	 */
	public function markdown( $args ) {
		$post = get_post( (int) $args[0] );
		if ( ! $post ) {
			\WP_CLI::error( 'No such post.' );
		}
		\WP_CLI::line( \AetherSEO\Markdown\Markdown::build( $post ) );
	}
}
