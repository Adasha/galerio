<?php
/**
 * Field reference tests.
 *
 * @package Galerio\Tests
 */

use Galerio\Core\Fields\Reference;

/**
 * The field reference in docs/, generated from the registry.
 *
 * @covers \Galerio\Core\Fields\Reference
 */
class Test_Reference extends Galerio_TestCase {

	/**
	 * The field reference in docs/ matches the registry.
	 *
	 * Run `npm run docs:fields` to regenerate it after changing fields.
	 */
	public function test_document_is_up_to_date() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$document = file_get_contents( dirname( __DIR__, 3 ) . '/docs/field-reference.md' );

		$this->assertMatchesRegularExpression( '/<!-- field-reference:start -->\s*(.*?)\s*<!-- field-reference:end -->/s', $document );
		preg_match( '/<!-- field-reference:start -->\s*(.*?)\s*<!-- field-reference:end -->/s', $document, $section );

		$this->assertSame(
			trim( Reference::markdown( galerio_fields() ) ),
			trim( $section[1] ),
			'docs/field-reference.md is out of date. Run: npm run docs:fields'
		);
	}

	/**
	 * Every registered field is listed, with its type in words.
	 */
	public function test_rows() {
		$rows = array_column( Reference::rows( galerio_fields() ), null, 'key' );

		$this->assertCount( count( galerio_fields()->all() ), $rows );
		$this->assertSame( 'Relationship to profiles', $rows['work.creator']['type'] );
		$this->assertSame( 'Link (list)', $rows['profile.links']['type'] );
		$this->assertStringStartsWith( 'Private', $rows['work.owner']['notes'] );
		$this->assertSame( '', $rows['work.medium']['notes'] );
	}

	/**
	 * Rows can be limited to one object.
	 */
	public function test_rows_for_one_object() {
		$keys = wp_list_pluck( Reference::rows( galerio_fields(), 'attachment' ), 'key' );

		$this->assertSame( array( 'attachment.year', 'attachment.credit', 'attachment.copyright' ), $keys );
	}
}
