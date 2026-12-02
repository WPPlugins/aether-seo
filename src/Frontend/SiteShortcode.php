<?php
/**
 * [aether_site field="…"]: one of the current site's own values (name, logo
 * URL, tagline…), for settings text and any other shortcode context.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Frontend;

defined( 'ABSPATH' ) || exit;

class SiteShortcode {

	public static function register() {
		add_shortcode( 'aether_site', array( __CLASS__, 'shortcode' ) );
	}

	/** @return array field => description, for the settings help. */
	public static function fields() {
		return array(
			'name'    => __( 'Site title', 'aether-seo' ),
			'tagline' => __( 'Tagline', 'aether-seo' ),
			'url'     => __( 'Home page URL', 'aether-seo' ),
			'domain'  => __( 'Domain, without www', 'aether-seo' ),
			'logo'    => __( 'URL of the theme\'s custom logo', 'aether-seo' ),
			'icon'    => __( 'URL of the site icon (512 pixels)', 'aether-seo' ),
			'email'   => __( 'Administration email address', 'aether-seo' ),
		);
	}

	/**
	 * @param array|string $atts Attributes: field, and fallback (printed when the value is empty).
	 * @return string Escaped for HTML: esc_url() for the URL fields, esc_html() for the rest.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'field'    => 'name',
				'fallback' => '',
			),
			$atts,
			'aether_site'
		);
		$field = sanitize_key( $atts['field'] );
		switch ( $field ) {
			case 'name':
				$value = get_bloginfo( 'name' );
				break;
			case 'tagline':
				$value = get_bloginfo( 'description' );
				break;
			case 'url':
				$value = home_url( '/' );
				break;
			case 'domain':
				$value = preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
				break;
			case 'logo':
				$logo  = (int) get_theme_mod( 'custom_logo' );
				$value = $logo ? (string) wp_get_attachment_image_url( $logo, 'full' ) : '';
				break;
			case 'icon':
				$value = (string) get_site_icon_url( 512 );
				break;
			case 'email':
				$value = (string) get_option( 'admin_email' );
				break;
			default:
				$value = '';
		}
		$value = trim( wp_strip_all_tags( (string) $value ) );
		$value = '' !== $value ? $value : sanitize_text_field( (string) $atts['fallback'] );
		return in_array( $field, array( 'url', 'logo', 'icon' ), true ) ? esc_url( $value ) : esc_html( $value );
	}
}
