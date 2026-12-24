<?php
/**
 * Display of works' dates.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A work's date is a year, optionally with an end year and with words that
 * replace both on display ("mid-19th century"). Sorting and filtering use the
 * years.
 *
 * BCE years are negative (-664 is 664 BCE) and there is no year 0. Years are
 * stored as the first day of the year, with four digits: "1887-01-01", or
 * "-0664-01-01" for 664 BCE.
 */
final class Dates {

	/**
	 * `work.date_label`: the displayed date.
	 *
	 * @param int $post_id Work.
	 * @return string Plain text: the words if set, otherwise the year or range ("1830–32",
	 *                "1899–1901"), or empty.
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
	 * Format a year: "1887" or "664 BCE".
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
	 * Format a range of years: "1830–32", "664–525 BCE" or "50 BCE–20 CE".
	 *
	 * @param int $from First year.
	 * @param int $to   Last year. Omitted if empty or earlier.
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

		// Within a century, abbreviate the end year to two digits.
		$end = $from >= 1000 && intdiv( $from, 100 ) === intdiv( $to, 100 ) ? sprintf( '%02d', $to % 100 ) : (string) $to;

		return $from . '–' . $end;
	}

	/**
	 * Format a period with full years: "2015–2021".
	 *
	 * @param int $from First year, or 0 if unknown.
	 * @param int $to   Last year.
	 * @return string Plain text.
	 */
	public static function span( $from, $to ) {
		if ( $from < 0 && $to > $from ) {
			return self::range( $from, $to );
		}

		/* translators: 1: year of birth or forming, 2: year of death or disbanding. */
		return sprintf( __( '%1$s–%2$s', 'galerio-core' ), $from ? self::year( $from ) : '?', self::year( $to ) );
	}

	/**
	 * `profile.lifespan_label`: a profile's displayed years, if shown.
	 *
	 * @param int $post_id Profile.
	 * @return string Plain text: "b. 1840 – d. 1926" for an individual, "est. 2015" or
	 *                "2015–2021" for a collective, or empty.
	 */
	public static function lifespan( $post_id ) {
		if ( ! galerio_get_field( 'profile.show_lifespan', $post_id ) ) {
			return '';
		}

		$from = (int) galerio_get_field( 'profile.year_of_birth', $post_id );
		$to   = (int) galerio_get_field( 'profile.year_of_death', $post_id );

		if ( galerio_get_field( 'profile.is_collective', $post_id ) ) {
			if ( $to ) {
				return self::span( $from, $to );
			}

			/* translators: %s: the year a collective was formed. "est." is short for "established". */
			return $from ? sprintf( __( 'est. %s', 'galerio-core' ), self::year( $from ) ) : '';
		}

		$years = array();

		if ( $from ) {
			/* translators: %s: year of birth. "b." is short for "born". */
			$years[] = sprintf( __( 'b. %s', 'galerio-core' ), self::year( $from ) );
		}

		if ( $to ) {
			/* translators: %s: year of death. "d." is short for "died". */
			$years[] = sprintf( __( 'd. %s', 'galerio-core' ), self::year( $to ) );
		}

		return implode( ' – ', $years );
	}

	/**
	 * Convert a year to its stored format.
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function row( $year ) {
		return ( $year < 0 ? '-' : '' ) . sprintf( '%04d-01-01', abs( $year ) );
	}

	/**
	 * Convert a year to ISO 8601, where 1 BCE is year 0.
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function iso( $year ) {
		$iso = $year < 0 ? $year + 1 : $year;

		return ( $iso < 0 ? '-' : '' ) . sprintf( '%04d', abs( $iso ) );
	}
}
