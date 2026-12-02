<?php
/**
 * Speed module: the Speed screen (test any page of the site), the editor
 * box's Speed tab, the REST route both use, and the Speed settings tab.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Speed;

use AetherSEO\Admin\Settings;
use AetherSEO\Core\Crypto;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Speed {

	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Settings hooks on every request: the settings import and the network screens use them too.
		add_filter( 'aether_seo_settings_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'aether_seo_settings_tab_speed', array( __CLASS__, 'render_tab' ), 10, 2 );
		add_filter( 'aether_seo_sanitize_settings', array( __CLASS__, 'sanitize' ), 10, 3 );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 15 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		}
	}

	public static function routes() {
		register_rest_route(
			\AetherSEO\Rest\Controller::NS,
			'/speed/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => function ( $req ) {
					$post = (int) $req['post_id'];
					return $post ? current_user_can( 'edit_post', $post ) : current_user_can( 'aether_seo_reports' );
				},
				'args'                => array(
					'url'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'post_id'  => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'strategy' => array(
						'type'    => 'string',
						'enum'    => array( 'mobile', 'desktop' ),
						'default' => 'mobile',
					),
				),
			)
		);
	}

	/**
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function test( $req ) {
		if ( ! Modules::on( 'speed' ) ) {
			return new \WP_Error( 'aether_speed_off', __( 'The speed module is switched off.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		$post = (int) $req['post_id'];
		if ( $post ) {
			if ( 'publish' !== get_post_status( $post ) ) {
				return new \WP_Error( 'aether_speed_draft', __( 'Publish the page first: Google can only test public pages.', 'aether-seo' ), array( 'status' => 400 ) );
			}
			$url = get_permalink( $post );
		} else {
			$url = '' !== trim( (string) $req['url'] ) ? esc_url_raw( trim( (string) $req['url'] ) ) : home_url( '/' );
		}
		// One test per device at a time per user (each takes Google 20–60 seconds); the screens run mobile and desktop side by side.
		$lock = 'aether_speed_lock_' . get_current_user_id() . '_' . ( 'desktop' === $req['strategy'] ? 'desktop' : 'mobile' );
		if ( get_transient( $lock ) ) {
			return new \WP_Error( 'aether_speed_busy', __( 'A test is already running. Wait for it to finish.', 'aether-seo' ), array( 'status' => 429 ) );
		}
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
		$result = PageSpeed::run( $url, (string) $req['strategy'] );
		delete_transient( $lock );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::with_fixes( $result ) );
	}

	/**
	 * Add what the report needs to label fixes.
	 *
	 * @param array $result Result.
	 * @return array
	 */
	public static function with_fixes( array $result ) {
		$result['fixes'] = array();
		foreach ( Fixes::catalog() as $id => $info ) {
			$result['fixes'][ $id ] = array(
				'label' => $info[0],
				'on'    => Fixes::on( $id ),
			);
		}
		return $result;
	}

	public static function menu() {
		if ( Modules::on( 'speed' ) ) {
			add_submenu_page( 'aether-seo', __( 'Speed', 'aether-seo' ), __( 'Speed', 'aether-seo' ), 'aether_seo_reports', 'aether-seo-speed', array( __CLASS__, 'render_page' ) );
		}
	}

	/** @return array Script settings for the report. */
	public static function script_data() {
		return array(
			'settings' => admin_url( 'admin.php?page=aether-seo-settings&tab=speed' ),
		);
	}

	/**
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		$box = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		if ( ! Modules::on( 'speed' ) || ( false === strpos( $hook, 'aether-seo-speed' ) && ! $box ) ) {
			return;
		}
		wp_enqueue_style( 'aether-seo-admin', AETHER_SEO_URL . 'assets/admin/admin.css', array(), AETHER_SEO_VERSION );
		wp_enqueue_script( 'aether-seo-speed', AETHER_SEO_URL . 'assets/admin/speed.js', array( 'wp-api-fetch', 'wp-i18n' ), AETHER_SEO_VERSION, true );
		wp_set_script_translations( 'aether-seo-speed', 'aether-seo' );
		wp_localize_script( 'aether-seo-speed', 'aetherSeoSpeed', self::script_data() );
	}

	/** @return string URL to test first: ?url= from the admin bar when it is on this site, else the home page. */
	private static function prefill() {
		$url = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill only.
		return '' !== $url && PageSpeed::is_own( $url ) ? $url : home_url( '/' );
	}

	public static function render_page() {
		$last = PageSpeed::last( 0 );
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( 'Speed', 'aether-seo' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Tests a page of this site on mobile and desktop at once with Google PageSpeed Insights: the Lighthouse score, Core Web Vitals from real Chrome users, and what to fix first.', 'aether-seo' ) . '</p>';
		echo '<div class="aether-section aether-speed" data-aether-speed data-last="' . esc_attr( wp_json_encode( array_map( array( __CLASS__, 'with_fixes' ), $last ) ) ) . '">';
		echo '<div class="aether-speed__form"><label for="aether-speed-url" class="screen-reader-text">' . esc_html__( 'Page to test', 'aether-seo' ) . '</label>';
		echo '<input type="url" id="aether-speed-url" class="regular-text" data-speed-url value="' . esc_attr( self::prefill() ) . '" />';
		echo '<button type="button" class="button button-primary" data-speed-run>' . esc_html__( 'Test mobile and desktop', 'aether-seo' ) . '</button></div>';
		echo '<div class="aether-speed__out" data-speed-out aria-live="polite"></div></div>';
		if ( '' === PageSpeed::key() ) {
			echo '<p class="description">' . wp_kses_post(
				sprintf(
					/* translators: %s: link to the speed settings. */
					__( 'Add a free Google API key in %s: the shared quota for tests without a key is usually used up.', 'aether-seo' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=aether-seo-settings&tab=speed' ) ) . '">' . esc_html__( 'Settings → Speed', 'aether-seo' ) . '</a>'
				)
			) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['speed'] = __( 'Speed', 'aether-seo' );
		return $tabs;
	}

	/**
	 * Speed settings: the API key, then the fixes.
	 *
	 * @param array $v       Settings.
	 * @param bool  $shared Values for more than one site.
	 */
	public static function render_tab( $v, $shared ) {
		$s   = isset( $v['speed'] ) ? (array) $v['speed'] : array();
		$key = Crypto::decrypt( isset( $s['key'] ) ? (string) $s['key'] : '' );
		Settings::section( __( 'PageSpeed Insights', 'aether-seo' ), __( 'Speed tests use Google PageSpeed Insights, which in practice needs a free Google API key: the shared quota for tests without a key is usually used up.', 'aether-seo' ) );
		Settings::row(
			__( 'Google API key', 'aether-seo' ),
			'<input type="password" autocomplete="off" name="s[speed][key]" value="" class="regular-text" placeholder="' . esc_attr( '' !== $key ? Crypto::mask( $key ) : '' ) . '" />'
			. ( '' !== $key ? ' <label><input type="checkbox" name="s[speed][clear_key]" value="1" /> ' . esc_html__( 'Remove key', 'aether-seo' ) . '</label>' : '' )
			. '<p class="description">' . wp_kses_post(
				sprintf(
					/* translators: %s: link to Google's instructions. */
					__( 'Stored encrypted. Leave empty to keep the saved key. %s (enable the PageSpeed Insights API for it).', 'aether-seo' ),
					'<a href="https://developers.google.com/speed/docs/insights/v5/get-started#APIKey" target="_blank" rel="noopener">' . esc_html__( 'Get a key', 'aether-seo' ) . '</a>'
				)
			) . '</p>'
		);
		Settings::end();

		Settings::section( __( 'Fixes', 'aether-seo' ), __( 'Switch on the fixes your speed tests ask for. Each one is safe to switch off again.', 'aether-seo' ) );
		foreach ( Fixes::catalog() as $id => $info ) {
			Settings::row( $info[0], Settings::checkbox( 's[speed][fixes][' . $id . ']', Fixes::on( $id ), $info[1] ) );
		}
		/**
		 * More speed settings (defer exclusions, preconnect hosts).
		 *
		 * @param array $s       Speed settings.
		 * @param bool  $shared Values for more than one site.
		 */
		do_action( 'aether_seo_settings_speed', $s, $shared );
		Settings::end();
	}

	/**
	 * @param array  $out Sanitized values.
	 * @param string $tab Tab.
	 * @param array  $in  Posted.
	 * @return array
	 */
	public static function sanitize( $out, $tab, $in ) {
		if ( 'speed' !== $tab ) {
			return $out;
		}
		$s       = isset( $in['speed'] ) && is_array( $in['speed'] ) ? $in['speed'] : array();
		$current = (array) Options::get( 'speed', array() );
		$key     = isset( $s['key'] ) ? trim( sanitize_text_field( (string) $s['key'] ) ) : '';
		$stored  = isset( $current['key'] ) ? (string) $current['key'] : '';
		$fixes   = array();
		foreach ( array_keys( Fixes::catalog() ) as $id ) {
			$fixes[ $id ] = ! empty( $s['fixes'][ $id ] ) ? 1 : 0;
		}
		$out['speed'] = array(
			'key'           => ! empty( $s['clear_key'] ) ? '' : ( '' !== $key ? Crypto::encrypt( $key ) : $stored ),
			'fixes'         => $fixes,
			'defer_exclude' => isset( $s['defer_exclude'] ) ? sanitize_textarea_field( (string) $s['defer_exclude'] ) : ( isset( $current['defer_exclude'] ) ? (string) $current['defer_exclude'] : '' ),
		);
		return $out;
	}
}
