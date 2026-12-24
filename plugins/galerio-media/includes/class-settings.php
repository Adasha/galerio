<?php
/**
 * Settings → Media section.
 *
 * @package Galerio\Media
 */

namespace Galerio\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a Galerio section to Settings → Media:
 * - personal folders;
 * - roles that manage shared folders;
 * - folder-based upload directories;
 * - roles limited to their own uploads;
 * - attachment pages (a core option).
 *
 * Administrators always manage shared folders and see all uploads. Until saved,
 * role lists follow capabilities: roles that can edit others' posts manage
 * folders, and other uploading roles are limited to their own uploads.
 */
final class Settings {

	/**
	 * Option: personal folders are enabled.
	 */
	const PERSONAL_FOLDERS = 'galerio_media_personal_folders';

	/**
	 * Legacy option: users who cannot edit others' posts see only their own
	 * uploads. Only used as the default for OWN_UPLOADS_ROLES.
	 */
	const OWN_UPLOADS = 'galerio_media_own_uploads';

	/**
	 * Option: roles limited to their own uploads.
	 */
	const OWN_UPLOADS_ROLES = 'galerio_media_own_uploads_roles';

	/**
	 * Option: roles that manage shared folders.
	 */
	const FOLDER_MANAGERS = 'galerio_media_folder_managers';

	/**
	 * Option: save uploads in directories matching their shared folder.
	 */
	const FOLDER_DIRECTORIES = 'galerio_media_folder_directories';

	/**
	 * Core option for attachment pages (WordPress 6.4+).
	 */
	const ATTACHMENT_PAGES = 'wp_attachment_pages_enabled';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'register_options' ) );
	}

	/**
	 * Register the options with their defaults.
	 */
	public static function register_options() {
		register_setting(
			'media',
			self::PERSONAL_FOLDERS,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
			)
		);
		foreach ( array( self::FOLDER_MANAGERS, self::OWN_UPLOADS_ROLES ) as $option ) {
			register_setting(
				'media',
				$option,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( __CLASS__, 'sanitize_roles' ),
				)
			);
		}
		register_setting(
			'media',
			self::FOLDER_DIRECTORIES,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);
		register_setting(
			'media',
			self::ATTACHMENT_PAGES,
			array(
				'type'              => 'integer',
				'sanitize_callback' => function ( $value ) {
					return $value ? 1 : 0;
				},
			)
		);
	}

	/**
	 * Whether personal folders are enabled.
	 *
	 * @return bool
	 */
	public static function personal_folders() {
		return (bool) get_option( self::PERSONAL_FOLDERS, false );
	}

	/**
	 * Whether uploads are saved in directories matching their shared folder.
	 *
	 * @return bool
	 */
	public static function folder_directories() {
		return (bool) get_option( self::FOLDER_DIRECTORIES, false );
	}

	/**
	 * Roles that can upload, excluding administrators.
	 *
	 * @return string[] Role names, by slug.
	 */
	public static function upload_roles() {
		$roles = array();

		foreach ( wp_roles()->role_objects as $slug => $role ) {
			if ( 'administrator' !== $slug && $role->has_cap( 'upload_files' ) ) {
				$roles[ $slug ] = translate_user_role( wp_roles()->role_names[ $slug ] );
			}
		}

		return $roles;
	}

	/**
	 * Keep only roles available in the lists.
	 *
	 * @param mixed $value Submitted roles.
	 * @return string[]
	 */
	public static function sanitize_roles( $value ) {
		return array_values( array_intersect( array_map( 'sanitize_key', (array) $value ), array_keys( self::upload_roles() ) ) );
	}

	/**
	 * Roles that can upload, filtered by whether they can edit others' posts.
	 *
	 * @param bool $editors Whether to return those that can.
	 * @return string[] Role slugs.
	 */
	private static function roles_by_editing( $editors ) {
		return array_values(
			array_filter(
				array_keys( self::upload_roles() ),
				function ( $slug ) use ( $editors ) {
					return wp_roles()->get_role( $slug )->has_cap( 'edit_others_posts' ) === $editors;
				}
			)
		);
	}

	/**
	 * Roles that manage shared folders, in addition to administrators.
	 *
	 * @return string[] Role slugs.
	 */
	public static function folder_managers() {
		$roles = get_option( self::FOLDER_MANAGERS, null );

		return is_array( $roles ) ? $roles : self::roles_by_editing( true );
	}

	/**
	 * Roles limited to their own uploads.
	 *
	 * @return string[] Role slugs.
	 */
	public static function own_uploads_roles() {
		$roles = get_option( self::OWN_UPLOADS_ROLES, null );

		if ( is_array( $roles ) ) {
			return $roles;
		}

		// Respect the legacy switch if it was turned off.
		return get_option( self::OWN_UPLOADS, true ) ? self::roles_by_editing( false ) : array();
	}

	/**
	 * Add the Galerio section to Settings → Media.
	 */
	public static function register() {
		add_settings_section(
			'galerio-media',
			__( 'Galerio', 'galerio-media' ),
			'__return_false',
			'media'
		);

		add_settings_field(
			self::PERSONAL_FOLDERS,
			__( 'Folders', 'galerio-media' ),
			function () {
				self::checkbox( self::PERSONAL_FOLDERS, self::personal_folders(), __( 'Allow personal folders alongside shared ones', 'galerio-media' ) );
			},
			'media',
			'galerio-media'
		);

		add_settings_field(
			self::FOLDER_MANAGERS,
			__( 'Shared folders', 'galerio-media' ),
			function () {
				self::role_list( self::FOLDER_MANAGERS, self::folder_managers(), __( 'These roles, and administrators, manage shared folders. Anyone who can upload can add files to them and arrange their own folders.', 'galerio-media' ) );
			},
			'media',
			'galerio-media'
		);

		add_settings_field(
			self::FOLDER_DIRECTORIES,
			__( 'Folder directories', 'galerio-media' ),
			function () {
				self::checkbox( self::FOLDER_DIRECTORIES, self::folder_directories(), __( 'Store shared folder uploads in matching directories, such as uploads/collections/visions/, instead of by year and month', 'galerio-media' ) );
			},
			'media',
			'galerio-media'
		);

		add_settings_field(
			self::OWN_UPLOADS_ROLES,
			__( 'Own uploads only', 'galerio-media' ),
			function () {
				self::role_list( self::OWN_UPLOADS_ROLES, self::own_uploads_roles(), __( 'These roles see only their own uploads in the Media Library and when choosing media, unless they have another role too. Administrators see everything. Files stay public on the site.', 'galerio-media' ) );
			},
			'media',
			'galerio-media'
		);

		add_settings_field(
			self::ATTACHMENT_PAGES,
			__( 'Attachment pages', 'galerio-media' ),
			function () {
				self::checkbox( self::ATTACHMENT_PAGES, (bool) get_option( self::ATTACHMENT_PAGES, false ), __( 'Give each uploaded file its own page. Off, links to a file go to the file itself.', 'galerio-media' ) );
			},
			'media',
			'galerio-media'
		);
	}

	/**
	 * Render checkboxes for a role list.
	 *
	 * @param string   $name     Option name.
	 * @param string[] $selected Selected roles.
	 * @param string   $help     Description.
	 */
	private static function role_list( $name, $selected, $help ) {
		echo '<fieldset>';
		foreach ( self::upload_roles() as $slug => $label ) {
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %4$s</label><br>',
				esc_attr( $name ),
				esc_attr( $slug ),
				checked( in_array( $slug, $selected, true ), true, false ),
				esc_html( $label )
			);
		}
		printf( '<p class="description">%s</p></fieldset>', esc_html( $help ) );
	}

	/**
	 * Render a checkbox for an option.
	 *
	 * @param string $name    Option name.
	 * @param bool   $checked Current value.
	 * @param string $label   Label.
	 */
	private static function checkbox( $name, $checked, $label ) {
		printf(
			'<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>',
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}
}
