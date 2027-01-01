import { __, _n, sprintf } from '@wordpress/i18n';
import { isRecord as record } from './records';
import { decodeCitationEntities, citationHtmlToText } from './citationText';
import { formatDate } from './date';

interface Author {
    name: string;
    role?: string;
    author_role?: string;
    entity_type?: string;
    first_name?: string;
    last_name?: string;
    middle_name?: string;
    display_name?: string;
}

type CitationScalar = string | number | null | undefined;
interface CitationInput {
    readonly source: Readonly<Record<string, unknown>>;
    readonly title: CitationScalar;
    readonly authors: readonly Author[];
    readonly slugs: readonly string[];
}

const scalar = (value: unknown): CitationScalar =>
    value === null ||
    value === undefined ||
    typeof value === 'string' ||
    (typeof value === 'number' && Number.isFinite(value))
        ? value
        : undefined;

/** Keep a selected credit list complete; malformed people never become partial citations. */
function readAuthors(value: unknown): Author[] | null {
    if (value === undefined || value === null) return [];
    if (!Array.isArray(value)) return null;
    const rows: readonly unknown[] = value;
    const authors: Author[] = [];
    for (const row of rows) {
        if (!record(row)) return null;
        const author: Author = { name: '' };
        for (const key of [
            'name',
            'role',
            'author_role',
            'entity_type',
            'first_name',
            'last_name',
            'middle_name',
            'display_name',
        ] as const) {
            const field = row[key];
            if (field !== undefined && field !== null && typeof field !== 'string') return null;
            if (typeof field === 'string') author[key] = field;
        }
        if (
            !(author.display_name || author.name).trim() &&
            !(author.first_name?.trim() && author.last_name?.trim())
        )
            return null;
        authors.push(author);
    }
    return authors;
}

/** Only citation fields are admitted; unrelated item fields retain their own readers. */
function readCitationInput(value: unknown): CitationInput | null {
    if (!record(value)) return null;
    const title = scalar(value.title);
    if (value.title !== undefined && title === undefined) return null;
    const preferredAuthors = value.authors_full;
    if (
        preferredAuthors !== undefined &&
        preferredAuthors !== null &&
        !Array.isArray(preferredAuthors)
    )
        return null;
    const authors = readAuthors(
        Array.isArray(preferredAuthors) && preferredAuthors.length
            ? preferredAuthors
            : value.authors,
    );
    if (authors === null) return null;
    const terms = value.terms;
    if (
        terms !== undefined &&
        terms !== null &&
        !record(terms) &&
        !(Array.isArray(terms) && terms.length === 0)
    )
        return null;
    const types = record(terms) ? terms.type : undefined;
    if (types !== undefined && types !== null && !Array.isArray(types)) return null;
    const typeRows: readonly unknown[] = types ?? [];
    const slugs: string[] = [];
    for (const term of typeRows) {
        if (!record(term) || typeof term.slug !== 'string') return null;
        slugs.push(term.slug);
    }
    return { source: value, title, authors, slugs };
}

const extraField = (source: Readonly<Record<string, unknown>>, key: string): CitationScalar =>
    record(source.extra_data) ? scalar(source.extra_data[key]) : undefined;

const escapeHtml = (value: unknown): string =>
    decodeCitationEntities(value).replace(
        /[&<>"']/g,
        (character) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            })[character] as string,
    );

/**
 * Formats a single author name into APA style (Last, F. M.).
 * Falls back to display_name or name if structured data is missing.
 */
const formatOneName = (author: Author, inverted = true): string => {
    const name = decodeCitationEntities(author.display_name || author.name || '').trim();
    if (
        ['organization', 'corporate', 'institution'].includes(author.entity_type || '') ||
        String(author.role || author.author_role || '').toLowerCase() === 'corporate_author' ||
        /(Association|Institute|Council|Society|University|Group)/i.test(name)
    )
        return name;
    let last = decodeCitationEntities(author.last_name || '').trim();
    let given = [author.first_name, author.middle_name].filter(Boolean).join(' ');
    if (!last || !given) {
        if (name.includes(',')) {
            const [family = '', ...givenParts] = name.split(',');
            last = family.trim();
            given = givenParts.join(' ').trim();
        } else {
            const parts = name.split(/\s+/);
            if (parts.length < 2) return name;
            last = parts.pop() || '';
            given = parts.join(' ');
        }
    }
    const initials = decodeCitationEntities(given)
        .split(/\s+/)
        .filter(Boolean)
        .map((part) => part.charAt(0).toUpperCase() + '.')
        .join(' ');
    return inverted ? `${last}, ${initials}` : `${initials} ${last}`;
};

const formatNames = (
    authors: readonly Author[],
    suffix?: string,
    inverted = true,
    commaBeforeAmpersand = false,
): string => {
    if (!authors || authors.length === 0) return '';

    // Process names individually
    const names = authors.map((author) => formatOneName(author, inverted));

    let formatted = '';

    if (names.length === 1) {
        formatted = names[0] || '';
    } else if (names.length === 2) {
        formatted = `${names[0]}${commaBeforeAmpersand ? ',' : ''} & ${names[1]}`;
    } else if (names.length <= 20) {
        const last = names.pop();
        formatted = `${names.join(', ')}, & ${last}`;
    } else {
        // APA 7th: List first 19, ellipsis, then last
        const first19 = names.slice(0, 19).join(', ');
        const last = names[names.length - 1];
        formatted = `${first19}... ${last}`;
    }

    if (suffix) formatted += ` ${suffix}`;
    return escapeHtml(formatted);
};

/** The stored role in its canonical snake_case form. */
const normalizedRole = (person: Author): string =>
    String(person.role || person.author_role || 'author')
        .trim()
        .toLowerCase()
        .replace(/[\s-]+/g, '_');

/**
 * The people an APA reference credits: authors first, then editors, else
 * none. Callers pass every selected credit; a legacy fallback author belongs
 * in the list only where the reference itself would use it.
 */
const resolveCreator = (people: readonly Author[]): { people: Author[]; editors: boolean } => {
    const authors = people.filter((person) =>
        ['author', 'corporate_author'].includes(normalizedRole(person)),
    );
    if (authors.length) return { people: authors, editors: false };
    const editors = people.filter((person) => normalizedRole(person) === 'editor');
    return { people: editors, editors: editors.length > 0 };
};

const endSentence = (text: string) => (text.endsWith('.') ? text : `${text}.`);

/** APA abbreviation for "no date". */
const noDate = (): string =>
    /* translators: APA citation abbreviation for a work with no date. */
    __('n.d.', 'free-library');

/** Extracted year only; an empty string means the source carries no year. */
const getYearValue = (dateStr: CitationScalar): string => {
    if (!dateStr) return '';
    // Extract generic year (YYYY)
    const match = String(dateStr).match(/(\d{4})/);
    return match?.[1] || '';
};

const getYear = (dateStr: CitationScalar): string => getYearValue(dateStr) || noDate();

/** Reader interface locale; the browser's own default applies when the page declares none. */
const interfaceLocale = (): string | undefined => document.documentElement.lang || undefined;

const getDateFull = (dateStr: CitationScalar): string => {
    if (!dateStr) return noDate();
    return escapeHtml(formatDate(String(dateStr), interfaceLocale()));
};

export const generateApaCitation = (value: unknown): string => {
    const input = readCitationInput(value);
    if (!input) return '';
    const item = input.source;
    const authorList = input.authors;
    const people = {
        author: [] as Author[],
        editor: [] as Author[],
        translator: [] as Author[],
        other: [] as Author[],
    };
    const fallbackAuthor = scalar(item.item_author);
    if (!authorList.length && fallbackAuthor) people.author.push({ name: String(fallbackAuthor) });
    for (const person of authorList) {
        const role = String(person.role || person.author_role || 'author')
            .trim()
            .toLowerCase()
            .replace(/[\s-]+/g, '_');
        if (role === 'author' || role === 'corporate_author') people.author.push(person);
        else if (role === 'editor') people.editor.push(person);
        else if (role === 'translator') people.translator.push(person);
        else people.other.push(person);
    }
    const title = escapeHtml(
        input.title ||
            /* translators: APA citation placeholder for a work with no recorded title. */
            __('Untitled', 'free-library'),
    );
    const translatorCredit = people.translator.length
        ? ` ${sprintf(
              /* translators: %s: names of the translators of the cited work; "Trans." is the APA translator abbreviation. */
              __('(%s, Trans.)', 'free-library'),
              formatNames(people.translator, undefined, false),
          )}`
        : '';
    const rawDate = scalar(item.date_display);
    const year = getYear(rawDate);
    const publisher = escapeHtml(scalar(item.publisher));
    const firstAsset: unknown = Array.isArray(item.assets) ? item.assets[0] : undefined;
    const sourceUrl =
        record(firstAsset) && firstAsset.source_type === 'url'
            ? escapeHtml(scalar(item.source_url))
            : '';
    const containerTitle = escapeHtml(scalar(item.container_title));
    const volume = escapeHtml(scalar(item.part_detail_1));
    const issue = escapeHtml(scalar(item.part_detail_2));
    const pages = escapeHtml(scalar(item.extent));
    const slugs = input.slugs;
    const isArticle = slugs.includes('article') || slugs.includes('journal-article');
    const isVideo = slugs.some((slug: string) =>
        ['video', 'event-recording', 'webinar', 'film', 'documentary', 'interview'].includes(slug),
    );

    if (isArticle) {
        let citation = people.author.length
            ? `${endSentence(formatNames(people.author, undefined, true, true))} (${year}). ${title}${translatorCredit}.`
            : `${title}${translatorCredit}. (${year}).`;
        if (containerTitle) {
            citation += ` <em>${containerTitle}</em>`;
            if (volume) citation += `, <em>${volume}</em>`;
            if (issue) citation += `(${issue})`;
            if (pages) citation += `, ${pages}`;
            citation += '.';
        }
        const doi = scalar(item.identifier_2);
        if (doi) citation += ` https://doi.org/${escapeHtml(doi)}`;
        else if (sourceUrl) citation += ` ${sourceUrl}`;
        return citation;
    }
    if (isVideo) {
        const creators = people.other.length ? people.other : people.author;
        let role = '';
        if (people.other.length) {
            if (slugs.some((slug: string) => ['event-recording', 'webinar'].includes(slug))) {
                /* translators: APA citation role label for a recorded talk or webinar. */
                role = __('Speaker', 'free-library');
            } else if (slugs.some((slug: string) => ['film', 'documentary'].includes(slug))) {
                /* translators: APA citation role label for a film. */
                role = __('Director', 'free-library');
            } else {
                /* translators: APA citation role label for a contributor to a recording. */
                role = __('Contributor', 'free-library');
            }
        }
        const date = getDateFull(rawDate);
        /* translators: APA citation media-type label for a video. */
        const videoLabel = __('[Video].', 'free-library');
        let citation = creators.length
            ? `${formatNames(creators, undefined, true, true)}${role ? ` (${role})` : ''}. (${date}). <em>${title}</em> ${videoLabel}`
            : `<em>${title}</em> ${videoLabel} (${date}).`;
        if (publisher) citation += ` ${publisher}.`;
        if (sourceUrl) citation += ` ${sourceUrl}`;
        return citation;
    }
    let creator = '';
    const resolved = resolveCreator([...people.author, ...people.editor]);
    if (resolved.people.length) {
        creator = formatNames(
            resolved.people,
            resolved.editors
                ? /* translators: APA citation abbreviation for the editor or editors of the cited work. */
                  _n('(Ed.)', '(Eds.)', resolved.people.length, 'free-library')
                : undefined,
            true,
            true,
        );
    }
    let citation = creator
        ? `${endSentence(creator)} (${year}). <em>${title}</em>${translatorCredit}.`
        : `<em>${title}</em>${translatorCredit}. (${year}).`;
    if (publisher) citation += ` ${publisher}.`;
    const doi = String(scalar(item.identifier_2) || '');
    if (doi.startsWith('10.') || doi.includes('/'))
        citation += ` https://doi.org/${escapeHtml(doi)}`;
    // Only an explicitly recorded original date is safe to cite as such.
    const originalDate =
        scalar(item.original_publication_date) || extraField(item, 'original_publication_date');
    if (originalDate && getYearValue(String(originalDate)))
        citation += ` ${sprintf(
            /* translators: %s: year of the original publication of a translated work. */
            __('(Original work published %s)', 'free-library'),
            getYear(String(originalDate)),
        )}.`;
    return citation;
};

/** Plain-text boundary shared by reader notes and clipboard output. */
export const generateApaCitationText = (item: unknown): string =>
    citationHtmlToText(generateApaCitation(item));

/** RIS values are plain text, one field per line, not HTML. */
const risText = (value: unknown): string => decodeCitationEntities(value).replace(/[\r\n]+/g, ' ');

const getRisType = (slug: string): string | null => {
    switch (slug) {
        case 'book':
        case 'audiobook':
            return 'BOOK';
        case 'article':
        case 'journal-article':
            return 'JOUR';
        case 'periodical':
        case 'periodical-issue':
        case 'issue':
            return 'JFULL'; // Whole issue
        case 'video':
        case 'event-recording':
        case 'webinar':
        case 'film':
        case 'documentary':
        case 'interview':
            return 'VIDEO';
        case 'audio':
        case 'podcast':
            return 'SOUND';
        case 'thesis':
            return 'THES';
        default:
            return 'GEN'; // Generic
    }
};

/**
 * Generates RIS format string for an item.
 */
export const generateRisContent = (value: unknown): string | null => {
    const input = readCitationInput(value);
    if (!input) return null;
    const item = input.source;
    const slug = input.slugs[0] || '';
    const risType = getRisType(slug);

    // Skip export for structural items like Courses, Sessions or Occurrences
    if (['course', 'session', 'lesson', 'occurrence', 'sub-session'].includes(slug)) return null;

    let ris = '';
    const addField = (tag: string, fieldValue: unknown) => {
        ris += `${tag}  - ${risText(fieldValue)}\n`;
    };
    addField('TY', risType);
    addField('TI', input.title);

    // Authors
    const authors = input.authors;
    if (authors.length > 0) {
        authors.forEach((a) => {
            const name =
                a.display_name ||
                a.name ||
                [a.first_name, a.middle_name, a.last_name].filter(Boolean).join(' ');
            // RIS prefers "Last, First"
            const role = String(a.role || a.author_role || 'author')
                .trim()
                .toLowerCase()
                .replace(/[\s-]+/g, '_');
            const tag =
                role === 'translator'
                    ? 'A4'
                    : role === 'editor'
                      ? 'ED'
                      : role === 'translation_editor'
                        ? 'N1'
                        : 'AU';
            const credit =
                role === 'translation_editor'
                    ? sprintf(
                          /* translators: %s: name of the translation editor recorded in the RIS export. */
                          __('Translation editor: %s', 'free-library'),
                          name,
                      )
                    : name;
            addField(tag, credit);
        });
    } else if (scalar(item.item_author)) {
        addField('AU', scalar(item.item_author));
    }

    // Dates
    const rawDate = scalar(item.date_display);
    const year = getYearValue(rawDate);
    if (year) {
        addField('PY', year);
    }

    // Publisher
    const publisher = scalar(item.publisher);
    if (publisher) {
        addField('PB', publisher);
    }

    // Custom Fields (Extra Data)
    const place = extraField(item, 'place_of_publication');
    if (place) {
        addField('CY', place);
    }
    const edition = extraField(item, 'edition');
    if (edition) {
        addField('ET', edition);
    }

    // Type Specific Mapping
    if (risType === 'JOUR') {
        const container = scalar(item.container_title);
        if (container) addField('JO', container); // Journal Name

        const vol = scalar(item.part_detail_1);
        if (vol) addField('VL', vol);

        const iss = scalar(item.part_detail_2);
        if (iss) addField('IS', iss);

        const pgs = scalar(item.extent);
        if (pgs) {
            const [start = '', end] = String(pgs).split('-');
            addField('SP', start.trim());
            if (end !== undefined) addField('EP', end.trim());
        }
    } else if (risType === 'BOOK') {
        const isbn1 = scalar(item.identifier_1);
        if (isbn1) addField('SN', isbn1);

        const pages = scalar(item.extent);
        if (pages) addField('EP', pages);
    }

    if (risType === 'JOUR' || risType === 'JFULL') {
        const issn = scalar(item.identifier_1);
        if (issn) addField('SN', issn);
    }

    const doi = String(scalar(item.identifier_2) ?? '');
    if (doi && (doi.includes('10.') || doi.includes('/'))) {
        addField('DO', doi);
    }

    const description = scalar(item.description);
    if (description) {
        // Template content stays inert while extracting text from description markup.
        const tmp = document.createElement('template');
        tmp.innerHTML = String(description);
        const desc = tmp.content.textContent || '';
        addField('AB', desc.replace(/\n/g, ' '));
    }

    const url = scalar(item.permalink);
    if (url) addField('UR', url);

    addField('ER', '');
    return ris;
};

/** BibTeX/CSL entry type for the item's first type slug. */
const getCitationEntryType = (slug: string): string => {
    switch (slug) {
        case 'book':
        case 'audiobook':
            return 'book';
        case 'article':
        case 'journal-article':
            return 'article';
        case 'periodical':
        case 'periodical-issue':
        case 'issue':
            return 'periodical';
        case 'video':
        case 'event-recording':
        case 'webinar':
        case 'film':
        case 'documentary':
            return 'video';
        case 'audio':
        case 'podcast':
            return 'audio';
        case 'thesis':
            return 'thesis';
        default:
            return 'misc';
    }
};

/** The stored role in its canonical snake_case form. */
const citationRole = (person: Author): string => normalizedRole(person);

const citationPeople = (authors: readonly Author[], role: string): Author[] =>
    authors.filter((person) => {
        const stored = citationRole(person);
        return role === 'author'
            ? stored === 'author' || stored === 'corporate_author'
            : stored === role;
    });

/** Plain single-line text for a reference-manager field. */
const plainField = (value: unknown): string =>
    decodeCitationEntities(value)
        .replace(/[\r\n]+/g, ' ')
        .trim();

/** BibTeX value: braces are the field delimiters, so they never survive inside. */
const bibtexValue = (value: unknown): string => plainField(value).replace(/[{}]/g, '');

/** "Last, First Middle" for people; a corporate or unstructured credit stays whole. */
const bibtexName = (author: Author): string => {
    const last = String(author.last_name || '').trim();
    const given = [author.first_name, author.middle_name].filter(Boolean).join(' ').trim();
    if (last && given) return `${last}, ${given}`;
    return plainField(author.display_name || author.name || last);
};

/** A citation key from the first credit, the year and the first title word. */
const bibtexKey = (authors: readonly Author[], title: unknown, year: string): string => {
    const first = authors[0] ? bibtexName(authors[0]) : '';
    const credit = (first.split(',')[0] || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    const word =
        String(title ?? '')
            .toLowerCase()
            .split(/\s+/)
            .map((part) => part.replace(/[^a-z0-9]/g, ''))
            .find(Boolean) || '';
    return `${credit || 'item'}${year}${word}`;
};

/** BibTeX export from the same admitted metadata as RIS. */
export const generateBibtexContent = (value: unknown): string | null => {
    const input = readCitationInput(value);
    if (!input) return null;
    const item = input.source;
    const slug = input.slugs[0] || '';
    if (['course', 'session', 'lesson'].includes(slug)) return null;
    const entryType = getCitationEntryType(slug);
    const people = {
        author: citationPeople(input.authors, 'author'),
        editor: citationPeople(input.authors, 'editor'),
        translator: citationPeople(input.authors, 'translator'),
    };
    const fields: Array<[string, string]> = [];
    const add = (key: string, raw: unknown) => {
        const text = bibtexValue(raw);
        if (text) fields.push([key, text]);
    };
    const year = getYearValue(scalar(item.date_display));
    if (people.author.length) add('author', people.author.map(bibtexName).join(' and '));
    else if (scalar(item.item_author)) add('author', scalar(item.item_author));
    if (people.editor.length) add('editor', people.editor.map(bibtexName).join(' and '));
    if (people.translator.length)
        add('translator', people.translator.map(bibtexName).join(' and '));
    add('title', input.title);
    if (year) add('year', year);
    add('publisher', scalar(item.publisher));
    add('address', extraField(item, 'place_of_publication'));
    add('edition', extraField(item, 'edition'));
    const container = scalar(item.container_title);
    if (container) add(entryType === 'article' ? 'journal' : 'booktitle', container);
    add('volume', scalar(item.part_detail_1));
    add('number', scalar(item.part_detail_2));
    add('pages', scalar(item.extent));
    const doi = String(scalar(item.identifier_2) ?? '');
    if (doi && (doi.includes('10.') || doi.includes('/'))) add('doi', doi);
    add('url', scalar(item.permalink));
    add(entryType === 'article' ? 'issn' : 'isbn', scalar(item.identifier_1));
    return `@${entryType}{${bibtexKey(people.author, input.title, year)},\n${fields
        .map(([key, text]) => `  ${key} = {${text}}`)
        .join(',\n')}\n}\n`;
};

/** CSL-JSON item type for the first type slug. */
const getCslType = (slug: string): string => {
    switch (getCitationEntryType(slug)) {
        case 'book':
            return 'book';
        case 'article':
            return 'article-journal';
        case 'periodical':
            return 'periodical';
        case 'video':
            return 'motion_picture';
        case 'audio':
            return 'song';
        case 'thesis':
            return 'thesis';
        default:
            return 'document';
    }
};

/** CSL-JSON export: one item, as Zotero, Mendeley and Pandoc read it. */
export const generateCslJsonContent = (value: unknown): string | null => {
    const input = readCitationInput(value);
    if (!input) return null;
    const item = input.source;
    const slug = input.slugs[0] || '';
    if (['course', 'session', 'lesson'].includes(slug)) return null;
    const names = (role: string) =>
        citationPeople(input.authors, role).map((person) => {
            const family = String(person.last_name || '').trim();
            const given = [person.first_name, person.middle_name].filter(Boolean).join(' ').trim();
            return family && given
                ? { family, given }
                : { literal: plainField(person.display_name || person.name || family) };
        });
    const year = getYearValue(scalar(item.date_display));
    const csl: Record<string, unknown> = {
        id: String(scalar(item.id) ?? bibtexKey(input.authors, input.title, year)),
        type: getCslType(slug),
        title: String(input.title ?? ''),
    };
    const author = names('author');
    if (author.length) csl.author = author;
    else if (scalar(item.item_author)) csl.author = [{ literal: plainField(item.item_author) }];
    const editor = names('editor');
    if (editor.length) csl.editor = editor;
    const translator = names('translator');
    if (translator.length) csl.translator = translator;
    if (year) csl.issued = { 'date-parts': [[Number(year)]] };
    const isArticle = slug === 'article' || slug === 'journal-article';
    const optional: Array<[string, unknown]> = [
        ['publisher', scalar(item.publisher)],
        ['publisher-place', extraField(item, 'place_of_publication')],
        ['container-title', scalar(item.container_title)],
        ['volume', scalar(item.part_detail_1)],
        ['issue', scalar(item.part_detail_2)],
        ['page', scalar(item.extent)],
        ['URL', scalar(item.permalink)],
        [isArticle ? 'ISSN' : 'ISBN', scalar(item.identifier_1)],
    ];
    for (const [key, raw] of optional) {
        const text = plainField(raw);
        if (text) csl[key] = text;
    }
    const doi = String(scalar(item.identifier_2) ?? '');
    if (doi && (doi.includes('10.') || doi.includes('/'))) csl.DOI = doi;
    return `${JSON.stringify(csl, null, 2)}\n`;
};

/** Surname only: structured people become "Last, F." and corporate names stay whole. */
const citationSurname = (author: Author): string => {
    const inverted = formatOneName(author, true);
    if (inverted === formatOneName(author, false)) return inverted;
    const cut = inverted.lastIndexOf(', ');
    return cut > 0 ? inverted.slice(0, cut) : inverted;
};

/** Copied citation: the full reference, the book's address, then a short in-text form with its place. */
export const generateReaderCitationText = (
    item: unknown,
    place: { address: string; page?: number | string; chapter?: string },
): string => {
    const reference = generateApaCitationText(item);
    const input = readCitationInput(item);
    if (!reference || !input) return '';
    const address = place.address.trim();
    const full = address ? `${reference} ${address}` : reference;

    // Same creator reading as the reference: authors, else editors, with the legacy single-author fallback.
    const fallbackAuthor = scalar(input.source.item_author);
    const credited = resolveCreator(
        input.authors.length
            ? input.authors
            : fallbackAuthor
              ? [{ name: String(fallbackAuthor) }]
              : [],
    ).people;
    const surnames = credited.map(citationSurname);
    let who: string;
    if (surnames.length === 1) who = surnames[0] || '';
    else if (surnames.length === 2) who = `${surnames[0]} & ${surnames[1]}`;
    else if (surnames.length > 2) who = `${surnames[0]} et al.`;
    else {
        const words = decodeCitationEntities(input.title).trim().split(/\s+/).filter(Boolean);
        who = words.length ? `"${words.slice(0, 4).join(' ')}${words.length > 4 ? '…' : ''}"` : '';
    }
    if (!who) return full;

    const year = getYear(scalar(input.source.date_display));
    const page = String(place.page ?? '').trim();
    const chapter = (place.chapter ?? '').replace(/\s+/g, ' ').trim();
    let locus = '';
    if (page)
        locus = `, ${sprintf(
            /* translators: %s: page number in an in-text citation, such as "p. 12". */
            __('p. %s', 'free-library'),
            page,
        )}`;
    else if (chapter) locus = `, ${chapter}`;
    const inText = sprintf(
        /* translators: %s: in-text citation in brackets, such as "(Williams, 2020, p. 12)". */
        __('In the text: %s', 'free-library'),
        `(${who}, ${year}${locus})`,
    );
    return `${full}\n\n${inText}`;
};
