<?php
/**
 * Work date tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Meta_Adapter;
use Galerio\Core\Schema\Schema_Org;

/**
 * A work's date: a year, an optional last year, and optional words.
 *
 * @covers \Galerio\Core\Fields\Dates
 */
class Test_Dates extends Galerio_TestCase {

	/**
	 * The fields' usual storage, while a test uses native data.
	 *
	 * @var \Galerio\Core\Fields\Adapter|null
	 */
	private $usual;

	/**
	 * Store fields as a site on native data does, as Pods can't hold years BCE.
	 *
	 * @param \Galerio\Core\Fields\Adapter $adapter Storage.
	 */
	private function store_in( $adapter ) {
		$property = new ReflectionProperty( galerio_fields(), 'adapter' );
		$property->setAccessible( true );
		$property->setValue( galerio_fields(), $adapter );
	}

	/**
	 * Put the usual storage back.
	 */
	public function tear_down() {
		if ( $this->usual ) {
			$this->store_in( $this->usual );
			$this->usual = null;
			pods_no_conflict_off( 'post' );
		}

		parent::tear_down();
	}

	/**
	 * A profile's years are worded for a person or a collective, and only
	 * appear when it shows them.
	 *
	 * @dataProvider lifespans
	 *
	 * @param bool   $collective Whether it's a collective.
	 * @param int    $from       First year, or 0 for none.
	 * @param int    $to         Last year, or 0 for none.
	 * @param string $expected   Years as shown.
	 */
	public function test_lifespan( $collective, $from, $to, $expected ) {
		$fields  = galerio_fields();
		$profile = self::factory()->post->create( array( 'post_type' => 'galerio_profile' ) );

		$fields->save( $fields->get( 'profile.is_collective' ), $profile, $collective );

		if ( $from ) {
			$fields->save( $fields->get( 'profile.year_of_birth' ), $profile, $from );
		}

		if ( $to ) {
			$fields->save( $fields->get( 'profile.year_of_death' ), $profile, $to );
		}

		$this->assertSame( '', galerio_get_field( 'profile.lifespan_label', $profile ), 'Hidden until shown.' );

		$fields->save( $fields->get( 'profile.show_lifespan' ), $profile, true );
		$this->assertSame( $expected, galerio_get_field( 'profile.lifespan_label', $profile ) );
	}

	/**
	 * Profiles' years, and how they're shown.
	 *
	 * @return array[]
	 */
	public function lifespans() {
		return array(
			'living person'        => array( false, 1978, 0, 'b. 1978' ),
			'person'               => array( false, 1840, 1926, 'b. 1840 – d. 1926' ),
			'death only'           => array( false, 0, 1926, 'd. 1926' ),
			'person, no years'     => array( false, 0, 0, '' ),
			'collective'           => array( true, 2015, 0, 'est. 2015' ),
			'disbanded collective' => array( true, 2015, 2021, '2015–2021' ),
			'disbanding only'      => array( true, 0, 2021, '?–2021' ),
			'collective, no years' => array( true, 0, 0, '' ),
		);
	}

	/**
	 * Create a work with the given date fields.
	 *
	 * @param array $values Field name => value, without the "work." prefix.
	 * @return int Work ID.
	 */
	private function work( array $values ) {
		if ( ! $this->usual && array_filter(
			$values,
			function ( $value ) {
				return is_int( $value ) && $value < 0;
			}
		) ) {
			$this->usual = galerio_fields()->adapter();
			$this->store_in( new Meta_Adapter() );
			pods_no_conflict_on( 'post' );
		}

		$fields = galerio_fields();
		$work   = self::factory()->post->create(
			array(
				'post_type'   => 'galerio_work',
				'post_status' => 'publish',
			)
		);

		foreach ( $values as $name => $value ) {
			$fields->save( $fields->get( 'work.' . $name ), $work, $value );
		}

		return $work;
	}

	/**
	 * What the date shows for each combination of fields.
	 *
	 * @return array[]
	 */
	public function data_labels() {
		return array(
			'nothing'                  => array( array(), '' ),
			'one year'                 => array( array( 'year' => 1653 ), '1653' ),
			'a range in one century'   => array(
				array(
					'year'    => 1830,
					'year_to' => 1832,
				),
				'1830–32',
			),
			'a range across centuries' => array(
				array(
					'year'    => 1899,
					'year_to' => 1901,
				),
				'1899–1901',
			),
			'a range ending first'     => array(
				array(
					'year'    => 1900,
					'year_to' => 1850,
				),
				'1900',
			),
			'the same year twice'      => array(
				array(
					'year'    => 1900,
					'year_to' => 1900,
				),
				'1900',
			),
			'an end with no start'     => array( array( 'year_to' => 1900 ), '' ),
			'words win over years'     => array(
				array(
					'year'      => 1834,
					'year_to'   => 1860,
					'date_text' => 'mid-19th century',
				),
				'mid-19th century',
			),
			'words alone'              => array( array( 'date_text' => '664–525 BCE' ), '664–525 BCE' ),
			'a year BCE'               => array( array( 'year' => -664 ), '664 BCE' ),
			'a range BCE'              => array(
				array(
					'year'    => -664,
					'year_to' => -525,
				),
				'664–525 BCE',
			),
			'a range across the eras'  => array(
				array(
					'year'    => -50,
					'year_to' => 20,
				),
				'50 BCE–20 CE',
			),
			'a BCE range ending first' => array(
				array(
					'year'    => -525,
					'year_to' => -664,
				),
				'525 BCE',
			),
			'a BCE year and no end'    => array(
				array(
					'year'    => -525,
					'year_to' => null,
				),
				'525 BCE',
			),
			'early years in full'      => array(
				array(
					'year'    => 1,
					'year_to' => 5,
				),
				'1–5',
			),
		);
	}

	/**
	 * The date as shown.
	 *
	 * @dataProvider data_labels
	 *
	 * @param array  $values   Fields to save.
	 * @param string $expected Date as shown.
	 */
	public function test_label( array $values, $expected ) {
		$this->assertSame( $expected, galerio_get_field( 'work.date_label', $this->work( $values ) ) );
	}

	/**
	 * The date as shown can't be saved: it is worked out.
	 */
	public function test_label_is_not_saved() {
		$fields = galerio_fields();
		$work   = $this->work( array( 'year' => 1700 ) );

		$this->assertFalse( $fields->save( $fields->get( 'work.date_label' ), $work, 'nonsense' ) );
		$this->assertSame( '1700', galerio_get_field( 'work.date_label', $work ) );
	}

	/**
	 * A range is marked up as an ISO interval; words are left out, as they
	 * aren't dates.
	 */
	public function test_schema_date() {
		$range = Schema_Org::data(
			get_post(
				$this->work(
					array(
						'year'      => 1830,
						'year_to'   => 1832,
						'date_text' => 'about 1830',
					)
				)
			)
		);
		$one   = Schema_Org::data( get_post( $this->work( array( 'year' => 1830 ) ) ) );
		$words = Schema_Org::data( get_post( $this->work( array( 'date_text' => 'mid-19th century' ) ) ) );

		$bce = Schema_Org::data(
			get_post(
				$this->work(
					array(
						'year'    => -664,
						'year_to' => -1,
					)
				)
			)
		);

		// ISO 8601 has a year 0, which is 1 BCE.
		$this->assertSame( '-0663/0000', $bce['dateCreated'] );
		$this->assertSame( '1830/1832', $range['dateCreated'] );
		$this->assertSame( '1830', $one['dateCreated'] );
		$this->assertArrayNotHasKey( 'dateCreated', $words );
	}

	/**
	 * The new fields can be written over REST, and the label read back.
	 */
	public function test_rest_round_trip() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/galerio_work' );
		$request->set_body_params(
			array(
				'title'          => 'Ranged work',
				'status'         => 'publish',
				'galerio_fields' => array(
					'year'    => 1852,
					'year_to' => 1855,
				),
			)
		);
		$fields = (array) rest_get_server()->dispatch( $request )->get_data()['galerio_fields'];

		$this->assertSame( 1855, $fields['year_to'] );
		$this->assertSame( '1852–55', $fields['date_label'] );
	}

	/**
	 * Send a work request over REST as an administrator.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $params Body parameters.
	 * @return WP_REST_Response
	 */
	private function send( $method, $route, array $params ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( $method, $route );
		$request->set_body_params( $params );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * A request with a field that can't be saved is refused before anything is
	 * written, even when its other fields are fine.
	 */
	public function test_bad_request_changes_nothing() {
		$work = $this->work( array( 'year' => 1700 ) );

		$response = $this->send(
			'POST',
			'/wp/v2/galerio_work/' . $work,
			array(
				'title'          => 'Renamed',
				'galerio_fields' => array(
					'year'       => 1800,
					'date_label' => 'nonsense',
				),
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertNotSame( 'Renamed', get_the_title( $work ) );
		$this->assertSame( 1700, galerio_get_field( 'work.year', $work ) );
	}

	/**
	 * Clearing a field, and saving a value that hasn't changed, both succeed.
	 */
	public function test_clearing_and_unchanged_values_save() {
		$work = $this->work(
			array(
				'year'      => 1700,
				'year_to'   => 1710,
				'date_text' => 'about 1700',
			)
		);

		$same    = $this->send( 'POST', '/wp/v2/galerio_work/' . $work, array( 'galerio_fields' => array( 'year' => 1700 ) ) );
		$cleared = $this->send(
			'POST',
			'/wp/v2/galerio_work/' . $work,
			array(
				'galerio_fields' => array(
					'year_to'   => null,
					'date_text' => '',
				),
			)
		);

		$this->assertSame( 200, $same->get_status() );
		$this->assertSame( 200, $cleared->get_status() );
		$this->assertSame( '1700', galerio_get_field( 'work.date_label', $work ) );
	}
}
