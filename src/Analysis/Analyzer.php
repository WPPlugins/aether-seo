<?php
/**
 * Content analysis: an SEO score (keyphrase, length, links, structure,
 * readability) and a GEO score (how easy the page is for AI engines to quote
 * and cite: an answer up front, question headings, lists, facts, sources,
 * freshness, authorship). One engine serves the editor, the list columns and
 * the content audit, so the numbers always agree.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Analysis;

use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Analyzer {

	/**
	 * @param array $in title (SEO title), desc, focus, related (string or list), slug, content (HTML),
	 *                  post_id, modified (Y-m-d H:i:s GMT), author_bio (bool), entity (bool), site_host, lang.
	 * @return array seo{score,checks}, geo{score,checks}, read{score,checks}, stats.
	 */
	public static function analyze( array $in ) {
		$in = array_merge(
			array(
				'title'      => '',
				'desc'       => '',
				'focus'      => '',
				'related'    => array(),
				'slug'       => '',
				'content'    => '',
				'post_id'    => 0,
				'modified'   => '',
				'author_bio' => false,
				'entity'     => false,
				'site_host'  => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'lang'       => get_locale(),
			),
			$in
		);
		$in['related'] = self::phrases( $in['related'] );
		$doc           = self::parse( (string) $in['content'], $in['site_host'] );
		return array(
			'seo'   => self::seo( $in, $doc ),
			'geo'   => self::geo( $in, $doc ),
			'read'  => Readability::score( $doc, (string) $in['lang'] ),
			'stats' => array(
				'words'      => $doc['word_count'],
				'headings'   => count( $doc['headings'] ),
				'paragraphs' => count( $doc['paragraphs'] ),
				'internal'   => $doc['internal'],
				'external'   => $doc['external'],
				'images'     => $doc['images'],
				'reading'    => (int) max( 1, round( $doc['word_count'] / 230 ) ),
			),
		);
	}

	/**
	 * Break HTML into the parts the checks look at.
	 *
	 * @param string $html Content.
	 * @param string $host Site host.
	 * @return array
	 */
	public static function parse( $html, $host ) {
		$html = preg_replace( '/<!--\s*\/?wp:[^>]*-->/', '', $html );
		$html = strip_shortcodes( $html );
		if ( false === stripos( $html, '<p' ) && '' !== trim( $html ) ) {
			$html = wpautop( $html );
		}
		$headings = array();
		if ( preg_match_all( '#<h([1-6])[^>]*>(.*?)</h\1>#is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $h ) {
				$headings[] = array(
					'level' => (int) $h[1],
					'text'  => Text::plain( $h[2] ),
				);
			}
		}
		$paragraphs = array();
		if ( preg_match_all( '#<p[^>]*>(.*?)</p>#is', $html, $m ) ) {
			foreach ( $m[1] as $p ) {
				$text = Text::plain( $p );
				if ( '' !== $text ) {
					$paragraphs[] = $text;
				}
			}
		}
		$internal = 0;
		$external = 0;
		$domains  = array();
		if ( preg_match_all( '#<a\s[^>]*href=["\']([^"\']+)["\']#i', $html, $m ) ) {
			foreach ( $m[1] as $href ) {
				if ( '#' === $href[0] || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) ) {
					continue;
				}
				$link_host = wp_parse_url( $href, PHP_URL_HOST );
				if ( ! $link_host || strtolower( $link_host ) === strtolower( $host ) ) {
					++$internal;
				} else {
					++$external;
					$domains[ strtolower( $link_host ) ] = true;
				}
			}
		}
		$images  = 0;
		$no_alt  = 0;
		$alts    = array();
		if ( preg_match_all( '#<img\s[^>]*>#i', $html, $m ) ) {
			foreach ( $m[0] as $img ) {
				++$images;
				if ( preg_match( '#\balt=["\']([^"\']*)["\']#i', $img, $a ) && '' !== trim( $a[1] ) ) {
					$alts[] = $a[1];
				} else {
					++$no_alt;
				}
			}
		}
		$text  = Text::plain( $html );
		$words = Text::words( $text );
		return array(
			'html'       => $html,
			'text'       => $text,
			'words'      => $words,
			'word_count' => count( $words ),
			'headings'   => $headings,
			'paragraphs' => $paragraphs,
			'internal'   => $internal,
			'external'   => $external,
			'domains'    => count( $domains ),
			'images'     => $images,
			'no_alt'     => $no_alt,
			'alts'       => $alts,
			'lists'      => preg_match_all( '#<(ul|ol)[\s>]#i', $html ),
			'tables'     => preg_match_all( '#<table[\s>]#i', $html ),
			'sentences'  => self::sentences( $text ),
		);
	}

	/**
	 * @param string $text Plain text.
	 * @return string[]
	 */
	private static function sentences( $text ) {
		$parts = preg_split( '/(?<=[.!?])\s+(?=[\p{Lu}\p{N}"“])/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * @param array $in  Input.
	 * @param array $doc Parsed content.
	 * @return array score, checks.
	 */
	private static function seo( $in, $doc ) {
		$c     = array();
		$focus = trim( Text::lower( $in['focus'] ) );
		$title = (string) $in['title'];
		$desc  = (string) $in['desc'];
		$words = $doc['word_count'];

		if ( '' === $focus ) {
			$c[] = self::check( 'focus', 'ok', 2, __( 'No focus keyphrase set.', 'aether-seo' ), __( 'Add the phrase you want this page to rank for to unlock the keyphrase checks.', 'aether-seo' ) );
		} else {
			$in_title = strpos( Text::lower( $title ), $focus );
			if ( 0 === $in_title ) {
				$c[] = self::check( 'kw_title', 'good', 3, __( 'The SEO title starts with the keyphrase.', 'aether-seo' ) );
			} elseif ( false !== $in_title ) {
				$c[] = self::check( 'kw_title', 'ok', 3, __( 'The keyphrase is in the SEO title.', 'aether-seo' ), __( 'Move it closer to the start.', 'aether-seo' ) );
			} else {
				$c[] = self::check( 'kw_title', 'bad', 3, __( 'The keyphrase is not in the SEO title.', 'aether-seo' ), __( 'Put the keyphrase in the title, ideally at the start.', 'aether-seo' ) );
			}
			$c[] = false !== strpos( Text::lower( $desc ), $focus )
				? self::check( 'kw_desc', 'good', 2, __( 'The keyphrase is in the meta description.', 'aether-seo' ) )
				: self::check( 'kw_desc', 'bad', 2, __( 'The keyphrase is not in the meta description.', 'aether-seo' ), __( 'Search engines bold the searched words in the snippet.', 'aether-seo' ) );
			$intro = $doc['paragraphs'] ? Text::lower( $doc['paragraphs'][0] ) : '';
			$c[]   = '' !== $intro && false !== strpos( $intro, $focus )
				? self::check( 'kw_intro', 'good', 2, __( 'The keyphrase is in the first paragraph.', 'aether-seo' ) )
				: self::check( 'kw_intro', 'bad', 2, __( 'The keyphrase is not in the first paragraph.', 'aether-seo' ), __( 'Say what the page is about in the opening lines.', 'aether-seo' ) );
			$slug_ok = true;
			foreach ( Text::words( $focus ) as $word ) {
				if ( Text::len( $word ) > 2 && false === strpos( Text::lower( rawurldecode( $in['slug'] ) ), $word ) ) {
					$slug_ok = false;
				}
			}
			$c[] = $slug_ok && '' !== $in['slug']
				? self::check( 'kw_slug', 'good', 1, __( 'The URL contains the keyphrase.', 'aether-seo' ) )
				: self::check( 'kw_slug', 'ok', 1, __( 'The URL does not contain the keyphrase.', 'aether-seo' ), __( 'A short slug with the keyphrase helps (change it before publishing; changes after publishing get a redirect).', 'aether-seo' ) );
			$in_sub = false;
			foreach ( $doc['headings'] as $h ) {
				if ( $h['level'] >= 2 && $h['level'] <= 3 && false !== strpos( Text::lower( $h['text'] ), $focus ) ) {
					$in_sub = true;
				}
			}
			$c[] = $in_sub
				? self::check( 'kw_sub', 'good', 1, __( 'A subheading uses the keyphrase.', 'aether-seo' ) )
				: self::check( 'kw_sub', 'ok', 1, __( 'No H2 or H3 uses the keyphrase.', 'aether-seo' ), __( 'Use it, or a close variant, in a subheading.', 'aether-seo' ) );
			if ( $words >= 100 ) {
				$hits    = substr_count( Text::lower( $doc['text'] ), $focus );
				$density = $hits * max( 1, count( Text::words( $focus ) ) ) / $words * 100;
				if ( $density > 3 ) {
					/* translators: %s: keyphrase density in percent. */
					$c[] = self::check( 'kw_density', 'bad', 2, sprintf( __( 'Keyphrase density is %s%%: that reads as keyword stuffing.', 'aether-seo' ), number_format_i18n( $density, 1 ) ), __( 'Use synonyms and write naturally.', 'aether-seo' ) );
				} elseif ( $density >= 0.5 ) {
					/* translators: %s: keyphrase density in percent. */
					$c[] = self::check( 'kw_density', 'good', 2, sprintf( __( 'Keyphrase density is %s%%.', 'aether-seo' ), number_format_i18n( $density, 1 ) ) );
				} else {
					/* translators: %d: times the keyphrase appears. */
					$c[] = self::check( 'kw_density', 'ok', 2, sprintf( _n( 'The keyphrase appears %d time.', 'The keyphrase appears %d times.', $hits, 'aether-seo' ), $hits ), __( 'Use it a few more times where it fits.', 'aether-seo' ) );
				}
			}
			if ( $in['post_id'] && self::focus_used_elsewhere( $in['focus'], (int) $in['post_id'] ) ) {
				$c[] = self::check( 'kw_unique', 'ok', 1, __( 'Another page already targets this keyphrase.', 'aether-seo' ), __( 'Two pages competing for one phrase split their ranking. Pick a different phrase or merge them.', 'aether-seo' ) );
			}
		}
		foreach ( $in['related'] as $i => $phrase ) {
			$c[] = self::related( 'kw_related_' . $i, $phrase, $title, $desc, $doc );
		}

		$tlen = Text::len( $title );
		if ( 0 === $tlen ) {
			$c[] = self::check( 'title_len', 'bad', 2, __( 'The SEO title is empty.', 'aether-seo' ) );
		} elseif ( $tlen >= 30 && $tlen <= 60 ) {
			/* translators: %d: characters. */
			$c[] = self::check( 'title_len', 'good', 2, sprintf( __( 'The SEO title is %d characters.', 'aether-seo' ), $tlen ) );
		} else {
			/* translators: %d: characters. */
			$c[] = self::check( 'title_len', 'ok', 2, sprintf( __( 'The SEO title is %d characters.', 'aether-seo' ), $tlen ), $tlen < 30 ? __( 'Aim for 30–60 characters: there is room to say more.', 'aether-seo' ) : __( 'Google cuts titles at about 60 characters.', 'aether-seo' ) );
		}
		$dlen = Text::len( $desc );
		if ( 0 === $dlen ) {
			$c[] = self::check( 'desc_len', 'bad', 2, __( 'There is no meta description.', 'aether-seo' ), __( 'Write one: it is the pitch under your link in search results.', 'aether-seo' ) );
		} elseif ( $dlen >= 120 && $dlen <= 160 ) {
			/* translators: %d: characters. */
			$c[] = self::check( 'desc_len', 'good', 2, sprintf( __( 'The meta description is %d characters.', 'aether-seo' ), $dlen ) );
		} else {
			/* translators: %d: characters. */
			$c[] = self::check( 'desc_len', 'ok', 2, sprintf( __( 'The meta description is %d characters.', 'aether-seo' ), $dlen ), $dlen < 120 ? __( 'Aim for 120–160 characters.', 'aether-seo' ) : __( 'Google cuts descriptions at about 160 characters.', 'aether-seo' ) );
		}
		if ( $words >= 600 ) {
			/* translators: %d: words. */
			$c[] = self::check( 'length', 'good', 4, sprintf( __( 'The content is %d words.', 'aether-seo' ), $words ) );
		} elseif ( $words >= 300 ) {
			/* translators: %d: words. */
			$c[] = self::check( 'length', 'ok', 4, sprintf( __( 'The content is %d words.', 'aether-seo' ), $words ), __( 'Pages that answer a topic fully tend to run 600 words or more.', 'aether-seo' ) );
		} else {
			/* translators: %d: words. */
			$c[] = self::check( 'length', 'bad', 4, sprintf( __( 'The content is only %d words.', 'aether-seo' ), $words ), __( 'Thin pages rarely rank. Aim for at least 300 words.', 'aether-seo' ) );
		}
		$c[] = $doc['internal'] > 0
			? self::check( 'internal', 'good', 2, __( 'The page links to other pages on the site.', 'aether-seo' ) )
			: self::check( 'internal', 'bad', 2, __( 'No internal links.', 'aether-seo' ), __( 'Link to related pages so readers and crawlers find them.', 'aether-seo' ) );
		$c[] = $doc['external'] > 0
			? self::check( 'external', 'good', 1, __( 'The page links to outside sources.', 'aether-seo' ) )
			: self::check( 'external', 'ok', 1, __( 'No outbound links.', 'aether-seo' ), __( 'Link to a source or two that backs up your claims.', 'aether-seo' ) );
		if ( 0 === $doc['images'] ) {
			$c[] = self::check( 'images', 'ok', 1, __( 'No images in the content.', 'aether-seo' ), __( 'An image or diagram helps readers and can rank in image search.', 'aether-seo' ) );
		} elseif ( $doc['no_alt'] ) {
			/* translators: %d: images. */
			$c[] = self::check( 'images', 'bad', 1, sprintf( _n( '%d image has no alt text.', '%d images have no alt text.', $doc['no_alt'], 'aether-seo' ), $doc['no_alt'] ), __( 'Describe each image for screen readers and search engines.', 'aether-seo' ) );
		} else {
			$c[] = self::check( 'images', 'good', 1, __( 'Every image has alt text.', 'aether-seo' ) );
		}
		$h1 = 0;
		foreach ( $doc['headings'] as $h ) {
			if ( 1 === $h['level'] ) {
				++$h1;
			}
		}
		if ( $h1 ) {
			$c[] = self::check( 'h1', 'bad', 1, __( 'The content has its own H1.', 'aether-seo' ), __( 'The theme already prints the title as the H1. Use H2 for sections.', 'aether-seo' ) );
		}
		if ( $doc['sentences'] && $words >= 100 ) {
			$avg = $words / count( $doc['sentences'] );
			if ( $avg <= 20 ) {
				$c[] = self::check( 'sentences', 'good', 1, __( 'Sentences are an easy length.', 'aether-seo' ) );
			} else {
				/* translators: %d: average words per sentence. */
				$c[] = self::check( 'sentences', $avg <= 25 ? 'ok' : 'bad', 1, sprintf( __( 'Sentences average %d words.', 'aether-seo' ), (int) round( $avg ) ), __( 'Shorter sentences (under 20 words) are easier to read and to quote.', 'aether-seo' ) );
			}
		}
		return self::total( $c );
	}

	/**
	 * @param array $in  Input.
	 * @param array $doc Parsed content.
	 * @return array score, checks.
	 */
	private static function geo( $in, $doc ) {
		$c     = array();
		$words = $doc['word_count'];

		$first = $doc['paragraphs'] ? count( Text::words( $doc['paragraphs'][0] ) ) : 0;
		if ( $first >= 25 && $first <= 80 ) {
			$c[] = self::check( 'answer', 'good', 3, __( 'The page opens with a short, direct answer.', 'aether-seo' ) );
		} elseif ( $first > 80 && $first <= 120 ) {
			$c[] = self::check( 'answer', 'ok', 3, __( 'The opening paragraph is long.', 'aether-seo' ), __( 'AI engines quote short answers. Lead with 40–60 words that answer the main question.', 'aether-seo' ) );
		} else {
			$c[] = self::check( 'answer', 'bad', 3, __( 'There is no direct answer up front.', 'aether-seo' ), __( 'Start with a 40–60 word paragraph that answers the question the page targets.', 'aether-seo' ) );
		}
		$questions = 0;
		foreach ( $doc['headings'] as $h ) {
			if ( $h['level'] >= 2 && self::is_question( $h['text'] ) ) {
				++$questions;
			}
		}
		if ( $questions >= 2 ) {
			$c[] = self::check( 'questions', 'good', 2, __( 'Subheadings are phrased as questions people ask.', 'aether-seo' ) );
		} elseif ( 1 === $questions || $words < 400 ) {
			$c[] = self::check( 'questions', 'ok', 2, __( 'Few subheadings are phrased as questions.', 'aether-seo' ), __( 'Headings like "How much does X cost?" match how people prompt AI assistants.', 'aether-seo' ) );
		} else {
			$c[] = self::check( 'questions', 'bad', 2, __( 'No subheading is phrased as a question.', 'aether-seo' ), __( 'Turn some H2s into the questions your readers ask.', 'aether-seo' ) );
		}
		$c[] = $doc['lists'] || $doc['tables']
			? self::check( 'structure', 'good', 2, __( 'The page uses lists or tables.', 'aether-seo' ) )
			: self::check( 'structure', 'ok', 2, __( 'No lists or tables.', 'aether-seo' ), __( 'Steps, comparisons and key facts are easier to extract as lists or tables.', 'aether-seo' ) );
		$facts = preg_match_all( '/\b\d[\d,.]*\s?(%|percent|per cent|million|billion|thousand|years?|months?|days?|hours?|\$|usd|eur|kg|km|miles?)|\$\s?\d[\d,.]*/iu', $doc['text'] );
		if ( $facts >= 3 ) {
			$c[] = self::check( 'facts', 'good', 2, __( 'The page backs its points with numbers.', 'aether-seo' ) );
		} else {
			$c[] = self::check( 'facts', $facts ? 'ok' : 'bad', 2, __( 'Few specific numbers or statistics.', 'aether-seo' ), __( 'Pages with concrete figures are cited by AI answers far more often.', 'aether-seo' ) );
		}
		if ( $doc['domains'] >= 2 ) {
			$c[] = self::check( 'sources', 'good', 2, __( 'The page cites several outside sources.', 'aether-seo' ) );
		} else {
			$c[] = self::check( 'sources', $doc['domains'] ? 'ok' : 'bad', 2, __( 'The page cites few outside sources.', 'aether-seo' ), __( 'Link the studies, data or official pages behind your claims.', 'aether-seo' ) );
		}
		$headings = count( $doc['headings'] );
		if ( $words >= 300 ) {
			$per = $headings ? $words / $headings : $words;
			$c[] = $per <= 350
				? self::check( 'sections', 'good', 1, __( 'The content is split into clear sections.', 'aether-seo' ) )
				: self::check( 'sections', 'ok', 1, __( 'Long stretches have no subheading.', 'aether-seo' ), __( 'Add a subheading every 200–300 words so each section can stand alone.', 'aether-seo' ) );
		}
		if ( $doc['paragraphs'] ) {
			$avg = $words / count( $doc['paragraphs'] );
			$c[] = $avg <= 80
				? self::check( 'paragraphs', 'good', 1, __( 'Paragraphs are short.', 'aether-seo' ) )
				: self::check( 'paragraphs', 'ok', 1, __( 'Paragraphs are long.', 'aether-seo' ), __( 'Keep paragraphs to one idea and under 80 words.', 'aether-seo' ) );
		}
		$lead = Text::lower( implode( ' ', array_slice( $doc['paragraphs'], 0, 2 ) ) );
		$c[]  = preg_match( '/\b(is|are|means|refers to|is defined as)\b/u', $lead )
			? self::check( 'definition', 'good', 1, __( 'The opening defines the topic.', 'aether-seo' ) )
			: self::check( 'definition', 'ok', 1, __( 'The opening does not define the topic.', 'aether-seo' ), __( 'A plain "X is…" sentence gives AI engines a quotable definition.', 'aether-seo' ) );
		$heads = Text::lower( implode( ' | ', wp_list_pluck( $doc['headings'], 'text' ) ) );
		$c[]   = preg_match( '/\b(faq|frequently asked|questions)\b/u', $heads )
			? self::check( 'faq', 'good', 1, __( 'The page has a questions section.', 'aether-seo' ) )
			: self::check( 'faq', 'ok', 1, __( 'No FAQ section.', 'aether-seo' ), __( 'A short FAQ answers follow-up questions in the words people use.', 'aether-seo' ) );
		$c[] = preg_match( '/\b(key takeaways|tl;?dr|summary|in short|at a glance|the bottom line)\b/u', $heads . ' ' . $lead )
			? self::check( 'summary', 'good', 1, __( 'The page has a summary or key takeaways.', 'aether-seo' ) )
			: self::check( 'summary', 'ok', 1, __( 'No summary or key takeaways.', 'aether-seo' ), __( 'A "Key takeaways" list is easy for AI engines to lift.', 'aether-seo' ) );
		if ( '' !== $in['modified'] ) {
			$age = ( time() - strtotime( $in['modified'] . ' UTC' ) ) / DAY_IN_SECONDS;
			if ( $age <= 365 ) {
				$c[] = self::check( 'fresh', 'good', 2, __( 'Updated in the last year.', 'aether-seo' ) );
			} else {
				$c[] = self::check( 'fresh', $age <= 730 ? 'ok' : 'bad', 2, __( 'Not updated in over a year.', 'aether-seo' ), __( 'AI engines favour current pages. Review the facts and update it.', 'aether-seo' ) );
			}
		}
		$c[] = $in['author_bio']
			? self::check( 'author', 'good', 1, __( 'The author has a bio.', 'aether-seo' ) )
			: self::check( 'author', 'ok', 1, __( 'The author has no bio.', 'aether-seo' ), __( 'Add a biography to the author profile: it feeds the author schema that signals expertise.', 'aether-seo' ) );
		$c[] = $in['entity']
			? self::check( 'entity', 'good', 1, __( 'The site says who publishes it (organization or person schema).', 'aether-seo' ) )
			: self::check( 'entity', 'ok', 1, __( 'The publisher is not set up.', 'aether-seo' ), __( 'Fill in Settings → Schema so AI engines know who stands behind the content.', 'aether-seo' ) );
		return self::total( $c );
	}

	/**
	 * @param string $text Heading.
	 * @return bool
	 */
	public static function is_question( $text ) {
		$text = trim( Text::lower( $text ) );
		if ( '' === $text ) {
			return false;
		}
		if ( '?' === substr( $text, -1 ) ) {
			return true;
		}
		return (bool) preg_match( '/^(what|how|why|when|where|who|which|can|could|should|is|are|does|do|will|would)\b/u', $text );
	}

	/**
	 * Related keyphrases: up to four, from a comma or line separated string or a list.
	 *
	 * @param string|array $value Phrases.
	 * @return string[] Lowercase, unique.
	 */
	public static function phrases( $value ) {
		$list = is_array( $value ) ? $value : preg_split( '/[,\r\n]+/', (string) $value );
		$out  = array();
		foreach ( (array) $list as $phrase ) {
			$phrase = trim( Text::lower( is_scalar( $phrase ) ? (string) $phrase : '' ) );
			if ( '' !== $phrase && ! in_array( $phrase, $out, true ) ) {
				$out[] = $phrase;
			}
		}
		return array_slice( $out, 0, 4 );
	}

	/**
	 * One related keyphrase: used in the text, and somewhere that counts.
	 *
	 * @param string $id     Check ID.
	 * @param string $phrase Phrase (lowercase).
	 * @param string $title  SEO title.
	 * @param string $desc   Meta description.
	 * @param array  $doc    Parsed content.
	 * @return array
	 */
	private static function related( $id, $phrase, $title, $desc, $doc ) {
		$hits   = substr_count( Text::lower( $doc['text'] ), $phrase );
		$places = Text::lower( $title . ' | ' . $desc . ' | ' . implode( ' | ', wp_list_pluck( $doc['headings'], 'text' ) ) . ' | ' . ( $doc['paragraphs'] ? $doc['paragraphs'][0] : '' ) );
		if ( ! $hits ) {
			/* translators: %s: related keyphrase. */
			return self::check( $id, 'bad', 1, sprintf( __( 'The related keyphrase "%s" is not used.', 'aether-seo' ), $phrase ), __( 'Work it into the text where it fits naturally.', 'aether-seo' ) );
		}
		if ( false === strpos( $places, $phrase ) ) {
			/* translators: 1: related keyphrase, 2: times used. */
			return self::check( $id, 'ok', 1, sprintf( _n( 'The related keyphrase "%1$s" appears %2$d time.', 'The related keyphrase "%1$s" appears %2$d times.', $hits, 'aether-seo' ), $phrase, $hits ), __( 'Use it in a subheading, the opening paragraph, the title or the description too.', 'aether-seo' ) );
		}
		/* translators: %s: related keyphrase. */
		return self::check( $id, 'good', 1, sprintf( __( 'The related keyphrase "%s" is used well.', 'aether-seo' ), $phrase ) );
	}

	/**
	 * Is the keyphrase the focus of another published post?
	 *
	 * @param string $focus   Keyphrase.
	 * @param int    $post_id This post.
	 * @return bool
	 */
	private static function focus_used_elsewhere( $focus, $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed lookup while editing.
		$other = $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_aether_focus' AND m.meta_value = %s AND m.post_id <> %d AND p.post_status = 'publish' LIMIT 1", $focus, $post_id ) );
		return (bool) $other;
	}

	/**
	 * @param string $id     Check.
	 * @param string $status good|ok|bad.
	 * @param int    $weight Weight.
	 * @param string $label  What was found.
	 * @param string $tip    How to fix it.
	 * @return array
	 */
	public static function check( $id, $status, $weight, $label, $tip = '' ) {
		return compact( 'id', 'status', 'weight', 'label', 'tip' );
	}

	/**
	 * @param array $checks Checks.
	 * @return array score (0–100), checks (worst first).
	 */
	public static function total( array $checks ) {
		$max = 0;
		$got = 0;
		foreach ( $checks as $check ) {
			$max += $check['weight'];
			$got += 'good' === $check['status'] ? $check['weight'] : ( 'ok' === $check['status'] ? $check['weight'] / 2 : 0 );
		}
		$rank = array(
			'bad'  => 0,
			'ok'   => 1,
			'good' => 2,
		);
		usort(
			$checks,
			function ( $a, $b ) use ( $rank ) {
				return $rank[ $a['status'] ] - $rank[ $b['status'] ] ?: $b['weight'] - $a['weight'];
			}
		);
		return array(
			'score'  => $max ? (int) round( $got / $max * 100 ) : 0,
			'checks' => $checks,
		);
	}
}
