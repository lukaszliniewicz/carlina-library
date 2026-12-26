import { useEffect, useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useDebounce } from '../../../hooks/useDebounce';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { readManagedAuthors, type ManagedAuthor } from '../../manage/authorManagerRecords';

const SHOWN = 8;

/** Somebody may be recorded under a name that no search finds together with the first. */
export default function AddPerson({
    restUrl,
    nonce,
    already,
    onAdd,
}: {
    restUrl: string;
    nonce: string;
    already: readonly (number | null)[];
    onAdd: (person: ManagedAuthor) => void;
}) {
    const id = useId();
    const [text, setText] = useState('');
    const wanted = useDebounce(text.trim(), 350);
    const [found, setFound] = useState<{ wanted: string; people: ManagedAuthor[] | null } | null>(
        null,
    );
    // As many more as may be in the comparison already, so that they hide nobody.
    const most = Math.min(100, SHOWN + already.length);
    useEffect(() => {
        if (!wanted) return;
        const request = new AbortController();
        libraryReadRequest({
            restUrl,
            path: `authors?${new URLSearchParams({ per_page: String(most), search: wanted }).toString()}`,
            headers: { 'X-WP-Nonce': nonce },
            signal: request.signal,
        })
            .then((answer) => {
                if (!request.signal.aborted)
                    setFound({ wanted, people: readManagedAuthors(answer) });
            })
            .catch(() => {
                if (!request.signal.aborted) setFound({ wanted, people: null });
            });
        return () => request.abort();
    }, [wanted, restUrl, nonce, most]);
    const people = text.trim() && found?.wanted === text.trim() ? found.people : undefined;
    const others = people?.filter((person) => !already.includes(person.id)).slice(0, SHOWN);
    /** Two records may have one name: then the number tells them apart. */
    const calledSo = (person: ManagedAuthor) =>
        person.name && people?.some((other) => other.id !== person.id && other.name === person.name)
            ? `${person.name} (#${person.id})`
            : person.name || person.slug;
    return (
        <div>
            <label htmlFor={id} className="block text-sm fl-text-text">
                {__('Look for another record of the same person', 'free-library')}
            </label>
            <input
                id={id}
                type="search"
                value={text}
                onChange={(event) => setText(event.target.value)}
                className="mt-1 w-full max-w-md rounded border p-2 fl-border-control-border"
            />
            <div role="status">
                {people === null && (
                    <p className="mb-0 mt-1 text-sm fl-text-danger">
                        {__('The search did not answer. Please try again.', 'free-library')}
                    </p>
                )}
                {others?.length === 0 && (
                    <p className="mb-0 mt-1 text-sm fl-text-muted">
                        {__('Nobody else is found by this name.', 'free-library')}
                    </p>
                )}
                {others && others.length > 0 && (
                    <ul className="mb-0 mt-1 max-w-md list-none rounded border p-0 fl-border-border">
                        {others.map((person) => (
                            <li
                                key={person.id}
                                className="m-0 flex items-center justify-between gap-3 border-b px-3 py-1 text-sm fl-border-border last:border-0"
                            >
                                <span className="min-w-0 [overflow-wrap:anywhere]">
                                    {calledSo(person)}
                                </span>
                                <button
                                    type="button"
                                    className="shrink-0 fl-text-link underline"
                                    aria-label={sprintf(
                                        /* translators: %s: Name of a person. */
                                        __('Add %s', 'free-library'),
                                        calledSo(person),
                                    )}
                                    onClick={() => {
                                        onAdd(person);
                                        setText('');
                                    }}
                                >
                                    {__('Add', 'free-library')}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}
