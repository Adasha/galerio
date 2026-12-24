<?php
/**
 * Reads the period a date in words covers.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Derives a sortable year for works dated only in words, e.g. "mid-19th
 * century".
 *
 * Used for sorting only and never displayed. Year takes precedence; otherwise
 * the start of the period is stored in hidden meta on save. Unrecognised text
 * sorts last.
 *
 * Supports English years, ranges, "c. 1850", decades, centuries and millennia,
 * with early, mid, late, halves, thirds, quarters and BCE. "Early", "mid" and
 * "late" are thirds of the period. Add other languages with the
 * galerio_date_period filter.
 */
final class Date_Words {

	/**
	 * Hidden post meta: first year of the period, in the stored year format.
	 */
	const META = '_galerio_date_words_year';

	/**
	 * Option: rules version last applied to all works.
	 */
	const VERSION_OPTION = 'galerio_date_words_version';

	/**
	 * Increment when the rules change, to reprocess all works.
	 */
	const VERSION = '1';

	/**
	 * Start and end of each part of a period, in hundredths.
	 */
	const PARTS = array(
		'early'          => array( 0, 33 ),
		'mid'            => array( 33, 66 ),
		'late'           => array( 66, 100 ),
		'first half'     => array( 0, 50 ),
		'second half'    => array( 50, 100 ),
		'last half'      => array( 50, 100 ),
		'first third'    => array( 0, 33 ),
		'second third'   => array( 33, 66 ),
		'last third'     => array( 66, 100 ),
		'first quarter'  => array( 0, 25 ),
		'second quarter' => array( 25, 50 ),
		'third quarter'  => array( 50, 75 ),
		'fourth quarter' => array( 75, 100 ),
		'last quarter'   => array( 75, 100 ),
	);

	/**
	 * Ordinals for centuries and millennia.
	 */
	const ORDINALS = array( 'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth', 'eleventh', 'twelfth', 'thirteenth', 'fourteenth', 'fifteenth', 'sixteenth', 'seventeenth', 'eighteenth', 'nineteenth', 'twentieth', 'twenty-first' );

	/**
	 * Range separators.
	 */
	const JOINER = '(?:\s*[-\/]\s*|\s+(?:to|or|and)\s+)';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'added_post_meta', array( __CLASS__, 'on_save' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_save' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_delete' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'read_all' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Period covered by a date in words.
	 *
	 * @param string $words Date in words.
	 * @return int[]|null First and last year, negative for BCE, or null when unrecognised.
	 */
	public static function period( $words ) {
		$words = trim( wp_strip_all_tags( (string) $words ) );

		/**
		 * Filters the period of a date in words, e.g. to support another
		 * language.
		 *
		 * Applied when a work is saved. Delete the galerio_date_words_version
		 * option to reprocess all works.
		 *
		 * @param int[]|null $period First and last year, negative for BCE, or null.
		 * @param string     $words  Date in words.
		 */
		$period = apply_filters( 'galerio_date_period', '' === $words ? null : self::read( $words ), $words );

		if ( ! is_array( $period ) || 2 !== count( $period ) ) {
			return null;
		}

		$period = array_map( 'intval', array_values( $period ) );
		sort( $period );

		return $period[0] && $period[1] ? $period : null;
	}

	/**
	 * Parse English text. All dates count, so "modelled 1846, cast 1907" covers
	 * 1846 to 1907.
	 *
	 * @param string $words Date in words.
	 * @return int[]|null
	 */
	private static function read( $words ) {
		$text = self::tidy( $words );

		// "Before present" years use a different epoch.
		if ( preg_match( '/\d\s*bp\b/', $text ) ) {
			return null;
		}

		$parts = 'early|mid|late|(?:first|second|third|fourth|last) (?:half|third|quarter)';

		preg_match_all(
			"/\b(?:(?<part>$parts) (?:of )?(?:the )?)?(?:(?<ad>ce) )?(?<!\d)(?<number>\d{1,6})(?:(?<ordinal>st|nd|rd|th)\b(?: (?<unit>century|centuries|millennium|millennia)\b)?|(?<decade>s)\b|(?!\w))(?: (?<era>bce|ce)\b)?/",
			$text,
			$found,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		$dates = array();

		foreach ( $found as $match ) {
			$get     = function ( $name ) use ( $match ) {
				return isset( $match[ $name ] ) && $match[ $name ][1] >= 0 ? $match[ $name ][0] : '';
			};
			$dates[] = array(
				'part'    => $get( 'part' ),
				'number'  => (int) $get( 'number' ),
				'digits'  => strlen( $get( 'number' ) ),
				'ordinal' => '' !== $get( 'ordinal' ),
				'unit'    => substr( $get( 'unit' ), 0, 4 ),
				'decade'  => '' !== $get( 'decade' ),
				'era'     => $get( 'era' ) ? $get( 'era' ) : $get( 'ad' ),
				'start'   => $match[0][1],
				'end'     => $match[0][1] + strlen( $match[0][0] ),
			);
		}

		$years = array();

		foreach ( self::share( $dates, $text ) as $date ) {
			$span = self::span( $date, preg_match( '/^\d{3}(?:' . self::JOINER . '\d{3,4})?$/', $text ) );

			if ( $span ) {
				array_push( $years, ...$span );
			}
		}

		return $years ? array( min( $years ), max( $years ) ) : null;
	}

	/**
	 * Normalise text for parsing: lower case, one dash style, one word per
	 * concept, and no qualifiers of certainty.
	 *
	 * @param string $words Date in words.
	 * @return string
	 */
	private static function tidy( $words ) {
		$text = strtolower( html_entity_decode( $words, ENT_QUOTES, 'UTF-8' ) );
		$text = str_replace( array( '‐', '‑', '‒', '–', '—', '−' ), '-', $text );
		$text = str_replace( "\u{00A0}", ' ', $text );

		$ordinals = implode( '|', array_reverse( self::ORDINALS ) );
		$number   = function ( $found ) {
			return ( array_search( $found[1], self::ORDINALS, true ) + 1 ) . 'th';
		};

		$text = preg_replace( '/\bb\.?\s?c\.?\s?e\b\.?|\bb\.?\s?c\b\.?/', 'bce', $text );
		$text = preg_replace( '/\ba\.?\s?d\b\.?|\bc\.\s?e\b\.?/', 'ce', $text );
		$text = preg_replace( '/(\d)(bce|ce)\b/', '$1 $2', $text );
		// Remove thousands separators and reduce full numeric dates to the year.
		$text = preg_replace( '/(\d),(?=\d{3}(?!\d))/', '$1', $text );
		$text = preg_replace( '/\b(\d{4})-\d{2}-\d{2}\b/', '$1', $text );
		$text = preg_replace( '/\b(?:circa|ca|c)\b\.?\s*/', '', $text );
		$text = preg_replace( '/\b(?:probably|possibly|perhaps|about|around|approximately|likely)\s+/', '', $text );
		$text = preg_replace( '/\b(?:start|beginning) of\b/', 'early', $text );
		$text = preg_replace( '/\bend of\b/', 'late', $text );
		$text = preg_replace( '/\b(?:middle of|middle|mid\.)(?=\s)/', 'mid', $text );
		// Convert ordinal words before "century" or at the start of a range.
		$text = preg_replace_callback( "/\b($ordinals)(?=[\s-]+(?:century|centuries|millennium|millennia)\b)/", $number, $text );
		$text = preg_replace_callback( "/\b($ordinals)(?=" . self::JOINER . '(?:(?:early|mid|late)[\s-]+)?\d+(?:st|nd|rd|th)\b)/', $number, $text );
		$text = preg_replace( '/(st|nd|rd|th)-(century|centuries|millennium|millennia)\b/', '$1 $2', $text );
		$text = preg_replace( '/\b(early|mid|late)-(?=\d)/', '$1 ', $text );
		// "Mid- to late 19th century" runs from the middle to the end.
		$text = preg_replace( '/\b(early|mid|late)(?:-?\s*(?:to|or|and)\s+|\s*[-\/]\s*(?:to[\s-]+)?)(early|mid|late)\s+(?:of )?(?:the )?(\d+(?:st|nd|rd|th) (?:century|millennium)(?: (?:bce|ce))?|\d+s(?: (?:bce|ce))?)/', '$1 $3 - $2 $3', $text );

		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Copy shared parts between the ends of a range: "14th–17th century",
	 * "664–525 BCE" and "1887–89".
	 *
	 * @param array[] $dates Dates found, in order.
	 * @param string  $text  Text from tidy().
	 * @return array[]
	 */
	private static function share( array $dates, $text ) {
		$joined = function ( $first, $second ) use ( $text ) {
			return 1 === preg_match( '/^' . self::JOINER . '$/', substr( $text, $first['end'], $second['start'] - $first['end'] ) );
		};

		for ( $i = count( $dates ) - 2; $i >= 0; $i-- ) {
			if ( ! $joined( $dates[ $i ], $dates[ $i + 1 ] ) ) {
				continue;
			}

			if ( $dates[ $i ]['ordinal'] && ! $dates[ $i ]['unit'] ) {
				$dates[ $i ]['unit'] = $dates[ $i + 1 ]['unit'];
			}

			if ( ! $dates[ $i ]['era'] ) {
				$dates[ $i ]['era'] = $dates[ $i + 1 ]['era'];
			}
		}

		$total = count( $dates );

		for ( $i = 1; $i < $total; $i++ ) {
			$before = $dates[ $i - 1 ];

			if ( ! $joined( $before, $dates[ $i ] ) ) {
				continue;
			}

			if ( ! $dates[ $i ]['era'] ) {
				$dates[ $i ]['era'] = $before['era'];
			}

			// Two-digit end years inherit the century of the start year.
			if ( 4 === $before['digits'] && 2 === $dates[ $i ]['digits'] && ! $dates[ $i ]['ordinal'] && $dates[ $i ]['decade'] === $before['decade'] && 'bce' !== $before['era'] ) {
				$year = $before['number'] - $before['number'] % 100 + $dates[ $i ]['number'];

				if ( $year > $before['number'] ) {
					$dates[ $i ]['number'] = $year;
					$dates[ $i ]['digits'] = 4;
				}
			}
		}

		return $dates;
	}

	/**
	 * Years covered by a date.
	 *
	 * @param array $date  Date from share().
	 * @param bool  $plain Whether the text is only a year or range.
	 * @return int[]|null First and last year, or null when it is not a date.
	 */
	private static function span( array $date, $plain ) {
		$number = $date['number'];
		$is_bce = 'bce' === $date['era'];

		if ( $number < 1 ) {
			return null;
		}

		if ( $date['ordinal'] ) {
			$length = array(
				'cent' => 100,
				'mill' => 1000,
			);

			// Excludes e.g. "18th Dynasty" and "the 2nd version".
			if ( ! isset( $length[ $date['unit'] ] ) ) {
				return null;
			}

			$length = $length[ $date['unit'] ];
			$from   = $is_bce ? -$number * $length : ( $number - 1 ) * $length + 1;
		} elseif ( $date['decade'] ) {
			// "1850s" is a decade, "1800s" a century.
			if ( $number % 10 || $date['digits'] < 3 ) {
				return null;
			}

			$length = $number % 100 ? 10 : 100;
			$from   = $is_bce ? -$number - $length + 1 : $number;
		} else {
			// Short standalone numbers are ambiguous, e.g. a day.
			if ( ! $date['era'] && ! ( 4 === $date['digits'] || ( 3 === $date['digits'] && $plain ) ) ) {
				return null;
			}

			$length = 1;
			$from   = $is_bce ? -$number : $number;
		}

		// Years far in the future are not dates.
		if ( $from > (int) gmdate( 'Y' ) + 10 ) {
			return null;
		}

		if ( ! $date['part'] || 1 === $length ) {
			return array( $from, $from + $length - 1 );
		}

		list( $first, $last ) = self::PARTS[ $date['part'] ];

		return array(
			$from + (int) round( $length * $first / 100 ),
			$from + (int) round( $length * $last / 100 ) - 1,
		);
	}

	/**
	 * Store the start of a work's period for sorting.
	 *
	 * @param int    $post_id Work.
	 * @param string $words   Date in words.
	 */
	private static function keep( $post_id, $words ) {
		$period = self::period( $words );

		if ( $period ) {
			update_post_meta( $post_id, self::META, Dates::row( $period[0] ) );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	/**
	 * Whether a meta key is a work's date in words.
	 *
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	private static function is_words( $post_id, $key ) {
		return galerio_fields()->get( 'work.date_text' )->source === $key && 'galerio_work' === get_post_type( $post_id );
	}

	/**
	 * Process a date in words whenever its meta is saved.
	 *
	 * @param int    $meta_id Meta row.
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 */
	public static function on_save( $meta_id, $post_id, $key, $value ) {
		if ( self::is_words( $post_id, $key ) ) {
			self::keep( $post_id, is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/**
	 * Remove the stored period with the words.
	 *
	 * @param int[]  $meta_ids Meta rows.
	 * @param int    $post_id  Post.
	 * @param string $key      Meta key.
	 */
	public static function on_delete( $meta_ids, $post_id, $key ) {
		if ( self::is_words( $post_id, $key ) ) {
			delete_post_meta( $post_id, self::META );
		}
	}

	/**
	 * Process all works not yet read with the current rules.
	 */
	public static function read_all() {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs once per version of the rules.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'galerio_work' AND m.meta_key = %s AND m.meta_value <> ''",
				galerio_fields()->get( 'work.date_text' )->source
			)
		);

		foreach ( $rows as $row ) {
			self::keep( (int) $row->post_id, $row->meta_value );
		}

		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Register the editor route that previews how text is parsed.
	 */
	public static function register_route() {
		register_rest_route(
			'galerio/v1',
			'/date-period',
			array(
				'methods'             => 'GET',
				'callback'            => function ( $request ) {
					$period = self::period( $request['words'] );

					return array( 'period' => $period ? Dates::range( $period[0], $period[1] ) : '' );
				},
				'permission_callback' => function () {
					return current_user_can( get_post_type_object( 'galerio_work' )->cap->edit_posts );
				},
				'args'                => array(
					'words' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 255,
					),
				),
			)
		);
	}
}
