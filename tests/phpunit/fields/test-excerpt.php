<?php
/**
 * Excerpt tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Excerpt;

/**
 * Empty excerpts are filled from an item's own details.
 *
 * @covers \Galerio\Core\Fields\Excerpt
 */
class Test_Excerpt extends Galerio_TestCase {

	/**
	 * A published item.
	 *
	 * @param string $type Post type.
	 * @param array  $args Post fields.
	 * @return int
	 */
	private function item( $type, array $args = array() ) {
		return self::factory()->post->create(
			$args + array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_excerpt' => '',
			)
		);
	}

	/**
	 * Save a field.
	 *
	 * @param string $key   Field key.
	 * @param int    $id    Post.
	 * @param mixed  $value Value.
	 */
	private function save( $key, $id, $value ) {
		galerio_fields()->save( galerio_fields()->get( $key ), $id, $value );
	}

	/**
	 * An item's excerpt, as stored.
	 *
	 * @param int $id Post.
	 * @return string
	 */
	private function stored( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Past the cache, to check that it was cleared.
		$stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_excerpt FROM {$wpdb->posts} WHERE ID = %d", $id ) );
		$this->assertSame( $stored, get_post( $id )->post_excerpt );

		return $stored;
	}

	/**
	 * It follows the field, and goes when the field is emptied.
	 */
	public function test_follows_the_field() {
		foreach ( array(
			'galerio_work'    => 'work.description',
			'galerio_profile' => 'profile.bio',
		) as $type => $key ) {
			$id       = $this->item( $type );
			$modified = get_post( $id )->post_modified;
			$words    = '<p>Salt &amp; <em>tide</em>.</p><p>Mud.</p>';

			$this->save( $key, $id, $words );
			$this->assertSame( 'Salt & tide. Mud.', $this->stored( $id ) );

			$this->save( $key, $id, '<p>Other words.</p>' );
			$this->assertSame( 'Other words.', $this->stored( $id ) );
			$this->assertSame( $modified, get_post( $id )->post_modified );

			$this->save( $key, $id, '' );
			$this->assertSame( '', $this->stored( $id ) );
		}
	}

	/**
	 * A collection's standfirst comes before its description.
	 */
	public function test_standfirst_comes_first() {
		$id = $this->item( 'galerio_collection' );

		$this->save( 'collection.description', $id, 'A long story.' );
		$this->assertSame( 'A long story.', $this->stored( $id ) );

		$this->save( 'collection.standfirst', $id, 'In short.' );
		$this->assertSame( 'In short.', $this->stored( $id ) );

		$this->save( 'collection.standfirst', $id, '' );
		$this->assertSame( 'A long story.', $this->stored( $id ) );
	}

	/**
	 * A person's own excerpt is never touched, and clearing it brings
	 * Galerio's back.
	 */
	public function test_leaves_written_excerpts_alone() {
		$id = $this->item( 'galerio_profile', array( 'post_excerpt' => 'Hand written.' ) );
		$this->save( 'profile.bio', $id, 'Born by the sea.' );
		$this->assertSame( 'Hand written.', $this->stored( $id ) );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => '',
			)
		);
		$this->assertSame( 'Born by the sea.', $this->stored( $id ) );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => 'Born by the sea, edited.',
			)
		);
		$this->save( 'profile.bio', $id, 'Born inland.' );
		$this->assertSame( 'Born by the sea, edited.', $this->stored( $id ) );
	}

	/**
	 * WordPress encoding an ampersand doesn't make the excerpt a person's own.
	 */
	public function test_still_follows_after_a_contributor_saves() {
		$id = $this->item( 'galerio_profile' );
		$this->save( 'profile.bio', $id, 'Salt & tide.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		kses_init_filters();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'New name',
			)
		);
		kses_remove_filters();
		$this->assertSame( 'Salt &amp; tide.', $this->stored( $id ) );

		$this->save( 'profile.bio', $id, 'Mud.' );
		$this->assertSame( 'Mud.', $this->stored( $id ) );
	}

	/**
	 * Encoded tags in a description stay encoded.
	 */
	public function test_never_makes_a_tag() {
		$id = $this->item( 'galerio_work' );

		foreach ( array( '&lt;script&gt;alert(1)&lt;/script&gt;', '&amp;lt;script&amp;gt;', '&#60;img src=x&#62;' ) as $bad ) {
			$this->save( 'work.description', $id, "<p>Before $bad after</p>" );
			$this->assertStringNotContainsString( '<', $this->stored( $id ) );
			$this->assertStringContainsString( 'Before &lt;', $this->stored( $id ) );
		}
	}

	/**
	 * Long texts are cut; password-protected items and articles have none.
	 */
	public function test_length_password_and_articles() {
		$id = $this->item( 'galerio_work' );
		$this->save( 'work.description', $id, str_repeat( 'word ', 80 ) );
		$this->assertSame( trim( str_repeat( 'word ', 55 ) ) . '…', $this->stored( $id ) );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'secret',
			)
		);
		$this->assertSame( '', $this->stored( $id ) );

		$article = $this->item( 'galerio_article' );
		$this->save( 'article.standfirst', $article, 'In short.' );
		$this->assertSame( '', $this->stored( $article ) );
	}

	/**
	 * Saving in the editor answers with the excerpt just written.
	 */
	public function test_editor_is_told() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->item( 'galerio_profile' );

		$request = new WP_REST_Request( 'POST', "/wp/v2/galerio_profile/$id" );
		$request->set_param( 'galerio_fields', array( 'bio' => '<p>Born by the sea.</p>' ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Born by the sea.', $response->get_data()['excerpt']['raw'] );
		$this->assertSame( 'Born by the sea.', $this->stored( $id ) );
	}

	/**
	 * Items from before are filled once, and a filter can prevent it.
	 */
	public function test_fills_existing_items_once() {
		global $wpdb;

		$empty   = $this->item( 'galerio_profile', array( 'post_status' => 'draft' ) );
		$written = $this->item( 'galerio_profile', array( 'post_excerpt' => 'Hand written.' ) );

		foreach ( array( $empty, $written ) as $id ) {
			$this->save( 'profile.bio', $id, 'Born by the sea.' );
		}

		$forget = function () use ( $wpdb, $empty ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- As it was before this feature.
			$wpdb->update( $wpdb->posts, array( 'post_excerpt' => '' ), array( 'ID' => $empty ) );
			delete_post_meta( $empty, Excerpt::META );
			clean_post_cache( $empty );
		};

		$forget();
		delete_option( Excerpt::VERSION_OPTION );
		Excerpt::fill_all();
		$this->assertSame( 'Born by the sea.', $this->stored( $empty ) );
		$this->assertSame( 'Hand written.', $this->stored( $written ) );

		$forget();
		Excerpt::fill_all();
		$this->assertSame( '', $this->stored( $empty ) );

		add_filter( 'galerio_excerpt', '__return_empty_string' );
		delete_option( Excerpt::VERSION_OPTION );
		Excerpt::fill_all();
		$this->assertSame( '', $this->stored( $empty ) );
	}

	/**
	 * An older excerpt of Galerio's, brought back by a revision, isn't taken
	 * for a person's own. One a person wrote comes back as theirs.
	 */
	public function test_restoring_a_revision() {
		$id = $this->item( 'galerio_profile' );
		$this->save( 'profile.bio', $id, 'Born by the sea.' );
		$revision = _wp_put_post_revision( $id );
		$this->save( 'profile.bio', $id, 'Born inland.' );

		wp_restore_post_revision( $revision );
		$bio = galerio_fields()->stored( galerio_fields()->get( 'profile.bio' ), $id );
		$this->assertStringContainsString( $this->stored( $id ), $bio );
		$this->save( 'profile.bio', $id, 'Born abroad.' );
		$this->assertSame( 'Born abroad.', $this->stored( $id ) );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'secret',
			)
		);
		wp_restore_post_revision( $revision );
		$this->assertSame( '', $this->stored( $id ) );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => '',
				'post_excerpt'  => 'Hand written.',
			)
		);
		$written = _wp_put_post_revision( $id );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => '',
			)
		);
		$this->assertSame( 'Born abroad.', $this->stored( $id ) );
		wp_restore_post_revision( $written );
		$this->save( 'profile.bio', $id, 'Born by the sea.' );
		$this->assertSame( 'Hand written.', $this->stored( $id ) );
	}

	/**
	 * An editor that was open while the field changed sends the old excerpt
	 * back, which doesn't stop it following the field.
	 */
	public function test_an_editor_sends_the_old_excerpt() {
		$id = $this->item( 'galerio_work', array( 'post_status' => 'draft' ) );
		$this->save( 'work.description', $id, 'Before.' );
		$this->save( 'work.description', $id, 'After.' );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => 'Before.',
				'post_content' => 'Typed since.',
			)
		);
		$this->assertSame( 'After.', $this->stored( $id ) );
	}

	/**
	 * So may one left open since the field went back to earlier words.
	 */
	public function test_an_editor_sends_an_excerpt_used_twice() {
		$id = $this->item( 'galerio_profile' );

		foreach ( array( 1, 2, 3, 4, 5, 6, 2, 7 ) as $number ) {
			$this->save( 'profile.bio', $id, "Words $number." );
		}

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => 'Words 2.',
			)
		);
		$this->assertSame( 'Words 7.', $this->stored( $id ) );
	}

	/**
	 * Galerio remembers its latest excerpts, those in revisions and the one an
	 * item has, and forgets the rest.
	 */
	public function test_forgets_what_cannot_come_back() {
		$id    = $this->item( 'galerio_profile' );
		$known = function () use ( $id ) {
			return get_metadata_raw( 'post', $id, Excerpt::META, false );
		};
		$marks = function ( ...$numbers ) {
			return array_map(
				function ( $number ) {
					return md5( "Words $number." );
				},
				$numbers
			);
		};

		$this->save( 'profile.bio', $id, 'Words 1.' );
		$revision = _wp_put_post_revision( $id );

		foreach ( range( 2, 8 ) as $number ) {
			$this->save( 'profile.bio', $id, "Words $number." );
		}
		$this->assertSame( $marks( 1, 4, 5, 6, 7, 8 ), $known() );

		wp_restore_post_revision( $revision );
		$this->assertSame( 'Words 8.', $this->stored( $id ) );

		// Once the last revision with an excerpt goes, so does its fingerprint.
		foreach ( wp_get_post_revisions( $id ) as $each ) {
			wp_delete_post_revision( $each );
		}
		$this->save( 'profile.bio', $id, 'Words 9.' );
		$this->assertSame( $marks( 5, 6, 7, 8, 9 ), $known() );

		// One used again counts as the latest.
		$this->save( 'profile.bio', $id, 'Words 5.' );
		$this->save( 'profile.bio', $id, 'Words 10.' );
		$this->assertSame( $marks( 7, 8, 9, 5, 10 ), $known() );
	}

	/**
	 * When the excerpt can't be saved, the next save tries again.
	 */
	public function test_recovers_from_a_failed_save() {
		global $wpdb;

		$id = $this->item( 'galerio_profile' );
		$this->save( 'profile.bio', $id, 'Before.' );

		$fail = function ( $query ) use ( $wpdb ) {
			return preg_match( "/^UPDATE `{$wpdb->posts}` SET `post_excerpt`/", $query ) ? 'UPDATE galerio_no_such_table SET a = 1' : $query;
		};
		add_filter( 'query', $fail );
		$suppress = $wpdb->suppress_errors();
		$this->save( 'profile.bio', $id, 'After.' );
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $fail );
		$this->assertSame( 'Before.', $this->stored( $id ) );

		wp_update_post( array( 'ID' => $id ) );
		$this->assertSame( 'After.', $this->stored( $id ) );
	}

	/**
	 * What visitors don't see of a field isn't put in the excerpt, and a
	 * switch that hides or shows it is followed.
	 */
	public function test_hidden_fields_stay_out() {
		$bio  = galerio_fields()->get( 'profile.bio' );
		$args = array(
			'source' => $bio->source,
			'type'   => $bio->type,
			'label'  => $bio->label,
		);
		$id   = $this->item( 'galerio_profile' );
		$this->save( 'profile.bio', $id, 'Born by the sea.' );
		$this->save( 'profile.show_links', $id, true );

		try {
			galerio_fields()->register( 'profile.bio', $args + array( 'private_if' => 'show_links' ) );
			wp_update_post( array( 'ID' => $id ) );
			$this->assertSame( '', $this->stored( $id ) );
			$this->save( 'profile.show_links', $id, false );
			$this->assertSame( 'Born by the sea.', $this->stored( $id ) );

			galerio_fields()->register( 'profile.bio', $args + array( 'shown_by' => 'show_links' ) );
			wp_update_post( array( 'ID' => $id ) );
			$this->assertSame( '', $this->stored( $id ) );
			$this->save( 'profile.show_links', $id, true );
			$this->assertSame( 'Born by the sea.', $this->stored( $id ) );

			galerio_fields()->register( 'profile.bio', $args + array( 'public' => false ) );
			wp_update_post( array( 'ID' => $id ) );
			$this->assertSame( '', $this->stored( $id ) );
		} finally {
			$property = new ReflectionProperty( galerio_fields(), 'fields' );
			$property->setAccessible( true );
			$property->setValue( galerio_fields(), array_merge( $property->getValue( galerio_fields() ), array( 'profile.bio' => $bio ) ) );
		}

		wp_update_post( array( 'ID' => $id ) );
		$this->assertSame( 'Born by the sea.', $this->stored( $id ) );

		add_filter(
			'galerio_field_value',
			function ( $value, $field ) {
				return 'profile.bio' === $field->key ? '' : $value;
			},
			10,
			2
		);
		wp_update_post( array( 'ID' => $id ) );
		$this->assertSame( '', $this->stored( $id ) );
	}

	/**
	 * Filling every item goes on from where it stopped, and only people who
	 * edit others' items set it off.
	 */
	public function test_fills_in_batches() {
		global $wpdb;

		$ids = array();

		foreach ( array( 'One.', 'Two.', 'Three.' ) as $words ) {
			$id = $this->item( 'galerio_profile' );
			$this->save( 'profile.bio', $id, $words );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- As it was before this feature.
			$wpdb->update( $wpdb->posts, array( 'post_excerpt' => '' ), array( 'ID' => $id ) );
			clean_post_cache( $id );
			$ids[] = $id;
		}

		$excerpts = function () use ( $ids ) {
			return array_map( array( $this, 'stored' ), $ids );
		};

		// Older rules, or a run of theirs that stopped, start from the first item.
		update_option( Excerpt::VERSION_OPTION, '1' );
		wp_set_current_user( 0 );
		Excerpt::on_admin_page();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		Excerpt::on_admin_page();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		Excerpt::on_admin_page();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( array( '', '', '' ), $excerpts() );
		$this->assertSame( '1', get_option( Excerpt::VERSION_OPTION ) );

		Excerpt::fill_all( 0, 2 );
		$this->assertSame( array( 'One.', 'Two.', '' ), $excerpts() );
		$this->assertSame( Excerpt::VERSION . ':' . $ids[1], get_option( Excerpt::VERSION_OPTION ) );

		Excerpt::on_admin_page();
		$this->assertSame( array( 'One.', 'Two.', 'Three.' ), $excerpts() );
		$this->assertSame( Excerpt::VERSION, get_option( Excerpt::VERSION_OPTION ) );
	}
}
