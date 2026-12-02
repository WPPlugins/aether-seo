<?php
/**
 * Module switches. A module is on when the site's settings turn it on.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Modules {

	/** @return array slug => [ label, description, outputs ] */
	public static function catalog() {
		return array(
			'head'      => array( __( 'Titles & meta', 'aether-seo' ), __( 'Title tags, meta descriptions, canonical URLs, robots meta, Open Graph and X (Twitter) cards.', 'aether-seo' ), true ),
			'schema'    => array( __( 'Schema', 'aether-seo' ), __( 'A connected JSON-LD graph: website, organization or person, page, article, author and breadcrumbs.', 'aether-seo' ), true ),
			'sitemaps'  => array( __( 'XML sitemaps', 'aether-seo' ), __( 'sitemap_index.xml with one sitemap per post type and taxonomy; noindexed content is left out.', 'aether-seo' ), true ),
			'llms'      => array( __( 'llms.txt', 'aether-seo' ), __( 'A /llms.txt file that points AI assistants at your most useful pages, built from published content.', 'aether-seo' ), false ),
			'robots'    => array( __( 'Robots & AI crawlers', 'aether-seo' ), __( 'Edit robots.txt and choose which AI crawlers may read the site.', 'aether-seo' ), false ),
			'redirects' => array( __( 'Redirects', 'aether-seo' ), __( '301, 302, 307 and 410 redirects, plus automatic redirects when a URL changes.', 'aether-seo' ), false ),
			'analysis'  => array( __( 'Content analysis', 'aether-seo' ), __( 'SEO and GEO (AI citability) scores with fixes in the editor.', 'aether-seo' ), false ),
			'speed'     => array( __( 'Speed', 'aether-seo' ), __( 'Google PageSpeed Insights tests with Core Web Vitals and what to fix first.', 'aether-seo' ), false ),
			'ai'        => array( __( 'AI assistant', 'aether-seo' ), __( 'Title, description and alt text suggestions and an AI answer preview, using your own OpenAI, Anthropic or xAI key.', 'aether-seo' ), false ),
			'blocks'     => array( __( 'SEO blocks', 'aether-seo' ), __( 'FAQ and How-to blocks with schema, and a table of contents block.', 'aether-seo' ), false ),
			'links'      => array( __( 'Link index', 'aether-seo' ), __( 'Every internal and outbound link, orphaned content and the most linked pages.', 'aether-seo' ), false ),
			'ai_traffic' => array( __( 'AI traffic', 'aether-seo' ), __( 'Which pages AI crawlers read and how many visitors AI answers send (counts only, no personal data).', 'aether-seo' ), false ),
			'markdown'   => array( __( 'Markdown copies', 'aether-seo' ), __( 'Each page as clean Markdown at its URL + .md, for AI agents and llms.txt.', 'aether-seo' ), false ),
			'indexnow'   => array( __( 'IndexNow', 'aether-seo' ), __( 'Tell Bing, Yandex and other IndexNow engines about changes the moment you publish.', 'aether-seo' ), false ),
		);
	}

	/**
	 * Is a module switched on for this site?
	 *
	 * @param string $slug Module.
	 * @return bool
	 */
	public static function on( $slug ) {
		$on =! empty( Options::get( 'modules.' . $slug ) );
		/**
		 * Filter whether a module runs on this site.
		 *
		 * @param bool   $on   Switched on.
		 * @param string $slug Module.
		 */
		return (bool) apply_filters( 'aether_seo_module', $on, $slug );
	}

	/**
	 * Modules that print into the page head stay quiet while another SEO plugin
	 * does the same job, unless the site chose to print anyway.
	 *
	 * @param string $slug Module.
	 * @return bool
	 */
	public static function outputs( $slug ) {
		if ( ! self::on( $slug ) ) {
			return false;
		}
		return ! Compat::other_seo() || ! empty( Options::get( 'force_output' ) );
	}
}
