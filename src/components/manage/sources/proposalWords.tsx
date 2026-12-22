/** What the review list says about a work that a scan proposes. */
import type { ReactNode } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { getItemLanguageLabel } from '../../item-view/languagePresentation';
import type { ItemRef, Match, Proposal, ProposalAction, ProposalFile } from './proposalsClient';
import type { ReviewFilter } from './reviewPlace';
import { count, inLocale } from './sourceWords';

export const filterLabel = (filter: ReviewFilter): string =>
    ({
        to_review: __('To review', 'free-library'),
        in_library: __('Perhaps in the Library', 'free-library'),
        copies: __('Copies', 'free-library'),
        check: __('Worth a look', 'free-library'),
        skipped: __('Skipped', 'free-library'),
    })[filter];

export const listNames = (names: string[]): string =>
    inLocale((tag) =>
        new Intl.ListFormat(tag, { style: 'long', type: 'conjunction' }).format(names),
    );

function size(bytes: number): string {
    const large = bytes >= 1_000_000;
    return inLocale((tag) =>
        new Intl.NumberFormat(tag, {
            style: 'unit',
            unit: large ? 'megabyte' : 'kilobyte',
            maximumFractionDigits: large ? 1 : 0,
        }).format(Math.max(bytes / (large ? 1_000_000 : 1000), large ? 0 : 1)),
    );
}

export const fileLabel = ({ format, size_bytes: bytes }: ProposalFile): string =>
    `${format.toUpperCase()} ${size(bytes)}`;

/** Who, when and in which language, as far as it is known. */
export function creditLine(row: Proposal): string {
    return [
        row.authors.length ? listNames(row.authors) : '',
        // The year says enough here; a date that does not begin with one is shown as it was typed.
        row.published?.replace(/^(\d{4})-.*/, '$1') ?? '',
        row.language ? getItemLanguageLabel(row.language) : '',
    ]
        .filter(Boolean)
        .join(', ');
}

function ItemLink({ item }: { item: ItemRef }) {
    if ('hidden' in item) return <>{__('an item you may not open', 'free-library')}</>;
    return (
        <a href={item.url} target="_blank" rel="noreferrer" className="font-bold fl-text-link">
            {item.title}
            <span className="sr-only"> {__('(opens in a new tab)', 'free-library')}</span>
        </a>
    );
}

const matchLead = (match: Match): string =>
    ({
        isbn: __('Perhaps in the Library, same ISBN:', 'free-library'),
        doi: __('Perhaps in the Library, same DOI:', 'free-library'),
        title_author: __('Perhaps in the Library, same title and author:', 'free-library'),
        title: __('Something in the Library has this title:', 'free-library'),
    })[match.reason];

/** What a person should know before deciding, one line each. */
export function remarks(row: Proposal): { key: string; line: ReactNode }[] {
    const lines: { key: string; line: ReactNode }[] = [];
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
                <>
                    {matchLead(match)} <ItemLink item={match} />
                </>
            ),
        }),
    );
    if (row.title_from_file_name && !row.edited.includes('title'))
        lines.push({
            key: 'title',
            line: __('Title taken from the file name', 'free-library'),
        });
    for (const file of row.files)
        if (file.problem)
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
export function doneSentence(action: ProposalAction, done: number, changed: number): string {
    const number = count(done);
    const said = {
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
    const first = done || !changed ? sprintf(said, number) : '';
    if (!changed) return first;
    const left = sprintf(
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
