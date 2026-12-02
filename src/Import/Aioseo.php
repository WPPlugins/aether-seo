<?php
/**
 * All in One SEO (version 4 and later): post and term data live in its own
 * tables (aioseo_posts, aioseo_terms), settings in the aioseo_options JSON,
 * redirects (Pro) in aioseo_redirects.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

defined( 'ABSPATH' ) || exit;

class Aioseo extends Source {

	const VARS = array(
		'post_title'           => 'title',
		'site_title'           => 'sitename',
		'tagline'              => 'tagline',
		'separator_sa'         => 'sep',
		'post_excerpt'         => 'excerpt',
		'post_excerpt_only'    => 'excerpt',
		'post_content'         => 'excerpt',
		'category_title'       => 'category',
		'taxonomy_title'       => 'term',
		'taxonomy_description' => 'term_description',
		'author_name'          => 'author',
		'author_bio'           => 'author_bio',
		'post_date'            => 'date',
		'current_year'         => 'currentyear',
		'page_number'          => 'page',
		'search_term'          => 'search',
		'archive_title'        => 'term',
		'parent_title'         => 'parent_title',
	);

	public function name() {
		return 'All in One SEO';
	}

	public function plugin_file() {
		return 'all-in-one-seo-pack/all_in_one_seo_pack.php';
	}

	public function active() {
		return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' );
	}

	protected function post_keys() {
		return array();
	}

	/**
	 * @param string $template AIOSEO template ("#post_title #separator_sa #site_title").
	 * @return string
	 */
	public static function vars( $template ) {
		return trim( preg_replace( '/\s{2,}/', ' ', Importer::convert_vars( $template, self::VARS, '/#([a-z_]+)/i' ) ) );
	}

	/**
	 * @param string $name Short table name.
	 * @return string Table, or '' when it does not exist.
	 */
	private function table( $name ) {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_' . $name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $table : '';
	}

	public function count_posts() {
		global $wpdb;
		$table = $this->table( 'posts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		return $table ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(keyphrases,'') <> '' OR COALESCE(canonical_url,'') <> '' OR robots_noindex = 1 OR COALESCE(og_title,'') <> ''", $table ) ) : 0;
	}

	public function post_ids( $offset, $limit ) {
		global $wpdb;
		$table = $this->table( 'posts' );
		if ( ! $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(keyphrases,'') <> '' OR COALESCE(canonical_url,'') <> '' OR robots_noindex = 1 OR COALESCE(og_title,'') <> '' ORDER BY post_id ASC LIMIT %d, %d", $table, (int) $offset, (int) $limit ) );
		return array_map( 'intval', $ids );
	}

	public function post_values( $post_id ) {
		global $wpdb;
		$table = $this->table( 'posts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		$row = $table ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $table, $post_id ), ARRAY_A ) : null;
		if ( ! $row ) {
			return array();
		}
		$g       = function ( $key ) use ( $row ) {
			return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : '';
		};
		$phrases = json_decode( $g( 'keyphrases' ), true );
		$focus   = isset( $phrases['focus']['keyphrase'] ) ? sanitize_text_field( (string) $phrases['focus']['keyphrase'] ) : '';
		$related = array();
		foreach ( isset( $phrases['additional'] ) ? (array) $phrases['additional'] : array() as $extra ) {
			if ( isset( $extra['keyphrase'] ) && '' !== trim( (string) $extra['keyphrase'] ) ) {
				$related[] = sanitize_text_field( (string) $extra['keyphrase'] );
			}
		}
		$primary = json_decode( $g( 'primary_term' ), true );
		$default = '' === $g( 'robots_default' ) || '1' === $g( 'robots_default' );
		$tw_og   = '1' === $g( 'twitter_use_og' );
		return array(
			'_aether_title'            => self::vars( $g( 'title' ) ),
			'_aether_desc'             => self::vars( $g( 'description' ) ),
			'_aether_focus'            => $focus,
			'_aether_focus_related'    => implode( ', ', array_slice( $related, 0, 4 ) ),
			'_aether_canonical'        => esc_url_raw( $g( 'canonical_url' ) ),
			'_aether_noindex'          => $default ? '' : ( '1' === $g( 'robots_noindex' ) ? '1' : 'index' ),
			'_aether_nofollow'         => ! $default && '1' === $g( 'robots_nofollow' ) ? '1' : '',
			'_aether_og_title'         => self::vars( $g( 'og_title' ) ),
			'_aether_og_desc'          => self::vars( $g( 'og_description' ) ),
			'_aether_og_image'         => esc_url_raw( $g( 'og_image_custom_url' ) ),
			'_aether_tw_title'         => $tw_og ? '' : self::vars( $g( 'twitter_title' ) ),
			'_aether_tw_desc'          => $tw_og ? '' : self::vars( $g( 'twitter_description' ) ),
			'_aether_cornerstone'      => '1' === $g( 'pillar_content' ) ? '1' : '',
			'_aether_primary_category' => isset( $primary['category'] ) && absint( $primary['category'] ) ? (string) absint( $primary['category'] ) : '',
		);
	}

	/** @return array The aioseo_options JSON. */
	private function options() {
		$raw = get_option( 'aioseo_options', '' );
		$opt = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		return is_array( $opt ) ? $opt : array();
	}

	public function has_settings() {
		return (bool) $this->options();
	}

	public function import_settings() {
		$o   = $this->options();
		$get = function ( $path ) use ( $o ) {
			$v = $o;
			foreach ( explode( '.', $path ) as $k ) {
				if ( ! is_array( $v ) || ! isset( $v[ $k ] ) ) {
					return '';
				}
				$v = $v[ $k ];
			}
			return $v;
		};
		$str = function ( $path ) use ( $get ) {
			$v = $get( $path );
			return is_scalar( $v ) ? (string) $v : '';
		};
		$out = array(
			'separator' => html_entity_decode( $str( 'searchAppearance.global.separator' ), ENT_QUOTES, 'UTF-8' ),
			'pt'        => array(),
			'tax'       => array(),
			'special'   => array(
				'home' => array(
					'title' => self::vars( $str( 'searchAppearance.global.siteTitle' ) ),
					'desc'  => self::vars( $str( 'searchAppearance.global.metaDescription' ) ),
				),
			),
		);
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			$base               = 'searchAppearance.postTypes.' . $type;
			$show               = $get( $base . '.show' );
			$out['pt'][ $type ] = array(
				'title'   => self::vars( $str( $base . '.title' ) ),
				'desc'    => self::vars( $str( $base . '.metaDescription' ) ),
				'noindex' => '' === $show ? null : ( $show ? 0 : 1 ),
			);
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			$base              = 'searchAppearance.taxonomies.' . $tax;
			$show              = $get( $base . '.show' );
			$out['tax'][ $tax ] = array(
				'title'   => self::vars( $str( $base . '.title' ) ),
				'desc'    => self::vars( $str( $base . '.metaDescription' ) ),
				'noindex' => '' === $show ? null : ( $show ? 0 : 1 ),
			);
		}
		$profiles      = $get( 'social.profiles.urls' );
		$out['schema'] = array(
			'entity'  => 'person' === $str( 'searchAppearance.global.schema.siteRepresents' ) ? 'person' : 'organization',
			'name'    => $str( 'searchAppearance.global.schema.organizationName' ),
			'logo'    => attachment_url_to_postid( $str( 'searchAppearance.global.schema.organizationLogo' ) ) ?: null,
			'same_as' => is_array( $profiles ) ? implode( "\n", array_filter( array_map( 'esc_url_raw', $profiles ) ) ) : '',
		);
		$out['social'] = array(
			'twitter_site' => ltrim( $str( 'social.twitter.general.username' ), '@' ),
			'facebook_url' => is_array( $profiles ) && isset( $profiles['facebookPageUrl'] ) ? esc_url_raw( (string) $profiles['facebookPageUrl'] ) : '',
		);
		$out['verify'] = array(
			'google'    => $str( 'webmasterTools.google' ),
			'bing'      => $str( 'webmasterTools.bing' ),
			'yandex'    => $str( 'webmasterTools.yandex' ),
			'baidu'     => $str( 'webmasterTools.baidu' ),
			'pinterest' => $str( 'webmasterTools.pinterest' ),
		);
		return $this->save_settings( self::compact( $out ) );
	}

	public function count_terms() {
		global $wpdb;
		$table = $this->table( 'terms' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		return $table ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR robots_noindex = 1", $table ) ) : 0;
	}

	public function term_values( $offset, $limit ) {
		global $wpdb;
		$table = $this->table( 'terms' );
		if ( ! $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR robots_noindex = 1 ORDER BY term_id ASC LIMIT %d, %d", $table, (int) $offset, (int) $limit ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$default                       = ! isset( $row['robots_default'] ) || '1' === (string) $row['robots_default'];
			$out[ (int) $row['term_id'] ] = array(
				'_aether_title'     => self::vars( (string) $row['title'] ),
				'_aether_desc'      => self::vars( (string) $row['description'] ),
				'_aether_noindex'   => $default ? '' : ( '1' === (string) $row['robots_noindex'] ? '1' : 'index' ),
				'_aether_canonical' => esc_url_raw( isset( $row['canonical_url'] ) ? (string) $row['canonical_url'] : '' ),
				'_aether_og_image'  => esc_url_raw( isset( $row['og_image_custom_url'] ) ? (string) $row['og_image_custom_url'] : '' ),
			);
		}
		return $out;
	}

	public function count_redirects() {
		global $wpdb;
		$table = $this->table( 'redirects' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		return $table ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE enabled = 1', $table ) ) : 0;
	}

	public function redirects( $offset, $limit ) {
		global $wpdb;
		$table = $this->table( 'redirects' );
		if ( ! $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT source_url, target_url, type, regex FROM %i WHERE enabled = 1 ORDER BY id ASC LIMIT %d, %d', $table, (int) $offset, (int) $limit ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$regex = ! empty( $row->regex );
			$out[] = array(
				'source' => $regex ? (string) $row->source_url : '/' . ltrim( (string) $row->source_url, '/' ),
				'target' => (string) $row->target_url,
				'code'   => (int) $row->type,
				'type'   => $regex ? 'regex' : 'exact',
			);
		}
		return $out;
	}
}
