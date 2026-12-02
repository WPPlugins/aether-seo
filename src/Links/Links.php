<?php
/**
 * Link index: every link in every published post, stored when the post is
 * saved (older posts are indexed in the background, 50 an hour, or on the
 * Links screen). It answers which pages nothing links to (orphans), which
 * pages get the most internal links, and, in the premium build, which links
 * are broken and what to link to.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Links;

use AetherSEO\Admin\Metabox;
use AetherSEO\Core\Install;
use AetherSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

class Links {

	const CRON   = 'aether_seo_links_cron';

	public static function register() {
		add_action( 'save_post', array( __CLASS__, 'save' ), 40, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'forget' ) );
		add_action( self::CRON, array( __CLASS__, 'backlog' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 14 );
		add_action( 'admin_post_aether_seo_links', array( __CLASS__, 'action' ) );
	}

	public static function schedule() {
		if ( Modules::on( 'links' ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON );
		}
	}

	/**
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! Modules::on( 'links' ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			self::forget( $post_id ); // Drafts and trashed posts link to nothing.
			return;
		}
		if ( in_array( $post->post_type, Metabox::post_types(), true ) ) {
			self::index( $post );
		}
	}

	/**
	 * @param int $post_id Post.
	 */
	public static function forget( $post_id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'links' ), array( 'post_id' => (int) $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
	}

	/**
	 * Links in HTML.
	 *
	 * @param string $html Content.
	 * @return array[] url (absolute, no fragment), anchor, internal.
	 */
	public static function extract( $html ) {
		$out  = array();
		$home = home_url( '/' );
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		if ( ! preg_match_all( '#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', (string) $html, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $a ) {
			$href = html_entity_decode( trim( $a[2] ), ENT_QUOTES, 'UTF-8' );
			if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript|sms|data):#i', $href ) ) {
				continue;
			}
			if ( 0 === strpos( $href, '//' ) ) {
				$href = 'https:' . $href;
			} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $href ) ) {
				$href = 0 === strpos( $href, '/' ) ? untrailingslashit( preg_replace( '#^(https?://[^/]+).*$#', '$1', $home ) ) . $href : $home . $href;
			}
			$href = (string) strtok( $href, '#' );
			if ( ! wp_http_validate_url( $href ) && ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$out[] = array(
				'url'      => substr( $href, 0, 2000 ),
				'anchor'   => substr( wp_strip_all_tags( $a[3] ), 0, 255 ),
				'internal' => strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) ) === $host,
			);
		}
		return $out;
	}

	/**
	 * Replace a post's rows with the links it has now.
	 *
	 * @param \WP_Post $post Post.
	 * @return int Links stored.
	 */
	public static function index( $post ) {
		global $wpdb;
		$table   = Install::table( 'links' );
		$content = (string) apply_filters( 'aether_seo_analysis_content', $post->post_content, $post );
		$links   = self::extract( $content );
		// Keep the broken-link status of URLs that are still there.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$known = $wpdb->get_results( $wpdb->prepare( 'SELECT url_hash, status, checked FROM %i WHERE post_id = %d', $table, $post->ID ), OBJECT_K );
		self::forget( $post->ID );
		foreach ( $links as $link ) {
			$hash   = md5( $link['url'] );
			$target = $link['internal'] ? (int) url_to_postid( $link['url'] ) : 0;
			$old    = isset( $known[ $hash ] ) ? $known[ $hash ] : null;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->insert(
				$table,
				array(
					'post_id'   => $post->ID,
					'url'       => $link['url'],
					'url_hash'  => $hash,
					'anchor'    => $link['anchor'],
					'target_id' => $target === (int) $post->ID ? 0 : $target,
					'internal'  => $link['internal'] ? 1 : 0,
					'status'    => $old ? (int) $old->status : ( $target ? 200 : 0 ),
					'checked'   => $old ? $old->checked : null,
				)
			);
		}
		update_post_meta( $post->ID, '_aether_links_indexed', time() );
		return count( $links );
	}

	/**
	 * Index posts saved before the link index existed.
	 *
	 * @param int $limit Posts per run.
	 * @return int Posts indexed (0 when the backlog is done).
	 */
	public static function backlog( $limit = 50 ) {
		if ( ! Modules::on( 'links' ) ) {
			return 0;
		}
		$posts = get_posts(
			array(
				'post_type'      => Metabox::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => (int) $limit,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- background job.
					array(
						'key'     => '_aether_links_indexed',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $posts as $post ) {
			self::index( $post );
		}
		return count( $posts );
	}

	/** @return int Published posts not indexed yet. */
	public static function pending() {
		$q = new \WP_Query(
			array(
				'post_type'      => Metabox::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen.
					array(
						'key'     => '_aether_links_indexed',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * Published posts no other post links to.
	 *
	 * @param int $limit Max.
	 * @return int[] Post IDs, oldest first.
	 */
	public static function orphans( $limit = 200 ) {
		global $wpdb;
		$types = Metabox::post_types();
		$skip  = array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) );
		$skip  = $skip ? $skip : array( 0 );
		$args  = array_merge( array( $wpdb->posts ), $types, $skip, array( $wpdb->postmeta, Install::table( 'links' ), (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders -- placeholders built from the lists.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT p.ID FROM %i p WHERE p.post_type IN ( ' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . " ) AND p.post_status = 'publish' AND p.ID NOT IN ( " . implode( ',', array_fill( 0, count( $skip ), '%d' ) ) . " ) AND EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = '_aether_links_indexed' ) AND NOT EXISTS ( SELECT 1 FROM %i l WHERE l.target_id = p.ID AND l.post_id <> p.ID ) ORDER BY p.post_date ASC LIMIT %d", $args ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Internal links into and out of a post.
	 *
	 * @param int $post_id Post.
	 * @return array in, out.
	 */
	public static function counts( $post_id ) {
		global $wpdb;
		$table = Install::table( 'links' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
		$in  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i WHERE target_id = %d AND post_id <> %d', $table, $post_id, $post_id ) );
		$out = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_id = %d AND internal = 1', $table, $post_id ) );
		// phpcs:enable
		return compact( 'in', 'out' );
	}

	/**
	 * Posts with the most internal links pointing at them.
	 *
	 * @param int $limit Max.
	 * @return array[] id, links.
	 */
	public static function top( $limit = 20 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT target_id AS id, COUNT(DISTINCT post_id) AS links FROM %i WHERE target_id > 0 GROUP BY target_id ORDER BY links DESC LIMIT %d', Install::table( 'links' ), (int) $limit ), ARRAY_A );
	}

	public static function menu() {
		if ( Modules::on( 'links' ) ) {
			add_submenu_page( 'aether-seo', __( 'Links', 'aether-seo' ), __( 'Links', 'aether-seo' ), 'aether_seo_reports', 'aether-seo-links', array( __CLASS__, 'render' ) );
		}
	}

	/** @return array tab => label (the premium build adds Broken links). */
	public static function tabs() {
		return (array) apply_filters(
			'aether_seo_links_tabs',
			array(
				'orphans' => __( 'Orphaned content', 'aether-seo' ),
				'top'     => __( 'Most linked', 'aether-seo' ),
			)
		);
	}

	public static function render() {
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'orphans'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'orphans';
		echo '<div class="wrap aether-wrap"><h1>' . esc_html__( 'Links', 'aether-seo' ) . '</h1>';
		$pending = self::pending();
		if ( $pending ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="notice notice-info inline" style="padding:8px 12px">';
			wp_nonce_field( 'aether_seo_links' );
			/* translators: %d: posts. */
			echo '<input type="hidden" name="action" value="aether_seo_links" /><input type="hidden" name="do" value="index" />' . esc_html( sprintf( _n( '%d published post is not in the link index yet (it fills in the background).', '%d published posts are not in the link index yet (it fills in the background).', $pending, 'aether-seo' ), $pending ) ) . ' <button class="button">' . esc_html__( 'Index the next 100 now', 'aether-seo' ) . '</button></form>';
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=aether-seo-links&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'orphans' === $tab ) {
			self::render_orphans();
		} elseif ( 'top' === $tab ) {
			self::render_top();
		} else {
			/**
			 * Render a Links tab added with aether_seo_links_tabs.
			 */
			do_action( 'aether_seo_links_tab_' . $tab );
		}
		echo '</div>';
	}

	private static function render_orphans() {
		$ids = self::orphans();
		echo '<p class="description">' . esc_html__( 'No other page on the site links to these. Readers and crawlers only find them through menus, the sitemap or search, so they rank and get cited less. Link to them from related pages.', 'aether-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'aether-seo' ) . '</th><th>' . esc_html__( 'Published', 'aether-seo' ) . '</th><th>' . esc_html__( 'Focus keyphrase', 'aether-seo' ) . '</th>';
		/**
		 * Extra orphan column header (the premium build adds link suggestions).
		 */
		do_action( 'aether_seo_orphans_head' );
		echo '</tr></thead><tbody>';
		if ( ! $ids ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No orphaned content. Every indexed page has a link pointing to it.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $ids as $id ) {
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a> <a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener" class="description">↗</a></td><td>' . esc_html( get_the_date( 'm-d-Y', $id ) ) . '</td><td>' . esc_html( (string) get_post_meta( $id, '_aether_focus', true ) ) . '</td>';
			/**
			 * Extra orphan column cell.
			 *
			 * @param int $id Post.
			 */
			do_action( 'aether_seo_orphans_cell', $id );
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	private static function render_top() {
		echo '<p class="description">' . esc_html__( 'The pages with the most internal links pointing at them: the ones the site itself treats as most important. Your cornerstone content belongs near the top.', 'aether-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'aether-seo' ) . '</th><th>' . esc_html__( 'Linked from', 'aether-seo' ) . '</th><th>' . esc_html__( 'Cornerstone', 'aether-seo' ) . '</th></tr></thead><tbody>';
		$rows = self::top( 50 );
		if ( ! $rows ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No internal links indexed yet.', 'aether-seo' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			/* translators: %d: pages. */
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( (int) $row['id'] ) ) . '">' . esc_html( get_the_title( (int) $row['id'] ) ) . '</a></td><td>' . esc_html( sprintf( _n( '%d page', '%d pages', (int) $row['links'], 'aether-seo' ), (int) $row['links'] ) ) . '</td><td>' . ( '1' === get_post_meta( (int) $row['id'], '_aether_cornerstone', true ) ? '★' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function action() {
		if ( ! current_user_can( 'aether_seo_reports' ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'aether_seo_links' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'index' === $do ) {
			self::backlog( 100 );
		}
		/**
		 * Other Links screen actions (the premium build: recheck a broken link).
		 *
		 * @param string $do Action.
		 */
		do_action( 'aether_seo_links_action', $do );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		wp_safe_redirect( admin_url( 'admin.php?page=aether-seo-links' . ( $tab ? '&tab=' . $tab : '' ) ) );
		exit;
	}
}
