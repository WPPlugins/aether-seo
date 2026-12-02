<?php
/**
 * Plain-text helpers shared by the head output, llms.txt and the analysis.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Text {

	/**
	 * Does a setting hold a shortcode, such as [site_name] or [brand field="logo"]?
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function has_shortcode( $value ) {
		return false !== strpos( (string) $value, '[' ) && (bool) preg_match( '/\[[A-Za-z0-9_-]+(\s[^\[\]]*)?\/?\]/', (string) $value );
	}

	/**
	 * Render the shortcodes in an SEO field: any registered shortcode, from any plugin or
	 * the theme, as it would print in a post. Plain text passes through untouched.
	 *
	 * @param string $value Field value.
	 * @return string
	 */
	public static function shortcodes( $value ) {
		$value = (string) $value;
		// Shortcodes return HTML-escaped text; SEO values are plain text, escaped again where they print.
		return self::has_shortcode( $value ) ? trim( wp_specialchars_decode( do_shortcode( $value ), ENT_QUOTES ) ) : $value;
	}

	/**
	 * Is this an http(s) URL? (A format check, without the DNS lookup of wp_http_validate_url().)
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_url( $value ) {
		return (bool) preg_match( '#^https?://[^\s"\'<>]+$#i', trim( (string) $value ) );
	}

	/**
	 * Clean a setting with $clean, unless it holds a shortcode: then it is kept
	 * as plain text, to be rendered (and checked by its consumer) on each site.
	 *
	 * @param mixed    $value Posted value.
	 * @param callable $clean Cleaner for a literal value (esc_url_raw, sanitize_email…).
	 * @return string
	 */
	public static function clean_or_shortcode( $value, $clean ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return self::has_shortcode( $value ) ? sanitize_text_field( $value ) : (string) call_user_func( $clean, $value );
	}

	/**
	 * HTML to one line of plain text.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function plain( $html ) {
		// Block boundaries become spaces, so "<h2>Why?</h2><p>Because" is not "Why?Because".
		$html = preg_replace( '#(</(p|h[1-6]|li|div|td|th|tr|blockquote|ul|ol|dt|dd|figcaption|section|article)>|<br\s*/?>)#i', '$1 ', (string) $html );
		$text = wp_strip_all_tags( strip_shortcodes( $html ), true );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Post content as plain text, blocks rendered statically (no dynamic blocks,
	 * which can query or print scripts).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function content( $post ) {
		$content = (string) $post->post_content;
		$content = preg_replace( '/<!--\s*\/?wp:[^>]*-->/', '', $content );
		return self::plain( $content );
	}

	/**
	 * Cut text at a word boundary.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 * @return string
	 */
	public static function trim_to( $text, $limit = 155 ) {
		$text = trim( (string) $text );
		if ( self::len( $text ) <= $limit ) {
			return $text;
		}
		$cut   = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit + 1 ) : substr( $text, 0, $limit + 1 );
		$space = strrpos( $cut, ' ' );
		if ( false !== $space && $space > $limit * 0.6 ) {
			$cut = substr( $cut, 0, $space );
		} else {
			$cut = function_exists( 'mb_substr' ) ? mb_substr( $cut, 0, $limit ) : substr( $cut, 0, $limit );
		}
		return rtrim( $cut, " \t,.;:-" ) . '…';
	}

	/**
	 * Excerpt for descriptions: the written excerpt, else the start of the content.
	 *
	 * @param \WP_Post $post  Post.
	 * @param int      $limit Characters.
	 * @return string
	 */
	public static function excerpt( $post, $limit = 155 ) {
		if ( post_password_required( $post ) ) {
			return '';
		}
		$text = '' !== trim( $post->post_excerpt ) ? self::plain( $post->post_excerpt ) : self::content( $post );
		return self::trim_to( $text, $limit );
	}

	/**
	 * @param string $text Text.
	 * @return int Characters.
	 */
	public static function len( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text ) : strlen( (string) $text );
	}

	/**
	 * @param string $text Text.
	 * @return string Lowercase.
	 */
	public static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text ) : strtolower( (string) $text );
	}

	/**
	 * Words in plain text.
	 *
	 * @param string $text Plain text.
	 * @return array
	 */
	public static function words( $text ) {
		$words = preg_split( '/[^\p{L}\p{N}\'’-]+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $words ) ? $words : array();
	}
}
