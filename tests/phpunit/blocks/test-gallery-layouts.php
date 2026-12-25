<?php
/**
 * Gallery layout tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Blocks\Gallery_Layouts;

/**
 * Tests the tile and mosaic arrangements.
 *
 * @covers \Galerio\Blocks\Gallery_Layouts
 */
class Test_Gallery_Layouts extends Galerio_TestCase {

	/**
	 * Place mosaic tiles as CSS grid does without dense packing.
	 *
	 * @param array[] $tiles   Tiles.
	 * @param int     $columns Columns.
	 * @return array{0: int, 1: int} Cells filled, and cells in the rows used.
	 */
	private function place( $tiles, $columns ) {
		$cells = array();
		$row   = 0;
		$col   = 0;

		foreach ( $tiles as $tile ) {
			while ( ! $this->fits( $cells, $tile, $row, $col, $columns ) ) {
				++$col;
				if ( $col >= $columns ) {
					$col = 0;
					++$row;
				}
			}

			for ( $r = $row; $r < $row + $tile['rows']; $r++ ) {
				for ( $c = $col; $c < $col + $tile['columns']; $c++ ) {
					$cells[ "$r,$c" ] = $r;
				}
			}
			$col += $tile['columns'];
		}

		return array( count( $cells ), ( max( $cells ) + 1 ) * $columns );
	}

	/**
	 * Whether a tile fits at a position.
	 *
	 * @param array $cells   Filled cells.
	 * @param array $tile    Tile.
	 * @param int   $row     Row.
	 * @param int   $col     Column.
	 * @param int   $columns Columns.
	 * @return bool
	 */
	private function fits( $cells, $tile, $row, $col, $columns ) {
		if ( $col + $tile['columns'] > $columns ) {
			return false;
		}

		for ( $r = $row; $r < $row + $tile['rows']; $r++ ) {
			for ( $c = $col; $c < $col + $tile['columns']; $c++ ) {
				if ( isset( $cells[ "$r,$c" ] ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Mosaics have a tile for each image and no empty cells.
	 */
	public function test_mosaic_has_no_gaps() {
		for ( $columns = 2; $columns <= 8; $columns++ ) {
			for ( $count = 1; $count <= 40; $count++ ) {
				$tiles = Gallery_Layouts::mosaic( $count, $columns );
				$this->assertCount( $count, $tiles, "$count images, $columns columns" );

				list( $filled, $total ) = $this->place( $tiles, $columns );
				$this->assertSame( $total, $filled, "$count images, $columns columns" );
			}
		}
	}

	/**
	 * Mosaics start with a large image, then alternate its side.
	 */
	public function test_mosaic_alternates() {
		$large = array(
			'columns' => 2,
			'rows'    => 2,
		);

		$this->assertSame( array( 0, 4 ), array_keys( Gallery_Layouts::mosaic( 6, 3 ), $large, true ) );
		$this->assertSame( array( 0, 7 ), array_keys( Gallery_Layouts::mosaic( 10, 4 ), $large, true ) );
		$this->assertSame( array(), Gallery_Layouts::mosaic( 0, 3 ) );
	}

	/**
	 * Tiles keep the image order and fill each row.
	 */
	public function test_tiles_fill_rows() {
		$shapes = array( 0.8, 1.5, 0.67, 1.33, 1, 3, 0.5, 1.78 );

		for ( $columns = 2; $columns <= 8; $columns++ ) {
			for ( $count = 2; $count <= 40; $count++ ) {
				$ratios = array();
				for ( $i = 0; $i < $count; $i++ ) {
					$ratios[] = $shapes[ $i % count( $shapes ) ];
				}

				$tiles = Gallery_Layouts::tiles( $ratios, $columns );
				$this->assertCount( $count, $tiles );

				for ( $i = 0; $i < $count; $i += $size ) {
					$size = $tiles[ $i ]['count'];
					$row  = array_slice( $tiles, $i, $size );
					$sum  = array_sum( array_column( $row, 'share' ) );

					$this->assertSame( array( $size ), array_values( array_unique( array_column( $row, 'count' ) ) ) );
					$this->assertEqualsWithDelta( min( 1, max( $sum, $i + $size < $count ? 1 : 0 ) ), $sum, 0.0001, "$count images, $columns columns" );

					// Equal heights: each share is proportional to the image's ratio.
					foreach ( $row as $j => $tile ) {
						$this->assertEqualsWithDelta( $row[0]['share'] / $ratios[ $i ], $tile['share'] / $ratios[ $i + $j ], 0.0001 );
					}
				}
			}
		}
	}

	/**
	 * Images of one shape are divided evenly, and a single portrait is limited.
	 */
	public function test_tiles_row_sizes() {
		$this->assertSame( array( 3, 3, 3, 4, 4, 4, 4 ), array_column( Gallery_Layouts::tiles( array_fill( 0, 7, 1.0 ), 3 ), 'count' ) );
		$this->assertSame( 0.5, Gallery_Layouts::tiles( array( 0.5 ), 3 )[0]['share'] );
		$this->assertSame( 1.0, Gallery_Layouts::tiles( array( 1.5 ), 3 )[0]['share'] );
		$this->assertSame( array(), Gallery_Layouts::tiles( array(), 3 ) );
	}
}
