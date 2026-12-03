/* eslint-disable no-console */
/**
 * Keeps the translations in step with the strings in the code, and holds them to it.
 *
 * `languages/arkid-catalogue-link.pot` is made from the code by `npm run makepot`
 * (after `npm run build`, because the scripts' strings are read from build/). The
 * `.po` file of every language is committed beside it. This script is the rest of
 * the workflow, and needs nothing but Node:
 *
 *     node bin/i18n.js sync                  # bring every .po to the .pot
 *     node bin/i18n.js todo de_DE            # what de_DE still lacks, as JSON
 *     node bin/i18n.js fill de_DE done.json  # write translations into de_DE.po
 *     node bin/i18n.js check                 # the gate CI runs
 *
 * `sync` is `msgmerge` without the fuzzy matching and with the layout WP-CLI
 * writes: strings new to the .pot get an empty translation, strings that left it
 * are dropped, and the comments and references come from the .pot. `check` fails
 * on a string a .po lacks or still holds after the code dropped it, on an empty
 * or fuzzy translation, on a wrong number of plural forms, on a translation
 * that has other placeholders or tags than its source, and on a string that a
 * built script uses and the .po does not cite there (the script's JSON file would
 * leave it out). With `--fresh` it also fails on a `translators:` note that the
 * fresh template lacks and the committed one has. `msgfmt --check` is run by CI
 * as well, as a second opinion on the placeholders.
 *
 * Text that is a statement of law stays English until the person responsible for
 * data protection at ARkid has approved a translation. A string cited only from
 * a file in ENGLISH_ONLY_FILES may stay empty, and WordPress shows the English.
 */

const fs = require('node:fs');
const path = require('node:path');

const ROOT = path.join(__dirname, '..');
const LANGUAGES = path.join(ROOT, 'languages');
const DOMAIN = 'arkid-catalogue-link';
const GENERATOR = 'ARkid bin/i18n.js';
const ENGLISH_ONLY_FILES = ['includes/Admin/PrivacyPolicy.php'];
// `wp i18n make-json` writes the strings of a script into its JSON file by the
// references of the .po file, so a .po that does not cite the script leaves them out.
const SCRIPT = /^build\/.+\.js$/;

const CONTEXT_SEPARATOR = '\u0004';
const UNESCAPES = { '"': '"', '\\': '\\', n: '\n', t: '\t', r: '\r' };
const ESCAPES = {
	'"': '\\"',
	'\\': '\\\\',
	'\n': '\\n',
	'\t': '\\t',
	'\r': '\\r',
};

const unquote = (text) =>
	text
		.trim()
		.slice(1, -1)
		.replace(/\\(["\\ntr])/g, (match, char) => UNESCAPES[char]);

const quote = (text) =>
	`"${text.replace(/["\\\n\t\r]/g, (char) => ESCAPES[char])}"`;

/** A string as the lines of a PO file: one line, or `""` and a line per line of text. */
const quoteLines = (text) => {
	if (!text.includes('\n') || text === '\n') {
		return [quote(text)];
	}
	return ['""', ...text.match(/[^\n]*\n|[^\n]+$/g).map(quote)];
};

/** A keyword and its text, as the lines of a PO file. */
const emit = (keyword, text) => {
	const [first, ...rest] = quoteLines(text);
	return [`${keyword} ${first}`, ...rest];
};

const keyOf = (entry) =>
	entry.ctx === ''
		? entry.msgid
		: entry.ctx + CONTEXT_SEPARATOR + entry.msgid;

const newEntry = () => ({
	comments: [],
	ctx: '',
	msgid: null,
	plural: null,
	msgstr: [],
});

const FIELD = /^(msgctxt|msgid_plural|msgid|msgstr)(?:\[(\d+)\])?\s+(".*")\s*$/;
const ENTRY_FIELD = {
	msgctxt: 'ctx',
	msgid: 'msgid',
	msgid_plural: 'plural',
};

/** Sets, or with `append` continues, the part of an entry a line is about. */
const store = (entry, { keyword, index }, text, append) => {
	if (keyword === 'msgstr') {
		entry.msgstr[index] = (append ? entry.msgstr[index] : '') + text;
	} else {
		const field = ENTRY_FIELD[keyword];
		entry[field] = (append ? entry[field] : '') + text;
	}
};

/**
 * Reads a PO or POT file. The first entry, the one with the empty msgid, is the
 * header; obsolete entries (`#~`) are dropped.
 *
 * @param {string} text The file.
 * @return {{header: {comments: string[], value: string}, entries: Object[]}} The file.
 */
function parsePo(text) {
	const all = [];
	let entry = newEntry();
	let current = null;
	const flush = () => {
		if (entry.msgid !== null) {
			all.push(entry);
		}
		entry = newEntry();
		current = null;
	};

	for (const raw of text.split('\n')) {
		const line = raw.replace(/\r$/, '');
		if (line.trim() === '') {
			flush();
		} else if (line.startsWith('#~')) {
			continue;
		} else if (line.startsWith('#')) {
			if (entry.msgstr.length > 0) {
				flush();
			}
			entry.comments.push(line);
		} else if (line.startsWith('"') && current) {
			store(entry, current, unquote(line), true);
		} else {
			const match = line.match(FIELD);
			if (!match) {
				throw new Error(`Cannot read the line: ${line}`);
			}
			current = { keyword: match[1], index: Number(match[2] ?? 0) };
			store(entry, current, unquote(match[3]), false);
		}
	}
	flush();

	const first = all[0];
	if (!first || first.msgid !== '' || first.ctx !== '') {
		throw new Error('The file has no header entry.');
	}
	return {
		header: { comments: first.comments, value: first.msgstr[0] ?? '' },
		entries: all.slice(1),
	};
}

/**
 * Writes what `parsePo` read. Comment lines come out as they came in.
 *
 * @param {{header: Object, entries: Object[]}} po The file.
 * @return {string} The text of the file.
 */
function formatPo(po) {
	const blocks = [
		[
			...po.header.comments,
			...emit('msgid', ''),
			...emit('msgstr', po.header.value),
		],
	];
	for (const entry of po.entries) {
		const lines = [...entry.comments];
		if (entry.ctx !== '') {
			lines.push(...emit('msgctxt', entry.ctx));
		}
		lines.push(...emit('msgid', entry.msgid));
		if (entry.plural !== null) {
			lines.push(...emit('msgid_plural', entry.plural));
			entry.msgstr.forEach((form, index) =>
				lines.push(...emit(`msgstr[${index}]`, form))
			);
		} else {
			lines.push(...emit('msgstr', entry.msgstr[0] ?? ''));
		}
		blocks.push(lines);
	}
	return `${blocks.map((lines) => lines.join('\n')).join('\n\n')}\n`;
}

const headerField = (po, name) =>
	po.header.value.match(new RegExp(`^${name}:[ \\t]*(.*)$`, 'm'))?.[1];

/** How many forms a language has, from its Plural-Forms header. */
const pluralCount = (po) =>
	Number(
		headerField(po, 'Plural-Forms')?.match(/nplurals\s*=\s*(\d+)/)?.[1] ?? 2
	);

const setHeaderField = (po, name, value) => {
	const pattern = new RegExp(`^${name}:.*$`, 'm');
	po.header.value = pattern.test(po.header.value)
		? po.header.value.replace(pattern, `${name}: ${value}`)
		: `${po.header.value}${name}: ${value}\n`;
};

const revisionDate = (date) =>
	`${date.toISOString().slice(0, 16).replace('T', ' ')}+0000`;

const flagsOf = (entry) =>
	entry.comments
		.filter((line) => line.startsWith('#,'))
		.flatMap((line) => line.slice(2).split(','))
		.map((flag) => flag.trim());

const withFlag = (comments, flag) => {
	const index = comments.findIndex((line) => line.startsWith('#,'));
	if (index === -1) {
		return [...comments, `#, ${flag}`];
	}
	const copy = [...comments];
	copy[index] = `${copy[index]}, ${flag}`;
	return copy;
};

const referencesOf = (entry) =>
	entry.comments
		.filter((line) => line.startsWith('#:'))
		.flatMap((line) => line.slice(2).trim().split(/\s+/))
		.map((reference) => reference.replace(/:\d+$/, ''));

/** A string that may stay in English because the text it belongs to is legal text. */
const isEnglishOnly = (entry) => {
	const files = referencesOf(entry);
	return (
		files.length > 0 &&
		files.every((file) => ENGLISH_ONLY_FILES.includes(file))
	);
};

/**
 * Brings a .po file to the template: the strings, their order, comments and
 * references come from the .pot, the translations from the .po.
 *
 * @param {Object} pot  The template, from `parsePo`.
 * @param {Object} po   The translation, from `parsePo`.
 * @param {Date}   date When the change was made, for the revision date.
 * @return {{po: Object, added: string[], removed: string[]}} The new file and what changed.
 */
function sync(pot, po, date = new Date()) {
	const old = new Map(po.entries.map((entry) => [keyOf(entry), entry]));
	const wanted = new Set(pot.entries.map(keyOf));
	const forms = pluralCount(po);
	const added = [];

	const entries = pot.entries.map((template) => {
		const key = keyOf(template);
		const before = old.get(key);
		if (!before) {
			added.push(key);
		}
		const count = template.plural === null ? 1 : forms;
		const msgstr = Array.from(
			{ length: count },
			(unused, index) => before?.msgstr[index] ?? ''
		);
		const fuzzy = before && flagsOf(before).includes('fuzzy');
		return {
			comments: fuzzy
				? withFlag(template.comments, 'fuzzy')
				: [...template.comments],
			ctx: template.ctx,
			msgid: template.msgid,
			plural: template.plural,
			msgstr,
		};
	});
	const removed = [...old.keys()].filter((key) => !wanted.has(key));

	const result = { header: { ...po.header }, entries };
	setHeaderField(result, 'X-Generator', GENERATOR);
	if (added.length > 0 || removed.length > 0) {
		setHeaderField(result, 'PO-Revision-Date', revisionDate(date));
	}
	return { po: result, added, removed };
}

/**
 * The strings a language still lacks, in the shape `fill` takes back.
 *
 * @param {Object} po The translation.
 * @return {Object} Key to `{ comment, plural, msgstr }`.
 */
function todo(po) {
	const open = {};
	for (const entry of po.entries) {
		if (entry.msgstr.every((form) => form !== '') || isEnglishOnly(entry)) {
			continue;
		}
		open[keyOf(entry)] = {
			comment: entry.comments
				.filter((line) => line.startsWith('#.'))
				.map((line) => line.slice(2).trim())
				.join(' '),
			plural: entry.plural ?? undefined,
			msgstr: entry.plural === null ? '' : entry.msgstr.map(() => ''),
		};
	}
	return open;
}

/** The comment lines of an entry without one of its flags. */
const withoutFlag = (comments, flag) =>
	comments.flatMap((line) => {
		if (!line.startsWith('#,')) {
			return [line];
		}
		const flags = line
			.slice(2)
			.split(',')
			.map((item) => item.trim())
			.filter((item) => item !== flag);
		return flags.length > 0 ? [`#, ${flags.join(', ')}`] : [];
	});

/**
 * Writes translations into a .po file. A string that already has a translation
 * is left as it is unless `overwrite` says otherwise, and a translation that is
 * written is no longer fuzzy.
 *
 * @param {Object}  po        The translation.
 * @param {Object}  answers   Key to a string, an array of the plural forms, or an object with `msgstr`.
 * @param {boolean} overwrite Replace translations that are there.
 * @param {Date}    date      When the change was made, for the revision date.
 * @return {{filled: string[], kept: string[], unknown: string[]}} What happened to each key.
 */
function fill(po, answers, overwrite = false, date = new Date()) {
	const byKey = new Map(po.entries.map((entry) => [keyOf(entry), entry]));
	const result = { filled: [], kept: [], unknown: [] };
	for (const [key, answer] of Object.entries(answers)) {
		const entry = byKey.get(key);
		const msgstr = [answer?.msgstr ?? answer].flat();
		if (!entry || msgstr.length !== entry.msgstr.length) {
			result.unknown.push(key);
		} else if (entry.msgstr.some((form) => form !== '') && !overwrite) {
			result.kept.push(key);
		} else {
			entry.msgstr = msgstr;
			entry.comments = withoutFlag(entry.comments, 'fuzzy');
			result.filled.push(key);
		}
	}
	if (result.filled.length > 0) {
		setHeaderField(po, 'PO-Revision-Date', revisionDate(date));
	}
	return result;
}

const PLACEHOLDER = /%(?:\d+\$)?[-+ 0#]*\d*(?:\.\d+)?[a-zA-Z]/g;
const TAG = /<\/?[a-zA-Z][^>]*>/g;

/** What a translation has to keep from its source: placeholders and tags. */
const skeleton = (text) =>
	[
		...(text.replace(/%%/g, '').match(PLACEHOLDER) ?? []),
		...(text.match(TAG) ?? []),
	]
		.sort()
		.join(' ');

/**
 * Everything wrong with a translation, as lines of text.
 *
 * @param {Object} pot  The template.
 * @param {Object} po   The translation.
 * @param {string} name The file name, for the language header.
 * @return {string[]} The problems, none if the file is fine.
 */
function check(pot, po, name) {
	const problems = [];
	const locale = name.replace(`${DOMAIN}-`, '').replace(/\.po$/, '');
	if (headerField(po, 'Language') !== locale) {
		problems.push(
			`the Language header is "${headerField(po, 'Language')}", not "${locale}"`
		);
	}
	const forms = pluralCount(po);
	const have = new Map(po.entries.map((entry) => [keyOf(entry), entry]));
	const wanted = new Set(pot.entries.map(keyOf));

	for (const template of pot.entries) {
		const entry = have.get(keyOf(template));
		const label = JSON.stringify(template.msgid);
		if (!entry) {
			problems.push(`missing: ${label}`);
			continue;
		}
		if (flagsOf(entry).includes('fuzzy')) {
			problems.push(`fuzzy: ${label}`);
		}
		const expected = template.plural === null ? 1 : forms;
		if (entry.msgstr.length !== expected) {
			problems.push(
				`${entry.msgstr.length} forms, not ${expected}: ${label}`
			);
		}
		if (
			entry.msgstr.some((form) => form === '') &&
			!isEnglishOnly(template)
		) {
			problems.push(`untranslated: ${label}`);
		}
		const cited = new Set(referencesOf(entry));
		referencesOf(template)
			.filter((file) => SCRIPT.test(file) && !cited.has(file))
			.forEach((file) =>
				problems.push(
					`not cited from ${file}, so its JSON file leaves it out: ${label}`
				)
			);
		entry.msgstr.forEach((form, index) => {
			// A language with one form says what the plural says.
			const source =
				template.plural !== null && (index > 0 || forms === 1)
					? template.plural
					: template.msgid;
			if (form !== '' && skeleton(form) !== skeleton(source)) {
				problems.push(
					`placeholders or tags differ from the source: ${label}`
				);
			}
		});
	}
	for (const [key, entry] of have) {
		if (!wanted.has(key)) {
			problems.push(
				`stale, no longer in the code: ${JSON.stringify(entry.msgid)}`
			);
		}
	}
	return problems;
}

/** The strings of `other` that `base` lacks. */
function lacking(base, other) {
	const known = new Set(base.entries.map(keyOf));
	return other.entries
		.filter((entry) => !known.has(keyOf(entry)))
		.map((entry) => entry.msgid);
}

const NOTE = /^#\.\s*translators:/i;

/**
 * The strings of `base` that have a `translators:` note and that `other` has
 * without one. A template made by another version of wp-cli can overlook a note
 * that sits where the older version found it (above the `?` of a ternary, say), and
 * the next `makepot` with that version would drop the note from the committed one.
 */
function lostNotes(base, other) {
	const hasNote = (entry) => entry.comments.some((line) => NOTE.test(line));
	const noted = new Set(other.entries.filter(hasNote).map(keyOf));
	const known = new Set(other.entries.map(keyOf));
	return base.entries
		.filter(
			(entry) =>
				hasNote(entry) &&
				known.has(keyOf(entry)) &&
				!noted.has(keyOf(entry))
		)
		.map((entry) => entry.msgid);
}

const read = (file) => parsePo(fs.readFileSync(file, 'utf8'));

const poFiles = () =>
	fs
		.readdirSync(LANGUAGES)
		.filter((file) => file.startsWith(`${DOMAIN}-`) && file.endsWith('.po'))
		.sort();

const fileOf = (locale) => {
	const file = `${DOMAIN}-${locale}.po`;
	if (!poFiles().includes(file)) {
		throw new Error(`There is no ${file} in languages/.`);
	}
	return file;
};

const option = (args, name) => {
	const index = args.indexOf(name);
	return index === -1 ? undefined : args[index + 1];
};

function main(args) {
	const [command, ...rest] = args;
	const pot = read(path.join(LANGUAGES, `${DOMAIN}.pot`));

	if (command === 'sync') {
		for (const file of rest.length ? rest.map(fileOf) : poFiles()) {
			const target = path.join(LANGUAGES, file);
			const { po, added, removed } = sync(pot, read(target));
			fs.writeFileSync(target, formatPo(po));
			console.log(
				`${file}: ${added.length} added, ${removed.length} removed`
			);
		}
		return 0;
	}

	if (command === 'todo') {
		const po = read(path.join(LANGUAGES, fileOf(rest[0])));
		console.log(JSON.stringify(todo(po), null, '\t'));
		return 0;
	}

	if (command === 'fill') {
		const target = path.join(LANGUAGES, fileOf(rest[0]));
		const po = read(target);
		const answers = JSON.parse(fs.readFileSync(rest[1], 'utf8'));
		const result = fill(po, answers, rest.includes('--overwrite'));
		fs.writeFileSync(target, formatPo(po));
		console.log(
			`${rest[0]}: ${result.filled.length} filled, ${result.kept.length} kept`
		);
		result.unknown.forEach((key) =>
			console.error(
				`not a string of the template, or the wrong number of forms: ${JSON.stringify(key)}`
			)
		);
		return result.unknown.length > 0 ? 1 : 0;
	}

	if (command === 'check') {
		const problems = [];
		const fresh = option(rest, '--fresh');
		if (fresh) {
			// A template made from a fresh build has to be the committed one.
			const other = read(fresh);
			lacking(pot, other).forEach((msgid) =>
				problems.push(
					`the code has a string the .pot lacks, run npm run build and npm run makepot: ${JSON.stringify(msgid)}`
				)
			);
			lacking(other, pot).forEach((msgid) =>
				problems.push(
					`the .pot has a string the code no longer has, run npm run build and npm run makepot: ${JSON.stringify(msgid)}`
				)
			);
			lostNotes(pot, other).forEach((msgid) =>
				problems.push(
					`this wp-cli does not find the translators: comment of a string, move the comment onto the line above its __() call: ${JSON.stringify(msgid)}`
				)
			);
		}
		const source = option(rest, '--source');
		if (source) {
			// The template made from src/ instead of build/ has nothing the build lost.
			lacking(pot, read(source)).forEach((msgid) =>
				problems.push(
					`a string of src/ is not in the build, so not in the .pot: ${JSON.stringify(msgid)}`
				)
			);
		}
		for (const file of poFiles()) {
			check(pot, read(path.join(LANGUAGES, file)), file).forEach(
				(problem) => problems.push(`${file}: ${problem}`)
			);
		}
		if (problems.length > 0) {
			problems.forEach((problem) => console.error(problem));
			console.error(
				'\nSee "Translations" in CONTRIBUTING.md: npm run i18n:sync, then translate what is empty.'
			);
			return 1;
		}
		console.log(
			`${poFiles().length} languages cover all ${pot.entries.length} strings.`
		);
		return 0;
	}

	console.error(
		'Usage: node bin/i18n.js sync [locale...] | todo <locale> | fill <locale> <file.json> [--overwrite] | check [--fresh <pot>] [--source <pot>]'
	);
	return 2;
}

module.exports = {
	parsePo,
	formatPo,
	keyOf,
	sync,
	todo,
	fill,
	check,
	lacking,
	lostNotes,
	isEnglishOnly,
};

if (require.main === module) {
	try {
		process.exitCode = main(process.argv.slice(2));
	} catch (error) {
		console.error(error.message);
		process.exitCode = 1;
	}
}
