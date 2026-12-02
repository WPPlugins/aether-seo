<?php
/**
 * Settings screen (tabs) for a site.
 * Saved through admin-post.php, sanitized per tab.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Ai\Assistant;
use AetherSEO\Core\Crypto;
use AetherSEO\Core\Options;
use AetherSEO\Core\Text;
use AetherSEO\Core\Vars;
use AetherSEO\Frontend\Schema;
use AetherSEO\Robots\Robots;

defined( 'ABSPATH' ) || exit;

class Settings {

	/** @return array tab => label */
	public static function tabs() {
		return (array) apply_filters(
			'aether_seo_settings_tabs',
			array(
				'general'  => __( 'General', 'aether-seo' ),
				'titles'   => __( 'Titles & meta', 'aether-seo' ),
				'social'   => __( 'Social', 'aether-seo' ),
				'schema'   => __( 'Schema', 'aether-seo' ),
				'sitemaps' => __( 'Sitemaps', 'aether-seo' ),
				'llms'     => __( 'llms.txt', 'aether-seo' ),
				'robots'   => __( 'Robots & AI crawlers', 'aether-seo' ),
				'ai'       => __( 'AI', 'aether-seo' ),
			)
		);
	}

	public static function register() {
		add_action( 'admin_post_aether_seo_settings', array( __CLASS__, 'save' ) );
	}

	public static function render() {
		Options::editing( true );
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation.
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'general';
		}
		$v = Options::all();
		/**
		 * Filter the settings screen: heading, tab link base, form target, and
		 * whether the tab is shown read-only.
		 *
		 * @param array  $screen title, base, action, readonly.
		 * @param string $tab    Tab.
		 */
		$screen = wp_parse_args(
			(array) apply_filters( 'aether_seo_settings_screen', array(), $tab ),
			array(
				'title'    => __( 'Aether SEO settings', 'aether-seo' ),
				'base'     => admin_url( 'admin.php?page=aether-seo-settings' ),
				'action'   => admin_url( 'admin-post.php' ),
				'readonly' => false,
			)
		);
		$shared = is_network_admin(); // Values for more than one site: no links to this site's files.
		echo '<div class="wrap aether-wrap"><h1>' . esc_html( $screen['title'] ) . '</h1>';
		/**
		 * Notices under the settings heading.
		 *
		 * @param string $tab Tab.
		 */
		do_action( 'aether_seo_settings_notices', $tab );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'aether-seo' ) . '</p></div>';
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			/**
			 * Filter a settings tab's link text (HTML, escaped).
			 *
			 * @param string $label Label.
			 * @param string $key   Tab.
			 */
			$label = (string) apply_filters( 'aether_seo_settings_tab_label', esc_html( $label ), $key );
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $key, $screen['base'] ) ) . '">' . wp_kses( $label, Admin::allowed_html() ) . '</a>';
		}
		echo '</nav>';
		/**
		 * Output between the tabs and the tab's settings.
		 *
		 * @param string $tab   Tab.
		 * @param string $label Tab name.
		 */
		do_action( 'aether_seo_settings_before_form', $tab, $tabs[ $tab ] );
		/**
		 * Tabs that render their own form (no settings form or Save button around them).
		 *
		 * @param string[] $tabs Tab slugs.
		 */
		if ( in_array( $tab, (array) apply_filters( 'aether_seo_formless_tabs', array() ), true ) ) {
			do_action( 'aether_seo_settings_tab_' . $tab, $v, $shared );
			echo '</div>';
			Options::editing( false );
			return;
		}
		echo '<form method="post" action="' . esc_url( $screen['action'] ) . '">';
		wp_nonce_field( 'aether_seo_settings' );
		echo '<input type="hidden" name="action" value="aether_seo_settings" /><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		if ( $screen['readonly'] ) {
			echo '<fieldset disabled class="aether-locked">';
		}
		$method = 'tab_' . $tab;
		if ( method_exists( __CLASS__, $method ) ) {
			self::$method( $v, $shared );
		} else {
			/**
			 * Render a settings tab added with aether_seo_settings_tabs.
			 *
			 * @param array $v      Settings.
			 * @param bool  $shared Values for more than one site.
			 */
			do_action( 'aether_seo_settings_tab_' . $tab, $v, $shared );
		}
		if ( $screen['readonly'] ) {
			echo '</fieldset>';
		} else {
			submit_button();
		}
		echo '</form>';
		/**
		 * Output after a tab's settings form (forms of its own, logs).
		 *
		 * @param string $tab Tab.
		 */
		do_action( 'aether_seo_after_settings_form', $tab );
		echo '</div>';
		Options::editing( false );
	}

	/* ---------- tabs ---------- */

	private static function tab_general( $v, $shared ) {
		self::section( __( 'Modules', 'aether-seo' ), __( 'Switch off what you do not use: a switched-off module adds nothing to the site.', 'aether-seo' ) );
		foreach ( \AetherSEO\Core\Modules::catalog() as $slug => $info ) {
			/**
			 * Why a module switch is read-only here ('' when it is not).
			 *
			 * @param string $note Note.
			 * @param string $slug Module.
			 */
			$note = (string) apply_filters( 'aether_seo_module_switch_note', '', $slug );
			self::row(
				$info[0],
				'<label><input type="checkbox" name="s[modules][' . esc_attr( $slug ) . ']" value="1" ' . checked( ! empty( $v['modules'][ $slug ] ), true, false ) . disabled( '' !== $note, true, false ) . ' /> ' . esc_html( $info[1] ) . '</label>'
				. ( '' !== $note ? '<p class="description">' . esc_html( $note ) . '</p>' : '' )
			);
		}
		self::end();
		self::section( __( 'Other SEO plugins', 'aether-seo' ) );
		self::row( __( 'Print meta anyway', 'aether-seo' ), self::checkbox( 's[force_output]', $v['force_output'], __( 'Print titles, meta, schema and sitemaps even while Yoast, Rank Math or another SEO plugin is active (you will get duplicate tags).', 'aether-seo' ) ) );
		self::end();
		self::section( __( 'Staging copies', 'aether-seo' ) );
		self::row(
			__( 'Keep crawlers out of staging', 'aether-seo' ),
			self::select(
				's[staging]',
				isset( $v['staging'] ) ? $v['staging'] : 'auto',
				array(
					'auto' => __( 'Automatic: staging, development and local copies', 'aether-seo' ),
					'on'   => __( 'Always: this site is a staging copy', 'aether-seo' ),
					'off'  => __( 'Never: this is the live site', 'aether-seo' ),
				)
			) . '<p class="description">' . esc_html__( 'On a staging copy every page is noindex, robots.txt blocks all crawlers, and sitemaps, llms.txt and IndexNow are off. Automatic uses WP_ENVIRONMENT_TYPE and hosts that only staging copies use.', 'aether-seo' ) . ( \AetherSEO\Core\Staging::active() ? '<br><strong>' . esc_html( \AetherSEO\Core\Staging::reason() ) . '</strong>' : '' ) . '</p>'
		);
		self::end();
		self::section( __( 'Redirects', 'aether-seo' ) );
		self::row( __( 'Changed URLs', 'aether-seo' ), self::checkbox( 's[redirects][auto_slug]', $v['redirects']['auto_slug'], __( 'When a published page\'s URL changes, redirect the old URL to the new one (301).', 'aether-seo' ) ) );
		self::end();
		self::section( __( 'Site verification', 'aether-seo' ), __( 'Paste the code, or the whole <meta> tag, from each search console.', 'aether-seo' ) );
		$labels = array(
			'google'    => 'Google Search Console',
			'bing'      => 'Bing Webmaster Tools',
			'yandex'    => 'Yandex Webmaster',
			'pinterest' => 'Pinterest',
			'baidu'     => 'Baidu',
		);
		foreach ( $labels as $key => $label ) {
			self::row( $label, self::text( 's[verify][' . $key . ']', $v['verify'][ $key ] ) );
		}
		self::end();
	}

	private static function tab_titles( $v, $shared ) {
		$help = '';
		foreach ( Vars::help() as $var => $desc ) {
			$help .= '<code title="' . esc_attr( $desc ) . '">' . esc_html( $var ) . '</code>';
		}
		self::section( __( 'Basics', 'aether-seo' ), '' );
		self::row( __( 'Separator', 'aether-seo' ), self::text( 's[separator]', $v['separator'], 'small-text' ) . ' <span class="description">' . esc_html(
				/* translators: %s: the %sep% variable. */
				sprintf( __( 'Used for %s, e.g. - | – · •', 'aether-seo' ), '%sep%' )
			) . '</span>' );
		self::row( __( 'Variables', 'aether-seo' ), '<div class="aether-vars">' . $help . '</div>' );
		self::row( __( 'Home page title', 'aether-seo' ), self::text( 's[special][home][title]', $v['special']['home']['title'] ) );
		self::row( __( 'Home page description', 'aether-seo' ), self::textarea( 's[special][home][desc]', $v['special']['home']['desc'] ) );
		self::end();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$set  = isset( $v['pt'][ $type->name ] ) ? array_merge( Options::pt_defaults( $type->name ), (array) $v['pt'][ $type->name ] ) : Options::pt_defaults( $type->name );
			$name = 's[pt][' . $type->name . ']';
			self::section( $type->labels->name );
			self::row( __( 'Title', 'aether-seo' ), self::text( $name . '[title]', $set['title'] ) );
			self::row( __( 'Description', 'aether-seo' ), self::textarea( $name . '[desc]', $set['desc'] ) );
			self::row( __( 'Search engines', 'aether-seo' ), self::checkbox( $name . '[noindex]', $set['noindex'], __( 'Keep these out of search results (noindex)', 'aether-seo' ) ) );
			self::row(
				__( 'Schema', 'aether-seo' ),
				self::select(
					$name . '[schema]',
					$set['schema'],
					array(
						'webpage' => __( 'Web page', 'aether-seo' ),
						'article' => __( 'Article', 'aether-seo' ),
					)
				)
			);
			if ( $type->has_archive ) {
				self::row( __( 'Archive title', 'aether-seo' ), self::text( $name . '[archive_title]', isset( $set['archive_title'] ) ? $set['archive_title'] : '%pt_plural% %page% %sep% %sitename%' ) );
				self::row( __( 'Archive description', 'aether-seo' ), self::textarea( $name . '[archive_desc]', isset( $set['archive_desc'] ) ? $set['archive_desc'] : '' ) );
			}
			self::end();
		}
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$set  = isset( $v['tax'][ $tax->name ] ) ? array_merge( Options::tax_defaults( $tax->name ), (array) $v['tax'][ $tax->name ] ) : Options::tax_defaults( $tax->name );
			$name = 's[tax][' . $tax->name . ']';
			self::section( $tax->labels->name );
			self::row( __( 'Title', 'aether-seo' ), self::text( $name . '[title]', $set['title'] ) );
			self::row( __( 'Description', 'aether-seo' ), self::textarea( $name . '[desc]', $set['desc'] ) );
			self::row( __( 'Search engines', 'aether-seo' ), self::checkbox( $name . '[noindex]', $set['noindex'], __( 'Keep these archives out of search results (noindex)', 'aether-seo' ) ) );
			self::end();
		}
		self::section( __( 'Archives and special pages', 'aether-seo' ) );
		self::row( __( 'Author archive title', 'aether-seo' ), self::text( 's[special][author][title]', $v['special']['author']['title'] ) );
		self::row( __( 'Author archive description', 'aether-seo' ), self::textarea( 's[special][author][desc]', $v['special']['author']['desc'] ) );
		self::row( __( 'Author archives', 'aether-seo' ), self::checkbox( 's[special][author][noindex]', $v['special']['author']['noindex'], __( 'Noindex author archives (good for single-author sites)', 'aether-seo' ) ) );
		self::row( __( 'Date archive title', 'aether-seo' ), self::text( 's[special][date][title]', $v['special']['date']['title'] ) );
		self::row( __( 'Date archives', 'aether-seo' ), self::checkbox( 's[special][date][noindex]', $v['special']['date']['noindex'], __( 'Noindex date archives', 'aether-seo' ) ) );
		self::row( __( 'Search results title', 'aether-seo' ), self::text( 's[special][search][title]', $v['special']['search']['title'] ) );
		self::row( __( '404 page title', 'aether-seo' ), self::text( 's[special][404][title]', $v['special']['404']['title'] ) );
		self::end();
	}

	private static function tab_social( $v, $shared ) {
		$s = $v['social'];
		self::section( __( 'Sharing', 'aether-seo' ) );
		self::row( __( 'Open Graph', 'aether-seo' ), self::checkbox( 's[social][og]', $s['og'], __( 'Print Open Graph tags (Facebook, LinkedIn, Slack, iMessage…)', 'aether-seo' ) ) );
		self::row( __( 'X (Twitter) cards', 'aether-seo' ), self::checkbox( 's[social][twitter]', $s['twitter'], __( 'Print X card tags', 'aether-seo' ) ) );
		self::row( __( 'Default image', 'aether-seo' ), self::media( 's[social][default_image]', (int) $s['default_image'], 's[social][image_url]', (string) $s['image_url'] ) . '<p class="description">' . esc_html__( 'Used when a page has no featured or social image. 1200 × 630 pixels.', 'aether-seo' ) . '</p>' );
		self::row( __( 'X username', 'aether-seo' ), self::text( 's[social][twitter_site]', $s['twitter_site'], 'regular-text', '@yourbrand' ) );
		self::row( __( 'Facebook page URL', 'aether-seo' ), self::text( 's[social][facebook_url]', $s['facebook_url'], 'regular-text', 'https://facebook.com/…' ) );
		self::end();
	}

	private static function tab_schema( $v, $shared ) {
		$s = $v['schema'];
		self::section( __( 'Who publishes this site', 'aether-seo' ), __( 'Search and AI engines use this to tie your content to a known organization or person.', 'aether-seo' ) );
		self::row(
			__( 'The site represents', 'aether-seo' ),
			self::select(
				's[schema][entity]',
				$s['entity'],
				array(
					'organization' => __( 'An organization', 'aether-seo' ),
					'person'       => __( 'A person', 'aether-seo' ),
				)
			)
		);
		self::row( __( 'Organization name', 'aether-seo' ), self::text( 's[schema][name]', $s['name'], 'regular-text', get_bloginfo( 'name' ) ) );
		self::row( __( 'Organization logo', 'aether-seo' ), self::media( 's[schema][logo]', (int) $s['logo'], 's[schema][logo_url]', (string) $s['logo_url'] ) . '<p class="description">' . esc_html__( 'Empty uses the theme\'s custom logo. Google wants a square image of at least 112 × 112 pixels.', 'aether-seo' ) . '</p>' );
		if ( ! $shared ) {
			$users = get_users(
				array(
					'capability' => 'edit_posts',
					'fields'     => array( 'ID', 'display_name' ),
					'number'     => 200,
				)
			);
			$opts  = array( 0 => __( '— Choose —', 'aether-seo' ) );
			foreach ( $users as $user ) {
				$opts[ $user->ID ] = $user->display_name;
			}
			self::row( __( 'Person', 'aether-seo' ), self::select( 's[schema][person_user]', (int) $s['person_user'], $opts ) . '<p class="description">' . esc_html__( 'When the site represents a person. Their profile biography and website are used.', 'aether-seo' ) . '</p>' );
		}
		self::row( __( 'Profiles (sameAs)', 'aether-seo' ), self::textarea( 's[schema][same_as]', $s['same_as'], 4 ) . '<p class="description">' . esc_html__( 'One URL per line: LinkedIn, Facebook, Instagram, YouTube, Wikipedia, Crunchbase, Google Business Profile…', 'aether-seo' ) . '</p>' );
		$types = array_combine( array_diff( Schema::ARTICLE_TYPES, array( 'none' ) ), array_diff( Schema::ARTICLE_TYPES, array( 'none' ) ) );
		self::row( __( 'Default article type', 'aether-seo' ), self::select( 's[schema][article]', $s['article'], $types ) );
		/**
		 * More schema settings.
		 *
		 * @param array $s       Schema settings.
		 * @param bool  $shared Values for more than one site.
		 */
		do_action( 'aether_seo_settings_schema', $s, $shared );
		self::end();
	}

	private static function tab_sitemaps( $v, $shared ) {
		$s = $v['sitemaps'];
		self::section( __( 'XML sitemaps', 'aether-seo' ), $shared ? '' : sprintf( '<a href="%1$s" target="_blank" rel="noopener">%1$s</a>', esc_url( \AetherSEO\Sitemaps\Sitemaps::index_url() ) ), true );
		$pts = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$pts[ $type->name ] = $type->labels->name;
		}
		$taxes = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$taxes[ $tax->name ] = $tax->labels->name;
		}
		self::row( __( 'Leave out post types', 'aether-seo' ), self::checkboxes( 's[sitemaps][exclude_pt]', (array) $s['exclude_pt'], $pts ) );
		self::row( __( 'Leave out taxonomies', 'aether-seo' ), self::checkboxes( 's[sitemaps][exclude_tax]', (array) $s['exclude_tax'], $taxes ) );
		self::row( __( 'Authors', 'aether-seo' ), self::checkbox( 's[sitemaps][authors]', $s['authors'], __( 'Add an author sitemap', 'aether-seo' ) ) );
		self::row( __( 'Images', 'aether-seo' ), self::checkbox( 's[sitemaps][images]', $s['images'], __( 'List each page\'s featured image', 'aether-seo' ) ) );
		self::row( __( 'URLs per sitemap', 'aether-seo' ), '<input type="number" min="10" max="50000" name="s[sitemaps][per_page]" value="' . esc_attr( $s['per_page'] ) . '" class="small-text" />' );
		self::row( __( 'Leave out posts', 'aether-seo' ), self::text( 's[sitemaps][exclude_ids]', $s['exclude_ids'], 'regular-text', '12, 34' ) . '<p class="description">' . esc_html__( 'Post IDs, comma separated (also left out of llms.txt). Noindexed posts are left out on their own.', 'aether-seo' ) . '</p>' );
		self::end();
	}

	private static function tab_llms( $v, $shared ) {
		$s = $v['llms'];
		self::section( __( 'llms.txt', 'aether-seo' ), $shared ? __( 'Each site serves its own /llms.txt built from its own content.', 'aether-seo' ) : sprintf( '<a href="%1$s" target="_blank" rel="noopener">%1$s</a> — %2$s', esc_url( \AetherSEO\Llms\Llms::url() ), esc_html__( 'a Markdown map of the site for AI assistants (llmstxt.org).', 'aether-seo' ) ), true );
		$pts = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$pts[ $type->name ] = $type->labels->name;
			}
		}
		self::row( __( 'Summary', 'aether-seo' ), self::textarea( 's[llms][summary]', $s['summary'], 2 ) . '<p class="description">' . esc_html__( 'One or two sentences on what the site is and who it serves. Empty uses the tagline.', 'aether-seo' ) . '</p>' );
		self::row( __( 'Details', 'aether-seo' ), self::textarea( 's[llms][intro]', $s['intro'], 5 ) . '<p class="description">' . esc_html__( 'Optional: services, areas served, how to contact you, what AI answers should know.', 'aether-seo' ) . '</p>' );
		self::row( __( 'Content to list', 'aether-seo' ), self::checkboxes( 's[llms][post_types]', (array) $s['post_types'], $pts, true ) . '<p class="description">' . esc_html__( 'Cornerstone content is listed first, under "Key pages".', 'aether-seo' ) . '</p>' );
		self::row( __( 'Items per section', 'aether-seo' ), '<input type="number" min="1" max="500" name="s[llms][max]" value="' . esc_attr( $s['max'] ) . '" class="small-text" />' );
		/**
		 * More llms.txt settings.
		 *
		 * @param array $s       llms settings.
		 * @param bool  $shared Values for more than one site.
		 */
		do_action( 'aether_seo_settings_llms', $s, $shared );
		self::end();
	}

	private static function tab_robots( $v, $shared ) {
		$s = $v['robots'];
		self::section( __( 'robots.txt', 'aether-seo' ), $shared ? '' : sprintf( '<a href="%1$s" target="_blank" rel="noopener">%1$s</a>', esc_url( home_url( '/robots.txt' ) ) ), true );
		if ( ! $shared && is_multisite() && ! is_main_site() && ! is_subdomain_install() ) {
			echo '<tr><td colspan="2"><div class="notice notice-info inline"><p>' . esc_html__( 'Crawlers only read robots.txt at the root of a domain, so on this network the main site\'s robots.txt is the one that counts. These rules only apply if this site has its own domain.', 'aether-seo' ) . '</p></div></td></tr>';
		}
		self::row( __( 'Rules', 'aether-seo' ), self::textarea( 's[robots][custom]', $s['custom'], 8, 'large-text code' ) . '<p class="description">' . esc_html__( 'Empty keeps WordPress\'s rules. The AI crawler rules and the sitemap line below are added after these.', 'aether-seo' ) . '</p>' );
		self::row( __( 'Sitemap line', 'aether-seo' ), self::checkbox( 's[robots][sitemap]', $s['sitemap'], __( 'Add Sitemap: with the sitemap URL', 'aether-seo' ) ) );
		/**
		 * More robots.txt settings.
		 *
		 * @param array $s       Robots settings.
		 * @param bool  $shared Values for more than one site.
		 */
		do_action( 'aether_seo_settings_robots', $s, $shared );
		self::end();

		self::section( __( 'AI crawlers', 'aether-seo' ), __( '"Search" crawlers fetch pages to answer and cite them in AI search: blocking them removes you from those answers. "Training" crawlers collect content to train models; blocking them does not affect AI search citations.', 'aether-seo' ) );
		$rows = '';
		foreach ( Robots::bots() as $agent => $info ) {
			$blocked = ! empty( $s['bots'][ $agent ] );
			$rows   .= '<tr><td><code>' . esc_html( $agent ) . '</code></td><td>' . esc_html( $info[0] ) . '</td><td>' . esc_html( 'search' === $info[1] ? __( 'AI search', 'aether-seo' ) : __( 'Training', 'aether-seo' ) ) . '</td><td><label><input type="checkbox" name="s[robots][bots][' . esc_attr( $agent ) . ']" value="1" data-purpose="' . esc_attr( $info[1] ) . '" ' . checked( $blocked, true, false ) . ' /> ' . esc_html__( 'Block', 'aether-seo' ) . '</label></td></tr>';
		}
		echo '<tr><td colspan="2"><p><button type="button" class="button" data-aether-bots="training">' . esc_html__( 'Block training crawlers only', 'aether-seo' ) . '</button> <button type="button" class="button" data-aether-bots="none">' . esc_html__( 'Allow all', 'aether-seo' ) . '</button></p>';
		echo '<table class="aether-bots"><thead><tr><th>' . esc_html__( 'User agent', 'aether-seo' ) . '</th><th>' . esc_html__( 'Company', 'aether-seo' ) . '</th><th>' . esc_html__( 'Purpose', 'aether-seo' ) . '</th><th></th></tr></thead><tbody>' . wp_kses( $rows, Admin::allowed_html() ) . '</tbody></table></td></tr>';
		self::end();
	}

	private static function tab_ai( $v, $shared ) {
		$s   = $v['ai'];
		$key = Crypto::decrypt( (string) $s['key'] );
		self::section( __( 'AI provider', 'aether-seo' ), __( 'Suggestions use your own API key and are billed by the provider to you. Requests go straight from this site to the provider.', 'aether-seo' ) );
		$opts = array();
		foreach ( Assistant::providers() as $id => $info ) {
			$opts[ $id ] = $info[0];
		}
		$site = isset( $opts['wordpress'] )
			? '<p class="description">' . sprintf(
				/* translators: %s: link to the Connectors screen. */
				esc_html__( 'WordPress (site AI settings) uses the provider connected in %s: no key is needed here. It is the default while no key is saved.', 'aether-seo' ),
				'<a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Settings → Connectors', 'aether-seo' ) . '</a>'
			) . '</p>'
			: '';
		self::row( __( 'Provider', 'aether-seo' ), self::select( 's[ai][provider]', Assistant::provider(), $opts ) . $site );
		$links = array();
		foreach ( Assistant::providers() as $id => $info ) {
			if ( 'wordpress' !== $id ) {
				$links[] = '<a href="' . esc_url( $info[2] ) . '" target="_blank" rel="noopener">' . esc_html( $info[0] ) . '</a>';
			}
		}
		self::row(
			__( 'API key', 'aether-seo' ),
			'<input type="password" autocomplete="off" name="s[ai][key]" value="" class="regular-text" placeholder="' . esc_attr( '' !== $key ? Crypto::mask( $key ) : '' ) . '" />'
			. ( '' !== $key ? ' <label><input type="checkbox" name="s[ai][clear_key]" value="1" /> ' . esc_html__( 'Remove key', 'aether-seo' ) . '</label>' : '' )
			. '<p class="description">' . esc_html__( 'Stored encrypted. Leave empty to keep the saved key. Get a key:', 'aether-seo' ) . ' ' . implode( ' · ', $links ) . '</p>'
		);
		$defaults = array();
		foreach ( Assistant::providers() as $info ) {
			if ( '' !== $info[1] ) {
				$defaults[] = $info[0] . ': ' . $info[1];
			}
		}
		self::row( __( 'Model', 'aether-seo' ), self::text( 's[ai][model]', $s['model'], 'regular-text' ) . '<p class="description">' . esc_html__( 'Empty uses the default:', 'aether-seo' ) . ' ' . esc_html( implode( ', ', $defaults ) ) . '. ' . esc_html__( 'A smaller model costs less per suggestion.', 'aether-seo' ) . '</p>' );
		/**
		 * More AI settings.
		 *
		 * @param array $s       AI settings.
		 * @param bool  $shared Values for more than one site.
		 */
		do_action( 'aether_seo_settings_ai', $s, $shared );
		self::end();
	}

	/* ---------- save ---------- */

	public static function save() {
		if ( ! current_user_can( 'aether_seo_settings' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'aether-seo' ), 403 );
		}
		check_admin_referer( 'aether_seo_settings' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';
		$in  = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? self::clean( wp_unslash( $_POST['s'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- self::clean() sanitizes every value.
		Options::update( self::posted( $tab, $in ) );
		wp_safe_redirect( admin_url( 'admin.php?page=aether-seo-settings&tab=' . $tab . '&saved=1' ) );
		exit;
	}

	/**
	 * Posted settings, cleaned before any tab's sanitizer sees them: every key and
	 * value is plain text (no tags, invalid UTF-8 or control characters; line breaks
	 * kept). A pasted verification <meta> tag keeps its content value. Each tab's
	 * sanitizer then validates its own fields.
	 *
	 * @param mixed $value Posted value, unslashed.
	 * @return mixed
	 */
	public static function clean( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ is_int( $key ) ? $key : sanitize_text_field( $key ) ] = self::clean( $item );
			}
			return $out;
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = preg_replace( '/<meta\s[^>]*\bcontent=(["\'])([^"\']*)\1[^>]*>/i', '$2', (string) $value );
		$value = wp_strip_all_tags( wp_pre_kses_less_than( wp_check_invalid_utf8( $value ) ) );
		return preg_replace( '/[^\P{C}\n\t]/u', '', $value );
	}

	/**
	 * One tab's values from cleaned posted fields, ready to save.
	 *
	 * @param string $tab Tab.
	 * @param array  $in  Posted settings, cleaned with clean().
	 * @return array Partial settings.
	 */
	public static function posted( $tab, array $in ) {
		// Module sanitizers read the stored values of what they keep (API keys, fields not on screen).
		Options::editing( true );
		$values = self::sanitize( $tab, $in, Options::all() );
		Options::editing( false );
		/**
		 * Filter a tab's values posted from the settings screen, before they are saved.
		 *
		 * @param array  $values Partial settings.
		 * @param string $tab    Tab.
		 */
		return (array) apply_filters( 'aether_seo_posted_settings', $values, $tab );
	}

	/**
	 * Clean one tab's posted values.
	 *
	 * @param string $tab     Tab.
	 * @param array  $in      Posted.
	 * @param array  $current Current settings (for the stored API key).
	 * @return array Partial settings.
	 */
	public static function sanitize( $tab, array $in, array $current ) {
		$text  = function ( $arr, $key, $fallback = '' ) {
			return isset( $arr[ $key ] ) && is_scalar( $arr[ $key ] ) ? sanitize_text_field( (string) $arr[ $key ] ) : $fallback;
		};
		$area  = function ( $arr, $key ) {
			return isset( $arr[ $key ] ) && is_scalar( $arr[ $key ] ) ? sanitize_textarea_field( (string) $arr[ $key ] ) : '';
		};
		$flag  = function ( $arr, $key ) {
			return empty( $arr[ $key ] ) ? 0 : 1;
		};
		$list  = function ( $arr, $key ) {
			return isset( $arr[ $key ] ) && is_array( $arr[ $key ] ) ? array_values( array_map( 'sanitize_key', array_keys( array_filter( $arr[ $key ] ) ) ) ) : array();
		};
		$out = array();
		switch ( $tab ) {
			case 'general':
				$mods = array();
				foreach ( array_keys( \AetherSEO\Core\Modules::catalog() ) as $slug ) {
					$mods[ $slug ] = isset( $in['modules'] ) ? $flag( (array) $in['modules'], $slug ) : 0;
				}
				$out['modules']      = $mods;
				$out['force_output'] = $flag( $in, 'force_output' );
				$out['staging']      = isset( $in['staging'] ) && in_array( $in['staging'], array( 'on', 'off' ), true ) ? $in['staging'] : 'auto';
				$out['redirects']    = array( 'auto_slug' => isset( $in['redirects'] ) ? $flag( (array) $in['redirects'], 'auto_slug' ) : 0 );
				$verify              = isset( $in['verify'] ) ? (array) $in['verify'] : array();
				$out['verify']       = array();
				foreach ( array( 'google', 'bing', 'yandex', 'pinterest', 'baidu' ) as $key ) {
					$out['verify'][ $key ] = Text::clean_or_shortcode( isset( $verify[ $key ] ) ? $verify[ $key ] : '', array( '\AetherSEO\Frontend\Head', 'verification_code' ) );
				}
				break;
			case 'titles':
				$sep              = $text( $in, 'separator', '-' );
				$out['separator'] = '' === $sep ? '-' : substr( $sep, 0, 8 );
				$out['pt']        = array();
				foreach ( isset( $in['pt'] ) ? (array) $in['pt'] : array() as $type => $row ) {
					if ( ! post_type_exists( $type ) || ! is_array( $row ) ) {
						continue;
					}
					$out['pt'][ $type ] = array(
						'title'         => $text( $row, 'title' ),
						'desc'          => $area( $row, 'desc' ),
						'noindex'       => $flag( $row, 'noindex' ),
						'schema'        => 'article' === $text( $row, 'schema' ) ? 'article' : 'webpage',
						'archive_title' => $text( $row, 'archive_title' ),
						'archive_desc'  => $area( $row, 'archive_desc' ),
					);
				}
				$out['tax'] = array();
				foreach ( isset( $in['tax'] ) ? (array) $in['tax'] : array() as $tax => $row ) {
					if ( ! taxonomy_exists( $tax ) || ! is_array( $row ) ) {
						continue;
					}
					$out['tax'][ $tax ] = array(
						'title'   => $text( $row, 'title' ),
						'desc'    => $area( $row, 'desc' ),
						'noindex' => $flag( $row, 'noindex' ),
					);
				}
				$sp             = isset( $in['special'] ) ? (array) $in['special'] : array();
				$g              = function ( $key ) use ( $sp ) {
					return isset( $sp[ $key ] ) && is_array( $sp[ $key ] ) ? $sp[ $key ] : array();
				};
				$out['special'] = array(
					'home'   => array(
						'title' => $text( $g( 'home' ), 'title' ),
						'desc'  => $area( $g( 'home' ), 'desc' ),
					),
					'search' => array( 'title' => $text( $g( 'search' ), 'title' ) ),
					'404'    => array( 'title' => $text( $g( '404' ), 'title' ) ),
					'author' => array(
						'title'   => $text( $g( 'author' ), 'title' ),
						'desc'    => $area( $g( 'author' ), 'desc' ),
						'noindex' => $flag( $g( 'author' ), 'noindex' ),
					),
					'date'   => array(
						'title'   => $text( $g( 'date' ), 'title' ),
						'noindex' => $flag( $g( 'date' ), 'noindex' ),
					),
				);
				break;
			case 'social':
				$s             = isset( $in['social'] ) ? (array) $in['social'] : array();
				$out['social'] = array(
					'og'            => $flag( $s, 'og' ),
					'twitter'       => $flag( $s, 'twitter' ),
					'default_image' => isset( $s['default_image'] ) ? absint( $s['default_image'] ) : 0,
					'image_url'     => Text::clean_or_shortcode( isset( $s['image_url'] ) ? $s['image_url'] : '', 'esc_url_raw' ),
					'twitter_site'  => Text::clean_or_shortcode(
						$text( $s, 'twitter_site' ),
						function ( $value ) {
							return ltrim( preg_replace( '/[^A-Za-z0-9_@]/', '', $value ), '@' );
						}
					),
					'facebook_url'  => Text::clean_or_shortcode( $text( $s, 'facebook_url' ), 'esc_url_raw' ),
				);
				break;
			case 'schema':
				$s             = isset( $in['schema'] ) ? (array) $in['schema'] : array();
				$same          = array();
				foreach ( preg_split( '/[\r\n]+/', $area( $s, 'same_as' ) ) as $line ) {
					$line = Text::clean_or_shortcode( $line, 'esc_url_raw' );
					if ( '' !== $line ) {
						$same[] = $line;
					}
				}
				$article       = $text( $s, 'article', 'Article' );
				$out['schema'] = array(
					'entity'      => 'person' === $text( $s, 'entity' ) ? 'person' : 'organization',
					'name'        => $text( $s, 'name' ),
					'logo'        => isset( $s['logo'] ) ? absint( $s['logo'] ) : 0,
					'logo_url'    => Text::clean_or_shortcode( isset( $s['logo_url'] ) ? $s['logo_url'] : '', 'esc_url_raw' ),
					'person_user' => isset( $s['person_user'] ) ? absint( $s['person_user'] ) : (int) $current['schema']['person_user'],
					'same_as'     => implode( "\n", $same ),
					'article'     => in_array( $article, Schema::ARTICLE_TYPES, true ) ? $article : 'Article',
				);
				break;
			case 'sitemaps':
				$s               = isset( $in['sitemaps'] ) ? (array) $in['sitemaps'] : array();
				$out['sitemaps'] = array(
					'exclude_pt'  => $list( $s, 'exclude_pt' ),
					'exclude_tax' => $list( $s, 'exclude_tax' ),
					'authors'     => $flag( $s, 'authors' ),
					'images'      => $flag( $s, 'images' ),
					'per_page'    => min( 50000, max( 10, isset( $s['per_page'] ) ? absint( $s['per_page'] ) : 1000 ) ),
					'exclude_ids' => implode( ', ', array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $text( $s, 'exclude_ids' ) ) ) ) ),
				);
				break;
			case 'llms':
				$s           = isset( $in['llms'] ) ? (array) $in['llms'] : array();
				$out['llms'] = array(
					'summary'    => $area( $s, 'summary' ),
					'intro'      => $area( $s, 'intro' ),
					'post_types' => $list( $s, 'post_types' ),
					'max'        => min( 500, max( 1, isset( $s['max'] ) ? absint( $s['max'] ) : 50 ) ),
				);
				break;
			case 'robots':
				$s    = isset( $in['robots'] ) ? (array) $in['robots'] : array();
				$bots = array();
				foreach ( array_keys( Robots::bots() ) as $agent ) {
					$bots[ $agent ] = isset( $s['bots'] ) && ! empty( $s['bots'][ $agent ] ) ? 1 : 0;
				}
				$custom        = isset( $s['custom'] ) && is_scalar( $s['custom'] ) ? (string) $s['custom'] : '';
				$out['robots'] = array(
					// robots.txt is plain text: keep the lines, drop tags and control characters.
					'custom'  => trim( preg_replace( '/[^\P{C}\n]/u', '', wp_strip_all_tags( str_replace( "\r", '', $custom ) ) ) ),
					'bots'    => $bots,
					'sitemap' => $flag( $s, 'sitemap' ),
				);
				break;
			case 'ai':
				$s         = isset( $in['ai'] ) ? (array) $in['ai'] : array();
				$provider  = $text( $s, 'provider', 'anthropic' );
				$key       = trim( $text( $s, 'key' ) );
				$stored    = (string) $current['ai']['key'];
				$out['ai'] = array(
					'provider' => isset( Assistant::providers()[ $provider ] ) ? $provider : 'anthropic',
					'key'      => ! empty( $s['clear_key'] ) ? '' : ( '' !== $key ? Crypto::encrypt( $key ) : $stored ),
					'model'    => Text::clean_or_shortcode(
						$text( $s, 'model' ),
						function ( $value ) {
							return preg_replace( '/[^A-Za-z0-9._:\/-]/', '', $value );
						}
					),
				);
				break;
		}
		/**
		 * Filter one tab's sanitized values.
		 *
		 * @param array  $out Partial settings.
		 * @param string $tab Tab.
		 * @param array  $in  Posted values, cleaned with clean().
		 */
		return (array) apply_filters( 'aether_seo_sanitize_settings', $out, $tab, self::clean( $in ) );
	}

	/* ---------- field helpers ---------- */

	public static function section( $title, $desc = '', $raw = false ) {
		echo '<div class="aether-section"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $desc ) {
			echo '<p class="description">' . ( $raw ? wp_kses_post( $desc ) : esc_html( $desc ) ) . '</p>';
		}
		echo '<table class="form-table" role="presentation">';
	}

	public static function end() {
		echo '</table></div>';
	}

	/**
	 * @param string $label Label.
	 * @param string $html  Field HTML (escaped by the helpers).
	 */
	public static function row( $label, $html ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . wp_kses( $html, Admin::allowed_html() ) . '</td></tr>';
	}

	public static function text( $name, $value, $class = 'large-text', $placeholder = '' ) {
		return '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="' . esc_attr( $class ) . '" placeholder="' . esc_attr( $placeholder ) . '" />' . self::rendered( $value );
	}

	public static function textarea( $name, $value, $rows = 2, $class = 'large-text' ) {
		return '<textarea name="' . esc_attr( $name ) . '" rows="' . (int) $rows . '" class="' . esc_attr( $class ) . '">' . esc_textarea( (string) $value ) . '</textarea>' . self::rendered( $value );
	}

	/**
	 * Under a field that holds a shortcode: what it prints on this site.
	 *
	 * @param mixed $value Saved value.
	 * @return string
	 */
	public static function rendered( $value ) {
		if ( is_network_admin() || ! is_string( $value ) || ! Text::has_shortcode( $value ) ) {
			return '';
		}
		$out = Text::plain( Options::render( $value ) );
		return '<p class="description aether-rendered"><span>' . esc_html__( 'On this site:', 'aether-seo' ) . '</span> ' . ( '' !== $out ? '<code>' . esc_html( $out ) . '</code>' : '<em>' . esc_html__( 'empty (the shortcode printed nothing)', 'aether-seo' ) . '</em>' ) . '</p>';
	}

	/**
	 * A color: a hex value, or a shortcode that prints one.
	 *
	 * @param string $name    Field name.
	 * @param string $value   Saved value.
	 * @param string $default Color when empty.
	 * @return string
	 */
	public static function color( $name, $value, $default ) {
		$hex = sanitize_hex_color( (string) $value );
		return '<span class="aether-color" data-aether-color><input type="color" value="' . esc_attr( $hex ? $hex : $default ) . '" aria-label="' . esc_attr__( 'Pick a color', 'aether-seo' ) . '" /> '
			. '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text code" placeholder="' . esc_attr( $default ) . '" /></span>'
			. '<p class="description">' . esc_html__( 'A hex color such as #1d4ed8, or a shortcode that prints one.', 'aether-seo' ) . '</p>' . self::rendered( $value );
	}

	public static function checkbox( $name, $value, $label ) {
		return '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( ! empty( $value ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * @param string $name     Field name.
	 * @param array  $selected Selected keys.
	 * @param array  $options  key => label.
	 * @param bool   $include  Checked = included (else checked = excluded).
	 * @return string
	 */
	public static function checkboxes( $name, array $selected, array $options, $include = false ) {
		$html = '';
		foreach ( $options as $key => $label ) {
			$html .= '<label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="1" ' . checked( in_array( $key, $selected, true ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		return $html;
	}

	public static function select( $name, $value, array $options ) {
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $label ) {
			$html .= '<option value="' . esc_attr( $key ) . '" ' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * An image from the media library, and (with $url_name) an image URL used
	 * when none is chosen, which may be a shortcode. Library images belong to
	 * one site, so the network screen keeps the URL only: choosing an image
	 * there fills in its URL.
	 *
	 * @param string $name     Field name of the attachment ID.
	 * @param int    $id       Attachment ID.
	 * @param string $url_name Field name of the URL ('' for no URL field).
	 * @param string $url      Saved URL.
	 * @return string
	 */
	public static function media( $name, $id, $url_name = '', $url = '' ) {
		$url_only = is_network_admin() && '' !== $url_name;
		$src      = ! $url_only && $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		if ( ! $src && '' !== $url_name ) {
			$shown = Text::has_shortcode( $url ) ? ( is_network_admin() ? '' : Options::render( $url ) ) : $url;
			$src   = Text::is_url( $shown ) ? trim( (string) $shown ) : '';
		}
		$html  = '<span class="aether-media-field" data-aether-media' . ( $url_only ? ' data-url-only' : '' ) . '>';
		$html .= $url_only ? '' : '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $id ? $id : '' ) . '" data-media-id />';
		$html .= '<img src="' . esc_url( $src ? $src : '' ) . '" alt="" style="max-width:80px;max-height:80px;vertical-align:middle;margin-right:8px;' . ( $src ? '' : 'display:none' ) . '" /> ';
		$html .= '<button type="button" class="button" data-aether-media-pick>' . esc_html__( 'Choose image', 'aether-seo' ) . '</button> ';
		$html .= '<button type="button" class="button-link" data-aether-media-clear>' . esc_html__( 'Remove', 'aether-seo' ) . '</button>';
		if ( '' !== $url_name ) {
			$html .= '<label class="aether-media-url"><span>' . esc_html( $url_only ? __( 'Image URL', 'aether-seo' ) : __( 'Or an image URL', 'aether-seo' ) ) . '</span>';
			$html .= '<input type="text" name="' . esc_attr( $url_name ) . '" value="' . esc_attr( (string) $url ) . '" class="large-text code" placeholder="https://… or [shortcode]" data-media-url /></label>';
			$html .= '<span class="description">' . esc_html( $url_only ? __( 'Each site loads this URL. A shortcode that prints a URL gives every site its own image.', 'aether-seo' ) : __( 'Used when no image is chosen above. A shortcode that prints a URL works too.', 'aether-seo' ) ) . '</span>' . self::rendered( $url );
		}
		return $html . '</span>';
	}
}
