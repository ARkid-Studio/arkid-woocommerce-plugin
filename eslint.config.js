// ESLint config — strict.
//
// Builds on @woocommerce/eslint-plugin's recommended config (which already
// extends @wordpress/eslint-plugin's) and tightens a handful of rules that
// catch real bugs.
const woocommerce = require('@woocommerce/eslint-plugin');

// @wordpress/eslint-plugin sets `import/resolver: { typescript }` whenever
// TypeScript is installed, but eslint-import-resolver-typescript is only
// installed nested under that plugin, out of eslint-plugin-import's reach. The
// resolver then fails to load, and every import/* rule reports a resolve error
// instead of checking anything. This is a plain-JS project, so the Node
// resolver is the right one. Flat config merges `settings` deeply, so the
// typescript entry has to come out of the preset itself.
const nodeResolver = { node: { extensions: ['.js', '.jsx', '.json'] } };
const preset = woocommerce.configs.recommended.map((config) =>
	config.settings?.['import/resolver']
		? {
				...config,
				settings: {
					...config.settings,
					'import/resolver': nodeResolver,
				},
			}
		: config
);

// WordPress provides these packages at runtime, and the dependency extraction
// plugin turns the imports into script handles, so none is installed here.
// icons, interface and style-engine are not provided and would be bundled.
const PROVIDED_BY_WORDPRESS = '^@wordpress/(?!(icons|interface|style-engine))';

module.exports = [
	{ ignores: ['build/**', 'vendor/**'] },

	...preset,

	{
		settings: { 'import/internal-regex': PROVIDED_BY_WORDPRESS },
		rules: {
			'import/no-unresolved': [
				'warn',
				{ ignore: [PROVIDED_BY_WORDPRESS], caseSensitive: true },
			],
		},
	},

	{
		// The bin scripts, the config files and the end-to-end tests are CommonJS.
		files: ['**/*.js'],
		rules: { '@typescript-eslint/no-require-imports': 'off' },
	},

	{
		rules: {
			'react/react-in-jsx-scope': 'off',

			// The preset turned this accessibility rule off.
			'jsx-a11y/heading-has-content': 'error',

			// Prettier formats the code (`npm run format`), so ESLint does not report
			// formatting.
			'prettier/prettier': 'off',

			// We are NOT WooCommerce — our text domain is 'arkid-catalogue-link'.
			'@wordpress/i18n-text-domain': [
				'error',
				{ allowedTextDomain: 'arkid-catalogue-link' },
			],

			// Bug-catching rules pushed to error level.
			eqeqeq: ['error', 'always'],
			'no-var': 'error',
			'prefer-const': ['error', { destructuring: 'all' }],
			'no-implicit-coercion': 'error',
			'no-implicit-globals': 'error',
			'no-throw-literal': 'error',
			'no-loss-of-precision': 'error',
			// typescript-eslint's twin of this rule is on in the preset, with its
			// own defaults. Both take the same options.
			'no-unused-expressions': [
				'error',
				{ allowShortCircuit: true, allowTernary: true },
			],
			'@typescript-eslint/no-unused-expressions': [
				'error',
				{ allowShortCircuit: true, allowTernary: true },
			],
			'prefer-template': 'error',
			'no-param-reassign': ['error', { props: false }],
			'no-return-await': 'error',
			'no-unneeded-ternary': 'error',
			'no-shadow': 'error',
			curly: ['error', 'all'],
			'default-case-last': 'error',
			'no-else-return': ['error', { allowElseIf: false }],
		},
	},
];
