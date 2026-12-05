/**
 * Jest with WordPress's published preset (jsdom, CSS mocks, console assertions) and its Babel preset, run by
 * `wp-scripts test-unit-jest` (scripts 37 runs Vitest by default).
 */
module.exports = {
	preset: '@wordpress/jest-preset-default',
	transform: {
		'\\.[jt]sx?$': [ 'babel-jest', { presets: [ '@wordpress/babel-preset-default' ] } ],
	},
	rootDir: __dirname,
	testMatch: [ '<rootDir>/tests/js/**/*.test.js' ],
	setupFilesAfterEnv: [
		...( require( '@wordpress/jest-preset-default/jest-preset' ).setupFilesAfterEnv || [] ),
		'<rootDir>/tests/js/setup.js',
	],
};
