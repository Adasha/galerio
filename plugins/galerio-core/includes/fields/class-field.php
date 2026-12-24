<?php
/**
 * Field definition.
 *
 * @package Galerio\Core
 */

namespace Galerio\Core\Fields;

use Galerio\Core\Aliases\Names;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Defines a field independently of its storage.
 *
 * Keys have the form "<object>.<name>", e.g. "work.year". The adapter reads the
 * `source` name, which defaults to the field name.
 */
final class Field {

	/**
	 * Field types, and whether each holds post IDs.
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
	 * Object the field belongs to: work, profile, collection, article or
	 * attachment.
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
	 * For links, whether the editor offers an offline option.
	 *
	 * @var bool
	 */
	public $asks_offline;

	/**
	 * Editor group, or empty when not edited there.
	 *
	 * @var string
	 */
	public $group;

	/**
	 * Adjacent fields with the same unit are grouped in the editor's layout.
	 *
	 * @var string
	 */
	public $unit;

	/**
	 * Roles that may view and edit the field in the editor. Empty allows anyone
	 * who can edit the item.
	 *
	 * @var string[]
	 */
	public $roles;

	/**
	 * Label, with name tokens such as "{Collections}" replaced.
	 *
	 * @var string
	 */
	public $label;

	/**
	 * Name in the storage backend.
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
	 * For relations, the related object.
	 *
	 * @var string
	 */
	public $target;

	/**
	 * For two-way relations, the key of the reverse field on the target, e.g.
	 * "profile.works" for "work.creator".
	 *
	 * @var string
	 */
	public $inverse;

	/**
	 * For relations, conditions for the items the editor offers: boolean or
	 * choice fields on the target and their required values. Existing selections
	 * are kept. Empty offers all.
	 *
	 * @var array<string, bool|string>
	 */
	public $offer_if;

	/**
	 * For choices, the allowed values: value => label.
	 *
	 * @var array<string, string>
	 */
	public $options;

	/**
	 * For choices, the label of the empty option, if not "None".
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
	 * Name of a boolean field that makes this one private. While on, this field
	 * reads as empty except to users editing the item.
	 *
	 * @var string
	 */
	public $private_if;

	/**
	 * Name of a boolean field that shows this one to visitors. While off, the
	 * REST API returns this field as empty except to users who can edit the
	 * item. Templates must check the switch themselves, as some show the field
	 * regardless.
	 *
	 * @var string
	 */
	public $shown_by;

	/**
	 * Editor display conditions: names of other fields, each with the accepted
	 * values, or true for any. Fields with a value are always shown.
	 *
	 * @var array<string, true|string[]>
	 */
	public $show_if;

	/**
	 * Text of the button that reveals a rarely used field in the editor.
	 * Adjacent fields in a unit share a button. Fields with a value are always
	 * shown.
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
	 * Optional callback that renders the display value: fn( $raw, Field $field,
	 * int $object_id ): string.
	 *
	 * @var callable|null
	 */
	public $display_callback;

	/**
	 * Callback for computed, read-only fields: fn( int $object_id, Field $field
	 * ): mixed.
	 *
	 * @var callable|null
	 */
	public $value_callback;

	/**
	 * Optional callback that sanitises a value before saving: fn( $value, Field
	 * $field ): mixed.
	 *
	 * @var callable|null
	 */
	public $sanitize_callback;

	/**
	 * Create a field from its definition.
	 *
	 * @param string $key  Field key, "<object>.<name>".
	 * @param array  $args Definition. See the class properties.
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
	 * Whether a user's roles allow editing the field. Permission to edit the
	 * item is checked separately.
	 *
	 * @param int|null $user_id User. Defaults to the current one.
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
	 * Empty value for the field's type.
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
	 * Convert a value to the field's canonical raw form.
	 *
	 * Text is a string, dates "Y-m-d", years integers (negative for BCE),
	 * numbers floats, booleans booleans, IDs positive integers and links arrays
	 * of url, label and offline. Choices must match an option. Multiple fields
	 * are lists.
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
	 * Convert a single value.
	 *
	 * @param mixed $value Value.
	 * @return mixed Null when empty or invalid.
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
				// Accepts a year or a full date, with a leading minus or a BCE suffix.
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
	 * Convert a stored link value to a list of link arrays.
	 *
	 * Accepts JSON, a single link, a list of links or a URL.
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
