/**
 * ESLint configuration: WordPress defaults, plus the `@wordpress/*` packages
 * imported by block scripts. WordPress provides these at run time as `wp.*`
 * globals, so they are not installed.
 */
const wordpress = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wordpress,
	{
		settings: {
			'import/core-modules': [
				'@wordpress/api-fetch',
				'@wordpress/block-editor',
				'@wordpress/blocks',
				'@wordpress/components',
				'@wordpress/compose',
				'@wordpress/core-data',
				'@wordpress/data',
				'@wordpress/date',
				'@wordpress/dom-ready',
				'@wordpress/editor',
				'@wordpress/element',
				'@wordpress/html-entities',
				'@wordpress/i18n',
				'@wordpress/media-utils',
				'@wordpress/preferences',
				'@wordpress/server-side-render',
			],
		},
	},
];
