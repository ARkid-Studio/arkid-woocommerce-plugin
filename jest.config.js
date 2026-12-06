module.exports = {
	preset: '@wordpress/jest-preset-default',
	rootDir: __dirname,
	transform: {
		'\\.[jt]sx?$': [
			'babel-jest',
			{ presets: ['@wordpress/babel-preset-default'] },
		],
	},
	// Jest's own reporter writes the annotations; it only belongs on Actions.
	reporters: process.env.GITHUB_ACTIONS
		? ['default', 'github-actions']
		: ['default'],
	setupFilesAfterEnv: ['<rootDir>/tests/js/setup-dialog.js'],
	testPathIgnorePatterns: [
		'/node_modules/',
		'<rootDir>/vendor/',
		'<rootDir>/build/',
		'<rootDir>/tests/e2e/',
	],
	collectCoverageFrom: ['src/**/*.js'],
	coverageReporters: ['text-summary', 'lcov'],
};
