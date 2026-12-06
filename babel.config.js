module.exports = function( api ) {
	api.cache( true );

	return {
		presets: [ [ '@babel/preset-env', { targets: '> 0.5%, last 2 versions, not dead' } ] ],
		plugins: [ [ '@babel/plugin-transform-react-jsx', { pragma: 'wp.element.createElement', pragmaFrag: 'wp.element.Fragment' } ] ],
		sourceType: 'unambiguous',
		env: {
			production: {
				plugins: [
					[
						'@wordpress/babel-plugin-makepot',
						{
							output: 'i18n/devdiggers-subscriptions-for-woocommerce.po',
						},
					],
				],
			},
		},
	};
};
