<?php
/**
 * Reads the period a date in words covers.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Works dated only in words ("mid-19th century") are sorted by the period
 * those words cover. It's for sorting alone: pages show the words as written,
 * and the period isn't given to anyone as the work's date.
 *
 * A work's Year always comes first. Without one, the start of the period is
 * kept in a hidden field when the words are saved, and the archives sort by
 * that. Words that can't be read leave the work at the end of the list.
 *
 * English is understood: years, ranges, "c. 1850", decades, centuries and
 * millennia, with early, mid, late, halves, thirds and quarters, and BCE.
 * "Early", "mid" and "late" are the thirds of their century. Other languages
 * and wordings can be added with the galerio_date_period filter.
 */
final class Date_Words {

	/**
	 * Hidden post meta: the year the period starts, stored as years are.
	 */
	const META = '_galerio_date_words_year';

	/**
	 * Option: the version of the rules every work was last read with.
	 */
	const VERSION_OPTION = 'galerio_date_words_version';

	/**
	 * Raise when the rules change, so works are read again.
	 */
	const VERSION = '1';

	/**
	 * Parts of a period: where each starts and ends, in hundredths.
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
	 * Centuries and millennia written out.
	 */
	const ORDINALS = array( 'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth', 'eleventh', 'twelfth', 'thirteenth', 'fourteenth', 'fifteenth', 'sixteenth', 'seventeenth', 'eighteenth', 'nineteenth', 'twentieth', 'twenty-first' );

	/**
	 * What joins the two ends of a range.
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
	 * The period some words cover.
	 *
	 * @param string $words Date in words.
	 * @return int[]|null First and last year, negative for BCE, or null when
	 *                    the words can't be read.
	 */
	public static function period( $words ) {
		$words = trim( wp_strip_all_tags( (string) $words ) );

		/**
		 * Filters the period a date in words covers, e.g. to read another
		 * language. It's used to sort works that have no year. Works are read
		 * as they're saved, and all of them again once the
		 * galerio_date_words_version option is deleted.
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
	 * Read words in English. Every date in them counts, so "modelled 1846,
	 * cast 1907" covers 1846 to 1907.
	 *
	 * @param string $words Date in words.
	 * @return int[]|null
	 */
	private static function read( $words ) {
		$text = self::tidy( $words );

		// Years "before present" count from elsewhere.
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
	 * Put words in one plain form: lower case, one kind of dash, one word for
	 * each idea, and none that only say how sure the date is.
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
		// Thousands with a comma, and the year of a full date in numbers.
		$text = preg_replace( '/(\d),(?=\d{3}(?!\d))/', '$1', $text );
		$text = preg_replace( '/\b(\d{4})-\d{2}-\d{2}\b/', '$1', $text );
		$text = preg_replace( '/\b(?:circa|ca|c)\b\.?\s*/', '', $text );
		$text = preg_replace( '/\b(?:probably|possibly|perhaps|about|around|approximately|likely)\s+/', '', $text );
		$text = preg_replace( '/\b(?:start|beginning) of\b/', 'early', $text );
		$text = preg_replace( '/\bend of\b/', 'late', $text );
		$text = preg_replace( '/\b(?:middle of|middle|mid\.)(?=\s)/', 'mid', $text );
		// Ordinals written out, before "century" or at the start of a range.
		$text = preg_replace_callback( "/\b($ordinals)(?=[\s-]+(?:century|centuries|millennium|millennia)\b)/", $number, $text );
		$text = preg_replace_callback( "/\b($ordinals)(?=" . self::JOINER . '(?:(?:early|mid|late)[\s-]+)?\d+(?:st|nd|rd|th)\b)/', $number, $text );
		$text = preg_replace( '/(st|nd|rd|th)-(century|centuries|millennium|millennia)\b/', '$1 $2', $text );
		$text = preg_replace( '/\b(early|mid|late)-(?=\d)/', '$1 ', $text );
		// "Mid- to late 19th century" is from the middle of it to the end.
		$text = preg_replace( '/\b(early|mid|late)(?:-?\s*(?:to|or|and)\s+|\s*[-\/]\s*(?:to[\s-]+)?)(early|mid|late)\s+(?:of )?(?:the )?(\d+(?:st|nd|rd|th) (?:century|millennium)(?: (?:bce|ce))?|\d+s(?: (?:bce|ce))?)/', '$1 $3 - $2 $3', $text );

		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Give the ends of a range what only one of them says: "14th–17th
	 * century", "664–525 BCE" and "1887–89".
	 *
	 * @param array[] $dates Dates found, in order.
	 * @param string  $text  The tidied words.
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

			// The rest of the year is the first one's.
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
	 * The years one date covers.
	 *
	 * @param array $date  Date from share().
	 * @param bool  $plain Whether the words are nothing but a year or a range.
	 * @return int[]|null First and last year, or null when it isn't a date.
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

			// "18th Dynasty" and "the 2nd version" aren't dates.
			if ( ! isset( $length[ $date['unit'] ] ) ) {
				return null;
			}

			$length = $length[ $date['unit'] ];
			$from   = $is_bce ? -$number * $length : ( $number - 1 ) * $length + 1;
		} elseif ( $date['decade'] ) {
			// "1850s" is a decade, and "1800s" a century.
			if ( $number % 10 || $date['digits'] < 3 ) {
				return null;
			}

			$length = $number % 100 ? 10 : 100;
			$from   = $is_bce ? -$number - $length + 1 : $number;
		} else {
			// A short number on its own could be anything, such as a day.
			if ( ! $date['era'] && ! ( 4 === $date['digits'] || ( 3 === $date['digits'] && $plain ) ) ) {
				return null;
			}

			$length = 1;
			$from   = $is_bce ? -$number : $number;
		}

		// Nothing is dated far ahead, so it's some other number.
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
	 * Keep the start of a work's period for sorting.
	 *
	 * @param int    $post_id Work.
	 * @param string $words   Its date in words.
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
	 * Whether some post meta is a work's date in words.
	 *
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	private static function is_words( $post_id, $key ) {
		return galerio_fields()->get( 'work.date_text' )->source === $key && 'galerio_work' === get_post_type( $post_id );
	}

	/**
	 * Read a date in words as it's saved, however that happens.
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
	 * Forget the period once the words are removed.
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
	 * Read every work's date in words once, for works saved before this or by
	 * older rules.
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
	 * A route for the editor, to say how words being typed are read.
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
