<?php
/**
 * Role manager: Aether SEO's own capabilities, granted to administrators
 * always and to the roles chosen under Settings → Roles. Nothing is written
 * to the roles in the database (the grant is computed per check), so
 * deactivating the plugin leaves no capabilities behind.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

use AetherSEO\Admin\Settings;

defined( 'ABSPATH' ) || exit;

class Roles {

	public static function register() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant' ), 10, 4 );
		add_filter( 'aether_seo_settings_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'aether_seo_settings_tab_roles', array( __CLASS__, 'render_tab' ), 10, 2 );
		add_filter( 'aether_seo_sanitize_settings', array( __CLASS__, 'sanitize' ), 10, 3 );
	}

	/** @return array capability => [ label, description, default roles ] */
	public static function caps() {
		return array(
			'aether_seo_settings' => array( __( 'Settings and tools', 'aether-seo' ), __( 'Change Aether SEO settings, import and export, run the setup.', 'aether-seo' ), array() ),
			'aether_seo_redirects' => array( __( 'Redirects', 'aether-seo' ), __( 'Add and remove redirects; see the 404 log.', 'aether-seo' ), array() ),
			'aether_seo_bulk'     => array( __( 'Bulk editor', 'aether-seo' ), __( 'Edit titles, descriptions and keyphrases of many posts at once, and write alt text for many images (Premium).', 'aether-seo' ), array( 'editor' ) ),
			'aether_seo_reports'  => array( __( 'Reports', 'aether-seo' ), __( 'See speed tests, links, AI traffic and AI visibility.', 'aether-seo' ), array( 'editor' ) ),
			'aether_seo_advanced' => array( __( 'Advanced post settings', 'aether-seo' ), __( 'Noindex, canonical URL and schema type in the editor box.', 'aether-seo' ), array( 'editor', 'author', 'contributor' ) ),
		);
	}

	/**
	 * @param array    $allcaps Capabilities the user has.
	 * @param string[] $caps    Capabilities asked for.
	 * @param array    $args    Check arguments.
	 * @param \WP_User $user    User.
	 * @return array
	 */
	public static function grant( $allcaps, $caps, $args, $user ) {
		$ours = null;
		foreach ( $caps as $cap ) {
			if ( 0 !== strpos( (string) $cap, 'aether_seo_' ) ) {
				continue;
			}
			$ours = null === $ours ? self::caps() : $ours;
			if ( ! isset( $ours[ $cap ] ) ) {
				continue;
			}
			if ( self::is_admin( $user ) ) {
				$allcaps[ $cap ] = true;
				continue;
			}
			$roles = Options::get( 'roles.' . $cap, null );
			$roles = is_array( $roles ) ? $roles : $ours[ $cap ][2];
			// The Roles tab decides both ways: a role left unticked is refused, even when another
			// plugin (a role editor) stored the capability on the role itself.
			$allcaps[ $cap ] = $user instanceof \WP_User && (bool) array_intersect( (array) $user->roles, $roles );
		}
		return $allcaps;
	}

	/**
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		if ( self::can_manage() ) {
			$tabs['roles'] = __( 'Roles', 'aether-seo' );
		}
		return $tabs;
	}

	/**
	 * Only administrators decide who can do what: someone allowed into the settings
	 * (an editor given "Settings and tools") must not be able to widen their own access.
	 * Requests with no signed-in user (WP-CLI, cron, imports run from code) are trusted.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return ! is_user_logged_in() || self::is_admin() || ( is_network_admin() && current_user_can( 'manage_network_options' ) );
	}

	/**
	 * Is this user one of the site's administrators? Aether SEO goes by the Administrator role
	 * (and network super admins), not by the manage_options capability: role editor plugins
	 * often give manage_options to editors, who should still get only what the Roles tab allows.
	 * A site with no Administrator role (a custom setup) falls back to manage_options.
	 *
	 * @param \WP_User|null $user User (default: the current one).
	 * @return bool
	 */
	public static function is_admin( $user = null ) {
		$user = $user instanceof \WP_User ? $user : wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			return true;
		}
		if ( wp_roles()->is_role( 'administrator' ) ) {
			return in_array( 'administrator', (array) $user->roles, true );
		}
		return ! empty( $user->allcaps['manage_options'] );
	}

	/**
	 * @param array $v       Settings.
	 * @param bool  $shared Values for more than one site.
	 */
	public static function render_tab( $v, $shared ) {
		$help = is_multisite()
			? __( 'Users with the Administrator role and network super admins can always do everything. Tick the other roles that may use each part of Aether SEO; a role left unticked is refused, whatever other plugins give it (even the manage_options capability).', 'aether-seo' )
			: __( 'Users with the Administrator role can always do everything. Tick the other roles that may use each part of Aether SEO; a role left unticked is refused, whatever other plugins give it (even the manage_options capability).', 'aether-seo' );
		Settings::section( __( 'Who can do what', 'aether-seo' ), $help );
		$roles = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			if ( 'administrator' !== $slug ) {
				$roles[ $slug ] = translate_user_role( $role['name'] );
			}
		}
		foreach ( self::caps() as $cap => $info ) {
			$current = isset( $v['roles'][ $cap ] ) && is_array( $v['roles'][ $cap ] ) ? $v['roles'][ $cap ] : $info[2];
			Settings::row( $info[0], Settings::checkboxes( 's[roles][' . $cap . ']', $current, $roles, true ) . '<p class="description">' . esc_html( $info[1] ) . '</p>' );
		}
		echo '<input type="hidden" name="s[roles_shown]" value="1" />';
		Settings::end();
	}

	/**
	 * @param array  $out Sanitized values.
	 * @param string $tab Tab.
	 * @param array  $in  Posted.
	 * @return array
	 */
	public static function sanitize( $out, $tab, $in ) {
		if ( 'roles' !== $tab || ! isset( $in['roles_shown'] ) || ! self::can_manage() ) {
			return $out;
		}
		$known        = array_keys( wp_roles()->roles );
		$out['roles'] = array();
		foreach ( array_keys( self::caps() ) as $cap ) {
			$picked               = isset( $in['roles'][ $cap ] ) && is_array( $in['roles'][ $cap ] ) ? array_keys( array_filter( $in['roles'][ $cap ] ) ) : array();
			$out['roles'][ $cap ] = array_values( array_intersect( array_map( 'sanitize_key', $picked ), $known ) );
		}
		return $out;
	}
}
