/**
 * Pre-publish panel listing linked items that are unpublished and therefore
 * hidden from visitors.
 */
import { __ } from '@wordpress/i18n';
import { ExternalLink } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { PluginPrePublishPanel } from '@wordpress/editor';
import { addQueryArgs } from '@wordpress/url';

import { itemLabel } from './relation-field';
import useFields from './use-fields';
import useRefreshOnReturn from './use-refresh-on-return';

/**
 * Pre-publish panel.
 *
 * @return {Element|null} Panel, or null when nothing is unpublished.
 */
export default function UnpublishedLinks() {
	const { values } = useFields();

	// Linked items by type, limited to types whose unpublished items the user can see.
	// Deduplicated across fields.
	const targets = {};
	window.galerioFieldEditor.groups
		.flatMap( ( { fields } ) => fields )
		.filter(
			( { type, statuses } ) => 'relation' === type && statuses.length > 1
		)
		.forEach( ( { name, target } ) => {
			const ids = [ values[ name ] ].flat().filter( Boolean );
			targets[ target ] = [
				...new Set( [ ...( targets[ target ] ?? [] ), ...ids ] ),
			];
		} );
	const queries = Object.entries( targets )
		.filter( ( [ , ids ] ) => ids.length )
		.map( ( [ type, ids ] ) => [
			'postType',
			type,
			{
				status: [ 'draft', 'pending', 'future', 'private' ],
				_fields: 'id,title,status',
				include: ids,
				per_page: 100,
			},
		] );
	const key = JSON.stringify( queries );

	const items = useSelect(
		( select ) =>
			JSON.parse( key ).map( ( args ) =>
				select( coreStore ).getEntityRecords( ...args )
			),
		[ key ]
	);
	const unpublished = items.flatMap( ( found ) => found ?? [] );
	useRefreshOnReturn( queries.filter( ( args, i ) => items[ i ]?.length ) );

	if ( ! unpublished.length ) {
		return null;
	}

	return (
		<PluginPrePublishPanel
			title={ __( 'Linked items not published', 'galerio-core' ) }
			initialOpen
		>
			<p>
				{ __(
					'Visitors won’t see these until they’re published:',
					'galerio-core'
				) }
			</p>
			<ul className="galerio-unpublished-links">
				{ unpublished.map( ( item ) => (
					<li key={ item.id }>
						<ExternalLink
							href={ addQueryArgs( 'post.php', {
								post: item.id,
								action: 'edit',
							} ) }
						>
							{ itemLabel( item ) }
						</ExternalLink>
					</li>
				) ) }
			</ul>
		</PluginPrePublishPanel>
	);
}
