<?php
/**
 * A single logical field.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Aliases\Names;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Describes one field, independently of where it is stored.
 *
 * Fields are addressed by key, in the form "<object>.<name>" (for example
 * "work.year"). The storage adapter reads the field's `source` name, which
 * defaults to its name, so logical names can differ from storage names.
 */
final class Field {

	/**
	 * Field types and whether each one holds post IDs.
	 *
	 * @var array<string, bool>
	 */
	const TYPES = array(
		'text'     => false,
		'textarea' => false,
		'html'     => false,
		'url'      => false,
		'embed'    => false,
		'date'     => false,
		'year'     => false,
		'number'   => false,
		'boolean'  => false,
		'link'     => false,
		'choice'   => false,
		'image'    => true,
		'relation' => true,
	);

	/**
	 * Key, e.g. "work.year".
	 *
	 * @var string
	 */
	public $key;

	/**
	 * Object the field belongs to: work, profile, collection, article or attachment.
	 *
	 * @var string
	 */
	public $object;

	/**
	 * Name within the object, e.g. "year".
	 *
	 * @var string
	 */
	public $name;

	/**
	 * One of the keys of self::TYPES.
	 *
	 * @var string
	 */
	public $type;

	/**
	 * Help text for the editor.
	 *
	 * @var string
	 */
	public $description;

	/**
	 * For links, whether the editor asks if the site is offline.
	 *
	 * @var bool
	 */
	public $asks_offline;

	/**
	 * The field's group in the editor, or empty when it isn't edited there.
	 *
	 * @var string
	 */
	public $group;

	/**
	 * Fields with the same unit stay together in the editor's layout.
	 *
	 * @var string
	 */
	public $unit;

	/**
	 * Roles that may see and edit the field in the editor. Empty means anyone
	 * who can edit the item.
	 *
	 * @var string[]
	 */
	public $roles;

	/**
	 * Human-readable label, with the site's type names in place of name
	 * tokens such as "{Collections}".
	 *
	 * @var string
	 */
	public $label;

	/**
	 * Name of the field in the storage backend.
	 *
	 * @var string
	 */
	public $source;

	/**
	 * Whether the field holds a list of values.
	 *
	 * @var bool
	 */
	public $multiple;

	/**
	 * For relations, the object related to.
	 *
	 * @var string
	 */
	public $target;

	/**
	 * For two-way relations, the key of the field on the target that lists
	 * this item back, e.g. "profile.works" for "work.creator".
	 *
	 * @var string
	 */
	public $inverse;

	/**
	 * For relations, which items the editor offers: names of on/off or choice
	 * fields on the target, each with the value wanted. Items already chosen
	 * stay. Empty to offer them all.
	 *
	 * @var array<string, bool|string>
	 */
	public $offer_if;

	/**
	 * For choices, the values allowed: value => label.
	 *
	 * @var array<string, string>
	 */
	public $options;

	/**
	 * For choices, what the editor calls choosing nothing, when "None" would
	 * mislead.
	 *
	 * @var string
	 */
	public $empty_label;

	/**
	 * Whether the field is readable through the REST API and block bindings.
	 *
	 * @var bool
	 */
	public $public;

	/**
	 * Name of an on/off field on the same item that keeps this one private:
	 * while it's on, this field reads as empty except to people editing the
	 * item. Empty for a field without such a switch.
	 *
	 * @var string
	 */
	public $private_if;

	/**
	 * Name of an on/off field on the same item that shows this one to
	 * visitors. While it's off, the REST API gives this field as empty, except
	 * to people who can edit the item. Templates check the switch themselves,
	 * as some show the field either way, such as a portrait in a list. Empty
	 * for a field without such a switch.
	 *
	 * @var string
	 */
	public $shown_by;

	/**
	 * When the editor shows the field: names of other fields on the item, each
	 * with the values it's wanted for, or true for any value. A field that has
	 * a value is always shown. Empty for a field that's always wanted.
	 *
	 * @var array<string, true|string[]>
	 */
	public $show_if;

	/**
	 * For a field few items need, the text of the button that shows it in the
	 * editor. Fields next to each other in a unit share one button. A field
	 * that has a value is always shown.
	 *
	 * @var string
	 */
	public $reveal;

	/**
	 * Deprecation notice, or an empty string.
	 *
	 * @var string
	 */
	public $deprecated;

	/**
	 * Optional callback to render the display value: fn( $raw, Field $field, int $object_id ): string.
	 *
	 * @var callable|null
	 */
	public $display_callback;

	/**
	 * For a field worked out from others rather than stored, the callback
	 * that works it out: fn( int $object_id, Field $field ): mixed. Such a
	 * field is read-only.
	 *
	 * @var callable|null
	 */
	public $value_callback;

	/**
	 * Optional callback to sanitise a value before it is saved: fn( $value, Field $field ): mixed.
	 *
	 * @var callable|null
	 */
	public $sanitize_callback;

	/**
	 * Build a field from its definition.
	 *
	 * @param string $key  Field key, "<object>.<name>".
	 * @param array  $args Definition. See the properties of this class.
	 * @throws InvalidArgumentException When the key or type is invalid.
	 */
	public function __construct( $key, array $args ) {
		if ( ! preg_match( '/^([a-z_]+)\.([a-z0-9_]+)$/', $key, $parts ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Invalid field key "%s".', $key ) ) );
		}

		$args = wp_parse_args(
			$args,
			array(
				'type'              => 'text',
				'label'             => $parts[2],
				'description'       => '',
				'asks_offline'      => false,
				'group'             => '',
				'unit'              => '',
				'roles'             => array(),
				'source'            => $parts[2],
				'multiple'          => false,
				'target'            => '',
				'inverse'           => '',
				'offer_if'          => array(),
				'options'           => array(),
				'empty_label'       => '',
				'public'            => true,
				'private_if'        => '',
				'shown_by'          => '',
				'show_if'           => array(),
				'reveal'            => '',
				'deprecated'        => '',
				'display_callback'  => null,
				'value_callback'    => null,
				'sanitize_callback' => null,
			)
		);

		if ( ! isset( self::TYPES[ $args['type'] ] ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Field "%s" has unknown type "%s".', $key, $args['type'] ) ) );
		}

		if ( 'relation' === $args['type'] && ! $args['target'] ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Relation field "%s" needs a target.', $key ) ) );
		}

		if ( 'choice' === $args['type'] && ! $args['options'] ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Choice field "%s" needs options.', $key ) ) );
		}

		$this->key               = $key;
		$this->object            = $parts[1];
		$this->name              = $parts[2];
		$this->type              = $args['type'];
		$this->description       = Names::expand( $args['description'] );
		$this->asks_offline      = (bool) $args['asks_offline'];
		$this->group             = $args['group'];
		$this->unit              = $args['unit'];
		$this->roles             = (array) $args['roles'];
		$this->label             = Names::expand( $args['label'] );
		$this->source            = $args['source'];
		$this->multiple          = (bool) $args['multiple'];
		$this->target            = $args['target'];
		$this->inverse           = $args['inverse'];
		$this->offer_if          = (array) $args['offer_if'];
		$this->options           = (array) $args['options'];
		$this->empty_label       = $args['empty_label'];
		$this->public            = (bool) $args['public'];
		$this->private_if        = $args['private_if'];
		$this->shown_by          = $args['shown_by'];
		$this->show_if           = (array) $args['show_if'];
		$this->reveal            = $args['reveal'];
		$this->deprecated        = $args['deprecated'];
		$this->display_callback  = $args['display_callback'];
		$this->value_callback    = $args['value_callback'];
		$this->sanitize_callback = $args['sanitize_callback'];
	}

	/**
	 * Whether a user may edit the field, as far as its roles go. Whether they
	 * can edit the item it's on is a separate question.
	 *
	 * @param int|null $user_id User, defaulting to the current one.
	 * @return bool
	 */
	public function can_edit( $user_id = null ) {
		if ( ! $this->roles ) {
			return true;
		}

		$user = null === $user_id ? wp_get_current_user() : get_userdata( $user_id );

		return $user && ( user_can( $user, 'manage_options' ) || array_intersect( $this->roles, (array) $user->roles ) );
	}

	/**
	 * Whether the field's values are post IDs (attachments or related posts).
	 *
	 * @return bool
	 */
	public function holds_ids() {
		return self::TYPES[ $this->type ];
	}

	/**
	 * The value an empty field has.
	 *
	 * @return mixed
	 */
	public function empty_value() {
		if ( $this->multiple ) {
			return array();
		}

		switch ( $this->type ) {
			case 'boolean':
				return false;
			case 'image':
			case 'relation':
				return 0;
			case 'year':
			case 'number':
			case 'link':
				return null;
			default:
				return '';
		}
	}

	/**
	 * Coerce a value to the field's canonical raw form.
	 *
	 * Text types become strings, dates "Y-m-d", years integers (negative for BCE), numbers floats, booleans
	 * booleans, IDs positive integers and links arrays of url, label and
	 * offline. Choices must be one of the field's options. Multiple fields
	 * become lists.
	 *
	 * @param mixed $value Value to normalise.
	 * @return mixed
	 */
	public function normalise( $value ) {
		if ( 'link' === $this->type ) {
			$value = self::link_list( $value );
		}

		if ( $this->multiple ) {
			$values = is_array( $value ) ? $value : ( ( null === $value || '' === $value || false === $value ) ? array() : array( $value ) );
			$values = array_map( array( $this, 'normalise_one' ), $values );

			return array_values(
				array_filter(
					$values,
					function ( $item ) {
						return null !== $item && '' !== $item && 0 !== $item;
					}
				)
			);
		}

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		$value = $this->normalise_one( $value );

		return null === $value ? $this->empty_value() : $value;
	}

	/**
	 * Coerce a single value.
	 *
	 * @param mixed $value Value.
	 * @return mixed Null when the value is empty or invalid.
	 */
	private function normalise_one( $value ) {
		switch ( $this->type ) {
			case 'boolean':
				return (bool) $value && '0' !== $value;

			case 'image':
			case 'relation':
				if ( is_array( $value ) && isset( $value['ID'] ) ) {
					$value = $value['ID'];
				} elseif ( $value instanceof \WP_Post ) {
					$value = $value->ID;
				}
				$id = absint( $value );
				return $id ? $id : null;

			case 'year':
				if ( null === $value || '' === $value || false === $value ) {
					return null;
				}
				// "1887", "1887-01-01", and before the common era "-664", "-0664-01-01" or "664 BCE".
				if ( ! is_scalar( $value ) || ! preg_match( '/^\s*(-?)(\d{1,4})(?:\s*(BCE?)\b)?/i', (string) $value, $parts ) ) {
					return null;
				}
				$year = (int) $parts[2];
				$year = $parts[1] || ! empty( $parts[3] ) ? -$year : $year;
				return 0 !== $year ? $year : null;

			case 'number':
				if ( ! is_scalar( $value ) || ! is_numeric( trim( (string) $value ) ) ) {
					return null;
				}
				return (float) $value;

			case 'link':
				if ( ! is_array( $value ) || ! isset( $value['url'] ) || ! is_scalar( $value['url'] ) || '' === trim( (string) $value['url'] ) ) {
					return null;
				}
				return array(
					'url'     => trim( (string) $value['url'] ),
					'label'   => isset( $value['label'] ) && is_scalar( $value['label'] ) ? (string) $value['label'] : '',
					'offline' => ! empty( $value['offline'] ),
				);

			case 'choice':
				if ( ! is_scalar( $value ) || ! isset( $this->options[ (string) $value ] ) ) {
					return null;
				}
				return (string) $value;

			case 'date':
				if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $value ) || 0 === strpos( $value, '0000' ) ) {
					return null;
				}
				return substr( $value, 0, 10 );

			default:
				if ( ! is_scalar( $value ) ) {
					return null;
				}
				$value = (string) $value;
				return '' === $value ? null : $value;
		}
	}

	/**
	 * Turn a stored link value into a list of link arrays.
	 *
	 * Accepts JSON as stored by Pods, a single link, a list of links, or a
	 * bare URL.
	 *
	 * @param mixed $value Value.
	 * @return array[]
	 */
	private static function link_list( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array( 'url' => $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		return isset( $value['url'] ) ? array( $value ) : array_values( $value );
	}
}
