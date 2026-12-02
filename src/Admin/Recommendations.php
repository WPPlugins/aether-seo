<?php
/**
 * Dashboard recommendations: every check of the site's setup, content, speed
 * and AI search readiness, each with why it matters and where to fix it, and
 * a health score weighted by how much each one matters.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Ai\Assistant;
use AetherSEO\Analysis\Scores;
use AetherSEO\Core\Compat;
use AetherSEO\Core\Install;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Core\Staging;
use AetherSEO\Robots\Robots;
use AetherSEO\Speed\PageSpeed;

defined( 'ABSPATH' ) || exit;

class Recommendations {

	/** Weight of each level in the health score. */
	const WEIGHT = array(
		'critical'  => 5,
		'important' => 3,
		'tip'       => 1,
	);

	/** @return array group => label */
	public static function groups() {
		return array(
			'setup'   => __( 'Setup', 'aether-seo' ),
			'content' => __( 'Content', 'aether-seo' ),
			'speed'   => __( 'Speed', 'aether-seo' ),
			'ai'      => __( 'AI search', 'aether-seo' ),
		);
	}

	/**
	 * Every check, those to do first (critical, then important, then tips).
	 *
	 * @param array $h Content health from Admin::health().
	 * @return array[] id, done, level, group, title, text, action, url.
	 */
	public static function all( array $h ) {
		$set   = admin_url( 'admin.php?page=aether-seo-settings&tab=' );
		$items = array();
		$add   = function ( $id, $done, $level, $group, $title, $text, $action = '', $url = '' ) use ( &$items ) {
			$items[] = compact( 'id', 'done', 'level', 'group', 'title', 'text', 'action', 'url' );
		};

		/* Setup */
		$add( 'visible', Staging::active() || '0' !== (string) get_option( 'blog_public' ), 'critical', 'setup', __( 'Let search engines index this site', 'aether-seo' ), __( '"Discourage search engines" is ticked under Settings → Reading, so every page asks search engines to stay away.', 'aether-seo' ), __( 'Open Reading settings', 'aether-seo' ), admin_url( 'options-reading.php' ) );
		$other = Compat::other_seo();
		$add(
			'other_seo',
			null === $other,
			'critical',
			'setup',
			/* translators: %s: plugin name. */
			null === $other ? __( 'Only one SEO plugin is active', 'aether-seo' ) : sprintf( __( 'Import from %s, then deactivate it', 'aether-seo' ), $other[0] ),
			__( 'Two SEO plugins print duplicate titles, meta tags and schema, so Aether SEO pauses its output until the other one is off.', 'aether-seo' ),
			__( 'Import settings', 'aether-seo' ),
			admin_url( 'admin.php?page=aether-seo-tools' )
		);
		$add( 'permalinks', '' !== (string) get_option( 'permalink_structure' ), 'critical', 'setup', __( 'Use readable URLs', 'aether-seo' ), __( 'Plain links (?p=123) tell search engines and people nothing about a page. Pick "Post name" under Settings → Permalinks.', 'aether-seo' ), __( 'Open Permalinks', 'aether-seo' ), admin_url( 'options-permalink.php' ) );
		$add( 'sitemaps', Modules::on( 'sitemaps' ), 'important', 'setup', __( 'Switch on XML sitemaps', 'aether-seo' ), __( 'Sitemaps help Google and Bing find new and changed pages quickly.', 'aether-seo' ), __( 'Modules', 'aether-seo' ), $set . 'general' );
		$add( 'entity', Scores::entity_ready(), 'important', 'setup', __( 'Say who publishes the site', 'aether-seo' ), __( 'The organization or person behind the site goes into the schema on every page: search and AI engines use it to trust and attribute your content.', 'aether-seo' ), __( 'Fill in Schema', 'aether-seo' ), $set . 'schema' );
		$schema = (array) Options::get( 'schema', array() );
		if ( 'person' !== ( isset( $schema['entity'] ) ? $schema['entity'] : '' ) ) {
			$add( 'logo', ! empty( $schema['logo'] ) || '' !== trim( (string) ( isset( $schema['logo_url'] ) ? $schema['logo_url'] : '' ) ) || (int) get_theme_mod( 'custom_logo' ), 'important', 'setup', __( 'Add your logo', 'aether-seo' ), __( 'Google shows the organization logo in search results and knowledge panels. A square image of 112 pixels or more works best.', 'aether-seo' ), __( 'Add a logo', 'aether-seo' ), $set . 'schema' );
		}
		$add( 'google', '' !== trim( (string) Options::get( 'verify.google', '' ) ), 'important', 'setup', __( 'Verify the site with Google Search Console', 'aether-seo' ), __( 'Search Console shows the searches you appear for, indexing problems and manual actions. Skip this if you verified it another way (DNS, a Google Analytics tag).', 'aether-seo' ), __( 'Add the code', 'aether-seo' ), $set . 'general' );
		$add( 'bing', '' !== trim( (string) Options::get( 'verify.bing', '' ) ), 'tip', 'setup', __( 'Verify the site with Bing Webmaster Tools', 'aether-seo' ), __( 'Bing\'s index also feeds ChatGPT search, Copilot and DuckDuckGo. Bing can import a verified Search Console site in one click.', 'aether-seo' ), __( 'Add the code', 'aether-seo' ), $set . 'general' );
		$add( 'share_image', null !== \AetherSEO\Core\Context::default_image(), 'important', 'setup', __( 'Add a default share image', 'aether-seo' ), __( 'Pages without a featured image are shared on Facebook, LinkedIn, Slack and iMessage with no picture, which gets far fewer clicks.', 'aether-seo' ), __( 'Choose an image', 'aether-seo' ), $set . 'social' );
		$add( 'profiles', '' !== trim( (string) ( isset( $schema['same_as'] ) ? $schema['same_as'] : '' ) ), 'tip', 'setup', __( 'Link your social profiles', 'aether-seo' ), __( 'Profiles listed as sameAs tie your social accounts to the site, which helps knowledge panels and AI answers recognize you.', 'aether-seo' ), __( 'Add profiles', 'aether-seo' ), $set . 'schema' );
		$tagline = trim( (string) get_bloginfo( 'description' ) );
		$add( 'tagline', '' !== $tagline && 'Just another WordPress site' !== $tagline, 'tip', 'setup', __( 'Write a tagline', 'aether-seo' ), __( 'The tagline is the home page description by default, and the summary in llms.txt.', 'aether-seo' ), __( 'Open General settings', 'aether-seo' ), admin_url( 'options-general.php' ) );

		/* Content */
		if ( $h['published'] ) {
			$add(
				'descriptions',
				0 === $h['no_desc'],
				$h['no_desc'] * 4 > $h['published'] ? 'important' : 'tip',
				'content',
				/* translators: %d: pages. */
				$h['no_desc'] ? sprintf( _n( '%d page has no meta description', '%d pages have no meta description', $h['no_desc'], 'aether-seo' ), $h['no_desc'] ) : __( 'Every page has a meta description', 'aether-seo' ),
				__( 'Without one, search engines and AI answers pick a sentence from the page, often not the best one.', 'aether-seo' ),
				__( 'Open the bulk editor', 'aether-seo' ),
				admin_url( 'admin.php?page=aether-seo-bulk' )
			);
			if ( Modules::on( 'analysis' ) ) {
				$add(
					'unscored',
					0 === $h['unscored'],
					'tip',
					'content',
					/* translators: %d: pages. */
					$h['unscored'] ? sprintf( _n( 'Score %d older page', 'Score %d older pages', $h['unscored'], 'aether-seo' ), $h['unscored'] ) : __( 'Every page has a score', 'aether-seo' ),
					__( 'Pages saved before Aether SEO was active have no SEO or GEO score yet, so they are missing from these numbers.', 'aether-seo' ),
					__( 'Score them', 'aether-seo' ),
					'#aether-score'
				);
				$low = max( $h['low_seo'], $h['low_geo'] );
				$add(
					'low_scores',
					0 === $low,
					'important',
					'content',
					/* translators: %d: pages. */
					$low ? sprintf( _n( 'Improve %d page that scores under 50', 'Improve %d pages that score under 50', $low, 'aether-seo' ), $low ) : __( 'No page scores under 50', 'aether-seo' ),
					__( 'The editor box lists what each page is missing, worst first. Start with the pages that bring visitors.', 'aether-seo' ),
					__( 'See the lowest', 'aether-seo' ),
					admin_url( 'edit.php?orderby=aether_seo&order=asc' )
				);
				$add(
					'focus',
					0 === $h['no_focus'],
					'tip',
					'content',
					/* translators: %d: pages. */
					$h['no_focus'] ? sprintf( _n( 'Set a focus keyphrase on %d page', 'Set a focus keyphrase on %d pages', $h['no_focus'], 'aether-seo' ), $h['no_focus'] ) : __( 'Every page has a focus keyphrase', 'aether-seo' ),
					__( 'The keyphrase is what the analysis checks the title, description and headings against.', 'aether-seo' ),
					__( 'Open the bulk editor', 'aether-seo' ),
					admin_url( 'admin.php?page=aether-seo-bulk' )
				);
			}
		}
		if ( Modules::on( 'redirects' ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, dashboard.
			$broken = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_seen >= %s', Install::table( '404' ), gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
			$add(
				'404s',
				0 === $broken,
				$broken >= 10 ? 'important' : 'tip',
				'content',
				/* translators: %d: URLs. */
				$broken ? sprintf( _n( 'Redirect %d broken URL visitors hit', 'Redirect %d broken URLs visitors hit', $broken, 'aether-seo' ), $broken ) : __( 'No broken URLs this month', 'aether-seo' ),
				__( 'Visitors and crawlers reached these addresses in the last 30 days and found nothing. A redirect sends them, and the links pointing there, to the right page.', 'aether-seo' ),
				__( 'Review the 404 log', 'aether-seo' ),
				admin_url( 'admin.php?page=aether-seo-404' )
			);
		}

		/* Speed */
		if ( Modules::on( 'speed' ) ) {
			$speed  = PageSpeed::last( 0 );
			$mobile = isset( $speed['mobile']['score'] ) ? (int) $speed['mobile']['score'] : null;
			if ( null === $mobile ) {
				$add( 'speed_test', false, 'important', 'speed', __( 'Run a speed test of the home page', 'aether-seo' ), __( 'Google ranks mobile pages partly on Core Web Vitals. A test shows the score and what to fix first.', 'aether-seo' ), __( 'Test now', 'aether-seo' ), admin_url( 'admin.php?page=aether-seo-speed' ) );
			} else {
				$add(
					'speed_mobile',
					$mobile >= 90,
					$mobile < 50 ? 'critical' : 'important',
					'speed',
					/* translators: %d: score. */
					sprintf( __( 'Mobile speed score: %d', 'aether-seo' ), $mobile ),
					$mobile >= 90 ? __( 'The home page loads fast on phones.', 'aether-seo' ) : __( 'Most searches happen on phones. The speed report lists what slows the page most, and which fixes Aether SEO can switch on.', 'aether-seo' ),
					__( 'Open the speed report', 'aether-seo' ),
					admin_url( 'admin.php?page=aether-seo-speed' )
				);
			}
			$add( 'speed_key', '' !== PageSpeed::key(), 'tip', 'speed', __( 'Add a free PageSpeed Insights API key', 'aether-seo' ), __( 'Tests without a key share Google\'s small quota, which is usually used up.', 'aether-seo' ), __( 'Add a key', 'aether-seo' ), $set . 'speed' );
		}

		/* AI search */
		$bots    = (array) Options::get( 'robots.bots', array() );
		$blocked = array();
		foreach ( Robots::bots() as $agent => $info ) {
			if ( 'search' === $info[1] && ! empty( $bots[ $agent ] ) ) {
				$blocked[] = $agent;
			}
		}
		$add(
			'ai_crawlers',
			! $blocked,
			'important',
			'ai',
			$blocked ? __( 'Let AI search crawlers in', 'aether-seo' ) : __( 'AI search crawlers can read the site', 'aether-seo' ),
			/* translators: %s: crawler names. */
			$blocked ? sprintf( __( 'robots.txt blocks %s, which keeps the site out of those AI answers. Blocking training crawlers alone is enough to keep content out of AI training.', 'aether-seo' ), implode( ', ', $blocked ) ) : __( 'ChatGPT, Claude and Perplexity can fetch and cite your pages.', 'aether-seo' ),
			__( 'Open robots.txt settings', 'aether-seo' ),
			$set . 'robots'
		);
		if ( Modules::on( 'llms' ) ) {
			$add( 'llms_summary', '' !== trim( (string) Options::get( 'llms.summary', '' ) ), 'tip', 'ai', __( 'Describe the site for AI assistants', 'aether-seo' ), __( 'A sentence or two at the top of llms.txt on what the site is and who it serves, in your own words rather than the tagline.', 'aether-seo' ), __( 'Write a summary', 'aether-seo' ), $set . 'llms' );
		}
		$add( 'indexnow', Modules::on( 'indexnow' ), 'tip', 'ai', __( 'Switch on IndexNow', 'aether-seo' ), __( 'Bing, Yandex and the AI search engines built on them hear about new and changed pages within minutes instead of days.', 'aether-seo' ), __( 'Switch it on', 'aether-seo' ), $set . 'indexing' );
		if ( Modules::on( 'ai' ) ) {
			$add( 'ai_provider', Assistant::ready(), 'tip', 'ai', __( 'Connect an AI provider', 'aether-seo' ), __( 'With your own API key, the editor box writes titles, descriptions and alt text for you.', 'aether-seo' ), __( 'Add a key', 'aether-seo' ), $set . 'ai' );
		}

		/**
		 * Filter the dashboard recommendations (the premium build adds its own checks).
		 *
		 * @param array[] $items id, done, level, group, title, text, action, url.
		 * @param array   $h     Content health.
		 */
		$items = (array) apply_filters( 'aether_seo_recommendations', $items, $h );
		$order = array_flip( array_keys( self::WEIGHT ) );
		usort(
			$items,
			function ( $a, $b ) use ( $order ) {
				return ( (int) $a['done'] - (int) $b['done'] ) ?: ( $order[ $a['level'] ] - $order[ $b['level'] ] );
			}
		);
		foreach ( $items as &$item ) {
			$item['done'] = (bool) $item['done'];
		}
		unset( $item );
		return $items;
	}

	/**
	 * Health score: the weighted share of checks that pass.
	 *
	 * @param array[] $items Recommendations.
	 * @return int 0–100.
	 */
	public static function score( array $items ) {
		$total = 0;
		$done  = 0;
		foreach ( $items as $item ) {
			$weight = isset( self::WEIGHT[ $item['level'] ] ) ? self::WEIGHT[ $item['level'] ] : 1;
			$total += $weight;
			$done  += $item['done'] ? $weight : 0;
		}
		return $total ? (int) round( 100 * $done / $total ) : 100;
	}
}
