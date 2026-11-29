const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const WooCommerceDependencyExtractionWebpackPlugin = require('@woocommerce/dependency-extraction-webpack-plugin');

module.exports = {
	...defaultConfig,
	entry: {
		index: './src/index.js',
		// The dialog that edits a viewer's look. A script of its own, so that the
		// screens that never open it do not carry React's components.
		'admin-look': './src/admin/look/index.js',
		storefront: './src/storefront/boot.js',
		'blocks/embed/index': './src/blocks/embed/index.js',
		'blocks/product-viewer/index': './src/blocks/product-viewer/index.js',
	},
	plugins: [
		...defaultConfig.plugins.filter(
			(plugin) =>
				plugin.constructor.name !== 'DependencyExtractionWebpackPlugin'
		),
		new WooCommerceDependencyExtractionWebpackPlugin(),
	],
};
