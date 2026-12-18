<?php
/**
 * Dates in words tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Date_Words;

/**
 * Works dated only in words are sorted by the period the words cover.
 *
 * @covers \Galerio\Core\Fields\Date_Words
 */
class Test_Date_Words extends Galerio_TestCase {

	/**
	 * Words and the period they cover.
	 *
	 * @return array[]
	 */
	public function data_periods() {
		$periods = array(
			// Centuries and their parts.
			'17th century'                           => array( 1601, 1700 ),
			'Seventeenth century'                    => array( 1601, 1700 ),
			'19th-century'                           => array( 1801, 1900 ),
			'early 19th century'                     => array( 1801, 1833 ),
			'mid-19th century'                       => array( 1834, 1866 ),
			'Mid 19th Century'                       => array( 1834, 1866 ),
			'late 19th century'                      => array( 1867, 1900 ),
			'end of the 19th century'                => array( 1867, 1900 ),
			'middle of the 18th century'             => array( 1734, 1766 ),
			'probably first half 16th century'       => array( 1501, 1550 ),
			'second half of the 16th century'        => array( 1551, 1600 ),
			'last quarter of the 15th century'       => array( 1476, 1500 ),
			'21st century'                           => array( 2001, 2100 ),
			// Ranges of them.
			'14th–17th century'                      => array( 1301, 1700 ),
			'16th to 18th centuries'                 => array( 1501, 1800 ),
			'fifteenth or sixteenth century'         => array( 1401, 1600 ),
			'late 11th–early 12th century'           => array( 1067, 1133 ),
			'late 18th century–early 19th century'   => array( 1767, 1833 ),
			'mid- to late 19th century'              => array( 1834, 1900 ),
			'early/mid 19th century'                 => array( 1801, 1866 ),
			// Years and decades.
			'c. 1850'                                => array( 1850, 1850 ),
			'ca.1850'                                => array( 1850, 1850 ),
			'ca. 1887–89'                            => array( 1887, 1889 ),
			'1620s'                                  => array( 1620, 1629 ),
			'early 1620s'                            => array( 1620, 1622 ),
			'1800s'                                  => array( 1800, 1899 ),
			'1850s–60s'                              => array( 1850, 1869 ),
			'12 March 1887'                          => array( 1887, 1887 ),
			'1887-03-12'                             => array( 1887, 1887 ),
			'modeled 1846, cast 1907'                => array( 1846, 1907 ),
			'Edo period (1615–1868)'                 => array( 1615, 1868 ),
			'between 1640 and 1650'                  => array( 1640, 1650 ),
			// Eras.
			'664–525 BCE'                            => array( -664, -525 ),
			'664-525 B.C.'                           => array( -664, -525 ),
			'600–800 CE'                             => array( 600, 800 ),
			'A.D. 600–800'                           => array( 600, 800 ),
			'600–800'                                => array( 600, 800 ),
			'50 BCE–20 CE'                           => array( -50, 20 ),
			'1st century BCE–1st century CE'         => array( -100, 100 ),
			'7th century BCE'                        => array( -700, -601 ),
			'late 7th century BC'                    => array( -634, -601 ),
			'3rd millennium BCE'                     => array( -3000, -2001 ),
			'10,000 BCE'                             => array( -10000, -10000 ),
			'New Kingdom, Dynasty 18, 1550–1295 BCE' => array( -1550, -1295 ),
			'18th Dynasty, ca. 1390–1352 B.C.E.'     => array( -1390, -1352 ),
			// Not dates, or not ones that can be placed.
			'undated'                                => null,
			'unknown'                                => null,
			'Ming dynasty'                           => null,
			'the 2nd version'                        => null,
			'12 March'                               => null,
			'no. 345'                                => null,
			'5000 BP'                                => null,
			'19eg ganrif'                            => null,
			'lot 8412'                               => null,
			''                                       => null,
		);

		$data = array();

		foreach ( $periods as $words => $period ) {
			$data[ '"' . $words . '"' ] = array( (string) $words, $period );
		}

		return $data;
	}

	/**
	 * The period words cover.
	 *
	 * @dataProvider data_periods
	 *
	 * @param string     $words  Date in words.
	 * @param int[]|null $period First and last year.
	 */
	public function test_period( $words, $period ) {
		$this->assertSame( $period, Date_Words::period( $words ) );
	}

	/**
	 * A work with a date in words.
	 *
	 * @param string $words Words.
	 * @return int
	 */
	private function work( $words ) {
		$work = self::factory()->post->create( array( 'post_type' => 'galerio_work' ) );
		galerio_fields()->save( galerio_fields()->get( 'work.date_text' ), $work, $words );

		return $work;
	}

	/**
	 * The period's start is kept as the words are saved, changed and removed.
	 */
	public function test_kept_on_save() {
		$work  = $this->work( 'mid-19th century' );
		$field = galerio_fields()->get( 'work.date_text' );

		$this->assertSame( '1834-01-01', get_post_meta( $work, Date_Words::META, true ) );

		galerio_fields()->save( $field, $work, '664–525 BCE' );
		$this->assertSame( '-0664-01-01', get_post_meta( $work, Date_Words::META, true ) );

		galerio_fields()->save( $field, $work, 'undated' );
		$this->assertSame( '', get_post_meta( $work, Date_Words::META, true ) );

		galerio_fields()->save( $field, $work, '1620s' );
		delete_post_meta( $work, $field->source );
		$this->assertSame( '', get_post_meta( $work, Date_Words::META, true ) );
	}

	/**
	 * Works saved before this are read once.
	 */
	public function test_reads_existing_works() {
		$work = $this->work( '17th century' );
		delete_post_meta( $work, Date_Words::META );
		delete_option( Date_Words::VERSION_OPTION );

		Date_Words::read_all();
		$this->assertSame( '1601-01-01', get_post_meta( $work, Date_Words::META, true ) );

		delete_post_meta( $work, Date_Words::META );
		Date_Words::read_all();
		$this->assertSame( '', get_post_meta( $work, Date_Words::META, true ), 'Not read twice.' );
	}

	/**
	 * Other languages can be added.
	 */
	public function test_filter() {
		$welsh = function ( $period, $words ) {
			return preg_match( '/^(\d+)eg ganrif$/', $words, $match ) ? array( ( $match[1] - 1 ) * 100 + 1, $match[1] * 100 ) : $period;
		};

		add_filter( 'galerio_date_period', $welsh, 10, 2 );
		$period = Date_Words::period( '19eg ganrif' );
		remove_filter( 'galerio_date_period', $welsh );

		$this->assertSame( array( 1801, 1900 ), $period );
	}

	/**
	 * The editor can ask how words are read, and visitors can't. The period
	 * isn't given out as the work's date.
	 */
	public function test_route() {
		$request = new WP_REST_Request( 'GET', '/galerio/v1/date-period' );
		$request->set_query_params( array( 'words' => 'mid-19th century' ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( 'period' => '1834–66' ), rest_get_server()->dispatch( $request )->get_data() );

		$data = Galerio\Core\Schema\Schema_Org::data( get_post( $this->work( 'mid-19th century' ) ) );
		$this->assertArrayNotHasKey( 'dateCreated', $data );
	}
}
