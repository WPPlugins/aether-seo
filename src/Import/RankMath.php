<?php
/**
 * Rank Math (free and Pro).
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

defined( 'ABSPATH' ) || exit;

class RankMath extends Source {

	const VARS = array(
		'title'            => 'title',
		'sitename'         => 'sitename',
		'sitedesc'         => 'tagline',
		'sep'              => 'sep',
		'excerpt'          => 'excerpt',
		'excerpt_only'     => 'excerpt',
		'seo_description'  => 'excerpt',
		'category'         => 'category',
		'primary_category' => 'category',
		'term'             => 'term',
		'term_description' => 'term_description',
		'name'             => 'author',
		'user_description' => 'author_bio',
		'date'             => 'date',
		'modified'         => 'modified',
		'search_query'     => 'search',
		'page'             => 'page',
		'pagenumber'       => 'page',
		'pt_plural'        => 'pt_plural',
		'pt_single'        => 'pt_singular',
		'focuskw'          => 'focus_keyword',
		'keywords'         => 'focus_keyword',
		'currentyear'      => 'currentyear',
		'parent_title'     => 'parent_title',
	);

	public function name() {
		return 'Rank Math';
	}

	public function plugin_file() {
		return 'seo-by-rank-math/rank-math.php';
	}

	public function active() {
		return defined( 'RANK_MATH_VERSION' );
	}

	protected function post_keys() {
		return array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url', 'rank_math_robots', 'rank_math_facebook_title', 'rank_math_facebook_description', 'rank_math_facebook_image', 'rank_math_twitter_title', 'rank_math_twitter_description', 'rank_math_pillar_content', 'rank_math_primary_category', 'rank_math_rich_snippet' );
	}

	/**
	 * @param string $template Rank Math template.
	 * @return string
	 */
	public static function vars( $template ) {
		return Importer::convert_vars( $template, self::VARS, '/%([a-z_]+)(?:\([^)]*\))?%/i' );
	}

	/**
	 * @param mixed $robots Stored robots list.
	 * @return array noindex ('1'|'index'|''), nofollow ('1'|'').
	 */
	private static function robots( $robots ) {
		$robots = is_array( $robots ) ? $robots : maybe_unserialize( $robots );
		$robots = is_array( $robots ) ? array_map( 'strval', $robots ) : array();
		return array(
			in_array( 'noindex', $robots, true ) ? '1' : ( in_array( 'index', $robots, true ) ? 'index' : '' ),
			in_array( 'nofollow', $robots, true ) ? '1' : '',
		);
	}

	public function post_values( $post_id ) {
		$m       = function ( $key ) use ( $post_id ) {
			$v = get_post_meta( $post_id, 'rank_math_' . $key, true );
			return is_scalar( $v ) ? (string) $v : '';
		};
		$robots  = self::robots( get_post_meta( $post_id, 'rank_math_robots', true ) );
		$words   = array_values( array_filter( array_map( 'trim', explode( ',', $m( 'focus_keyword' ) ) ) ) );
		$focus   = $words ? $words[0] : '';
		$snippet = $m( 'rich_snippet' );
		$article = '';
		if ( 'off' === $snippet ) {
			$article = 'none';
		} elseif ( 'article' === $snippet ) {
			$article = preg_replace( '/[^A-Za-z]/', '', $m( 'snippet_article_type' ) );
		}
		return array(
			'_aether_title'            => self::vars( $m( 'title' ) ),
			'_aether_desc'             => self::vars( $m( 'description' ) ),
			'_aether_focus'            => $focus,
			'_aether_focus_related'    => implode( ', ', array_slice( $words, 1, 4 ) ),
			'_aether_canonical'        => esc_url_raw( $m( 'canonical_url' ) ),
			'_aether_noindex'          => $robots[0],
			'_aether_nofollow'         => $robots[1],
			'_aether_og_title'         => self::vars( $m( 'facebook_title' ) ),
			'_aether_og_desc'          => self::vars( $m( 'facebook_description' ) ),
			'_aether_og_image'         => esc_url_raw( $m( 'facebook_image' ) ),
			'_aether_tw_title'         => 'on' === $m( 'twitter_use_facebook' ) ? '' : self::vars( $m( 'twitter_title' ) ),
			'_aether_tw_desc'          => 'on' === $m( 'twitter_use_facebook' ) ? '' : self::vars( $m( 'twitter_description' ) ),
			'_aether_cornerstone'      => 'on' === $m( 'pillar_content' ) ? '1' : '',
			'_aether_primary_category' => absint( $m( 'primary_category' ) ) ? (string) absint( $m( 'primary_category' ) ) : '',
			'_aether_article_type'     => $article,
		);
	}

	public function has_settings() {
		return is_array( get_option( 'rank-math-options-titles' ) );
	}

	public function import_settings() {
		$titles  = (array) get_option( 'rank-math-options-titles', array() );
		$general = (array) get_option( 'rank-math-options-general', array() );
		$t       = function ( $key ) use ( $titles ) {
			return isset( $titles[ $key ] ) && is_scalar( $titles[ $key ] ) ? (string) $titles[ $key ] : '';
		};
		$g       = function ( $key ) use ( $general ) {
			return isset( $general[ $key ] ) && is_scalar( $general[ $key ] ) ? (string) $general[ $key ] : '';
		};
		$noindex = function ( $prefix ) use ( $titles ) {
			if ( empty( $titles[ $prefix . '_custom_robots' ] ) || 'on' !== $titles[ $prefix . '_custom_robots' ] ) {
				return null;
			}
			return self::robots( isset( $titles[ $prefix . '_robots' ] ) ? $titles[ $prefix . '_robots' ] : array() )[0] === '1' ? 1 : 0;
		};
		$out = array(
			'separator' => html_entity_decode( $t( 'title_separator' ), ENT_QUOTES, 'UTF-8' ),
			'pt'        => array(),
			'tax'       => array(),
			'special'   => array(
				'home'   => array(
					'title' => self::vars( $t( 'homepage_title' ) ),
					'desc'  => self::vars( $t( 'homepage_description' ) ),
				),
				'search' => array( 'title' => self::vars( $t( 'search_title' ) ) ),
				'404'    => array( 'title' => self::vars( $t( '404_title' ) ) ),
				'author' => array(
					'title'   => self::vars( $t( 'author_archive_title' ) ),
					'desc'    => self::vars( $t( 'author_archive_description' ) ),
					'noindex' => 'on' === $t( 'disable_author_archives' ) ? 1 : $noindex( 'author' ),
				),
				'date'   => array(
					'title'   => self::vars( $t( 'date_archive_title' ) ),
					'noindex' => 'on' === $t( 'disable_date_archives' ) ? 1 : $noindex( 'date' ),
				),
			),
		);
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			$out['pt'][ $type ] = array(
				'title'         => self::vars( $t( 'pt_' . $type . '_title' ) ),
				'desc'          => self::vars( $t( 'pt_' . $type . '_description' ) ),
				'noindex'       => $noindex( 'pt_' . $type ),
				'archive_title' => self::vars( $t( 'pt_' . $type . '_archive_title' ) ),
				'archive_desc'  => self::vars( $t( 'pt_' . $type . '_archive_description' ) ),
			);
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			$out['tax'][ $tax ] = array(
				'title'   => self::vars( $t( 'tax_' . $tax . '_title' ) ),
				'desc'    => self::vars( $t( 'tax_' . $tax . '_description' ) ),
				'noindex' => $noindex( 'tax_' . $tax ),
			);
		}
		$person        = 'person' === $t( 'knowledgegraph_type' );
		$same          = array_merge( array( $t( 'social_url_facebook' ) ), preg_split( '/[\r\n]+/', $t( 'social_additional_profiles' ) ) );
		$out['schema'] = array(
			'entity'  => $person ? 'person' : 'organization',
			'name'    => $t( 'knowledgegraph_name' ),
			'logo'    => absint( $t( 'knowledgegraph_logo_id' ) ) ?: null,
			'same_as' => implode( "\n", array_filter( array_map( 'trim', $same ) ) ),
		);
		$out['social'] = array(
			'default_image' => absint( $t( 'open_graph_image_id' ) ) ?: null,
			'twitter_site'  => $t( 'twitter_author_names' ),
			'facebook_url'  => esc_url_raw( $t( 'social_url_facebook' ) ),
		);
		$out['verify'] = array(
			'google'    => $g( 'google_verify' ),
			'bing'      => $g( 'bing_verify' ),
			'yandex'    => $g( 'yandex_verify' ),
			'baidu'     => $g( 'baidu_verify' ),
			'pinterest' => $g( 'pinterest_verify' ),
		);
		return $this->save_settings( self::compact( $out ) );
	}

	/** @return int[] Terms with Rank Math data. */
	private function term_ids( $offset = 0, $limit = 0 ) {
		global $wpdb;
		$sql = "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ('rank_math_title','rank_math_description','rank_math_robots','rank_math_canonical_url','rank_math_facebook_image') AND meta_value <> '' ORDER BY term_id ASC";
		if ( $limit ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- static SQL plus prepared limits.
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql . ' LIMIT %d, %d', $offset, $limit ) ) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- static SQL.
		return array_map( 'intval', $wpdb->get_col( $sql ) );
	}

	public function count_terms() {
		return count( $this->term_ids() );
	}

	public function term_values( $offset, $limit ) {
		$out = array();
		foreach ( $this->term_ids( $offset, $limit ) as $term_id ) {
			$m               = function ( $key ) use ( $term_id ) {
				$v = get_term_meta( $term_id, 'rank_math_' . $key, true );
				return is_scalar( $v ) ? (string) $v : '';
			};
			$robots          = self::robots( get_term_meta( $term_id, 'rank_math_robots', true ) );
			$out[ $term_id ] = array(
				'_aether_title'     => self::vars( $m( 'title' ) ),
				'_aether_desc'      => self::vars( $m( 'description' ) ),
				'_aether_noindex'   => $robots[0],
				'_aether_canonical' => esc_url_raw( $m( 'canonical_url' ) ),
				'_aether_og_image'  => esc_url_raw( $m( 'facebook_image' ) ),
			);
		}
		return $out;
	}

	/** @return string Redirections table, or '' when it does not exist. */
	private function table() {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $table : '';
	}

	public function count_redirects() {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		return $table ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'active'", $table ) ) : 0;
	}

	public function redirects( $offset, $limit ) {
		global $wpdb;
		$table = $this->table();
		if ( ! $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to, header_code FROM %i WHERE status = 'active' ORDER BY id ASC LIMIT %d, %d", $table, $offset, $limit ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$sources = maybe_unserialize( $row->sources );
			if ( ! is_array( $sources ) ) {
				continue;
			}
			foreach ( $sources as $src ) {
				if ( empty( $src['pattern'] ) ) {
					continue;
				}
				$pattern    = (string) $src['pattern'];
				$comparison = isset( $src['comparison'] ) ? (string) $src['comparison'] : 'exact';
				$quoted     = preg_quote( ltrim( $pattern, '/' ), '@' );
				$regex      = array(
					'regex'    => $pattern,
					'contains' => '.*' . $quoted . '.*',
					'start'    => '^/?' . $quoted,
					'end'      => $quoted . '$',
				);
				$out[] = array(
					'source' => isset( $regex[ $comparison ] ) ? $regex[ $comparison ] : '/' . ltrim( $pattern, '/' ),
					'target' => (string) $row->url_to,
					'code'   => (int) $row->header_code,
					'type'   => isset( $regex[ $comparison ] ) ? 'regex' : 'exact',
				);
			}
		}
		return $out;
	}
}
