<?php
/**
 * IndexNow: tells Bing, Yandex, Seznam, Naver and the other IndexNow engines
 * the moment a page is published, updated or removed, instead of waiting for
 * a crawl. Bing's index also feeds ChatGPT search and Copilot. The site's
 * key is served at /{key}.txt so the engines can verify it. URLs are queued
 * during the request and sent once, at shutdown, without waiting for an
 * answer. Off until switched on: it calls an outside service.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Indexing;

use AetherSEO\Admin\Settings;
use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Router;

defined( 'ABSPATH' ) || exit;

class IndexNow {

	const KEY      = 'aether_seo_indexnow_key';
	const LOG      = 'aether_seo_indexnow_log';
	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/** @var string[] URLs to send at shutdown. */
	private static $queue = array();

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ), 1 );
		add_filter( 'aether_seo_settings_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'aether_seo_settings_tab_indexing', array( __CLASS__, 'render_tab' ), 10, 2 );
		add_filter( 'aether_seo_sanitize_settings', array( __CLASS__, 'sanitize' ), 10, 3 );
		add_action( 'admin_post_aether_seo_indexnow', array( __CLASS__, 'manual' ) );
	}

	public static function init() {
		if ( ! Modules::on( 'indexnow' ) ) {
			return;
		}
		Router::add( '#^([a-f0-9]{32})\.txt$#', array( __CLASS__, 'serve_key' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'status' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	/** @return string This site's key (made on first use). */
	public static function key() {
		$key = (string) get_option( self::KEY, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( self::KEY, $key, true );
		}
		return $key;
	}

	/** @return string Where the engines read the key. */
	public static function key_url() {
		return Router::url( self::key() . '.txt' );
	}

	/**
	 * @param array $m Matches: 1 key.
	 * @return bool|void
	 */
	public static function serve_key( $m ) {
		if ( ! hash_equals( self::key(), $m[1] ) ) {
			return false;
		}
		Router::send( self::key(), 'text/plain', array( 'X-Robots-Tag' => 'noindex' ) );
	}

	/**
	 * Queue a post's URL when it goes live, changes while live, or goes offline.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function status( $new, $old, $post ) {
		if ( 'publish' !== $new && 'publish' !== $old ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
			return;
		}
		if ( 'publish' === $new && Context::post_noindex( $post ) ) {
			return; // Kept out of search: nothing to tell the engines.
		}
		$live = clone $post;
		if ( 'publish' !== $new ) {
			$live->post_status = 'publish';
			$live->post_name   = preg_replace( '/__trashed$/', '', $live->post_name );
		}
		self::queue( get_permalink( $live ) );
	}

	/**
	 * @param string $url URL on this site.
	 */
	public static function queue( $url ) {
		if ( $url && ! in_array( $url, self::$queue, true ) ) {
			self::$queue[] = $url;
		}
	}

	/** @return string[] URLs waiting to be sent. */
	public static function queued() {
		return self::$queue;
	}

	/** Send the queue (each URL at most once every ten minutes). */
	public static function flush() {
		$urls = array();
		foreach ( self::$queue as $url ) {
			$lock = 'aether_inow_' . md5( $url );
			if ( get_transient( $lock ) ) {
				continue;
			}
			set_transient( $lock, 1, 10 * MINUTE_IN_SECONDS );
			$urls[] = $url;
		}
		self::$queue = array();
		if ( $urls ) {
			self::send( $urls, false );
		}
	}

	/** @return bool The site can be reached by the engines (public and not a local host). */
	public static function reachable() {
		if ( ! get_option( 'blog_public' ) ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$local = 'localhost' === $host || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(test|local|localhost|example|invalid)$/', $host );
		/**
		 * Filter whether IndexNow may send for this site.
		 *
		 * @param bool $reachable Public and not a local host.
		 */
		return (bool) apply_filters( 'aether_seo_indexnow_reachable', ! $local );
	}

	/**
	 * @param string[] $urls     URLs on this site.
	 * @param bool     $blocking Wait for the answer (manual submissions).
	 * @return int|\WP_Error HTTP status (0 when not waiting).
	 */
	public static function send( array $urls, $blocking ) {
		if ( ! self::reachable() ) {
			return new \WP_Error( 'aether_indexnow_local', __( 'This site is not public (or runs on a local address), so search engines cannot fetch these URLs.', 'aether-seo' ) );
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_values(
			array_filter(
				array_unique( array_map( 'esc_url_raw', $urls ) ),
				function ( $url ) use ( $host ) {
					return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === strtolower( $host );
				}
			)
		);
		if ( ! $urls ) {
			return new \WP_Error( 'aether_indexnow_none', __( 'No URLs of this site to send.', 'aether-seo' ) );
		}
		$response = wp_remote_post(
			(string) apply_filters( 'aether_seo_indexnow_endpoint', self::ENDPOINT ),
			array(
				'timeout'  => $blocking ? 15 : 3,
				'blocking' => (bool) $blocking,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => self::key(),
						'keyLocation' => self::key_url(),
						'urlList'     => array_slice( $urls, 0, 10000 ),
					)
				),
			)
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		self::log( $urls, $blocking ? $code : -1 );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return $code;
	}

	/**
	 * @param string[] $urls URLs sent.
	 * @param int      $code HTTP status, -1 when not waited for, 0 on failure.
	 */
	private static function log( array $urls, $code ) {
		$log = (array) get_option( self::LOG, array() );
		array_unshift(
			$log,
			array(
				'time' => time(),
				'code' => $code,
				'urls' => array_slice( $urls, 0, 5 ),
				'n'    => count( $urls ),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 30 ), false );
	}

	/**
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['indexing'] = __( 'Indexing', 'aether-seo' );
		return $tabs;
	}

	/**
	 * @param array $v       Settings.
	 * @param bool  $shared Values for more than one site.
	 */
	public static function render_tab( $v, $shared ) {
		Settings::section( __( 'IndexNow', 'aether-seo' ), __( 'Tell Bing, Yandex, Seznam, Naver and other IndexNow search engines about new, changed and removed pages the moment it happens. Bing\'s index also feeds ChatGPT search and Microsoft Copilot. Google does not use IndexNow yet; it reads your sitemap.', 'aether-seo' ) );
		$on = ! empty( $v['modules']['indexnow'] );
		Settings::row( __( 'Instant indexing', 'aether-seo' ), Settings::checkbox( 's[modules][indexnow]', $on, __( 'Send changed URLs to IndexNow (api.indexnow.org) when you publish, update or unpublish', 'aether-seo' ) ) . '<input type="hidden" name="s[indexnow_shown]" value="1" />' );
		if ( ! $shared ) {
			Settings::row( __( 'Key file', 'aether-seo' ), '<code>' . esc_html( self::key_url() ) . '</code><p class="description">' . esc_html__( 'Served by Aether SEO so the engines can check that the URLs really come from this site.', 'aether-seo' ) . '</p>' );
			if ( ! self::reachable() ) {
				Settings::row( '', '<div class="notice notice-warning inline"><p>' . esc_html__( 'This site is not public or runs on a local address, so nothing is sent.', 'aether-seo' ) . '</p></div>' );
			}
		}
		/**
		 * More indexing settings (the premium build adds the news and video sitemaps).
		 *
		 * @param array $v       Settings.
		 * @param bool  $shared Values for more than one site.
		 */
		do_action( 'aether_seo_settings_indexing', $v, $shared );
		Settings::end();
		if ( $shared ) {
			return;
		}
		// Recent submissions and a manual form, outside the settings form.
		add_action( 'aether_seo_after_settings_form', array( __CLASS__, 'after_form' ) );
	}

	/** Manual submission and the log, printed after the settings form. */
	public static function after_form() {
		echo '<div class="aether-section"><h2>' . esc_html__( 'Submit URLs now', 'aether-seo' ) . '</h2>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['indexnow'] ) ) {
			$code = (int) $_GET['indexnow']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$ok   = in_array( $code, array( 200, 202 ), true );
			/* translators: %d: HTTP status. */
			echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . ' inline"><p>' . esc_html( $ok ? __( 'Sent. The engines accepted the URLs.', 'aether-seo' ) : sprintf( __( 'IndexNow answered with status %d.', 'aether-seo' ), $code ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_indexnow' );
		echo '<input type="hidden" name="action" value="aether_seo_indexnow" /><textarea name="urls" rows="4" class="large-text code" placeholder="' . esc_attr( home_url( '/page/' ) ) . '"></textarea><p class="description">' . esc_html__( 'One URL of this site per line.', 'aether-seo' ) . '</p><p><button class="button">' . esc_html__( 'Submit to IndexNow', 'aether-seo' ) . '</button></p></form>';
		$log = (array) get_option( self::LOG, array() );
		if ( $log ) {
			echo '<h2>' . esc_html__( 'Recent submissions', 'aether-seo' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'aether-seo' ) . '</th><th>' . esc_html__( 'URLs', 'aether-seo' ) . '</th><th>' . esc_html__( 'Result', 'aether-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $log as $row ) {
				$result = -1 === (int) $row['code'] ? __( 'sent', 'aether-seo' ) : ( (int) $row['code'] ? (string) (int) $row['code'] : __( 'failed', 'aether-seo' ) );
				echo '<tr><td>' . esc_html( wp_date( 'm-d-Y H:i', (int) $row['time'] ) ) . '</td><td>' . esc_html( implode( ', ', (array) $row['urls'] ) . ( (int) $row['n'] > 5 ? ' …' : '' ) ) . '</td><td>' . esc_html( $result ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public static function manual() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_indexnow' );
		$raw  = isset( $_POST['urls'] ) ? sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) : '';
		$urls = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		$code = self::send( $urls, true );
		wp_safe_redirect( add_query_arg( 'indexnow', is_wp_error( $code ) ? 0 : (int) $code, admin_url( 'admin.php?page=aether-seo-settings&tab=indexing' ) ) );
		exit;
	}

	/**
	 * The module switch lives on this tab, not on General.
	 *
	 * @param array  $out Sanitized values.
	 * @param string $tab Tab.
	 * @param array  $in  Posted.
	 * @return array
	 */
	public static function sanitize( $out, $tab, $in ) {
		if ( 'indexing' === $tab && isset( $in['indexnow_shown'] ) ) {
			$out['modules'] = array( 'indexnow' => empty( $in['modules']['indexnow'] ) ? 0 : 1 );
		}
		return $out;
	}
}
