/**
 * The template of the translations, held to the strings the scripts translate.
 *
 * `npm run makepot` reads the built scripts, so a string that is added to
 * `src/` is in no template until `npm run build` and `npm run makepot` have run, and
 * only the Translations job of CI notices that. This reads `src/` itself, so that
 * `npm run test:js` (and with it `npm run check`) fails until the committed template
 * has the string. The PHP side has the same test, `TranslationTemplateTest`.
 */

/**
 * External dependencies
 */
const fs = require('node:fs');
const path = require('node:path');

/**
 * Internal dependencies
 */
const { parsePo } = require('../i18n');

const ROOT = path.join(__dirname, '..', '..');

const sourceFiles = (dir) =>
	fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const file = path.join(dir, entry.name);
		if (entry.isDirectory()) {
			return entry.name === 'test' ? [] : sourceFiles(file);
		}
		return entry.name.endsWith('.js') ? [file] : [];
	});

const UNESCAPES = { n: '\n', t: '\t', r: '\r' };
const unescape = (text) =>
	text.replace(/\\(?:u([0-9a-fA-F]{4})|(.))/gs, (match, hex, char) =>
		hex ? String.fromCharCode(parseInt(hex, 16)) : (UNESCAPES[char] ?? char)
	);

// A string of the code as one literal: 'single' or "double" quoted.
const LITERAL = String.raw`(?:'((?:\\.|[^'\\])*)'|"((?:\\.|[^"\\])*)")`;
// `__( 'text'`, `_x( 'text'` and `_n( 'one', 'many'`: the arguments that are text.
const CALL = new RegExp(
	String.raw`(?<![\w.$])(__|_x|_n|_nx)\(\s*${LITERAL}(?:\s*,\s*${LITERAL})?`,
	'g'
);

/** The strings that the scripts of `src/` translate, each with a file that has it. */
function stringsOfTheScripts(dir) {
	const found = new Map();
	for (const file of sourceFiles(dir)) {
		const code = fs.readFileSync(file, 'utf8');
		for (const match of code.matchAll(CALL)) {
			const [, name, single, double, pluralSingle, pluralDouble] = match;
			const relative = path.relative(ROOT, file);
			found.set(unescape(single ?? double), relative);
			if (name === '_n' || name === '_nx') {
				found.set(unescape(pluralSingle ?? pluralDouble), relative);
			}
		}
	}
	return found;
}

/** The strings of the block.json files of the blocks, with their contexts. */
function stringsOfTheBlocks(dir) {
	const found = new Map();
	for (const block of fs.readdirSync(dir)) {
		const file = path.join(dir, block, 'block.json');
		if (!fs.existsSync(file)) {
			continue;
		}
		const json = JSON.parse(fs.readFileSync(file, 'utf8'));
		const relative = path.relative(ROOT, file);
		const add = (context, text) =>
			typeof text === 'string' &&
			found.set(`${context}\u0004${text}`, relative);
		add('block title', json.title);
		add('block description', json.description);
		(json.keywords ?? []).forEach((word) => add('block keyword', word));
	}
	return found;
}

describe('the template and the scripts', () => {
	const pot = parsePo(
		fs.readFileSync(
			path.join(ROOT, 'languages', 'arkid-catalogue-link.pot'),
			'utf8'
		)
	);
	const inTemplate = new Set(
		pot.entries.flatMap((entry) => {
			const key = (text) =>
				entry.ctx === '' ? text : `${entry.ctx}\u0004${text}`;
			return [
				key(entry.msgid),
				...(entry.plural ? [key(entry.plural)] : []),
			];
		})
	);
	const missing = (strings) =>
		[...strings]
			.filter(([text]) => !inTemplate.has(text))
			.map(([text, file]) => `${file}: ${JSON.stringify(text)}`);
	const HELP =
		'These strings are translated in src/ and are not in languages/arkid-catalogue-link.pot, so no language can translate them. Run npm run build, npm run makepot and npm run i18n:sync, and translate them.';

	it('has every string that a script of src/ translates', () => {
		const strings = stringsOfTheScripts(path.join(ROOT, 'src'));
		// If the scan finds next to nothing, it is broken and would never fail.
		expect(strings.size).toBeGreaterThan(80);
		expect({ HELP, missing: missing(strings) }).toEqual({
			HELP,
			missing: [],
		});
	});

	it('has the title, description and keywords of every block', () => {
		const strings = stringsOfTheBlocks(path.join(ROOT, 'src', 'blocks'));
		expect(strings.size).toBeGreaterThan(4);
		expect({ HELP, missing: missing(strings) }).toEqual({
			HELP,
			missing: [],
		});
	});

	it('reads the calls of a script as the extractor does', () => {
		const dir = fs.mkdtempSync(
			path.join(require('node:os').tmpdir(), 'i18n-')
		);
		fs.writeFileSync(
			path.join(dir, 'a.js'),
			[
				"__( 'One', 'arkid-catalogue-link' );",
				'__(\n\t"Two \\"quoted\\" and \\u2019",\n\t\'arkid-catalogue-link\'\n);',
				"_n( '%d item', '%d items', n, 'arkid-catalogue-link' );",
				"_x( 'Save', 'a context', 'arkid-catalogue-link' );",
				"object.__( 'Not it' ); other__( 'Nor this' );",
			].join('\n')
		);
		fs.mkdirSync(path.join(dir, 'test'));
		fs.writeFileSync(
			path.join(dir, 'test', 'b.js'),
			"__( 'Only in a test', 'arkid-catalogue-link' );"
		);

		expect([...stringsOfTheScripts(dir).keys()].sort()).toEqual(
			[
				'%d item',
				'%d items',
				'One',
				'Save',
				'Two "quoted" and \u2019',
			].sort()
		);
		fs.rmSync(dir, { recursive: true });
	});
});
