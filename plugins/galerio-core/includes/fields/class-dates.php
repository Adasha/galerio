<?php
/**
 * How a work's date is shown.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A work's date is a year, optionally a last year of a range, and optionally
 * words that stand in for both ("mid-19th century", "600–800 CE"). The years
 * stay numbers so works can be sorted and filtered; the words are only for
 * display.
 *
 * Years BCE are negative: -664 is 664 BCE, and there's no year 0. Every year is
 * stored as the date its year starts on, with four digits: "1887-01-01", or
 * "-0664-01-01" for 664 BCE.
 */
final class Dates {

	/**
	 * `work.date_label`: the date as shown.
	 *
	 * @param int $post_id Work.
	 * @return string Plain text: the words when there are any, otherwise the
	 *                year or range ("1830–32", "1899–1901"), or empty.
	 */
	public static function label( $post_id ) {
		$words = trim( (string) galerio_get_field( 'work.date_text', $post_id ) );

		if ( '' !== $words ) {
			return $words;
		}

		$from = (int) galerio_get_field( 'work.year', $post_id );
		$to   = (int) galerio_get_field( 'work.year_to', $post_id );

		if ( ! $from ) {
			return '';
		}

		return self::range( $from, $to );
	}

	/**
	 * A year as shown: "1887" or "664 BCE".
	 *
	 * @param int $year Year, negative for BCE.
	 * @return string Plain text.
	 */
	public static function year( $year ) {
		return $year < 0
			/* translators: %s: a year before the common era, e.g. "664". */
			? sprintf( __( '%s BCE', 'galerio-core' ), -$year )
			: (string) $year;
	}

	/**
	 * A range of years as shown: "1830–32", "664–525 BCE" or "50 BCE–20 CE".
	 *
	 * @param int $from First year.
	 * @param int $to   Last year. One that's empty or earlier is left out.
	 * @return string Plain text.
	 */
	public static function range( $from, $to ) {
		if ( ! $to || $to <= $from ) {
			return self::year( $from );
		}

		if ( $to < 0 ) {
			return -$from . '–' . self::year( $to );
		}

		if ( $from < 0 ) {
			/* translators: %s: a year of the common era, e.g. "20", in a range that starts before it. */
			return self::year( $from ) . '–' . sprintf( __( '%s CE', 'galerio-core' ), $to );
		}

		// Within a century only the last two digits of the end year are shown.
		$end = $from >= 1000 && intdiv( $from, 100 ) === intdiv( $to, 100 ) ? sprintf( '%02d', $to % 100 ) : (string) $to;

		return $from . '–' . $end;
	}

	/**
	 * A year as it's stored.
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function row( $year ) {
		return ( $year < 0 ? '-' : '' ) . sprintf( '%04d-01-01', abs( $year ) );
	}

	/**
	 * A year in ISO 8601, for structured data, where 1 BCE is year 0.
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function iso( $year ) {
		$iso = $year < 0 ? $year + 1 : $year;

		return ( $iso < 0 ? '-' : '' ) . sprintf( '%04d', abs( $iso ) );
	}
}
