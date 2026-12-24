<?php
/**
 * Checks stored fields.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Looks for two-way relationships whose sides disagree. It only reads.
 */
final class Check {

	/**
	 * Level of a result that needs looking at.
	 */
	const PROBLEM = 'problem';

	/**
	 * Level of a result that's for information.
	 */
	const NOTE = 'note';

	/**
	 * Run the check.
	 *
	 * @return array[] Results, each with level, check, item and detail.
	 */
	public static function run() {
		$results = array();
		$missing = array();

		foreach ( Relations::audit() as $issue ) {
			if ( Relations::MISSING === $issue['issue'] ) {
				$missing[ $issue['field'] ] = ( isset( $missing[ $issue['field'] ] ) ? $missing[ $issue['field'] ] : 0 ) + 1;
				continue;
			}

			$results[] = array(
				'level'  => self::PROBLEM,
				'check'  => 'one-way link',
				'item'   => sprintf( '%s #%d', $issue['field'], $issue['id'] ),
				'detail' => sprintf( 'lists #%d, but %s of #%d does not list it back', $issue['target'], $issue['inverse'], $issue['target'] ),
			);
		}

		foreach ( $missing as $key => $count ) {
			$results[] = array(
				'level'  => self::NOTE,
				'check'  => 'missing links',
				'item'   => $key,
				'detail' => sprintf( '%d link(s) to items that no longer exist or are of another type', $count ),
			);
		}

		return $results;
	}
}
