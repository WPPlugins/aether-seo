<?php
/**
 * Settings: one array option per site. Text values may hold shortcodes,
 * rendered for the site when its settings are read.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Core;

defined( 'ABSPATH' ) || exit;

class Options {

	const OPTION = 'aether_seo';

	/** @var array|null Effective settings for the current blog. */
	private static $cache = null;

	/** @var int Blog the cache belongs to. */
	private static $cache_blog = 0;

	/** @var array|null The same with shortcodes rendered. */
	private static $rendered = null;

	/** @var int Blog the rendered cache belongs to. */
	private static $rendered_blog = 0;

	/** @var bool A settings screen is showing or saving the settings. */
	private static $editing = false;

	/** @var bool Shortcodes in the settings are being rendered. */
	private static $rendering = false;

	/** @return array Factory defaults. */
	public static function defaults() {
		$defaults = array(
			'modules'      => array(
				'head'      => 1,
				'schema'    => 1,
				'sitemaps'  => 1,
				'llms'      => 1,
				'robots'    => 1,
				'redirects' => 1,
				'analysis'  => 1,
				'ai'         => 1,
				'speed'      => 1,
				'blocks'     => 1,
				'links'      => 1,
				'ai_traffic' => 1,
				'markdown'   => 1,
				'indexnow'   => 0, // Calls an outside service: off until switched on.
			),
			'separator'    => '-',
			'force_output' => 0, // Print meta even while another SEO plugin is active.
			'staging'      => 'auto', // auto|on|off: keep crawlers out of staging copies.
			'pt'           => array(), // post type => title, desc, noindex, schema. Filled by pt().
			'tax'          => array(), // taxonomy => title, desc, noindex.
			'special'      => array(
				'home'   => array(
					'title' => '%sitename% %sep% %tagline%',
					'desc'  => '%tagline%',
				),
				/* translators: %s: the %search% variable (the search phrase). */
				'search' => array( 'title' => sprintf( __( 'Search results for "%s"', 'aether-seo' ), '%search%' ) . ' %sep% %sitename%' ),
				'404'    => array( 'title' => __( 'Page not found', 'aether-seo' ) . ' %sep% %sitename%' ),
				'author' => array(
					'title'   => '%author% %sep% %sitename%',
					'desc'    => '%author_bio%',
					'noindex' => 0,
				),
				'date'   => array(
					'title'   => '%date% %sep% %sitename%',
					'noindex' => 1,
				),
			),
			'social'       => array(
				'og'            => 1,
				'twitter'       => 1,
				'default_image' => 0,
				'image_url'     => '', // Used when no image is chosen: a URL, or a shortcode that prints one.
				'twitter_site'  => '',
				'facebook_url'  => '',
			),
			'schema'       => array(
				'entity'      => 'organization', // organization|person.
				'name'        => '',
				'logo'        => 0,
				'logo_url'    => '', // Used when no logo is chosen: a URL, or a shortcode that prints one.
				'person_user' => 0,
				'same_as'     => '',
				'article'     => 'Article',
			),
			'sitemaps'     => array(
				'exclude_pt'  => array( 'attachment' ),
				'exclude_tax' => array( 'post_format' ),
				'authors'     => 0,
				'images'      => 1,
				'per_page'    => 1000,
				'exclude_ids' => '',
			),
			'llms'         => array(
				'post_types' => array( 'page', 'post' ),
				'max'        => 50,
				'summary'    => '',
				'intro'      => '',
			),
			'robots'       => array(
				'custom'     => '',
				'bots'       => array(), // user agent => block.
				'sitemap'    => 1,
			),
			'verify'       => array(
				'google'    => '',
				'bing'      => '',
				'yandex'    => '',
				'pinterest' => '',
				'baidu'     => '',
			),
			'redirects'    => array(
				'auto_slug' => 1,
			),
			'ai'           => array(
				'provider' => 'anthropic',
				'key'      => '',
				'model'    => '',
			),
			'ai_traffic'   => array(
				'beacon' => 1, // Count visits from AI answers with a small script (works behind page caches).
			),
			'markdown'     => array(
				'llms'      => 1, // llms.txt links the .md copies.
				'negotiate' => 0, // Accept: text/markdown at the normal URL.
			),
			'speed'        => array(
				'key'           => '',
				'fixes'         => array(), // fix => 1, applied by SpeedFixes.
				'defer_exclude' => '',
			),
		);
		/**
		 * Filter the factory defaults (settings added by other code).
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters( 'aether_seo_defaults', $defaults );
	}

	/**
	 * Default per-post-type settings.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	public static function pt_defaults( $type ) {
		return array(
			'title'   => '%title% %sep% %sitename%',
			'desc'    => '%excerpt%',
			'noindex' => 0,
			'schema'  => 'post' === $type ? 'article' : 'webpage',
		);
	}

	/**
	 * Default per-taxonomy settings.
	 *
	 * @param string $tax Taxonomy.
	 * @return array
	 */
	public static function tax_defaults( $tax ) {
		return array(
			'title'   => '%term% %sep% %sitename%',
			'desc'    => '%term_description%',
			'noindex' => 'post_format' === $tax ? 1 : 0,
		);
	}

	/**
	 * Effective settings for the current site, with shortcodes in text values
	 * rendered for this site. Settings screens see the saved text instead.
	 *
	 * @return array
	 */
	public static function all() {
		// Plugins and themes register shortcodes during init, at any priority: until WordPress has
		// finished loading (wp_loaded), while a screen edits the settings, and while a shortcode in
		// them runs (it may read the settings too), the saved text.
		if ( self::$editing || self::$rendering || ! did_action( 'wp_loaded' ) ) {
			return self::raw();
		}
		$blog = get_current_blog_id();
		if ( null !== self::$rendered && self::$rendered_blog === $blog ) {
			return self::$rendered;
		}
		self::$rendering     = true;
		$rendered            = self::render( self::raw() );
		self::$rendering     = false;
		self::$rendered      = $rendered;
		self::$rendered_blog = $blog;
		return self::$rendered;
	}

	/**
	 * The current site's settings as saved (shortcodes not rendered), defaults filled in.
	 *
	 * @return array
	 */
	public static function raw() {
		$blog = get_current_blog_id();
		if ( null !== self::$cache && self::$cache_blog === $blog ) {
			return self::$cache;
		}
		/**
		 * Filter the saved settings before the defaults fill the gaps.
		 *
		 * @param array $values Settings as stored for this site.
		 */
		$values           = (array) apply_filters( 'aether_seo_stored_settings', (array) get_option( self::OPTION, array() ) );
		self::$cache      = self::merge( self::defaults(), $values );
		self::$cache_blog = $blog;
		return self::$cache;
	}

	/**
	 * While a settings screen shows or saves settings, all() and get() return
	 * the saved text (shortcodes not rendered).
	 *
	 * @param bool $on Editing.
	 */
	public static function editing( $on ) {
		self::$editing = (bool) $on;
		self::flush();
	}

	/**
	 * Render shortcodes in every text value that has one.
	 *
	 * @param mixed $value Settings or one value.
	 * @return mixed
	 */
	public static function render( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'render' ), $value );
		}
		return is_string( $value ) ? Text::shortcodes( $value ) : $value;
	}

	/**
	 * Read one setting by dotted path, e.g. get( 'social.og' ).
	 *
	 * @param string $path    Dotted path.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $path, $default = null ) {
		$value = self::all();
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $default;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/**
	 * Settings for one post type, defaults filled in.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	public static function pt( $type ) {
		$saved = self::get( 'pt.' . $type, array() );
		return array_merge( self::pt_defaults( $type ), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Settings for one taxonomy, defaults filled in.
	 *
	 * @param string $tax Taxonomy.
	 * @return array
	 */
	public static function tax( $tax ) {
		$saved = self::get( 'tax.' . $tax, array() );
		return array_merge( self::tax_defaults( $tax ), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Save the site's settings (merged over what is stored).
	 *
	 * @param array $values Partial settings.
	 */
	public static function update( array $values ) {
		/**
		 * Filter settings about to be saved for this site.
		 *
		 * @param array $values Partial settings.
		 */
		$values = (array) apply_filters( 'aether_seo_update_settings', $values );
		update_option( self::OPTION, self::merge( (array) get_option( self::OPTION, array() ), $values ), true );
		self::flush();
	}

	/**
	 * Replace the site's settings outright (settings import).
	 *
	 * @param array $values Full settings.
	 */
	public static function replace_all( array $values ) {
		update_option( self::OPTION, self::merge( self::defaults(), $values ), true );
		/**
		 * After the site's settings were replaced outright.
		 */
		do_action( 'aether_seo_settings_replaced' );
		self::flush();
	}

	/** Forget the cached settings (after a save or a blog switch). */
	public static function flush() {
		self::$cache    = null;
		self::$rendered = null;
	}

	/**
	 * Recursive merge where $over wins; lists (numeric arrays) and empty
	 * arrays are replaced, not merged (an emptied list must save as empty).
	 *
	 * @param array $base Base.
	 * @param array $over Overrides.
	 * @return array
	 */
	public static function merge( array $base, array $over ) {
		foreach ( $over as $key => $value ) {
			if ( is_array( $value ) && array() !== $value && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! self::is_list( $value ) && ! self::is_list( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * @param array $arr Array.
	 * @return bool True for a non-empty list.
	 */
	private static function is_list( array $arr ) {
		return array() !== $arr && array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
