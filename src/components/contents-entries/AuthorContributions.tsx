import { __, sprintf } from '@wordpress/i18n';
import { contributorRoleLabel } from '../../utils/contributorRoles';
import { readerGenreLabel } from '../../utils/entryGenres';
import { AlsoIn, Credits, EntryPage, EntryTitle, SignInChanged, VolumeTitle } from './EntryParts';
import type { ContentsEntry } from './records';
import type { useContentsEntries } from './useContentsEntries';

interface AuthorContributionsProps {
    read: ReturnType<typeof useContentsEntries>;
    person: { readonly id: number; readonly name: string };
}

const Entry = ({
    entry,
    person,
}: {
    entry: ContentsEntry;
    person: AuthorContributionsProps['person'];
}) => {
    // One person may be credited twice, as author and as translator.
    const own = entry.credits.filter((credit) => credit.personId === person.id);
    const roles = [...new Set(own.map((credit) => credit.role || 'author'))];
    const printed = [...new Set(own.map((credit) => credit.name))].filter(
        (name) => name !== person.name,
    );
    const others = entry.credits.filter((credit) => credit.personId !== person.id);
    const genre = readerGenreLabel(entry.genre);
    const notes = [
        ...(genre ? [genre] : []),
        ...(roles.some((role) => role !== 'author') ? roles.map(contributorRoleLabel) : []),
        ...printed.map((name) =>
            sprintf(
                /* translators: %s: the person's name as the volume prints it. */
                __('Printed as %s', 'free-library'),
                name,
            ),
        ),
    ];
    return (
        <li className="flex items-baseline gap-4 py-1.5">
            <div className="min-w-0 flex-1 break-words leading-snug">
                <EntryTitle entry={entry} />
                {(notes.length > 0 || others.length > 0) && (
                    <p className="m-0 mt-0.5 text-sm fl-text-muted">
                        {notes.join(' · ')}
                        {notes.length > 0 && others.length > 0 && ' · '}
                        {others.length > 0 && (
                            <>
                                {__('With:', 'free-library')} <Credits credits={others} />
                            </>
                        )}
                    </p>
                )}
                <AlsoIn entry={entry} />
            </div>
            <EntryPage page={entry.page} />
        </li>
    );
};

/** What a person wrote in books and journals of others, by date and volume. */
const AuthorContributions = ({ read, person }: AuthorContributionsProps) => {
    if (read.status === 'error' && read.entries.length === 0)
        return (
            <p role="alert" className="m-0 text-sm fl-text-muted">
                {__('Papers and chapters could not be loaded.', 'free-library')}{' '}
                <button type="button" className="underline" onClick={read.retry}>
                    {__('Retry', 'free-library')}
                </button>
            </p>
        );
    if (read.status === 'session' && read.entries.length === 0) return <SignInChanged />;
    if (read.entries.length === 0) return null;
    const volumes: { item: ContentsEntry['item']; entries: ContentsEntry[] }[] = [];
    for (const entry of read.entries) {
        const last = volumes.at(-1);
        if (last?.item.id === entry.item.id) last.entries.push(entry);
        else volumes.push({ item: entry.item, entries: [entry] });
    }
    return (
        <section aria-labelledby="fl-author-contributions">
            <div className="mb-4 flex items-center">
                <h3 id="fl-author-contributions" className="text-xl font-bold fl-text-text">
                    {__('Papers and chapters', 'free-library')}
                </h3>
                <div className="ms-4 h-px flex-grow fl-bg-sunken"></div>
            </div>
            {/* eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers. */}
            <ol
                role="list"
                className="fl-toc-list m-0 list-none divide-y divide-fl-border-border rounded-lg border fl-border-border fl-bg-surface p-0"
            >
                {volumes.map((volume) => (
                    <li
                        key={volume.entries[0]?.key}
                        className="px-4 py-4 sm:grid sm:grid-cols-[6rem_minmax(0,1fr)] sm:gap-x-4 sm:px-5"
                    >
                        <p className="m-0 text-sm tabular-nums leading-snug fl-text-muted sm:pt-0.5">
                            {volume.item.date}
                        </p>
                        <div className="min-w-0">
                            <p className="m-0 break-words leading-snug">
                                <VolumeTitle item={volume.item} />
                            </p>
                            {/* eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers. */}
                            <ol role="list" className="fl-toc-list m-0 mt-1.5 list-none p-0">
                                {volume.entries.map((entry) => (
                                    <Entry key={entry.key} entry={entry} person={person} />
                                ))}
                            </ol>
                        </div>
                    </li>
                ))}
            </ol>
            {read.moreStatus === 'error' && (
                <p role="alert" className="mb-0 mt-3 text-sm fl-text-danger">
                    {__('Could not load more. Please try again.', 'free-library')}
                </p>
            )}
            {read.moreStatus === 'session' && <SignInChanged />}
            {read.hasMore && (
                <button
                    type="button"
                    onClick={read.loadMore}
                    disabled={read.moreStatus === 'loading'}
                    className="mt-3 rounded-md border fl-border-control-border fl-bg-surface px-4 py-2 text-sm font-medium fl-text-text hover:fl-bg-sunken disabled:opacity-60"
                >
                    {read.moreStatus === 'loading'
                        ? __('Loading…', 'free-library')
                        : __('Show more papers and chapters', 'free-library')}
                </button>
            )}
        </section>
    );
};

export default AuthorContributions;
