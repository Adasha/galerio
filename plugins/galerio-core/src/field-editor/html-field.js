/**
 * Formatted text field using the classic editor, stored in its native format:
 * blank lines for paragraphs, converted by wpautop() on output.
 */
import { BaseControl } from '@wordpress/components';
import { useEffect, useRef } from '@wordpress/element';

/**
 * Run a function once the element is in the editor's pane. WordPress moves meta
 * boxes after loading, which would empty the iframe of an editor initialised
 * earlier.
 *
 * @param {Element} element Element in the meta box.
 * @param {Object}  run     Callback.
 * @return {Object} Function that cancels the wait.
 */
function whenInPane( element, run ) {
	let frame;

	const check = () => {
		if ( element.closest( '.edit-post-meta-boxes-area' ) ) {
			run();
		} else {
			frame = window.requestAnimationFrame( check );
		}
	};

	check();

	return () => window.cancelAnimationFrame( frame );
}

/**
 * Formatted text field.
 *
 * @param {Object} props          Props.
 * @param {Object} props.field    Field definition.
 * @param {string} props.value    Value.
 * @param {Object} props.onChange Called with the new value.
 * @return {Element} The field.
 */
export default function HtmlField( { field, value, onChange } ) {
	const id = `galerio-field-${ field.name }`;
	const textarea = useRef();
	const latest = useRef( { value, onChange } );

	latest.current.onChange = onChange;

	useEffect( () => {
		const { oldEditor } = window.wp;
		let started = false;

		const cancel = whenInPane( textarea.current, () => {
			started = true;
			oldEditor.initialize( id, {
				quicktags: true,
				mediaButtons: true,
				tinymce: {
					wpautop: true,
					// Start small and grow with the content, up to a limit.
					wp_autoresize_on: true,
					autoresize_min_height: 100,
					autoresize_max_height: 400,
					toolbar1:
						'formatselect,bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo',
					setup( editor ) {
						editor.on( 'input change undo redo', () => {
							const next = oldEditor.removep(
								editor.getContent()
							);

							if ( next !== latest.current.value ) {
								latest.current.value = next;
								latest.current.onChange( next );
							}
						} );
					},
				},
			} );
			textarea.current.addEventListener( 'input', ( event ) => {
				latest.current.value = event.target.value;
				latest.current.onChange( event.target.value );
			} );
		} );

		return () => {
			cancel();

			if ( started ) {
				oldEditor.remove( id );
			}
		};
	}, [ id ] );

	// Apply external changes, such as Undo.
	useEffect( () => {
		const next = value ?? '';

		if ( next !== ( latest.current.value ?? '' ) ) {
			latest.current.value = next;

			const editor = window.tinymce?.get( id );

			if ( editor ) {
				editor.setContent( window.wp.oldEditor.autop( next ) );
			} else if ( textarea.current ) {
				textarea.current.value = next;
			}
		}
	}, [ id, value ] );

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ id }
			label={ field.label }
			help={ field.description }
		>
			<textarea
				id={ id }
				ref={ textarea }
				rows={ 5 }
				className="galerio-field-html"
				defaultValue={ value ?? '' }
			/>
		</BaseControl>
	);
}
