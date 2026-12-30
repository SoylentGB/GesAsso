const path = require('path');
const DependencyExtractionWebpackPlugin = require('@wordpress/dependency-extraction-webpack-plugin');

module.exports = (env, argv) => ({
	mode: argv.mode || 'production',
	entry: {
		admin: path.resolve(__dirname, 'assomanager/assets/src/index.js'),
	},
	output: {
		path: path.resolve(__dirname, 'assomanager/assets/build'),
		filename: '[name].js',
		clean: true,
	},
	devtool: argv.mode === 'development' ? 'source-map' : false,
	module: {
		rules: [
			{
				test: /\.m?jsx?$/,
				exclude: /node_modules/,
				loader: 'babel-loader',
				options: { presets: ['@wordpress/babel-preset-default'] },
			},
		],
	},
	resolve: { extensions: ['.js', '.jsx', '.mjs'] },
	plugins: [new DependencyExtractionWebpackPlugin()],
});
