<?php
/**
 * The Settings → Galerio access page.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Roles;

use Galerio\Core\Aliases\Aliases;

defined( 'ABSPATH' ) || exit;

/**
 * Chooses what each role can do with each Galerio content type, and which
 * roles can upload files, which image fields need.
 *
 * It reads and changes the roles themselves, so it agrees with plugins such
 * as PublishPress Capabilities. Permissions that match none of the levels show
 * as Custom and are kept until another level is chosen. Administrators always
 * have full access and aren't listed.
 */
final class Access_Page {

	/**
	 * Page slug, form action and field name.
	 */
	const SLUG = 'galerio-access';

	/**
	 * Permission to upload files.
	 */
	const UPLOAD = 'upload_files';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_' . self::SLUG, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Add the page under Settings, unless Galerio leaves permissions alone.
	 */
	public static function add_page() {
		if ( ! Type_Capabilities::enabled() ) {
			return;
		}

		add_options_page(
			__( 'Galerio access', 'galerio-core' ),
			__( 'Galerio access', 'galerio-core' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The levels, as the page words them.
	 *
	 * @return array<string, string[]> Name and explanation of each.
	 */
	private static function levels() {
		$levels = array(
			'none'    => array( __( 'No access', 'galerio-core' ), __( 'They can’t add or edit any.', 'galerio-core' ) ),
			'draft'   => array( __( 'Draft', 'galerio-core' ), __( 'They write their own and submit them for review. Once published, they can’t change them.', 'galerio-core' ) ),
			'revise'  => array( __( 'Draft and revise', 'galerio-core' ), __( 'As Draft, and they can still change their own once someone has published them. Changes show on the site straight away, and they can take their own off the site. With the Galerio Review plugin, changes wait for approval instead.', 'galerio-core' ) ),
			'publish' => array( __( 'Publish', 'galerio-core' ), __( 'They write, publish, change and delete their own.', 'galerio-core' ) ),
			'all'     => array( __( 'Full', 'galerio-core' ), __( 'They publish, change and delete anyone’s, including private ones.', 'galerio-core' ) ),
		);

		/**
		 * Filters how the levels of access are worded, for plugins that change
		 * what a level means.
		 *
		 * @param array<string, string[]> $levels Name and explanation of each.
		 */
		return apply_filters( 'galerio_access_levels', $levels );
	}

	/**
	 * The roles listed.
	 *
	 * @return array<string, string> Names by slug.
	 */
	private static function roles() {
		$roles = array_map( 'translate_user_role', wp_roles()->get_names() );
		unset( $roles['administrator'] );

		return $roles;
	}

	/**
	 * Save the form.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) || ! Type_Capabilities::enabled() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change who can use Galerio’s content.', 'galerio-core' ), 403 );
		}

		check_admin_referer( self::SLUG );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save() keeps only the roles, types and levels it knows.
		self::save( isset( $_POST[ self::SLUG ] ) ? (array) wp_unslash( $_POST[ self::SLUG ] ) : array() );

		wp_safe_redirect( add_query_arg( 'updated', '1', self::url() ) );
		exit;
	}

	/**
	 * Apply submitted access. A role that isn't in it is left alone.
	 *
	 * @param array $access By role: a level for each post type, and whether it can upload.
	 */
	public static function save( array $access ) {
		foreach ( array_keys( self::roles() ) as $name ) {
			if ( ! isset( $access[ $name ] ) || ! is_array( $access[ $name ] ) ) {
				continue;
			}

			$role = get_role( $name );

			foreach ( Aliases::TYPES as $post_type ) {
				if ( isset( $access[ $name ][ $post_type ] ) && is_string( $access[ $name ][ $post_type ] ) ) {
					Type_Capabilities::set_level( $role, $post_type, $access[ $name ][ $post_type ] );
				}
			}

			if ( isset( $access[ $name ][ self::UPLOAD ] ) && (bool) $access[ $name ][ self::UPLOAD ] !== $role->has_cap( self::UPLOAD ) ) {
				if ( $access[ $name ][ self::UPLOAD ] ) {
					$role->add_cap( self::UPLOAD );
				} else {
					$role->remove_cap( self::UPLOAD );
				}
			}
		}
	}

	/**
	 * The page's address.
	 *
	 * @return string
	 */
	private static function url() {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Print the page.
	 */
	public static function render() {
		$types = array();

		foreach ( Aliases::TYPES as $post_type ) {
			$object              = get_post_type_object( $post_type );
			$types[ $post_type ] = $object ? $object->labels->name : $post_type;
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
			if ( isset( $_GET['updated'] ) ) {
				wp_admin_notice(
					__( 'Access saved.', 'galerio-core' ),
					array(
						'type'        => 'success',
						'dismissible' => true,
					)
				);
			}
			?>
			<p><?php esc_html_e( 'Choose what each role can do with each content type. Administrators always have full access.', 'galerio-core' ); ?></p>
			<style>
				@media screen and (max-width: 782px) {
					.galerio-access thead { display: none; }
					.galerio-access :is(tr, th, td) { display: block; }
					.galerio-access td::before { content: attr(data-colname); display: block; margin-bottom: 4px; }
				}
				@media screen and (min-width: 783px) {
					.galerio-access.widefat { width: auto; }
					.galerio-access select { width: 11em; }
					.galerio-access tbody :is(th, td) { vertical-align: middle; }
				}
				.galerio-access tbody th { font-weight: 600; }
			</style>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SLUG ); ?>">
				<?php wp_nonce_field( self::SLUG ); ?>
				<table class="widefat striped galerio-access">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Role', 'galerio-core' ); ?></th>
							<?php foreach ( $types as $label ) : ?>
								<th scope="col"><?php echo esc_html( $label ); ?></th>
							<?php endforeach; ?>
							<th scope="col"><?php esc_html_e( 'Upload files', 'galerio-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( self::roles() as $name => $label ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<?php foreach ( $types as $post_type => $type_label ) : ?>
									<td data-colname="<?php echo esc_attr( $type_label ); ?>">
										<?php self::level_select( $name, $post_type, $label . ': ' . $type_label ); ?>
									</td>
								<?php endforeach; ?>
								<td data-colname="<?php esc_attr_e( 'Upload files', 'galerio-core' ); ?>">
									<?php $field = self::SLUG . '[' . $name . '][' . self::UPLOAD . ']'; ?>
									<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="0">
									<input type="checkbox" name="<?php echo esc_attr( $field ); ?>" value="1" aria-label="<?php echo esc_attr( $label . ': ' . __( 'Upload files', 'galerio-core' ) ); ?>" <?php checked( get_role( $name )->has_cap( self::UPLOAD ) ); ?>>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button(); ?>
				<h2><?php esc_html_e( 'What the choices mean', 'galerio-core' ); ?></h2>
				<ul>
					<?php foreach ( self::levels() as $words ) : ?>
						<li><strong><?php echo esc_html( $words[0] ); ?>:</strong> <?php echo esc_html( $words[1] ); ?></li>
					<?php endforeach; ?>
					<li><strong><?php esc_html_e( 'Custom', 'galerio-core' ); ?>:</strong> <?php esc_html_e( 'A mix of permissions set elsewhere, such as in another plugin. It’s kept unless you choose something else.', 'galerio-core' ); ?></li>
					<li><strong><?php esc_html_e( 'Upload files', 'galerio-core' ); ?>:</strong> <?php esc_html_e( 'Without it, a role can’t add images, including in image fields. It applies to the whole site, not only to Galerio.', 'galerio-core' ); ?></li>
				</ul>
			</form>
		</div>
		<?php
	}

	/**
	 * Print the choice of level for a role and type.
	 *
	 * @param string $role      Role slug.
	 * @param string $post_type Post type.
	 * @param string $label     Accessible label.
	 */
	private static function level_select( $role, $post_type, $label ) {
		$current = Type_Capabilities::level( get_role( $role ), $post_type );
		$levels  = self::levels();

		if ( Type_Capabilities::CUSTOM === $current ) {
			$levels = array( $current => array( __( 'Custom', 'galerio-core' ) ) ) + $levels;
		}

		printf( '<select name="%1$s" aria-label="%2$s">', esc_attr( self::SLUG . '[' . $role . '][' . $post_type . ']' ), esc_attr( $label ) );

		foreach ( $levels as $level => $words ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $level ), selected( $level, $current, false ), esc_html( $words[0] ) );
		}

		echo '</select>';
	}
}
