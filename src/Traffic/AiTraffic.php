<?php
/**
 * AI traffic: which pages AI crawlers (GPTBot, ClaudeBot, PerplexityBot,
 * OAI-SearchBot…) fetch, and how many visitors arrive from AI answers
 * (ChatGPT, Perplexity, Claude, Gemini, Copilot…). Counts only: one row per
 * day, source and page; no IP addresses, cookies or visitor profiles are
 * stored. Visits from AI answers are counted by a tiny script (so they show
 * up behind page caches), or on the server when the script is switched off.
 * Rows older than 90 days are removed daily.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Traffic;

use AetherSEO\Core\Install;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Core\Router;

defined( 'ABSPATH' ) || exit;

class AiTraffic {

	const PRUNE = 'aether_seo_traffic_prune';
	const DAYS  = 90;

	public static function register() {
		add_filter( 'do_parse_request', array( __CLASS__, 'crawler' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'referral_server' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'beacon' ), 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::PRUNE, array( __CLASS__, 'prune' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 15 );
		add_action( 'admin_post_aether_seo_traffic', array( __CLASS__, 'save' ) );
	}

	/**
	 * AI crawlers by user agent token, plus the two big search crawlers for comparison.
	 *
	 * @return array token => [ name, kind (ai-search|ai-training|ai-agent|search) ]
	 */
	public static function crawlers() {
		return (array) apply_filters(
			'aether_seo_ai_crawlers',
			array(
				'OAI-SearchBot'        => array( 'ChatGPT search', 'ai-search' ),
				'ChatGPT-User'         => array( 'ChatGPT (user request)', 'ai-agent' ),
				'GPTBot'               => array( 'OpenAI GPTBot', 'ai-training' ),
				'Claude-SearchBot'     => array( 'Claude search', 'ai-search' ),
				'Claude-User'          => array( 'Claude (user request)', 'ai-agent' ),
				'ClaudeBot'            => array( 'Anthropic ClaudeBot', 'ai-training' ),
				'Perplexity-User'      => array( 'Perplexity (user request)', 'ai-agent' ),
				'PerplexityBot'        => array( 'Perplexity', 'ai-search' ),
				'Meta-ExternalFetcher' => array( 'Meta AI (user request)', 'ai-agent' ),
				'Meta-ExternalAgent'   => array( 'Meta AI', 'ai-training' ),
				'MistralAI-User'       => array( 'Mistral Le Chat', 'ai-agent' ),
				'DuckAssistBot'        => array( 'DuckDuckGo Assist', 'ai-search' ),
				'Amazonbot'            => array( 'Amazon', 'ai-search' ),
				'Bytespider'           => array( 'ByteDance', 'ai-training' ),
				'CCBot'                => array( 'Common Crawl', 'ai-training' ),
				'Applebot'             => array( 'Apple (Siri, Spotlight, Apple Intelligence)', 'search' ),
				'bingbot'              => array( 'Bing (feeds ChatGPT search and Copilot)', 'search' ),
				'Googlebot'            => array( 'Google (Search and AI Overviews)', 'search' ),
			)
		);
	}

	/** @return array host or utm_source fragment => label */
	public static function sources() {
		return (array) apply_filters(
			'aether_seo_ai_sources',
			array(
				'chatgpt.com'           => 'ChatGPT',
				'chat.openai.com'       => 'ChatGPT',
				'perplexity.ai'         => 'Perplexity',
				'claude.ai'             => 'Claude',
				'gemini.google.com'     => 'Gemini',
				'bard.google.com'       => 'Gemini',
				'copilot.microsoft.com' => 'Copilot',
				'copilot.com'           => 'Copilot',
				'chat.deepseek.com'     => 'DeepSeek',
				'meta.ai'               => 'Meta AI',
				'grok.com'              => 'Grok',
				'chat.mistral.ai'       => 'Mistral',
				'you.com'               => 'You.com',
				'phind.com'             => 'Phind',
			)
		);
	}

	/**
	 * Which AI answer engine a referrer or utm_source points to.
	 *
	 * @param string $referrer Referrer URL or host.
	 * @param string $utm      utm_source value.
	 * @return string Label, or ''.
	 */
	public static function source( $referrer, $utm = '' ) {
		$host = strtolower( (string) ( false !== strpos( $referrer, '/' ) ? wp_parse_url( $referrer, PHP_URL_HOST ) : $referrer ) );
		$host = preg_replace( '/^www\./', '', $host );
		$utm  = strtolower( trim( (string) $utm ) );
		foreach ( self::sources() as $match => $label ) {
			if ( '' !== $host && ( $host === $match || substr( $host, -strlen( '.' . $match ) ) === '.' . $match ) ) {
				return $label;
			}
		}
		// ChatGPT and others tag their links, e.g. ?utm_source=chatgpt.com (referrers are often stripped).
		$tags = array(
			'chatgpt'    => 'ChatGPT',
			'openai'     => 'ChatGPT',
			'perplexity' => 'Perplexity',
			'claude'     => 'Claude',
			'gemini'     => 'Gemini',
			'copilot'    => 'Copilot',
			'deepseek'   => 'DeepSeek',
			'grok'       => 'Grok',
			'mistral'    => 'Mistral',
		);
		foreach ( $tags as $prefix => $label ) {
			if ( '' !== $utm && 0 === strpos( $utm, $prefix ) ) {
				return $label;
			}
		}
		return '';
	}

	/**
	 * @param string $agent User agent.
	 * @return string Crawler token, or ''.
	 */
	public static function crawler_of( $agent ) {
		if ( '' === $agent ) {
			return '';
		}
		foreach ( array_keys( self::crawlers() ) as $token ) {
			if ( false !== stripos( $agent, $token ) ) {
				return $token;
			}
		}
		return '';
	}

	/**
	 * Count a crawler fetch (front-end requests, virtual files included).
	 *
	 * @param bool $parse Passed through.
	 * @return bool
	 */
	public static function crawler( $parse ) {
		if ( ! Modules::on( 'ai_traffic' ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $parse;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$bot   = self::crawler_of( $agent );
		if ( '' !== $bot ) {
			$path = Router::path();
			if ( null !== $path ) {
				self::count( 'bots', 'bot', $bot, '/' . $path );
			}
		}
		return $parse;
	}

	/**
	 * @param string $table bots|refs.
	 * @param string $col   bot|source.
	 * @param string $value Bot or source.
	 * @param string $path  Path.
	 */
	public static function count( $table, $col, $value, $path ) {
		global $wpdb;
		$path = substr( '/' . ltrim( (string) $path, '/' ), 0, 255 );
		$col  = 'bot' === $col ? 'bot' : 'source';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, one upsert per counted request.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, %i, path, path_hash, hits) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', Install::table( $table ), $col, current_time( 'Y-m-d' ), substr( $value, 0, 40 ), $path, md5( strtolower( $path ) ) ) );
	}

	/** @return bool Visits from AI answers are counted by the script. */
	public static function beacon_on() {
		return (bool) Options::get( 'ai_traffic.beacon', 1 );
	}

	/** Count a visit from an AI answer on the server (when the script is off). */
	public static function referral_server() {
		if ( ! Modules::on( 'ai_traffic' ) || self::beacon_on() || is_admin() || is_404() || is_feed() ) {
			return;
		}
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$utm = isset( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only count.
		$src = self::source( $ref, $utm );
		$path = Router::path();
		if ( '' !== $src && null !== $path ) {
			self::count( 'refs', 'source', $src, '/' . $path );
		}
	}

	/** The counting script: 0.4 KB, runs only when the visitor came from an AI answer. */
	public static function beacon() {
		if ( ! Modules::on( 'ai_traffic' ) || ! self::beacon_on() || is_admin() || is_404() || ! function_exists( 'wp_print_inline_script_tag' ) ) {
			return;
		}
		$hosts = implode( '|', array_map( 'preg_quote', array_keys( self::sources() ) ) );
		$js    = '(function(){try{var r=document.referrer,h="";try{h=r?new URL(r).hostname:""}catch(e){}var u=(new URLSearchParams(location.search).get("utm_source")||"");var m=/(' . str_replace( '/', '\/', $hosts ) . ')$/i;if(!m.test(h)&&!/^(chatgpt|perplexity|claude|gemini|copilot|deepseek|grok|mistral)/i.test(u))return;var d=JSON.stringify({ref:h,utm:u,path:location.pathname}),e=' . wp_json_encode( rest_url( 'aether-seo/v1/ai-visit' ) ) . ';if(navigator.sendBeacon){navigator.sendBeacon(e,new Blob([d],{type:"text/plain"}))}else{fetch(e,{method:"POST",body:d,keepalive:true})}}catch(e){}})();';
		wp_print_inline_script_tag( $js, array( 'id' => 'aether-seo-ai-visit' ) );
	}

	public static function routes() {
		register_rest_route(
			\AetherSEO\Rest\Controller::NS,
			'/ai-visit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'visit' ),
				'permission_callback' => '__return_true', // Public by design: anonymous visitors report their own visit. Counted once per page an hour.
			)
		);
	}

	/**
	 * @param \WP_REST_Request $req Request (raw JSON body: ref, utm, path).
	 * @return \WP_REST_Response
	 */
	public static function visit( $req ) {
		$data = json_decode( (string) $req->get_body(), true );
		if ( ! Modules::on( 'ai_traffic' ) || ! is_array( $data ) ) {
			return new \WP_REST_Response( null, 204 );
		}
		$src  = self::source( isset( $data['ref'] ) ? sanitize_text_field( (string) $data['ref'] ) : '', isset( $data['utm'] ) ? sanitize_text_field( (string) $data['utm'] ) : '' );
		$path = isset( $data['path'] ) ? (string) wp_parse_url( esc_url_raw( home_url( (string) $data['path'] ) ), PHP_URL_PATH ) : '';
		if ( '' === $src || '' === $path ) {
			return new \WP_REST_Response( null, 204 );
		}
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = '/' . ltrim( substr( $path, strlen( rtrim( $home, '/' ) ) ), '/' );
		// One count per visitor, source and page an hour; the address is hashed and never stored.
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$lock = 'aether_v_' . md5( wp_salt( 'nonce' ) . $ip . '|' . $src . '|' . $path );
		if ( ! get_transient( $lock ) ) {
			set_transient( $lock, 1, HOUR_IN_SECONDS );
			self::count( 'refs', 'source', $src, $path );
		}
		return new \WP_REST_Response( null, 204 );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::PRUNE ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::PRUNE );
		}
	}

	public static function prune() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d', time() - self::DAYS * DAY_IN_SECONDS );
		foreach ( array( 'bots', 'refs' ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', Install::table( $table ), $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		}
	}

	/**
	 * Totals for a period.
	 *
	 * @param string $table bots|refs.
	 * @param string $by    bot|source|path.
	 * @param int    $days  Days back.
	 * @param int    $limit Rows.
	 * @param string $where Optional bot/source to filter on.
	 * @return array[] key, hits, pages.
	 */
	public static function totals( $table, $by, $days, $limit = 50, $where = '' ) {
		global $wpdb;
		$col  = 'path' === $by ? 'path' : ( 'bots' === $table ? 'bot' : 'source' );
		$key  = 'bots' === $table ? 'bot' : 'source';
		$from = gmdate( 'Y-m-d', time() - (int) $days * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table, admin reports.
		if ( '' !== $where ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS k, SUM(hits) AS hits, COUNT(DISTINCT path_hash) AS pages, MAX(day) AS last FROM %i WHERE day >= %s AND %i = %s GROUP BY %i ORDER BY hits DESC LIMIT %d', $col, Install::table( $table ), $from, $key, $where, $col, (int) $limit ), ARRAY_A );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS k, SUM(hits) AS hits, COUNT(DISTINCT path_hash) AS pages, MAX(day) AS last FROM %i WHERE day >= %s GROUP BY %i ORDER BY hits DESC LIMIT %d', $col, Install::table( $table ), $from, $col, (int) $limit ), ARRAY_A );
		// phpcs:enable
	}

	/**
	 * @param string $table bots|refs.
	 * @param int    $days  Days back.
	 * @param bool   $ai    Bots: AI crawlers only (not Google, Bing, Apple).
	 * @return int Hits.
	 */
	public static function sum( $table, $days, $ai = true ) {
		$total = 0;
		$kinds = self::crawlers();
		foreach ( self::totals( $table, 'key', $days, 100 ) as $row ) {
			if ( 'bots' === $table && $ai && isset( $kinds[ $row['k'] ] ) && 'search' === $kinds[ $row['k'] ][1] ) {
				continue;
			}
			$total += (int) $row['hits'];
		}
		return $total;
	}

	/**
	 * Hits per day, oldest first, with empty days as 0 (for sparklines).
	 *
	 * @param string $table bots|refs.
	 * @param int    $days  Days back.
	 * @return int[] Y-m-d => hits.
	 */
	public static function daily( $table, $days ) {
		global $wpdb;
		$key  = 'bots' === $table ? 'bot' : 'source';
		$from = gmdate( 'Y-m-d', time() - ( (int) $days - 1 ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, dashboard.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT day, %i AS k, SUM(hits) AS hits FROM %i WHERE day >= %s GROUP BY day, %i', $key, Install::table( $table ), $from, $key ), ARRAY_A );
		$kinds = self::crawlers();
		$out   = array();
		for ( $i = (int) $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( $rows as $row ) {
			// Like sum(): bots counts AI crawlers, not the classic search engines.
			if ( 'bots' === $table && isset( $kinds[ $row['k'] ] ) && 'search' === $kinds[ $row['k'] ][1] ) {
				continue;
			}
			if ( isset( $out[ $row['day'] ] ) ) {
				$out[ $row['day'] ] += (int) $row['hits'];
			}
		}
		return $out;
	}

	public static function menu() {
		if ( Modules::on( 'ai_traffic' ) ) {
			add_submenu_page( 'aether-seo', __( 'AI traffic', 'aether-seo' ), __( 'AI traffic', 'aether-seo' ), 'aether_seo_reports', 'aether-seo-traffic', array( __CLASS__, 'render' ) );
		}
	}

	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters.
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$bot  = isset( $_GET['bot'] ) ? sanitize_text_field( wp_unslash( $_GET['bot'] ) ) : '';
		// phpcs:enable
		$days  = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$kinds = self::crawlers();
		$names = array(
			'ai-search'   => __( 'AI search', 'aether-seo' ),
			'ai-agent'    => __( 'AI assistant, for a user', 'aether-seo' ),
			'ai-training' => __( 'AI training', 'aether-seo' ),
			'search'      => __( 'Search engine', 'aether-seo' ),
		);
		$base  = admin_url( 'admin.php?page=aether-seo-traffic' );
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( 'AI traffic', 'aether-seo' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Which pages AI crawlers read, and how many visitors AI answers send you. Counts only: no IP addresses or cookies are stored. Crawlers are identified by the user agent they send; requests a full-page cache or CDN answers without WordPress are not seen.', 'aether-seo' ) . '</p>';
		echo '<p>';
		foreach ( array( 7, 30, 90 ) as $d ) {
			/* translators: %d: days. */
			echo '<a class="button' . ( $d === $days ? ' button-primary' : '' ) . '" href="' . esc_url( add_query_arg( 'days', $d, $base ) ) . '">' . esc_html( sprintf( __( 'Last %d days', 'aether-seo' ), $d ) ) . '</a> ';
		}
		echo '</p><div class="aether-cards">';
		echo '<div class="aether-card"><h2>' . esc_html__( 'AI crawler visits', 'aether-seo' ) . '</h2><div class="aether-big">' . esc_html( number_format_i18n( self::sum( 'bots', $days ) ) ) . '</div><p>' . esc_html__( 'Fetches by AI search, assistant and training crawlers.', 'aether-seo' ) . '</p></div>';
		echo '<div class="aether-card"><h2>' . esc_html__( 'Visitors from AI answers', 'aether-seo' ) . '</h2><div class="aether-big">' . esc_html( number_format_i18n( self::sum( 'refs', $days ) ) ) . '</div><p>' . esc_html__( 'People who clicked through from ChatGPT, Perplexity, Claude, Gemini, Copilot and others.', 'aether-seo' ) . '</p></div></div>';

		$bots = self::totals( 'bots', 'key', $days );
		$max  = $bots ? max( wp_list_pluck( $bots, 'hits' ) ) : 1;
		echo '<div class="aether-section"><h2>' . esc_html__( 'Crawlers', 'aether-seo' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Crawler', 'aether-seo' ) . '</th><th>' . esc_html__( 'Purpose', 'aether-seo' ) . '</th><th>' . esc_html__( 'Fetches', 'aether-seo' ) . '</th><th>' . esc_html__( 'Pages', 'aether-seo' ) . '</th><th>' . esc_html__( 'Last seen', 'aether-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $bots ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No crawler visits recorded yet.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $bots as $row ) {
			$info = isset( $kinds[ $row['k'] ] ) ? $kinds[ $row['k'] ] : array( $row['k'], 'search' );
			echo '<tr><td><a href="' . esc_url( add_query_arg( array( 'days' => $days, 'bot' => $row['k'] ), $base ) ) . '"><strong>' . esc_html( $info[0] ) . '</strong></a> <code>' . esc_html( $row['k'] ) . '</code></td><td>' . esc_html( isset( $names[ $info[1] ] ) ? $names[ $info[1] ] : $info[1] ) . '</td><td><span class="aether-bar" style="width:' . esc_attr( (string) max( 2, round( $row['hits'] / $max * 120 ) ) ) . 'px"></span> ' . esc_html( number_format_i18n( (int) $row['hits'] ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $row['pages'] ) ) . '</td><td>' . esc_html( wp_date( 'm-d-Y', strtotime( $row['last'] ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		/* translators: %s: crawler name. */
		$title = '' !== $bot ? sprintf( __( 'Pages %s fetched most', 'aether-seo' ), isset( $kinds[ $bot ] ) ? $kinds[ $bot ][0] : $bot ) : __( 'Pages AI crawlers fetched most', 'aether-seo' );
		self::paths_table( $title, self::totals( 'bots', 'path', $days, 30, $bot ) );

		$refs = self::totals( 'refs', 'key', $days );
		echo '<div class="aether-section"><h2>' . esc_html__( 'Visitors from AI answers', 'aether-seo' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source', 'aether-seo' ) . '</th><th>' . esc_html__( 'Visits', 'aether-seo' ) . '</th><th>' . esc_html__( 'Landing pages', 'aether-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $refs ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No visits from AI answers recorded yet.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $refs as $row ) {
			echo '<tr><td><strong>' . esc_html( $row['k'] ) . '</strong></td><td>' . esc_html( number_format_i18n( (int) $row['hits'] ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $row['pages'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::paths_table( __( 'Pages AI answers send visitors to', 'aether-seo' ), self::totals( 'refs', 'path', $days, 30 ) );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aether-section" style="padding-bottom:16px">';
		wp_nonce_field( 'aether_seo_traffic' );
		echo '<input type="hidden" name="action" value="aether_seo_traffic" /><h2>' . esc_html__( 'Counting visits', 'aether-seo' ) . '</h2><p><label><input type="checkbox" name="beacon" value="1" ' . checked( self::beacon_on(), true, false ) . ' /> ' . esc_html__( 'Count visits with a small script (works behind page caches; it only sends anything when the visitor came from an AI answer)', 'aether-seo' ) . '</label></p><p><button class="button">' . esc_html__( 'Save', 'aether-seo' ) . '</button></p></form>';
		echo '</div>';
	}

	/**
	 * @param string  $title Heading.
	 * @param array[] $rows  k (path), hits.
	 */
	private static function paths_table( $title, $rows ) {
		echo '<div class="aether-section"><h2>' . esc_html( $title ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'aether-seo' ) . '</th><th>' . esc_html__( 'Hits', 'aether-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="2">' . esc_html__( 'Nothing yet.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td><a href="' . esc_url( home_url( $row['k'] ) ) . '" target="_blank" rel="noopener"><code>' . esc_html( $row['k'] ) . '</code></a></td><td>' . esc_html( number_format_i18n( (int) $row['hits'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_traffic' );
		Options::update( array( 'ai_traffic' => array( 'beacon' => empty( $_POST['beacon'] ) ? 0 : 1 ) ) );
		wp_safe_redirect( admin_url( 'admin.php?page=aether-seo-traffic' ) );
		exit;
	}
}
