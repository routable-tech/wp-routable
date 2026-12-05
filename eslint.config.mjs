/**
 * ESLint: the WordPress rules. @woocommerce/*, @wordpress/data, @wordpress/html-entities and @wordpress/notices are page globals at run time (externals in
 * the build, fakes in jest), so they are not resolved from node_modules.
 */
import wordpress from '@wordpress/eslint-plugin';
import globals from 'globals';

export default [
	{ ignores: [ 'build/', 'node_modules/', 'vendor/', 'vendor-prefixed/', 'coverage/' ] },
	...wordpress.configs.recommended,
	{
		languageOptions: { globals: { ...globals.browser, jQuery: 'readonly' } },
		settings: {
			'import/core-modules': [
				'@woocommerce/blocks-registry',
				'@woocommerce/settings',
				'@wordpress/data',
				'@wordpress/html-entities',
				'@wordpress/notices',
			],
		},
	},
	{
		files: [ 'tests/js/**/*.js' ],
		languageOptions: { globals: { ...globals.jest } },
	},
];
