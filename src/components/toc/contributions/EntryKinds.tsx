import { useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../../contexts/SettingsContext';
import { ENTRY_GENRES, entryGenreLabel, isEntryGenre } from '../../../utils/entryGenres';
import type { EntryGenre } from '../../../utils/entryGenres';
import { getItemLanguageLabel } from '../../item-view/languagePresentation';
import type { TocEntry } from '../types';
import type { SameWork } from './contributions';
import SameWorkPicker from './SameWorkPicker';
import { useContributions } from './useContributions';

interface Line {
    entry: TocEntry;
    depth: number;
}

const lines = (entries: readonly TocEntry[], depth = 0): Line[] =>
    entries.flatMap((entry) => [{ entry, depth }, ...lines(entry.children, depth + 1)]);

const namesOf = (entry: TocEntry): string[] =>
    (entry.contributors ?? []).map((each) => each.name || each.author_name || '').filter(Boolean);

const keyOf = (each: SameWork) => `${each.version_id}:${each.entry_id}`;

const placeOf = ({ label, item }: SameWork): string =>
    [
        item.title,
        item.date_display,
        item.language_code && getItemLanguageLabel(item.language_code),
        `“${label}”`,
    ]
        .filter(Boolean)
        .join(' · ');

const GenreOptions = () => (
    <>
        {ENTRY_GENRES.map((genre) => (
            <option key={genre} value={genre}>
                {entryGenreLabel(genre)}
            </option>
        ))}
    </>
);

const controlClass =
    'rounded-md border px-2 py-1.5 text-sm fl-border-control-border fl-bg-surface fl-text-text';

/** One line for each entry as it was last saved: what it is, and where else it is printed. */
export default function EntryKinds({
    versionId,
    revision,
    entries,
}: {
    versionId: number;
    revision: number;
    entries: readonly TocEntry[];
}) {
    const id = useId();
    const settings = useSettings();
    const [opened, setOpened] = useState(false);
    const [forAll, setForAll] = useState<EntryGenre>('paper');
    const [looksFor, setLooksFor] = useState<TocEntry | null>(null);
    const known = useContributions(settings, versionId, revision, opened);
    const all = lines(entries);
    const unsaid = all.filter(
        ({ entry }) => namesOf(entry).length > 0 && known.genreOf(entry.id) === '',
    );
    const linked = looksFor ? (known.facts.get(looksFor.id)?.same_as ?? []) : [];
    if (all.length === 0) return null;
    return (
        <details
            className="mt-4 rounded-lg border p-3 fl-border-border fl-bg-surface"
            onToggle={(event) => {
                // Read once: closing and opening again shows the same.
                if (event.target === event.currentTarget && event.currentTarget.open)
                    setOpened(true);
            }}
        >
            <summary className="cursor-pointer font-semibold fl-text-text">
                {__('What each entry is, and where else it is printed', 'free-library')}
            </summary>
            <p className="mb-0 mt-2 max-w-2xl text-sm fl-text-muted">
                {__(
                    'Readers see this in the search and on the pages of people. Every change is saved at once; you need not publish the contents again.',
                    'free-library',
                )}
            </p>
            {known.status === 'loading' && (
                <p role="status" className="mb-0 mt-3 text-sm fl-text-muted">
                    {__('Loading…', 'free-library')}
                </p>
            )}
            {known.status === 'error' && (
                <p role="alert" className="mb-0 mt-3 text-sm fl-text-danger">
                    {__('This could not be loaded.', 'free-library')}{' '}
                    <button type="button" className="underline" onClick={known.again}>
                        {__('Retry', 'free-library')}
                    </button>
                </p>
            )}
            {known.refusal !== null && (known.refusal || known.status === 'ready') && (
                <p role="alert" className="m-0 text-sm fl-text-danger">
                    {known.refusal ||
                        __('The connection failed. Below is what is stored now.', 'free-library')}
                </p>
            )}
            {known.status === 'ready' && (
                <>
                    {unsaid.length > 1 && (
                        <div className="mt-3 flex flex-wrap items-center gap-2 text-sm">
                            <label htmlFor={`${id}-all`}>
                                {sprintf(
                                    /* translators: %d: number of entries. */
                                    _n(
                                        '%d entry names a person and has no kind yet:',
                                        '%d entries name a person and have no kind yet:',
                                        unsaid.length,
                                        'free-library',
                                    ),
                                    unsaid.length,
                                )}
                            </label>
                            <select
                                id={`${id}-all`}
                                value={forAll}
                                onChange={(event) => {
                                    if (isEntryGenre(event.target.value))
                                        setForAll(event.target.value);
                                }}
                                className={`${controlClass} w-auto`}
                            >
                                <GenreOptions />
                            </select>
                            <button
                                type="button"
                                className="rounded-md border px-3 py-1.5 text-sm font-semibold fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-sunken"
                                onClick={() =>
                                    known.change(
                                        unsaid.map(({ entry }) => ({
                                            id: entry.id,
                                            genre: forAll,
                                        })),
                                    )
                                }
                            >
                                {__('Set for all of them', 'free-library')}
                            </button>
                        </div>
                    )}
                    <div role="status" className="mt-2 min-h-5 text-sm fl-text-muted">
                        {known.saving
                            ? __('Saving…', 'free-library')
                            : known.saved && __('Saved.', 'free-library')}
                    </div>
                    {/* eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers. */}
                    <ol
                        role="list"
                        className="fl-toc-list m-0 mt-1 list-none divide-y divide-fl-border-border p-0"
                    >
                        {all.map(({ entry, depth }) => {
                            const facts = known.facts.get(entry.id);
                            const genre = known.genreOf(entry.id);
                            const title = entry.label || __('Untitled heading', 'free-library');
                            const hidden = facts?.same_as_hidden ?? 0;
                            const isLinked = Boolean(facts?.same_as.length || hidden);
                            // A heading is no work, so it gets no link; one it has can be taken away.
                            const mayBeLinked =
                                genre !== 'section' &&
                                (isLinked || Boolean(genre) || namesOf(entry).length > 0);
                            return (
                                <li
                                    key={entry.id}
                                    className="m-0 grid items-start gap-x-4 gap-y-2 py-2 sm:grid-cols-[minmax(0,1fr)_11rem]"
                                >
                                    <div
                                        className="min-w-0 text-sm leading-snug [overflow-wrap:anywhere]"
                                        style={{ paddingInlineStart: `${depth}rem` }}
                                    >
                                        <span className="fl-text-text">{title}</span>
                                        {namesOf(entry).length > 0 && (
                                            <span className="fl-text-muted">
                                                {' · '}
                                                {namesOf(entry).join('; ')}
                                            </span>
                                        )}
                                        {isLinked && (
                                            <ul className="m-0 mt-1 list-none p-0 fl-text-muted">
                                                {facts?.same_as.map((each) => (
                                                    <li key={keyOf(each)} className="m-0">
                                                        {sprintf(
                                                            /* translators: %s: Volume, year, language and title of the same paper elsewhere. */
                                                            __('Also in: %s', 'free-library'),
                                                            placeOf(each),
                                                        )}
                                                    </li>
                                                ))}
                                                {hidden > 0 && (
                                                    <li className="m-0">
                                                        {sprintf(
                                                            /* translators: %d: number of other volumes. */
                                                            _n(
                                                                'And in %d volume that you cannot edit.',
                                                                'And in %d volumes that you cannot edit.',
                                                                hidden,
                                                                'free-library',
                                                            ),
                                                            hidden,
                                                        )}
                                                    </li>
                                                )}
                                            </ul>
                                        )}
                                        {(isLinked || mayBeLinked) && (
                                            <span className="mt-1 flex flex-wrap gap-x-4">
                                                {mayBeLinked && (
                                                    <button
                                                        type="button"
                                                        className="fl-text-link underline"
                                                        aria-label={sprintf(
                                                            /* translators: %s: Title of a paper. */
                                                            __(
                                                                'Say where else “%s” is printed',
                                                                'free-library',
                                                            ),
                                                            title,
                                                        )}
                                                        onClick={() => setLooksFor(entry)}
                                                    >
                                                        {isLinked
                                                            ? __(
                                                                  'Add another place',
                                                                  'free-library',
                                                              )
                                                            : __(
                                                                  'Also printed elsewhere?',
                                                                  'free-library',
                                                              )}
                                                    </button>
                                                )}
                                                {isLinked && (
                                                    <button
                                                        type="button"
                                                        className="fl-text-link underline"
                                                        aria-label={sprintf(
                                                            /* translators: %s: Title of a paper. */
                                                            __(
                                                                '“%s” is a work of its own: remove its links',
                                                                'free-library',
                                                            ),
                                                            title,
                                                        )}
                                                        onClick={() =>
                                                            known.change([
                                                                { id: entry.id, same_as: null },
                                                            ])
                                                        }
                                                    >
                                                        {__('Not the same work', 'free-library')}
                                                    </button>
                                                )}
                                            </span>
                                        )}
                                    </div>
                                    <select
                                        value={genre}
                                        aria-label={sprintf(
                                            /* translators: %s: Title of a paper or a heading. */
                                            __('What “%s” is', 'free-library'),
                                            title,
                                        )}
                                        onChange={(event) => {
                                            const { value } = event.target;
                                            if (value === '' || isEntryGenre(value))
                                                known.change([{ id: entry.id, genre: value }]);
                                        }}
                                        className={`${controlClass} w-full`}
                                    >
                                        <option value="">{__('Not said', 'free-library')}</option>
                                        <GenreOptions />
                                    </select>
                                </li>
                            );
                        })}
                    </ol>
                </>
            )}
            {looksFor && (
                <SameWorkPicker
                    label={looksFor.label}
                    person={namesOf(looksFor)[0] ?? ''}
                    versionId={versionId}
                    taken={linked.map(keyOf)}
                    onClose={() => setLooksFor(null)}
                    onPick={(found) => {
                        known.change([
                            {
                                id: looksFor.id,
                                same_as: { version_id: found.versionId, entry_id: found.entryId },
                            },
                        ]);
                        setLooksFor(null);
                    }}
                />
            )}
        </details>
    );
}
