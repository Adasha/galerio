<?php
/**
 * Tile and mosaic arrangements for the Gallery block.
 *
 * @package Galerio\Blocks
 */

namespace Galerio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Arranges images so that every row is full, in the order given.
 *
 * Calculated here because CSS alone leaves gaps in the last rows, or reorders
 * images to fill them.
 */
final class Gallery_Layouts {

	/**
	 * Tiles: rows of uncropped images with equal heights.
	 *
	 * @param float[] $ratios  Width divided by height of each image.
	 * @param int     $columns Approximate images per row.
	 * @return array[] For each image, `share` (fraction of the row's width,
	 *                 without gaps) and `count` (images in the row).
	 */
	public static function tiles( $ratios, $columns ) {
		if ( 1 === $columns ) {
			return array_fill(
				0,
				count( $ratios ),
				array(
					'share' => 1,
					'count' => 1,
				)
			);
		}

		$count = count( $ratios );
		$total = array_sum( $ratios );
		$rows  = max( 1, (int) round( $count / $columns ) );
		$sets  = array();
		$width = 0;

		// An image goes in the row that its centre falls in.
		foreach ( $ratios as $ratio ) {
			$row            = min( $rows - 1, (int) floor( ( $width + $ratio / 2 ) / $total * $rows ) );
			$sets[ $row ][] = $ratio;
			$width         += $ratio;
		}

		$tiles = array();
		$last  = array_key_last( $sets );

		foreach ( $sets as $row => $set ) {
			$sum = array_sum( $set );

			// Stops a final portrait image from being taller than the gallery is wide.
			if ( $row === $last ) {
				$sum = max( 1, $sum );
			}

			foreach ( $set as $ratio ) {
				$tiles[] = array(
					'share' => $ratio / $sum,
					'count' => count( $set ),
				);
			}
		}

		return $tiles;
	}

	/**
	 * Mosaic: bands with one large image and small ones beside it. The large image
	 * is on alternate sides. The last images are widened to fill their rows.
	 *
	 * @param int $count   Number of images.
	 * @param int $columns Columns.
	 * @return array[] For each image, the `columns` and `rows` it spans.
	 */
	public static function mosaic( $count, $columns ) {
		if ( 1 === $columns ) {
			return array_fill( 0, $count, self::tile( 1, 1 ) );
		}

		$side  = $columns - 2;
		$size  = $side ? 1 + 2 * $side : 3;
		$tiles = array();
		$right = false;

		for ( ; $count >= $size; $count -= $size ) {
			$band  = $side ? self::band( $side, $side, $side, $right ) : array_merge( array( self::tile( 2, 2 ) ), self::row( 2, 2, 1 ) );
			$tiles = array_merge( $tiles, $band );
			$right = ! $right;
		}

		if ( ! $count ) {
			return $tiles;
		}

		// A large image, if the others can fill the space beside it.
		$small = $count - 1;
		if ( $side && $small >= 2 * ceil( $side / 2 ) ) {
			return array_merge( $tiles, self::band( $side, (int) ceil( $small / 2 ), (int) floor( $small / 2 ), $right ) );
		}

		return array_merge( $tiles, self::row( $columns, $count, max( 1, (int) round( $columns / $count / 2 ) ) ) );
	}

	/**
	 * Two rows of small images beside a large one.
	 *
	 * @param int  $side   Columns beside the large image.
	 * @param int  $top    Images in the first row.
	 * @param int  $bottom Images in the second row.
	 * @param bool $right  Whether the large image is on the right.
	 * @return array[] Tiles, in reading order.
	 */
	private static function band( $side, $top, $bottom, $right ) {
		$large = array( self::tile( 2, 2 ) );
		$first = self::row( $side, $top, 1 );

		return array_merge( $right ? $first : $large, $right ? $large : $first, self::row( $side, $bottom, 1 ) );
	}

	/**
	 * Images that fill a row, with any extra columns given to the first ones.
	 *
	 * @param int $columns Columns to fill.
	 * @param int $count   Number of images.
	 * @param int $rows    Rows each image spans.
	 * @return array[] Tiles.
	 */
	private static function row( $columns, $count, $rows ) {
		$tiles = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$tiles[] = self::tile( intdiv( $columns, $count ) + ( $i < $columns % $count ? 1 : 0 ), $rows );
		}

		return $tiles;
	}

	/**
	 * A mosaic tile.
	 *
	 * @param int $columns Columns spanned.
	 * @param int $rows    Rows spanned.
	 * @return array
	 */
	private static function tile( $columns, $rows ) {
		return array(
			'columns' => $columns,
			'rows'    => $rows,
		);
	}
}
