<?php
/**
 * Page builder and custom field content for the analysis. Elementor, Bricks
 * and Beaver Builder keep a page's content in post meta, Divi, WPBakery and
 * Avada wrap it in shortcodes, and ACF fields add text the theme prints. All
 * of it is turned into plain HTML here, so the scores reflect the page
 * visitors see.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Analysis;

defined( 'ABSPATH' ) || exit;

class Builders {

	/** Shortcode prefixes of builders that keep text between their tags. */
	const SHORTCODE_BUILDERS = 'et_pb_|vc_|fusion_|cs_|av_|av-|tatsu_|mk_';

	public static function register() {
		add_filter( 'aether_seo_analysis_content', array( __CLASS__, 'content' ), 5, 2 );
	}

	/**
	 * @param string   $html Post content.
	 * @param \WP_Post $post Post.
	 * @return string HTML to analyze.
	 */
	public static function content( $html, $post ) {
		$html = self::unwrap( (string) $html );
		if ( ! $post || empty( $post->ID ) ) {
			return $html;
		}
		$builder = self::elementor( $post->ID );
		if ( '' === $builder ) {
			$builder = self::bricks( $post->ID );
		}
		if ( '' === $builder ) {
			$builder = self::beaver( $post->ID );
		}
		if ( '' !== $builder ) {
			$html = $builder; // The builder's copy is the one the page shows.
		}
		$fields = self::acf( $post->ID );
		return '' !== $fields ? $html . "\n" . $fields : $html;
	}

	/**
	 * Drop builder shortcode tags but keep the text between them.
	 *
	 * @param string $html Content.
	 * @return string
	 */
	public static function unwrap( $html ) {
		if ( ! preg_match( '/\[\/?(' . self::SHORTCODE_BUILDERS . ')/', $html ) ) {
			return $html;
		}
		return (string) preg_replace( '/\[\/?(?:' . self::SHORTCODE_BUILDERS . ')[^\]]*\]/', "\n", $html );
	}

	/**
	 * @param int $post_id Post.
	 * @return string HTML from Elementor's data, or ''.
	 */
	public static function elementor( $post_id ) {
		if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return '';
		}
		$raw  = get_post_meta( $post_id, '_elementor_data', true );
		$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$out = '';
		self::walk_elementor( $data, $out );
		return $out;
	}

	/**
	 * @param array  $elements Elements.
	 * @param string $out      HTML so far.
	 */
	private static function walk_elementor( array $elements, &$out ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$s    = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			$type = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';
			switch ( $type ) {
				case 'heading':
					$tag  = isset( $s['header_size'] ) && preg_match( '/^h[1-6]$/', $s['header_size'] ) ? $s['header_size'] : 'h2';
					$out .= self::tag( $tag, self::str( $s, 'title' ) );
					break;
				case 'text-editor':
					$out .= self::str( $s, 'editor' ) . "\n";
					break;
				case 'image':
					if ( isset( $s['image']['url'] ) ) {
						$alt  = ! empty( $s['image']['id'] ) ? (string) get_post_meta( (int) $s['image']['id'], '_wp_attachment_image_alt', true ) : '';
						$out .= '<img src="' . esc_url( $s['image']['url'] ) . '" alt="' . esc_attr( $alt ) . '" />' . "\n";
					}
					break;
				case 'button':
					$url  = isset( $s['link']['url'] ) ? (string) $s['link']['url'] : '';
					$out .= '' !== $url ? '<p><a href="' . esc_url( $url ) . '">' . esc_html( self::str( $s, 'text' ) ) . '</a></p>' : self::tag( 'p', self::str( $s, 'text' ) );
					break;
				case 'icon-list':
					$items = isset( $s['icon_list'] ) ? (array) $s['icon_list'] : array();
					$out  .= '<ul>';
					foreach ( $items as $item ) {
						$out .= self::tag( 'li', is_array( $item ) ? self::str( $item, 'text' ) : '' );
					}
					$out .= '</ul>';
					break;
				case 'accordion':
				case 'toggle':
				case 'tabs':
					foreach ( isset( $s['tabs'] ) ? (array) $s['tabs'] : array() as $tab ) {
						if ( is_array( $tab ) ) {
							$out .= self::tag( 'h3', self::str( $tab, 'tab_title' ) ) . self::str( $tab, 'tab_content' ) . "\n";
						}
					}
					break;
				case 'html':
					$out .= self::str( $s, 'html' ) . "\n";
					break;
				default:
					foreach ( array( 'title', 'title_text', 'description_text', 'editor', 'text', 'content' ) as $key ) {
						if ( '' !== self::str( $s, $key ) ) {
							$out .= self::tag( 'p', self::str( $s, $key ) );
						}
					}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::walk_elementor( $el['elements'], $out );
			}
		}
	}

	/**
	 * @param int $post_id Post.
	 * @return string HTML from Bricks's data, or ''.
	 */
	public static function bricks( $post_id ) {
		$data = get_post_meta( $post_id, '_bricks_page_content_2', true );
		if ( ! is_array( $data ) || ! $data ) {
			return '';
		}
		$out = '';
		foreach ( $data as $el ) {
			if ( ! is_array( $el ) || empty( $el['name'] ) ) {
				continue;
			}
			$s = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			switch ( $el['name'] ) {
				case 'heading':
					$tag  = isset( $s['tag'] ) && preg_match( '/^h[1-6]$/', $s['tag'] ) ? $s['tag'] : 'h3';
					$out .= self::tag( $tag, self::str( $s, 'text' ) );
					break;
				case 'text':
				case 'text-basic':
				case 'rich-text':
					$text = self::str( $s, 'text' );
					$out .= false !== strpos( $text, '<p' ) ? $text . "\n" : self::tag( 'p', $text );
					break;
				case 'image':
					if ( isset( $s['image']['url'] ) ) {
						$alt  = ! empty( $s['image']['id'] ) ? (string) get_post_meta( (int) $s['image']['id'], '_wp_attachment_image_alt', true ) : '';
						$out .= '<img src="' . esc_url( $s['image']['url'] ) . '" alt="' . esc_attr( $alt ) . '" />' . "\n";
					}
					break;
				case 'button':
					$url  = isset( $s['link']['url'] ) ? (string) $s['link']['url'] : '';
					$out .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( self::str( $s, 'text' ) ) . '</a></p>';
					break;
				case 'list':
					$out .= '<ul>';
					foreach ( isset( $s['items'] ) ? (array) $s['items'] : array() as $item ) {
						$out .= self::tag( 'li', is_array( $item ) ? self::str( $item, 'title' ) : '' );
					}
					$out .= '</ul>';
					break;
			}
		}
		return $out;
	}

	/**
	 * @param int $post_id Post.
	 * @return string HTML from Beaver Builder's layout, or ''.
	 */
	public static function beaver( $post_id ) {
		if ( ! get_post_meta( $post_id, '_fl_builder_enabled', true ) ) {
			return '';
		}
		$nodes = get_post_meta( $post_id, '_fl_builder_data', true );
		if ( ! is_array( $nodes ) ) {
			return '';
		}
		uasort(
			$nodes,
			function ( $a, $b ) {
				return ( isset( $a->position ) ? (int) $a->position : 0 ) - ( isset( $b->position ) ? (int) $b->position : 0 );
			}
		);
		$out = '';
		foreach ( $nodes as $node ) {
			if ( ! is_object( $node ) || 'module' !== ( isset( $node->type ) ? $node->type : '' ) || empty( $node->settings ) ) {
				continue;
			}
			$s    = (array) $node->settings;
			$type = isset( $s['type'] ) ? (string) $s['type'] : '';
			if ( 'heading' === $type ) {
				$tag  = isset( $s['tag'] ) && preg_match( '/^h[1-6]$/', $s['tag'] ) ? $s['tag'] : 'h2';
				$out .= self::tag( $tag, self::str( $s, 'heading' ) );
			} elseif ( 'rich-text' === $type ) {
				$out .= self::str( $s, 'text' ) . "\n";
			} elseif ( 'button' === $type ) {
				$out .= '<p><a href="' . esc_url( self::str( $s, 'link' ) ) . '">' . esc_html( self::str( $s, 'text' ) ) . '</a></p>';
			}
		}
		return $out;
	}

	/**
	 * Text-like ACF fields the theme prints with the page.
	 *
	 * @param int $post_id Post.
	 * @return string HTML, or ''.
	 */
	public static function acf( $post_id ) {
		if ( ! function_exists( 'get_field_objects' ) ) {
			return '';
		}
		$fields = get_field_objects( $post_id );
		if ( ! is_array( $fields ) ) {
			return '';
		}
		/**
		 * ACF field types read by the analysis.
		 *
		 * @param string[] $types Field types.
		 */
		$types = (array) apply_filters( 'aether_seo_acf_types', array( 'text', 'textarea', 'wysiwyg' ) );
		$out   = '';
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['type'], $field['value'] ) || ! in_array( $field['type'], $types, true ) || ! is_string( $field['value'] ) || '' === trim( $field['value'] ) ) {
				continue;
			}
			/**
			 * Include one ACF field in the analysis.
			 *
			 * @param bool  $include Include it.
			 * @param array $field   Field object.
			 */
			if ( ! apply_filters( 'aether_seo_acf_field', true, $field ) ) {
				continue;
			}
			$out .= 'wysiwyg' === $field['type'] ? $field['value'] . "\n" : self::tag( 'p', $field['value'] );
		}
		return $out;
	}

	/**
	 * @param array  $arr Settings.
	 * @param string $key Key.
	 * @return string
	 */
	private static function str( $arr, $key ) {
		return isset( $arr[ $key ] ) && is_scalar( $arr[ $key ] ) ? (string) $arr[ $key ] : '';
	}

	/**
	 * @param string $tag  Tag.
	 * @param string $text Inner HTML.
	 * @return string
	 */
	private static function tag( $tag, $text ) {
		return '' === trim( $text ) ? '' : '<' . $tag . '>' . wp_kses_post( $text ) . '</' . $tag . ">\n";
	}
}
