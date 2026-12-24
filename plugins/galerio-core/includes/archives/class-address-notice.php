<?php
/**
 * Warnings about pages hidden by an archive.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Archives;

use Galerio\Core\Aliases\Aliases;
use Galerio\Core\Fields\Edit_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Warns about a page or post at the same address as a content type archive, in
 * the editor and on Settings → Galerio content types.
 *
 * WordPress resolves such an address to the archive without a warning, which
 * makes the page unreachable.
 */
final class Address_Notice {

	/**
	 * Post types that can share an archive's address.
	 */
	const TYPES = array( 'page', 'post' );

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueue the editor script with the archives' names and addresses.
	 */
	public static function enqueue() {
		if ( ! in_array( Edit_Screen::edited_type(), self::TYPES, true ) ) {
			return;
		}

		$archives = self::archives();

		if ( ! $archives ) {
			return;
		}

		wp_enqueue_script(
			'galerio-address-notice',
			GALERIO_CORE_URL . 'assets/js/address-notice.js',
			array( 'wp-data', 'wp-editor', 'wp-i18n', 'wp-notices' ),
			GALERIO_CORE_VERSION,
			true
		);
		wp_set_script_translations( 'galerio-address-notice', 'galerio-core', GALERIO_CORE_DIR . 'languages' );
		wp_add_inline_script(
			'galerio-address-notice',
			'window.galerioAddressNotice = ' . wp_json_encode(
				array(
					'archives'  => $archives,
					// The front page's address does not depend on its slug.
					'frontPage' => 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Archive names and addresses.
	 *
	 * @return array[] Empty with plain permalinks, where addresses cannot conflict.
	 */
	public static function archives() {
		$archives = array();

		if ( ! get_option( 'permalink_structure' ) ) {
			return $archives;
		}

		foreach ( Aliases::TYPES as $post_type ) {
			$type = get_post_type_object( $post_type );
			$url  = get_post_type_archive_link( $post_type );

			if ( $type && $url ) {
				$archives[] = array(
					'name' => $type->labels->name,
					'url'  => $url,
				);
			}
		}

		return $archives;
	}

	/**
	 * Published pages and posts hidden by an archive.
	 *
	 * @return array[] Each with the `post` and the `archive` hiding it.
	 */
	public static function hidden() {
		$hidden = array();

		foreach ( self::archives() as $archive ) {
			$posts = get_posts(
				array(
					'name'        => wp_basename( untrailingslashit( $archive['url'] ) ),
					'post_type'   => self::TYPES,
					'post_status' => 'publish',
					'numberposts' => -1,
				)
			);

			foreach ( $posts as $post ) {
				// Excludes the front page and child pages.
				if ( untrailingslashit( get_permalink( $post ) ) === untrailingslashit( $archive['url'] ) ) {
					$hidden[] = array(
						'post'    => $post,
						'archive' => $archive,
					);
				}
			}
		}

		return $hidden;
	}

	/**
	 * Show a notice with an edit link for each hidden page.
	 */
	public static function render() {
		foreach ( self::hidden() as $found ) {
			$title = get_the_title( $found['post'] );
			$title = '' === $title ? __( '(no title)', 'galerio-core' ) : $title;

			wp_admin_notice(
				sprintf(
					/* translators: 1: Page title, linked to its editor. 2: Name of a list, e.g. Collections. 3: Web address. */
					__( 'Visitors can’t see the page “%1$s”: the %2$s list has the same address, %3$s. Change the page’s slug or the list’s archive address.', 'galerio-core' ),
					sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $found['post'] ) ), esc_html( wp_strip_all_tags( $title ) ) ),
					esc_html( $found['archive']['name'] ),
					esc_html( $found['archive']['url'] )
				),
				array( 'type' => 'warning' )
			);
		}
	}
}
