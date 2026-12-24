/**
 * Ordered list with buttons to move and remove items.
 */
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';

/**
 * Copy a list with one item moved.
 *
 * @param {Array}  list List.
 * @param {number} from Current index.
 * @param {number} to   New index.
 * @return {Array} A new list.
 */
function moved( list, from, to ) {
	const next = [ ...list ];
	next.splice( to, 0, next.splice( from, 1 )[ 0 ] );
	return next;
}

/**
 * Ordered list.
 *
 * @param {Object}   props            Props.
 * @param {number[]} props.ids        Item IDs, in order.
 * @param {Object}   props.renderItem Renders an item from its ID.
 * @param {Object}   props.onChange   Called with the new list.
 * @param {string}   props.className  Class of the list.
 * @return {Element} The list.
 */
export default function OrderedList( {
	ids,
	renderItem,
	onChange,
	className,
} ) {
	return (
		<ul className={ className }>
			{ ids.map( ( id, index ) => (
				<li key={ id }>
					{ renderItem( id ) }
					<span className="galerio-field-buttons">
						{ ids.length > 1 && (
							<>
								<Button
									size="small"
									variant="tertiary"
									disabled={ 0 === index }
									onClick={ () =>
										onChange(
											moved( ids, index, index - 1 )
										)
									}
								>
									{ __( 'Up', 'galerio-core' ) }
								</Button>
								<Button
									size="small"
									variant="tertiary"
									disabled={ ids.length - 1 === index }
									onClick={ () =>
										onChange(
											moved( ids, index, index + 1 )
										)
									}
								>
									{ __( 'Down', 'galerio-core' ) }
								</Button>
							</>
						) }
						<Button
							size="small"
							variant="tertiary"
							isDestructive
							onClick={ () =>
								onChange(
									ids.filter( ( other ) => other !== id )
								)
							}
						>
							{ __( 'Remove', 'galerio-core' ) }
						</Button>
					</span>
				</li>
			) ) }
		</ul>
	);
}
