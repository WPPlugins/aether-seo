<?php
/**
 * Readability score: sentence and paragraph length, sentence openings, and
 * for English, Flesch reading ease, passive voice, transition words and
 * inclusive language. Word lists are English only, so other languages get
 * the checks that work in any language.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Analysis;

use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Readability {

	/** Transition words and phrases (English). */
	const TRANSITIONS = array( 'also', 'additionally', 'besides', 'furthermore', 'moreover', 'however', 'therefore', 'thus', 'hence', 'consequently', 'meanwhile', 'finally', 'first', 'firstly', 'second', 'secondly', 'third', 'next', 'then', 'afterwards', 'similarly', 'likewise', 'instead', 'otherwise', 'nevertheless', 'nonetheless', 'although', 'because', 'since', 'unless', 'whereas', 'while', 'for example', 'for instance', 'in addition', 'as a result', 'in fact', 'in contrast', 'on the other hand', 'in short', 'in conclusion', 'to sum up', 'above all', 'of course', 'after all', 'in other words', 'such as', 'especially', 'in particular', 'overall', 'ultimately', 'specifically', 'namely', 'indeed', 'accordingly', 'conversely', 'subsequently', 'previously', 'so that', 'even though', 'as well as', 'in the end', 'to begin with', 'at the same time', 'by contrast', 'that said' );

	/** Irregular past participles that follow "is/was/been…" in the passive. */
	const PARTICIPLES = array( 'built', 'made', 'done', 'given', 'taken', 'seen', 'known', 'shown', 'written', 'found', 'held', 'kept', 'left', 'lost', 'paid', 'sold', 'sent', 'told', 'thought', 'brought', 'bought', 'caught', 'taught', 'put', 'set', 'cut', 'hit', 'won', 'begun', 'chosen', 'driven', 'eaten', 'fallen', 'forgotten', 'frozen', 'hidden', 'ridden', 'spoken', 'stolen', 'torn', 'worn', 'broken', 'drawn', 'grown', 'thrown', 'meant', 'spent', 'felt', 'heard', 'led', 'met', 'read', 'run', 'said', 'understood', 'bound', 'fed', 'hung', 'laid', 'lent', 'shot', 'shut', 'split', 'spread', 'struck', 'sworn', 'swept' );

	/**
	 * Words many readers find exclusionary, with plainer alternatives.
	 *
	 * @return array term => alternatives
	 */
	public static function inclusive_terms() {
		return (array) apply_filters(
			'aether_seo_inclusive_terms',
			array(
				'whitelist'     => 'allowlist',
				'blacklist'     => 'blocklist, denylist',
				'master/slave'  => 'primary/replica',
				'manpower'      => 'workforce, staff',
				'mankind'       => 'humanity, people',
				'man-made'      => 'artificial, synthetic',
				'man-hours'     => 'work hours, person-hours',
				'chairman'      => 'chair, chairperson',
				'policeman'     => 'police officer',
				'fireman'       => 'firefighter',
				'mailman'       => 'mail carrier',
				'salesman'      => 'salesperson',
				'businessman'   => 'businessperson',
				'crazy'         => 'wild, surprising',
				'insane'        => 'unbelievable, extreme',
				'lame'          => 'weak, dull',
				'crippled'      => 'disabled, impaired',
				'handicapped'   => 'disabled',
				'tone-deaf'     => 'insensitive',
				'grandfathered' => 'legacy, exempt',
				'you guys'      => 'everyone, you all',
				'spirit animal' => 'favorite, inspiration',
				'sanity check'  => 'quick check',
				'the elderly'   => 'older people',
			)
		);
	}

	/**
	 * @param array  $doc  Analyzer::parse() output.
	 * @param string $lang Locale, e.g. en_US.
	 * @return array score, checks.
	 */
	public static function score( array $doc, $lang ) {
		$c         = array();
		$english   = 0 === stripos( (string) $lang, 'en' );
		$sentences = array_values(
			array_filter(
				$doc['sentences'],
				function ( $s ) {
					return count( Text::words( $s ) ) > 0;
				}
			)
		);
		$count     = count( $sentences );
		$words     = $doc['word_count'];
		if ( $words < 50 || $count < 3 ) {
			$c[] = Analyzer::check( 'read_short', 'ok', 1, __( 'Not enough text to judge readability yet.', 'aether-seo' ) );
			return Analyzer::total( $c );
		}

		// Long sentences.
		$long = 0;
		foreach ( $sentences as $s ) {
			if ( count( Text::words( $s ) ) > 20 ) {
				++$long;
			}
		}
		$share = $long / $count * 100;
		if ( $share <= 25 ) {
			$c[] = Analyzer::check( 'long_sentences', 'good', 2, __( 'Few sentences are over 20 words.', 'aether-seo' ) );
		} else {
			/* translators: %d: percent of sentences. */
			$c[] = Analyzer::check( 'long_sentences', $share <= 30 ? 'ok' : 'bad', 2, sprintf( __( '%d%% of sentences are over 20 words.', 'aether-seo' ), (int) round( $share ) ), __( 'Keep it to a quarter or less: split long sentences in two.', 'aether-seo' ) );
		}

		// Long paragraphs.
		$long_p = 0;
		foreach ( $doc['paragraphs'] as $p ) {
			if ( count( Text::words( $p ) ) > 150 ) {
				++$long_p;
			}
		}
		$c[] = $long_p
			/* translators: %d: paragraphs. */
			? Analyzer::check( 'long_paragraphs', 'bad', 2, sprintf( _n( '%d paragraph is over 150 words.', '%d paragraphs are over 150 words.', $long_p, 'aether-seo' ), $long_p ), __( 'Break walls of text into shorter paragraphs.', 'aether-seo' ) )
			: Analyzer::check( 'long_paragraphs', 'good', 2, __( 'No paragraph is too long.', 'aether-seo' ) );

		// Three or more sentences in a row opening with the same word.
		$run   = 1;
		$worst = 1;
		$word  = '';
		$prev  = '';
		foreach ( $sentences as $s ) {
			$first = Text::lower( (string) current( Text::words( $s ) ) );
			$run   = ( '' !== $first && $first === $prev ) ? $run + 1 : 1;
			if ( $run > $worst ) {
				$worst = $run;
				$word  = $first;
			}
			$prev = $first;
		}
		$c[] = $worst >= 3
			/* translators: 1: sentences, 2: word. */
			? Analyzer::check( 'openings', 'bad', 1, sprintf( __( '%1$d sentences in a row start with "%2$s".', 'aether-seo' ), $worst, $word ), __( 'Vary how sentences begin.', 'aether-seo' ) )
			: Analyzer::check( 'openings', 'good', 1, __( 'Sentence openings are varied.', 'aether-seo' ) );

		if ( $english ) {
			$c[] = self::flesch_check( $sentences, $doc['words'] );
			$c[] = self::passive_check( $sentences );
			$c[] = self::transition_check( $sentences );
			$c[] = self::inclusive_check( $doc['text'] );
		}
		return Analyzer::total( $c );
	}

	/**
	 * @param string[] $sentences Sentences.
	 * @param string[] $words     Words.
	 * @return array Check.
	 */
	private static function flesch_check( $sentences, $words ) {
		$ease = self::flesch( count( $sentences ), $words );
		/* translators: %s: Flesch reading ease score. */
		$label = sprintf( __( 'Flesch reading ease is %s.', 'aether-seo' ), number_format_i18n( $ease, 1 ) );
		if ( $ease >= 60 ) {
			return Analyzer::check( 'flesch', 'good', 3, $label . ' ' . __( 'Easy to read.', 'aether-seo' ) );
		}
		return Analyzer::check( 'flesch', $ease >= 50 ? 'ok' : 'bad', 3, $label, __( 'Use shorter sentences and plainer words (60 or more reads easily).', 'aether-seo' ) );
	}

	/**
	 * Flesch reading ease (English).
	 *
	 * @param int      $sentences Sentence count.
	 * @param string[] $words     Words.
	 * @return float
	 */
	public static function flesch( $sentences, array $words ) {
		$n = count( $words );
		if ( ! $n || ! $sentences ) {
			return 0.0;
		}
		$syllables = 0;
		foreach ( $words as $w ) {
			$syllables += self::syllables( $w );
		}
		return round( 206.835 - 1.015 * ( $n / $sentences ) - 84.6 * ( $syllables / $n ), 1 );
	}

	/**
	 * Rough English syllable count: vowel groups, minus a silent final e.
	 *
	 * @param string $word Word.
	 * @return int
	 */
	public static function syllables( $word ) {
		$word = preg_replace( '/[^a-z]/', '', strtolower( $word ) );
		if ( '' === $word ) {
			return 1;
		}
		if ( strlen( $word ) <= 3 ) {
			return 1;
		}
		$word  = preg_replace( '/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $word );
		$word  = preg_replace( '/^y/', '', $word );
		$count = preg_match_all( '/[aeiouy]{1,2}/', $word );
		return max( 1, (int) $count );
	}

	/**
	 * @param string[] $sentences Sentences.
	 * @return array Check.
	 */
	private static function passive_check( $sentences ) {
		$passive = 0;
		foreach ( $sentences as $s ) {
			if ( self::is_passive( $s ) ) {
				++$passive;
			}
		}
		$share = $passive / count( $sentences ) * 100;
		if ( $share <= 10 ) {
			return Analyzer::check( 'passive', 'good', 2, __( 'Little passive voice.', 'aether-seo' ) );
		}
		/* translators: %d: percent of sentences. */
		return Analyzer::check( 'passive', $share <= 15 ? 'ok' : 'bad', 2, sprintf( __( '%d%% of sentences use the passive voice.', 'aether-seo' ), (int) round( $share ) ), __( 'Say who does what: "The lender approves the loan" beats "The loan is approved".', 'aether-seo' ) );
	}

	/**
	 * @param string $sentence Sentence.
	 * @return bool A form of "be/get" followed by a past participle.
	 */
	public static function is_passive( $sentence ) {
		$irregular = implode( '|', self::PARTICIPLES );
		return (bool) preg_match( '/\b(am|is|are|was|were|be|been|being|get|gets|got|gotten|getting)\s+(?:\w+ly\s+)?(?:\w{3,}ed|' . $irregular . ')\b/i', $sentence );
	}

	/**
	 * @param string[] $sentences Sentences.
	 * @return array Check.
	 */
	private static function transition_check( $sentences ) {
		$with = 0;
		$re   = '/\b(' . implode( '|', array_map( 'preg_quote', self::TRANSITIONS ) ) . ')\b/i';
		foreach ( $sentences as $s ) {
			if ( preg_match( $re, $s ) ) {
				++$with;
			}
		}
		$share = $with / count( $sentences ) * 100;
		if ( $share >= 30 ) {
			return Analyzer::check( 'transitions', 'good', 2, __( 'Transition words connect the ideas.', 'aether-seo' ) );
		}
		/* translators: %d: percent of sentences. */
		return Analyzer::check( 'transitions', $share >= 20 ? 'ok' : 'bad', 2, sprintf( __( 'Only %d%% of sentences use a transition word.', 'aether-seo' ), (int) round( $share ) ), __( 'Words like "however", "for example" and "as a result" guide the reader (aim for 30%).', 'aether-seo' ) );
	}

	/**
	 * @param string $text Plain text.
	 * @return array Check.
	 */
	private static function inclusive_check( $text ) {
		$found = self::exclusionary( $text );
		if ( ! $found ) {
			return Analyzer::check( 'inclusive', 'good', 1, __( 'No exclusionary terms found.', 'aether-seo' ) );
		}
		$tips = array();
		foreach ( $found as $term => $alt ) {
			/* translators: 1: term, 2: alternatives. */
			$tips[] = sprintf( __( '"%1$s" (try %2$s)', 'aether-seo' ), $term, $alt );
		}
		/* translators: %s: list of terms. */
		return Analyzer::check( 'inclusive', 'ok', 1, sprintf( __( 'Possibly exclusionary: %s.', 'aether-seo' ), implode( ', ', $tips ) ), __( 'Check whether a more inclusive word says it as well.', 'aether-seo' ) );
	}

	/**
	 * @param string $text Plain text.
	 * @return array term => alternatives, for the terms found.
	 */
	public static function exclusionary( $text ) {
		$lower = Text::lower( $text );
		$found = array();
		foreach ( self::inclusive_terms() as $term => $alt ) {
			if ( preg_match( '/(?<![\p{L}-])' . preg_quote( $term, '/' ) . '(?![\p{L}-])/u', $lower ) ) {
				$found[ $term ] = $alt;
			}
		}
		return $found;
	}
}
