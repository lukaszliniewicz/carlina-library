import { useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import Icon from '../Icon';
import PartsList from '../item-view/PartsList';
import { contributorRoleLabel } from '../../utils/contributorRoles';
import type { PublicTocEntry } from './publicToc';
import { usePublicTocRead } from './usePublicTocRead';
import { getItemLanguageLabel } from '../item-view/languagePresentation';

interface ItemTableOfContentsProps {
    versions: unknown;
    shareToken: string;
    languageCode?: string;
}

const ContributorLine = ({ contributors }: { contributors: PublicTocEntry['contributors'] }) => {
    const list = contributors;
    if (list.length === 0) return null;
    return (
        <span className="mt-0.5 block text-xs leading-snug fl-text-muted">
            {list.map((contributor, index) => {
                // A credit saved with an author link but no typed name still shows the author.
                const name = contributor.name.trim() || contributor.author_name.trim();
                const url = contributor.author_url.trim();
                const safeUrl = /^https?:\/\//.test(url) || url.startsWith('/') ? url : '';
                return (
                    <span key={`${name}-${index}`}>
                        {index > 0 && '; '}
                        {safeUrl ? (
                            <a
                                href={safeUrl}
                                className="fl-text-link underline hover:text-blue-900"
                            >
                                {name}
                            </a>
                        ) : (
                            name
                        )}
                        {` · ${contributorRoleLabel(contributor.role)}`}
                    </span>
                );
            })}
        </span>
    );
};
const targetLabel = (entry: PublicTocEntry) => {
    if (entry.target?.type !== 'pdf') return '';
    return sprintf(
        /* translators: %s: page number or printed page label, abbreviated as in a book's contents. */
        __('p. %s', 'free-library'),
        entry.target.page_label || String(entry.target.page),
    );
};

const EntryList = ({
    entries,
    shareToken,
    depth = 0,
}: {
    entries: readonly PublicTocEntry[];
    shareToken: string;
    depth?: number;
}) => (
    // eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers.
    <ol
        role="list"
        className={
            depth === 0
                ? 'fl-toc-list m-0 space-y-1 p-0'
                : 'fl-toc-list m-0 mt-1 space-y-1 border-l fl-border-border pl-3'
        }
    >
        {entries.map((entry) => {
            const readerPath = entry.reader_path;
            const location = targetLabel(entry);
            const content = (
                <>
                    <span className="min-w-0 flex-1">
                        <span className="block font-medium leading-snug fl-text-text">
                            {entry.label}
                        </span>
                        <ContributorLine contributors={entry.contributors} />
                    </span>
                    {location && (
                        <span className="ml-3 flex-shrink-0 text-xs tabular-nums fl-text-muted">
                            {location}
                        </span>
                    )}
                    {readerPath && (
                        <Icon
                            name="arrow-right-alt2"
                            className="ml-2 flex-shrink-0 text-blue-500"
                        />
                    )}
                </>
            );

            return (
                <li key={entry.id}>
                    {readerPath ? (
                        <Link
                            to={withShareTokenFragment(readerPath, shareToken)}
                            className="flex items-start rounded-md px-2 py-2 transition-colors hover:fl-bg-selection focus:fl-bg-selection focus:outline-none focus:ring-2 focus:fl-ring-focus"
                        >
                            {content}
                        </Link>
                    ) : (
                        <div className="flex items-start px-2 py-2">{content}</div>
                    )}
                    {entry.children.length > 0 && (
                        <EntryList
                            entries={entry.children}
                            shareToken={shareToken}
                            depth={depth + 1}
                        />
                    )}
                </li>
            );
        })}
    </ol>
);

const ItemTableOfContents = ({
    versions,
    shareToken,
    languageCode = '',
}: ItemTableOfContentsProps) => {
    const headingId = useId();
    const read = usePublicTocRead(versions, languageCode, shareToken);
    const loadedTocs = read.copies;
    const [choice, setChoice] = useState({ owner: read.selectionOwner, id: 0 });
    const selectedVersionId = choice.owner === read.selectionOwner ? choice.id : 0;
    const selected =
        loadedTocs.find((result) => result.reference.id === selectedVersionId) || loadedTocs[0];
    const session = read.status === 'session';
    const failed = session || read.failures > 0;
    if (!selected && !failed) return null;
    const entryCount = selected?.toc.entryCount || 0;

    return (
        <section className="mb-10" aria-labelledby={headingId}>
            {!selected && (
                <h2 id={headingId} className="mb-3 text-lg font-bold fl-text-text">
                    {__('Table of contents', 'free-library')}
                </h2>
            )}
            {failed && (
                <div
                    role="alert"
                    className="mb-3 rounded-lg border fl-border-border fl-bg-surface p-4 text-sm"
                >
                    <p>
                        {session
                            ? __(
                                  'Your connection or account changed. Reload the library to load contents.',
                                  'free-library',
                              )
                            : selected
                              ? __('Some contents could not be loaded.', 'free-library')
                              : __('The table of contents could not be loaded.', 'free-library')}
                    </p>
                    <button
                        type="button"
                        className="button mt-3"
                        onClick={() => {
                            if (session) window.location.reload();
                            else read.retry();
                        }}
                    >
                        {session
                            ? __('Reload library', 'free-library')
                            : __('Try again', 'free-library')}
                    </button>
                </div>
            )}
            {selected && (
                <>
                    {loadedTocs.length > 1 && (
                        <div
                            role="group"
                            aria-label={__('Reading copy', 'free-library')}
                            className="mb-3 flex flex-wrap gap-2"
                        >
                            {loadedTocs.map((result) => {
                                const sameKind = loadedTocs.filter(
                                    (copy) =>
                                        copy.reference.format === result.reference.format &&
                                        copy.reference.language === result.reference.language,
                                );
                                const languages = new Set(
                                    loadedTocs.map((copy) => copy.reference.language),
                                );
                                const label = [
                                    result.reference.format.toUpperCase(),
                                    languages.size > 1 && result.reference.language
                                        ? getItemLanguageLabel(result.reference.language)
                                        : '',
                                    sameKind.length > 1 ? `(${sameKind.indexOf(result) + 1})` : '',
                                ]
                                    .filter(Boolean)
                                    .join(' · ');
                                const pressed = result.reference.id === selected.reference.id;
                                return (
                                    <button
                                        key={result.reference.id}
                                        type="button"
                                        aria-pressed={pressed}
                                        title={result.reference.label}
                                        onClick={() =>
                                            setChoice({
                                                owner: read.selectionOwner,
                                                id: result.reference.id,
                                            })
                                        }
                                        className={`min-h-[44px] rounded-md border px-3 text-sm font-bold ${pressed ? 'fl-border-action fl-bg-selection fl-text-text' : 'fl-border-border fl-bg-surface fl-text-muted hover:fl-bg-sunken'}`}
                                    >
                                        {label}
                                    </button>
                                );
                            })}
                        </div>
                    )}
                    {read.emptyCount > 0 && (
                        <p className="mb-3 text-sm fl-text-muted">
                            {__(
                                'Other reading copies have no published contents available here.',
                                'free-library',
                            )}
                        </p>
                    )}
                    {selected.toc.entries.some((entry) => entry.kind === 'part') && (
                        <div className="mb-5">
                            <h2 className="mb-3 text-lg font-bold fl-text-text">
                                {__('Parts in this copy', 'free-library')}
                            </h2>
                            <PartsList
                                parts={selected.toc.entries
                                    .filter((entry) => entry.kind === 'part')
                                    .map((entry) => {
                                        const path = entry.reader_path;
                                        return {
                                            id: entry.id,
                                            title: entry.label,
                                            detail: targetLabel(entry),
                                            to: path
                                                ? withShareTokenFragment(path, shareToken)
                                                : undefined,
                                            action: path
                                                ? __('Read part', 'free-library')
                                                : __('See contents below', 'free-library'),
                                        };
                                    })}
                            />
                        </div>
                    )}
                    <details className="group overflow-hidden rounded-lg border fl-border-border fl-bg-surface shadow-sm">
                        <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3 fl-text-text transition-colors hover:fl-bg-sunken focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-500 [&::-webkit-details-marker]:hidden">
                            <span className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-lg fl-bg-selection fl-text-link">
                                <Icon name="list-view" />
                            </span>
                            <span
                                id={headingId}
                                role="heading"
                                aria-level={2}
                                className="min-w-0 flex-1 text-base font-bold"
                            >
                                {__('Table of contents', 'free-library')}
                            </span>
                            <span
                                className="rounded-full fl-bg-sunken px-2.5 py-1 text-xs font-semibold tabular-nums fl-text-muted"
                                aria-label={sprintf(
                                    /* translators: %s: number of table-of-contents entries. */
                                    _n('%s entry', '%s entries', entryCount, 'free-library'),
                                    String(entryCount),
                                )}
                            >
                                {entryCount}
                            </span>
                            <Icon
                                name="arrow-down-alt2"
                                className="fl-text-muted transition-transform duration-200 group-open:rotate-180"
                            />
                        </summary>
                        <div className="border-t fl-border-border">
                            <div className="max-h-[32rem] overflow-y-auto p-3 sm:p-4">
                                <EntryList entries={selected.toc.entries} shareToken={shareToken} />
                            </div>
                        </div>
                    </details>
                </>
            )}
        </section>
    );
};

export default ItemTableOfContents;
