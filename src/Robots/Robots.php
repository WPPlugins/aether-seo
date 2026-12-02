<?php
/**
 * robots.txt: custom rules, AI crawler choices and the sitemap line, through
 * WordPress's virtual robots.txt. Crawlers only read robots.txt at the root
 * of a host, so on a subdirectory network the main site's file is the one
 * that counts (premium can list every site's sitemap there).
 *
 * @package AetherSEO
 */

namespace AetherSEO\Robots;

use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Sitemaps\Sitemaps;

defined( 'ABSPATH' ) || exit;

class Robots {

	public static function register() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter' ), 99, 2 );
	}

	/**
	 * Known AI crawlers. "training" ones collect data for model training;
	 * "search" ones fetch pages to answer and cite in AI search.
	 *
	 * @return array user agent => [ company, purpose ]
	 */
	public static function bots() {
		return array(
			'GPTBot'             => array( 'OpenAI', 'training' ),
			'OAI-SearchBot'      => array( 'OpenAI (ChatGPT search)', 'search' ),
			'ChatGPT-User'       => array( 'OpenAI (ChatGPT browsing)', 'search' ),
			'ClaudeBot'          => array( 'Anthropic', 'training' ),
			'Claude-SearchBot'   => array( 'Anthropic (Claude search)', 'search' ),
			'Claude-User'        => array( 'Anthropic (Claude browsing)', 'search' ),
			'PerplexityBot'      => array( 'Perplexity', 'search' ),
			'Perplexity-User'    => array( 'Perplexity (browsing)', 'search' ),
			'Google-Extended'    => array( 'Google (Gemini training)', 'training' ),
			'Applebot-Extended'  => array( 'Apple (AI training)', 'training' ),
			'Meta-ExternalAgent' => array( 'Meta', 'training' ),
			'Amazonbot'          => array( 'Amazon', 'search' ),
			'Bytespider'         => array( 'ByteDance', 'training' ),
			'CCBot'              => array( 'Common Crawl', 'training' ),
			'cohere-ai'          => array( 'Cohere', 'training' ),
		);
	}

	/**
	 * @param string $output WordPress's robots.txt.
	 * @param bool   $public Site visible to search engines.
	 * @return string
	 */
	public static function filter( $output, $public ) {
		if ( ! Modules::on( 'robots' ) ) {
			return $output;
		}
		return self::build( (string) $output, (bool) $public );
	}

	/**
	 * @param string $core   WordPress's robots.txt.
	 * @param bool   $public Site visible to search engines.
	 * @return string
	 */
	public static function build( $core, $public ) {
		$set    = Options::get( 'robots' );
		$custom = trim( str_replace( "\r", '', (string) $set['custom'] ) );
		if ( ! $public ) {
			return $core; // "Discourage search engines" keeps WordPress's Disallow: /.
		}
		$out = '' !== $custom ? $custom . "\n" : self::strip_sitemaps( $core );

		$blocked = array();
		foreach ( (array) $set['bots'] as $agent => $block ) {
			if ( $block && isset( self::bots()[ $agent ] ) ) {
				$blocked[] = $agent;
			}
		}
		if ( $blocked ) {
			$out .= "\n# " . __( 'AI crawlers blocked in Aether SEO', 'aether-seo' ) . "\n";
			foreach ( $blocked as $agent ) {
				$out .= 'User-agent: ' . $agent . "\nDisallow: /\n\n";
			}
		}

		$sitemaps = array();
		if ( ! empty( $set['sitemap'] ) ) {
			if ( Modules::outputs( 'sitemaps' ) ) {
				$sitemaps[] = Sitemaps::index_url();
			} elseif ( function_exists( 'wp_sitemaps_get_server' ) && wp_sitemaps_get_server()->sitemaps_enabled() ) {
				$sitemaps[] = wp_sitemaps_get_server()->index->get_index_url();
			}
		}
		/**
		 * Filter the Sitemap: lines.
		 *
		 * @param string[] $sitemaps URLs.
		 * @param bool     $listed   The Sitemap line setting is on.
		 */
		$sitemaps = array_unique( (array) apply_filters( 'aether_seo_robots_sitemaps', $sitemaps, ! empty( $set['sitemap'] ) ) );
		if ( $sitemaps ) {
			$out = rtrim( $out ) . "\n\n";
			foreach ( $sitemaps as $url ) {
				$out .= 'Sitemap: ' . esc_url_raw( $url ) . "\n";
			}
		}
		return rtrim( $out ) . "\n";
	}

	/**
	 * WordPress adds its own Sitemap: line; ours replaces it.
	 *
	 * @param string $text robots.txt.
	 * @return string
	 */
	private static function strip_sitemaps( $text ) {
		return preg_replace( '/^Sitemap:.*$\n?/mi', '', $text );
	}

	/** @return bool A physical robots.txt file hides the virtual one. */
	public static function physical_file() {
		return file_exists( ABSPATH . 'robots.txt' );
	}
}
