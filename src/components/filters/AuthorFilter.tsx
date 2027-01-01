/** The people behind the present results: those with most works, those chosen, and a field to find others. */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useId, useRef, useState } from '@wordpress/element';
import { useCatalogueRead } from '../../hooks/useCatalogueRead';
import { useDebounce } from '../../hooks/useDebounce';
import {
    chosenAuthors,
    readCatalogueFacets,
    type AuthorFacet,
} from '../../services/catalogueFacets';

/** So many people are shown before somebody asks for the rest. */
const AT_FIRST = 5;

export default function AuthorFilter({
    authors,
    question,
    chosen,
    onChange,
}: {
    /** Null before the first are read, and when they cannot be; the last ones stay in sight then. */
    authors: readonly AuthorFacet[] | null;
    /** What the catalogue is asked now. */
    question: string;
    /** Numbers of people, with commas between them. */
    chosen: string;
    onChange: (chosen: string) => void;
}) {
    const id = useId();
    const [all, setAll] = useState(false);
    const [words, setWords] = useState('');
    const text = words.trim().slice(0, 100);
    const wanted = useDebounce(text, 300);
    const search = new URLSearchParams(question);
    search.set('author_search', wanted);
    const read = useCatalogueRead(
        'items/facets',
        search.toString(),
        readCatalogueFacets,
        wanted !== '',
    );
    const last = useRef<readonly AuthorFacet[]>([]);
    if (authors) last.current = authors;

    const selected = chosenAuthors(chosen);
    const finds = text !== '';
    const known = last.current;
    const found = finds ? (read.model?.author ?? []) : known;
    const short = !finds && !all && known.length > AT_FIRST;
    const shown = short
        ? found.filter(({ value }, place) => place < AT_FIRST || selected.includes(value))
        : found;
    const searching = finds && (text !== wanted || read.status === 'loading');
    if (!known.length && !finds) return null;

    return (
        <fieldset className="mx-0 min-w-0 border-0 p-0">
            <legend className="mb-2 block p-0 text-xs font-bold uppercase tracking-wide fl-text-muted">
                {__('Authors', 'free-library')}
            </legend>
            <label htmlFor={`${id}-find`} className="sr-only">
                {__('Find an author', 'free-library')}
            </label>
            <input
                id={`${id}-find`}
                type="search"
                value={words}
                autoComplete="off"
                placeholder={__('Find an author', 'free-library')}
                onChange={(event) => setWords(event.target.value)}
                className="mb-2 block w-full rounded-md border p-2.5 shadow-sm fl-border-control-border fl-bg-surface sm:text-sm"
            />
            <ul className="fl-author-filter" aria-busy={searching}>
                {shown.map(({ value, name, count }) => (
                    <li key={value}>
                        <label htmlFor={`${id}-${value}`}>
                            <input
                                id={`${id}-${value}`}
                                type="checkbox"
                                checked={selected.includes(value)}
                                onChange={(event) =>
                                    onChange(
                                        (event.target.checked
                                            ? [...selected, value]
                                            : selected.filter((each) => each !== value)
                                        ).join(','),
                                    )
                                }
                            />
                            <span className="fl-author-filter-name">{name}</span>
                            <span aria-hidden="true" className="fl-author-filter-count">
                                {count.toLocaleString()}
                            </span>
                            <span className="sr-only">
                                {sprintf(
                                    /* translators: %s: number of works. */
                                    _n('%s work', '%s works', count, 'free-library'),
                                    count.toLocaleString(),
                                )}
                            </span>
                        </label>
                    </li>
                ))}
            </ul>
            <p
                role="status"
                className={finds && !shown.length ? 'm-0 text-sm fl-text-muted' : 'sr-only'}
            >
                {!finds
                    ? ''
                    : searching
                      ? __('Searching…', 'free-library')
                      : read.status !== 'ready'
                        ? __('Could not load results. Please try again.', 'free-library')
                        : shown.length
                          ? sprintf(
                                /* translators: %d: number of people found. */
                                _n('%d author', '%d authors', shown.length, 'free-library'),
                                shown.length,
                            )
                          : __('Nobody of that name among the results.', 'free-library')}
            </p>
            {!finds && known.length > AT_FIRST && (
                <button
                    type="button"
                    aria-expanded={all}
                    className="mt-1 rounded text-sm font-medium fl-text-link underline underline-offset-2"
                    onClick={() => setAll((before) => !before)}
                >
                    {all ? __('Show fewer', 'free-library') : __('Show more', 'free-library')}
                </button>
            )}
        </fieldset>
    );
}
