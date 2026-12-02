<?php
/**
 * Admin menu and the dashboard: content health at a glance (missing meta,
 * low scores, noindexed pages) and links to the generated files.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Analysis\Scores;
use AetherSEO\Core\Compat;
use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Admin {

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AETHER_SEO_FILE ), array( __CLASS__, 'action_links' ) );
		Settings::register();
		RedirectsPage::register();
		Tools::register();
	}

	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M10 1.5 2.5 18.5h3.2l1.6-3.8h5.4l1.6 3.8h3.2L10 1.5Zm0 6.2 1.8 4.4H8.2L10 7.7Z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
		add_menu_page( __( 'Aether SEO', 'aether-seo' ), __( 'Aether SEO', 'aether-seo' ), 'aether_seo_settings', 'aether-seo', array( __CLASS__, 'dashboard' ), $icon, 80 );
		add_submenu_page( 'aether-seo', __( 'Dashboard', 'aether-seo' ), __( 'Dashboard', 'aether-seo' ), 'aether_seo_settings', 'aether-seo', array( __CLASS__, 'dashboard' ) );
		add_submenu_page( 'aether-seo', __( 'Settings', 'aether-seo' ), __( 'Settings', 'aether-seo' ), 'aether_seo_settings', 'aether-seo-settings', array( '\AetherSEO\Admin\Settings', 'render' ) );
		if ( Modules::on( 'redirects' ) ) {
			add_submenu_page( 'aether-seo', __( 'Redirects', 'aether-seo' ), __( 'Redirects', 'aether-seo' ), 'aether_seo_redirects', 'aether-seo-redirects', array( '\AetherSEO\Admin\RedirectsPage', 'render' ) );
		}
		add_submenu_page( 'aether-seo', __( 'Tools', 'aether-seo' ), __( 'Tools', 'aether-seo' ), 'aether_seo_settings', 'aether-seo-tools', array( '\AetherSEO\Admin\Tools', 'render' ) );
	}

	/**
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'aether-seo' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'aether-seo-admin', AETHER_SEO_URL . 'assets/admin/admin.css', array(), AETHER_SEO_VERSION );
		wp_enqueue_script( 'aether-seo-settings', AETHER_SEO_URL . 'assets/admin/settings.js', array( 'wp-api-fetch', 'wp-i18n' ), AETHER_SEO_VERSION, true );
		wp_set_script_translations( 'aether-seo-settings', 'aether-seo' );
	}

	/** @return array wp_kses() rules for the plugin's admin markup: post HTML plus form fields and the dashboard SVGs. */
	public static function allowed_html() {
		static $tags = null;
		if ( null !== $tags ) {
			return $tags;
		}
		$common = array_fill_keys( array( 'class', 'id', 'style', 'title', 'role', 'data-*', 'aria-label', 'aria-hidden', 'aria-live', 'aria-pressed', 'aria-selected', 'aria-current' ), true );
		$extra  = array(
			'form'     => array( 'method', 'action', 'enctype' ),
			'input'    => array( 'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'required', 'placeholder', 'min', 'max', 'step', 'accept', 'autocomplete', 'inputmode', 'size', 'maxlength' ),
			'select'   => array( 'name', 'disabled', 'multiple' ),
			'option'   => array( 'value', 'selected', 'disabled' ),
			'textarea' => array( 'name', 'rows', 'cols', 'disabled', 'readonly', 'placeholder' ),
			'button'   => array( 'type', 'name', 'value', 'disabled' ),
			'label'    => array( 'for' ),
			'fieldset' => array( 'disabled' ),
			'details'  => array( 'open' ),
			'summary'  => array(),
			'svg'      => array( 'viewbox', 'preserveaspectratio', 'width', 'height', 'xmlns', 'focusable' ),
			'circle'   => array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'stroke-dashoffset', 'transform' ),
			'path'     => array( 'd', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'polyline' => array( 'points', 'fill', 'stroke', 'stroke-width' ),
			'polygon'  => array( 'points', 'fill', 'stroke' ),
		);
		$tags = wp_kses_allowed_html( 'post' );
		foreach ( $extra as $tag => $attrs ) {
			$tags[ $tag ] = array_merge( isset( $tags[ $tag ] ) ? $tags[ $tag ] : array(), $common, array_fill_keys( $attrs, true ) );
		}
		return $tags;
	}

	/**
	 * @param array $links Plugin row links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=aether-seo-settings' ) ) . '">' . esc_html__( 'Settings', 'aether-seo' ) . '</a>' );
		return $links;
	}

	/** @return array Content health counts (cached for an hour). */
	public static function health() {
		$cached = get_transient( 'aether_seo_health' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$types = Metabox::post_types();
		$args  = array_merge( array( $wpdb->posts ), $types, array( $wpdb->postmeta ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- dashboard counts, cached for an hour.
		$missing = function ( $key ) use ( $wpdb, $types, $args ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type IN ( " . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish' AND NOT EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> '' )", array_merge( $args, array( $key ) ) ) );
		};
		$low     = function ( $key ) use ( $wpdb, $types, $args ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type IN ( " . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish' AND EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND CAST( m.meta_value AS UNSIGNED ) < 50 )", array_merge( $args, array( $key ) ) ) );
		};
		$good    = function ( $key ) use ( $wpdb, $types, $args ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type IN ( " . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish' AND EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND CAST( m.meta_value AS UNSIGNED ) >= 75 )", array_merge( $args, array( $key ) ) ) );
		};
		$avg     = function ( $key ) use ( $wpdb, $types, $args ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ROUND( AVG( CAST( m.meta_value AS UNSIGNED ) ) ) FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type IN ( " . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish'", array_merge( array( $wpdb->posts, $wpdb->postmeta, $key ), $types ) ) );
		};
		$health = array(
			'published' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i p WHERE p.post_type IN ( ' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish'", array_merge( array( $wpdb->posts ), $types ) ) ),
			'no_desc'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type IN ( " . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish' AND p.post_excerpt = '' AND NOT EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = '_aether_desc' AND m.meta_value <> '' )", $args ) ),
			'no_focus'  => $missing( '_aether_focus' ),
			'low_seo'   => $low( '_aether_seo_score' ),
			'low_geo'   => $low( '_aether_geo_score' ),
			'good_seo'  => $good( '_aether_seo_score' ),
			'good_geo'  => $good( '_aether_geo_score' ),
			'unscored'  => $missing( '_aether_seo_score' ),
			'noindex'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type IN ( " . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish' AND EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = '_aether_noindex' AND m.meta_value = '1' )", $args ) ),
			'avg_seo'   => $avg( '_aether_seo_score' ),
			'avg_geo'   => $avg( '_aether_geo_score' ),
		);
		// phpcs:enable
		set_transient( 'aether_seo_health', $health, HOUR_IN_SECONDS );
		return $health;
	}

	/** Score posts saved before the plugin was installed (batch of 50 per click). */
	private static function score_backlog() {
		$posts = get_posts(
			array(
				'post_type'      => Metabox::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin action.
					array(
						'key'     => '_aether_seo_score',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $posts as $post ) {
			Scores::update( $post );
		}
		delete_transient( 'aether_seo_health' );
		return count( $posts );
	}

	public static function dashboard() {
		$scored = null;
		if ( isset( $_POST['aether_score'] ) && check_admin_referer( 'aether_seo_score' ) && Modules::on( 'analysis' ) ) {
			$scored = self::score_backlog();
		}
		$h     = self::health();
		$items = Recommendations::all( $h );
		$score = Recommendations::score( $items );
		$todo  = array_values(
			array_filter(
				$items,
				function ( $item ) {
					return ! $item['done'];
				}
			)
		);
		$done  = array_values(
			array_filter(
				$items,
				function ( $item ) {
					return $item['done'];
				}
			)
		);
		$count = array_count_values( wp_list_pluck( $todo, 'level' ) );
		echo '<div class="wrap aether-wrap aether-dash"><h1>' . esc_html__( 'Aether SEO', 'aether-seo' ) . '</h1>';
		if ( null !== $scored ) {
			/* translators: %d: posts scored. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'Scored %d post.', 'Scored %d posts.', $scored, 'aether-seo' ), $scored ) ) . '</p></div>';
		}
		if ( isset( $_GET['setup'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Setup saved. Aether SEO is ready.', 'aether-seo' ) . '</p></div>';
		}
		/**
		 * Before the dashboard (alerts).
		 */
		do_action( 'aether_seo_dashboard_top' );

		self::hero( $score, $todo, $count, count( $items ) );
		self::kpis( $h );

		echo '<div class="aether-dash__grid"><div class="aether-dash__main">';
		self::recommendations( $todo, $done );
		echo '</div><aside class="aether-dash__side">';
		self::content_card( $h );
		if ( $h['unscored'] && Modules::on( 'analysis' ) ) {
			echo '<form method="post" class="aether-card" id="aether-score">';
			wp_nonce_field( 'aether_seo_score' );
			echo '<h2>' . esc_html__( 'Score older pages', 'aether-seo' ) . '</h2>';
			/* translators: %d: posts without a score. */
			echo '<p>' . esc_html( sprintf( _n( '%d published item has no score yet (saved before Aether SEO was active).', '%d published items have no score yet (saved before Aether SEO was active).', $h['unscored'], 'aether-seo' ), $h['unscored'] ) ) . '</p>';
			echo '<button class="button" name="aether_score" value="1">' . esc_html__( 'Score the next 50', 'aether-seo' ) . '</button></form>';
		}
		echo '<div class="aether-card"><h2>' . esc_html__( 'Generated files', 'aether-seo' ) . '</h2><ul class="aether-files">';
		if ( Modules::outputs( 'sitemaps' ) ) {
			echo '<li><a href="' . esc_url( \AetherSEO\Sitemaps\Sitemaps::index_url() ) . '" target="_blank" rel="noopener">sitemap_index.xml</a></li>';
		}
		if ( Modules::on( 'llms' ) ) {
			echo '<li><a href="' . esc_url( \AetherSEO\Llms\Llms::url() ) . '" target="_blank" rel="noopener">llms.txt</a></li>';
		}
		/**
		 * More generated file links (the premium build adds llms-full.txt).
		 */
		do_action( 'aether_seo_dashboard_files' );
		echo '<li><a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">robots.txt</a></li></ul></div>';
		$other = Compat::other_seo();
		echo '<div class="aether-card"><h2>' . esc_html__( 'Modules', 'aether-seo' ) . '</h2><ul class="aether-chips">';
		foreach ( Modules::catalog() as $slug => $info ) {
			$state = Modules::on( $slug ) ? ( $info[2] && $other && ! Modules::outputs( $slug ) ? 'paused' : 'on' ) : 'off';
			$label = array(
				'on'     => __( 'on', 'aether-seo' ),
				'off'    => __( 'off', 'aether-seo' ),
				'paused' => __( 'paused', 'aether-seo' ),
			);
			echo '<li class="aether-chip is-' . esc_attr( $state ) . '" title="' . esc_attr( $label[ $state ] ) . '">' . esc_html( $info[0] ) . '<span class="screen-reader-text">: ' . esc_html( $label[ $state ] ) . '</span></li>';
		}
		echo '</ul><p><a href="' . esc_url( admin_url( 'admin.php?page=aether-seo-settings' ) ) . '">' . esc_html__( 'Change in Settings', 'aether-seo' ) . ' →</a></p></div>';
		/**
		 * More dashboard cards (the 404 log adds its own).
		 */
		do_action( 'aether_seo_dashboard_cards' );
		if ( ! class_exists( '\AetherSEO\Pro\Pro' ) ) {
			echo '<div class="aether-card aether-card--pro"><h2>' . esc_html__( 'Aether SEO Premium', 'aether-seo' ) . ' <span class="aether-badge aether-badge--pro">' . esc_html__( 'Premium', 'aether-seo' ) . '</span></h2><p>' . esc_html__( 'AI visibility tracking, internal link suggestions and broken links, rich result schema, WooCommerce and Local SEO, change history with undo, client reports and the network tools.', 'aether-seo' ) . '</p><p><a href="' . esc_url( 'https://www.aetherseoplugin.com/pricing/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Premium', 'aether-seo' ) . ' →</a></p></div>';
		}
		echo '</aside></div></div>';
	}

	/**
	 * The health score, what it means, and the first thing to do.
	 *
	 * @param int     $score  Health score.
	 * @param array[] $todo   Open recommendations, most important first.
	 * @param int[]   $count  Open recommendations per level.
	 * @param int     $checks Checks run.
	 */
	private static function hero( $score, array $todo, array $count, $checks ) {
		$band    = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
		$verdict = array(
			'good' => __( 'In good shape', 'aether-seo' ),
			'ok'   => __( 'Getting there', 'aether-seo' ),
			'bad'  => __( 'Needs attention', 'aether-seo' ),
		);
		echo '<section class="aether-hero is-' . esc_attr( $band ) . '">';
		echo wp_kses( self::ring( $score, $band, __( 'SEO health score', 'aether-seo' ) ), self::allowed_html() );
		echo '<div class="aether-hero__body"><p class="aether-eyebrow">' . esc_html__( 'SEO health', 'aether-seo' ) . ' · ' . esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</p>';
		echo '<h2>' . esc_html( $todo ? $verdict[ $band ] : __( 'Everything checks out', 'aether-seo' ) ) . '</h2>';
		echo '<p>' . esc_html(
			$todo
				/* translators: 1: open recommendations, 2: checks run. */
				? sprintf( _n( '%1$d recommendation open, from %2$d checks of setup, content, speed and AI search.', '%1$d recommendations open, from %2$d checks of setup, content, speed and AI search.', count( $todo ), 'aether-seo' ), count( $todo ), $checks )
				/* translators: %d: checks run. */
				: sprintf( __( 'All %d checks of setup, content, speed and AI search pass.', 'aether-seo' ), $checks )
		) . '</p><ul class="aether-hero__chips">';
		$levels = array(
			'critical'  => __( 'critical', 'aether-seo' ),
			'important' => __( 'important', 'aether-seo' ),
			'tip'       => __( 'tips', 'aether-seo' ),
		);
		foreach ( $levels as $level => $label ) {
			if ( ! empty( $count[ $level ] ) ) {
				echo '<li class="aether-level is-' . esc_attr( $level ) . '"><b>' . esc_html( number_format_i18n( $count[ $level ] ) ) . '</b> ' . esc_html( $label ) . '</li>';
			}
		}
		/**
		 * More status items in the dashboard header.
		 */
		do_action( 'aether_seo_dashboard_status' );
		if ( \AetherSEO\Core\Staging::active() ) {
			echo '<li class="aether-level is-important">' . esc_html__( 'Staging: hidden from search', 'aether-seo' ) . '</li>';
		}
		echo '</ul></div>';
		if ( $todo ) {
			$next = $todo[0];
			echo '<div class="aether-hero__next"><p class="aether-eyebrow">' . esc_html__( 'Start here', 'aether-seo' ) . '</p><p class="aether-hero__next-title">' . esc_html( $next['title'] ) . '</p>';
			if ( '' !== $next['url'] ) {
				echo '<a class="button button-primary" href="' . esc_url( $next['url'] ) . '">' . esc_html( $next['action'] ) . '</a>';
			}
			echo '</div>';
		}
		echo '</section>';
	}

	/**
	 * Key numbers: scores, speed, AI traffic.
	 *
	 * @param array $h Content health.
	 */
	private static function kpis( array $h ) {
		$tile = function ( $label, $value, $foot, $band = '', $extra = '', $link = '' ) {
			echo '<div class="aether-kpi' . ( $band ? ' is-' . esc_attr( $band ) : '' ) . '"><p class="aether-kpi__label">' . esc_html( $label ) . '</p><p class="aether-kpi__value">' . esc_html( $value ) . '</p>';
			echo wp_kses( $extra, self::allowed_html() );
			echo '<p class="aether-kpi__foot">' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $foot ) . '</a>' : esc_html( $foot ) ) . '</p></div>';
		};
		$list = admin_url( 'edit.php?orderby=aether_seo&order=asc' );
		echo '<div class="aether-kpis">';
		$tile( __( 'Average SEO score', 'aether-seo' ), $h['avg_seo'] ? (string) $h['avg_seo'] : '–', __( 'Across scored pages', 'aether-seo' ), $h['avg_seo'] ? Scores::band( $h['avg_seo'] ) : '', self::meter( $h['avg_seo'] ), $list );
		$tile( __( 'Average GEO score', 'aether-seo' ), $h['avg_geo'] ? (string) $h['avg_geo'] : '–', __( 'How quotable pages are for AI', 'aether-seo' ), $h['avg_geo'] ? Scores::band( $h['avg_geo'] ) : '', self::meter( $h['avg_geo'] ), $list );
		if ( Modules::on( 'speed' ) ) {
			$speed = \AetherSEO\Speed\PageSpeed::last( 0 );
			$m     = isset( $speed['mobile']['score'] ) ? (int) $speed['mobile']['score'] : null;
			$d     = isset( $speed['desktop']['score'] ) ? (int) $speed['desktop']['score'] : null;
			$when  = isset( $speed['mobile']['tested'] ) ? (int) $speed['mobile']['tested'] : ( isset( $speed['desktop']['tested'] ) ? (int) $speed['desktop']['tested'] : 0 );
			$tile(
				__( 'Home page speed', 'aether-seo' ),
				null === $m && null === $d ? '–' : ( null === $m ? '–' : $m ) . ' · ' . ( null === $d ? '–' : $d ),
				/* translators: %s: time since the test, e.g. "3 days". */
				$when ? sprintf( __( 'Mobile · desktop, tested %s ago', 'aether-seo' ), human_time_diff( $when ) ) : __( 'Not tested yet: run a test', 'aether-seo' ),
				null === $m ? '' : ( $m >= 90 ? 'good' : ( $m >= 50 ? 'ok' : 'bad' ) ),
				self::meter( null === $m ? 0 : $m ),
				admin_url( 'admin.php?page=aether-seo-speed' )
			);
		}
		if ( Modules::on( 'ai_traffic' ) ) {
			$bots = \AetherSEO\Traffic\AiTraffic::daily( 'bots', 30 );
			$refs = \AetherSEO\Traffic\AiTraffic::daily( 'refs', 30 );
			$tile( __( 'AI crawler fetches', 'aether-seo' ), number_format_i18n( array_sum( $bots ) ), __( 'Last 30 days', 'aether-seo' ), '', self::sparkline( $bots ), admin_url( 'admin.php?page=aether-seo-traffic' ) );
			$tile( __( 'Visitors from AI answers', 'aether-seo' ), number_format_i18n( array_sum( $refs ) ), __( 'ChatGPT, Perplexity, Gemini… 30 days', 'aether-seo' ), '', self::sparkline( $refs ), admin_url( 'admin.php?page=aether-seo-traffic' ) );
		}
		/* translators: %d: pages without a description. */
		$tile( __( 'Published pages', 'aether-seo' ), number_format_i18n( $h['published'] ), $h['no_desc'] ? sprintf( _n( '%d without a description', '%d without a description', $h['no_desc'], 'aether-seo' ), $h['no_desc'] ) : __( 'All have a description', 'aether-seo' ), '', '', admin_url( 'admin.php?page=aether-seo-bulk' ) );
		echo '</div>';
	}

	/**
	 * Open recommendations, filterable by group, then the checks that pass.
	 *
	 * @param array[] $todo Open.
	 * @param array[] $done Passing.
	 */
	private static function recommendations( array $todo, array $done ) {
		$labels = array(
			'critical'  => __( 'Critical', 'aether-seo' ),
			'important' => __( 'Important', 'aether-seo' ),
			'tip'       => __( 'Tip', 'aether-seo' ),
		);
		$groups = Recommendations::groups();
		echo '<section class="aether-block aether-recs" data-aether-recs><header class="aether-block__head"><h2>' . esc_html__( 'Recommendations', 'aether-seo' ) . '</h2>';
		if ( $todo ) {
			$per = array_count_values( wp_list_pluck( $todo, 'group' ) );
			echo '<div class="aether-filter" role="group" aria-label="' . esc_attr__( 'Show', 'aether-seo' ) . '"><button type="button" class="is-active" aria-pressed="true" data-filter="">' . esc_html__( 'All', 'aether-seo' ) . ' <span>' . esc_html( number_format_i18n( count( $todo ) ) ) . '</span></button>';
			foreach ( $groups as $key => $label ) {
				if ( ! empty( $per[ $key ] ) ) {
					echo '<button type="button" aria-pressed="false" data-filter="' . esc_attr( $key ) . '">' . esc_html( $label ) . ' <span>' . esc_html( number_format_i18n( $per[ $key ] ) ) . '</span></button>';
				}
			}
			echo '</div>';
		}
		echo '</header>';
		if ( $todo ) {
			echo '<ol class="aether-recs__list">';
			foreach ( $todo as $item ) {
				echo '<li class="aether-rec is-' . esc_attr( $item['level'] ) . '" data-group="' . esc_attr( $item['group'] ) . '">';
				echo '<span class="aether-rec__level">' . esc_html( isset( $labels[ $item['level'] ] ) ? $labels[ $item['level'] ] : $item['level'] ) . '<i>' . esc_html( isset( $groups[ $item['group'] ] ) ? $groups[ $item['group'] ] : '' ) . '</i></span>';
				echo '<div class="aether-rec__body"><h3>' . esc_html( $item['title'] ) . '</h3><p>' . esc_html( $item['text'] ) . '</p></div>';
				if ( '' !== $item['url'] ) {
					echo '<a class="button" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['action'] ) . '</a>';
				}
				echo '</li>';
			}
			echo '</ol>';
		} else {
			echo '<p class="aether-recs__empty">' . esc_html__( 'Nothing to fix right now. New checks run each time you open this page.', 'aether-seo' ) . '</p>';
		}
		if ( $done ) {
			/* translators: %d: checks that pass. */
			echo '<details class="aether-recs__done"><summary>' . esc_html( sprintf( _n( '%d check passes', '%d checks pass', count( $done ), 'aether-seo' ), count( $done ) ) ) . '</summary><ul>';
			foreach ( $done as $item ) {
				echo '<li data-group="' . esc_attr( $item['group'] ) . '">' . esc_html( $item['title'] ) . '</li>';
			}
			echo '</ul></details>';
		}
		echo '</section>';
	}

	/**
	 * How published pages spread across score bands.
	 *
	 * @param array $h Content health.
	 */
	private static function content_card( array $h ) {
		if ( ! $h['published'] || ! Modules::on( 'analysis' ) ) {
			return;
		}
		$scored = max( 0, $h['published'] - $h['unscored'] );
		echo '<div class="aether-card"><h2>' . esc_html__( 'Content scores', 'aether-seo' ) . '</h2>';
		foreach ( array( 'seo' => __( 'SEO', 'aether-seo' ), 'geo' => __( 'GEO', 'aether-seo' ) ) as $key => $label ) {
			$parts = array(
				'good' => $h[ 'good_' . $key ],
				'bad'  => $h[ 'low_' . $key ],
			);
			$parts['ok']   = max( 0, $scored - $parts['good'] - $parts['bad'] );
			$parts['none'] = $h['unscored'];
			echo '<p class="aether-dist__label">' . esc_html( $label ) . '</p><div class="aether-dist" role="img" aria-label="' . esc_attr(
				/* translators: 1: score name, 2–5: page counts. */
				sprintf( __( '%1$s: %2$d good, %3$d fair, %4$d poor, %5$d not scored', 'aether-seo' ), $label, $parts['good'], $parts['ok'], $parts['bad'], $parts['none'] )
			) . '">';
			foreach ( array( 'good', 'ok', 'bad', 'none' ) as $band ) {
				if ( $parts[ $band ] ) {
					echo '<span class="is-' . esc_attr( $band ) . '" style="flex-grow:' . (int) $parts[ $band ] . '"></span>';
				}
			}
			echo '</div>';
		}
		echo '<ul class="aether-dist__key"><li class="is-good">' . esc_html__( 'Good (75+)', 'aether-seo' ) . '</li><li class="is-ok">' . esc_html__( 'Fair', 'aether-seo' ) . '</li><li class="is-bad">' . esc_html__( 'Poor (under 50)', 'aether-seo' ) . '</li><li class="is-none">' . esc_html__( 'Not scored', 'aether-seo' ) . '</li></ul></div>';
	}

	/**
	 * Score ring.
	 *
	 * @param int    $value 0–100.
	 * @param string $band  good|ok|bad.
	 * @param string $label Accessible label.
	 * @return string
	 */
	private static function ring( $value, $band, $label ) {
		$c = 2 * M_PI * 52;
		return '<div class="aether-ring is-' . esc_attr( $band ) . '" role="img" aria-label="' . esc_attr( $label . ': ' . (int) $value . ' / 100' ) . '"><svg viewBox="0 0 120 120" aria-hidden="true"><circle class="aether-ring__track" cx="60" cy="60" r="52" /><circle class="aether-ring__value" cx="60" cy="60" r="52" stroke-dasharray="' . esc_attr( number_format( $c, 2, '.', '' ) ) . '" stroke-dashoffset="' . esc_attr( number_format( $c * ( 1 - max( 0, min( 100, (int) $value ) ) / 100 ), 2, '.', '' ) ) . '" transform="rotate(-90 60 60)" /></svg><span>' . (int) $value . '</span></div>';
	}

	/**
	 * A thin 0–100 meter.
	 *
	 * @param int $value Value.
	 * @return string
	 */
	private static function meter( $value ) {
		return '<span class="aether-meter" aria-hidden="true"><span style="width:' . max( 0, min( 100, (int) $value ) ) . '%"></span></span>';
	}

	/**
	 * Daily values as a small line.
	 *
	 * @param int[] $series Values, oldest first.
	 * @return string
	 */
	private static function sparkline( array $series ) {
		$series = array_values( array_map( 'intval', $series ) );
		$n      = count( $series );
		if ( $n < 2 ) {
			return '';
		}
		$max    = max( 1, max( $series ) );
		$points = array();
		foreach ( $series as $i => $v ) {
			$points[] = round( $i * 120 / ( $n - 1 ), 1 ) . ',' . round( 30 - $v * 26 / $max, 1 );
		}
		$line = implode( ' ', $points );
		return '<svg class="aether-spark" viewBox="0 0 120 32" preserveAspectRatio="none" aria-hidden="true"><polygon points="0,32 ' . esc_attr( $line ) . ' 120,32" /><polyline points="' . esc_attr( $line ) . '" /></svg>';
	}
}
