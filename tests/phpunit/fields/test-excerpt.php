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
			// Pods drops a work's paragraph tags, so give those a line break.
			$words = '<p>Salt &amp; <em>tide</em>.</p>' . ( 'galerio_work' === $type ? "\n" : '' ) . '<p>Mud.</p>';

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
}
