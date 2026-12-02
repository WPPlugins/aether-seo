<?php
/**
 * SEOPress (free and Pro): post and term meta prefixed _seopress_, settings
 * in seopress_titles_option_name, seopress_social_option_name and
 * seopress_advanced_option_name, redirects (Pro) as post meta and as
 * seopress_404 posts.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

defined( 'ABSPATH' ) || exit;

class SeoPress extends Source {

	const VARS = array(
		'post_title'         => 'title',
		'sitetitle'          => 'sitename',
		'sitename'           => 'sitename',
		'tagline'            => 'tagline',
		'sep'                => 'sep',
		'post_excerpt'       => 'excerpt',
		'post_content'       => 'excerpt',
		'_category_title'    => 'category',
		'post_category'      => 'category',
		'term_title'         => 'term',
		'term_description'   => 'term_description',
		'post_author'        => 'author',
		'author_bio'         => 'author_bio',
		'post_date'          => 'date',
		'post_modified_date' => 'modified',
		'current_year'       => 'currentyear',
		'page'               => 'page',
		'search_keywords'    => 'search',
		'cpt_plural'         => 'pt_plural',
		'target_keyword'     => 'focus_keyword',
		'archive_title'      => 'term',
	);

	public function name() {
		return 'SEOPress';
	}

	public function plugin_file() {
		return 'wp-seopress/seopress.php';
	}

	public function active() {
		return defined( 'SEOPRESS_VERSION' );
	}

	protected function post_keys() {
		return array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical', '_seopress_robots_index', '_seopress_robots_follow', '_seopress_social_fb_title', '_seopress_social_fb_desc', '_seopress_social_fb_img', '_seopress_social_twitter_title', '_seopress_social_twitter_desc', '_seopress_robots_primary_cat' );
	}

	/**
	 * @param string $template SEOPress template.
	 * @return string
	 */
	public static function vars( $template ) {
		return Importer::convert_vars( $template, self::VARS, '/%%([a-z_]+)%%/i' );
	}

	public function post_values( $post_id ) {
		$m     = function ( $key ) use ( $post_id ) {
			$v = get_post_meta( $post_id, '_seopress_' . $key, true );
			return is_scalar( $v ) ? (string) $v : '';
		};
		$words = array_values( array_filter( array_map( 'trim', explode( ',', $m( 'analysis_target_kw' ) ) ) ) );
		$cat   = absint( $m( 'robots_primary_cat' ) );
		return array(
			'_aether_title'            => self::vars( $m( 'titles_title' ) ),
			'_aether_desc'             => self::vars( $m( 'titles_desc' ) ),
			'_aether_focus'            => $words ? sanitize_text_field( $words[0] ) : '',
			'_aether_focus_related'    => implode( ', ', array_map( 'sanitize_text_field', array_slice( $words, 1, 4 ) ) ),
			'_aether_canonical'        => esc_url_raw( $m( 'robots_canonical' ) ),
			'_aether_noindex'          => 'yes' === $m( 'robots_index' ) ? '1' : '',
			'_aether_nofollow'         => 'yes' === $m( 'robots_follow' ) ? '1' : '',
			'_aether_og_title'         => self::vars( $m( 'social_fb_title' ) ),
			'_aether_og_desc'          => self::vars( $m( 'social_fb_desc' ) ),
			'_aether_og_image'         => esc_url_raw( $m( 'social_fb_img' ) ),
			'_aether_tw_title'         => self::vars( $m( 'social_twitter_title' ) ),
			'_aether_tw_desc'          => self::vars( $m( 'social_twitter_desc' ) ),
			'_aether_primary_category' => $cat ? (string) $cat : '',
		);
	}

	public function has_settings() {
		return is_array( get_option( 'seopress_titles_option_name' ) );
	}

	public function import_settings() {
		$titles   = (array) get_option( 'seopress_titles_option_name', array() );
		$social   = (array) get_option( 'seopress_social_option_name', array() );
		$advanced = (array) get_option( 'seopress_advanced_option_name', array() );
		$t        = function ( $arr, $key ) {
			return isset( $arr[ $key ] ) && is_scalar( $arr[ $key ] ) ? (string) $arr[ $key ] : '';
		};
		$out      = array(
			'separator' => html_entity_decode( $t( $titles, 'seopress_titles_sep' ), ENT_QUOTES, 'UTF-8' ),
			'pt'        => array(),
			'tax'       => array(),
			'special'   => array(
				'home'   => array(
					'title' => self::vars( $t( $titles, 'seopress_titles_home_site_title' ) ),
					'desc'  => self::vars( $t( $titles, 'seopress_titles_home_site_desc' ) ),
				),
				'search' => array( 'title' => self::vars( $t( $titles, 'seopress_titles_archives_search_title' ) ) ),
				'404'    => array( 'title' => self::vars( $t( $titles, 'seopress_titles_archives_404_title' ) ) ),
				'author' => array(
					'title'   => self::vars( $t( $titles, 'seopress_titles_archives_author_title' ) ),
					'noindex' => '' !== $t( $titles, 'seopress_titles_archives_author_noindex' ) || '' !== $t( $titles, 'seopress_titles_archives_author_disable' ) ? 1 : null,
				),
				'date'   => array(
					'title'   => self::vars( $t( $titles, 'seopress_titles_archives_date_title' ) ),
					'noindex' => '' !== $t( $titles, 'seopress_titles_archives_date_noindex' ) || '' !== $t( $titles, 'seopress_titles_archives_date_disable' ) ? 1 : null,
				),
			),
		);
		$singles  = isset( $titles['seopress_titles_single_titles'] ) && is_array( $titles['seopress_titles_single_titles'] ) ? $titles['seopress_titles_single_titles'] : array();
		foreach ( $singles as $type => $row ) {
			if ( ! post_type_exists( $type ) || ! is_array( $row ) ) {
				continue;
			}
			$out['pt'][ $type ] = array(
				'title'   => self::vars( $t( $row, 'title' ) ),
				'desc'    => self::vars( $t( $row, 'description' ) ),
				'noindex' => '' !== $t( $row, 'noindex' ) ? 1 : null,
			);
		}
		$taxes = isset( $titles['seopress_titles_tax_titles'] ) && is_array( $titles['seopress_titles_tax_titles'] ) ? $titles['seopress_titles_tax_titles'] : array();
		foreach ( $taxes as $tax => $row ) {
			if ( ! taxonomy_exists( $tax ) || ! is_array( $row ) ) {
				continue;
			}
			$out['tax'][ $tax ] = array(
				'title'   => self::vars( $t( $row, 'title' ) ),
				'desc'    => self::vars( $t( $row, 'description' ) ),
				'noindex' => '' !== $t( $row, 'noindex' ) ? 1 : null,
			);
		}
		$same = array();
		foreach ( array( 'facebook', 'instagram', 'youtube', 'linkedin', 'pinterest' ) as $network ) {
			$same[] = esc_url_raw( $t( $social, 'seopress_social_accounts_' . $network ) );
		}
		$out['schema'] = array(
			'entity'  => 'person' === strtolower( $t( $social, 'seopress_social_knowledge_type' ) ) ? 'person' : 'organization',
			'name'    => $t( $social, 'seopress_social_knowledge_name' ),
			'logo'    => attachment_url_to_postid( $t( $social, 'seopress_social_knowledge_img' ) ) ?: null,
			'same_as' => implode( "\n", array_filter( $same ) ),
		);
		$out['social'] = array(
			'default_image' => attachment_url_to_postid( $t( $social, 'seopress_social_facebook_img' ) ) ?: null,
			'twitter_site'  => ltrim( $t( $social, 'seopress_social_accounts_twitter' ), '@' ),
			'facebook_url'  => esc_url_raw( $t( $social, 'seopress_social_accounts_facebook' ) ),
		);
		$out['verify'] = array(
			'google'    => $t( $advanced, 'seopress_advanced_advanced_google' ),
			'bing'      => $t( $advanced, 'seopress_advanced_advanced_bing' ),
			'yandex'    => $t( $advanced, 'seopress_advanced_advanced_yandex' ),
			'pinterest' => $t( $advanced, 'seopress_advanced_advanced_pinterest' ),
			'baidu'     => $t( $advanced, 'seopress_advanced_advanced_baidu' ),
		);
		return $this->save_settings( self::compact( $out ) );
	}

	/** @return int[] Terms with SEOPress data. */
	private function term_ids( $offset = 0, $limit = 0 ) {
		global $wpdb;
		$sql = "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ('_seopress_titles_title','_seopress_titles_desc','_seopress_robots_index','_seopress_robots_canonical','_seopress_social_fb_img') AND meta_value <> '' ORDER BY term_id ASC";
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
				$v = get_term_meta( $term_id, '_seopress_' . $key, true );
				return is_scalar( $v ) ? (string) $v : '';
			};
			$out[ $term_id ] = array(
				'_aether_title'     => self::vars( $m( 'titles_title' ) ),
				'_aether_desc'      => self::vars( $m( 'titles_desc' ) ),
				'_aether_noindex'   => 'yes' === $m( 'robots_index' ) ? '1' : '',
				'_aether_canonical' => esc_url_raw( $m( 'robots_canonical' ) ),
				'_aether_og_image'  => esc_url_raw( $m( 'social_fb_img' ) ),
			);
		}
		return $out;
	}

	/** @return array[] Redirects: per-post redirects and seopress_404 entries. */
	private function all_redirects() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one read for the import.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_type, p.post_title FROM %i p INNER JOIN %i m ON m.post_id = p.ID AND m.meta_key = '_seopress_redirections_enabled' AND m.meta_value = 'yes' ORDER BY p.ID ASC", $wpdb->posts, $wpdb->postmeta ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$target = (string) get_post_meta( $row->ID, '_seopress_redirections_value', true );
			$code   = (int) get_post_meta( $row->ID, '_seopress_redirections_type', true );
			$source = 'seopress_404' === $row->post_type ? '/' . ltrim( (string) $row->post_title, '/' ) : (string) wp_parse_url( get_permalink( $row->ID ), PHP_URL_PATH );
			if ( '' === trim( $source, '/' ) ) {
				continue;
			}
			$out[] = array(
				'source' => $source,
				'target' => $target,
				'code'   => $code ? $code : 301,
				'type'   => 'exact',
			);
		}
		return $out;
	}

	public function count_redirects() {
		return count( $this->all_redirects() );
	}

	public function redirects( $offset, $limit ) {
		return array_slice( $this->all_redirects(), $offset, $limit );
	}
}
