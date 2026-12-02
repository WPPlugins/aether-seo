<?php
/**
 * Speed checks with Google PageSpeed Insights: the Lighthouse performance
 * score and metrics, Core Web Vitals from real Chrome users (CrUX) when Google
 * has enough data, and the audits that fail, worst first, each mapped to the
 * fix Aether SEO can apply. Only URLs on this site can be tested,
 * so the endpoint is never a proxy for checking other sites.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Speed;

use AetherSEO\Core\Crypto;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class PageSpeed {

	const API         = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
	const HOME_OPTION = 'aether_seo_speed_home';
	const POST_META   = '_aether_speed';

	/** Lighthouse metrics shown in the report. */
	const METRICS = array(
		'largest-contentful-paint' => 'LCP',
		'cumulative-layout-shift'  => 'CLS',
		'total-blocking-time'      => 'TBT',
		'first-contentful-paint'   => 'FCP',
		'speed-index'              => 'SI',
	);

	/** Core Web Vitals from the field (CrUX), as PageSpeed names them. */
	const FIELD = array(
		'LARGEST_CONTENTFUL_PAINT_MS'   => 'LCP',
		'INTERACTION_TO_NEXT_PAINT'     => 'INP',
		'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'CLS',
	);

	/** @return string Google API key ('' = keyless, with Google's low shared quota). */
	public static function key() {
		return Crypto::decrypt( (string) Options::get( 'speed.key', '' ) );
	}

	/**
	 * Is a URL on this site (same host as home)?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_own( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return '' !== $host && $host === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) && (bool) wp_http_validate_url( $url );
	}

	/**
	 * Run a test.
	 *
	 * @param string $url      URL on this site.
	 * @param string $strategy mobile|desktop.
	 * @return array|\WP_Error Parsed result.
	 */
	public static function run( $url, $strategy = 'mobile' ) {
		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
		if ( ! self::is_own( $url ) ) {
			return new \WP_Error( 'aether_speed_url', __( 'Only pages on this site can be tested.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		$args = array(
			'url'      => $url,
			'strategy' => $strategy,
			'category' => 'performance',
		);
		$key  = self::key();
		if ( '' !== $key ) {
			$args['key'] = $key;
		}
		@set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- Google takes 20–60 seconds.
		$response = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $args ), self::API ), array( 'timeout' => 120 ) );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			return new \WP_Error( 'aether_speed_http', sprintf( __( 'Could not reach PageSpeed Insights: %s', 'aether-seo' ), $response->get_error_message() ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || empty( $body['lighthouseResult'] ) ) {
			return self::api_error( $code, is_array( $body ) ? $body : array() );
		}
		$result = self::parse( $body, $strategy );
		self::store( $url, $strategy, $result );
		return $result;
	}

	/**
	 * Turn the API response into what the report shows.
	 *
	 * @param array  $body     API response.
	 * @param string $strategy mobile|desktop.
	 * @return array score, metrics, field, opportunities, origins, url, strategy, tested.
	 */
	public static function parse( array $body, $strategy ) {
		$lh     = $body['lighthouseResult'];
		$audits = isset( $lh['audits'] ) && is_array( $lh['audits'] ) ? $lh['audits'] : array();
		$score  = isset( $lh['categories']['performance']['score'] ) ? (int) round( 100 * (float) $lh['categories']['performance']['score'] ) : null;

		$metrics = array();
		foreach ( self::METRICS as $id => $short ) {
			if ( isset( $audits[ $id ] ) ) {
				$metrics[ $short ] = array(
					'value' => isset( $audits[ $id ]['displayValue'] ) ? (string) $audits[ $id ]['displayValue'] : '',
					'score' => isset( $audits[ $id ]['score'] ) ? (float) $audits[ $id ]['score'] : null,
				);
			}
		}

		$field = array(
			'source'  => '',
			'overall' => '',
			'metrics' => array(),
		);
		foreach ( array( 'loadingExperience' => 'page', 'originLoadingExperience' => 'origin' ) as $key => $source ) {
			if ( empty( $body[ $key ]['metrics'] ) || '' !== $field['source'] ) {
				continue;
			}
			// Google falls back to the whole site when a page has too little traffic.
			$field['source']  = ! empty( $body[ $key ]['origin_fallback'] ) ? 'origin' : $source;
			$field['overall'] = isset( $body[ $key ]['overall_category'] ) ? (string) $body[ $key ]['overall_category'] : '';
			foreach ( self::FIELD as $name => $short ) {
				if ( isset( $body[ $key ]['metrics'][ $name ]['percentile'] ) ) {
					$p                           = (float) $body[ $key ]['metrics'][ $name ]['percentile'];
					$field['metrics'][ $short ] = array(
						'value'    => 'CLS' === $short ? number_format( $p / 100, 2 ) : ( $p >= 1000 ? number_format( $p / 1000, 1 ) . ' s' : (int) $p . ' ms' ),
						'category' => isset( $body[ $key ]['metrics'][ $name ]['category'] ) ? (string) $body[ $key ]['metrics'][ $name ]['category'] : '',
					);
				}
			}
		}

		$fix_for = Fixes::by_audit();
		$found   = array();
		$refs    = isset( $lh['categories']['performance']['auditRefs'] ) ? (array) $lh['categories']['performance']['auditRefs'] : array();
		foreach ( $refs as $ref ) {
			$id = isset( $ref['id'] ) ? (string) $ref['id'] : '';
			if ( '' === $id || isset( self::METRICS[ $id ] ) || ! isset( $audits[ $id ] ) || ( isset( $ref['group'] ) && 'metrics' === $ref['group'] ) ) {
				continue;
			}
			$a    = $audits[ $id ];
			$mode = isset( $a['scoreDisplayMode'] ) ? $a['scoreDisplayMode'] : '';
			if ( ! isset( $a['score'] ) || null === $a['score'] || (float) $a['score'] >= 0.9 || in_array( $mode, array( 'informative', 'notApplicable', 'manual', 'error' ), true ) ) {
				continue;
			}
			$savings = 0;
			if ( isset( $a['metricSavings'] ) && is_array( $a['metricSavings'] ) ) {
				// The metrics overlap (a blocking script delays FCP and LCP alike), so the largest one, not the sum.
				foreach ( array( 'LCP', 'FCP', 'TBT' ) as $m ) {
					$savings = max( $savings, isset( $a['metricSavings'][ $m ] ) ? (float) $a['metricSavings'][ $m ] : 0 );
				}
			}
			if ( ! $savings && isset( $a['details']['overallSavingsMs'] ) ) {
				$savings = (float) $a['details']['overallSavingsMs'];
			}
			$found[] = array(
				'id'      => $id,
				'title'   => isset( $a['title'] ) ? wp_strip_all_tags( (string) $a['title'] ) : $id,
				'detail'  => isset( $a['description'] ) ? self::plain( (string) $a['description'] ) : '',
				'value'   => isset( $a['displayValue'] ) ? wp_strip_all_tags( (string) $a['displayValue'] ) : '',
				'savings' => (int) round( $savings ),
				'score'   => (float) $a['score'],
				'fix'     => isset( $fix_for[ $id ] ) ? $fix_for[ $id ] : '',
			);
		}
		usort(
			$found,
			function ( $x, $y ) {
				return $y['savings'] - $x['savings'] ?: ( $x['score'] < $y['score'] ? -1 : 1 );
			}
		);

		return array(
			'url'           => isset( $lh['finalDisplayedUrl'] ) ? (string) $lh['finalDisplayedUrl'] : ( isset( $body['id'] ) ? (string) $body['id'] : '' ),
			'strategy'      => $strategy,
			'tested'        => time(),
			'score'         => $score,
			'metrics'       => $metrics,
			'field'         => $field,
			'opportunities' => array_slice( $found, 0, 8 ),
			'origins'       => self::third_party_origins( $audits ),
		);
	}

	/**
	 * Third-party origins the page loads from, for preconnect hints.
	 *
	 * @param array $audits Lighthouse audits.
	 * @return string[]
	 */
	private static function third_party_origins( array $audits ) {
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$out  = array();
		$from = array();
		foreach ( array( 'uses-rel-preconnect', 'network-dependency-tree-insight', 'network-requests' ) as $id ) {
			if ( ! empty( $audits[ $id ]['details']['items'] ) && is_array( $audits[ $id ]['details']['items'] ) ) {
				$from = array_merge( $from, $audits[ $id ]['details']['items'] );
			}
		}
		foreach ( $from as $item ) {
			$url  = isset( $item['url'] ) ? (string) $item['url'] : ( isset( $item['origin'] ) ? (string) $item['origin'] : '' );
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' === $host || $host === $own || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				continue;
			}
			$out[ 'https://' . $host ] = true;
			if ( count( $out ) >= 6 ) {
				break;
			}
		}
		return array_keys( $out );
	}

	/**
	 * Lighthouse descriptions are Markdown with "[Learn more](url)" links.
	 *
	 * @param string $md Markdown.
	 * @return string
	 */
	private static function plain( $md ) {
		$md = preg_replace( '/\[([^\]]+)\]\([^)]+\)/', '$1', $md );
		$md = preg_replace( '/\s*Learn (more|how)[^.]*\.?$/i', '', $md );
		return trim( wp_strip_all_tags( str_replace( '`', '', $md ) ) );
	}

	/**
	 * Keep the last result: the home page in an option, posts in post meta.
	 *
	 * @param string $url      Tested URL.
	 * @param string $strategy mobile|desktop.
	 * @param array  $result   Result.
	 */
	private static function store( $url, $strategy, array $result ) {
		$post_id = untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ? 0 : url_to_postid( $url );
		if ( $post_id ) {
			$saved              = self::last( $post_id );
			$saved[ $strategy ] = $result;
			update_post_meta( $post_id, self::POST_META, $saved );
		} else {
			$saved              = self::last( 0 );
			$saved[ $strategy ] = $result;
			update_option( self::HOME_OPTION, $saved, false );
		}
		/**
		 * After a speed test (SpeedFixes keeps third-party origins for preconnect).
		 *
		 * @param array  $result Result.
		 * @param string $url    URL.
		 */
		do_action( 'aether_seo_speed_tested', $result, $url );
	}

	/**
	 * Last results for a post, or for the home page (0).
	 *
	 * @param int $post_id Post, 0 for the home page.
	 * @return array strategy => result
	 */
	public static function last( $post_id = 0 ) {
		$saved = $post_id ? get_post_meta( (int) $post_id, self::POST_META, true ) : get_option( self::HOME_OPTION, array() );
		// Results by device only (earlier versions could save an empty entry under 0).
		return is_array( $saved ) ? array_intersect_key( array_filter( $saved, 'is_array' ), array_flip( array( 'mobile', 'desktop' ) ) ) : array();
	}

	/**
	 * @param int   $code HTTP status.
	 * @param array $body Response.
	 * @return \WP_Error
	 */
	private static function api_error( $code, array $body ) {
		$message = isset( $body['error']['message'] ) ? sanitize_text_field( (string) $body['error']['message'] ) : '';
		if ( 429 === $code ) {
			$text = '' === self::key()
				? __( 'Google\'s shared quota for tests without a key is used up. Add a free PageSpeed Insights API key in Settings → Speed.', 'aether-seo' )
				: __( 'Your PageSpeed Insights API key has hit its quota. Try again later.', 'aether-seo' );
		} elseif ( 400 === $code && false !== stripos( $message, 'API key' ) ) {
			$text = __( 'Google rejected the PageSpeed Insights API key. Check it in Settings → Speed.', 'aether-seo' );
		} elseif ( 500 <= $code || false !== stripos( $message, 'FAILED_DOCUMENT_REQUEST' ) || false !== stripos( $message, 'unable to process' ) ) {
			$text = __( 'Google could not load the page. It has to be public: a site behind a login, a firewall or "coming soon" mode cannot be tested.', 'aether-seo' );
		} else {
			/* translators: 1: HTTP status, 2: Google's message. */
			$text = sprintf( __( 'PageSpeed Insights returned an error (%1$d): %2$s', 'aether-seo' ), $code, $message );
		}
		return new \WP_Error( 'aether_speed_api', $text, array( 'status' => 502 ) );
	}
}
