<?php
/**
 * Upload directories based on folders.
 *
 * @package Galerio\Media
 */

namespace Galerio\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Saves files uploaded into a shared folder in a directory that matches the
 * folder's path, e.g. `uploads/collections/degree-shows/unpeeled/`. Enabled on
 * Settings → Media.
 *
 * Personal folders keep the year and month directories, since file URLs are
 * public and would expose the user's name. Existing files are not moved when a
 * folder is renamed or moved.
 */
final class Folder_Directories {

	/**
	 * Active upload_dir filter for the current upload.
	 *
	 * @var callable|null
	 */
	private static $filter = null;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'start' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'start' ) );
		add_filter( 'wp_handle_upload', array( __CLASS__, 'stop' ) );
		add_filter( 'wp_handle_sideload', array( __CLASS__, 'stop' ) );
	}

	/**
	 * A shared folder's directory, relative to the uploads directory.
	 *
	 * @param int $term_id Folder.
	 * @return string E.g. "/collections/degree-shows/unpeeled", or empty for personal and missing folders.
	 */
	public static function path( $term_id ) {
		$term = get_term( $term_id, Folders::TAXONOMY );

		if ( ! $term || is_wp_error( $term ) || Folders::owner( $term->term_id ) ) {
			return '';
		}

		$slugs = array( $term->slug );
		foreach ( get_ancestors( $term->term_id, Folders::TAXONOMY, 'taxonomy' ) as $ancestor ) {
			$slugs[] = get_term( $ancestor, Folders::TAXONOMY )->slug;
		}

		return '/' . implode( '/', array_map( 'sanitize_file_name', array_reverse( $slugs ) ) );
	}

	/**
	 * Set the upload directory for a file uploaded into a shared folder.
	 *
	 * @param array $file Uploaded file.
	 * @return array
	 */
	public static function start( $file ) {
		if ( ! Settings::folder_directories() ) {
			return $file;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Part of WordPress's checked upload request.
		$folder = isset( $_POST['galerio_folder'] ) ? absint( $_POST['galerio_folder'] ) : 0;
		$path   = $folder && current_user_can( 'assign_term', $folder ) ? self::path( $folder ) : '';

		if ( '' !== $path ) {
			$filter = function ( $dirs ) use ( $path ) {
				$dirs['subdir'] = $path;
				$dirs['path']   = $dirs['basedir'] . $path;
				$dirs['url']    = $dirs['baseurl'] . $path;
				return $dirs;
			};

			self::$filter = $filter;
			add_filter( 'upload_dir', $filter );
		}

		return $file;
	}

	/**
	 * Restore the upload directory after the upload.
	 *
	 * @param array $upload Saved upload.
	 * @return array
	 */
	public static function stop( $upload ) {
		if ( self::$filter ) {
			remove_filter( 'upload_dir', self::$filter );
			self::$filter = null;
		}

		return $upload;
	}
}
