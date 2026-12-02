<?php
/**
 * HTML to Markdown for page content: headings, paragraphs, emphasis, links,
 * images, lists (nested), quotes, code, tables and rules. Scripts, styles,
 * forms, embeds and navigation are dropped; anything else is unwrapped to
 * its text.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Markdown;

defined( 'ABSPATH' ) || exit;

class Converter {

	/** Elements dropped with everything inside them. */
	const DROP = array( 'script', 'style', 'noscript', 'template', 'iframe', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'canvas', 'nav', 'object', 'embed', 'video', 'audio' );

	/**
	 * @param string $html HTML fragment.
	 * @return string Markdown.
	 */
	public static function convert( $html ) {
		$html = trim( (string) $html );
		if ( '' === $html || ! class_exists( '\DOMDocument' ) ) {
			return trim( wp_strip_all_tags( $html ) ) . "\n";
		}
		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"><div id="aether-root">' . $html . '</div>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $doc->getElementById( 'aether-root' );
		$md   = $root ? self::children( $root, 0 ) : '';
		$md   = preg_replace( "/[ \t]+\n/", "\n", $md );
		$md   = preg_replace( "/\n{3,}/", "\n\n", $md );
		return trim( $md ) . "\n";
	}

	/**
	 * @param \DOMNode $node  Node.
	 * @param int      $depth List depth.
	 * @return string
	 */
	private static function children( $node, $depth ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			$out .= self::node( $child, $depth );
		}
		return $out;
	}

	/**
	 * @param \DOMNode $node  Node.
	 * @param int      $depth List depth.
	 * @return string
	 */
	private static function node( $node, $depth ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			$text = preg_replace( '/\s+/u', ' ', $node->nodeValue );
			return self::escape( $text );
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}
		$tag = strtolower( $node->nodeName );
		if ( in_array( $tag, self::DROP, true ) ) {
			return '';
		}
		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$text = trim( self::inline( $node ) );
				return '' === $text ? '' : "\n\n" . str_repeat( '#', (int) $tag[1] ) . ' ' . $text . "\n\n";
			case 'p':
			case 'figcaption':
				$text = trim( self::children( $node, $depth ) );
				return '' === $text ? '' : "\n\n" . $text . "\n\n";
			case 'br':
				return "  \n";
			case 'hr':
				return "\n\n---\n\n";
			case 'strong':
			case 'b':
				$text = trim( self::children( $node, $depth ) );
				return '' === $text ? '' : '**' . $text . '**';
			case 'em':
			case 'i':
				$text = trim( self::children( $node, $depth ) );
				return '' === $text ? '' : '*' . $text . '*';
			case 'code':
				return '`' . str_replace( '`', '\`', $node->textContent ) . '`';
			case 'pre':
				return "\n\n```\n" . rtrim( $node->textContent ) . "\n```\n\n";
			case 'a':
				$text = trim( self::children( $node, $depth ) );
				$href = $node instanceof \DOMElement ? trim( $node->getAttribute( 'href' ) ) : '';
				if ( '' === $href || '#' === $href[0] || preg_match( '#^javascript:#i', $href ) ) {
					return $text;
				}
				return '' === $text ? '' : '[' . $text . '](' . self::absolute( $href ) . ')';
			case 'img':
				$src = $node instanceof \DOMElement ? trim( $node->getAttribute( 'src' ) ) : '';
				$alt = $node instanceof \DOMElement ? trim( $node->getAttribute( 'alt' ) ) : '';
				return '' === $src || 0 === strpos( $src, 'data:' ) ? '' : '![' . self::escape( $alt ) . '](' . self::absolute( $src ) . ')';
			case 'ul':
			case 'ol':
				return "\n\n" . self::listing( $node, $depth, 'ol' === $tag ) . "\n\n";
			case 'blockquote':
				$text = trim( self::children( $node, $depth ) );
				return '' === $text ? '' : "\n\n" . preg_replace( '/^/m', '> ', $text ) . "\n\n";
			case 'table':
				return "\n\n" . self::table( $node ) . "\n\n";
			case 'dt':
				return "\n\n**" . trim( self::inline( $node ) ) . "**\n";
			case 'dd':
				return trim( self::children( $node, $depth ) ) . "\n";
			case 'div':
			case 'section':
			case 'article':
			case 'figure':
			case 'header':
			case 'footer':
			case 'aside':
			case 'main':
			case 'details':
			case 'summary':
				return "\n\n" . self::children( $node, $depth ) . "\n\n";
		}
		return self::children( $node, $depth );
	}

	/**
	 * @param \DOMNode $node  ul/ol.
	 * @param int      $depth Depth.
	 * @param bool     $numbered Ordered.
	 * @return string
	 */
	private static function listing( $node, $depth, $numbered ) {
		$lines = array();
		$n     = 0;
		foreach ( $node->childNodes as $li ) {
			if ( XML_ELEMENT_NODE !== $li->nodeType || 'li' !== strtolower( $li->nodeName ) ) {
				continue;
			}
			++$n;
			$text  = '';
			$inner = '';
			foreach ( $li->childNodes as $child ) {
				$name = XML_ELEMENT_NODE === $child->nodeType ? strtolower( $child->nodeName ) : '';
				if ( 'ul' === $name || 'ol' === $name ) {
					$inner .= "\n" . self::listing( $child, $depth + 1, 'ol' === $name );
				} else {
					$text .= self::node( $child, $depth + 1 );
				}
			}
			$text    = trim( preg_replace( '/\s*\n\s*/', ' ', $text ) );
			$lines[] = str_repeat( '  ', $depth ) . ( $numbered ? $n . '. ' : '- ' ) . $text . $inner;
		}
		return implode( "\n", $lines );
	}

	/**
	 * @param \DOMNode $table Table.
	 * @return string
	 */
	private static function table( $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( XML_ELEMENT_NODE === $cell->nodeType && in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
					$cells[] = str_replace( '|', '\|', trim( preg_replace( '/\s+/', ' ', self::inline( $cell ) ) ) );
				}
			}
			if ( $cells ) {
				$rows[] = $cells;
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$cols = max( array_map( 'count', $rows ) );
		$out  = array();
		foreach ( $rows as $i => $cells ) {
			$cells = array_pad( $cells, $cols, '' );
			$out[] = '| ' . implode( ' | ', $cells ) . ' |';
			if ( 0 === $i ) {
				$out[] = '|' . str_repeat( ' --- |', $cols );
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * @param \DOMNode $node Node.
	 * @return string Inline Markdown of the node's children on one line.
	 */
	private static function inline( $node ) {
		return preg_replace( '/\s*\n\s*/', ' ', self::children( $node, 0 ) );
	}

	/**
	 * @param string $url URL or path.
	 * @return string Absolute URL.
	 */
	private static function absolute( $url ) {
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) ) {
			return str_replace( array( ' ', ')' ), array( '%20', '%29' ), $url );
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}
		return str_replace( array( ' ', ')' ), array( '%20', '%29' ), home_url( '/' . ltrim( $url, '/' ) ) );
	}

	/**
	 * Escape characters that would start Markdown syntax inside text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( $text ) {
		return str_replace( array( '\\', '*', '_', '`' ), array( '\\\\', '\*', '\_', '\`' ), $text );
	}
}
