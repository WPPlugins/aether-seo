<?php
/**
 * Yoast SEO (and Yoast SEO Premium redirects).
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

defined( 'ABSPATH' ) || exit;

class Yoast extends Source {

	const VARS = array(
		'title'                => 'title',
		'sitename'             => 'sitename',
		'sitedesc'             => 'tagline',
		'sep'                  => 'sep',
		'excerpt'              => 'excerpt',
		'excerpt_only'         => 'excerpt',
		'category'             => 'category',
		'primary_category'     => 'category',
		'term_title'           => 'term',
		'category_title'       => 'term',
		'tag'                  => 'term',
		'category_description' => 'term_description',
		'tag_description'      => 'term_description',
		'term_description'     => 'term_description',
		'name'                 => 'author',
		'user_description'     => 'author_bio',
		'date'                 => 'date',
		'archive_title'        => 'date',
		'modified'             => 'modified',
		'searchphrase'         => 'search',
		'page'                 => 'page',
		'pagenumber'           => 'page',
		'pt_plural'            => 'pt_plural',
		'pt_single'            => 'pt_singular',
		'focuskw'              => 'focus_keyword',
		'currentyear'          => 'currentyear',
		'parent_title'         => 'parent_title',
	);

	const SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '<',
		'sc-gt'     => '>',
	);

	public function name() {
		return 'Yoast SEO';
	}

	public function plugin_file() {
		return 'wordpress-seo/wp-seo.php';
	}

	public function active() {
		return defined( 'WPSEO_VERSION' );
	}

	protected function post_keys() {
		return array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_focuskeywords', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_meta-robots-nofollow', '_yoast_wpseo_opengraph-title', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-title', '_yoast_wpseo_twitter-description', '_yoast_wpseo_is_cornerstone', '_yoast_wpseo_primary_category', '_yoast_wpseo_schema_page_type', '_yoast_wpseo_schema_article_type' );
	}

	/**
	 * @param string $template Yoast template.
	 * @return string
	 */
	public static function vars( $template ) {
		return Importer::convert_vars( $template, self::VARS, '/%%([a-z_]+)%%/i' );
	}

	public function post_values( $post_id ) {
		$m       = function ( $key ) use ( $post_id ) {
			return (string) get_post_meta( $post_id, '_yoast_wpseo_' . $key, true );
		};
		$noindex = $m( 'meta-robots-noindex' );
		$article = $m( 'schema_article_type' );
		// Premium's related keyphrases: JSON list of { keyword, score }.
		$related = json_decode( $m( 'focuskeywords' ), true );
		$related = is_array( $related ) ? array_filter( array_map( function ( $row ) {
			return is_array( $row ) && isset( $row['keyword'] ) && is_scalar( $row['keyword'] ) ? sanitize_text_field( (string) $row['keyword'] ) : '';
		}, $related ) ) : array();
		return array(
			'_aether_title'            => self::vars( $m( 'title' ) ),
			'_aether_desc'             => self::vars( $m( 'metadesc' ) ),
			'_aether_focus'            => $m( 'focuskw' ),
			'_aether_focus_related'    => implode( ', ', array_slice( $related, 0, 4 ) ),
			'_aether_canonical'        => esc_url_raw( $m( 'canonical' ) ),
			'_aether_noindex'          => '1' === $noindex ? '1' : ( '2' === $noindex ? 'index' : '' ),
			'_aether_nofollow'         => '1' === $m( 'meta-robots-nofollow' ) ? '1' : '',
			'_aether_og_title'         => self::vars( $m( 'opengraph-title' ) ),
			'_aether_og_desc'          => self::vars( $m( 'opengraph-description' ) ),
			'_aether_og_image'         => esc_url_raw( $m( 'opengraph-image' ) ),
			'_aether_tw_title'         => self::vars( $m( 'twitter-title' ) ),
			'_aether_tw_desc'          => self::vars( $m( 'twitter-description' ) ),
			'_aether_cornerstone'      => '1' === $m( 'is_cornerstone' ) ? '1' : '',
			'_aether_primary_category' => absint( $m( 'primary_category' ) ) ? (string) absint( $m( 'primary_category' ) ) : '',
			'_aether_page_type'        => preg_replace( '/[^A-Za-z]/', '', $m( 'schema_page_type' ) ),
			'_aether_article_type'     => 'none' === strtolower( $article ) ? 'none' : preg_replace( '/[^A-Za-z]/', '', $article ),
		);
	}

	public function has_settings() {
		return is_array( get_option( 'wpseo_titles' ) );
	}

	public function import_settings() {
		$titles = (array) get_option( 'wpseo_titles', array() );
		$social = (array) get_option( 'wpseo_social', array() );
		$main   = (array) get_option( 'wpseo', array() );
		$t      = function ( $key ) use ( $titles ) {
			return isset( $titles[ $key ] ) && is_scalar( $titles[ $key ] ) ? (string) $titles[ $key ] : '';
		};
		$out = array(
			'separator' => isset( self::SEPARATORS[ $t( 'separator' ) ] ) ? self::SEPARATORS[ $t( 'separator' ) ] : '',
			'pt'        => array(),
			'tax'       => array(),
			'special'   => array(
				'home'   => array(
					'title' => self::vars( $t( 'title-home-wpseo' ) ),
					'desc'  => self::vars( $t( 'metadesc-home-wpseo' ) ),
				),
				'search' => array( 'title' => self::vars( $t( 'title-search-wpseo' ) ) ),
				'404'    => array( 'title' => self::vars( $t( 'title-404-wpseo' ) ) ),
				'author' => array(
					'title'   => self::vars( $t( 'title-author-wpseo' ) ),
					'desc'    => self::vars( $t( 'metadesc-author-wpseo' ) ),
					'noindex' => ( ! empty( $titles['noindex-author-wpseo'] ) || ! empty( $titles['disable-author'] ) ) ? 1 : 0,
				),
				'date'   => array(
					'title'   => self::vars( $t( 'title-archive-wpseo' ) ),
					'noindex' => ( ! empty( $titles['noindex-archive-wpseo'] ) || ! empty( $titles['disable-date'] ) ) ? 1 : 0,
				),
			),
		);
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			$out['pt'][ $type ] = array(
				'title'         => self::vars( $t( 'title-' . $type ) ),
				'desc'          => self::vars( $t( 'metadesc-' . $type ) ),
				'noindex'       => isset( $titles[ 'noindex-' . $type ] ) ? ( $titles[ 'noindex-' . $type ] ? 1 : 0 ) : null,
				'archive_title' => self::vars( $t( 'title-ptarchive-' . $type ) ),
				'archive_desc'  => self::vars( $t( 'metadesc-ptarchive-' . $type ) ),
			);
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			$out['tax'][ $tax ] = array(
				'title'   => self::vars( $t( 'title-tax-' . $tax ) ),
				'desc'    => self::vars( $t( 'metadesc-tax-' . $tax ) ),
				'noindex' => isset( $titles[ 'noindex-tax-' . $tax ] ) ? ( $titles[ 'noindex-tax-' . $tax ] ? 1 : 0 ) : null,
			);
		}
		$person         = 'person' === $t( 'company_or_person' );
		$out['schema']  = array(
			'entity'      => $person ? 'person' : 'organization',
			'name'        => $t( 'company_name' ),
			'logo'        => absint( $t( 'company_logo_id' ) ) ?: null,
			'person_user' => absint( $t( 'company_or_person_user_id' ) ) ?: null,
			'same_as'     => implode( "\n", array_filter( array_merge( array( isset( $social['facebook_site'] ) ? $social['facebook_site'] : '' ), isset( $social['other_social_urls'] ) ? (array) $social['other_social_urls'] : array() ) ) ),
		);
		$out['social']  = array(
			'og'            => isset( $social['opengraph'] ) ? ( $social['opengraph'] ? 1 : 0 ) : null,
			'twitter'       => isset( $social['twitter'] ) ? ( $social['twitter'] ? 1 : 0 ) : null,
			'default_image' => isset( $social['og_default_image_id'] ) ? ( absint( $social['og_default_image_id'] ) ?: null ) : null,
			'twitter_site'  => isset( $social['twitter_site'] ) ? (string) $social['twitter_site'] : '',
			'facebook_url'  => isset( $social['facebook_site'] ) ? esc_url_raw( $social['facebook_site'] ) : '',
		);
		$out['verify']  = array(
			'google'    => isset( $main['googleverify'] ) ? (string) $main['googleverify'] : '',
			'bing'      => isset( $main['msverify'] ) ? (string) $main['msverify'] : '',
			'yandex'    => isset( $main['yandexverify'] ) ? (string) $main['yandexverify'] : '',
			'baidu'     => isset( $main['baiduverify'] ) ? (string) $main['baiduverify'] : '',
			'pinterest' => isset( $social['pinterestverify'] ) ? (string) $social['pinterestverify'] : '',
		);
		return $this->save_settings( self::compact( $out ) );
	}

	/** @return array taxonomy => term_id => values, flattened to term_id => values. */
	private function all_terms() {
		$meta = get_option( 'wpseo_taxonomy_meta', array() );
		$out  = array();
		if ( ! is_array( $meta ) ) {
			return $out;
		}
		foreach ( $meta as $terms ) {
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term_id => $v ) {
				if ( is_array( $v ) ) {
					$out[ (int) $term_id ] = $v;
				}
			}
		}
		ksort( $out );
		return $out;
	}

	public function count_terms() {
		return count( $this->all_terms() );
	}

	public function term_values( $offset, $limit ) {
		$out = array();
		foreach ( array_slice( $this->all_terms(), $offset, $limit, true ) as $term_id => $v ) {
			$g               = function ( $key ) use ( $v ) {
				return isset( $v[ $key ] ) && is_scalar( $v[ $key ] ) ? (string) $v[ $key ] : '';
			};
			$noindex         = $g( 'wpseo_noindex' );
			$out[ $term_id ] = array(
				'_aether_title'     => self::vars( $g( 'wpseo_title' ) ),
				'_aether_desc'      => self::vars( $g( 'wpseo_desc' ) ),
				'_aether_noindex'   => 'noindex' === $noindex ? '1' : ( 'index' === $noindex ? 'index' : '' ),
				'_aether_canonical' => esc_url_raw( $g( 'wpseo_canonical' ) ),
				'_aether_og_image'  => esc_url_raw( $g( 'wpseo_opengraph-image' ) ),
			);
		}
		return $out;
	}

	/** @return array[] Yoast Premium rules. */
	private function all_redirects() {
		$base = get_option( 'wpseo-premium-redirects-base', array() );
		$out  = array();
		if ( ! is_array( $base ) ) {
			return $out;
		}
		foreach ( $base as $key => $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			// Stored as a list of { origin, url, type, format }; older versions keyed by origin.
			$origin = isset( $rule['origin'] ) ? $rule['origin'] : ( is_string( $key ) ? $key : '' );
			if ( '' === (string) $origin ) {
				continue;
			}
			$out[] = array(
				'source' => 'regex' === ( isset( $rule['format'] ) ? $rule['format'] : 'plain' ) ? (string) $origin : '/' . ltrim( (string) $origin, '/' ),
				'target' => isset( $rule['url'] ) ? (string) $rule['url'] : '',
				'code'   => isset( $rule['type'] ) ? (int) $rule['type'] : 301,
				'type'   => 'regex' === ( isset( $rule['format'] ) ? $rule['format'] : 'plain' ) ? 'regex' : 'exact',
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
