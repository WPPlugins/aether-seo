<?php
/**
 * Tables and upgrades. Tables are per site: on a network each site creates
 * its own the first time the plugin runs there (network activation does not
 * loop over thousands of sites), and new sites create them on creation.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Install {

	const DB_VERSION = 2;

	/** Short names of this site's tables. */
	const TABLES = array( 'redirects', '404', 'links', 'bots', 'refs' );
	const DB_OPTION  = 'aether_seo_db';

	/** @var string Database error from the last table creation that failed, for the notice. */
	private static $error = '';

	public static function register() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'wp_initialize_site', array( __CLASS__, 'new_site' ), 20 );
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'drop_tables' ) );
	}

	/** Activation: tables for this site; settings stay untouched. */
	public static function activate() {
		self::tables();
		if ( ! is_network_admin() ) {
			set_transient( 'aether_seo_setup_redirect', 1, 60 ); // Setup::REDIRECT.
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'aether_seo_daily' );
	}

	/** @return int Schema version of this site's tables. */
	public static function version() {
		/**
		 * Filter the table schema version (code that adds tables raises it).
		 *
		 * @param int $version Version.
		 */
		return (int) apply_filters( 'aether_seo_db_version', self::DB_VERSION );
	}

	/** @return bool Whether this site's tables are at the current schema version. */
	public static function ready() {
		return (int) get_option( self::DB_OPTION ) >= self::version();
	}

	/** Create or update this site's tables when the schema version changed (retried until they exist). */
	public static function maybe_upgrade() {
		if ( self::ready() ) {
			return;
		}
		self::tables();
	}

	/** Tell administrators when the tables could not be created. */
	public static function notice() {
		if ( self::ready() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Aether SEO could not create its database tables.', 'aether-seo' ) . '</strong> '
			. esc_html__( 'Redirects, the 404 log, the link index and AI traffic counts need them. The plugin tries again on every page load; check that the database user may create tables.', 'aether-seo' )
			. ( '' !== self::$error ? ' <code>' . esc_html( self::$error ) . '</code>' : '' ) . '</p></div>';
	}

	/**
	 * @param \WP_Site $site New site.
	 */
	public static function new_site( $site ) {
		switch_to_blog( (int) $site->blog_id );
		self::tables();
		restore_current_blog();
	}

	/**
	 * Tables WordPress drops with a deleted site.
	 *
	 * @param array $tables Table names.
	 * @return array
	 */
	public static function drop_tables( $tables ) {
		foreach ( (array) apply_filters( 'aether_seo_tables', self::TABLES ) as $name ) {
			$tables[] = self::table( $name );
		}
		return $tables;
	}

	/**
	 * Table name for this site.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'aether_' . $name;
	}

	/**
	 * dbDelta every table (other code adds its own with aether_seo_table_sql).
	 * The schema version is recorded only once every table exists, so a failed
	 * creation is retried on the next request.
	 *
	 * @return bool Whether every table exists.
	 */
	public static function tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$suppress = $wpdb->suppress_errors(); // A failure is reported in an admin notice, never printed during activation.
		$charset = $wpdb->get_charset_collate();
		$redirects = self::table( 'redirects' );
		$log       = self::table( '404' );
		$links     = self::table( 'links' );
		$bots      = self::table( 'bots' );
		$refs      = self::table( 'refs' );
		dbDelta(
			"CREATE TABLE {$redirects} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(255) NOT NULL,
				source_hash char(32) NOT NULL,
				target text NOT NULL,
				code smallint(3) unsigned NOT NULL DEFAULT 301,
				match_type varchar(10) NOT NULL DEFAULT 'exact',
				origin varchar(20) NOT NULL DEFAULT 'manual',
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime DEFAULT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY source_hash (source_hash),
				KEY match_type (match_type)
			) {$charset};
			CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				path varchar(255) NOT NULL,
				path_hash char(32) NOT NULL,
				referrer varchar(255) NOT NULL DEFAULT '',
				agent varchar(255) NOT NULL DEFAULT '',
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				first_seen datetime NOT NULL,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY path_hash (path_hash),
				KEY last_seen (last_seen)
			) {$charset};
			CREATE TABLE {$links} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				url text NOT NULL,
				url_hash char(32) NOT NULL,
				anchor varchar(255) NOT NULL DEFAULT '',
				target_id bigint(20) unsigned NOT NULL DEFAULT 0,
				internal tinyint(1) unsigned NOT NULL DEFAULT 0,
				status smallint(6) NOT NULL DEFAULT 0,
				checked datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY post_id (post_id),
				KEY target_id (target_id),
				KEY url_hash (url_hash)
			) {$charset};
			CREATE TABLE {$bots} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				bot varchar(40) NOT NULL,
				path varchar(255) NOT NULL,
				path_hash char(32) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				UNIQUE KEY day_bot_path (day,bot,path_hash),
				KEY day (day)
			) {$charset};
			CREATE TABLE {$refs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				source varchar(40) NOT NULL,
				path varchar(255) NOT NULL,
				path_hash char(32) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				UNIQUE KEY day_source_path (day,source,path_hash),
				KEY day (day)
			) {$charset};" . (string) apply_filters( 'aether_seo_table_sql', '', $charset )
		);
		$error   = (string) $wpdb->last_error;
		$missing = array();
		foreach ( (array) apply_filters( 'aether_seo_tables', self::TABLES ) as $name ) {
			$table = self::table( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the plugin's own tables, nothing to cache.
				$missing[] = $table;
			}
		}
		$wpdb->suppress_errors( $suppress );
		if ( $missing ) {
			self::$error = '' !== $error ? $error : implode( ', ', $missing );
			return false;
		}
		self::$error = '';
		update_option( self::DB_OPTION, self::version(), true );
		return true;
	}
}
