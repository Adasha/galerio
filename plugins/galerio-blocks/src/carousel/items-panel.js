/**
 * The carousel's Items panel: which items become slides.
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import {
	__experimentalVStack as VStack, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	BaseControl,
	Button,
	CheckboxControl,
	Flex,
	FlexBlock,
	FormTokenField,
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { useDebounce, useInstanceId } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useMemo, useRef, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';

import {
	contentAttributes,
	followingOrder,
	getContent,
	hasDateOrders,
} from './content';

const EMPTY = [];
const COLLECTION = 'galerio_collection';
const WORK = 'galerio_work';
const CHOSEN = '/chosen';

const ORDERS = [
	{ label: __( 'Newest first', 'galerio-blocks' ), value: 'date/desc' },
	{ label: __( 'Oldest first', 'galerio-blocks' ), value: 'date/asc' },
	{ label: __( 'Title, A to Z', 'galerio-blocks' ), value: 'title/asc' },
	{ label: __( 'Title, Z to A', 'galerio-blocks' ), value: 'title/desc' },
	{
		label: __( 'Recently updated first', 'galerio-blocks' ),
		value: 'modified/desc',
	},
	{ label: __( 'Page order', 'galerio-blocks' ), value: 'menu_order/asc' },
	{ label: __( 'Random', 'galerio-blocks' ), value: 'rand/desc' },
];

const DATE_ORDERS = [
	{
		label: __( 'Opening date, earliest first', 'galerio-blocks' ),
		value: 'start_date/asc',
	},
	{
		label: __( 'Opening date, latest first', 'galerio-blocks' ),
		value: 'start_date/desc',
	},
	{
		label: __( 'Closing date, earliest first', 'galerio-blocks' ),
		value: 'end_date/asc',
	},
	{
		label: __( 'Closing date, latest first', 'galerio-blocks' ),
		value: 'end_date/desc',
	},
	...ORDERS,
];

const RELATED_ORDERS = [
	{
		label: __( 'As arranged on the item', 'galerio-blocks' ),
		value: 'post__in/asc',
	},
	...ORDERS,
];

// Same as Query_Variations::STATUSES.
const DATES = [
	{ label: _x( 'Any', 'dates', 'galerio-blocks' ), value: '' },
	{ label: __( 'On now', 'galerio-blocks' ), value: 'current' },
	{ label: __( 'Upcoming', 'galerio-blocks' ), value: 'upcoming' },
	{ label: __( 'Past', 'galerio-blocks' ), value: 'past' },
	{
		label: __( 'On now and upcoming', 'galerio-blocks' ),
		value: 'current-upcoming',
	},
];

// Empty while Galerio Core's catalogue is off.
const AVAILABILITY = Object.entries(
	window.galerioCarousel?.availability || {}
).map( ( [ value, label ] ) => ( { label, value } ) );

const NO_RELATIONS = () => EMPTY;

/**
 * Relationships of the current item, from the Query Loop's Related items panel.
 * Requires Galerio Core. That script loads first, so the hook is constant
 * between renders.
 *
 * @return {Object[]} Relationships.
 */
function useRelations() {
	return ( window.galerioRelatedQuery?.useRelations || NO_RELATIONS )();
}

/**
 * Content types with public pages, Galerio's first.
 *
 * @return {Object[]} Post types.
 */
function usePostTypes() {
	const all = useSelect(
		( select ) => select( coreStore ).getPostTypes( { per_page: -1 } ),
		[]
	);

	return useMemo( () => {
		const isOurs = ( { slug } ) => slug.startsWith( 'galerio_' );
		const types = ( all || EMPTY ).filter(
			( { viewable, slug } ) => viewable && slug !== 'attachment'
		);

		return [
			...types.filter( isOurs ),
			...types.filter( ( type ) => ! isOurs( type ) ),
		];
	}, [ all ] );
}

/**
 * Whether the item whose page the carousel is on can be one of its items. In
 * templates and patterns, it can be any item.
 *
 * @param {string[]} postTypes The carousel's post types.
 * @return {boolean} Whether it can.
 */
function useCanShowCurrent( postTypes ) {
	const type = useSelect(
		( select ) => select( 'core/editor' )?.getCurrentPostType(),
		[]
	);

	return ! type || type.startsWith( 'wp_' ) || postTypes.includes( type );
}

/**
 * Token field for selecting records by name. Stores their IDs in order.
 *
 * @param {Object}                  props
 * @param {string}                  props.label     Field label.
 * @param {string}                  props.help      Help text.
 * @param {Object[]}                props.records   Known records, each with `id` and `name`.
 * @param {number[]}                props.value     Selected IDs.
 * @param {boolean}                 props.isLoading Whether selected records are still loading.
 * @param {(ids: number[]) => void} props.onChange  Receives the new IDs.
 * @param {(text: string) => void}  props.onSearch  Receives the current input.
 */
function RecordTokens( {
	label,
	help,
	records,
	value,
	isLoading,
	onChange,
	onSearch,
} ) {
	const byId = new Map();
	const byName = new Map();
	records.forEach( ( { id, name } ) => {
		if ( ! byId.has( id ) ) {
			const unique = byName.has( name ) ? `${ name } #${ id }` : name;
			byId.set( id, unique );
			byName.set( unique, id );
		}
	} );

	return (
		<FormTokenField
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			value={ value
				.filter( ( id ) => byId.has( id ) )
				.map( ( id ) => byId.get( id ) ) }
			suggestions={ [ ...byName.keys() ] }
			disabled={ isLoading }
			onChange={ ( names ) =>
				onChange(
					names
						.map( ( name ) => byName.get( name ) )
						.filter( Boolean )
				)
			}
			onInputChange={ onSearch }
			__experimentalExpandOnFocus
			__experimentalShowHowTo={ false }
			help={ help }
		/>
	);
}

/**
 * Field for choosing items of the ticked content types.
 *
 * @param {Object}                  props
 * @param {Object[]}                props.types    Ticked post types.
 * @param {number[]}                props.value    Chosen IDs.
 * @param {(ids: number[]) => void} props.onChange Receives the new IDs.
 */
function ChosenItems( { types, value, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const onSearch = useDebounce( setSearch, 250 );

	// One list per type, compared one by one between renders.
	const chosen = useSelect(
		( select ) =>
			types.map( ( { slug } ) =>
				value.length
					? select( coreStore ).getEntityRecords( 'postType', slug, {
							include: value,
							per_page: value.length,
							_fields: 'id,title',
						} )
					: EMPTY
			),
		[ types, value ]
	);
	const found = useSelect(
		( select ) =>
			types.map( ( { slug } ) =>
				select( coreStore ).getEntityRecords( 'postType', slug, {
					search,
					per_page: 20,
					status: 'publish',
					_fields: 'id,title',
				} )
			),
		[ types, search ]
	);

	const records = [ chosen, found ].flatMap( ( lists ) =>
		lists.flatMap( ( list, index ) =>
			( list || EMPTY ).map( ( { id, title } ) => {
				const name = decodeEntities( title?.rendered ) || `#${ id }`;
				return {
					id,
					name:
						types.length > 1
							? sprintf(
									/* translators: 1: item's title, 2: its content type, such as "Work". */
									__( '%1$s (%2$s)', 'galerio-blocks' ),
									name,
									types[ index ].labels?.singular_name ||
										types[ index ].name
								)
							: name,
				};
			} )
		)
	);

	return (
		<RecordTokens
			label={ __( 'Chosen items', 'galerio-blocks' ) }
			help={
				value.length
					? __( 'Shown in this order.', 'galerio-blocks' )
					: __(
							'Until you choose some, the latest items are shown.',
							'galerio-blocks'
						)
			}
			records={ records }
			value={ value }
			isLoading={ chosen.includes( null ) }
			onChange={ onChange }
			onSearch={ onSearch }
		/>
	);
}

/**
 * Filter of one content type: dates, for collections, availability, for works,
 * and terms.
 *
 * @param {Object}                 props
 * @param {string}                 props.postType   Post type.
 * @param {Object[]}               props.taxonomies The type's taxonomies.
 * @param {Object}                 props.filter     Filter: `dates`, `availability`, `taxonomy` and `terms`.
 * @param {(next: Object) => void} props.onChange   Receives the new filter.
 */
function TypeFilter( { postType, taxonomies, filter, onChange } ) {
	const {
		dates = '',
		availability = '',
		taxonomy = '',
		terms = EMPTY,
	} = filter;
	const records = useSelect(
		( select ) =>
			taxonomy
				? select( coreStore ).getEntityRecords( 'taxonomy', taxonomy, {
						per_page: -1,
						_fields: 'id,name',
					} )
				: EMPTY,
		[ taxonomy ]
	);

	return (
		<VStack spacing={ 4 } className="galerio-carousel-type-filter">
			{ postType === COLLECTION && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Dates', 'galerio-blocks' ) }
					value={ dates }
					options={ DATES }
					onChange={ ( value ) =>
						onChange( { ...filter, dates: value || undefined } )
					}
				/>
			) }
			{ postType === WORK && !! AVAILABILITY.length && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Availability', 'galerio-blocks' ) }
					value={ availability }
					options={ [
						{
							label: _x(
								'Any',
								'availability',
								'galerio-blocks'
							),
							value: '',
						},
						...AVAILABILITY,
					] }
					onChange={ ( value ) =>
						onChange( {
							...filter,
							availability: value || undefined,
						} )
					}
				/>
			) }
			{ !! taxonomies.length && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Only in', 'galerio-blocks' ) }
					value={ taxonomy }
					options={ [
						{
							label: _x( 'Any', 'taxonomy', 'galerio-blocks' ),
							value: '',
						},
						...taxonomies.map( ( { name, slug } ) => ( {
							label: name,
							value: slug,
						} ) ),
					] }
					onChange={ ( value ) =>
						onChange( {
							...filter,
							taxonomy: value || undefined,
							terms: undefined,
						} )
					}
				/>
			) }
			{ !! taxonomy && (
				<RecordTokens
					label={ __( 'Terms', 'galerio-blocks' ) }
					records={ ( records || EMPTY ).map( ( { id, name } ) => ( {
						id,
						name: decodeEntities( name ),
					} ) ) }
					value={ terms }
					isLoading={ ! records }
					onChange={ ( ids ) =>
						onChange( { ...filter, terms: ids } )
					}
				/>
			) }
		</VStack>
	);
}

/**
 * One content type: a tick box and, when ticked, its filter.
 *
 * @param {Object}                           props
 * @param {Object}                           props.type      Post type.
 * @param {boolean}                          props.isTicked  Whether the carousel shows it.
 * @param {boolean}                          props.canFilter Whether to offer a filter.
 * @param {Object|undefined}                 props.filter    Its filter, if any.
 * @param {(ticked: boolean) => void}        props.onTick    Receives the tick.
 * @param {(next: Object|undefined) => void} props.onFilter  Receives the filter, or undefined to remove it.
 */
function ContentType( {
	type,
	isTicked,
	canFilter,
	filter,
	onTick,
	onFilter,
} ) {
	const taxonomies =
		useSelect(
			( select ) =>
				isTicked && canFilter
					? select( coreStore ).getTaxonomies( {
							type: type.slug,
							per_page: -1,
						} )
					: EMPTY,
			[ type.slug, isTicked, canFilter ]
		) || EMPTY;
	const hasFilters =
		isTicked &&
		canFilter &&
		( type.slug === COLLECTION ||
			( type.slug === WORK && !! AVAILABILITY.length ) ||
			!! taxonomies.length );

	return (
		<>
			<Flex>
				<FlexBlock>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ type.name }
						checked={ isTicked }
						onChange={ onTick }
					/>
				</FlexBlock>
				{ hasFilters && (
					<Button
						variant="link"
						aria-expanded={ !! filter }
						aria-label={
							filter
								? sprintf(
										/* translators: %s: content type, such as "Works". */
										__(
											'Remove filter: %s',
											'galerio-blocks'
										),
										type.name
									)
								: sprintf(
										/* translators: %s: content type, such as "Works". */
										__( 'Filter: %s', 'galerio-blocks' ),
										type.name
									)
						}
						onClick={ () => onFilter( filter ? undefined : {} ) }
					>
						{ filter
							? __( 'Remove filter', 'galerio-blocks' )
							: _x( 'Filter', 'verb', 'galerio-blocks' ) }
					</Button>
				) }
			</Flex>
			{ hasFilters && filter && (
				<TypeFilter
					postType={ type.slug }
					taxonomies={ taxonomies }
					filter={ filter }
					onChange={ onFilter }
				/>
			) }
		</>
	);
}

/**
 * Items panel.
 *
 * @param {Object}                 props
 * @param {Object}                 props.attributes    Block attributes.
 * @param {(next: Object) => void} props.setAttributes Attribute setter.
 */
export default function ItemsPanel( { attributes, setAttributes } ) {
	const {
		perPage,
		orderBy,
		order,
		postIds,
		related,
		fillUp,
		excludeCurrent,
	} = attributes;
	const { postTypes, filters } = getContent( attributes );
	const relations = useRelations();
	const available = usePostTypes();
	const canShowCurrent = useCanShowCurrent( postTypes );
	const groupId = useInstanceId( ItemsPanel, 'galerio-carousel-types' );
	const [ isChoosing, setIsChoosing ] = useState( false );
	const lastChosen = useRef( EMPTY );

	const ticked = useMemo(
		() => available.filter( ( { slug } ) => postTypes.includes( slug ) ),
		[ available, postTypes ]
	);
	const showChosen = ! related && ( isChoosing || !! postIds.length );
	const setContent = ( next ) => {
		const content = { postTypes, filters, ...next };
		setAttributes( {
			...contentAttributes( content ),
			...followingOrder( attributes, content ),
		} );
	};

	let orders = hasDateOrders( postTypes ) ? DATE_ORDERS : ORDERS;
	if ( related ) {
		orders = RELATED_ORDERS;
	}

	let show = related;
	if ( ! show && showChosen ) {
		show = CHOSEN;
	}

	/**
	 * Change what the carousel shows.
	 *
	 * @param {string} value Relationship, CHOSEN, or empty for the latest items.
	 */
	function onShow( value ) {
		const relation = relations.find( ( { key } ) => key === value );
		const leaving = related
			? {
					related: '',
					fillUp: false,
					orderBy: 'date',
					order: 'desc',
				}
			: {};

		if ( postIds.length ) {
			lastChosen.current = postIds;
		}
		setIsChoosing( value === CHOSEN );

		if ( relation ) {
			setAttributes( {
				...contentAttributes( {
					postTypes: [ relation.target ],
					filters: {},
				} ),
				related: value,
				postIds: [],
				orderBy: 'post__in',
				order: 'asc',
			} );
		} else {
			setAttributes( {
				...leaving,
				postIds: value === CHOSEN ? lastChosen.current : [],
			} );
		}
	}

	return (
		<PanelBody title={ __( 'Items', 'galerio-blocks' ) }>
			<VStack spacing={ 5 } className="galerio-carousel-items">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'galerio-blocks' ) }
					value={ show }
					options={ [
						{
							label: __( 'Latest items', 'galerio-blocks' ),
							value: '',
						},
						{
							label: __( 'Chosen items', 'galerio-blocks' ),
							value: CHOSEN,
						},
						...relations.map( ( { label, key } ) => ( {
							label,
							value: key,
						} ) ),
					] }
					help={
						related && ! fillUp
							? __(
									'The items this item is linked to. The carousel is hidden when there are none.',
									'galerio-blocks'
								)
							: undefined
					}
					onChange={ onShow }
				/>
				{ ! related && (
					<div role="group" aria-labelledby={ groupId }>
						<BaseControl.VisualLabel id={ groupId }>
							{ __( 'Content types', 'galerio-blocks' ) }
						</BaseControl.VisualLabel>
						<VStack spacing={ 2 }>
							{ available.map( ( type ) => (
								<ContentType
									key={ type.slug }
									type={ type }
									isTicked={ postTypes.includes( type.slug ) }
									canFilter={ ! showChosen }
									filter={ filters[ type.slug ] }
									onTick={ ( isTicked ) =>
										setContent( {
											postTypes: isTicked
												? [ ...postTypes, type.slug ]
												: postTypes.filter(
														( slug ) =>
															slug !== type.slug
													),
										} )
									}
									onFilter={ ( filter ) => {
										const next = { ...filters };
										if ( filter ) {
											next[ type.slug ] = filter;
										} else {
											delete next[ type.slug ];
										}
										setContent( { filters: next } );
									} }
								/>
							) ) }
						</VStack>
					</div>
				) }
				{ showChosen && (
					<ChosenItems
						types={ ticked }
						value={ postIds }
						onChange={ ( ids ) => {
							setIsChoosing( true );
							setAttributes( { postIds: ids } );
						} }
					/>
				) }
				{ ! postIds.length && (
					<>
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={
								related
									? __( 'Most items', 'galerio-blocks' )
									: __( 'Number of items', 'galerio-blocks' )
							}
							value={ perPage }
							onChange={ ( value ) =>
								setAttributes( { perPage: value } )
							}
							min={ 1 }
							max={ 20 }
						/>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Order', 'galerio-blocks' ) }
							value={ `${ orderBy }/${ order }` }
							options={ orders }
							onChange={ ( value ) => {
								const [ by, direction ] = value.split( '/' );
								setAttributes( {
									orderBy: by,
									order: direction,
								} );
							} }
						/>
					</>
				) }
				{ !! related && (
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Fill up with the latest',
							'galerio-blocks'
						) }
						help={ __(
							'When there are few linked items or none, the latest of the same type follow them.',
							'galerio-blocks'
						) }
						checked={ fillUp }
						onChange={ ( value ) =>
							setAttributes( { fillUp: value } )
						}
					/>
				) }
				{ ! related && ! showChosen && canShowCurrent && (
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Leave out the current item',
							'galerio-blocks'
						) }
						help={ __(
							'The one whose page the carousel is on.',
							'galerio-blocks'
						) }
						checked={ excludeCurrent }
						onChange={ ( value ) =>
							setAttributes( { excludeCurrent: value } )
						}
					/>
				) }
			</VStack>
		</PanelBody>
	);
}
