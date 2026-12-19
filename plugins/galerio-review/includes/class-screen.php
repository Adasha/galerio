<?php
/**
 * The Review screen.
 *
 * @package Galerio\Review
 */

namespace Galerio\Review;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * One place in the admin for everything that needs a reviewer: a list of new
 * items and changes, and a page for each with the same two choices, to approve
 * it or to send it back with a note. Flagged items are listed below, and a page
 * for any published item flags it, shows what changed since it was last checked,
 * puts that back, or marks it as checked.
 *
 * Only people who review see it. It's in the menu on sites where a role's work
 * needs review, or while something is waiting or flagged.
 */
final class Screen {

	/**
	 * Slug of the screen.
	 */
	const SLUG = 'galerio-review';

	/**
	 * Rows on a page of the list.
	 */
	const PER_PAGE = 50;

	/**
	 * Why the last decision failed.
	 *
	 * @var WP_Error|null
	 */
	private static $error = null;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_filter( 'removable_query_args', array( __CLASS__, 'removable' ) );
	}

	/**
	 * Add the screen to the menu, with how many are waiting.
	 */
	public static function add_page() {
		if ( ! Queue::types() ) {
			return;
		}

		$count = count( Queue::waiting() ) + count( Flags::all() );

		$bubble = $count
			? sprintf(
				' <span class="awaiting-mod"><span aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span></span>',
				esc_html( number_format_i18n( $count ) ),
				/* translators: %s: number of items. */
				esc_html( sprintf( _n( '%s waiting', '%s waiting', $count, 'galerio-review' ), number_format_i18n( $count ) ) )
			)
			: '';

		// Registered only for reviewers, so the permission itself can be a common one.
		$hook = add_menu_page(
			__( 'Review', 'galerio-review' ),
			__( 'Review', 'galerio-review' ) . $bubble,
			'read',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-yes-alt',
			25.1
		);

		// Out of the menu while there's no use for it, but its pages still open, to flag an item.
		if ( ! $count && ! Queue::in_use() ) {
			remove_menu_page( self::SLUG );
		}

		add_action( "load-$hook", array( __CLASS__, 'handle' ) );
		add_action( "admin_print_styles-$hook", array( __CLASS__, 'styles' ) );
	}

	/**
	 * The screen's address, or that of one waiting item's page.
	 *
	 * @param int $post_id New item or change.
	 * @return string
	 */
	public static function url( $post_id = 0 ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );

		return $post_id ? add_query_arg( 'review', $post_id, $url ) : $url;
	}

	/**
	 * The address of a published item's flag page.
	 *
	 * @param int $post_id Item.
	 * @return string
	 */
	public static function flag_url( $post_id ) {
		return add_query_arg( 'flag', $post_id, self::url() );
	}

	/**
	 * Let WordPress tidy messages out of the address.
	 *
	 * @param string[] $args Query arguments.
	 * @return string[]
	 */
	public static function removable( $args ) {
		$args[] = 'reviewed';

		return $args;
	}

	/**
	 * The new item or change the address asks for, if it's waiting and the
	 * current user reviews it.
	 *
	 * @return WP_Post|null
	 */
	private static function requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		$id = isset( $_GET['review'] ) && is_scalar( $_GET['review'] ) ? absint( $_GET['review'] ) : 0;

		foreach ( $id ? Queue::waiting() : array() as $post ) {
			if ( $post->ID === $id ) {
				return $post;
			}
		}

		return null;
	}

	/**
	 * The published item the address asks to flag, if the current user reviews
	 * its type.
	 *
	 * @return WP_Post|null
	 */
	private static function flaggable() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		$post = isset( $_GET['flag'] ) && is_scalar( $_GET['flag'] ) && absint( $_GET['flag'] ) ? get_post( absint( $_GET['flag'] ) ) : null;

		return $post && in_array( $post->post_status, Flags::STATUSES, true ) && Access::can_review( get_current_user_id(), $post->post_type ) ? $post : null;
	}

	/**
	 * Flag an item, clear its flag, or put back what changed.
	 *
	 * @param WP_Post $post Item.
	 */
	private static function handle_flag( WP_Post $post ) {
		check_admin_referer( self::SLUG . '-flag-' . $post->ID );

		$decision = isset( $_POST['decision'] ) ? sanitize_key( $_POST['decision'] ) : '';
		$version  = isset( $_POST['version'] ) ? sanitize_key( $_POST['version'] ) : '';

		if ( 'raise' === $decision ) {
			$note   = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
			$result = Flags::raise( $post->ID, $note, ! empty( $_POST['tell_owner'] ) );
			$done   = 'flagged';
		} elseif ( 'clear' === $decision ) {
			$result = Flags::clear( $post->ID, $version );
			$done   = 'checked';
		} elseif ( 'put_back' === $decision ) {
			$result = Checked::put_back( $post->ID, self::ticked(), $version );
			$done   = 'put_back';
		} else {
			return;
		}

		if ( is_wp_error( $result ) ) {
			self::$error = $result;
			return;
		}

		// There may be more to do after putting something back.
		wp_safe_redirect( add_query_arg( 'reviewed', $done, 'put_back' === $done ? self::flag_url( $post->ID ) : self::url() ) );
		exit;
	}

	/**
	 * The parts ticked in the form sent.
	 *
	 * @return string[]
	 */
	private static function ticked() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked before anything is done, and only compared with the names of the parts that differ.
		return isset( $_POST['parts'] ) && is_array( $_POST['parts'] ) ? array_values( array_filter( wp_unslash( $_POST['parts'] ), 'is_string' ) ) : array();
	}

	/**
	 * Carry out a decision.
	 */
	public static function handle() {
		global $title;

		// WordPress finds no title for a page that's out of the menu.
		if ( ! $title ) {
			$title = __( 'Review', 'galerio-review' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- It's the page's own title.
		}

		$flaggable = isset( $_POST['decision'] ) ? self::flaggable() : null;

		if ( $flaggable ) {
			self::handle_flag( $flaggable );
			return;
		}

		$post = self::requested();

		if ( ! $post || ! isset( $_POST['decision'] ) ) {
			return;
		}

		check_admin_referer( self::SLUG . '-' . $post->ID );

		$decision  = sanitize_key( $_POST['decision'] );
		$note      = isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$version   = isset( $_POST['version'] ) ? sanitize_key( $_POST['version'] ) : '';
		$is_change = Changes::TYPE === $post->post_type;
		$parts     = self::ticked();

		if ( 'approve' === $decision ) {
			$result = $is_change
				? Changes::approve(
					$post->ID,
					array(
						'version'    => $version,
						'overwrite'  => ! empty( $_POST['overwrite'] ),
						'clear_flag' => ! empty( $_POST['clear_flag'] ),
						'send_back'  => $parts,
						'note'       => $note,
					)
				)
				: Submissions::approve( $post->ID, $version );
			$done   = $is_change ? ( $parts ? 'partly' : 'changes' ) : 'new';
		} elseif ( 'send_back' === $decision ) {
			$result = $is_change ? Changes::send_back( $post->ID, $note ) : Submissions::send_back( $post->ID, $note );
			$done   = 'sent_back';
		} else {
			return;
		}

		if ( is_wp_error( $result ) ) {
			self::$error = $result;
			return;
		}

		wp_safe_redirect( add_query_arg( 'reviewed', $done, self::url() ) );
		exit;
	}

	/**
	 * Styles of the screen.
	 */
	public static function styles() {
		wp_register_style( self::SLUG, false, array(), GALERIO_REVIEW_VERSION );
		wp_enqueue_style( self::SLUG );
		wp_add_inline_style(
			self::SLUG,
			'.galerio-review-part { background: #fff; border: 1px solid #c3c4c7; margin: 0 0 16px; padding: 0 16px 16px; max-width: 1100px; box-sizing: border-box; overflow-wrap: anywhere; }
			.galerio-review-part.is-conflict { border-left: 4px solid #d63638; }
			.galerio-review-two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 16px; }
			.galerio-review-part img { max-width: 100%; height: auto; }
			.galerio-review-part pre { white-space: pre-wrap; }
			.galerio-review-entries { list-style: disc; margin-left: 20px; }
			.galerio-review-decide { max-width: 1100px; }
			.galerio-review-decide textarea { display: block; width: 100%; max-width: 600px; }
			.galerio-review-decide fieldset { margin: 24px 0; }
			.galerio-review-decide legend { font-size: 1.1em; font-weight: 600; margin-bottom: 8px; }'
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render() {
		$post      = self::requested();
		$flaggable = self::flaggable();

		echo '<div class="wrap">';

		if ( $post ) {
			self::render_one( $post );
		} elseif ( $flaggable ) {
			self::render_flag( $flaggable );
		} else {
			self::render_list();
		}

		echo '</div>';
	}

	/**
	 * Print the list.
	 */
	private static function render_list() {
		echo '<h1>' . esc_html__( 'Review', 'galerio-review' ) . '</h1>';

		self::render_message();
		self::render_waiting();
		self::render_flagged();
	}

	/**
	 * Print what's flagged, if anything is.
	 */
	private static function render_flagged() {
		$flagged = Flags::all();

		if ( ! $flagged ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Flagged', 'galerio-review' ); ?></h2>
		<p><?php esc_html_e( 'These are on the site, and need a look.', 'galerio-review' ); ?></p>
		<table class="wp-list-table widefat striped table-view-list">
			<thead>
				<tr>
					<th scope="col" class="column-primary"><?php esc_html_e( 'Title', 'galerio-review' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What it is', 'galerio-review' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Why', 'galerio-review' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Flagged by', 'galerio-review' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $flagged as $post ) :
					$flag = Flags::get( $post->ID );
					?>
					<tr>
						<td class="column-primary"><strong><a class="row-title" href="<?php echo esc_url( self::flag_url( $post->ID ) ); ?>"><?php echo esc_html( self::title( $post ) ); ?></a></strong></td>
						<td data-colname="<?php esc_attr_e( 'What it is', 'galerio-review' ); ?>"><?php echo esc_html( get_post_type_object( $post->post_type )->labels->singular_name ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Why', 'galerio-review' ); ?>"><?php echo esc_html( wp_trim_words( self::why( $flag ), 20 ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Flagged by', 'galerio-review' ); ?>"><?php echo esc_html( self::flagged_by( $flag ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Who raised a flag, and how long ago.
	 *
	 * @param array $flag Flag.
	 * @return string
	 */
	private static function flagged_by( array $flag ) {
		if ( $flag['event'] ) {
			/* translators: %s: a length of time, such as "2 days". */
			return sprintf( __( 'Automatically, %s ago', 'galerio-review' ), human_time_diff( $flag['time'] ) );
		}

		/* translators: 1: a person's name. 2: a length of time, such as "2 days". */
		return sprintf( __( '%1$s, %2$s ago', 'galerio-review' ), get_the_author_meta( 'display_name', $flag['user'] ), human_time_diff( $flag['time'] ) );
	}

	/**
	 * Why an item is flagged: what its author did, for an automatic flag, and
	 * the note.
	 *
	 * @param array $flag Flag.
	 * @return string
	 */
	private static function why( array $flag ) {
		if ( ! $flag['event'] ) {
			return $flag['note'];
		}

		return '' === $flag['note']
			? self::event( $flag )
			/* translators: 1: what happened, such as "Changed by Ana". 2: a reviewer's note. */
			: sprintf( __( '%1$s. %2$s', 'galerio-review' ), self::event( $flag ), $flag['note'] );
	}

	/**
	 * What raised an automatic flag.
	 *
	 * @param array $flag Flag.
	 * @return string
	 */
	private static function event( array $flag ) {
		return sprintf(
			'published' === $flag['event']
				/* translators: %s: a person's name. */
				? __( 'Published by %s', 'galerio-review' )
				/* translators: %s: a person's name. */
				: __( 'Changed by %s', 'galerio-review' ),
			get_the_author_meta( 'display_name', $flag['event_user'] )
		);
	}

	/**
	 * Print a published item's flag page.
	 *
	 * @param WP_Post $post Item.
	 */
	private static function render_flag( WP_Post $post ) {
		$flag  = Flags::get( $post->ID );
		$owner = get_the_author_meta( 'display_name', $post->post_author );

		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← Everything waiting', 'galerio-review' ) . '</a></p>';
		echo '<h1>' . esc_html( self::title( $post ) ) . '</h1>';

		if ( self::$error ) {
			wp_admin_notice( esc_html( self::$error->get_error_message() ), array( 'type' => 'error' ) );
		} else {
			self::render_message();
		}

		self::render_lock( $post );

		if ( $flag && $flag['event'] ) {
			/* translators: 1: what happened, such as "Changed by Ana". 2: a length of time, such as "2 days". */
			echo '<p>' . esc_html( sprintf( __( '%1$s, and flagged automatically %2$s ago.', 'galerio-review' ), self::event( $flag ), human_time_diff( $flag['time'] ) ) ) . '</p>';
		} elseif ( $flag ) {
			/* translators: %s: who flagged it and when, such as "Ana, 2 days ago". */
			echo '<p>' . esc_html( sprintf( __( 'Flagged by %s.', 'galerio-review' ), self::flagged_by( $flag ) ) ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Flagging marks this as needing a look. It stays on the site, and visitors don’t see the flag.', 'galerio-review' ) . '</p>';
		}

		echo '<p><a class="button" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'View what’s published', 'galerio-review' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( Editor::url( $post->ID ) ) . '">' . esc_html__( 'Open in the editor', 'galerio-review' ) . '</a></p>';
		?>
		<form class="galerio-review-decide" method="post" action="<?php echo esc_url( self::flag_url( $post->ID ) ); ?>">
			<?php wp_nonce_field( self::SLUG . '-flag-' . $post->ID ); ?>
			<input type="hidden" name="version" value="<?php echo esc_attr( Submissions::version( $post ) ); ?>">
			<?php $changed = self::render_since( $post, $flag ); ?>
			<p>
				<label for="galerio-review-note"><?php esc_html_e( 'What needs attention', 'galerio-review' ); ?></label>
				<textarea id="galerio-review-note" name="note" rows="4"><?php echo esc_textarea( $flag ? $flag['note'] : '' ); ?></textarea>
			</p>
			<p><label>
				<input type="checkbox" name="tell_owner" value="1" <?php checked( ! $flag || $flag['tell_owner'] || ( $flag['event'] && '' === $flag['note'] ) ); ?>>
				<?php
				/* translators: %s: a person's name. */
				echo esc_html( sprintf( __( 'Tell its author, %s, by email and in the editor', 'galerio-review' ), $owner ) );
				?>
			</label></p>
			<p>
				<?php if ( $flag ) : ?>
					<button class="button button-primary" name="decision" value="clear"><?php esc_html_e( 'Mark as checked', 'galerio-review' ); ?></button>
					<button class="button" name="decision" value="raise"><?php echo esc_html( $flag['event'] && '' === $flag['note'] ? __( 'Add a note', 'galerio-review' ) : __( 'Update the flag', 'galerio-review' ) ); ?></button>
				<?php else : ?>
					<button class="button button-primary" name="decision" value="raise"><?php esc_html_e( 'Flag it', 'galerio-review' ); ?></button>
					<?php if ( $changed ) : ?>
						<button class="button" name="decision" value="clear"><?php esc_html_e( 'Mark as checked', 'galerio-review' ); ?></button>
					<?php endif; ?>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}

	/**
	 * Print what changed in a published item since it was last checked, with a
	 * way to put it back. One published without a check is shown whole.
	 *
	 * @param WP_Post    $post Item.
	 * @param array|null $flag Its flag.
	 * @return bool Whether anything has changed.
	 */
	private static function render_since( WP_Post $post, $flag ) {
		$checked = Checked::get( $post->ID );

		if ( ! $checked ) {
			if ( $flag && $flag['event'] ) {
				echo '<p>' . esc_html__( 'Nobody has checked this before.', 'galerio-review' ) . '</p>';
				self::render_parts( Submissions::parts( $post ), $post->post_type );
			}

			return false;
		}

		$differences = Checked::differences( $post );
		$ago         = human_time_diff( $checked['time'] );

		echo '<h2>' . esc_html( $checked['user'] ? __( 'Changed since last check', 'galerio-review' ) : __( 'Changed since it was first flagged', 'galerio-review' ) ) . '</h2>';
		echo '<p>' . esc_html(
			$checked['user']
				/* translators: 1: a person's name. 2: a length of time, such as "2 days". */
				? sprintf( __( 'Last checked by %1$s, %2$s ago.', 'galerio-review' ), get_the_author_meta( 'display_name', $checked['user'] ), $ago )
				/* translators: %s: a length of time, such as "2 days". */
				: sprintf( __( 'Nobody has checked this before, so this compares it with how it was %s ago.', 'galerio-review' ), $ago )
		) . '</p>';

		if ( ! $differences ) {
			echo '<p>' . esc_html__( 'Nothing has changed.', 'galerio-review' ) . '</p>';
			return false;
		}

		$any = false;

		foreach ( $differences as $part => $difference ) {
			echo '<section class="galerio-review-part"><h3>' . esc_html( View::label( $part, $post->post_type ) ) . '</h3>';

			if ( ! View::can_see( $part, $post->post_type ) ) {
				echo '<p>' . esc_html__( 'You can’t see this field, as it’s limited to other roles.', 'galerio-review' ) . '</p></section>';
				continue;
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- View escapes what it draws.
			echo View::difference( $part, $post->post_type, $difference['checked'], $difference['live'] );

			$error = Checked::error( $part, $post, $difference['checked'] );

			if ( $error ) {
				echo '<p>' . esc_html( $error->get_error_message() ) . '</p>';
			} else {
				$any   = true;
				$field = Parts::field( $part, $post->post_type );

				printf(
					'<p><label><input type="checkbox" name="parts[]" value="%1$s" aria-label="%2$s"> %3$s</label></p>',
					esc_attr( $part ),
					/* translators: %s: a part of an item, such as "Title". */
					esc_attr( sprintf( __( 'Put back: %s', 'galerio-review' ), View::label( $part, $post->post_type ) ) ),
					$field && $field->inverse
						? esc_html__( 'Put this back, here and on the items it links to', 'galerio-review' )
						: esc_html__( 'Put this back', 'galerio-review' )
				);
			}

			echo '</section>';
		}

		if ( $any ) {
			echo '<p><button class="button" name="decision" value="put_back">' . esc_html__( 'Put back what’s ticked', 'galerio-review' ) . '</button></p>';
		}

		return true;
	}

	/**
	 * Warn that someone has an item or change open in the editor.
	 *
	 * @param WP_Post $post Item or change.
	 */
	private static function render_lock( WP_Post $post ) {
		$editor = wp_check_post_lock( $post->ID );

		if ( $editor ) {
			$person = get_userdata( $editor );
			/* translators: %s: a person's name. */
			wp_admin_notice( esc_html( sprintf( __( '%s has this open in the editor now, and may be changing it.', 'galerio-review' ), $person ? $person->display_name : '' ) ), array( 'type' => 'warning' ) );
		}
	}

	/**
	 * Print what's waiting.
	 */
	private static function render_waiting() {
		$waiting = Queue::waiting();

		if ( ! $waiting ) {
			echo '<p>' . esc_html__( 'Nothing is waiting for review.', 'galerio-review' ) . '</p>';
			return;
		}

		$pages = (int) ceil( count( $waiting ) / self::PER_PAGE );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses the page.
		$page = min( $pages, max( 1, isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ) );
		$rows = array_slice( $waiting, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		?>
		<table class="wp-list-table widefat striped table-view-list">
			<thead>
				<tr>
					<th scope="col" class="column-primary"><?php esc_html_e( 'Title', 'galerio-review' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What it is', 'galerio-review' ); ?></th>
					<th scope="col"><?php esc_html_e( 'From', 'galerio-review' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Waiting', 'galerio-review' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $post ) : ?>
					<tr>
						<td class="column-primary"><strong><a class="row-title" href="<?php echo esc_url( self::url( $post->ID ) ); ?>"><?php echo esc_html( self::title( $post ) ); ?></a></strong></td>
						<td data-colname="<?php esc_attr_e( 'What it is', 'galerio-review' ); ?>"><?php echo esc_html( self::kind( $post ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'From', 'galerio-review' ); ?>"><?php echo esc_html( get_the_author_meta( 'display_name', $post->post_author ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Waiting', 'galerio-review' ); ?>"><?php echo esc_html( human_time_diff( get_post_timestamp( $post, 'modified' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%', self::url() ),
					'format'  => '',
					'current' => $page,
					'total'   => $pages,
				)
			);
			echo '<p class="galerio-review-pages">' . wp_kses_post( $links ) . '</p>';
		}
	}

	/**
	 * Say what became of the last decision.
	 */
	private static function render_message() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows a message.
		$done     = isset( $_GET['reviewed'] ) ? sanitize_key( $_GET['reviewed'] ) : '';
		$gone     = isset( $_GET['review'] );
		$messages = array(
			'new'       => __( 'Published.', 'galerio-review' ),
			'changes'   => __( 'Changes approved. They’re on the site now.', 'galerio-review' ),
			'partly'    => __( 'Approved, except what you sent back. They’ll see your note when they next edit it.', 'galerio-review' ),
			'flagged'   => __( 'Flagged.', 'galerio-review' ),
			'checked'   => __( 'Marked as checked.', 'galerio-review' ),
			'put_back'  => __( 'Put back. Mark it as checked if there’s nothing else.', 'galerio-review' ),
			'sent_back' => __( 'Sent back. They’ll see your note when they next edit it.', 'galerio-review' ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( isset( $messages[ $done ] ) ) {
			wp_admin_notice(
				esc_html( $messages[ $done ] ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( $gone ) {
			wp_admin_notice( esc_html__( 'That isn’t waiting for review any more.', 'galerio-review' ), array( 'type' => 'info' ) );
		}
	}

	/**
	 * A waiting post's title: the published item's, for a change.
	 *
	 * @param WP_Post $post New item or change.
	 * @return string
	 */
	private static function title( WP_Post $post ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( Queue::item( $post ) ) ), ENT_QUOTES, 'UTF-8' );

		return '' === $title ? __( '(no title)', 'galerio-review' ) : $title;
	}

	/**
	 * What a waiting post is, such as "New work" or "Changes to a work".
	 *
	 * @param WP_Post $post New item or change.
	 * @return string
	 */
	private static function kind( WP_Post $post ) {
		$name = get_post_type_object( Queue::item( $post )->post_type )->labels->singular_name;

		return sprintf(
			Changes::TYPE === $post->post_type
				/* translators: %s: the site's name for one item of a content type, such as "Work". */
				? __( '%s: changes', 'galerio-review' )
				/* translators: %s: the site's name for one item of a content type, such as "Work". */
				: __( '%s: new', 'galerio-review' ),
			$name
		);
	}

	/**
	 * Print one waiting item's page.
	 *
	 * @param WP_Post $post New item or change.
	 */
	private static function render_one( WP_Post $post ) {
		$is_change   = Changes::TYPE === $post->post_type;
		$item        = Queue::item( $post );
		$differences = $is_change ? Changes::differences( $post->ID ) : array();
		$conflicts   = array_filter( wp_list_pluck( $differences, 'conflict' ) );

		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← Everything waiting', 'galerio-review' ) . '</a></p>';
		echo '<h1>' . esc_html( self::title( $post ) ) . '</h1>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: what it is, such as "Work: new". 2: a person's name. 3: a length of time, such as "2 days". */
				__( '%1$s. From %2$s, last edited %3$s ago.', 'galerio-review' ),
				self::kind( $post ),
				get_the_author_meta( 'display_name', $post->post_author ),
				human_time_diff( get_post_timestamp( $post, 'modified' ) )
			)
		) . '</p>';

		if ( self::$error ) {
			wp_admin_notice( esc_html( self::$error->get_error_message() ), array( 'type' => 'error' ) );
		}

		self::render_lock( $post );

		$flag = $is_change ? Flags::get( $item->ID ) : null;

		if ( $flag ) {
			wp_admin_notice(
				esc_html(
					sprintf(
						/* translators: 1: who flagged it and when, such as "Ana, 2 days ago". 2: their note. */
						__( 'This is flagged. %1$s: %2$s', 'galerio-review' ),
						self::flagged_by( $flag ),
						'' === self::why( $flag ) ? __( 'no note', 'galerio-review' ) : self::why( $flag )
					)
				),
				array( 'type' => 'warning' )
			);
		}

		echo '<p>';
		if ( $is_change ) {
			echo '<a class="button" href="' . esc_url( Preview::url( $post->ID ) ) . '">' . esc_html__( 'Preview changes', 'galerio-review' ) . '</a> ';
		}
		if ( $is_change && 'publish' === $item->post_status ) {
			echo '<a class="button" href="' . esc_url( get_permalink( $item ) ) . '">' . esc_html__( 'View what’s published', 'galerio-review' ) . '</a> ';
		} elseif ( ! $is_change ) {
			echo '<a class="button" href="' . esc_url( get_preview_post_link( $item ) ) . '">' . esc_html__( 'Preview', 'galerio-review' ) . '</a> ';
		}
		echo '<a class="button" href="' . esc_url( Editor::url( $post->ID ) ) . '">' . esc_html__( 'Open in the editor', 'galerio-review' ) . '</a></p>';

		echo '<form class="galerio-review-decide" method="post" action="' . esc_url( self::url( $post->ID ) ) . '">';

		if ( $is_change ) {
			self::render_differences( $differences, $item->post_type );
		} else {
			self::render_parts( Submissions::parts( $item ), $item->post_type );
		}

		self::render_choices( $post, $conflicts, ! $is_change || $differences, $flag, count( $differences ) > 1 );
		echo '</form>';
	}

	/**
	 * Print what a change changes.
	 *
	 * @param array[] $differences Differences, from Changes::differences().
	 * @param string  $post_type   Type of the item.
	 */
	private static function render_differences( array $differences, $post_type ) {
		echo '<h2>' . esc_html__( 'What would change', 'galerio-review' ) . '</h2>';

		if ( ! $differences ) {
			echo '<p>' . esc_html__( 'Nothing: it’s the same as what’s published.', 'galerio-review' ) . '</p>';
		}

		// With one part, the choice is the same as for the whole change.
		$choose = count( $differences ) > 1;

		if ( $choose ) {
			echo '<p>' . esc_html__( 'If something shouldn’t go on the site yet, tick it. Approving publishes the rest, and sends what’s ticked back with your note.', 'galerio-review' ) . '</p>';
		}

		foreach ( $differences as $part => $difference ) {
			printf( '<section class="galerio-review-part%1$s"><h3>%2$s</h3>', $difference['conflict'] ? ' is-conflict' : '', esc_html( View::label( $part, $post_type ) ) );

			if ( ! View::can_see( $part, $post_type ) ) {
				echo '<p>' . esc_html__( 'You can’t see this field, as it’s limited to other roles.', 'galerio-review' ) . '</p>';
				self::render_send_back( $choose, $part, $post_type );
				echo '</section>';
				continue;
			}

			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- View escapes what it draws.
			echo View::difference( $part, $post_type, $difference['base'], $difference['proposed'] );

			if ( $difference['conflict'] ) {
				echo '<p><strong>' . esc_html__( 'Someone has changed this on the site since. It’s now:', 'galerio-review' ) . '</strong></p>';
				echo View::value( $part, $post_type, $difference['live'] );
			} elseif ( ! Parts::same( $part, $difference['result'], $difference['proposed'] ) ) {
				echo '<p>' . esc_html__( 'Others have changed this list too. Approving keeps both, giving:', 'galerio-review' ) . '</p>';
				echo View::value( $part, $post_type, $difference['result'] );
			}
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

			self::render_send_back( $choose, $part, $post_type );
			echo '</section>';
		}
	}

	/**
	 * Print the box that keeps a part of a change off the site. After an error
	 * it's as it was sent.
	 *
	 * @param bool   $choose    Whether there's a choice of parts.
	 * @param string $part      Part.
	 * @param string $post_type Type of the item.
	 */
	private static function render_send_back( $choose, $part, $post_type ) {
		if ( ! $choose ) {
			return;
		}

		printf(
			'<p><label><input type="checkbox" name="parts[]" value="%1$s" aria-label="%2$s"%3$s> %4$s</label></p>',
			esc_attr( $part ),
			/* translators: %s: a part of an item, such as "Title". */
			esc_attr( sprintf( __( 'Send this back: %s', 'galerio-review' ), View::label( $part, $post_type ) ) ),
			checked( in_array( $part, self::ticked(), true ), true, false ),
			esc_html__( 'Send this back', 'galerio-review' )
		);
	}

	/**
	 * Print what's in a new item.
	 *
	 * @param array<string, mixed> $parts     Values by part.
	 * @param string               $post_type Type of the item.
	 */
	private static function render_parts( array $parts, $post_type ) {
		echo '<h2>' . esc_html__( 'What’s in it', 'galerio-review' ) . '</h2>';

		foreach ( $parts as $part => $value ) {
			if ( View::is_empty( $value ) || ! View::can_see( $part, $post_type ) ) {
				continue;
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- View escapes what it draws.
			printf( '<section class="galerio-review-part"><h3>%1$s</h3>%2$s</section>', esc_html( View::label( $part, $post_type ) ), View::value( $part, $post_type, $value ) );
		}
	}

	/**
	 * Print the choices.
	 *
	 * @param WP_Post    $post       New item or change.
	 * @param array      $conflicts  Parts someone else has changed too.
	 * @param bool       $approvable Whether there's anything to approve.
	 * @param array|null $flag    The published item's flag.
	 * @param bool       $several    Whether parts of it can be sent back.
	 */
	private static function render_choices( WP_Post $post, array $conflicts, $approvable, $flag, $several ) {
		$is_change = Changes::TYPE === $post->post_type;
		$version   = $is_change ? Changes::version( $post->ID ) : Submissions::version( $post );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shown again after an error.
		$note = self::$error && isset( $_POST['note'] ) && is_string( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		?>
		<?php wp_nonce_field( self::SLUG . '-' . $post->ID ); ?>
		<input type="hidden" name="version" value="<?php echo esc_attr( $version ); ?>">
		<h2><?php esc_html_e( 'Your decision', 'galerio-review' ); ?></h2>
		<p>
			<label for="galerio-review-note"><?php esc_html_e( 'What needs doing, if you send anything back', 'galerio-review' ); ?></label>
			<textarea id="galerio-review-note" name="note" rows="4"><?php echo esc_textarea( $note ); ?></textarea>
		</p>
		<?php if ( $conflicts ) : ?>
			<p><label><input type="checkbox" name="overwrite" value="1"> <?php esc_html_e( 'When approving, replace what others have changed since, marked in red above', 'galerio-review' ); ?></label></p>
		<?php endif; ?>
		<?php if ( $flag && $approvable ) : // An automatic flag is about something else its author did. ?>
			<p><label><input type="checkbox" name="clear_flag" value="1" <?php checked( ! $flag['event'] ); ?>> <?php esc_html_e( 'These changes deal with the flag, so clear it when approving', 'galerio-review' ); ?></label></p>
		<?php endif; ?>
		<p>
			<?php if ( $approvable ) : ?>
				<button class="button button-primary" name="decision" value="approve"><?php echo esc_html( $is_change ? __( 'Approve changes', 'galerio-review' ) : __( 'Approve and publish', 'galerio-review' ) ); ?></button>
			<?php endif; ?>
			<button class="button" name="decision" value="send_back"><?php echo esc_html( $several ? __( 'Send it all back', 'galerio-review' ) : __( 'Send back', 'galerio-review' ) ); ?></button>
		</p>
		<?php
	}
}
