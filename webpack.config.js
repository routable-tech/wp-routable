/**
 * Four bundles, each with its *.asset.php (dependencies + version) for wp_register_script:
 * - blocks:  the Checkout block's payment method (React, @woocommerce/blocks-registry).
 * - classic: the [woocommerce_checkout] shortcode checkout.
 * - confirm: the "Confirming your order" page.
 * - admin:   the settings tabs and setup wizard.
 *
 * WooCommerce's extraction plugin maps @woocommerce/* to the wc.* globals and adds their handles to the asset files.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const WooCommerceDependencyExtractionWebpackPlugin = require( '@woocommerce/dependency-extraction-webpack-plugin' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		blocks: path.resolve( __dirname, 'assets/src/blocks/index.js' ),
		classic: path.resolve( __dirname, 'assets/src/classic/index.js' ),
		confirm: path.resolve( __dirname, 'assets/src/confirm/index.js' ),
		admin: path.resolve( __dirname, 'assets/src/admin/index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
	},
	plugins: [
		...defaultConfig.plugins.filter( ( plugin ) => plugin.constructor.name !== 'DependencyExtractionWebpackPlugin' ),
		new WooCommerceDependencyExtractionWebpackPlugin(),
	],
};
