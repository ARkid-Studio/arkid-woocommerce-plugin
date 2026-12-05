/**
 * External dependencies
 */
const fs = require('node:fs');
const path = require('node:path');

/**
 * Internal dependencies
 */
const {
	parsePo,
	formatPo,
	keyOf,
	sync,
	todo,
	fill,
	check,
	lacking,
	lostNotes,
} = require('../i18n');

const HEADER = `# Translation of Test in German.
msgid ""
msgstr ""
"Project-Id-Version: Test 1.0.0\\n"
"PO-Revision-Date: 2026-05-02 12:00+0000\\n"
"Language: de_DE\\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\\n"
"X-Generator: something else\\n"
`;

const POT = parsePo(`${HEADER}
#: includes/A.php:10
msgid "Save"
msgstr ""

#. translators: %s: a name
#: includes/A.php:20
#: build/script.js:1
#, php-format
msgid "Hello %s"
msgstr ""

#: includes/B.php:5
#, php-format
msgid "%s item"
msgid_plural "%s items"
msgstr[0] ""
msgstr[1] ""

#: build/block.json
msgctxt "block title"
msgid "Save"
msgstr ""

#: includes/Admin/PrivacyPolicy.php:30
msgid "A sentence of the privacy text"
msgstr ""
`);

const GERMAN = (body) => parsePo(`${HEADER}\n${body}`);

const COMPLETE = GERMAN(`
msgid "Save"
msgstr "Speichern"

#: includes/A.php:20
#: build/script.js:1
#, php-format
msgid "Hello %s"
msgstr "Hallo %s"

#, php-format
msgid "%s item"
msgid_plural "%s items"
msgstr[0] "%s Ding"
msgstr[1] "%s Dinge"

msgctxt "block title"
msgid "Save"
msgstr "Sichern"
`);

describe('parsePo and formatPo', () => {
	it('reads the header, contexts, plurals and escapes, and writes them back as they were', () => {
		const text = `${HEADER}
#. translators: a note
#: includes/A.php:10
msgctxt "a context"
msgid ""
"She said \\"hi\\"\\n"
"and left"
msgid_plural "Back\\\\slash\\ttab"
msgstr[0] "one"
msgstr[1] "two"
`;
		const po = parsePo(text);
		expect(po.header.value).toContain('Language: de_DE\n');
		expect(po.header.comments).toEqual([
			'# Translation of Test in German.',
		]);
		expect(po.entries).toHaveLength(1);
		expect(po.entries[0]).toMatchObject({
			ctx: 'a context',
			msgid: 'She said "hi"\nand left',
			plural: 'Back\\slash\ttab',
			msgstr: ['one', 'two'],
		});
		expect(formatPo(po)).toBe(text);
	});

	it('joins a string that the file wraps over several lines', () => {
		const po = parsePo(
			`msgid ""\nmsgstr ""\n\nmsgid ""\n"One "\n"line"\nmsgstr ""\n"Eine "\n"Zeile"\n`
		);
		expect(po.entries[0].msgid).toBe('One line');
		expect(po.entries[0].msgstr).toEqual(['Eine Zeile']);
	});

	it('drops obsolete entries', () => {
		const po = parsePo(
			`msgid ""\nmsgstr ""\n\n#~ msgid "Old"\n#~ msgstr "Alt"\n`
		);
		expect(po.entries).toEqual([]);
	});

	it('refuses a file without a header', () => {
		expect(() => parsePo('msgid "x"\nmsgstr "y"\n')).toThrow(/header/);
	});

	it('refuses a line it cannot read', () => {
		expect(() => parsePo(`${HEADER}\nmsgid Save\n`)).toThrow(/Cannot read/);
	});
});

describe('sync', () => {
	const DATE = new Date('2026-12-03T10:00:00Z');

	it('adds new strings empty, keeps translations, drops stale strings and follows the template order', () => {
		const old = GERMAN(`
msgid "Gone"
msgstr "Weg"

msgid "Save"
msgstr "Speichern"

msgctxt "block title"
msgid "Save"
msgstr "Sichern"
`);
		const { po, added, removed } = sync(POT, old, DATE);

		expect(removed).toEqual(['Gone']);
		expect(added).toEqual([
			'Hello %s',
			'%s item',
			'A sentence of the privacy text',
		]);
		expect(po.entries.map(keyOf)).toEqual(POT.entries.map(keyOf));
		const byKey = Object.fromEntries(
			po.entries.map((entry) => [keyOf(entry), entry.msgstr])
		);
		expect(byKey.Save).toEqual(['Speichern']);
		expect(byKey['block title\u0004Save']).toEqual(['Sichern']);
		expect(byKey['Hello %s']).toEqual(['']);
	});

	it('takes comments and references from the template and gives a plural the forms of the language', () => {
		const { po } = sync(POT, GERMAN(''), DATE);
		const plural = po.entries.find((entry) => entry.plural !== null);
		expect(plural.msgstr).toEqual(['', '']);
		expect(plural.comments).toEqual([
			'#: includes/B.php:5',
			'#, php-format',
		]);

		const japanese = parsePo(
			HEADER.replace(
				'nplurals=2; plural=(n != 1)',
				'nplurals=1; plural=0'
			)
		);
		expect(
			sync(POT, japanese, DATE).po.entries.find(
				(entry) => entry.plural !== null
			).msgstr
		).toEqual(['']);
	});

	it('keeps a fuzzy mark, so that a sync cannot approve a translation', () => {
		const old = GERMAN(`
#, fuzzy
msgid "Save"
msgstr "Speicher"

#, php-format, fuzzy
msgid "Hello %s"
msgstr "Hallo %s"
`);
		const { po } = sync(POT, old, DATE);
		expect(po.entries[0].comments).toEqual([
			'#: includes/A.php:10',
			'#, fuzzy',
		]);
		expect(po.entries[1].comments).toContain('#, php-format, fuzzy');
	});

	it('sets the generator, and the revision date only when strings came or went', () => {
		const unchanged = sync(POT, COMPLETE, DATE);
		expect(unchanged.added).toEqual(['A sentence of the privacy text']);

		const same = sync(
			POT,
			unchanged.po,
			new Date('2027-01-01T00:00:00Z')
		).po;
		expect(same.header.value).toContain('X-Generator: ARkid bin/i18n.js\n');
		expect(same.header.value).toContain(
			'PO-Revision-Date: 2026-12-03 10:00+0000\n'
		);
	});
});

describe('check', () => {
	const NAME = 'arkid-catalogue-link-de_DE.po';
	const withEnglishLeft = (po) => {
		const copy = parsePo(formatPo(po));
		copy.entries.push({
			...POT.entries[4],
			msgstr: [''],
		});
		return copy;
	};

	it('accepts a complete translation, and an empty one of a legal text', () => {
		expect(check(POT, withEnglishLeft(COMPLETE), NAME)).toEqual([]);
	});

	it('names a string the file lacks and one the code dropped', () => {
		const po = parsePo(
			formatPo(withEnglishLeft(COMPLETE)).replace(
				'msgid "Save"\nmsgstr "Speichern"',
				'msgid "Cancel"\nmsgstr "Abbrechen"'
			)
		);
		expect(check(POT, po, NAME)).toEqual([
			'missing: "Save"',
			'stale, no longer in the code: "Cancel"',
		]);
	});

	it('names an empty translation, an empty plural form and a fuzzy one', () => {
		const text = formatPo(withEnglishLeft(COMPLETE))
			.replace('msgstr "Speichern"', 'msgstr ""')
			.replace('msgstr[1] "%s Dinge"', 'msgstr[1] ""')
			.replace(
				'#, php-format\nmsgid "Hello %s"',
				'#, php-format, fuzzy\nmsgid "Hello %s"'
			);
		expect(check(POT, parsePo(text), NAME)).toEqual([
			'untranslated: "Save"',
			'fuzzy: "Hello %s"',
			'untranslated: "%s item"',
		]);
	});

	it('names a plural with the wrong number of forms', () => {
		const text = formatPo(withEnglishLeft(COMPLETE)).replace(
			'msgstr[1] "%s Dinge"\n',
			''
		);
		expect(check(POT, parsePo(text), NAME)).toEqual([
			'1 forms, not 2: "%s item"',
		]);
	});

	it('names a translation that loses or changes a placeholder or a tag', () => {
		const text = formatPo(withEnglishLeft(COMPLETE))
			.replace('"Hallo %s"', '"Hallo"')
			.replace('"%s Ding"', '"%d Ding"')
			.replace('"Sichern"', '"<b>Sichern</b>"');
		expect(check(POT, parsePo(text), NAME)).toEqual([
			'placeholders or tags differ from the source: "Hello %s"',
			'placeholders or tags differ from the source: "%s item"',
			'placeholders or tags differ from the source: "Save"',
		]);
	});

	it('compares a language with one form to the plural of the source', () => {
		const japanese = HEADER.replace(
			'nplurals=2; plural=(n != 1)',
			'nplurals=1; plural=0'
		).replace('de_DE', 'ja');
		const body = `
msgid "Save"
msgstr "保存"

#: build/script.js:1
#, php-format
msgid "Hello %s"
msgstr "こんにちは %s"

#, php-format
msgid "%s item"
msgid_plural "%s items"
msgstr[0] "%s 件"

msgctxt "block title"
msgid "Save"
msgstr "保存"

msgid "A sentence of the privacy text"
msgstr "文"
`;
		expect(
			check(
				POT,
				parsePo(`${japanese}\n${body}`),
				'arkid-catalogue-link-ja.po'
			)
		).toEqual([]);
	});

	it('names a string that a built script uses and the file does not cite there', () => {
		// The file names of the JSON files of a script come from these references.
		const text = formatPo(withEnglishLeft(COMPLETE)).replace(
			'#: build/script.js:1\n',
			'#: build/other.js:1\n'
		);
		expect(check(POT, parsePo(text), NAME)).toEqual([
			'not cited from build/script.js, so its JSON file leaves it out: "Hello %s"',
		]);
	});

	it('does not ask for a reference to a file that is not a built script', () => {
		// "Save" is cited from build/block.json in the template, and the .po need not.
		expect(check(POT, withEnglishLeft(COMPLETE), NAME)).toEqual([]);
	});

	it('names a Language header that is not the one of the file name', () => {
		expect(
			check(
				POT,
				withEnglishLeft(COMPLETE),
				'arkid-catalogue-link-es_ES.po'
			)
		).toEqual(['the Language header is "de_DE", not "es_ES"']);
	});
});

describe('todo and fill', () => {
	it('lists what is empty, with the note for the translator, and takes the answers back', () => {
		const { po } = sync(POT, GERMAN(''), new Date());
		const open = todo(po);

		expect(Object.keys(open)).toEqual([
			'Save',
			'Hello %s',
			'%s item',
			'block title\u0004Save',
		]);
		expect(open['Hello %s'].comment).toBe('translators: %s: a name');
		expect(open['%s item']).toEqual({
			comment: '',
			plural: '%s items',
			msgstr: ['', ''],
		});

		const result = fill(po, {
			Save: 'Speichern',
			'Hello %s': { msgstr: 'Hallo %s' },
			'%s item': ['%s Ding', '%s Dinge'],
			'block title\u0004Save': 'Sichern',
		});
		expect(result.filled).toHaveLength(4);
		expect(todo(po)).toEqual({});
		expect(check(POT, po, 'arkid-catalogue-link-de_DE.po')).toEqual([]);
	});

	it('keeps a translation that is there unless told to overwrite it', () => {
		const po = parsePo(formatPo(COMPLETE));
		expect(fill(po, { Save: 'Neu' }).kept).toEqual(['Save']);
		expect(po.entries[0].msgstr).toEqual(['Speichern']);
		expect(fill(po, { Save: 'Neu' }, true).filled).toEqual(['Save']);
		expect(po.entries[0].msgstr).toEqual(['Neu']);
	});

	it('refuses a key that is not a string, and a plural with the wrong number of forms', () => {
		const po = parsePo(formatPo(COMPLETE));
		const result = fill(po, { Nope: 'x', '%s item': 'only one' }, true);
		expect(result.unknown).toEqual(['Nope', '%s item']);
		expect(result.filled).toEqual([]);
	});

	it('clears the fuzzy mark of a string it writes', () => {
		const po = GERMAN(`
#, php-format, fuzzy
msgid "Hello %s"
msgstr "Hallo %s"

#, fuzzy
msgid "Save"
msgstr ""
`);
		fill(po, { 'Hello %s': 'Hallo %s', Save: 'Speichern' }, true);
		expect(po.entries[0].comments).toEqual(['#, php-format']);
		expect(po.entries[1].comments).toEqual([]);
	});
});

describe('lacking', () => {
	it('lists the strings of the second file that the first one does not have', () => {
		expect(lacking(GERMAN(''), POT)).toHaveLength(5);
		expect(lacking(POT, COMPLETE)).toEqual([]);
	});
});

describe('lostNotes', () => {
	const WITHOUT_NOTE = parsePo(`${HEADER}
#: includes/A.php:20
#, php-format
msgid "Hello %s"
msgstr ""
`);

	it('names a string whose translators: note the other template lost', () => {
		expect(lostNotes(POT, WITHOUT_NOTE)).toEqual(['Hello %s']);
	});

	it('is silent when the note is there, or the other way round', () => {
		expect(lostNotes(POT, POT)).toEqual([]);
		expect(lostNotes(WITHOUT_NOTE, POT)).toEqual([]);
	});

	it('leaves a string the other template lacks to lacking()', () => {
		expect(lostNotes(POT, GERMAN(''))).toEqual([]);
	});

	it('takes only a translators: note, not a flag or another extracted comment', () => {
		const other = parsePo(`${HEADER}
#. translators: %s: a name
#, php-format
msgid "Hello %s"
msgstr ""
`);
		const base = parsePo(`${HEADER}
#. Plugin Name of the plugin
#, php-format
msgid "Hello %s"
msgstr ""
`);
		expect(lostNotes(base, other)).toEqual([]);
	});
});

describe('the committed translations', () => {
	const languages = path.join(__dirname, '..', '..', 'languages');
	const pot = parsePo(
		fs.readFileSync(
			path.join(languages, 'arkid-catalogue-link.pot'),
			'utf8'
		)
	);
	const files = fs
		.readdirSync(languages)
		.filter((file) => file.endsWith('.po'))
		.sort();

	it('ships the eight languages', () => {
		expect(
			files.map((file) => file.replace(/^.*link-|\.po$/g, ''))
		).toEqual([
			'de_DE',
			'es_ES',
			'it_IT',
			'ja',
			'ko_KR',
			'nl_NL',
			'zh_CN',
			'zh_HK',
		]);
	});

	it.each(files)(
		'%s has every string of the template, translated, and nothing else',
		(file) => {
			const po = parsePo(
				fs.readFileSync(path.join(languages, file), 'utf8')
			);
			expect(check(pot, po, file)).toEqual([]);
		}
	);
});
