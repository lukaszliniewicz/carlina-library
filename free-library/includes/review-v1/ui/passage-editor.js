/**
 * <iarf-passage-editor>, translation review contract v1 (ui/anatomy.md section 4). Server text
 * never goes through innerHTML; DOMParser only decodes text and reads one tag's attributes.
 */

const SAFE_SCHEMES = new Set(['http', 'https', 'mailto']);
const ALLOWED = new Set(
	'strong b em i u s code sup sub mark small abbr q cite kbd span br'.split(' '),
);
// Block-level elements a rebuilt tag still lays out as a block, never inline.
const BLOCK = new Set(
	'address article aside blockquote details dialog div dl dt dd fieldset figcaption figure footer form h1 h2 h3 h4 h5 h6 header hr li main nav ol p pre section table tbody td tfoot th thead tr ul'.split(
		' ',
	),
);
const VOID = new Set(
	'area base br col embed hr img input link meta param source track wbr'.split(' '),
);
// Raw-text elements are one token, as in WP_HTML_Tag_Processor: their content is no gap.
const RAW_TEXT = new Set('script style textarea title iframe noembed noframes xmp'.split(' '));
const UNSPACED =
	'\\p{scx=Hani}\\p{scx=Hira}\\p{scx=Kana}\\p{scx=Thai}\\p{scx=Laoo}\\p{scx=Khmr}\\p{scx=Mymr}';
const WORDS = new RegExp(`\\s+|[${UNSPACED}]\\p{M}*|[^\\s${UNSPACED}]+`, 'gu');
const DIFF_LIMIT = 4_000_000; // table cells; beyond it, all is removed and added
// Inline elements whose words matter: left empty where the English has words, they are lost.
const INLINE = new Set(
	'a abbr b cite code em i kbd mark q s small span strong sub sup u'.split(' '),
);

const DEFAULT_STRINGS = {
	part: '%1$s, part %2$d of %3$d',
	changed: 'Changed',
	mismatch:
		'The formatting of the earlier text did not match the English, so it was put in one place. Check this passage.',
	added: 'added',
	removed: 'removed',
	lineBreaks: 'Keep %d line breaks.', // hosts pass the right plural form
	incomplete: 'A link or formatted part is empty. Fill it in, or it will be lost.',
};

/** @typedef {{ type: 'text' | 'tag', raw: string, name: string, closing: boolean }} Token */
/** @typedef {{ type: 'equal' | 'insert' | 'delete', text: string }} DiffPart */
/** @typedef {Partial<Record<keyof DEFAULT_STRINGS, string>>} EditorStrings */

/**
 * Cuts HTML into tags and text as WP_HTML_Tag_Processor does: a tag starts at `<` and a letter,
 * `/`, `!` or `?` and ends at the next `>` outside a quoted value; a comment ends at `-->`.
 *
 * @param {string} html
 * @returns {Token[]}
 */
export function tokenize(html) {
	const source = String(html ?? '');
	/** @type {Token[]} */
	const tokens = [];
	let textStart = 0;
	for (let at = source.indexOf('<'); at !== -1; at = source.indexOf('<', at + 1)) {
		const end = tagEnd(source, at);
		// A `<` that starts no tag is text. One that starts a tag never finished stops the
		// tokens there, as WP_HTML_Tag_Processor stops at an incomplete token, and keeps
		// this linear: no later `<` scans the same unfinished value again.
		if (end === -1 && /^[A-Za-z/!?]$/.test(source.charAt(at + 1))) break;
		if (end === -1) continue;
		if (at > textStart) tokens.push(token('text', source.slice(textStart, at)));
		tokens.push(token('tag', source.slice(at, end)));
		textStart = end;
		at = end - 1;
	}
	if (textStart < source.length) tokens.push(token('text', source.slice(textStart)));
	return tokens;
}

/**
 * The translation's text in the gaps before, between and after the English's tags. If its own
 * tags differ, all its text goes in the first gap.
 *
 * @param {string} source The English, which fixes the tags.
 * @param {string | null} value
 * @returns {{ gaps: string[], mismatch: boolean }}
 */
export function gapsOf(source, value) {
	const sourceKeys = tokenize(source).filter(isTag).map(tagKey);
	const gaps = new Array(sourceKeys.length + 1).fill('');
	if (!value) return { gaps, mismatch: false };
	const tokens = tokenize(value);
	const keys = tokens.filter(isTag).map(tagKey);
	if (JSON.stringify(keys) !== JSON.stringify(sourceKeys)) {
		gaps[0] = tokens
			.filter((t) => !isTag(t))
			.map((t) => decodeText(t.raw))
			.join('');
		return { gaps, mismatch: true };
	}
	let index = 0;
	for (const t of tokens) {
		if (isTag(t)) index += 1;
		else gaps[index] += decodeText(t.raw);
	}
	return { gaps, mismatch: false };
}

/**
 * The white space with a line break that the English has at each gap's edges. Those line
 * breaks are the English's layout, so the editor keeps them fixed and shows only the text
 * between; a gap that is nothing but such white space is fixed whole.
 *
 * @param {string} source
 * @returns {{ lead: string, trail: string, fixed: boolean }[]}
 */
export function framesOf(source) {
	return gapsOf(source, source).gaps.map((gap) => {
		if (/^[ \t\r\n]*$/.test(gap) && /[\r\n]/.test(gap))
			return { lead: gap, trail: '', fixed: true };
		const lead = /^[ \t\r\n]*/.exec(gap)[0];
		const trail = /[ \t\r\n]*$/.exec(gap)[0];
		return {
			lead: /[\r\n]/.test(lead) ? lead : '',
			trail: /[\r\n]/.test(trail) ? trail : '',
			fixed: false,
		};
	});
}

/**
 * The name of the element each gap sits in directly ('' outside any element).
 *
 * @param {string} source
 * @returns {string[]}
 */
export function containersOf(source) {
	const stack = [''];
	const names = [];
	for (const tag of tokenize(source).filter(isTag)) {
		names.push(stack[stack.length - 1]);
		if (!tag.name || RAW_TEXT.has(tag.name)) continue;
		if (tag.closing) {
			const at = stack.lastIndexOf(tag.name);
			if (at > 0) stack.length = at;
		} else if (!VOID.has(tag.name)) stack.push(tag.name);
	}
	names.push(stack[stack.length - 1]);
	return names;
}

/**
 * A passage's words without its markup, for showing text a person typed that was refused:
 * pasted back as plain text, it never brings tags with it.
 *
 * @param {string} format
 * @param {string | null} value
 * @returns {string}
 */
export function plainText(format, value) {
	if (format !== 'html') return String(value ?? '');
	return tokenize(value)
		.filter((t) => !isTag(t))
		.map((t) => decodeText(t.raw))
		.join('');
}

/**
 * The English's tags with each gap's text escaped between them, as the server rebuilds it.
 *
 * @param {string} source
 * @param {string[]} gaps
 * @returns {string}
 */
export function serialize(source, gaps) {
	const tags = tokenize(source).filter(isTag);
	return tags.reduce(
		(html, tag, i) => html + tag.raw + escapeText(gaps[i + 1]),
		escapeText(gaps[0]),
	);
}

/**
 * Compares words, split on Unicode white space or, in scripts without spaces, by character.
 *
 * @param {string} before
 * @param {string} after
 * @returns {DiffPart[]}
 */
export function diffWords(before, after) {
	/** @type {DiffPart[]} */
	const parts = [];
	const a = String(before ?? '').match(WORDS) ?? [];
	const b = String(after ?? '').match(WORDS) ?? [];
	if ((a.length + 1) * (b.length + 1) > DIFF_LIMIT) {
		addPart(parts, 'delete', a);
		addPart(parts, 'insert', b);
		return parts;
	}
	// Longest common subsequence, read forwards from a table of suffixes.
	const w = b.length + 1;
	const table = new Uint16Array((a.length + 1) * w);
	for (let i = a.length - 1; i >= 0; i -= 1) {
		for (let j = b.length - 1; j >= 0; j -= 1) {
			table[i * w + j] =
				a[i] === b[j]
					? table[(i + 1) * w + j + 1] + 1
					: Math.max(table[(i + 1) * w + j], table[i * w + j + 1]);
		}
	}
	let i = 0;
	let j = 0;
	while (i < a.length && j < b.length) {
		if (a[i] === b[j]) {
			addPart(parts, 'equal', [a[i++]]);
			j += 1;
		} else if (table[(i + 1) * w + j] >= table[i * w + j + 1]) {
			addPart(parts, 'delete', [a[i++]]);
		} else {
			addPart(parts, 'insert', [b[j++]]);
		}
	}
	addPart(parts, 'delete', a.slice(i));
	addPart(parts, 'insert', b.slice(j));
	return parts;
}

/**
 * Keeps `http`, `https`, `mailto`, relative paths and fragments; anything else, or a control
 * character inside, gives null.
 *
 * @param {string | null | undefined} href
 * @returns {string | null}
 */
export function sanitizeHref(href) {
	if (typeof href !== 'string') return null;
	// Browsers ignore tabs and line breaks, and controls and spaces at the ends.
	const cleaned = href.replace(/[\t\n\r]/g, '').replace(/^[\0- ]+|[\0- ]+$/g, '');
	if (/[\0-\x1f\x7f]/.test(cleaned)) return null;
	// A colon before the first `/`, `?` or `#` ends a scheme, whatever comes before it.
	const delimiter = cleaned.search(/[:/?#]/);
	const scheme = cleaned[delimiter] === ':' ? cleaned.slice(0, delimiter).toLowerCase() : null;
	return scheme === null || SAFE_SCHEMES.has(scheme) ? cleaned : null;
}

function token(type, raw) {
	const match = type === 'tag' ? /^<(\/?)([A-Za-z][^\s/>]*)/.exec(raw) : null;
	return { type, raw, name: match?.[2].toLowerCase() ?? '', closing: match?.[1] === '/' };
}

function isTag(t) {
	return t.type === 'tag';
}

// Tags compare as written, except that element names ignore case.
function tagKey(tag) {
	return tag.raw.replace(/^<\/?[A-Za-z][^\s/>]*/, (start) => start.toLowerCase());
}

// The index after a tag starting at `at`, or -1 when none starts there.
function tagEnd(html, at) {
	const next = html.charAt(at + 1);
	const letter = (char) => /^[A-Za-z]$/.test(char);
	if (letter(next)) {
		const end = attributesEnd(html, at + 1);
		const name = end === -1 ? '' : token('tag', html.slice(at, end)).name;
		return RAW_TEXT.has(name) ? rawTextEnd(html, end, name) : end;
	}
	// `</>` and `</` before anything but a letter are not text either.
	if (next === '/' && letter(html.charAt(at + 2))) return attributesEnd(html, at + 2);
	if (html.startsWith('<!--', at)) {
		const close = html.indexOf('-->', at + 2); // from 2, so `<!-->` and `<!--->` are comments
		return close === -1 ? -1 : close + 3;
	}
	if (next !== '/' && next !== '!' && next !== '?') return -1;
	const close = html.indexOf('>', at + 2);
	return close === -1 ? -1 : close + 1;
}

// A quote opens an attribute value only straight after `=` (spaces allowed).
function attributesEnd(html, from) {
	for (let i = from; i < html.length; i += 1) {
		if (html[i] === '>') return i + 1;
		if (html[i] !== '=') continue;
		const quote = /[\t\n\f\r ]*(["'])/y;
		quote.lastIndex = i + 1;
		const match = quote.exec(html);
		if (!match) continue;
		const close = html.indexOf(match[1], quote.lastIndex);
		if (close === -1) return -1;
		i = close;
	}
	return -1;
}

function rawTextEnd(html, from, name) {
	const closer = new RegExp(`</${name}[\\t\\n\\f\\r />]`, 'ig');
	closer.lastIndex = from;
	const match = closer.exec(html);
	const end = match ? attributesEnd(html, match.index + 2) : -1;
	return end === -1 ? html.length : end;
}

function escapeText(text = '') {
	return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

let parser = null;

function parse(html) {
	parser ??= new DOMParser();
	return parser.parseFromString(html, 'text/html');
}

// A textarea holds text, never markup; HTML drops the line break straight after `<textarea>`.
function decodeText(raw) {
	if (!raw.includes('&')) return raw;
	return parse(`<textarea>\n${raw}</textarea>`).querySelector('textarea').textContent;
}

function addPart(parts, type, words) {
	const text = words.join('');
	const last = parts[parts.length - 1];
	if (!text) return;
	if (last?.type === type) last.text += text;
	else parts.push({ type, text });
}

function fill(template, ...values) {
	let next = 0;
	return String(template).replace(/%(?:(\d+)\$)?[sd]/g, (match, position) =>
		String(values[position ? position - 1 : next++] ?? ''),
	);
}

// Hints and screen-reader words are in the page's language, not the passage's.
function asInterface(element) {
	element.lang = document.documentElement.lang;
	element.dir = 'auto';
	return element;
}

function setAttr(element, name, value) {
	if (!value) element.removeAttribute(name);
	else if (element.getAttribute(name) !== value) element.setAttribute(name, value);
}

function gapOf(node) {
	return node instanceof Element ? node.closest('.iarf-review-gap') : null;
}

// The selection that can see into the shadow root `node` is in, if any: the document's selection
// stops at the shadow host there. Chromium has the root's own; elsewhere the document's selection
// reaches inside only through getComposedRanges (see caretIn).
function selectionFor(node) {
	const root = node.getRootNode();
	return typeof root.getSelection === 'function' ? root.getSelection() : document.getSelection();
}

// The collapsed caret's place in `gap`, or null when the caret is not in it.
function caretIn(gap) {
	const selection = selectionFor(gap);
	if (!selection) return null;
	if (selection.isCollapsed && gap.contains(selection.focusNode))
		return [selection.focusNode, selection.focusOffset];
	const root = gap.getRootNode();
	if (!root.host || typeof selection.getComposedRanges !== 'function') return null;
	let ranges = [];
	try {
		ranges = selection.getComposedRanges({ shadowRoots: [root] });
	} catch {
		try {
			ranges = selection.getComposedRanges(root); // Safari 17's form
		} catch {
			return null;
		}
	}
	const range = ranges[0];
	return range?.collapsed && gap.contains(range.endContainer)
		? [range.endContainer, range.endOffset]
		: null;
}

function caretOffset(gap) {
	const caret = caretIn(gap);
	if (!caret) return null;
	const range = document.createRange();
	range.selectNodeContents(gap);
	range.setEnd(...caret);
	return range.toString().length;
}

// Rebuilt with only `lang`, `dir` and, on a link, its clean address. The marks are the
// English's, so they are kept only where the English is shown (the read-only view).
function renderTag(tag, keepMarks) {
	const template = parse(`<template>${tag.raw}</template>`).querySelector('template');
	const parsed = template.content.firstElementChild;
	const element = document.createElement(ALLOWED.has(tag.name) ? tag.name : 'span');
	if (tag.name === 'a') {
		element.className = 'iarf-review-link'; // looks like a link, goes nowhere
		const href = sanitizeHref(parsed?.getAttribute('href'));
		if (href) element.title = href;
	} else if (!ALLOWED.has(tag.name)) {
		element.className = BLOCK.has(tag.name)
			? 'iarf-review-tag iarf-review-block'
			: 'iarf-review-tag';
	}
	if (keepMarks && parsed?.hasAttribute('lang')) element.lang = parsed.getAttribute('lang');
	const dir = keepMarks ? parsed?.getAttribute('dir')?.toLowerCase() : null;
	if (dir === 'ltr' || dir === 'rtl' || dir === 'auto') element.dir = dir;
	return element;
}

// Comments and raw-text elements show nothing.
function applyTag(tag, stack, keepMarks) {
	if (!tag.name || RAW_TEXT.has(tag.name)) return;
	if (tag.closing) {
		const at = stack.map((entry) => entry.name).lastIndexOf(tag.name);
		if (at > 0) stack.length = at;
		return;
	}
	const element = renderTag(tag, keepMarks);
	stack[stack.length - 1].element.append(element);
	if (!VOID.has(tag.name)) stack.push({ name: tag.name, element });
}

let count = 0;

class PassageEditor extends (globalThis.HTMLElement ?? Object) {
	static observedAttributes =
		'format readonly label placeholder line-breaks aria-describedby'.split(' ');

	#id = `iarf-passage-${(count += 1)}`;
	#source = '';
	#value = '';
	#compare = null;
	#strings = DEFAULT_STRINGS;
	#texts = ['']; // the gaps in html, else the one text
	#baseline = [''];
	#mismatch = false;
	#modelStale = true;
	#domStale = true;
	#connected = false;
	#rendering = false;
	#composing = false;
	#notified = '';
	#onEnter = '';
	#active = null; // html: the gap Tab reaches, once one has been used
	#field = null;
	#gaps = [];
	#hint = null; // the mismatch, the line breaks or an empty link
	#observer = null;
	#frames = []; // html: each gap's fixed line breaks
	#hidden = []; // html: the gaps not shown, which hold only the English's line breaks
	#containers = []; // html: the element each gap sits in
	#editable = []; // html: the index in #texts of each gap shown
	#entry = 0; // html: the first gap shown where the English has words
	#pendingFiller = null; // html: the gap whose line-break placeholder the next read drops

	constructor() {
		super();
		// Properties set before the element was defined shadow the accessors.
		for (const name of ['source', 'value', 'compare', 'strings']) {
			if (!Object.hasOwn(this, name)) continue;
			const value = this[name];
			delete this[name];
			this[name] = value;
		}
		const on = (type, handler, capture) => this.addEventListener(type, handler, capture);
		on('input', (event) => this.#onInput(event), true);
		on('change', (event) => event.target !== this && event.stopPropagation(), true);
		on('compositionstart', () => (this.#composing = true));
		on('compositionend', () => this.#onCompositionEnd());
		on('keydown', (event) => this.#onKeydown(event));
		on('beforeinput', (event) => this.#onBeforeInput(event));
		on('paste', (event) => this.#onPaste(event));
		on('focusin', (event) => this.#onFocusIn(event));
		on('focusout', (event) => this.#onFocusOut(event));
	}

	connectedCallback() {
		this.#connected = true;
		if (this.#domStale) this.#render();
		this.#observer ??= new ResizeObserver(() => PassageEditor.#fitSoon(this));
		this.#observer.observe(this);
		document.fonts?.ready.then(() => PassageEditor.#fitSoon(this));
	}

	disconnectedCallback() {
		this.#connected = false;
		this.#composing = false;
		this.#observer?.disconnect();
	}

	attributeChangedCallback(name, previous, next) {
		if (previous === next) return;
		if (name === 'format') this.#modelStale = true;
		if (name === 'format' || name === 'readonly' || this.#readOnly) this.#invalidate();
		else if (!this.#domStale) this.#describe();
	}

	/** @returns {string} */
	get source() {
		return this.#source;
	}

	set source(next) {
		const text = String(next ?? '');
		if (text === this.#source) return;
		this.#source = text;
		this.#active = null; // another English: Tab starts again where it has words
		if (this.#format === 'html') this.#invalidate(true);
	}

	/** @returns {string} */
	get value() {
		this.#ensureModel();
		if (!this.#domStale) this.#readDom();
		return this.#serialise(this.#texts);
	}

	set value(next) {
		const text = String(next ?? '');
		this.#value = text;
		if (!this.#modelStale && text === this.value) {
			// A host echoing what was typed: keep text and caret, move the baseline.
			this.markClean();
			return;
		}
		this.#invalidate(true);
	}

	/** @returns {string | null} */
	get compare() {
		return this.#compare;
	}

	set compare(next) {
		const text = next == null ? null : String(next);
		if (text === this.#compare) return;
		this.#compare = text;
		if (this.#readOnly) this.#invalidate();
	}

	/** @returns {EditorStrings} */
	get strings() {
		return { ...this.#strings };
	}

	/** @param {EditorStrings | null} next */
	set strings(next) {
		const merged = { ...DEFAULT_STRINGS, ...next };
		if (JSON.stringify(merged) === JSON.stringify(this.#strings)) return;
		this.#strings = merged;
		if (this.#readOnly) this.#invalidate();
		else if (!this.#domStale) this.#describe();
	}

	/** @returns {boolean} */
	get dirty() {
		return this.value !== this.#serialise(this.#baseline);
	}

	/** @returns {boolean} */
	get mismatch() {
		this.#ensureModel();
		return this.#mismatch;
	}

	/**
	 * True while a link or formatted part is empty where the English has words in it.
	 *
	 * The read-only view shows the English, and a wholly blank passage has nothing
	 * to lose yet, so neither is incomplete.
	 *
	 * @returns {boolean}
	 */
	get incomplete() {
		if (this.#format !== 'html' || this.#readOnly) return false;
		this.#ensureModel();
		if (this.#mismatch) return false;
		if (!this.#texts.some((text) => /[\p{L}\p{N}]/u.test(text))) return false;
		if (!this.#domStale) this.#readDom();
		const english = gapsOf(this.#source, this.#source).gaps;
		return this.#texts.some(
			(text, i) =>
				INLINE.has(this.#containers[i]) &&
				/[\p{L}\p{N}]/u.test(english[i] ?? '') &&
				!/[\p{L}\p{N}]/u.test(text),
		);
	}

	get #lineBreaks() {
		const expected = Number.parseInt(this.getAttribute('line-breaks') ?? '', 10);
		return Number.isInteger(expected) && expected >= 0 ? expected : null;
	}

	focus(options) {
		(this.#field ?? this.#gaps[this.#active ?? this.#entry])?.focus(options);
	}

	markClean() {
		this.#notified = this.value;
		this.#baseline = [...this.#texts];
	}

	reset() {
		this.#ensureModel();
		this.#texts = [...this.#baseline];
		this.#notified = this.#serialise(this.#texts);
		this.#invalidate();
	}

	get #format() {
		const format = this.getAttribute('format');
		return format === 'text' || format === 'html' ? format : 'plain';
	}

	get #readOnly() {
		return this.hasAttribute('readonly');
	}

	#serialise(texts) {
		if (this.#format !== 'html') return texts[0];
		const framed = texts.map((text, i) => {
			const frame = this.#frames[i];
			if (!frame) return text;
			// A fixed gap is fixed only while its text is white space; text in it is kept.
			if (frame.fixed) return text.trim() ? frame.lead + text : frame.lead;
			return frame.lead + text + frame.trail;
		});
		return serialize(this.#source, framed);
	}

	#ensureModel() {
		if (!this.#modelStale) return;
		const html = this.#format === 'html';
		this.#frames = html ? framesOf(this.#source) : [];
		this.#containers = html ? containersOf(this.#source) : [];
		const { gaps, mismatch } = html
			? gapsOf(this.#source, this.#value)
			: { gaps: [this.#value] };
		if (html && mismatch) {
			// All the text is in the first gap; it goes where Tab first goes (see #buildEditable):
			// the first gap shown where the English has words, else the first gap shown.
			const english = gapsOf(this.#source, this.#source).gaps;
			const shown = (i) => !this.#frames[i]?.fixed;
			let target = english.findIndex((gap, i) => shown(i) && /\S/u.test(gap));
			if (target < 0) target = english.findIndex((gap, i) => shown(i));
			if (target > 0) [gaps[target], gaps[0]] = [gaps[0], ''];
		}
		if (html) {
			// The line breaks at a gap's edges are the English's; the text between is the gap's.
			gaps.forEach((gap, i) => {
				const frame = this.#frames[i];
				if (!frame || mismatch) return;
				if (frame.fixed) gaps[i] = gap.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
				else {
					let text = gap;
					if (frame.lead) text = text.replace(/^[ \t\r\n]*/, '');
					if (frame.trail) text = text.replace(/[ \t\r\n]*$/, '');
					gaps[i] = text;
				}
			});
		}
		this.#texts = gaps;
		// A fixed gap is hidden only while it has nothing but the English's line breaks.
		const hidden = gaps.map((gap, i) => Boolean(this.#frames[i]?.fixed) && !gap.trim());
		// The gap Tab reaches is counted among the gaps shown: when they change, it starts again.
		if (hidden.join() !== this.#hidden.join()) this.#active = null;
		this.#hidden = hidden;
		this.#baseline = [...gaps];
		this.#mismatch = Boolean(mismatch);
		this.#notified = this.#serialise(gaps);
		this.#modelStale = false;
	}

	#readDom() {
		if (this.#field) this.#texts = [this.#field.value];
		else if (this.#gaps.length) {
			const texts = [...this.#texts];
			this.#gaps.forEach((gap, k) => {
				// The input event of an insertion fires before the browser's placeholder is dropped.
				if (gap === this.#pendingFiller) this.#dropLineBreakFiller(gap);
				texts[this.#editable[k]] = gap.textContent;
			});
			this.#texts = texts;
		}
	}

	#invalidate(model = false) {
		if (model) this.#modelStale = true;
		this.#domStale = true;
		if (this.#connected) this.#render();
	}

	// Never during a composition: compositionend catches up.
	#render() {
		if (this.#composing) return;
		this.#ensureModel();
		const hadFocus = this.contains(this.getRootNode().activeElement ?? null);
		this.#rendering = true;
		this.#field = null;
		this.#gaps = [];
		this.#hint = asInterface(document.createElement('p'));
		this.#hint.id = `${this.#id}-hint`;
		this.#hint.className = 'iarf-review-field__hint';
		this.replaceChildren(
			this.#readOnly ? this.#buildReadOnly() : this.#buildEditable(),
			this.#hint,
		);
		this.toggleAttribute('data-mismatch', this.#mismatch);
		this.#domStale = false;
		this.#rendering = false;
		this.#describe();
		PassageEditor.#fitSoon(this);
		if (hadFocus) this.focus();
	}

	#buildEditable() {
		if (this.#format !== 'html') {
			this.#field = document.createElement('textarea');
			this.#field.className = 'iarf-review-field';
			this.#field.rows = 1;
			this.#field.value = this.#texts[0];
			return this.#field;
		}
		this.#editable = [];
		const root = this.#buildRich('iarf-review-field', (parent, i) => {
			// The English's line breaks are not editable text, but they still separate words.
			if (this.#frames[i]?.fixed) parent.append(this.#frames[i].lead);
			if (this.#hidden[i]) return; // nothing but the English's line breaks
			const gap = document.createElement('span');
			gap.className = 'iarf-review-gap';
			try {
				gap.contentEditable = 'plaintext-only'; // every current browser (Firefox since 136)
			} catch {
				gap.contentEditable = 'true'; // older ones: paste and formatting kept plain below
			}
			gap.setAttribute('role', 'textbox');
			gap.textContent = this.#texts[i];
			this.#editable.push(i);
			this.#gaps.push(gap);
			parent.append(gap);
		});
		// Tab first reaches the first gap where the English has words, not an empty one before a <p>.
		const english = gapsOf(this.#source, this.#source).gaps;
		this.#entry = Math.max(
			0,
			this.#editable.findIndex((i) => /\S/u.test(english[i] ?? '')),
		);
		if (this.#active !== null && this.#active >= this.#gaps.length) this.#active = null;
		const active = this.#active ?? this.#entry;
		this.#gaps.forEach((gap, k) => (gap.tabIndex = k === active ? 0 : -1));
		return root;
	}

	#buildReadOnly() {
		const html = this.#format === 'html';
		let before = null;
		if (this.#compare !== null)
			before = html ? gapsOf(this.#source, this.#compare).gaps : [this.#compare];
		return this.#buildRich(
			'iarf-review-text',
			(parent, i) => {
				// The English keeps its line breaks (a browser collapses them to a space).
				if (this.#frames[i]?.fixed) parent.append(this.#frames[i].lead);
				parent.append(...this.#textNodes(before?.[i] ?? null, this.#texts[i]));
			},
			true,
		);
	}

	// The English's elements rebuilt (none outside html), with `addGap` filling each gap.
	#buildRich(kind, addGap, keepMarks = false) {
		const html = this.#format === 'html';
		const root = document.createElement('div');
		root.className = html ? `iarf-review-rich ${kind}` : kind;
		const stack = [{ name: '', element: root }];
		const tags = html ? tokenize(this.#source).filter(isTag) : [];
		tags.forEach((tag, i) => {
			addGap(stack[stack.length - 1].element, i);
			applyTag(tag, stack, keepMarks);
		});
		addGap(stack[stack.length - 1].element, tags.length);
		return root;
	}

	// Plain text, or with `before`, the words inserted and removed against it.
	#textNodes(before, after) {
		if (before === null) return [after];
		return diffWords(before, after).flatMap(({ type, text }) => {
			if (type === 'equal') return [text];
			// Spaces around inserted words are not marked; removed spaces alone are not shown.
			const [, lead, words, trail] = /^(\s*)(.*?)(\s*)$/su.exec(text);
			const insert = type === 'insert';
			if (!words) return insert ? [text] : [];
			const mark = document.createElement(insert ? 'ins' : 'del');
			mark.className = insert ? 'iarf-review-ins' : 'iarf-review-del';
			const word = asInterface(document.createElement('span'));
			word.className = 'iarf-review-sr';
			word.textContent = `${insert ? this.#strings.added : this.#strings.removed} `;
			mark.append(word, insert ? words : text);
			return insert ? [lead, mark, trail].filter(Boolean) : [mark];
		});
	}

	// Names, hints and descriptions, without rebuilding.
	#describe() {
		const label = this.getAttribute('label');
		const editables = this.#field ? [this.#field] : this.#gaps;
		const ids = (this.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
		const several = label && editables.length > 1;
		editables.forEach((editable, i) => {
			setAttr(
				editable,
				'aria-label',
				several ? fill(this.#strings.part, label, i + 1, editables.length) : label,
			);
		});
		for (const gap of this.#gaps) gap.toggleAttribute('data-empty', !gap.textContent);
		const placeholder = this.getAttribute('placeholder');
		if (this.#field) setAttr(this.#field, 'placeholder', placeholder);
		// An untranslated html passage shows the placeholder in the gap Tab first reaches,
		// to the eye (CSS) and to assistive technology (aria-placeholder).
		const blank = this.#gaps.every((gap) => !gap.textContent);
		this.#gaps.forEach((gap, k) => {
			const mark = blank && k === this.#entry ? placeholder : '';
			setAttr(gap, 'data-placeholder', mark);
			setAttr(gap, 'aria-placeholder', mark);
		});
		// The hints show while they apply; they never block typing.
		const expected = this.#lineBreaks;
		const count = this.value.split(/\r\n|\r|\n/).length - 1;
		const hints = [];
		if (this.#mismatch) hints.push(this.#strings.mismatch);
		if (expected !== null && this.#format !== 'plain' && count !== expected)
			hints.push(fill(this.#strings.lineBreaks, expected));
		const incomplete = this.incomplete;
		this.toggleAttribute('data-incomplete', incomplete);
		if (incomplete) hints.push(this.#strings.incomplete);
		const text = hints.join(' ');
		this.#hint.textContent = text;
		this.#hint.hidden = !text;
		if (text) ids.push(this.#hint.id);
		for (const editable of editables) setAttr(editable, 'aria-describedby', ids.join(' '));
	}

	// The textarea grows with its text instead of scrolling: at once as it is typed in, and
	// otherwise in the next frame, all editors together, so making many lays the page out once.
	#fit() {
		PassageEditor.#fitAll([this.#field]);
	}

	static #fitting = new Set();

	static #fitSoon(editor) {
		if (!PassageEditor.#fitting.size)
			requestAnimationFrame(() => {
				const fields = [...PassageEditor.#fitting].map((each) => each.#field);
				PassageEditor.#fitting.clear();
				PassageEditor.#fitAll(fields);
			});
		PassageEditor.#fitting.add(editor);
	}

	static #fitAll(fields) {
		fields = fields.filter((field) => field?.isConnected);
		for (const field of fields) field.style.blockSize = 'auto';
		const sizes = fields.map((f) => f.scrollHeight + f.offsetHeight - f.clientHeight);
		fields.forEach((field, i) => (field.style.blockSize = `${sizes[i]}px`));
	}

	// Inner input events stay inside; the editor sends its own.
	#onInput(event) {
		if (event.target === this) return;
		event.stopPropagation();
		this.#readDom();
		this.#fit();
		// Composed text is not final: input goes out at compositionend.
		if (!event.isComposing && !this.#composing) this.#notify();
	}

	#onCompositionEnd() {
		this.#composing = false;
		if (this.#domStale) {
			this.#readDom();
			this.#render();
		}
		this.#notify();
	}

	// Only on a real change: Firefox sends one more input after compositionend.
	#notify() {
		this.#describe();
		const value = this.value;
		if (value === this.#notified) return;
		this.#notified = value;
		this.dispatchEvent(new Event('input', { bubbles: true }));
	}

	// At a gap's edge, arrows, Backspace and Delete step to the next or previous gap instead of
	// reaching a tag; Home and End go to the first and last gap.
	#onKeydown(event) {
		// Keys of an input method's composition are its own business.
		if (event.isComposing || event.keyCode === 229 || this.#readOnly) return;
		const { key, ctrlKey } = event;
		if (key === 'Enter' && this.#format !== 'text') {
			event.preventDefault();
			// In html with a line-break count, Enter types a line break inside the gap.
			const allowed = this.#format === 'html' && this.#lineBreaks !== null;
			const gap = gapOf(event.target);
			if (allowed && gap && !event.altKey && !event.metaKey && !ctrlKey) {
				this.#pendingFiller = gap;
				document.execCommand('insertText', false, '\n');
				this.#pendingFiller = null;
			}
			return;
		}
		const gap = gapOf(event.target);
		const home = key === 'Home' || key === 'End';
		if (!gap || event.altKey || event.metaKey || event.shiftKey || (ctrlKey && !home)) return;
		const i = this.#gaps.indexOf(gap);
		const caret = caretOffset(gap);
		const rtl = getComputedStyle(gap).direction === 'rtl';
		const forward = key === 'ArrowDown' || key === (rtl ? 'ArrowLeft' : 'ArrowRight');
		const backward = key === 'ArrowUp' || key === (rtl ? 'ArrowRight' : 'ArrowLeft');
		if (key === 'Home') this.#focusGap(0, true);
		else if (key === 'End') this.#focusGap(this.#gaps.length - 1, false);
		else if (caret === gap.textContent.length && (forward || key === 'Delete'))
			this.#focusGap(i + 1, true);
		else if (caret === 0 && (backward || key === 'Backspace')) this.#focusGap(i - 1, false);
		else return;
		event.preventDefault(); // even at the first or last gap: nothing is removed
	}

	#focusGap(i, atStart) {
		const gap = this.#gaps[i];
		if (!gap) return;
		gap.focus();
		const selection = selectionFor(gap);
		selection.selectAllChildren(gap);
		if (atStart) selection.collapseToStart();
		else selection.collapseToEnd();
	}

	#onBeforeInput(event) {
		if (this.#readOnly || event.isComposing) return;
		const type = event.inputType;
		const lineBreak = type === 'insertLineBreak' || type === 'insertParagraph';
		const inGap = (node) => gapOf(event.target)?.contains(node);
		// A change never leaves the gap it starts in, so no tag is ever edited.
		const ranges = event.getTargetRanges();
		const outside = ranges.some(
			(range) => !inGap(range.startContainer) || !inGap(range.endContainer),
		);
		// Where gaps fell back to contenteditable=true, formatting would add elements.
		const formatting = type.startsWith('format');
		if ((lineBreak && this.#format !== 'text') || outside || formatting) event.preventDefault();
	}

	// Plain text only; outside `text`, line breaks become spaces. execCommand keeps the undo
	// history and fires input like typing.
	#onPaste(event) {
		if (this.#readOnly || this.#format === 'text' || !(this.#field || gapOf(event.target)))
			return;
		event.preventDefault();
		const text = event.clipboardData?.getData('text/plain') ?? '';
		const keep = this.#format === 'html' && this.#lineBreaks !== null;
		this.#pendingFiller = gapOf(event.target);
		document.execCommand(
			'insertText',
			false,
			text.replace(/\r\n|[\r\n\u2028\u2029]/g, keep ? '\n' : ' '),
		);
		this.#pendingFiller = null;
	}

	// Chromium leaves a line-break placeholder after a newline at the end of a gap. It is
	// the browser's, not the user's: drop it so the value and the line-break hint count
	// only what was typed. The caret sits just before the placeholder.
	#dropLineBreakFiller(gap) {
		const last = gap.lastChild;
		if (last?.nodeType !== Node.TEXT_NODE || last.data !== '\n') return;
		if (caretOffset(gap) !== gap.textContent.length - 1) return;
		if ((last.previousSibling?.textContent ?? '').endsWith('\n')) last.remove();
	}

	#onFocusIn(event) {
		const gap = gapOf(event.target);
		if (gap) {
			// Roving tabindex: only the last gap used is tabbable, so Tab leaves the passage.
			this.#active = this.#gaps.indexOf(gap);
			for (const each of this.#gaps) each.tabIndex = each === gap ? 0 : -1;
		}
		if (!this.contains(event.relatedTarget)) this.#onEnter = this.value;
	}

	#onFocusOut(event) {
		if (this.#rendering || this.contains(event.relatedTarget)) return;
		if (this.value !== this.#onEnter)
			this.dispatchEvent(new Event('change', { bubbles: true }));
	}
}

if (globalThis.customElements && !customElements.get('iarf-passage-editor')) {
	customElements.define('iarf-passage-editor', PassageEditor);
}
