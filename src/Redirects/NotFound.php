<?php
/**
 * 404 log: records URLs that return "not found" (one row per path, with a
 * hit count, the last referrer and user agent), capped and pruned daily.
 * The premium build adds a suggested target per row and turns a row into a
 * redirect in one click.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Redirects;

use AetherSEO\Core\Install;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Router;

defined( 'ABSPATH' ) || exit;

class NotFound {

	const MAX_ROWS = 5000;
	const PRUNE    = 'aether_seo_404_prune';

	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'log' ), 99 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_aether_seo_404', array( __CLASS__, 'action' ) );
		add_action( self::PRUNE, array( __CLASS__, 'prune' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'aether_seo_dashboard_cards', array( __CLASS__, 'card' ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::PRUNE ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::PRUNE );
		}
	}

	/** Record the current request when it is a 404. */
	public static function log() {
		if ( ! is_404() || ! Modules::on( 'redirects' ) ) {
			return;
		}
		$path = Router::path();
		if ( null === $path ) {
			return;
		}
		$path = '/' . $path;
		/**
		 * Skip a 404 path (return false), e.g. probes for files you never had.
		 *
		 * @param bool   $log  Log it.
		 * @param string $path Path.
		 */
		if ( ! apply_filters( 'aether_seo_log_404', ! preg_match( '#^/(wp-login|xmlrpc|\.env|\.git|wp-config)#i', $path ), $path ) ) {
			return;
		}
		global $wpdb;
		$table = Install::table( '404' );
		$now   = current_time( 'mysql', true );
		$ref   = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '';
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, one upsert per 404.
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (path, path_hash, referrer, agent, hits, first_seen, last_seen) VALUES (%s, %s, %s, %s, 1, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) <> '', VALUES(referrer), referrer), agent = VALUES(agent)", $table, substr( $path, 0, 255 ), Redirects::hash( $path ), $ref, $agent, $now, $now ) );
	}

	/** Keep the busiest, most recent rows. */
	public static function prune() {
		global $wpdb;
		$table = Install::table( '404' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		if ( $count > self::MAX_ROWS ) {
			$cut = $wpdb->get_var( $wpdb->prepare( 'SELECT last_seen FROM %i ORDER BY last_seen DESC LIMIT %d, 1', $table, self::MAX_ROWS ) );
			if ( $cut ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen <= %s', $table, $cut ) );
			}
		}
		// phpcs:enable
	}

	public static function menu() {
		if ( Modules::on( 'redirects' ) ) {
			add_submenu_page( 'aether-seo', __( '404 log', 'aether-seo' ), __( '404 log', 'aether-seo' ), 'aether_seo_redirects', 'aether-seo-404', array( __CLASS__, 'render' ) );
		}
	}

	/** Delete a row or clear the log (other actions: aether_seo_404_action). */
	public static function action() {
		if ( ! current_user_can( 'aether_seo_redirects' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_404' );
		global $wpdb;
		$table = Install::table( '404' );
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$back  = admin_url( 'admin.php?page=aether-seo-404' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
		if ( 'clear' === $do ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
		} elseif ( 'delete' === $do && $id ) {
			$wpdb->delete( $table, array( 'id' => $id ) );
		} else {
			/**
			 * Other 404 log actions (the premium build: redirect a row).
			 *
			 * @param string $do Action.
			 * @param int    $id Row.
			 * @return string|null Error message, or null.
			 */
			$error = apply_filters( 'aether_seo_404_action', null, $do, $id );
			if ( is_string( $error ) && '' !== $error ) {
				wp_safe_redirect( add_query_arg( 'error', rawurlencode( $error ), $back ) );
				exit;
			}
		}
		// phpcs:enable
		wp_safe_redirect( add_query_arg( 'done', 1, $back ) );
		exit;
	}

	public static function render() {
		global $wpdb;
		$table = Install::table( '404' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY hits DESC, last_seen DESC LIMIT 100', $table ) );
		$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$pro   = has_action( 'aether_seo_404_cell' );
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( '404 log', 'aether-seo' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'URLs visitors and crawlers asked for that do not exist, busiest first. Redirect the ones that should go somewhere.', 'aether-seo' ) . '</p>';
		if ( ! $pro && ! class_exists( '\AetherSEO\Pro\Pro' ) ) {
			echo '<p class="description"><span class="aether-badge aether-badge--pro">' . esc_html__( 'Premium', 'aether-seo' ) . '</span> ' . esc_html__( 'suggests where each URL should go and redirects it in one click.', 'aether-seo' ) . '</p>';
		}
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Path', 'aether-seo' ) . '</th><th>' . esc_html__( 'Hits', 'aether-seo' ) . '</th><th>' . esc_html__( 'Last seen', 'aether-seo' ) . '</th><th>' . esc_html__( 'Referrer', 'aether-seo' ) . '</th><th>' . esc_html( $pro ? __( 'Redirect to', 'aether-seo' ) : '' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No 404s logged yet.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td><code>' . esc_html( $row->path ) . '</code></td><td>' . esc_html( number_format_i18n( $row->hits ) ) . '</td><td>' . esc_html( wp_date( 'm-d-Y', strtotime( $row->last_seen . ' UTC' ) ) ) . '</td><td>' . esc_html( $row->referrer ? wp_parse_url( $row->referrer, PHP_URL_HOST ) . wp_parse_url( $row->referrer, PHP_URL_PATH ) : '–' ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:6px;flex-wrap:wrap">';
			wp_nonce_field( 'aether_seo_404' );
			echo '<input type="hidden" name="action" value="aether_seo_404" /><input type="hidden" name="id" value="' . esc_attr( $row->id ) . '" />';
			/**
			 * Inside a row's form, before the Ignore button (the premium build adds the redirect field).
			 *
			 * @param object $row Log row.
			 */
			do_action( 'aether_seo_404_cell', $row );
			echo '<button class="button-link" name="do" value="delete">' . esc_html__( 'Ignore', 'aether-seo' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table>';
		if ( $rows ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px">';
			wp_nonce_field( 'aether_seo_404' );
			echo '<input type="hidden" name="action" value="aether_seo_404" /><button class="button" name="do" value="clear" data-aether-confirm="' . esc_attr__( 'Clear the whole 404 log?', 'aether-seo' ) . '">' . esc_html__( 'Clear log', 'aether-seo' ) . '</button></form>';
		}
		echo '</div>';
	}

	public static function card() {
		if ( ! Modules::on( 'redirects' ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Install::table( '404' ) ) );
		echo '<div class="aether-card"><h2>' . esc_html__( '404s logged', 'aether-seo' ) . '</h2><div class="aether-big">' . esc_html( number_format_i18n( $count ) ) . '</div><p><a href="' . esc_url( admin_url( 'admin.php?page=aether-seo-404' ) ) . '">' . esc_html__( 'Review', 'aether-seo' ) . ' →</a></p></div>';
	}
}
