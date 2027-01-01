/** What the review list says about a work that a scan proposes. */
import type { ReactNode } from 'react';
import { __, _n, sprintf, _x } from '@wordpress/i18n';
import { getItemLanguageLabel } from '../../item-view/languagePresentation';
import { lengthLabel } from '../../listen/listeningTime';
import type {
    Checked,
    Decision,
    Draft,
    ItemRef,
    Match,
    Proposal,
    ProposalFile,
} from './proposalsClient';
import type { ReviewFilter } from './reviewPlace';
import { count, inLocale, size } from './sourceWords';

export const filterLabel = (filter: ReviewFilter): string =>
    ({
        to_review: __('To review', 'free-library'),
        other_format: __('In another format', 'free-library'),
        in_library: __('Perhaps in the Library', 'free-library'),
        copies: __('Copies', 'free-library'),
        check: __('Worth a look', 'free-library'),
        by_agent: __('Findings of an agent', 'free-library'),
        skipped: __('Skipped', 'free-library'),
        drafts: __('Drafts', 'free-library'),
        added: __('Added', 'free-library'),
    })[filter];

export const listNames = (names: string[]): string =>
    inLocale((tag) =>
        new Intl.ListFormat(tag, { style: 'long', type: 'conjunction' }).format(names),
    );

/** "EPUB 1.2 MB", or the files of a recording as one: "45 MP3 files (12 h 5 min)". */
export function filesLabels(files: ProposalFile[]): string[] {
    const recordings = new Map<string, ProposalFile[]>();
    const labels: string[] = [];
    for (const file of files)
        if (file.seconds)
            recordings.set(file.format, [...(recordings.get(file.format) ?? []), file]);
        // Those left out are named apart, unless there is nothing else.
        else if (!isLeftOut(file) || files.every(isLeftOut))
            labels.push(`${file.format.toUpperCase()} ${size(file.size_bytes)}`);
    recordings.forEach((parts, format) => {
        const name = format.toUpperCase();
        labels.push(
            `${
                parts.length > 1
                    ? sprintf(
                          /* translators: 1: number of files, 2: file format such as MP3. */
                          _n(
                              '%1$s %2$s file',
                              '%1$s %2$s files',
                              parts.length,
                              'free-library',
                          ),
                          count(parts.length),
                          name,
                      )
                    : `${name} ${size(parts[0]?.size_bytes ?? 0)}`
            } (${lengthLabel(parts.reduce((sum, part) => sum + (part.seconds ?? 0), 0))})`,
        );
    });
    return labels;
}

const AUDIO = ['mp3', 'm4a', 'm4b', 'ogg', 'opus'];
/** An audio file whose length nobody could tell has no place among the others. */
const isLeftOut = ({ format, seconds }: ProposalFile): boolean =>
    AUDIO.includes(format) && !seconds;

/** So many names fit into a sentence. */
const NAMES = 3;

type Credit = Pick<Proposal, 'authors' | 'contributors' | 'published' | 'language'>;

/** What the people besides the authors did: the editors, the translators, and whoever else is named. */
function contributions(contributors: Credit['contributors']): string[] {
    const named = (has: (role: string) => boolean) =>
        contributors.filter((person) => has(person.role)).map((person) => person.name);
    const editors = named((role) => role === 'editor');
    const translators = named((role) => role === 'translator');
    const narrators = named((role) => role === 'narrator');
    const others = named((role) => !['editor', 'translator', 'narrator'].includes(role));
    const parts: string[] = [];
    if (editors.length)
        /* translators: %s: names of one or more editors. */
        parts.push(sprintf(__('Edited by %s', 'free-library'), listNames(editors)));
    if (translators.length)
        /* translators: %s: names of one or more translators. */
        parts.push(sprintf(__('Translated by %s', 'free-library'), listNames(translators)));
    if (narrators.length)
        /* translators: %s: names of one or more people who read an audiobook aloud. */
        parts.push(sprintf(__('Read by %s', 'free-library'), listNames(narrators)));
    if (others.length)
        /* translators: %s: names of one or more people who worked on a book. */
        parts.push(sprintf(__('With %s', 'free-library'), listNames(others)));
    return parts;
}

/** The authors, or else the editors, the translators or whoever is named. */
const people = ({ authors, contributors }: Credit): string =>
    authors.length ? listNames(authors) : (contributions(contributors)[0] ?? '');

/** The people whom the credit line leaves out. */
export const otherCredits = ({
    authors,
    contributors,
}: Pick<Credit, 'authors' | 'contributors'>): string[] =>
    contributions(contributors).slice(authors.length ? 0 : 1);

/** Who, when and in which language, as far as it is known. */
export function creditLine(row: Credit): string {
    return [
        people(row),
        // The year says enough here; a date that does not begin with one is shown as it was typed.
        row.published?.replace(/^(\d{4})-.*/, '$1') ?? '',
        row.language ? getItemLanguageLabel(row.language) : '',
    ]
        .filter(Boolean)
        .join(', ');
}

export function ItemLink({ item }: { item: ItemRef }) {
    if ('hidden' in item) return <>{__('an item you may not open', 'free-library')}</>;
    return (
        <a href={item.url} target="_blank" rel="noreferrer" className="font-bold fl-text-link">
            {item.title}
            <span className="sr-only"> {__('(opens in a new tab)', 'free-library')}</span>
        </a>
    );
}

/** What a detail is called in the middle of a sentence. */
export function detailName(field: string): string {
    switch (field) {
        case 'title':
            return _x('title', 'detail of a book, inside a sentence', 'free-library');
        case 'authors':
            return _x('authors', 'detail of a book, inside a sentence', 'free-library');
        case 'published':
            return _x('year', 'detail of a book, inside a sentence', 'free-library');
        case 'language':
            return _x('language', 'detail of a book, inside a sentence', 'free-library');
        case 'publisher':
            return _x('publisher', 'detail of a book, inside a sentence', 'free-library');
        case 'contributors':
            return _x('editors and others', 'detail of a book, inside a sentence', 'free-library');
        case 'description':
            return _x('description', 'detail of a book, inside a sentence', 'free-library');
        case 'isbn':
            return _x('ISBN', 'detail of a book, inside a sentence', 'free-library');
        case 'doi':
            return _x('DOI', 'detail of a book, inside a sentence', 'free-library');
        case 'series':
            return _x('series', 'detail of a book, inside a sentence', 'free-library');
        case 'series_index':
            return _x(
                'number in the series',
                'detail of a book, inside a sentence',
                'free-library',
            );
        case 'tags':
            return _x('tags', 'detail of a book, inside a sentence', 'free-library');
        case 'edition':
            return _x('edition', 'detail of a book, inside a sentence', 'free-library');
        case 'place':
            return _x(
                'place of publication',
                'detail of a book, inside a sentence',
                'free-library',
            );
        case 'volume':
            return _x('volume', 'detail of a book, inside a sentence', 'free-library');
        case 'issue':
            return _x('issue', 'detail of a book, inside a sentence', 'free-library');
        case 'pages':
            return _x('pages', 'detail of a book, inside a sentence', 'free-library');
        case 'container':
            return _x(
                'journal or larger work',
                'detail of a book, inside a sentence',
                'free-library',
            );
        case 'item_type':
            return _x('kind of item', 'detail of a book, inside a sentence', 'free-library');
        default:
            return field;
    }
}

const matchLead = (match: Match): string =>
    ({
        isbn: __('Perhaps in the Library, same ISBN:', 'free-library'),
        doi: __('Perhaps in the Library, same DOI:', 'free-library'),
        title_author: __('Perhaps in the Library, same title and author:', 'free-library'),
        title: __('Something in the Library has this title:', 'free-library'),
    })[match.reason];

/** Why something that was asked for did not happen. */
const returnedSentence = (reason: string): string =>
    ({
        failed: __(
            'Not added: it failed several times. Try again; if it goes on, look in the error log of the site.',
            'free-library',
        ),
        actor: __(
            'Not added: the person who asked for it may no longer add items.',
            'free-library',
        ),
        owner: __(
            'Not added: the person whose books this source holds has no account that may keep books of their own. Let the account add books again, or say in the source whose books they are, where that can still be chosen.',
            'free-library',
        ),
        files_changed: __(
            'Not added: its files have changed since. Look at it again after the next scan.',
            'free-library',
        ),
        known_now: __(
            'Not added: by now the Library seems to have it. Add it all the same if it is another work.',
            'free-library',
        ),
        no_usable_file: __('Not added: the Library can open none of its files.', 'free-library'),
    })[reason] ??
    __(
        'Not added: the Library did not accept its details. Correct them and try again.',
        'free-library',
    );
const keptSentence = (reason: string): string =>
    ({
        actor: __(
            'Not taken back: the person who asked for it may no longer do so.',
            'free-library',
        ),
        failed: __(
            'Not taken back: it failed several times. Try again; if it goes on, look in the error log of the site.',
            'free-library',
        ),
        not_published: __(
            'Not published: the Library did not accept that. Try again, or publish it on its own page.',
            'free-library',
        ),
    })[reason] ??
    __(
        'Not taken back: somebody has worked on it. Delete it on its own page if it has to go.',
        'free-library',
    );

/** Whether the work is a draft that can be published, or will be one in a moment. */
export const isDraft = ({ draft, kind }: Proposal): boolean =>
    (draft?.state === 'creating' && kind !== 'new_version') ||
    (draft?.state === 'made' &&
        !draft.attached &&
        !!draft.item &&
        'status' in draft.item &&
        draft.item.status === 'draft');

function draftLine({ state, item }: Draft): ReactNode {
    if (state === 'creating') return __('Being added…', 'free-library');
    if (state === 'taking_back') return __('Being taken back…', 'free-library');
    if (state === 'gone' || !item) return __('Its item has been deleted.', 'free-library');
    if ('hidden' in item) return <ItemLink item={item} />;
    const published = item.status === 'publish';
    return (
        <>
            {published ? __('In the Library:', 'free-library') : __('Draft:', 'free-library')}{' '}
            <ItemLink item={{ ...item, url: (!published && item.edit_url) || item.url }} />
        </>
    );
}

/** What an agent corrected and what it could not settle, a line for each. */
function checkedLines({ was, why, unsure }: Checked): { key: string; line: ReactNode }[] {
    const changes = Object.entries(was).map(([field, before]) => {
        const text = Array.isArray(before) ? before.join(', ') : before;
        const value = field === 'language' && text ? getItemLanguageLabel(text) : text;
        return value
            ? sprintf(
                  /* translators: 1: a detail such as "year", 2: what it was before. */
                  _x('%1$s (was %2$s)', 'corrected detail of a book', 'free-library'),
                  detailName(field),
                  value,
              )
            : sprintf(
                  /* translators: %s: a detail such as "year". */
                  _x('%s (was empty)', 'corrected detail of a book', 'free-library'),
                  detailName(field),
              );
    });
    const lines: { key: string; line: ReactNode }[] = [];
    if (changes.length)
        lines.push({
            key: 'agent',
            line: (
                <>
                    {sprintf(
                        /* translators: %s: corrected details, such as "year (was 2004), publisher (was empty)". */
                        __('An agent corrected: %s', 'free-library'),
                        changes.join(', '),
                    )}
                    {why && (
                        <span className="block fl-text-muted">
                            {__('According to:', 'free-library')} <span dir="auto">{why}</span>
                        </span>
                    )}
                </>
            ),
        });
    if (unsure)
        lines.push({
            key: 'agent unsure',
            line: (
                <>
                    {__('An agent could not settle:', 'free-library')}{' '}
                    <span dir="auto">{unsure}</span>
                </>
            ),
        });
    return lines;
}

/** What a person should know before deciding, one line each. */
export function remarks(
    row: Proposal,
    /** What can be done about an item that this work may belong to. */
    offer?: (item: ItemRef) => ReactNode,
): { key: string; line: ReactNode }[] {
    const lines: { key: string; line: ReactNode }[] = [];
    if (row.returned)
        lines.push({
            key: 'returned',
            line: row.draft ? keptSentence(row.returned) : returnedSentence(row.returned),
        });
    if (row.draft) return [...lines, { key: 'draft', line: draftLine(row.draft) }];
    if (row.version_of)
        lines.push({
            key: 'version',
            line: (
                <>
                    {__('Another file for', 'free-library')} <ItemLink item={row.version_of} />
                </>
            ),
        });
    if (row.copy_of && 'item' in row.copy_of)
        lines.push({
            key: 'copy',
            line: (
                <>
                    {__('The same file belongs to', 'free-library')}{' '}
                    <ItemLink item={row.copy_of.item} />
                </>
            ),
        });
    else if (row.copy_of)
        lines.push({
            key: 'copy',
            line: sprintf(
                /* translators: 1: file name, 2: folder. */
                __('The same file as %1$s in %2$s', 'free-library'),
                row.copy_of.name,
                [row.copy_of.source, row.copy_of.folder].filter(Boolean).join('/') ||
                    row.source.label,
            ),
        });
    row.matches.forEach((match, index) =>
        lines.push({
            key: `match ${index}`,
            line: (
                <span className="flex flex-wrap gap-x-4">
                    <span className="min-w-0">
                        {matchLead(match)} <ItemLink item={match} />
                    </span>
                    {offer?.(match)}
                </span>
            ),
        }),
    );
    if (row.title_from_file_name && !row.edited.includes('title'))
        lines.push({
            key: 'title',
            line: __('Title taken from the file name', 'free-library'),
        });
    if (row.looked_up.length)
        lines.push({
            key: 'looked up',
            line: sprintf(
                /* translators: %s: list of details, such as "authors, year". */
                __('Looked up online: %s', 'free-library'),
                row.looked_up.map(detailName).join(', '),
            ),
        });
    if (row.checked) lines.push(...checkedLines(row.checked));
    const hasEditor = row.contributors.some((person) => person.role === 'editor');
    if (!row.authors.length && !hasEditor && !row.edited.includes('authors'))
        lines.push({ key: 'authors', line: __('No author found', 'free-library') });
    const leftOut = row.files.filter(isLeftOut).map(({ name }) => name);
    if (leftOut.length)
        lines.push({
            key: 'left out',
            line: sprintf(
                /* translators: %s: names of files, such as "01.mp3, 02.mp3 …". */
                __('Left out, because the Library cannot play them: %s', 'free-library'),
                leftOut.slice(0, NAMES).join(', ') + (leftOut.length > NAMES ? ' …' : ''),
            ),
        });
    for (const file of row.files)
        if (file.problem && !isLeftOut(file))
            lines.push({
                key: `file ${file.name}`,
                line: sprintf(
                    /* translators: %s: file format such as PDF. */
                    __('The %s could not be read in full', 'free-library'),
                    file.format.toUpperCase(),
                ),
            });
    if (row.ignored) lines.push({ key: 'ignored', line: __('Always ignored', 'free-library') });
    return lines;
}

/** What became of a decision about one work or thousands. */
export function doneSentence(
    action: Decision,
    done: number,
    changed: number,
    /** Works that are published as soon as they are added. */
    waiting = 0,
): string {
    const number = count(done);
    const said = {
        add: () =>
            /* translators: %s: number of works. */
            _n(
                '%s work is being added to the catalogue.',
                '%s works are being added to the catalogue.',
                done,
                'free-library',
            ),
        accept: () =>
            /* translators: %s: number of works. */
            _n(
                '%s work is being added as a draft. Look under Drafts to see it arrive, and publish it there.',
                '%s works are being added as drafts. Look under Drafts to see them arrive, and publish them there.',
                done,
                'free-library',
            ),
        publish: () =>
            /* translators: %s: number of works. */
            _n(
                '%s work is in the catalogue now.',
                '%s works are in the catalogue now.',
                done,
                'free-library',
            ),
        take_back: () =>
            /* translators: %s: number of works. */
            _n(
                '%s work is being taken back.',
                '%s works are being taken back.',
                done,
                'free-library',
            ),
        skip: () =>
            /* translators: %s: number of works. */
            _n('%s work skipped.', '%s works skipped.', done, 'free-library'),
        ignore: () =>
            /* translators: %s: number of works. */
            _n(
                '%s work will be ignored from now on.',
                '%s works will be ignored from now on.',
                done,
                'free-library',
            ),
        restore: () =>
            /* translators: %s: number of works. */
            _n('%s work put back.', '%s works put back.', done, 'free-library'),
    }[action]();
    const follow =
        waiting &&
        sprintf(
            /* translators: %s: number of works. */
            _n(
                '%s work follows as soon as it is added.',
                '%s works follow as soon as they are added.',
                waiting,
                'free-library',
            ),
            count(waiting),
        );
    const first = [(done || !(changed || waiting)) && sprintf(said, number), follow]
        .filter(Boolean)
        .join(' ');
    if (!changed) return first;
    const left =
        action === 'publish'
            ? sprintf(
                  /* translators: %s: number of works. */
                  _n(
                      '%s work could not be published now and was left as it is.',
                      '%s works could not be published now and were left as they are.',
                      changed,
                      'free-library',
                  ),
                  count(changed),
              )
            : sprintf(
                  /* translators: %s: number of works. */
                  _n(
                      '%s had changed in the meantime and was left as it is.',
                      '%s had changed in the meantime and were left as they are.',
                      changed,
                      'free-library',
                  ),
                  count(changed),
              );
    return first ? `${first} ${left}` : left;
}
