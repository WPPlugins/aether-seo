<?php
/**
 * Editor blocks: FAQ, How-to and Table of contents. FAQ and How-to save
 * plain HTML (so the analysis, llms.txt and the Markdown copies read them
 * like any content) and add FAQPage / HowTo schema to the page's graph. The
 * table of contents is rendered on the server from the post's headings and
 * gives headings without an anchor a stable one.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Blocks;

use AetherSEO\Core\Modules;
use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Blocks {

	/** @var array post ID => heading anchors in document order. */
	private static $anchors = array();

	/** @var array post ID => headings rendered so far. */
	private static $seen = array();

	public static function register() {
		add_action( 'init', array( __CLASS__, 'blocks' ) );
		add_filter( 'aether_seo_schema_graph', array( __CLASS__, 'schema' ), 10, 2 );
		add_filter( 'render_block_core/heading', array( __CLASS__, 'heading' ), 10, 2 );
	}

	public static function blocks() {
		if ( ! Modules::on( 'blocks' ) || ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'aether-seo-blocks', AETHER_SEO_URL . 'assets/blocks/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-data' ), AETHER_SEO_VERSION, true );
		wp_set_script_translations( 'aether-seo-blocks', 'aether-seo' );
		wp_register_style( 'aether-seo-blocks', AETHER_SEO_URL . 'assets/blocks/blocks.css', array(), AETHER_SEO_VERSION );
		$common = array(
			'api_version'   => 2,
			'editor_script' => 'aether-seo-blocks',
			'style'         => 'aether-seo-blocks',
			'category'      => 'text',
		);
		register_block_type(
			'aether-seo/faq',
			$common + array(
				'title'      => __( 'FAQ (Aether SEO)', 'aether-seo' ),
				'attributes' => array(
					'items' => array(
						'type'    => 'array',
						'default' => array(),
					),
					'level' => array(
						'type'    => 'number',
						'default' => 3,
					),
				),
			)
		);
		register_block_type(
			'aether-seo/howto',
			$common + array(
				'title'      => __( 'How-to (Aether SEO)', 'aether-seo' ),
				'attributes' => array(
					'name'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'totalTime' => array(
						'type'    => 'number',
						'default' => 0,
					),
					'steps'     => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
		register_block_type(
			'aether-seo/toc',
			$common + array(
				'title'           => __( 'Table of contents (Aether SEO)', 'aether-seo' ),
				'attributes'      => array(
					'title'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'levels' => array(
						'type'    => 'array',
						'default' => array( 2, 3 ),
					),
				),
				'uses_context'    => array( 'postId' ),
				'render_callback' => array( __CLASS__, 'render_toc' ),
			)
		);
	}

	/**
	 * @param array     $attrs   Attributes.
	 * @param string    $content Inner content (none).
	 * @param \WP_Block $block   Block.
	 * @return string
	 */
	public static function render_toc( $attrs, $content = '', $block = null ) {
		$post_id = $block && isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
		$levels  = array_map( 'intval', isset( $attrs['levels'] ) ? (array) $attrs['levels'] : array( 2, 3 ) );
		$items   = array_filter(
			self::headings( $post_id ),
			function ( $h ) use ( $levels ) {
				return in_array( $h['level'], $levels, true );
			}
		);
		if ( ! $items ) {
			return '';
		}
		$top   = min( wp_list_pluck( $items, 'level' ) );
		$html  = '<nav class="aether-toc" aria-label="' . esc_attr__( 'Table of contents', 'aether-seo' ) . '">';
		$title = isset( $attrs['title'] ) ? trim( (string) $attrs['title'] ) : '';
		if ( '' !== $title ) {
			$html .= '<p class="aether-toc__title">' . esc_html( $title ) . '</p>';
		}
		$html .= '<ul>';
		foreach ( $items as $h ) {
			$html .= '<li class="aether-toc__l' . (int) ( $h['level'] - $top ) . '"><a href="#' . esc_attr( $h['id'] ) . '">' . esc_html( $h['text'] ) . '</a></li>';
		}
		$html .= '</ul></nav>';
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : 'class="wp-block-aether-seo-toc"';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * Headings of a post in document order, each with the anchor it is shown with.
	 *
	 * @param int $post_id Post.
	 * @return array[] level, text, id.
	 */
	public static function headings( $post_id ) {
		if ( isset( self::$anchors[ $post_id ] ) ) {
			return self::$anchors[ $post_id ];
		}
		$post = get_post( $post_id );
		$out  = array();
		if ( $post && has_blocks( $post ) ) {
			$used = array();
			self::collect( parse_blocks( $post->post_content ), $out, $used );
		}
		self::$anchors[ $post_id ] = $out;
		return $out;
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @param array $out    Headings.
	 * @param array $used   Anchors taken.
	 */
	private static function collect( array $blocks, array &$out, array &$used ) {
		foreach ( $blocks as $b ) {
			if ( 'core/heading' === $b['blockName'] ) {
				$text  = Text::plain( $b['innerHTML'] );
				$level = isset( $b['attrs']['level'] ) ? (int) $b['attrs']['level'] : 2;
				$id    = isset( $b['attrs']['anchor'] ) ? (string) $b['attrs']['anchor'] : '';
				if ( '' === $id && preg_match( '/\sid="([^"]+)"/', $b['innerHTML'], $m ) ) {
					$id = $m[1];
				}
				if ( '' === $id ) {
					$base = sanitize_title( $text );
					$base = '' !== $base ? $base : 'section';
					$id   = $base;
					for ( $i = 2; isset( $used[ $id ] ); $i++ ) {
						$id = $base . '-' . $i;
					}
				}
				$used[ $id ] = true;
				if ( '' !== $text ) {
					$out[] = array(
						'level' => $level,
						'text'  => $text,
						'id'    => $id,
					);
				}
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				self::collect( $b['innerBlocks'], $out, $used );
			}
		}
	}

	/**
	 * Give a heading the anchor the table of contents links to.
	 *
	 * @param string $html  Rendered heading.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public static function heading( $html, $block ) {
		$post_id = (int) get_the_ID();
		if ( ! $post_id || is_admin() || false !== strpos( $html, ' id="' ) || ! Modules::on( 'blocks' ) ) {
			return $html;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! has_block( 'aether-seo/toc', $post ) ) {
			return $html;
		}
		$text = Text::plain( $html );
		$i    = isset( self::$seen[ $post_id ] ) ? self::$seen[ $post_id ] : 0;
		foreach ( self::headings( $post_id ) as $n => $h ) {
			if ( $n >= $i && $h['text'] === $text ) {
				self::$seen[ $post_id ] = $n + 1;
				return (string) preg_replace( '/^(\s*<h[1-6])/i', '$1 id="' . esc_attr( $h['id'] ) . '"', $html, 1 );
			}
		}
		return $html;
	}

	/**
	 * FAQPage and HowTo nodes from the page's blocks.
	 *
	 * @param array $graph Nodes.
	 * @param array $ctx   Resolved values.
	 * @return array
	 */
	public static function schema( $graph, $ctx ) {
		if ( ! Modules::on( 'blocks' ) || 'singular' !== $ctx['type'] || empty( $ctx['post'] ) || ! has_blocks( $ctx['post'] ) ) {
			return $graph;
		}
		$faq   = array();
		$howto = array();
		self::find( parse_blocks( $ctx['post']->post_content ), $faq, $howto );
		$url = $ctx['canonical'];
		if ( $faq ) {
			$questions = array();
			foreach ( $faq as $item ) {
				$q = Text::plain( isset( $item['question'] ) ? (string) $item['question'] : '' );
				$a = trim( wp_kses( isset( $item['answer'] ) ? (string) $item['answer'] : '', self::answer_tags() ) );
				if ( '' === $q || '' === $a ) {
					continue;
				}
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => $q,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $a,
					),
				);
			}
			if ( $questions ) {
				foreach ( $graph as &$node ) {
					if ( isset( $node['@id'] ) && $url . '#webpage' === $node['@id'] ) {
						$types         = (array) $node['@type'];
						$node['@type'] = in_array( 'FAQPage', $types, true ) ? $types : array_merge( $types, array( 'FAQPage' ) );
						$node['@type'] = 1 === count( $node['@type'] ) ? $node['@type'][0] : $node['@type'];
						$node['mainEntity'] = $questions;
					}
				}
				unset( $node );
			}
		}
		foreach ( $howto as $n => $attrs ) {
			$steps = array();
			foreach ( isset( $attrs['steps'] ) ? (array) $attrs['steps'] : array() as $i => $step ) {
				$name = Text::plain( isset( $step['name'] ) ? (string) $step['name'] : '' );
				$text = Text::plain( isset( $step['text'] ) ? (string) $step['text'] : '' );
				if ( '' === $name && '' === $text ) {
					continue;
				}
				$steps[] = array(
					'@type'    => 'HowToStep',
					'position' => count( $steps ) + 1,
					'name'     => '' !== $name ? $name : Text::trim_to( $text, 80 ),
					'text'     => '' !== $text ? $text : $name,
					'url'      => $url . '#aether-step-' . ( $i + 1 ),
				);
			}
			if ( ! $steps ) {
				continue;
			}
			$node = array(
				'@type'            => 'HowTo',
				'@id'              => $url . '#howto-' . ( $n + 1 ),
				'name'             => '' !== trim( (string) ( isset( $attrs['name'] ) ? $attrs['name'] : '' ) ) ? Text::plain( $attrs['name'] ) : get_the_title( $ctx['post'] ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'step'             => $steps,
			);
			if ( ! empty( $attrs['totalTime'] ) ) {
				$node['totalTime'] = 'PT' . (int) $attrs['totalTime'] . 'M';
			}
			$graph[] = $node;
		}
		return $graph;
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @param array $faq    FAQ items found.
	 * @param array $howto  How-to attributes found.
	 */
	private static function find( array $blocks, array &$faq, array &$howto ) {
		foreach ( $blocks as $b ) {
			if ( 'aether-seo/faq' === $b['blockName'] && ! empty( $b['attrs']['items'] ) ) {
				$faq = array_merge( $faq, (array) $b['attrs']['items'] );
			} elseif ( 'aether-seo/howto' === $b['blockName'] ) {
				$howto[] = $b['attrs'];
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				self::find( $b['innerBlocks'], $faq, $howto );
			}
		}
	}

	/** @return array Tags Google accepts in an FAQ answer. */
	private static function answer_tags() {
		return array(
			'a'      => array( 'href' => true ),
			'br'     => array(),
			'p'      => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
		);
	}
}
