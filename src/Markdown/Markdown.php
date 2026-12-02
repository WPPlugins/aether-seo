<?php
/**
 * Markdown copies for AI agents: every published, indexable page is also
 * served as clean Markdown at its URL plus .md (/about/ → /about.md), as
 * llmstxt.org suggests, linked from the page head and from llms.txt.
 * Agents that ask for text/markdown in their Accept header can get it at
 * the normal URL too (off by default: some CDN setups cache by URL only).
 * Markdown copies are noindex and point to the HTML page as canonical.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Markdown;

use AetherSEO\Core\Context;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Core\Router;
use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Markdown {

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ), 1 );
		add_action( 'aether_seo_settings_llms', array( __CLASS__, 'settings' ), 5, 2 );
		add_filter( 'aether_seo_sanitize_settings', array( __CLASS__, 'sanitize' ), 10, 3 );
	}

	/**
	 * @param array $s       llms settings.
	 * @param bool  $shared Values for more than one site.
	 */
	public static function settings( $s, $shared ) {
		$m = (array) Options::get( 'markdown', array() );
		\AetherSEO\Admin\Settings::row( __( 'Markdown copies', 'aether-seo' ), \AetherSEO\Admin\Settings::checkbox( 's[modules][markdown]', Modules::on( 'markdown' ), __( 'Serve every page as Markdown at its URL + .md (for AI agents; noindex, canonical to the page)', 'aether-seo' ) ) . '<input type="hidden" name="s[markdown_shown]" value="1" />' );
		\AetherSEO\Admin\Settings::row( '', \AetherSEO\Admin\Settings::checkbox( 's[markdown][llms]', ! isset( $m['llms'] ) || ! empty( $m['llms'] ), __( 'Link the Markdown copies from llms.txt (as llmstxt.org suggests)', 'aether-seo' ) ) );
		\AetherSEO\Admin\Settings::row( '', \AetherSEO\Admin\Settings::checkbox( 's[markdown][negotiate]', ! empty( $m['negotiate'] ), __( 'Also answer agents that ask for text/markdown at the normal URL (only if your CDN or page cache varies by the Accept header)', 'aether-seo' ) ) );
	}

	/**
	 * @param array  $out Sanitized values.
	 * @param string $tab Tab.
	 * @param array  $in  Posted.
	 * @return array
	 */
	public static function sanitize( $out, $tab, $in ) {
		if ( 'llms' !== $tab || ! isset( $in['markdown_shown'] ) ) {
			return $out;
		}
		$m               = isset( $in['markdown'] ) && is_array( $in['markdown'] ) ? $in['markdown'] : array();
		$out['modules']  = array( 'markdown' => empty( $in['modules']['markdown'] ) ? 0 : 1 );
		$out['markdown'] = array(
			'llms'      => empty( $m['llms'] ) ? 0 : 1,
			'negotiate' => empty( $m['negotiate'] ) ? 0 : 1,
		);
		return $out;
	}

	public static function init() {
		if ( ! Modules::on( 'markdown' ) ) {
			return;
		}
		Router::add( '#^(.+)\.md$#', array( __CLASS__, 'serve_path' ) );
		add_action( 'template_redirect', array( __CLASS__, 'negotiate' ), 1 );
		add_filter( 'aether_seo_head', array( __CLASS__, 'head' ), 20, 2 );
		if ( Options::get( 'markdown.llms', 1 ) ) {
			add_filter( 'aether_seo_llms_link', array( __CLASS__, 'llms_link' ), 10, 2 );
		}
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return string The page's .md URL.
	 */
	public static function url( $post ) {
		$link = get_permalink( $post );
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return Router::url( 'index.md' );
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			return Router::url( $post->ID . '.md' ); // Plain permalinks: no path to add .md to.
		}
		$path = (string) wp_parse_url( $link, PHP_URL_PATH );
		$base = substr( $link, 0, strlen( $link ) - strlen( $path ) );
		return $base . '/' . trim( $path, '/' ) . '.md';
	}

	/**
	 * A page that may be served as Markdown.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public static function servable( $post ) {
		return $post instanceof \WP_Post && 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type ) && 'attachment' !== $post->post_type && ! Context::post_noindex( $post );
	}

	/**
	 * /path.md
	 *
	 * @param array $m Matches: 1 path.
	 * @return bool|void
	 */
	public static function serve_path( $m ) {
		$path = trim( $m[1], '/' );
		if ( 'index' === $path && (int) get_option( 'page_on_front' ) ) {
			$id = (int) get_option( 'page_on_front' );
		} elseif ( ! get_option( 'permalink_structure' ) && ctype_digit( $path ) ) {
			$id = (int) $path;
		} else {
			$id = (int) url_to_postid( home_url( '/' . $path . '/' ) );
		}
		$post = $id ? get_post( $id ) : null;
		if ( ! self::servable( $post ) || ! get_option( 'blog_public' ) ) {
			return false;
		}
		self::send( $post );
	}

	/** Serve Markdown at the normal URL when the client asks for it (opt-in). */
	public static function negotiate() {
		if ( ! Options::get( 'markdown.negotiate', 0 ) || ! is_singular() ) {
			return;
		}
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ) : '';
		$md     = strpos( $accept, 'text/markdown' );
		$html   = strpos( $accept, 'text/html' );
		if ( false === $md || ( false !== $html && $html < $md ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! self::servable( $post ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page cache convention: caches must not hand this copy to browsers.
		}
		self::send( $post );
		if ( apply_filters( 'aether_seo_exit', true ) ) {
			exit;
		}
	}

	/**
	 * @param \WP_Post $post Post.
	 */
	private static function send( $post ) {
		$canonical = Text::shortcodes( get_post_meta( $post->ID, '_aether_canonical', true ) );
		$canonical = '' !== $canonical ? $canonical : get_permalink( $post );
		nocache_headers();
		Router::send(
			self::build( $post ),
			'text/markdown',
			array(
				'X-Robots-Tag' => 'noindex',
				'Link'         => '<' . esc_url_raw( $canonical ) . '>; rel="canonical"',
				'Vary'         => 'Accept',
			)
		);
	}

	/**
	 * The Markdown copy of a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function build( $post ) {
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the_content filters read the global post.
		setup_postdata( $post );
		/** This filter is documented in src/Analysis/Scores.php (themes and builders that keep a page's copy outside post_content). */
		$raw  = (string) apply_filters( 'aether_seo_analysis_content', $post->post_content, $post );
		$html = (string) apply_filters( 'the_content', $raw ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter: the page as visitors see it.
		wp_reset_postdata();
		$ctx    = Context::post( $post );
		$author = get_userdata( (int) $post->post_author );
		$out    = '# ' . Text::plain( get_the_title( $post ) ) . "\n\n";
		if ( '' !== $ctx['desc'] ) {
			$out .= '> ' . Text::plain( $ctx['desc'] ) . "\n\n";
		}
		$out .= '- URL: ' . get_permalink( $post ) . "\n";
		/* translators: %s: date. */
		$out .= '- ' . sprintf( __( 'Last updated: %s', 'aether-seo' ), get_the_modified_date( 'm-d-Y', $post ) ) . "\n";
		if ( $author && 'post' === $post->post_type ) {
			/* translators: %s: author name. */
			$out .= '- ' . sprintf( __( 'Author: %s', 'aether-seo' ), $author->display_name ) . "\n";
		}
		$out .= '- ' . sprintf( 'Site: [%s](%s)', Text::plain( get_bloginfo( 'name' ) ), home_url( '/' ) ) . "\n\n---\n\n";
		$out .= Converter::convert( $html );
		/**
		 * Filter a page's Markdown copy.
		 *
		 * @param string   $out  Markdown.
		 * @param \WP_Post $post Post.
		 */
		return rtrim( (string) apply_filters( 'aether_seo_markdown', $out, $post ) ) . "\n";
	}

	/**
	 * @param string[] $lines Head lines.
	 * @param array    $ctx   Resolved values.
	 * @return string[]
	 */
	public static function head( $lines, $ctx ) {
		if ( 'singular' === $ctx['type'] && self::servable( $ctx['post'] ) ) {
			$lines[] = '<link rel="alternate" type="text/markdown" href="' . esc_url( self::url( $ctx['post'] ) ) . '" />';
		}
		return $lines;
	}

	/**
	 * @param string   $url  Permalink.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function llms_link( $url, $post ) {
		return self::servable( $post ) ? self::url( $post ) : $url;
	}
}
