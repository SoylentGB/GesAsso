import wordpress from '@wordpress/eslint-plugin';

export default [
	{
		ignores: [
			'**/vendor/**',
			'**/node_modules/**',
			'**/assets/build/**',
			'**/.cache/**',
			'.github/**',
		],
	},
	...wordpress.configs.recommended,
	{
		files: ['**/*.{js,jsx,mjs,cjs}'],
		rules: {
			'@wordpress/i18n-text-domain': [
				'error',
				{ allowedTextDomain: 'assomanager' },
			],
		},
	},
];
