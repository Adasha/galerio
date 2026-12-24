/**
 * Saves only the wrapped Query Loop, if any. The carousel markup is rendered by
 * the server, so changing settings does not invalidate saved content.
 */
import { InnerBlocks } from '@wordpress/block-editor';

export default function save() {
	return <InnerBlocks.Content />;
}
