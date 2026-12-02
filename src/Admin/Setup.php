<?php
/**
 * Setup wizard: the few choices that matter on day one (who publishes the
 * site, social profiles, archives, AI crawlers, instant indexing), on one
 * page, with a pointer to the importer when another SEO plugin has data.
 * Shown once after activation; it can be run again from the menu.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Core\Options;
use AetherSEO\Import\Importer;
use AetherSEO\Robots\Robots;

defined( 'ABSPATH' ) || exit;

class Setup {

	const DONE     = 'aether_seo_setup_done';
	const REDIRECT = 'aether_seo_setup_redirect';

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_post_aether_seo_setup', array( __CLASS__, 'save' ) );
		add_filter( 'aether_seo_recommendations', array( __CLASS__, 'recommend' ) );
	}

	public static function menu() {
		add_submenu_page( 'aether-seo', __( 'Setup', 'aether-seo' ), __( 'Setup', 'aether-seo' ), 'aether_seo_settings', 'aether-seo-setup', array( __CLASS__, 'render' ) );
	}

	/** First admin visit after activation goes to the wizard (single activations only). */
	public static function maybe_redirect() {
		if ( ! get_transient( self::REDIRECT ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- bulk activation flag only.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || get_option( self::DONE ) || ! current_user_can( 'aether_seo_settings' ) || ! self::suggested() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=aether-seo-setup' ) );
		exit;
	}

	/** @return bool The setup is worth suggesting on this site. */
	private static function suggested() {
		/**
		 * Filter whether this site is offered the setup wizard.
		 *
		 * @param bool $show Offer it.
		 */
		return (bool) apply_filters( 'aether_seo_suggest_setup', true );
	}

	/**
	 * Dashboard: suggest the setup until it has run.
	 *
	 * @param array[] $items Recommendations.
	 * @return array[]
	 */
	public static function recommend( $items ) {
		if ( ! self::suggested() ) {
			return $items;
		}
		$items[] = array(
			'id'     => 'setup',
			'done'   => (bool) get_option( self::DONE ),
			'level'  => 'important',
			'group'  => 'setup',
			'title'  => get_option( self::DONE ) ? __( 'Setup has run', 'aether-seo' ) : __( 'Run the two-minute setup', 'aether-seo' ),
			'text'   => __( 'It tells search and AI engines who publishes the site, which archives to keep out of search, and which AI crawlers to allow.', 'aether-seo' ),
			'action' => __( 'Run setup', 'aether-seo' ),
			'url'    => admin_url( 'admin.php?page=aether-seo-setup' ),
		);
		return $items;
	}

	public static function render() {
		$v     = Options::raw();
		$found = array_filter(
			Importer::detect(),
			function ( $src ) {
				return $src['posts'] || $src['redirects'] || $src['settings'];
			}
		);
		echo '<div class="wrap aether-wrap aether-setup"><h1>' . esc_html__( 'Set up Aether SEO', 'aether-seo' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Everything here can be changed later under Settings.', 'aether-seo' ) . '</p>';
		if ( $found ) {
			$names = wp_list_pluck( $found, 'name' );
			/* translators: %s: plugin names. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'Found SEO data from %s.', 'aether-seo' ), implode( ', ', $names ) ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=aether-seo-tools' ) ) . '">' . esc_html__( 'Import it first', 'aether-seo' ) . ' →</a></p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aether_seo_setup' );
		echo '<input type="hidden" name="action" value="aether_seo_setup" />';

		Settings::section( __( '1. Who publishes this site?', 'aether-seo' ), __( 'Search and AI engines tie your pages to this organization or person.', 'aether-seo' ) );
		Settings::row(
			__( 'The site represents', 'aether-seo' ),
			Settings::select(
				's[schema][entity]',
				$v['schema']['entity'],
				array(
					'organization' => __( 'An organization or business', 'aether-seo' ),
					'person'       => __( 'A person', 'aether-seo' ),
				)
			)
		);
		Settings::row( __( 'Name', 'aether-seo' ), Settings::text( 's[schema][name]', $v['schema']['name'], 'regular-text', get_bloginfo( 'name' ) ) );
		Settings::row( __( 'Logo', 'aether-seo' ), Settings::media( 's[schema][logo]', (int) $v['schema']['logo'], 's[schema][logo_url]', (string) $v['schema']['logo_url'] ) );
		$users = get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
			)
		);
		$opts  = array( 0 => __( '— Choose —', 'aether-seo' ) );
		foreach ( $users as $user ) {
			$opts[ $user->ID ] = $user->display_name;
		}
		Settings::row( __( 'Person', 'aether-seo' ), Settings::select( 's[schema][person_user]', (int) $v['schema']['person_user'], $opts ) );
		Settings::row( __( 'Profiles', 'aether-seo' ), Settings::textarea( 's[schema][same_as]', $v['schema']['same_as'], 3 ) . '<p class="description">' . esc_html__( 'One URL per line: LinkedIn, Facebook, Instagram, YouTube, Google Business Profile, Wikipedia…', 'aether-seo' ) . '</p>' );
		Settings::end();

		Settings::section( __( '2. Archives', 'aether-seo' ) );
		Settings::row( __( 'Author archives', 'aether-seo' ), Settings::checkbox( 's[special][author][noindex]', $v['special']['author']['noindex'], __( 'Keep author archives out of search (good when one person writes everything)', 'aether-seo' ) ) );
		Settings::row( __( 'Date archives', 'aether-seo' ), Settings::checkbox( 's[special][date][noindex]', $v['special']['date']['noindex'], __( 'Keep date archives out of search', 'aether-seo' ) ) );
		Settings::end();

		$blocked  = array_keys( array_filter( (array) $v['robots']['bots'] ) );
		$training = array_keys(
			array_filter(
				Robots::bots(),
				function ( $info ) {
					return 'training' === $info[1];
				}
			)
		);
		$policy   = ! $blocked ? 'allow' : ( count( $blocked ) === count( Robots::bots() ) ? 'block' : ( array() === array_diff( $training, $blocked ) && array() === array_diff( $blocked, $training ) ? 'training' : 'custom' ) );
		Settings::section( __( '3. AI crawlers', 'aether-seo' ), __( 'AI search crawlers fetch pages to cite them in ChatGPT, Claude, Perplexity and Copilot answers. Training crawlers collect text for new models.', 'aether-seo' ) );
		$choices = array(
			'allow'    => __( 'Allow all: be cited in AI answers and used for training', 'aether-seo' ),
			'training' => __( 'Block training only: stay in AI answers (recommended)', 'aether-seo' ),
			'block'    => __( 'Block all AI crawlers: leave AI search entirely', 'aether-seo' ),
		);
		if ( 'custom' === $policy ) {
			$choices = array( 'custom' => __( 'Keep my current choices', 'aether-seo' ) ) + $choices;
		}
		$html = '';
		foreach ( $choices as $key => $label ) {
			$html .= '<label style="display:block;margin-bottom:6px"><input type="radio" name="ai_policy" value="' . esc_attr( $key ) . '" ' . checked( $policy, $key, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		Settings::row( __( 'Policy', 'aether-seo' ), $html );
		Settings::end();

		Settings::section( __( '4. Instant indexing', 'aether-seo' ) );
		Settings::row( __( 'IndexNow', 'aether-seo' ), Settings::checkbox( 's[modules][indexnow]', ! empty( $v['modules']['indexnow'] ), __( 'Tell Bing (which feeds ChatGPT search and Copilot), Yandex and other engines about changes the moment you publish', 'aether-seo' ) ) );
		Settings::end();

		echo '<p><button class="button button-primary button-hero">' . esc_html__( 'Save and finish', 'aether-seo' ) . '</button></p></form></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_setup' );
		$in     = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? Settings::clean( wp_unslash( $_POST['s'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::clean() sanitizes every value.
		$policy = isset( $_POST['ai_policy'] ) ? sanitize_key( wp_unslash( $_POST['ai_policy'] ) ) : 'custom';
		self::apply( $in, $policy );
		wp_safe_redirect( admin_url( 'admin.php?page=aether-seo&setup=1' ) );
		exit;
	}

	/**
	 * @param array  $in     Posted settings.
	 * @param string $policy allow|training|block|custom.
	 */
	public static function apply( array $in, $policy ) {
		$current = Options::raw();
		// The same sanitizing as the settings tabs, on the fields of this page only.
		$schema = Settings::sanitize( 'schema', array( 'schema' => array_merge( $current['schema'], isset( $in['schema'] ) ? (array) $in['schema'] : array() ) ), $current );
		$values = array( 'schema' => $schema['schema'] );
		$sp     = isset( $in['special'] ) ? (array) $in['special'] : array();
		$values['special'] = array(
			'author' => array( 'noindex' => empty( $sp['author']['noindex'] ) ? 0 : 1 ),
			'date'   => array( 'noindex' => empty( $sp['date']['noindex'] ) ? 0 : 1 ),
		);
		if ( 'custom' !== $policy ) {
			$bots = array();
			foreach ( Robots::bots() as $agent => $info ) {
				$bots[ $agent ] = ( 'block' === $policy || ( 'training' === $policy && 'training' === $info[1] ) ) ? 1 : 0;
			}
			$values['robots'] = array( 'bots' => $bots );
		}
		$values['modules'] = array( 'indexnow' => empty( $in['modules']['indexnow'] ) ? 0 : 1 );
		Options::update( $values );
		update_option( self::DONE, time(), false );
	}
}
